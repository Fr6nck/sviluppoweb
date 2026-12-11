<?php
// Area guide. Walking minutes "from the door" only when the client gave them; null = to be confirmed.
$map = static fn (string $q): string => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q);
return [
    ['icon' => 'pin', 'name' => ['it' => 'Piazza del Comune', 'en' => 'Piazza del Comune'], 'minutes' => 3,
        'note' => ['it' => 'La piazza centrale di Assisi, attraverso vicoli in pietra.', 'en' => 'The main square of Assisi, reached through stone alleys.'],
        'map' => $map('Piazza del Comune, Assisi')],
    ['icon' => 'parking', 'name' => ['it' => 'Piazza Matteotti', 'en' => 'Piazza Matteotti'], 'minutes' => null,
        'near' => true,
        'note' => ['it' => 'Ampio parcheggio pubblico e fermate degli autobus.', 'en' => 'Large public car park and bus stops.'],
        'map' => $map('Piazza Matteotti, Assisi')],
    ['icon' => 'arch', 'name' => ['it' => 'Anfiteatro Romano', 'en' => 'Roman Amphitheatre'], 'minutes' => 0,
        'note' => ['it' => 'I secolo d.C.: la sua ellisse si legge ancora nelle strade, nei giardini e nelle case.', 'en' => '1st century AD: its ellipse still shows in the streets, gardens and houses.'],
        'map' => $map('Anfiteatro Romano, Assisi')],
    ['icon' => 'pin', 'name' => ['it' => 'Rocca Maggiore', 'en' => 'Rocca Maggiore'], 'minutes' => null,
        'note' => ['it' => 'Il quartiere si trova tra le due rocche.', 'en' => 'The neighbourhood lies between the two fortresses.'],
        'map' => $map('Rocca Maggiore, Assisi')],
    ['icon' => 'pin', 'name' => ['it' => 'Rocca Minore', 'en' => 'Rocca Minore'], 'minutes' => null,
        'note' => ['it' => 'L’altra rocca, sul lato opposto del quartiere.', 'en' => 'The other fortress, on the opposite side of the neighbourhood.'],
        'map' => $map('Rocca Minore, Assisi')],
];
