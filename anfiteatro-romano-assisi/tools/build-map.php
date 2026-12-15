<?php
declare(strict_types=1);
// Draws the map of the historic centre as one SVG in the colours of the site, from OpenStreetMap data.
//   php tools/build-map.php [extract.osm]
// Without a file it downloads the area once from the OpenStreetMap API (a single request, as their policy asks).
// Only the drawing is published: streets, buildings, walls and green areas; no names, no tiles, no third-party
// requests from the visitors' browsers. Data © OpenStreetMap contributors, ODbL: the credit is shown under the map.
$root = dirname(__DIR__);
$map = require $root . '/content/map.php';
['west' => $w, 'east' => $e, 'south' => $s, 'north' => $n] = $map['bbox'];
[$W, $H] = $map['size'];
$expected = $W * ($n - $s) / (($e - $w) * cos(deg2rad(($n + $s) / 2)));
if (abs($expected - $H) > 2) {
    fwrite(STDERR, "content/map.php: height should be " . round($expected) . " for this area\n");
    exit(1);
}

$file = $argv[1] ?? null;
if ($file === null) {
    $file = sys_get_temp_dir() . '/assisi-map.osm';
    $url = sprintf('https://api.openstreetmap.org/api/0.6/map?bbox=%F,%F,%F,%F', $w - .002, $s - .002, $e + .002, $n + .002);
    $ctx = stream_context_create(['http' => ['header' => "User-Agent: boutique-site-map-build/1.0\r\n", 'timeout' => 120]]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data === false || !str_contains($data, '<osm')) {
        fwrite(STDERR, "Download failed: pass an extract (.osm) as argument\n");
        exit(1);
    }
    file_put_contents($file, $data);
}
$xml = simplexml_load_file($file);
if ($xml === false) {
    fwrite(STDERR, "Not an OSM file: $file\n");
    exit(1);
}

$x = static fn (float $lon): float => ($lon - $w) / ($e - $w) * $W;
$y = static fn (float $lat): float => ($n - $lat) / ($n - $s) * $H;
$nodes = [];
foreach ($xml->node as $node) {
    $nodes[(string) $node['id']] = [round($x((float) $node['lon']), 1), round($y((float) $node['lat']), 1)];
}

// Layers, bottom to top. Each way goes to the first layer that wants it; each layer is one <path>.
$layers = [
    'green'    => ['fill' => '#bec0a9', 'test' => fn ($t) => in_array($t['landuse'] ?? '', ['forest', 'orchard', 'grass', 'meadow', 'vineyard', 'farmland', 'flowerbed'], true)
        || in_array($t['natural'] ?? '', ['wood', 'scrub', 'grassland'], true) || in_array($t['leisure'] ?? '', ['park', 'garden', 'pitch'], true)],
    'square'   => ['fill' => '#ecede0', 'test' => fn ($t) => ($t['place'] ?? '') === 'square' || (isset($t['highway']) && ($t['area'] ?? '') === 'yes')],
    'building' => ['fill' => '#a6a898', 'test' => fn ($t) => isset($t['building'])],
    'path'     => ['stroke' => '#ecede0', 'width' => 1.6, 'dash' => '4 4', 'test' => fn ($t) => in_array($t['highway'] ?? '', ['footway', 'path', 'track', 'steps', 'cycleway'], true)],
    'lane'     => ['stroke' => '#ecede0', 'width' => 3.4, 'test' => fn ($t) => in_array($t['highway'] ?? '', ['pedestrian', 'living_street', 'service'], true)],
    'street'   => ['stroke' => '#f6f7ec', 'width' => 4.6, 'test' => fn ($t) => in_array($t['highway'] ?? '', ['residential', 'unclassified', 'tertiary'], true)],
    'road'     => ['stroke' => '#f6f7ec', 'width' => 6.4, 'test' => fn ($t) => in_array($t['highway'] ?? '', ['secondary', 'primary'], true)],
    'wall'     => ['stroke' => '#9c3f2a', 'width' => 2.4, 'dash' => '10 5', 'test' => fn ($t) => ($t['barrier'] ?? '') === 'city_wall'],
    // The street that still follows the ellipse of the Roman amphitheatre: the one line in the colour of the house.
    'ellipse'  => ['stroke' => '#9c3f2a', 'width' => 6, 'test' => fn ($t) => ($t['name'] ?? '') === 'Via Anfiteatro Romano'],
];
$d = array_fill_keys(array_keys($layers), '');
foreach ($xml->way as $way) {
    $tags = [];
    foreach ($way->tag as $tag) {
        $tags[(string) $tag['k']] = (string) $tag['v'];
    }
    $pts = [];
    foreach ($way->nd as $nd) {
        if (isset($nodes[(string) $nd['ref']])) {
            $pts[] = $nodes[(string) $nd['ref']];
        }
    }
    if (count($pts) < 2) {
        continue;
    }
    // Far outside the drawing: skip (anything partly inside is kept; the viewBox cuts it).
    $xs = array_column($pts, 0);
    $ys = array_column($pts, 1);
    if (max($xs) < -50 || min($xs) > $W + 50 || max($ys) < -50 || min($ys) > $H + 50) {
        continue;
    }
    $done = false;
    foreach ($layers as $name => $layer) {
        // A way is drawn by the first layer that wants it; the ellipse is drawn again on top.
        if (!$layer['test']($tags) || ($name !== 'ellipse' && $done)) {
            continue;
        }
        $done = true;
        $closed = isset($layer['fill']);
        $path = 'M' . implode('L', array_map(static fn (array $p): string => $p[0] . ' ' . $p[1], $pts)) . ($closed ? 'Z' : '');
        $d[$name] .= str_replace('.0 ', ' ', str_replace('.0L', 'L', $path));
    }
}

$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $W . ' ' . $H . '" width="' . $W . '" height="' . $H . '">'
    . '<rect width="' . $W . '" height="' . $H . '" fill="#cbccc2"/>';
foreach ($layers as $name => $layer) {
    if ($d[$name] === '') {
        continue;
    }
    $svg .= isset($layer['fill'])
        ? '<path fill="' . $layer['fill'] . '" d="' . $d[$name] . '"/>'
        : '<path fill="none" stroke="' . $layer['stroke'] . '" stroke-width="' . $layer['width'] . '" stroke-linecap="round" stroke-linejoin="round"'
            . (isset($layer['dash']) ? ' stroke-dasharray="' . $layer['dash'] . '"' : '') . ' d="' . $d[$name] . '"/>';
}
$svg .= '</svg>';
@mkdir($root . '/public/assets/img/map', 0775, true);
file_put_contents($root . '/public/assets/img/map/assisi.svg', $svg);
echo 'map drawn: ' . round(strlen($svg) / 1024) . " KB\n";
