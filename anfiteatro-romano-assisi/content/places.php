<?php
// Area guide. 'geo' = latitude, longitude from OpenStreetMap, used to place the numbered pins on the map.
// Walking minutes "from the door" only when the client gave them; null = to be confirmed.
$map = static fn (string $q): string => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q);
return [
    ['icon' => 'pin', 'name' => ['it' => 'Piazza del Comune', 'en' => 'Piazza del Comune'], 'minutes' => 3,
        'note' => ['it' => 'La piazza centrale di Assisi, attraverso vicoli in pietra.', 'en' => 'The main square of Assisi, reached through stone alleys.'],
        'map' => $map('Piazza del Comune, Assisi'), 'geo' => [43.07114, 12.61491]],
    ['icon' => 'parking', 'name' => ['it' => 'Piazza Matteotti', 'en' => 'Piazza Matteotti'], 'minutes' => null,
        'near' => true,
        'note' => ['it' => 'Ampio parcheggio pubblico e fermate degli autobus.', 'en' => 'Large public car park and bus stops.'],
        'map' => $map('Piazza Matteotti, Assisi'), 'geo' => [43.07026, 12.61934]],
    ['icon' => 'arch', 'name' => ['it' => 'Anfiteatro Romano', 'en' => 'Roman Amphitheatre'], 'minutes' => 0,
        'note' => ['it' => 'I secolo d.C.: la sua ellisse si legge ancora nelle strade, nei giardini e nelle case.', 'en' => '1st century AD: its ellipse still shows in the streets, gardens and houses.'],
        'map' => $map('Anfiteatro Romano, Assisi'), 'geo' => [43.07104, 12.62040]],
    ['icon' => 'pin', 'name' => ['it' => 'Rocca Maggiore', 'en' => 'Rocca Maggiore'], 'minutes' => null,
        'note' => ['it' => 'Il quartiere si trova tra le due rocche.', 'en' => 'The neighbourhood lies between the two fortresses.'],
        'map' => $map('Rocca Maggiore, Assisi'), 'geo' => [43.07337, 12.61515]],
    ['icon' => 'pin', 'name' => ['it' => 'Rocca Minore', 'en' => 'Rocca Minore'], 'minutes' => null,
        'note' => ['it' => 'L’altra rocca, sul lato opposto del quartiere.', 'en' => 'The other fortress, on the opposite side of the neighbourhood.'],
        'map' => $map('Rocca Minore, Assisi'), 'geo' => [43.07085, 12.62294]],
];
