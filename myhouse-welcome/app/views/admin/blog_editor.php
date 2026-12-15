<?php
/*
 * 9Y · L'editor di un articolo del Blog. A sinistra i testi, con le due lingue in linguette (senza JavaScript si vedono
 * tutte e due, una sotto l'altra) e i blocchi; a destra pubblicazione, categoria, tag, immagine in evidenza, assistente
 * e controllo. Ogni blocco è fatto di campi veri: i bottoni (aggiungi, sposta, togli) li gestisce blog-editor.js.
 * Riceve $v (Blog::moduloDaArticolo o moduloDaPost), $a (l'articolo salvato o null), $categorie, $libreria, $tuttiTag,
 * $revisioni, $auto (salvataggio automatico più recente), $prossima.
 */
use function MHW\b;
use MHW\{Blog, BlogAssistente, Csrf, Icon, Support};
$id = (int) $v['id'];
$stato = (string) $v['stato'];
$uscito = in_array($stato, ['pubblicato', 'programmato'], true);
$tono = ['bozza' => 'paper', 'programmato' => 'sea', 'pubblicato' => 'pine', 'cestino' => 'alert'];
$opzioniFoto = function (int $scelta) use ($libreria): string {
    $h = '<option value="">— nessuna foto —</option>';
    foreach ($libreria as $m) {
        $h .= '<option value="' . $m['id'] . '" data-url="' . Support::e($m['url_piccola']) . '" data-alt="' . Support::e($m['alt']) . '"' . ($m['id'] === $scelta ? ' selected' : '') . '>'
            . Support::e($m['nome'] . ($m['alt'] !== '' ? ' — ' . mb_substr($m['alt'], 0, 50) : ' — senza testo alternativo')) . '</option>';
    }
    return $h;
};
$urlFoto = function (int $mid) use ($libreria): string { foreach ($libreria as $m) if ($m['id'] === $mid) return $m['url_piccola']; return ''; };
$formato = fn(string $campo) => '<div class="formato" role="toolbar" aria-label="Formato del testo" data-formato="' . $campo . '">'
    . '<button type="button" data-f="g" aria-label="Grassetto" title="Grassetto: **testo**"><b>G</b></button>'
    . '<button type="button" data-f="c" aria-label="Corsivo" title="Corsivo: *testo*"><i>C</i></button>'
    . '<button type="button" data-f="l" aria-label="Link" title="Link: [testo](indirizzo)">' . Icon::svg('external', 15) . '</button></div>';

/** Un blocco dell'editor ($k: la chiave nel modulo; per i modelli «__K__» e la lingua «__L__»). */
$blocco = function (string $l, string $k, array $b) use ($opzioniFoto, $urlFoto, $formato): string {
    $tipo = (string) ($b['tipo'] ?? 'paragrafo'); if (!isset(Blog::TIPI[$tipo])) $tipo = 'paragrafo';
    $n = $l . '[b][' . $k . ']'; $p = 'b-' . $l . '-' . $k;
    $val = fn(string $x) => Support::e(is_array($b[$x] ?? null) ? implode("\n", $b[$x]) : (string) ($b[$x] ?? ''));
    ob_start(); ?>
    <div class="blocco-blog blocco-blog--<?= $tipo ?>" data-blocco data-tipo="<?= $tipo ?>">
      <div class="blocco-blog__testa">
        <span class="blocco-blog__tipo" id="<?= $p ?>-tipo"><?= Blog::TIPI[$tipo] ?></span>
        <span class="blocco-blog__comandi">
          <button type="button" class="blocco-blog__btn" data-su aria-label="Sposta su (<?= Blog::TIPI[$tipo] ?>)" title="Sposta su"><?= Icon::svg('chevron', 16, 2, 'gira-su') ?></button>
          <button type="button" class="blocco-blog__btn" data-giu aria-label="Sposta giù (<?= Blog::TIPI[$tipo] ?>)" title="Sposta giù"><?= Icon::svg('chevron', 16, 2, 'gira-giu') ?></button>
          <button type="button" class="blocco-blog__btn blocco-blog__btn--togli" data-togli aria-label="Togli il blocco (<?= Blog::TIPI[$tipo] ?>)" title="Togli il blocco"><?= Icon::svg('close', 16, 2) ?></button>
        </span>
      </div>
      <input type="hidden" name="<?= $n ?>[tipo]" value="<?= $tipo ?>">
      <?php switch ($tipo):
        case 'paragrafo': case 'nota': ?>
          <?= $formato($p . '-testo') ?>
          <label class="sr-only" for="<?= $p ?>-testo"><?= $tipo === 'nota' ? 'Testo del riquadro' : 'Testo del paragrafo' ?></label>
          <textarea id="<?= $p ?>-testo" name="<?= $n ?>[testo]" rows="<?= $tipo === 'nota' ? 2 : 4 ?>" maxlength="<?= Blog::TESTO_MAX ?>" data-cresce><?= $val('testo') ?></textarea>
          <?php break;
        case 'titolo': ?>
          <div class="blocco-blog__riga">
            <label class="sr-only" for="<?= $p ?>-livello">Livello del titolo</label>
            <select id="<?= $p ?>-livello" name="<?= $n ?>[livello]" class="blocco-blog__livello">
              <option value="2"<?= (int) ($b['livello'] ?? 2) !== 3 ? ' selected' : '' ?>>Sezione (H2)</option>
              <option value="3"<?= (int) ($b['livello'] ?? 2) === 3 ? ' selected' : '' ?>>Sottosezione (H3)</option>
            </select>
            <label class="sr-only" for="<?= $p ?>-testo">Testo del titolo</label>
            <input id="<?= $p ?>-testo" name="<?= $n ?>[testo]" type="text" maxlength="200" value="<?= $val('testo') ?>" class="blocco-blog__titolo">
          </div>
          <?php break;
        case 'elenco': ?>
          <label class="small" for="<?= $p ?>-voci">Una voce per riga</label>
          <textarea id="<?= $p ?>-voci" name="<?= $n ?>[voci]" rows="4" data-cresce><?= $val('voci') ?></textarea>
          <label class="check"><input type="checkbox" name="<?= $n ?>[numerato]" value="1"<?= !empty($b['numerato']) ? ' checked' : '' ?>> <span>Elenco numerato (1, 2, 3)</span></label>
          <?php break;
        case 'immagine': $mid = (int) ($b['media'] ?? 0); $u = $urlFoto($mid); ?>
          <div class="blocco-blog__foto">
            <img src="<?= Support::e($u) ?>" alt="" data-anteprima-foto<?= $u === '' ? ' hidden' : '' ?>>
            <div class="stack" style="gap:8px;min-width:0;flex:1">
              <label class="small" for="<?= $p ?>-media">Foto dalla libreria</label>
              <select id="<?= $p ?>-media" name="<?= $n ?>[media]" data-scelta-foto><?= $opzioniFoto($mid) ?></select>
              <label class="small" for="<?= $p ?>-carica">Oppure caricane una nuova</label>
              <input id="<?= $p ?>-carica" type="file" accept="image/jpeg,image/png,image/webp" data-carica-foto>
              <label class="small" for="<?= $p ?>-didascalia">Didascalia <span class="muted">(facoltativa)</span></label>
              <input id="<?= $p ?>-didascalia" name="<?= $n ?>[didascalia]" type="text" maxlength="300" value="<?= $val('didascalia') ?>">
            </div>
          </div>
          <?php break;
        case 'citazione': ?>
          <label class="sr-only" for="<?= $p ?>-testo">Testo della citazione</label>
          <textarea id="<?= $p ?>-testo" name="<?= $n ?>[testo]" rows="2" maxlength="2000" data-cresce><?= $val('testo') ?></textarea>
          <label class="small" for="<?= $p ?>-autore">Di chi è <span class="muted">(facoltativo: solo parole vere, con il permesso di chi le ha dette)</span></label>
          <input id="<?= $p ?>-autore" name="<?= $n ?>[autore]" type="text" maxlength="120" value="<?= $val('autore') ?>">
          <?php break;
        case 'pulsante': ?>
          <div class="grid grid-2 blocco-blog__due">
            <div><label class="small" for="<?= $p ?>-testo">Scritta</label>
              <input id="<?= $p ?>-testo" name="<?= $n ?>[testo]" type="text" maxlength="80" value="<?= $val('testo') ?>" placeholder="Crea la tua guida gratis"></div>
            <div><label class="small" for="<?= $p ?>-url">Indirizzo</label>
              <input id="<?= $p ?>-url" name="<?= $n ?>[url]" type="text" maxlength="500" value="<?= $val('url') ?>" placeholder="/registrati oppure https://…" spellcheck="false"></div>
          </div>
          <?php break;
        case 'domanda': ?>
          <label class="small" for="<?= $p ?>-domanda">Domanda</label>
          <input id="<?= $p ?>-domanda" name="<?= $n ?>[domanda]" type="text" maxlength="300" value="<?= $val('domanda') ?>">
          <label class="small" for="<?= $p ?>-risposta">Risposta</label>
          <?= $formato($p . '-risposta') ?>
          <textarea id="<?= $p ?>-risposta" name="<?= $n ?>[risposta]" rows="3" maxlength="3000" data-cresce><?= $val('risposta') ?></textarea>
          <?php break;
        case 'separatore': ?>
          <p class="small muted" style="margin:0">Una linea sottile tra due parti dell'articolo.</p>
          <?php break;
      endswitch; ?>
    </div>
<?php return (string) ob_get_clean(); };

/** I testi di una lingua: titolo, indirizzo, riassunto, blocchi, testi per Google. */
$lingua = function (string $l) use ($v, $blocco, $id): string {
    $t = $v[$l]; $en = $l === 'en'; $p = 'ed-' . $l;
    ob_start(); ?>
  <section class="editor-blog__lingua stack" id="pannello-<?= $l ?>" role="tabpanel" aria-labelledby="linguetta-<?= $l ?>" data-pannello-lingua="<?= $l ?>" lang="<?= $l ?>">
    <?php if ($en): ?>
      <p class="note note--quiet" style="margin:0" lang="it">La versione inglese è facoltativa: va su <b>/en/blog</b> con lo stesso stato e la stessa data dell'italiano.
        Vuota, l'articolo esiste solo in italiano. «Traduci in inglese» dell'assistente la riempie da quella italiana.</p>
      <label class="check" lang="it"><input type="checkbox" name="en[pubblica]" value="1"<?= (int) $t['pubblica'] ? ' checked' : '' ?> data-pubblica-en>
        <span>Pubblica anche la versione inglese <span class="muted">(spenta = resta ferma finché non è pronta)</span></span></label>
    <?php endif; ?>
    <div class="field" style="margin:0">
      <div class="spread"><label for="<?= $p ?>-titolo"><?= $en ? 'Title' : 'Titolo' ?></label><span class="contatore" data-conta-per="<?= $p ?>-titolo" data-max="70" aria-live="polite"></span></div>
      <input id="<?= $p ?>-titolo" name="<?= $l ?>[titolo]" type="text" maxlength="<?= Blog::TITOLO_MAX ?>" value="<?= Support::e($t['titolo']) ?>" class="editor-blog__titolo"<?= $en ? '' : ' required' ?> data-campo="titolo">
    </div>
    <div class="field" style="margin:0">
      <label for="<?= $p ?>-slug" lang="it">Indirizzo <span class="muted">(vuoto = dal titolo)</span></label>
      <div class="editor-blog__slug"><span aria-hidden="true"><?= Support::e(Blog::base($l)) ?>/</span>
        <input id="<?= $p ?>-slug" name="<?= $l ?>[slug]" type="text" maxlength="120" value="<?= Support::e($t['slug']) ?>" spellcheck="false" data-campo="slug" aria-describedby="<?= $p ?>-slug-aiuto"></div>
      <p class="help" id="<?= $p ?>-slug-aiuto" lang="it">Solo lettere, numeri e trattini. Se lo cambi dopo la pubblicazione, il vecchio indirizzo porta a quello nuovo.</p>
    </div>
    <div class="field" style="margin:0">
      <div class="spread"><label for="<?= $p ?>-riassunto"><?= $en ? 'Summary' : 'Riassunto' ?> <span class="muted" lang="it">(nelle schede, nel feed e sotto il titolo)</span></label>
        <span class="contatore" data-conta-per="<?= $p ?>-riassunto" data-max="280" aria-live="polite"></span></div>
      <textarea id="<?= $p ?>-riassunto" name="<?= $l ?>[riassunto]" rows="2" maxlength="<?= Blog::RIASSUNTO_MAX ?>" data-campo="riassunto" data-cresce><?= Support::e($t['riassunto']) ?></textarea>
    </div>

    <div class="stack" style="gap:10px">
      <h2 class="editor-blog__sotto" lang="it">Il testo</h2>
      <div class="blocchi-blog" data-blocchi="<?= $l ?>">
        <?php $k = 0; foreach ($t['blocchi'] as $b) if (is_array($b)) echo $blocco($l, 'k' . $k++, $b);
              // Senza JavaScript i bottoni «Aggiungi» non vanno: un paragrafo vuoto in fondo (vuoto, non si salva).
              echo $blocco($l, 'k' . $k, ['tipo' => 'paragrafo']); ?>
      </div>
      <div class="blocchi-blog__aggiungi" role="group" aria-label="Aggiungi un blocco" lang="it" data-aggiungi-per="<?= $l ?>" hidden>
        <?php foreach (Blog::TIPI as $tipo => $nome): ?>
          <button type="button" class="btn btn--ghost btn--sm" data-aggiungi="<?= $tipo ?>"><?= Icon::svg('plus', 14, 2) ?><?= $nome ?></button>
        <?php endforeach; ?>
      </div>
      <p class="help" lang="it">Nel testo: **grassetto**, *corsivo*, [testo del link](/registrati o https://…). Una riga vuota in un paragrafo fa un paragrafo nuovo.</p>
    </div>

    <details class="editor-blog__google" lang="it" data-google>
      <summary>Su Google: titolo e descrizione <span class="muted small">(vuoti = titolo e riassunto)</span></summary>
      <div class="stack" style="gap:12px;margin-top:12px">
        <div class="field" style="margin:0">
          <div class="spread"><label for="<?= $p ?>-seo-t">Titolo per Google</label><span class="contatore" data-conta-per="<?= $p ?>-seo-t" data-max="60" aria-live="polite"></span></div>
          <input id="<?= $p ?>-seo-t" name="<?= $l ?>[seo_titolo]" type="text" maxlength="120" value="<?= Support::e($t['seo_titolo']) ?>" data-campo="seo_titolo">
        </div>
        <div class="field" style="margin:0">
          <div class="spread"><label for="<?= $p ?>-seo-d">Descrizione per Google</label><span class="contatore" data-conta-per="<?= $p ?>-seo-d" data-max="155" aria-live="polite"></span></div>
          <textarea id="<?= $p ?>-seo-d" name="<?= $l ?>[seo_descrizione]" rows="2" maxlength="300" data-campo="seo_descrizione"><?= Support::e($t['seo_descrizione']) ?></textarea>
          <p class="help">Tra 120 e 155 caratteri: è il testo sotto il titolo nei risultati.</p>
        </div>
        <div class="serp" aria-label="Anteprima nei risultati di Google" data-serp="<?= $l ?>">
          <span class="serp__url"><?= Support::e(MHW\Seo::assoluto(Blog::base($l))) ?>/<span data-serp-slug><?= Support::e($t['slug']) ?></span></span>
          <span class="serp__titolo" data-serp-titolo></span>
          <span class="serp__testo" data-serp-testo></span>
        </div>
      </div>
    </details>
  </section>
<?php return (string) ob_get_clean(); };
$data = (string) $v['data'];
$giornoP = Blog::GIORNI[(int) $prossima->format('N')] ?? '';
$assOk = BlogAssistente::disponibile(); ?>
<form method="post" action="<?= b() ?>/admin/blog/salva" class="editor-blog" data-editor-blog data-id="<?= $id ?>"
      data-base="<?= Support::e(b()) ?>" data-nome-sito="<?= Support::e(MHW\Seo::get('az.nome') ?: 'Welcome MyHouse') ?>" data-stato="<?= Support::e($stato) ?>">
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <?php /* Il bottone di serie (Invio in un campo): salva senza cambiare stato, mai «Torna bozza». */ ?>
  <button type="submit" name="azione" value="<?= $uscito ? 'aggiorna' : 'bozza' ?>" hidden tabindex="-1" aria-hidden="true"></button>

  <div class="editor-blog__barra">
    <a class="btn btn--quiet btn--sm" href="<?= b() ?>/admin/blog"><?= Icon::svg('back', 16, 2) ?>Tutti gli articoli</a>
    <span class="badge badge--<?= $tono[$stato] ?? 'paper' ?>"><?= $id ? Blog::STATI[$stato] ?? $stato : 'Nuovo' ?></span>
    <span class="tiny muted" data-autosalvato aria-live="polite"></span>
    <span class="grow"></span>
    <button type="submit" class="btn btn--ghost btn--sm" name="azione" value="bozza"<?= $uscito ? ' data-conferma="L\'articolo tornerà bozza e sparirà dal sito. Continuare?"' : '' ?>><?= $uscito ? 'Torna bozza' : 'Salva bozza' ?></button>
    <button type="submit" class="btn btn--ghost btn--sm" formaction="<?= b() ?>/admin/blog/anteprima" formtarget="_blank" formnovalidate name="anteprima_lingua" value="it" data-anteprima><?= Icon::svg('eye', 16) ?>Anteprima</button>
    <button type="submit" class="btn btn--sm" name="azione" value="<?= $uscito ? 'aggiorna' : 'pubblica' ?>" data-pubblica><?= $stato === 'pubblicato' ? 'Aggiorna' : ($stato === 'programmato' ? 'Aggiorna la programmazione' : 'Pubblica') ?></button>
  </div>

  <?php if ($auto): ?>
    <p class="note" role="status" style="margin:0">C'è un salvataggio automatico più recente (ore <?= Support::e(substr(Blog::aLocale((string) $auto['creato_il']), 11)) ?>) dell'ultimo salvataggio:
      <a href="<?= b() ?>/admin/blog/<?= $id ?>?auto=1"><b>riprendilo</b></a>, oppure continua da qui (al prossimo salvataggio sparisce).</p>
  <?php endif; ?>

  <div class="editor-blog__corpo">
    <div class="editor-blog__testi stack">
      <div class="linguette" role="tablist" aria-label="Lingua dell'articolo" data-linguette hidden>
        <button type="button" class="linguetta" role="tab" id="linguetta-it" aria-controls="pannello-it" aria-selected="true" data-lingua="it">Italiano</button>
        <button type="button" class="linguetta" role="tab" id="linguetta-en" aria-controls="pannello-en" aria-selected="false" tabindex="-1" data-lingua="en">English
          <span class="small" data-stato-en><?= $v['en']['titolo'] !== '' ? ((int) $v['en']['pubblica'] ? '· pubblicata' : '· ferma') : '· vuota' ?></span></button>
      </div>
      <?= $lingua('it') ?>
      <?= $lingua('en') ?>
    </div>

    <aside class="editor-blog__lato stack" aria-label="Pubblicazione e dettagli">
      <section class="panel stack lato-blog" aria-labelledby="lb-pub">
        <h2 id="lb-pub" class="lato-blog__titolo">Pubblicazione</h2>
        <div class="field" style="margin:0">
          <label for="ed-data">Data e ora di uscita <span class="muted">(ora italiana)</span></label>
          <input id="ed-data" name="data" type="datetime-local" value="<?= Support::e($data) ?>" data-data aria-describedby="ed-data-aiuto">
          <p class="help" id="ed-data-aiuto" data-data-aiuto><?= $stato === 'pubblicato' ? 'La data che si legge sull\'articolo. Nel futuro, l\'articolo esce di nuovo a quell\'ora.' : 'Vuota: esce appena premi «Pubblica». Nel futuro: si programma ed esce da sola.' ?></p>
          <?php if ($stato !== 'pubblicato'): ?>
            <button type="button" class="btn btn--quiet btn--sm" style="padding:0" data-prossima="<?= Support::e($prossima->format('Y-m-d\TH:i')) ?>">Prossima uscita libera: <?= Support::e($giornoP . ' ' . (int) $prossima->format('j') . ' ' . mb_strtolower(Blog::nomeMese($prossima->format('Y-m'))) . ', ' . $prossima->format('H:i')) ?></button>
          <?php endif; ?>
        </div>
        <label class="check"><input type="checkbox" name="in_evidenza" value="1"<?= (int) $v['in_evidenza'] ? ' checked' : '' ?>> <span>In evidenza: sempre in cima al blog</span></label>
        <?php if ($a): ?>
          <ul class="lato-blog__link small">
            <?php if ($stato === 'pubblicato'): ?><li><a href="<?= b() . Blog::percorso('it', (string) $a['testi']['it']['slug']) ?>" target="_blank" rel="noopener">Vedi l'articolo sul sito <?= Icon::svg('external', 13) ?></a></li><?php endif; ?>
            <li><a href="<?= b() ?>/admin/blog/<?= $id ?>/revisioni">Revisioni (<?= (int) $revisioni ?>)</a></li>
            <li><button type="submit" form="f-duplica" class="link-bottone">Duplica come bozza</button></li>
            <li><button type="submit" form="f-cestina" class="link-bottone link-bottone--rosso" data-conferma="Spostare l'articolo nel cestino? Sparisce dal sito; lo puoi ripristinare.">Sposta nel cestino</button></li>
          </ul>
          <p class="tiny muted" style="margin:0">Creato il <?= Support::e(Blog::dataOra((string) $a['creato_il'])) ?> · modificato il <?= Support::e(Blog::dataOra((string) $a['aggiornato_il'])) ?></p>
        <?php endif; ?>
      </section>

      <section class="panel stack lato-blog" aria-labelledby="lb-cat">
        <h2 id="lb-cat" class="lato-blog__titolo">Categoria e tag</h2>
        <div class="field" style="margin:0"><label for="ed-cat">Categoria</label>
          <select id="ed-cat" name="categoria_id"><option value="0">Nessuna</option>
            <?php foreach ($categorie as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $v['categoria_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= Support::e($c['nome']) ?></option><?php endforeach; ?>
          </select>
          <p class="help"><a href="<?= b() ?>/admin/blog/categorie">Crea o cambia le categorie</a></p></div>
        <div class="field" style="margin:0"><label for="ed-tag">Tag <span class="muted">(separati da virgole)</span></label>
          <input id="ed-tag" name="tag" type="text" maxlength="600" value="<?= Support::e($v['tag']) ?>" data-tag-campo autocomplete="off">
          <?php if ($tuttiTag): ?><p class="help">Già usati: <?php foreach (array_slice($tuttiTag, 0, 30) as $t): ?><button type="button" class="chip-tag" data-tag="<?= Support::e($t) ?>"><?= Support::e($t) ?></button> <?php endforeach; ?></p><?php endif; ?>
        </div>
      </section>

      <section class="panel stack lato-blog" aria-labelledby="lb-img">
        <h2 id="lb-img" class="lato-blog__titolo">Immagine in evidenza</h2>
        <img class="lato-blog__foto" src="<?= Support::e($urlFoto((int) $v['immagine_id'])) ?>" alt="" data-anteprima-foto<?= $urlFoto((int) $v['immagine_id']) === '' ? ' hidden' : '' ?>>
        <div class="field" style="margin:0"><label for="ed-img">Dalla libreria</label>
          <select id="ed-img" name="immagine_id" data-scelta-foto data-immagine-evidenza><?= $opzioniFoto((int) $v['immagine_id']) ?></select></div>
        <div class="field" style="margin:0"><label for="ed-img-carica">Oppure caricane una nuova</label>
          <input id="ed-img-carica" type="file" accept="image/jpeg,image/png,image/webp" data-carica-foto aria-describedby="ed-img-aiuto">
          <p class="help" id="ed-img-aiuto">Orizzontale, almeno 1200 px di larghezza: è anche l'immagine dei link condivisi. Il testo alternativo si scrive nella <a href="<?= b() ?>/admin/blog/foto">libreria</a>.</p></div>
      </section>

      <section class="panel stack lato-blog" aria-labelledby="lb-ai" data-assistente>
        <h2 id="lb-ai" class="lato-blog__titolo"><?= Icon::svg('message', 18) ?> Assistente</h2>
        <?php if (!$assOk): ?>
          <p class="small muted" style="margin:0">Per farti aiutare a scrivere metti la chiave API di Anthropic in <a href="<?= b() ?>/admin/impostazioni#assistente">Impostazioni → Concierge AI</a>.</p>
        <?php else: ?>
          <p class="small muted" style="margin:0">Propone, non pubblica: rileggi sempre. Dove servirebbe un dato da controllare scrive <b>[da verificare: …]</b>, e finché ce n'è uno l'articolo non si pubblica.</p>
          <details class="lato-blog__bozza" data-ai-bozza<?= trim($v['it']['titolo']) === '' && !$v['it']['blocchi'] ? ' open' : '' ?>>
            <summary><b>Scrivi una bozza</b></summary>
            <div class="stack" style="gap:10px;margin-top:10px">
              <div class="field" style="margin:0"><label for="ai-arg">Argomento o titolo</label>
                <input id="ai-arg" name="argomento" type="text" maxlength="300" placeholder="Es. Come preparare il check-in autonomo"></div>
              <div class="field" style="margin:0"><label for="ai-scaletta">Scaletta <span class="muted">(facoltativa: i punti da toccare)</span></label>
                <textarea id="ai-scaletta" name="scaletta" rows="3" maxlength="3000"></textarea></div>
              <div class="field" style="margin:0"><label for="ai-lung">Lunghezza</label>
                <select id="ai-lung" name="lunghezza"><option value="breve">Breve (circa 600 parole)</option><option value="media" selected>Media (circa 1000 parole)</option><option value="lunga">Lunga (circa 1500 parole)</option></select></div>
              <div class="field" style="margin:0"><label for="ai-note">Note <span class="muted">(facoltative: tono, a chi parli, cosa evitare)</span></label>
                <input id="ai-note" name="note" type="text" maxlength="1000"></div>
              <button type="button" class="btn btn--sm" data-ai="bozza">Scrivi la bozza</button>
            </div>
          </details>
          <div class="lato-blog__ai-bottoni">
            <button type="button" class="btn btn--ghost btn--sm" data-ai="titoli">Proponi 5 titoli</button>
            <button type="button" class="btn btn--ghost btn--sm" data-ai="riassunto">Scrivi il riassunto</button>
            <button type="button" class="btn btn--ghost btn--sm" data-ai="seo">Titolo e descrizione per Google</button>
            <button type="button" class="btn btn--ghost btn--sm" data-ai="inglese">Traduci in inglese</button>
          </div>
          <div class="lato-blog__ai-esito" data-ai-esito aria-live="polite"></div>
        <?php endif; ?>
      </section>

      <section class="panel stack lato-blog" aria-labelledby="lb-chk" data-controllo hidden>
        <h2 id="lb-chk" class="lato-blog__titolo">Prima di pubblicare</h2>
        <ul class="controllo-blog" data-controllo-voci></ul>
      </section>
    </aside>
  </div>

  <?php /* I modelli dei blocchi (per «Aggiungi»): __L__ la lingua, __K__ la chiave. */ ?>
  <?php foreach (Blog::TIPI as $tipo => $nome): ?>
    <template data-modello="<?= $tipo ?>"><?= $blocco('__L__', '__K__', ['tipo' => $tipo]) ?></template>
  <?php endforeach; ?>
</form>
<?php if ($a): ?>
  <form method="post" action="<?= b() ?>/admin/blog/<?= $id ?>/duplica" id="f-duplica" hidden><?= Csrf::field() ?></form>
  <form method="post" action="<?= b() ?>/admin/blog/<?= $id ?>/cestina" id="f-cestina" hidden><?= Csrf::field() ?></form>
<?php endif; ?>
<script src="<?= MHW\av('/assets/blog-editor.js') ?>" defer></script>
