<?php
declare(strict_types=1);

namespace App\Admin;

use App\Storage\ContentOverrides;

/**
 * Every editable field: path in the content file, label, type, limits and help.
 * Types: text, tel, digits, email, url, time, int, money, coord, ltext (one line per language),
 * lprose (a paragraph per language).
 */
final class Schema
{
    /** @return list<array{id: string, title: string, fields: list<array<string, mixed>>}> */
    public static function house(): array
    {
        return [
            ['id' => 'contatti', 'title' => 'Contatti', 'fields' => [
                ['path' => 'contacts.phone', 'label' => 'Telefono', 'type' => 'tel', 'help' => 'Con il prefisso internazionale, per esempio +39 333 1234567.'],
                ['path' => 'contacts.whatsapp', 'label' => 'WhatsApp', 'type' => 'digits', 'help' => 'Solo cifre, con il prefisso del paese e senza il +: per esempio 393331234567.'],
                ['path' => 'contacts.email', 'label' => 'E-mail', 'type' => 'email'],
                ['path' => 'contacts.instagram', 'label' => 'Instagram (link)', 'type' => 'url', 'optional' => true],
                ['path' => 'contacts.facebook', 'label' => 'Facebook (link)', 'type' => 'url', 'optional' => true],
            ]],
            ['id' => 'indirizzo', 'title' => 'Indirizzo', 'fields' => [
                ['path' => 'address.street', 'label' => 'Via e numero civico', 'type' => 'text'],
                ['path' => 'address.postcode', 'label' => 'CAP', 'type' => 'text', 'max' => 10],
                ['path' => 'geo.lat', 'label' => 'Latitudine', 'type' => 'coord', 'min' => -90, 'max' => 90, 'optional' => true, 'help' => 'Per esempio 43.0712. Serve per la mappa e per Google.'],
                ['path' => 'geo.lng', 'label' => 'Longitudine', 'type' => 'coord', 'min' => -180, 'max' => 180, 'optional' => true],
            ]],
            ['id' => 'ospitalita', 'title' => 'Chi ospita e dati legali', 'fields' => [
                ['path' => 'owner', 'label' => 'Nome di chi ospita', 'type' => 'text', 'help' => 'Il nome che gli ospiti leggono sul sito.'],
                ['path' => 'legal_name', 'label' => 'Titolare (nome o ragione sociale)', 'type' => 'text'],
                ['path' => 'tax_id', 'label' => 'Partita IVA o codice fiscale', 'type' => 'text', 'max' => 20],
                ['path' => 'legal.privacy_controller', 'label' => 'Titolare del trattamento dei dati', 'type' => 'text', 'help' => 'Nome e recapito, come deve comparire nella pagina Privacy.'],
            ]],
            ['id' => 'soggiorno', 'title' => 'Orari e soggiorno', 'fields' => [
                ['path' => 'stay.checkin_from', 'label' => 'Check-in dalle', 'type' => 'time'],
                ['path' => 'stay.checkin_to', 'label' => 'Check-in fino alle', 'type' => 'time', 'optional' => true],
                ['path' => 'stay.checkout_by', 'label' => 'Check-out entro le', 'type' => 'time'],
                ['path' => 'stay.min_nights', 'label' => 'Soggiorno minimo (notti)', 'type' => 'int', 'min' => 1, 'max' => 30, 'help' => 'È la regola applicata davvero alle richieste dal sito.'],
            ]],
            ['id' => 'imposta', 'title' => 'Imposta di soggiorno', 'fields' => [
                ['path' => 'stay.tourist_tax.amount', 'label' => 'Importo a persona per notte (€)', 'type' => 'money'],
                ['path' => 'stay.tourist_tax.max_nights', 'label' => 'Numero massimo di notti tassate', 'type' => 'int', 'min' => 1, 'max' => 30, 'optional' => true],
                ['path' => 'stay.tourist_tax.exempt_under', 'label' => 'Esenti sotto gli anni', 'type' => 'int', 'min' => 1, 'max' => 18, 'optional' => true],
            ]],
            ['id' => 'regole', 'title' => 'Regole della casa', 'fields' => [
                ['path' => 'stay.children', 'label' => 'Bambini', 'type' => 'ltext'],
                ['path' => 'stay.pets', 'label' => 'Animali', 'type' => 'ltext'],
                ['path' => 'stay.smoking', 'label' => 'Fumo', 'type' => 'ltext'],
                ['path' => 'stay.languages', 'label' => 'Lingue parlate', 'type' => 'ltext'],
                ['path' => 'stay.documents', 'label' => 'Documenti all’arrivo', 'type' => 'ltext'],
                ['path' => 'stay.accessibility', 'label' => 'Accessibilità e scale', 'type' => 'ltext'],
                ['path' => 'stay.cancellation', 'label' => 'Cancellazione', 'type' => 'lprose', 'optional' => true, 'help' => 'Compare nel sito solo quando è scritta.'],
            ]],
        ];
    }

    /** @return list<array{id: string, title: string, fields: list<array<string, mixed>>}> */
    public static function unit(bool $super, int $capacity): array
    {
        $rates = [];
        for ($guests = 1; $guests <= $capacity; $guests++) {
            $rates[] = ['path' => "rates.$guests", 'label' => $guests === 1 ? 'Tariffa a notte per 1 ospite (€)' : "Tariffa a notte per $guests ospiti (€)", 'type' => 'money',
                'help' => 'Vuota = non ancora venduta a questo numero di persone.'];
        }
        return [
            ['id' => 'dati', 'title' => 'Dati dell’alloggio', 'fields' => array_merge(
                $super ? [['path' => 'occupancy.max', 'label' => 'Numero massimo di ospiti', 'type' => 'int', 'min' => 1, 'max' => 6,
                    'help' => 'Abbassandolo si tolgono le tariffe oltre il nuovo massimo; alzandolo compaiono nuovi campi tariffa.']] : [],
                [
                    ['path' => 'bedrooms', 'label' => 'Camere', 'type' => 'int', 'min' => 1, 'max' => 6],
                    ['path' => 'beds', 'label' => 'Letti', 'type' => 'int', 'min' => 1, 'max' => 8],
                    ['path' => 'bathrooms', 'label' => 'Bagni', 'type' => 'int', 'min' => 1, 'max' => 4],
                    ['path' => 'size_m2', 'label' => 'Superficie (m²)', 'type' => 'int', 'min' => 10, 'max' => 400],
                ],
            )],
            ['id' => 'tariffe', 'title' => 'Tariffe per numero di ospiti', 'fields' => $rates,
                'empty' => 'Per inserire le tariffe serve prima il numero massimo di ospiti' . ($super ? '.' : ': lo imposta l’agenzia.')],
        ];
    }

    /**
     * Everything still unknown, for "Da completare".
     * @return list<array{label: string, url: string}>
     */
    public static function missing(array $settings, array $unit): array
    {
        $out = [];
        foreach (self::house() as $section) {
            foreach ($section['fields'] as $field) {
                if (empty($field['optional']) && ContentOverrides::get($settings, $field['path']) === null) {
                    $out[] = ['label' => $section['title'] . ': ' . $field['label'], 'url' => '/admin/casa#' . $section['id']];
                }
            }
        }
        $capacity = $unit['occupancy']['max'];
        foreach (self::unit(true, (int) $capacity) as $section) {
            foreach ($section['fields'] as $field) {
                if (ContentOverrides::get($unit, $field['path']) === null) {
                    $out[] = ['label' => 'Alloggio: ' . $field['label'], 'url' => '/admin/alloggio#' . $section['id']];
                }
            }
        }
        if ($capacity === null) {
            $out[] = ['label' => 'Alloggio: tariffe per numero di ospiti', 'url' => '/admin/alloggio#tariffe'];
        }
        return $out;
    }
}
