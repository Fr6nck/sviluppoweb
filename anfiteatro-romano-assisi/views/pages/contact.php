<?php $c = $app->setting('contacts'); $f = fn (array $d) => $view->partial('field', $d + ['errors' => $errors, 'old' => $old]); ?>
<section class="page-head section--bone">
  <div class="wrap">
    <p class="micro"><?= e(t('contact.kicker')) ?></p>
    <h1 class="display-xl"><?= e(t('contact.title')) ?></h1>
    <p class="brace"><?= e(t('contact.tag')) ?></p>
  </div>
</section>
<section class="section section--bone section--tight">
  <div class="wrap contact-grid">
    <div>
      <h2 class="title"><?= e(t('contact.lines_title')) ?></h2>
      <dl class="datalist">
        <div><dt><?= e(t('contact.phone')) ?></dt><dd><?= $c['phone'] ? '<a class="link" href="tel:' . e(preg_replace('/[^+\d]/', '', $c['phone'])) . '">' . e($c['phone']) . '</a>' : tbc() ?></dd></div>
        <div><dt>WhatsApp</dt><dd><?= $c['whatsapp'] ? '<a class="link" href="https://wa.me/' . e($c['whatsapp']) . '" rel="noopener">' . e(t('contact.whatsapp_cta')) . '</a>' : tbc() ?></dd></div>
        <div><dt><?= e(t('contact.email')) ?></dt><dd><?= $c['email'] ? '<a class="link" href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : tbc() ?></dd></div>
        <div><dt><?= e(t('footer.address')) ?></dt><dd><?= val($app->setting('address.street')) ?><br><?= e(t('footer.where_text')) ?></dd></div>
      </dl>
    </div>
    <div id="form">
      <h2 class="title"><?= e(t('contact.form_title')) ?></h2>
      <?php if ($sent): ?>
      <div class="alert alert--ok" role="status"><strong><?= e(t('contact.sent_title')) ?></strong> <?= e(t('contact.sent_text')) ?></div>
      <?php else: ?>
      <?php if ($errors): ?><div class="alert alert--error" role="alert"><?= e(t('form.fix')) ?></div><?php endif; ?>
      <form class="form" method="post" action="<?= e(route('contact')) ?>#form" novalidate>
        <?= $f(['name' => 'subject', 'label' => t('contact.subject'), 'type' => 'select', 'options' => $app->translator()->raw('contact.subjects')]) ?>
        <?= $f(['name' => 'name', 'label' => t('form.name'), 'autocomplete' => 'name', 'max' => 120]) ?>
        <?= $f(['name' => 'email', 'label' => t('form.email'), 'type' => 'email', 'autocomplete' => 'email']) ?>
        <?= $f(['name' => 'phone', 'label' => t('form.phone'), 'type' => 'tel', 'autocomplete' => 'tel', 'required' => false, 'max' => 40]) ?>
        <?= $f(['name' => 'message', 'label' => t('form.message'), 'type' => 'textarea', 'help' => t('form.message_help')]) ?>
        <?= $view->partial('form-common', ['errors' => $errors]) ?>
        <button class="btn btn--ink" type="submit"><?= e(t('contact.submit')) ?> <?= icon('arrow') ?></button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</section>
