<?php
use Meridian\Core\Csrf;
$v = fn(string $k, string $d = '') => e($job[$k] ?? $d);
$crit = $criteria ?: [['name' => t('criteria.default1'), 'weight' => 3], ['name' => t('criteria.default2'), 'weight' => 2], ['name' => t('criteria.default3'), 'weight' => 2]];
?>
<form method="post" action="<?= !empty($job['id']) ? '/recruiting/jobs/' . (int)$job['id'] : '/recruiting/jobs' ?>" class="grid">
  <?= Csrf::field() ?>
  <section class="panel span-2">
    <h2><?= e(t('job.basics')) ?></h2>
    <div class="form-grid">
      <label class="span-all"><?= e(t('job.title')) ?>*<input name="title" required maxlength="190" value="<?= $v('title') ?>"></label>
      <label><?= e(t('employee.department')) ?><select name="department_id"><option value="">–</option>
        <?php foreach ($departments as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)($job['department_id'] ?? 0) === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('employee.location')) ?><select name="location_id"><option value="">–</option>
        <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= (int)($job['location_id'] ?? 0) === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('job.hiring_manager')) ?><select name="hiring_manager_id"><option value="">–</option>
        <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)($job['hiring_manager_id'] ?? 0) === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['last_name'] . ', ' . $m['first_name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('job.type')) ?><select name="employment_type">
        <?php foreach (['fulltime', 'parttime', 'working_student', 'internship', 'minijob'] as $t): ?><option value="<?= $t ?>"<?= ($job['employment_type'] ?? 'fulltime') === $t ? ' selected' : '' ?>><?= e(t('employment.' . $t)) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('job.headcount')) ?><input type="number" name="headcount" min="1" max="50" value="<?= $v('headcount', '1') ?>"></label>
      <label class="check"><input type="checkbox" name="remote_ok" value="1"<?= !empty($job['remote_ok']) ? ' checked' : '' ?>> <?= e(t('job.remote_ok')) ?></label>
    </div>
    <label><?= e(t('job.description')) ?><textarea name="description" rows="6"><?= $v('description') ?></textarea></label>
    <label><?= e(t('job.requirements')) ?><textarea name="requirements" rows="5"><?= $v('requirements') ?></textarea></label>
    <label><?= e(t('job.offer')) ?><textarea name="offer" rows="4"><?= $v('offer') ?></textarea></label>
    <p class="hint"><span class="ico ico-shield"></span><?= e(t('job.agg_hint')) ?></p>
  </section>

  <div class="stack">
    <section class="panel">
      <h2><?= e(t('job.budget')) ?></h2>
      <div class="row">
        <label class="grow"><?= e(t('job.salary_min')) ?><input type="number" name="salary_min" min="0" step="1000" value="<?= $v('salary_min') ?>"></label>
        <label class="grow"><?= e(t('job.salary_max')) ?><input type="number" name="salary_max" min="0" step="1000" value="<?= $v('salary_max') ?>"></label>
      </div>
      <label class="check"><input type="checkbox" name="show_salary" value="1"<?= ($job['show_salary'] ?? 1) ? ' checked' : '' ?>> <?= e(t('job.show_salary')) ?></label>
      <label><?= e(t('job.budget_note')) ?><input name="budget_note" maxlength="255" value="<?= $v('budget_note') ?>"></label>
    </section>
    <section class="panel">
      <h2><?= e(t('job.criteria')) ?></h2>
      <p class="muted"><?= e(t($locked ? 'job.criteria_locked' : 'job.criteria_hint')) ?></p>
      <?php foreach (array_pad($crit, max(5, count($crit) + 1), ['name' => '', 'weight' => 1]) as $c): ?>
        <div class="row">
          <input name="criteria[]" class="grow" value="<?= e($c['name']) ?>" placeholder="<?= e(t('job.criterion_ph')) ?>"<?= $locked ? ' disabled' : '' ?> aria-label="<?= e(t('job.criteria')) ?>">
          <select name="weights[]"<?= $locked ? ' disabled' : '' ?> aria-label="<?= e(t('job.weight')) ?>"><?php for ($w = 1; $w <= 5; $w++): ?><option value="<?= $w ?>"<?= (int)$c['weight'] === $w ? ' selected' : '' ?>>×<?= $w ?></option><?php endfor; ?></select>
        </div>
      <?php endforeach; ?>
    </section>
    <section class="panel stack">
      <button class="btn"><?= e(t('common.save')) ?></button>
      <?php if (in_array($job['status'] ?? 'draft', ['draft', 'rejected'], true)): ?>
        <button class="btn btn--primary" name="submit" value="1"><?= e(t('job.save_submit')) ?></button>
        <small class="muted"><?= e(t('job.approval_hint')) ?></small>
      <?php endif; ?>
    </section>
  </div>
</form>
