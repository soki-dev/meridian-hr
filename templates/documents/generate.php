<?php use Meridian\Core\Csrf; ?>
<p><a class="link" href="/employees/<?= (int)$employeeId ?>#documents">← <?= e(t('globe.profile')) ?></a></p>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('documents.preview')) ?></h2>
    <?php if (str_contains($html, '<mark>')): ?><p class="warn"><?= e(t('documents.missing_values')) ?></p><?php endif; ?>
    <article class="paper"><?= $html /* bereits maskiert in DocumentTemplates::render */ ?></article>
  </section>
  <section class="panel">
    <h2><?= e(t('documents.adjust')) ?></h2>
    <form method="post" action="/employees/<?= (int)$employeeId ?>/generate?template=<?= (int)$tpl['id'] ?>" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('documents.body')) ?><textarea name="body" rows="14" class="mono"><?= e($body) ?></textarea></label>
      <button class="btn"><?= e(t('documents.refresh')) ?></button>
      <label class="check"><input type="checkbox" name="visible" value="1"> <?= e(t('documents.visible_to_employee')) ?></label>
      <button class="btn btn--primary" name="save" value="1"><?= e(t('documents.save_to_file')) ?></button>
      <small class="muted"><?= e(t('documents.adjust_hint')) ?></small>
    </form>
  </section>
</div>
