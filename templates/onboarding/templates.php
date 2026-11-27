<?php use Meridian\Core\Csrf; use Meridian\Domain\Onboarding; ?>
<p><a class="link" href="/onboarding">← <?= e(t('nav.onboarding')) ?></a></p>
<div class="grid">
  <?php foreach ($templates as $tp): ?>
    <section class="panel" id="tpl-<?= (int)$tp['id'] ?>">
      <h2><?= e($tp['name']) ?></h2>
      <p class="muted"><span class="tag tag--<?= $tp['kind'] === 'onboarding' ? 'in_progress' : 'pending' ?>"><?= e(t('process.' . $tp['kind'])) ?></span>
        <?= e($tp['department'] ?? t('onboarding.all_departments')) ?> · <?= e($tp['location'] ?? t('onboarding.all_locations')) ?></p>
      <ul class="list">
        <?php foreach ($tp['items'] as $it): ?>
          <li class="row"><span class="date"><?= $it['due_offset_days'] > 0 ? '+' : '' ?><?= (int)$it['due_offset_days'] ?> d</span>
            <span class="grow"><?= e($it['title']) ?> <small class="muted">· <?= e(t('resp.' . $it['responsible'])) ?></small></span>
            <form method="post" action="/onboarding/items/<?= (int)$it['id'] ?>/delete"><?= Csrf::field() ?><button class="link" aria-label="<?= e(t('common.delete')) ?>">✕</button></form></li>
        <?php endforeach; ?>
      </ul>
      <form method="post" action="/onboarding/templates" class="row row--end">
        <?= Csrf::field() ?>
        <input type="hidden" name="id" value="<?= (int)$tp['id'] ?>"><input type="hidden" name="name" value="<?= e($tp['name']) ?>"><input type="hidden" name="kind" value="<?= e($tp['kind']) ?>">
        <input type="hidden" name="department_id" value="<?= (int)$tp['department_id'] ?>"><input type="hidden" name="location_id" value="<?= (int)$tp['location_id'] ?>">
        <label class="grow"><?= e(t('process.new_item')) ?><input name="item_title" required maxlength="190"></label>
        <label><?= e(t('process.responsible')) ?><select name="item_responsible"><?php foreach (Onboarding::RESPONSIBLE as $r): ?><option value="<?= $r ?>"><?= e(t('resp.' . $r)) ?></option><?php endforeach; ?></select></label>
        <label><?= e(t('process.offset')) ?><input type="number" name="item_offset" value="0" min="-365" max="365" size="4"></label>
        <button class="btn btn--sm">+</button>
      </form>
    </section>
  <?php endforeach; ?>
  <section class="panel">
    <h2><?= e(t('onboarding.new_template')) ?></h2>
    <form method="post" action="/onboarding/templates" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('admin.name')) ?><input name="name" required maxlength="190"></label>
      <label><?= e(t('process.kind')) ?><select name="kind"><option value="onboarding"><?= e(t('process.onboarding')) ?></option><option value="offboarding"><?= e(t('process.offboarding')) ?></option></select></label>
      <label><?= e(t('employee.department')) ?><select name="department_id"><option value=""><?= e(t('onboarding.all_departments')) ?></option>
        <?php foreach ($departments as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('employee.location')) ?><select name="location_id"><option value=""><?= e(t('onboarding.all_locations')) ?></option>
        <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
    </form>
    <p class="muted"><small><?= e(t('onboarding.offset_hint')) ?></small></p>
  </section>
</div>
