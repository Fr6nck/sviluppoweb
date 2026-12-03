<?php
defined('BLACKOUT') || exit;
$assist = (string) $config['email_assistenza'];
?>
<!-- FOOTER -->
<footer class="footer">
  <div class="container footer__inner">
    <div class="footer__cols">
      <div class="footer__col"><p class="footer__h">Servizi</p><a href="#servizi">Trovare i clienti</a><a href="#servizi">Contattare e seguire</a><a href="#servizi">Restare presenti</a></div>
      <div class="footer__col"><p class="footer__h">Blackout</p><a href="#metodo">Metodo</a><a href="#soluzioni">Soluzioni</a><a href="#contatti">Contatti</a></div>
    </div>
    <div class="footer__legal">
      <p>© <?= date('Y') ?> Blackout · <?= c('ragione_sociale') ?> · <?= c('piva') ?></p>
      <p><?php if (filter_var($assist, FILTER_VALIDATE_EMAIL)): ?><a class="footer__mail" href="mailto:<?= e($assist) ?>"><?= e($assist) ?></a><?php else: ?><?= e($assist) ?><?php endif; ?></p>
      <a href="<?= c('privacy_url') ?>">Privacy</a>
    </div>
  </div>
  <div class="grid36 footer__pixels" aria-hidden="true"><?= pixel_cells(footer_dissolve()) ?></div>
  <p class="footer__word" aria-hidden="true">BLACKOUT</p>
</footer>

</div>
</body>
</html>
