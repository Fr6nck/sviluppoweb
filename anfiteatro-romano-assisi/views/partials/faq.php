<div class="faq">
<?php foreach ($app->content('faq') as $item): ?>
  <details class="reveal">
    <summary><span><?= e(loc($item['q'])) ?></span><span class="faq__mark" aria-hidden="true"></span></summary>
    <p><?= e(loc($item['a'])) ?></p>
  </details>
<?php endforeach; ?>
</div>
