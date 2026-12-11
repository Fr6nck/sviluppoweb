<?php
// The business. null = not confirmed by the client yet: the site shows "[da confermare]"
// and never a guessed value. Fill these in as the client answers (see README, "To be confirmed").
return [
    'name' => 'Anfiteatro Romano Assisi',
    'legal_name' => null,
    'tax_id' => null,
    'owner' => null, // who hosts: first name used in the copy
    'address' => [
        'street' => null,
        'postcode' => null,
        'town' => 'Assisi',
        'province' => 'PG',
        'region' => 'Umbria',
        'country' => 'IT',
        'district' => 'Piazza Nova',
    ],
    'contacts' => [
        'phone' => null,     // international format, e.g. +39 …
        'whatsapp' => null,  // digits only, with country code
        'email' => null,
        'instagram' => null,
        'facebook' => null,
    ],
    'stay' => [
        'checkin_from' => null,
        'checkin_to' => null,
        'checkout_by' => null,
        'min_nights' => null,
        'tourist_tax' => null, // ['amount' => € per person per night, 'max_nights' => …, 'exempt_under' => years]
        'cancellation' => ['it' => null, 'en' => null],
        'pets' => null,
        'smoking' => null,
        'children' => null,
        'languages' => null,
        'documents' => null,
        'accessibility' => null,
    ],
    'legal' => [
        'cin' => 'IT054001C26E019160',
        'privacy_controller' => null,
    ],
    'geo' => null, // ['lat' => …, 'lng' => …] — needs the exact address
    'reviews' => [], // per platform: score, count, url — only when verified by the client
    'show_prices_publicly' => false,
];
