<?php $tz = $e['timezone'] ?: 'Europe/Berlin'; ?>
<div class="grid">
  <section class="panel span-2 profile">
    <div class="profile__head">
      <div class="avatar" style="--c: <?= e($e['department_color'] ?? '#8a94a6') ?>"><?= e(mb_substr($e['first_name'], 0, 1) . mb_substr($e['last_name'], 0, 1)) ?></div>
      <div class="grow">
        <h2><?= e($e['first_name'] . ' ' . $e['last_name']) ?></h2>
        <p class="muted"><?= e($e['job_title'] ?? '') ?><?= $e['department'] ? ' · ' . e($e['department']) : '' ?><?= $e['location'] ? ' · ' . e($e['location']) : '' ?></p>
      </div>
      <?php if (can('employees.edit')): ?><a class="btn" href="/employees/<?= (int)$e['id'] ?>/edit"><?= e(t('common.edit')) ?></a><?php endif; ?>
    </div>
    <dl class="facts">
      <dt><?= e(t('employee.personnel_no')) ?></dt><dd><?= e($e['personnel_no'] ?? '–') ?></dd>
      <dt><?= e(t('employee.email')) ?></dt><dd><?= $e['email'] ? '<a href="mailto:' . e($e['email']) . '">' . e($e['email']) . '</a>' : '–' ?></dd>
      <dt><?= e(t('employee.phone')) ?></dt><dd><?= e($e['phone'] ?? '–') ?></dd>
      <dt><?= e(t('employee.manager')) ?></dt><dd><?= $e['manager_id'] ? e($e['manager_first'] . ' ' . $e['manager_last']) : '–' ?></dd>
      <dt><?= e(t('employee.entry_date')) ?></dt><dd><?= e(fmt_date($e['entry_date'])) ?></dd>
      <dt><?= e(t('employee.languages')) ?></dt><dd><?= e($e['languages'] ?? '–') ?></dd>
      <dt><?= e(t('globe.local_time')) ?></dt><dd><?= e(local_time(now(), $tz)) ?> (<?= e($tz) ?>)</dd>
    </dl>
  </section>

  <section class="panel">
    <h2><?= e(t('time.status')) ?></h2>
    <?php if ($presence): ?>
      <p><span class="pill pill--<?= e($presence['status']) ?>"><span class="dot"></span><?= e(t('place.' . $presence['status'])) ?></span>
        <?= e($presence['city'] ?: ($presence['location'] ?? '')) ?></p>
      <?php if ($presence['task_label']): ?><p class="muted"><?= e(t('globe.working_on')) ?>: <?= e($presence['task_label']) ?></p><?php endif; ?>
    <?php else: ?>
      <p class="muted"><?= e(t('employee.not_clocked_in')) ?></p>
    <?php endif; ?>
    <h3><?= e(t('absence.balance')) ?></h3>
    <p><?= e(t('absence.remaining_of', ['r' => fmt_days($balance['remaining']), 'e' => fmt_days($balance['entitlement'])])) ?></p>
  </section>

  <?php if ($contract): ?>
  <section class="panel">
    <h2><?= e(t('employee.contract')) ?></h2>
    <dl class="facts">
      <dt><?= e(t('contract.start')) ?></dt><dd><?= e(fmt_date($contract['start_date'])) ?></dd>
      <dt><?= e(t('contract.end')) ?></dt><dd><?= $contract['end_date'] ? e(fmt_date($contract['end_date'])) : e(t('contract.unlimited')) ?></dd>
      <dt><?= e(t('contract.probation')) ?></dt><dd><?= e(fmt_date($contract['probation_end'])) ?></dd>
      <dt><?= e(t('contract.hours')) ?></dt><dd><?= e(fmt_days((float)$contract['weekly_hours'])) ?> h</dd>
      <dt><?= e(t('contract.vacation')) ?></dt><dd><?= e(fmt_days((float)$contract['vacation_days'])) ?></dd>
      <dt><?= e(t('contract.model')) ?></dt><dd><?= e(t('contract.model.' . $contract['work_model'])) ?></dd>
      <dt><?= e(t('contract.cost_center')) ?></dt><dd><?= e($contract['cost_center'] ?? '–') ?></dd>
    </dl>
  </section>
  <?php endif; ?>

  <?php if ($fields): ?>
  <section class="panel">
    <h2><?= e(t('employee.protected')) ?> <span class="ico ico-lock" title="<?= e(t('employee.encrypted')) ?>"></span></h2>
    <dl class="facts">
      <?php foreach ($fields as $k => $v): ?>
        <dt><?= e(t('field.' . $k)) ?></dt>
        <dd><?php if ($k === 'iban' || $k === 'salary_annual' || $k === 'tax_id' || $k === 'social_security'): ?>
          <span class="secret" data-secret="<?= e($v) ?>">••••••</span> <?php if ($v !== ''): ?><button class="link" type="button" data-reveal><?= e(t('common.show')) ?></button><?php endif; ?>
        <?php else: ?><?= e($v ?: '–') ?><?php endif; ?></dd>
      <?php endforeach; ?>
    </dl>
    <?php if (!$own): ?><p class="hint"><span class="ico ico-shield"></span><?= e(t('employee.access_logged')) ?></p><?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($tasks): ?>
  <section class="panel">
    <h2><?= e(t('nav.tasks')) ?></h2>
    <ul class="list"><?php foreach ($tasks as $task): ?><li><span class="tag tag--<?= e($task['status']) ?>"><?= e(t('task.status.' . $task['status'])) ?></span> <?= e($task['title']) ?></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <?php if ($reports): ?>
  <section class="panel">
    <h2><?= e(t('employee.reports')) ?></h2>
    <ul class="list"><?php foreach ($reports as $r): ?><li><a href="/employees/<?= (int)$r['id'] ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a> <small class="muted"><?= e($r['job_title'] ?? '') ?></small></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <?php if ($history): ?>
  <section class="panel span-2">
    <h2><?= e(t('employee.history')) ?></h2>
    <ul class="list">
      <?php foreach ($history as $h): ?>
        <li><span class="date"><?= e(local_time($h['created_at'], user_tz(), 'd.m.Y H:i')) ?></span> <?= e(t('audit.' . $h['action'])) ?> · <small class="muted"><?= e($h['email'] ?? 'System') ?></small>
          <?php if ($h['details']): $d = json_decode($h['details'], true); ?><br><small class="muted"><?= e(implode(', ', array_map(fn($k) => str_starts_with((string)$k, 'field:') ? t('field.' . substr((string)$k, 6)) : t('label.' . $k), array_keys($d)))) ?></small><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <?php if ($accessLog): ?>
  <section class="panel">
    <h2><?= e(t('privacy.access_log')) ?></h2>
    <ul class="list"><?php foreach ($accessLog as $a): ?><li><span class="date"><?= e(local_time($a['created_at'], user_tz(), 'd.m. H:i')) ?></span> <?= e(t('role.' . $a['role'])) ?></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>
</div>
