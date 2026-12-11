<?php
// Units. One apartment for now; the list form keeps the door open for more.
return [[
    'id' => 'appartamento',
    'ref' => 'ARA',
    'name' => ['it' => 'Anfiteatro Romano Assisi', 'en' => 'Anfiteatro Romano Assisi'],
    'type' => 'apartment',
    'occupancy' => ['standard' => null, 'max' => null],
    'bedrooms' => 1,
    'beds' => null,
    'bathrooms' => null,
    'size_m2' => null,
    'floor' => null,
    'rates' => [],          // per number of guests: [1 => …, 2 => …]
    'currency' => 'EUR',
    'hero' => 'camera',
    'gallery' => ['camera', 'ingresso', 'specchio-roccia', 'soggiorno', 'letto', 'cucina-portone', 'nicchia', 'bagno',
        'camera-como', 'cucina', 'finestra-cucina', 'brocca', 'credenza', 'salotto', 'portone', 'formella', 'testiera'],
    // Only what the client listed. Keys are translated in content/lang (amenities.*).
    'amenities' => [
        'kitchen' => [['pot', 'kitchen'], ['hob', 'hob'], ['fridge', 'fridge'], ['microwave', 'microwave'], ['cutlery', 'tableware']],
        'home' => [['wifi', 'wifi'], ['tv', 'tv'], ['washer', 'washer']],
        'position' => [['walk', 'centre'], ['parking', 'parking'], ['luggage', 'unload'], ['moon', 'quiet']],
    ],
]];
