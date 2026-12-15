<?php
namespace MHW;

/**
 * La guida pubblica non legge mai le tabelle di lavoro: legge un'istantanea
 * congelata al momento della pubblicazione. Così l'host può modificare in pace
 * senza che gli ospiti vedano mezze frasi, e ogni versione resta consultabile.
 *
 * Formato 2 (questa versione): i media sono ID, non URL — su S3 gli URL
 * firmati scadono, quindi si calcolano al momento di mostrare la pagina.
 * Le istantanee pubblicate prima (formato 1) si leggono lo stesso: normalize()
 * le porta al formato nuovo in memoria, senza riscriverle.
 *
 * Formato 3: contatti duplicabili, dati della struttura (indirizzo, CIN…),
 * partenza come lista, più reti Wi-Fi. Le istantanee di formato 2 si
 * convertono al volo con Conversione, la stessa usata dalle migrazioni.
 *
 * Formato 4: emergenze, rifiuti, parcheggio e come arrivare a righe; foto e
 * PDF anche dentro le righe (servizi, parcheggio). Stessa conversione al volo.
 *
 * Formato 5: recensioni e prenotazione diretta per il commiato, e la firma
 * «Guida creata con Welcome MyHouse» (visibile, salvo chi la nasconde col piano).
 *
 * Formato 8 (8C): l'email per gli ospiti (pagina delle recensioni); riscaldamento e aria
 * condizionata sono due sezioni. Le istantanee di prima con «clima» si vedono come prima.
 */
final class Guide
{
    public const FORMAT = 8;

    // ------------------------------------------------------------ costruzione

    /**
     * 11A · $senzaSuperate (di serie sì): una traduzione il cui testo originale è cambiato dopo che è stata scritta o
     * approvata («superata», Traduttore::superati) non entra nell'istantanea. Al suo posto l'ospite legge il testo nuovo
     * nella lingua principale, campo per campo, con i ripieghi che la guida usa già per i campi non tradotti; le liste
     * (passaggi, elenchi) si allineano all'originale voce per voce. Così dopo una modifica nessuna lingua mostra un testo
     * vecchio. false = l'istantanea come si costruiva prima (serve solo a riallineaTraduzioni()).
     */
    public static function build(int $propertyId, bool $senzaSuperate = true): array
    {
        $p = Db::one('SELECT * FROM properties WHERE id = ?', [$propertyId]);
        if (!$p) throw new \RuntimeException('Struttura inesistente.');

        $acc = (int) $p['account_id'];
        // 8C: le lingue attive che il piano lascia (la principale prima, poi nell'ordine del listino).
        $locales = Entitlements::lingueGuida($acc, (string) $p['default_locale'],
            array_column(Db::all('SELECT locale FROM property_locales WHERE property_id = ?', [$propertyId]), 'locale'));
        $foto = Entitlements::can($acc, 'photos');
        $pdf = Entitlements::can($acc, 'pdf');
        // 11A · Le traduzioni superate, per lingua (chiavi «tipo:id:percorso»).
        $superati = [];
        if ($senzaSuperate) foreach ($locales as $l) if ($l !== $p['default_locale'] && ($su = Traduttore::superati($p, $l))) $superati[$l] = $su;

        $sections = [];
        foreach (Db::all('SELECT * FROM sections WHERE property_id = ? AND is_active = 1 ORDER BY is_core DESC, position, id', [$propertyId]) as $s) {
            $tr = [];
            foreach (Db::all('SELECT * FROM section_translations WHERE section_id = ?', [$s['id']]) as $t) {
                if (!in_array($t['locale'], $locales, true)) continue;
                $tr[$t['locale']] = ['title' => $t['title'], 'data' => json_decode((string) $t['data'], true) ?: []];
            }
            $places = [];
            if (SectionCatalog::hasPlaces($s['kind'])) {
                foreach (Db::all('SELECT * FROM places WHERE section_id = ? ORDER BY position, id', [$s['id']]) as $pl) {
                    $ptr = [];
                    foreach (Db::all('SELECT * FROM place_translations WHERE place_id = ?', [$pl['id']]) as $pt) {
                        if (!in_array($pt['locale'], $locales, true)) continue;
                        $ptr[$pt['locale']] = ['category' => $pt['category'], 'description' => $pt['description'],
                                               'note' => $pt['note'], 'badge' => $pt['badge']];
                        // 11A · un campo superato si svuota: Guide::ptr mostra quello della lingua principale.
                        foreach (array_keys($ptr[$pt['locale']]) as $campoL) if (isset($superati[$pt['locale']]['place:' . (int) $pl['id'] . ':' . $campoL])) $ptr[$pt['locale']][$campoL] = '';
                    }
                    $places[] = [
                        'id' => (int) $pl['id'], 'name' => $pl['name'], 'address' => $pl['address'],
                        'maps_url' => $pl['maps_url'], 'phone' => $pl['phone'], 'website' => $pl['website'],
                        'booking_url' => $pl['booking_url'], 'walk_minutes' => (int) $pl['walk_minutes'],
                        'drive_minutes' => (int) $pl['drive_minutes'], 'badge_tone' => $pl['badge_tone'],
                        // Fase 6B: categoria ed etichetta come chiavi, tradotte da sole (vuote = il testo di prima).
                        'category_key' => (string) ($pl['category_key'] ?? ''), 'badge_key' => (string) ($pl['badge_key'] ?? ''),
                        'image_id' => $foto && $pl['media_id'] ? (int) $pl['media_id'] : null,
                        'tr' => $ptr,
                    ];
                }
            }
            // Se una migrazione vecchia pubblica prima che girino le conversioni (009, 010…),
            // l'istantanea esce comunque nel formato nuovo: la conversione è idempotente.
            $testi = array_map(fn($t) => $t['data'], $tr);
            [$datiSezione, $testi] = Conversione::sezione((string) $s['kind'], json_decode((string) $s['data'], true) ?: [], $testi, (string) $p['default_locale']);
            foreach ($testi as $l => $d) $tr[$l]['data'] = $d;
            if ($senzaSuperate) $tr = self::senzaSuperate((string) $s['kind'], (int) $s['id'], $tr, (string) $p['default_locale'], $superati);
            // Foto e PDF dentro le righe seguono il piano come quelli della sezione.
            foreach (SectionCatalog::fields((string) $s['kind']) as $campo => $def) {
                if ($def[0] !== 'repeater' || !is_array($datiSezione[$campo] ?? null)) continue;
                foreach ($def['sub'] as $sn => $sd) {
                    if (($sd[0] === 'image' && !$foto) || ($sd[0] === 'pdf' && !$pdf)) {
                        foreach ($datiSezione[$campo] as $i => $r) if (is_array($r) && isset($r[$sn])) $datiSezione[$campo][$i][$sn] = '';
                    }
                }
            }
            $sections[] = [
                'id' => (int) $s['id'], 'kind' => $s['kind'], 'is_core' => (int) $s['is_core'],
                'data' => $datiSezione,
                'image_id' => $foto && $s['media_id'] ? (int) $s['media_id'] : null,
                'pdf_id' => $pdf && $s['pdf_media_id'] ? (int) $s['pdf_media_id'] : null,
                'tr' => $tr, 'places' => $places,
            ];
        }

        // 9V · «La casa»: la galleria e la descrizione, solo se c'è qualcosa da mostrare (senza, l'istantanea è quella di prima).
        $casa = Casa::perIstantanea($p, $locales);
        // 11A · anche qui un testo superato lascia il posto a quello della lingua principale (Casa::perGuida ripiega campo per campo).
        if ($casa) foreach ($casa['tr'] as $l => $testiCasa) {
            foreach (array_keys((array) $testiCasa) as $campoC) if (isset($superati[$l]['casa:' . (int) $p['id'] . ':' . $campoC])) unset($casa['tr'][$l][$campoC]);
            if (!$casa['tr'][$l]) unset($casa['tr'][$l]);
        }

        return [
            'format' => self::FORMAT,
            'property' => ($casa ? ['casa' => $casa] : []) + [
                'id' => (int) $p['id'], 'name' => $p['name'], 'slug' => $p['slug'], 'city' => $p['city'], 'region' => $p['region'],
                'province' => (string) ($p['province'] ?? ''),   // 9F · la sigla (o il testo libero): nella guida «Provincia · Regione», tradotta
                'checkin_from' => $p['checkin_from'], 'checkout_by' => $p['checkout_by'],
                'host_name' => $p['host_name'], 'host_phone' => $p['host_phone'], 'host_whatsapp' => $p['host_whatsapp'],
                'property_type' => (string) ($p['property_type'] ?? ''), 'property_type_other' => (string) ($p['property_type_other'] ?? ''),
                'address' => (string) ($p['address'] ?? ''),
                'postal_code' => (string) ($p['postal_code'] ?? ''), 'cin' => (string) ($p['cin'] ?? ''),
                // Una migrazione vecchia può pubblicare prima che esista la tabella dei contatti (la 008):
                // allora i contatti vengono dalle colonne di prima, come per le istantanee vecchie.
                'contacts' => Migrator::tableExists('property_contacts')
                    ? array_map(fn($c) => ['name' => $c['name'], 'role' => $c['role'], 'phone' => $c['phone'], 'whatsapp' => (int) $c['whatsapp']],
                        Db::all('SELECT * FROM property_contacts WHERE property_id = ? ORDER BY position, id', [$propertyId]))
                    : Conversione::contatti((string) $p['host_name'], (string) $p['host_phone'], (string) $p['host_whatsapp']),
                'cover_id' => Entitlements::can($acc, 'cover') && $p['cover_media_id'] ? (int) $p['cover_media_id'] : null,
                'logo_id' => Entitlements::can($acc, 'logo') && $p['logo_media_id'] ? (int) $p['logo_media_id'] : null,
                'profile_id' => Entitlements::can($acc, 'profile_image') && $p['profile_media_id'] ? (int) $p['profile_media_id'] : null,
                'palette' => Palette::exists((string) $p['palette']) ? $p['palette'] : Palette::DEFAULT,
                'text_tone' => in_array($p['text_tone'], Palette::tones((string) $p['palette']), true) ? $p['text_tone'] : 'scuro',
                'photos_bw' => (int) ($p['photos_bw'] ?? 0) === 1 && $p['palette'] === 'monocromo' ? 1 : 0,   // 9J
                'is_demo' => (int) $p['is_demo'],
                'default_locale' => $p['default_locale'],
                // Dopo il soggiorno (dalla 014): solo i link compilati.
                'reviews' => array_filter(['google' => (string) ($p['review_google'] ?? ''), 'booking' => (string) ($p['review_booking'] ?? ''),
                                           'airbnb' => (string) ($p['review_airbnb'] ?? ''), 'other' => (string) ($p['review_other'] ?? '')]),
                // 8B: con «No, non ho un sito» la prenotazione diretta non compare (i campi restano salvati).
                'direct' => isset($p['has_site']) && $p['has_site'] !== null && (int) $p['has_site'] === 0
                    ? ['url' => '', 'code' => '', 'discount' => '']
                    : ['url' => (string) ($p['direct_url'] ?? ''), 'code' => (string) ($p['direct_code'] ?? ''), 'discount' => (string) ($p['direct_discount'] ?? '')],
                // 8B: dove si trova la struttura, con i link già pronti (portali e social).
                'channels' => Canali::perGuida($p),
                // 8C: l'email per gli ospiti, per «Mandaci un'email» da 1 a 4 stelle.
                'guest_email' => (string) ($p['guest_email'] ?? ''),
                // «Due parole di benvenuto» dell'host (7C), per lingua: nel foglio del tondo con la sua foto.
                'host_welcome' => array_filter(array_map(fn($t) => mb_substr(trim((string) $t), 0, 160), (array) (json_decode((string) ($p['host_welcome'] ?? ''), true) ?: [])), fn($t) => $t !== ''),
                // La firma si nasconde solo se il piano lo comprende E l'host l'ha chiesto.
                'branding' => !((int) ($p['hide_branding'] ?? 0) === 1 && Entitlements::can($acc, 'hide_branding')),
            ],
            'locales' => $locales,
            'sections' => $sections,
            'published_at' => Support::now(),
        ];
    }

    /**
     * 11A · Le traduzioni di una sezione senza i testi superati. Un campo semplice, il titolo e i campi di una riga si
     * svuotano (title(), tdata() e rows() mostrano già quello della lingua principale). Le liste di voci (passaggi,
     * elenchi) si rifanno sull'originale, voce per voce: la voce tradotta se c'è ed è ancora valida, altrimenti quella
     * originale. Prima una lista tradotta a metà, o tradotta prima di aggiungere un passaggio, restava più corta
     * dell'originale e all'ospite mancavano delle voci.
     * @param array<string,array{title?:string,data?:array}> $tr per lingua  @param array<string,array<string,true>> $superati per lingua
     */
    private static function senzaSuperate(string $kind, int $sid, array $tr, string $def, array $superati): array
    {
        $base = is_array($tr[$def]['data'] ?? null) ? $tr[$def]['data'] : [];
        $campi = SectionCatalog::fields($kind);
        foreach ($tr as $l => $t) {
            if ($l === $def) continue;
            $sup = $superati[$l] ?? [];
            if (isset($sup["section:$sid:title"])) $tr[$l]['title'] = '';
            $d = is_array($t['data'] ?? null) ? $t['data'] : [];
            foreach ($campi as $f => $defCampo) {
                $tipo = $defCampo[0];
                if ($tipo === 'repeater') {
                    if (!$sup || !is_array($d[$f] ?? null)) continue;
                    foreach ($d[$f] as $i => $riga) {
                        if (!is_array($riga) || !isset($riga['id'])) continue;
                        foreach ($defCampo['sub'] as $sn => $sd) {
                            if (SectionCatalog::isTranslated($sd[0]) && isset($sup["section:$sid:$f.{$riga['id']}.$sn"])) $d[$f][$i][$sn] = '';
                        }
                    }
                } elseif (in_array($tipo, ['steps', 'list'], true)) {
                    $tradotte = array_values((array) ($d[$f] ?? []));
                    if (!array_filter($tradotte, fn($x) => trim((string) $x) !== '')) continue;   // niente di tradotto: vale tutta la lista principale
                    $nuova = [];
                    foreach (array_values((array) ($base[$f] ?? [])) as $i => $voce) {
                        $tv = trim((string) ($tradotte[$i] ?? ''));
                        $nuova[] = $tv !== '' && !isset($sup["section:$sid:$f.$i"]) ? $tradotte[$i] : $voce;
                    }
                    $d[$f] = $nuova;
                } elseif (SectionCatalog::isTranslated($tipo) && isset($sup["section:$sid:$f"])) {
                    $d[$f] = '';
                }
            }
            $tr[$l]['data'] = $d;
        }
        return $tr;
    }

    /**
     * Pubblica una nuova versione. Non controlla il pagamento: chi la chiama
     * (la rotta di pubblicazione, il webhook) lo ha già fatto.
     */
    /** I file che la guida pubblicata (l'ultima versione) mostra agli ospiti. @return int[] */
    public static function mediaPubblicati(int $propertyId): array
    {
        $snap = self::published($propertyId);
        if (!$snap) return [];
        $p = $snap['property'] ?? [];
        $ids = [(int) ($p['cover_id'] ?? 0), (int) ($p['logo_id'] ?? 0), (int) ($p['profile_id'] ?? 0)];
        foreach ((array) ($p['casa']['foto'] ?? []) as $f) $ids[] = (int) ($f['id'] ?? 0);   // 9V: le foto della galleria
        foreach ($snap['sections'] ?? [] as $s) {
            $ids[] = (int) ($s['image_id'] ?? 0); $ids[] = (int) ($s['pdf_id'] ?? 0);
            foreach ($s['places'] ?? [] as $pl) $ids[] = (int) ($pl['image_id'] ?? 0);
            $ids = array_merge($ids, SectionCatalog::mediaIds((string) ($s['kind'] ?? ''), (array) ($s['data'] ?? [])));
        }
        return array_values(array_unique(array_filter($ids)));
    }

    public static function publish(int $propertyId): int
    {
        $v = self::pubblica($propertyId);
        // 11A · Le traduzioni che non hanno ancora l'impronta del loro originale la prendono adesso (quelle che l'hanno
        // restano com'è): da questa pubblicazione in poi, se il testo originale cambia, la traduzione risulta superata.
        try {
            $pr = Db::one('SELECT * FROM properties WHERE id = ?', [$propertyId]);
            if ($pr) foreach (Db::all('SELECT locale FROM property_locales WHERE property_id = ?', [$propertyId]) as $l) {
                if ($l['locale'] !== $pr['default_locale']) Traduttore::fissaImpronte($pr, (string) $l['locale'], Traduttore::campi($pr, (string) $l['locale']));
            }
        } catch (\Throwable $e) { Log::exception($e, 'impronte delle traduzioni alla pubblicazione'); }
        // I file tolti nel frattempo e rimasti per la versione di prima, ora non servono più.
        // Dentro una transazione più grande (il webhook) non si cancella niente: se poi si annullasse, i file sarebbero già spariti.
        if (!Db::conn()->inTransaction()) {
            try { Media::pulisciOrfani($propertyId); } catch (\Throwable $e) { Log::exception($e, 'pulizia dei file'); }
        }
        return $v;
    }

    private static function pubblica(int $propertyId): int
    {
        return Db::tx(function () use ($propertyId) {
            $snapshot = self::build($propertyId);
            $next = (int) Db::val('SELECT COALESCE(MAX(version),0)+1 FROM guide_versions WHERE property_id = ?', [$propertyId], 1);
            Db::insert('guide_versions', [
                'property_id' => $propertyId, 'version' => $next,
                'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                'published_at' => Support::now(),
            ]);
            Db::update('properties', ['status' => 'published', 'published_at' => Support::now()], 'id = :pid', ['pid' => $propertyId]);
            // Il funnel conta la prima pubblicazione di una guida vera (non le demo).
            if ($next === 1 && !(int) Db::val('SELECT is_demo FROM properties WHERE id = ?', [$propertyId], 0)) Stats::funnelEvent('published');
            return $next;
        });
    }

    // ---------------------------------------------------------------- lettura

    /** 11A · Il numero dell'ultima versione pubblicata (0 se non c'è): la guida aperta lo confronta per ricaricarsi da sola. */
    public static function versione(int $propertyId): int
    {
        return (int) Db::val('SELECT MAX(version) FROM guide_versions WHERE property_id = ?', [$propertyId], 0);
    }

    public static function published(int $propertyId): ?array
    {
        $row = Db::one('SELECT snapshot FROM guide_versions WHERE property_id = ? ORDER BY version DESC', [$propertyId]);
        return $row ? self::normalize(json_decode($row['snapshot'], true) ?: []) : null;
    }

    /** @return array{property:array,snapshot:array,online:bool}|null */
    public static function bySlug(string $slug): ?array
    {
        $p = Db::one('SELECT * FROM properties WHERE slug = ?', [$slug]);
        if (!$p) return null;
        $snap = self::published((int) $p['id']);
        if (!$snap) return null;
        return ['property' => $p, 'snapshot' => $snap, 'online' => Subscriptions::propertyOnline($p)];
    }

    /** Un'istantanea dei formati precedenti portata al formato attuale, in memoria. */
    public static function normalize(array $s): array
    {
        $f = (int) ($s['format'] ?? 1);
        if ($f >= self::FORMAT) return $s;
        if ($f < 2) $s = self::daFormato1($s);
        if ($f < 3) $s = self::daFormato2($s);
        if ($f < 4) $s = self::daFormato3($s);
        if ($f < 5) $s = self::daFormato4($s);
        if ($f < 6) $s = self::daFormato5($s);
        if ($f < 7) $s = self::daFormato6($s);
        return self::daFormato7($s);
    }

    /** Formato 7 → 8 (8C): niente email per gli ospiti; la sezione «clima» resta com'era (guest/_clima.php). */
    private static function daFormato7(array $s): array
    {
        $s['property'] = ($s['property'] ?? []) + ['guest_email' => ''];
        $s['format'] = self::FORMAT;
        return $s;
    }

    /** Formato 6 → 7 (8B): i link di recensione scritti dall'host diventano canali, con il loro indirizzo. */
    private static function daFormato6(array $s): array
    {
        if (!isset($s['property']['channels'])) $s['property']['channels'] = Canali::daRecensioni((array) ($s['property']['reviews'] ?? []));
        $s['format'] = self::FORMAT;
        return $s;
    }

    /**
     * Formato 5 → 6 (fase 6C): costo del parcheggio in importi e nota, prezzo dei servizi
     * extra in importo e unità, «Muoversi in zona» a schede. Conversione è idempotente.
     */
    private static function daFormato5(array $s): array
    {
        $principale = (string) ($s['property']['default_locale'] ?? 'it');
        foreach (($s['sections'] ?? []) as $i => $sec) {
            if (!in_array($sec['kind'] ?? '', ['parking', 'extras', 'transport'], true)) continue;
            $testi = [];
            foreach (($sec['tr'] ?? []) as $loc => $t) $testi[$loc] = $t['data'] ?? [];
            [$dati, $testi] = Conversione::sezione((string) $sec['kind'], $sec['data'] ?? [], $testi, $principale);
            $s['sections'][$i]['data'] = $dati;
            foreach ($testi as $loc => $d) $s['sections'][$i]['tr'][$loc]['data'] = $d;
        }
        $s['format'] = self::FORMAT;
        return $s;
    }

    /** Formato 4 → 5: niente recensioni né prenotazione diretta, firma visibile. */
    private static function daFormato4(array $s): array
    {
        $s['property'] = ($s['property'] ?? []) + ['reviews' => [], 'direct' => ['url' => '', 'code' => ''], 'branding' => true, 'host_welcome' => []];
        $s['property']['direct'] += ['discount' => ''];
        $s['format'] = self::FORMAT;
        return $s;
    }

    /** Formato 2 → 3: contatti e dati della struttura (le sezioni le converte daFormato3). */
    private static function daFormato2(array $s): array
    {
        $p = $s['property'] ?? [];
        $p += ['property_type' => '', 'address' => '', 'postal_code' => '', 'cin' => ''];
        if (!isset($p['contacts'])) {
            $p['contacts'] = Conversione::contatti((string) ($p['host_name'] ?? ''), (string) ($p['host_phone'] ?? ''), (string) ($p['host_whatsapp'] ?? ''));
        }
        $s['property'] = $p;
        return $s;
    }

    /**
     * Formato 3 → 4 (e 2 → 4): le sezioni passano da Conversione, che è
     * idempotente — partenza a lista, più reti Wi-Fi, emergenze, rifiuti,
     * parcheggio e come arrivare a righe.
     */
    private static function daFormato3(array $s): array
    {
        $principale = (string) ($s['property']['default_locale'] ?? 'it');
        foreach (($s['sections'] ?? []) as $i => $sec) {
            $testi = [];
            foreach (($sec['tr'] ?? []) as $loc => $t) $testi[$loc] = $t['data'] ?? [];
            [$dati, $testi] = Conversione::sezione((string) $sec['kind'], $sec['data'] ?? [], $testi, $principale);
            $s['sections'][$i]['data'] = $dati;
            foreach ($testi as $loc => $d) $s['sections'][$i]['tr'][$loc]['data'] = $d;
        }
        $s['format'] = self::FORMAT;
        return $s;
    }

    /** Formato 1 → 2: i media erano URL, le sezioni testo libero. */
    private static function daFormato1(array $s): array
    {
        $par = fn(string $t) => array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', $t) ?: [])));
        $p = $s['property'] ?? [];
        $p += ['id' => 0, 'palette' => Palette::DEFAULT, 'text_tone' => 'scuro', 'is_demo' => 0, 'logo_id' => null, 'profile_id' => null, 'cover_id' => null];
        $p['cover_url'] = $p['cover'] ?? null;
        $out = [];
        foreach (($s['sections'] ?? []) as $i => $sec) {
            $kind = ['places' => 'eat', 'text' => 'info'][$sec['kind']] ?? $sec['kind'];
            if (!SectionCatalog::exists($kind)) $kind = 'info';
            $data = $kind === 'wifi' ? ['network' => $sec['wifi_ssid'] ?? '', 'password' => $sec['wifi_pass'] ?? ''] : [];
            $tr = [];
            foreach (($sec['tr'] ?? []) as $loc => $t) {
                $pp = $par((string) ($t['body'] ?? ''));
                $tr[$loc] = ['title' => $t['title'] ?? '', 'data' => match ($kind) {
                    'checkin' => ['checkin_steps' => $pp],
                    'wifi' => ['instructions' => implode("\n\n", $pp)],
                    'eat' => ['intro' => $pp[0] ?? '', 'host_note' => implode("\n\n", array_slice($pp, 1))],
                    default => ['items' => $pp],
                }];
            }
            $places = [];
            foreach (($sec['places'] ?? []) as $pl) {
                $places[] = ['id' => 0, 'name' => $pl['name'] ?? '', 'address' => '', 'maps_url' => '', 'phone' => '',
                             'website' => '', 'booking_url' => '', 'walk_minutes' => 0, 'drive_minutes' => 0,
                             'badge_tone' => $pl['badge_tone'] ?? 'pine', 'image_id' => null, 'image_url' => $pl['image'] ?? null,
                             'distance' => $pl['distance'] ?? '',
                             'tr' => [$p['default_locale'] ?? 'it' => ['category' => $pl['category'] ?? '', 'description' => '',
                                     'note' => $pl['note'] ?? '', 'badge' => $pl['badge'] ?? '']]];
            }
            $out[] = ['id' => (int) ($sec['id'] ?? $i), 'kind' => $kind, 'is_core' => $kind === 'checkin' ? 1 : 0,
                      'data' => $data, 'image_id' => null, 'image_url' => $sec['image'] ?? null, 'pdf_id' => null,
                      'tr' => $tr, 'places' => $places];
        }
        return ['format' => 2, 'property' => $p, 'locales' => $s['locales'] ?? ['it'], 'sections' => $out,
                'published_at' => $s['published_at'] ?? ''];
    }

    // ------------------------------------------------------------ per le viste

    /** L'URL di un'immagine dell'istantanea: dall'ID se c'è, altrimenti quello vecchio. */
    public static function img(array $obj, string $field = 'image'): ?string
    {
        $id = $obj[$field . '_id'] ?? null;
        if ($id) return Media::url((int) $id);
        return $obj[$field . '_url'] ?? null;
    }

    /** Titolo di una sezione nella lingua dell'ospite, con i ripieghi giusti. */
    public static function title(array $sec, string $loc, string $default): string
    {
        $t = trim((string) ($sec['tr'][$loc]['title'] ?? ''));
        if ($t !== '') return $t;
        // Senza traduzione: se l'host ha lasciato il titolo di catalogo, lo si
        // mostra nella lingua dell'ospite; se l'ha scritto lui, si mostra il suo.
        $suo = trim((string) ($sec['tr'][$default]['title'] ?? ''));
        if ($suo === '' || $suo === SectionCatalog::title($sec['kind'], $default)) return SectionCatalog::title($sec['kind'], $loc);
        return $suo;
    }

    /** Le righe di un repeater nella lingua dell'ospite (ripiego sulla principale, riga per riga). */
    public static function rows(array $sec, string $field, string $loc, string $default): array
    {
        $def = SectionCatalog::field((string) $sec['kind'], $field);
        if (!$def || $def[0] !== 'repeater') return [];
        return SectionCatalog::rows($def, $sec['data'][$field] ?? [], $sec['tr'][$default]['data'][$field] ?? [], $sec['tr'][$loc]['data'][$field] ?? []);
    }

    /**
     * I campi tradotti di una sezione, campo per campo: quello scritto nella
     * lingua dell'ospite, altrimenti quello della lingua principale. Una
     * traduzione a metà non fa sparire i campi non ancora tradotti.
     */
    public static function tdata(array $sec, string $loc, string $default): array
    {
        $base = $sec['tr'][$default]['data'] ?? [];
        if (!is_array($base)) $base = [];
        $d = $sec['tr'][$loc]['data'] ?? null;
        if ($loc === $default || !is_array($d)) return $base;
        foreach ($d as $k => $v) {
            $pieno = is_array($v) ? (bool) array_filter($v, fn($x) => is_array($x) ? (bool) $x : trim((string) $x) !== '') : trim((string) $v) !== '';
            if ($pieno) $base[$k] = $v;
        }
        return $base;
    }

    public static function ptr(array $place, string $loc, string $default): array
    {
        $t = $place['tr'][$loc] ?? null;
        $base = $place['tr'][$default] ?? ['category' => '', 'description' => '', 'note' => '', 'badge' => ''];
        if (!$t) $t = $base;
        else foreach ($base as $k => $v) if (trim((string) ($t[$k] ?? '')) === '') $t[$k] = $v;
        // Con la chiave, categoria ed etichetta arrivano tradotte nella lingua dell'ospite.
        if (($place['category_key'] ?? '') !== '') $t['category'] = I18n::t($loc, 'cat.' . $place['category_key']);
        if (($place['badge_key'] ?? '') !== '') $t['badge'] = I18n::t($loc, 'badge.' . $place['badge_key']);
        return $t;
    }

    // -------------------------------------------------------------- controlli

    /** Le modifiche non ancora pubblicate. 0 se la bozza coincide con la versione online. */
    public static function pendingChanges(int $propertyId): int
    {
        $snap = self::published($propertyId);
        if (!$snap) return 1;
        return self::uguali($snap, self::build($propertyId)) ? 0 : 1;
    }

    /** Due istantanee dicono le stesse cose agli ospiti? (sezioni, struttura e lingue; non la data) */
    private static function uguali(array $a, array $b): bool
    {
        // Le istantanee convertite al volo hanno le chiavi in un altro ordine: si confronta il contenuto.
        $ordina = function (mixed $v) use (&$ordina): mixed {
            if (!is_array($v)) return $v;
            if (!array_is_list($v)) ksort($v);
            return array_map($ordina, $v);
        };
        return json_encode($ordina($a['sections'] ?? [])) === json_encode($ordina($b['sections'] ?? []))
            && json_encode($ordina($a['property'] ?? [])) === json_encode($ordina($b['property'] ?? []))
            && ($a['locales'] ?? []) === ($b['locales'] ?? []);
    }

    /**
     * 11A · Le guide online che avevano già una traduzione superata, o una lista tradotta più corta dell'originale, si
     * ripubblicano da sole: gli ospiti non aspettano la prossima pubblicazione dell'host per leggere il testo giusto.
     * Solo se la guida è online e la bozza coincideva con la versione online: non va in linea niente che l'host non abbia
     * già pubblicato (per questo non si rifanno i controlli della pubblicazione, come il CIN: il contenuto è quello di
     * prima). Resta nel registro («guide.riallineata»). @return int quante ripubblicate
     */
    public static function riallineaTraduzioni(): int
    {
        $n = 0;
        foreach (Db::all("SELECT * FROM properties WHERE status = 'published' ORDER BY id") as $p) {
            try {
                $pid = (int) $p['id'];
                if (!empty($p['archived_at']) || !Subscriptions::propertyOnline($p)) continue;
                $snap = self::published($pid);
                if (!$snap || count((array) ($snap['locales'] ?? [])) < 2) continue;
                if (!self::uguali($snap, self::build($pid, false)) || self::uguali($snap, self::build($pid))) continue;
                $v = self::publish($pid);
                Auth::audit('guide.riallineata', null, ['property_id' => $pid, 'version' => $v, 'automatico' => true]);
                $n++;
            } catch (\Throwable $e) { Log::exception($e, 'riallineamento delle traduzioni, struttura ' . (int) $p['id']); }
        }
        return $n;
    }

    /** 11A · Il riallineamento parte una volta sola dopo l'aggiornamento (giro dei richiami): il segno è storage/.traduzioni-11a. */
    public static function riallineaUnaVolta(): int
    {
        $segno = MHW_APP . '/storage/.traduzioni-11a';
        if (is_file($segno)) return 0;
        $f = @fopen($segno, 'x');   // il primo che arriva
        if (!$f) return 0;
        $n = self::riallineaTraduzioni();
        fwrite($f, Support::now() . ' guide riallineate: ' . $n . "\n"); fclose($f);
        return $n;
    }

    /**
     * Cosa manca, o cosa supera il piano, prima di poter pubblicare.
     * @return string[]
     */
    public static function problems(int $accountId, int $propertyId): array
    {
        $out = Entitlements::violations($accountId, $propertyId);
        $p = Db::one('SELECT * FROM properties WHERE id = ?', [$propertyId]);
        if (trim((string) $p['name']) === '') $out[] = 'Manca il nome della struttura.';
        if (!empty($p['archived_at'])) $out[] = 'La struttura è archiviata: riattivala da «Le mie guide» per pubblicarla.';
        // Il CIN: obbligatorio, con la forma giusta, e di questa guida sola (le vetrine demo no).
        if ((int) $p['is_demo'] === 0 && array_key_exists('cin', $p)) {
            $cin = trim((string) $p['cin']);
            if ($cin === '') $out[] = 'Manca il CIN (Codice Identificativo Nazionale) della struttura: è obbligatorio per legge e identifica la guida. Scrivilo nei dati della struttura.';
            elseif (!Properties::cinValido($cin)) $out[] = strtr(Pannello::t('Il CIN «{cin}» non sembra completo: comincia con IT seguito dal codice del comune, come IT054001C2XXXXXXXX.'), ['{cin}' => $cin]);
            elseif (($altra = Properties::cinInUso($cin, $propertyId))) $out[] = Properties::cinGiaUsato($altra, $accountId);
        }
        $core = Db::one('SELECT * FROM sections WHERE property_id = ? AND is_core = 1', [$propertyId]);
        $t = $core ? Db::one('SELECT data FROM section_translations WHERE section_id = ? AND locale = ?', [$core['id'], $p['default_locale']]) : null;
        $d = json_decode((string) ($t['data'] ?? ''), true) ?: [];
        if (empty($d['checkin_steps']) && trim((string) ($d['checkin_note'] ?? '')) === '') {
            $out[] = 'Scrivi almeno un passaggio in Check-in & Check-out: è la prima cosa che l\'ospite cerca.';
        }
        // 9N · La sezione libera ha bisogno del suo titolo: è quello che l'ospite legge sulla casella.
        if (Db::val("SELECT s.id FROM sections s JOIN section_translations st ON st.section_id = s.id AND st.locale = ?
                     WHERE s.property_id = ? AND s.kind = 'custom' AND s.is_active = 1 AND TRIM(COALESCE(st.title, '')) = ''", [$p['default_locale'], $propertyId])) {
            $out[] = 'Scrivi il titolo della sezione libera: è quello che l\'ospite legge nella guida.';
        }
        return $out;
    }

    // ------------------------------------------------------------- statistiche

    /**
     * Un evento anonimo: nessun IP, nessun cookie, nessuna impronta del
     * dispositivo. Solo cosa è stato aperto, in che lingua, e da dove (qr/link).
     */
    public static function track(int $propertyId, string $kind, ?int $sectionId = null, string $locale = '', string $source = ''): void
    {
        // 7C: rating_1 … rating_5, le stelle del commiato: un conteggio anonimo per struttura e voto. 9V: gallery_view, la galleria aperta.
        if (!in_array($kind, ['guide_view', 'qr_open', 'section_view', 'gallery_view', 'language_selected', 'rating_1', 'rating_2', 'rating_3', 'rating_4', 'rating_5'], true)) return;
        try {
            Db::insert('analytics_events', [
                'property_id' => $propertyId, 'section_id' => $sectionId, 'locale' => substr($locale, 0, 5),
                'kind' => $kind, 'source' => substr($source, 0, 20), 'day' => Support::today(), 'created_at' => Support::now(),
            ]);
        } catch (\Throwable $e) { Log::exception($e, 'Guide::track'); }
    }
}
