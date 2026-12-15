<?php
/**
 * Full-width map of the historic centre. The drawing is a self-hosted SVG made from OpenStreetMap data
 * (tools/build-map.php); the pins are drawn here, in the same coordinates, from content/places.php.
 * Nothing is loaded from a map service. On narrow screens the map keeps its size and scrolls sideways.
 */
$m = $app->baseContent('map');
['west' => $w, 'east' => $e, 'south' => $s, 'north' => $n] = $m['bbox'];
[$W, $H] = $m['size'];
$at = static fn (array $geo): array => [round(($geo[1] - $w) / ($e - $w) * $W, 1), round(($n - $geo[0]) / ($n - $s) * $H, 1)];
// Where a label sits beside a pin of radius $r.
$label = static function (string $side, float $x, float $y, float $r): array {
    return match ($side) {
        'left' => [$x - $r - 12, $y + 9, 'end'],
        'above' => [$x, $y - $r - 16, 'middle'],
        'below' => [$x, $y + $r + 32, 'middle'],
        default => [$x + $r + 12, $y + 9, 'start'],
    };
};
$places = array_values(array_filter($app->content('places'), static fn (array $p): bool => isset($p['geo'])));
$home = null;
foreach ($places as $i => $place) {
    if ($place['minutes'] === 0) {
        $home = $at($place['geo']);
    }
}
// 200 metres in drawing units, for the scale bar.
$metres = 200 * $W / (($e - $w) * 111320 * cos(deg2rad(($n + $s) / 2)));
?>
<section class="map-section" aria-labelledby="map-title">
  <div class="wrap section-head map-section__head">
    <h2 class="display-l reveal" id="map-title"><?= e(t('home.map_title')) ?></h2>
    <p class="brace reveal"><?= e(t('home.map_tag')) ?></p>
    <p class="lead measure reveal"><?= e(t('home.map_text')) ?></p>
  </div>
  <div class="map" data-map>
    <div class="map__scroll" tabindex="0" role="region" aria-label="<?= e(t('home.map_scroll')) ?>"<?= $home ? ' data-focus="' . round($home[0] / $W, 3) . '"' : '' ?>>
      <div class="map__inner">
        <img class="map__base" src="<?= e(asset('img/map/assisi.svg')) ?>" width="<?= $W ?>" height="<?= $H ?>" alt="" loading="lazy" decoding="async">
        <svg class="map__pins" viewBox="0 0 <?= $W ?> <?= $H ?>" preserveAspectRatio="xMidYMid slice" role="img" aria-labelledby="map-svg-title" focusable="false">
          <title id="map-svg-title"><?= e(t('home.map_label')) ?></title>
          <?php foreach ($m['landmarks'] as $mark): [$x, $y] = $at($mark['geo']); [$lx, $ly, $anchor] = $label($mark['label'], $x, $y, 7); ?>
          <g class="landmark">
            <rect class="landmark__dot" x="<?= $x - 6 ?>" y="<?= $y - 6 ?>" width="12" height="12" transform="rotate(45 <?= $x ?> <?= $y ?>)"/>
            <text class="landmark__name" x="<?= $lx ?>" y="<?= $ly - 3 ?>" text-anchor="<?= $anchor ?>"><?= e(mb_strtoupper(loc($mark['name']))) ?></text>
          </g>
          <?php endforeach; ?>
          <?php foreach ($places as $i => $place): [$x, $y] = $at($place['geo']); $isHome = $place['minutes'] === 0; $r = $isHome ? 28 : 19;
            // The house's pin stands on a stem, so the ellipse of the amphitheatre under it stays visible.
            [$lx, $ly, $anchor] = $label($m['place_labels'][$i] ?? 'right', $x, $isHome ? $y - 84 : $y, $r); ?>
          <g class="pin<?= $isHome ? ' pin--home' : '' ?>" transform="translate(<?= $x ?> <?= $y ?>)">
            <?php if ($isHome): ?><circle class="pin__pulse" r="30"/><circle class="pin__ring" r="30"/><?php endif; ?>
            <g class="pin__drop">
              <?php if ($isHome): ?>
              <line class="pin__stem" x1="0" y1="-4" x2="0" y2="-56"/>
              <circle class="pin__foot" r="5"/>
              <circle class="pin__disc" cy="-84" r="<?= $r ?>"/>
              <?= str_replace('width="64" height="86"', 'x="-13" y="-101.5" width="26" height="35"', brand_mark('pin__mark')) ?>
              <?php else: ?>
              <circle class="pin__disc" r="<?= $r ?>"/>
              <text class="pin__num" y="7" text-anchor="middle"><?= $i + 1 ?></text>
              <?php endif; ?>
            </g>
          </g>
          <text class="pin__name<?= $isHome ? ' pin__name--home' : '' ?>" x="<?= $lx ?>" y="<?= $ly ?>" text-anchor="<?= $anchor ?>"><?= e(loc($place['name'])) ?></text>
          <?php if ($isHome): ?><text class="pin__here" x="<?= $lx ?>" y="<?= $ly - 34 ?>" text-anchor="<?= $anchor ?>"><?= e(mb_strtoupper(t('area.here'))) ?></text><?php endif; ?>
          <?php endforeach; ?>
          <g class="map__scale" transform="translate(<?= round($W - 64 - $metres, 1) ?> <?= $H - 92 ?>)">
            <path d="M0 0V10H<?= round($metres, 1) ?>V0"/>
            <text x="<?= round($metres / 2, 1) ?>" y="-10" text-anchor="middle"><?= e(t('home.map_scale')) ?></text>
          </g>
          <g class="map__north" transform="translate(<?= $W - 72 ?> 78)">
            <path d="M0 -30L12 8L0 0L-12 8Z"/>
            <text y="36" text-anchor="middle">N</text>
          </g>
        </svg>
      </div>
    </div>
    <div class="map__card">
      <h3 class="micro"><?= e(t('home.map_key')) ?></h3>
      <ol class="map__key">
        <?php foreach ($places as $i => $place): ?>
        <li<?= $place['minutes'] === 0 ? ' class="is-home"' : '' ?>>
          <span class="map__num" aria-hidden="true"><?= $place['minutes'] === 0 ? brand_mark('map__num-mark') : $i + 1 ?></span>
          <span class="map__place"><?= e(loc($place['name'])) ?></span>
          <span class="map__time">
            <?php if ($place['minutes'] === 0): ?><?= e(t('area.here')) ?>
            <?php elseif ($place['minutes'] !== null): ?><?= e(t('area.minutes', [], $place['minutes'])) ?>
            <?php elseif (!empty($place['near'])): ?><?= e(t('area.near')) ?>
            <?php else: ?><?= tbc() ?><?php endif; ?>
          </span>
        </li>
        <?php endforeach; ?>
      </ol>
      <a class="btn" href="<?= e($m['osm']) ?>" rel="noopener external"><?= e(t('home.map_open')) ?> <?= icon('arrow') ?><span class="sr-only"> (<?= e(t('common.external')) ?>)</span></a>
    </div>
    <p class="map__credit"><a href="https://www.openstreetmap.org/copyright" rel="noopener external"><?= e(t('home.map_credit')) ?><span class="sr-only"> (<?= e(t('common.external')) ?>)</span></a></p>
  </div>
</section>
