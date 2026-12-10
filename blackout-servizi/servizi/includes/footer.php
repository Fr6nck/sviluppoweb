<?php
defined('BLACKOUT') || exit;
$ft = $C['footer'];
$assist = (string) $C['general']['email_assistenza'];
?>
<!-- FOOTER -->
<footer class="footer" id="footer">
  <div class="container footer__inner">
    <div class="footer__cols">
<?php foreach ([['col1_title', 'col1'], ['col2_title', 'col2']] as [$tk, $lk]): if ($ft[$lk]): ?>
      <div class="footer__col"><p class="footer__h"><?= tx($ft[$tk]) ?></p><?php foreach ($ft[$lk] as $l): ?><a href="<?= e($l['href']) ?>"><?= tx($l['label']) ?></a><?php endforeach; ?></div>
<?php endif; endforeach; ?>
    </div>
    <div class="footer__legal">
      <p><?= tx($ft['legal']) ?></p>
<?php if ($assist !== ''): ?>
      <p><?php if (filter_var($assist, FILTER_VALIDATE_EMAIL)): ?><a class="footer__mail" href="mailto:<?= e($assist) ?>"><?= e($assist) ?></a><?php else: ?><?= e($assist) ?><?php endif; ?></p>
<?php endif; ?>
      <a href="<?= e($C['general']['privacy_url']) ?>"><?= tx($ft['privacy_label']) ?></a>
    </div>
  </div>
  <div class="grid36 footer__pixels" aria-hidden="true"><?= pixel_cells(footer_dissolve()) ?></div>
</footer>

</div>
</body>
</html>
