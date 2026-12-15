<?php
// The map of the home page: the area drawn (degrees) and the landmarks named on it.
// The drawing itself is public/assets/img/map/assisi.svg, made by tools/build-map.php from OpenStreetMap data
// (© OpenStreetMap contributors, ODbL): self-hosted, so no map service sees the visitors.
// The numbered pins are the places of content/places.php, at their 'geo'.
return [
    'bbox' => ['west' => 12.6025, 'east' => 12.6265, 'south' => 43.0655, 'north' => 43.0765],
    'size' => [1600, 1004], // width × height of the drawing; height = width × lat span ÷ (lon span × cos(latitude))
    // Where each place's name sits beside its pin, in the order of content/places.php.
    'place_labels' => ['left', 'below', 'right', 'right', 'right'],
    'landmarks' => [
        ['name' => ['it' => 'Basilica di San Francesco', 'en' => 'Basilica of St Francis'], 'geo' => [43.07485, 12.60572], 'label' => 'right'],
        ['name' => ['it' => 'Basilica di Santa Chiara', 'en' => 'Basilica of St Clare'], 'geo' => [43.06883, 12.61713], 'label' => 'right'],
        ['name' => ['it' => 'Cattedrale di San Rufino', 'en' => 'San Rufino Cathedral'], 'geo' => [43.07035, 12.61772], 'label' => 'left'],
    ],
    'osm' => 'https://www.openstreetmap.org/?mlat=43.07104&mlon=12.62040#map=17/43.0712/12.6175',
];
