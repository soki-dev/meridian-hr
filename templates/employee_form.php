<?php
use Meridian\Core\Csrf;
use Meridian\Domain\Employees;
$v = fn(string $k) => e($e[$k] ?? '');
$c = $contract ?? [];
$cv = fn(string $k, string $d = '') => e($c[$k] ?? $d);
?>
<form method="post" action="<?= !empty($e['id']) ? '/employees/' . (int)$e['id'] : '/employees' ?>" class="grid">
  <?= Csrf::field() ?>
  <section class="panel span-2">
    <h2><?= e(t('employee.master_data')) ?></h2>
    <div class="form-grid">
      <label><?= e(t('employee.first_name')) ?>*<input name="first_name" required value="<?= $v('first_name') ?>"></label>
      <label><?= e(t('employee.last_name')) ?>*<input name="last_name" required value="<?= $v('last_name') ?>"></label>
      <label><?= e(t('employee.personnel_no')) ?><input name="personnel_no" value="<?= $v('personnel_no') ?>"></label>
      <label><?= e(t('employee.job_title')) ?><input name="job_title" value="<?= $v('job_title') ?>"></label>
      <label><?= e(t('employee.email')) ?><input type="email" name="email" value="<?= $v('email') ?>"></label>
      <label><?= e(t('employee.phone')) ?><input name="phone" value="<?= $v('phone') ?>"></label>
      <label><?= e(t('employee.department')) ?><select name="department_id"><option value="">–</option>
        <?php foreach ($departments as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)($e['department_id'] ?? 0) === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('employee.location')) ?><select name="location_id"><option value="">–</option>
        <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= (int)($e['location_id'] ?? 0) === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('employee.manager')) ?><select name="manager_id"><option value="">–</option>
        <?php foreach ($managers as $m): ?><option value="<?= (int)$m['id'] ?>"<?= (int)($e['manager_id'] ?? 0) === (int)$m['id'] ? ' selected' : '' ?>><?= e($m['last_name'] . ', ' . $m['first_name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('employee.languages')) ?><input name="languages" value="<?= $v('languages') ?>" placeholder="de,en"></label>
      <label><?= e(t('employee.entry_date')) ?><input type="date" name="entry_date" value="<?= $v('entry_date') ?>"></label>
      <label><?= e(t('employee.exit_date')) ?><input type="date" name="exit_date" value="<?= $v('exit_date') ?>"></label>
      <label><?= e(t('common.status')) ?><select name="status">
        <?php foreach (['active', 'onboarding', 'left'] as $s): ?><option value="<?= $s ?>"<?= ($e['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= e(t('employee.status.' . $s)) ?></option><?php endforeach; ?></select></label>
    </div>
  </section>

  <section class="panel">
    <h2><?= e(t('employee.contract')) ?></h2>
    <div class="stack">
      <label><?= e(t('contract.start')) ?><input type="date" name="c_start_date" value="<?= $cv('start_date') ?>"></label>
      <label><?= e(t('contract.end')) ?><input type="date" name="c_end_date" value="<?= $cv('end_date') ?>"></label>
      <label><?= e(t('contract.probation')) ?><input type="date" name="c_probation_end" value="<?= $cv('probation_end') ?>"></label>
      <label><?= e(t('contract.hours')) ?><input type="number" step="0.5" min="0" max="60" name="c_weekly_hours" value="<?= $cv('weekly_hours', '40') ?>"></label>
      <label><?= e(t('contract.vacation')) ?><input type="number" step="0.5" min="0" max="60" name="c_vacation_days" value="<?= $cv('vacation_days', '30') ?>"></label>
      <label><?= e(t('contract.model')) ?><select name="c_work_model">
        <?php foreach (['fulltime', 'parttime', 'minijob', 'working_student'] as $m): ?><option value="<?= $m ?>"<?= ($c['work_model'] ?? 'fulltime') === $m ? ' selected' : '' ?>><?= e(t('contract.model.' . $m)) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('contract.cost_center')) ?><input name="c_cost_center" value="<?= $cv('cost_center') ?>"></label>
    </div>
  </section>

  <section class="panel span-2">
    <h2><?= e(t('employee.protected')) ?> <span class="ico ico-lock"></span></h2>
    <p class="muted"><?= e(t('employee.protected_hint')) ?></p>
    <div class="form-grid">
      <?php foreach ($fields as $k => $val): ?>
        <label><?= e(t('field.' . $k)) ?><?= Employees::FIELDS[$k]['sensitive'] ? ' 🔒' : '' ?>
          <input name="f_<?= e($k) ?>" value="<?= e($val) ?>"<?= $k === 'birth_date' ? ' type="date"' : '' ?> autocomplete="off"></label>
      <?php endforeach; ?>
    </div>
    <?php if (!can('employees.sensitive')): ?><p class="hint"><span class="ico ico-shield"></span><?= e(t('employee.sensitive_only_lead')) ?></p><?php endif; ?>
  </section>

  <div class="panel span-3 row row--end">
    <a class="btn" href="<?= !empty($e['id']) ? '/employees/' . (int)$e['id'] : '/employees' ?>"><?= e(t('common.cancel')) ?></a>
    <button class="btn btn--primary"><?= e(t('common.save')) ?></button>
  </div>
</form>
