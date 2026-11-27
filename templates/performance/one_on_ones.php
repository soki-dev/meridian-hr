<?php use Meridian\Core\Csrf; $editRow = null; foreach ($rows as $x) { if ((int)$x['id'] === $edit) { $editRow = $x; } } ?>
<p><a class="link" href="/performance">← <?= e(t('nav.performance')) ?></a></p>
<div class="grid">
  <section class="panel span-2">
    <?php foreach ($rows as $r): ?>
      <article class="oneonone">
        <div class="row"><strong class="grow"><?= e(fmt_date($r['meeting_date'])) ?></strong><a class="btn btn--sm" href="?employee=<?= (int)$eid ?>&edit=<?= (int)$r['id'] ?>#form"><?= e(t('common.edit')) ?></a></div>
        <?php if ($r['shared_notes']): ?><p><?= nl2br(e($r['shared_notes'])) ?></p><?php endif; ?>
        <?php if ($r['action_items']): ?><p class="muted"><strong><?= e(t('oo.actions')) ?>:</strong><br><?= nl2br(e($r['action_items'])) ?></p><?php endif; ?>
        <?php if ($r['my_private']): ?><p class="private"><span class="ico ico-lock"></span> <?= nl2br(e($r['my_private'])) ?></p><?php endif; ?>
      </article>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="muted"><?= e(t('oo.none')) ?></p><?php endif; ?>
  </section>
  <section class="panel" id="form">
    <h2><?= e($editRow ? t('oo.edit') : t('oo.new')) ?></h2>
    <form method="post" action="/one-on-ones" class="stack">
      <?= Csrf::field() ?><input type="hidden" name="employee_id" value="<?= (int)$eid ?>"><input type="hidden" name="id" value="<?= (int)($editRow['id'] ?? 0) ?>">
      <label><?= e(t('common.date')) ?><input type="date" name="meeting_date" value="<?= e($editRow['meeting_date'] ?? gmdate('Y-m-d')) ?>"></label>
      <label><?= e(t('oo.shared')) ?><textarea name="shared_notes" rows="6"><?= e($editRow['shared_notes'] ?? '') ?></textarea></label>
      <label><?= e(t('oo.actions')) ?><textarea name="action_items" rows="3"><?= e($editRow['action_items'] ?? '') ?></textarea></label>
      <label><?= e(t('oo.private')) ?> <span class="ico ico-lock"></span><textarea name="private_notes" rows="3"><?= e($editRow['my_private'] ?? '') ?></textarea></label>
      <small class="muted"><?= e(t('oo.private_hint')) ?></small>
      <button class="btn btn--primary"><?= e(t('common.save')) ?></button>
    </form>
  </section>
</div>
