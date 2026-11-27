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

  <?php if ($own || $hr): ?>
  <section class="panel span-2" id="documents">
    <h2><?= e(t('employee.documents')) ?></h2>
    <ul class="filelist">
      <?php foreach ($files as $f): ?>
        <li><span class="ico ico-file"></span>
          <span class="grow"><a href="/files/<?= (int)$f['id'] ?>" target="_blank" rel="noopener"><?= e($f['title']) ?></a><br>
            <small class="muted"><?= e(t('filecat.' . $f['category'])) ?> · <?= e(fmt_date(substr($f['created_at'], 0, 10))) ?> · <?= e(\Meridian\Domain\Files::humanSize((int)$f['size'])) ?>
            <?= $f['visible_to_employee'] ? ' · ' . e(t('documents.in_inbox')) . ($f['read_at'] ? ' ✓' : '') : '' ?><?= $f['delete_after'] ? ' · ' . e(t('documents.delete_after', ['d' => fmt_date($f['delete_after'])])) : '' ?></small></span>
          <?php if (can('documents.manage')): ?><form method="post" action="/files/<?= (int)$f['id'] ?>/delete" data-confirm="<?= e(t('file.delete_confirm')) ?>"><?= \Meridian\Core\Csrf::field() ?><button class="link"><?= e(t('common.delete')) ?></button></form><?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if (!$files): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
    <?php if (can('documents.manage')): ?>
      <details><summary><?= e(t('documents.upload')) ?></summary>
        <form method="post" action="/employees/<?= (int)$e['id'] ?>/files" enctype="multipart/form-data" class="row row--end">
          <?= \Meridian\Core\Csrf::field() ?>
          <label class="grow"><?= e(t('news.title')) ?><input name="title" maxlength="190"></label>
          <label><?= e(t('documents.category')) ?><select name="category"><?php foreach (\Meridian\Domain\Files::CATEGORIES as $c): if ($c === 'generated' || $c === 'application') continue; ?><option value="<?= $c ?>"><?= e(t('filecat.' . $c)) ?></option><?php endforeach; ?></select></label>
          <label><?= e(t('documents.delete_after_label')) ?><input type="date" name="delete_after"></label>
          <label><?= e(t('documents.file')) ?><input type="file" name="file" required accept=".pdf,.docx,.png,.jpg,.jpeg"></label>
          <label class="check"><input type="checkbox" name="visible" value="1"> <?= e(t('documents.visible_to_employee')) ?></label>
          <button class="btn btn--primary"><?= e(t('documents.upload')) ?></button>
        </form>
      </details>
      <?php if ($docTemplates): ?>
        <form method="get" action="/employees/<?= (int)$e['id'] ?>/generate" class="row row--end">
          <label class="grow"><?= e(t('documents.generate')) ?><select name="template"><?php foreach ($docTemplates as $dt): ?><option value="<?= (int)$dt['id'] ?>"><?= e($dt['name']) ?></option><?php endforeach; ?></select></label>
          <button class="btn"><?= e(t('documents.create_doc')) ?></button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="panel" id="qualifications">
    <h2><?= e(t('employee.qualifications')) ?></h2>
    <ul class="list">
      <?php foreach ($qualifications as $q): $exp = $q['valid_until'] && $q['valid_until'] < gmdate('Y-m-d'); $soon = $q['valid_until'] && !$exp && $q['valid_until'] < gmdate('Y-m-d', strtotime('+60 days')); ?>
        <li class="row"><span class="grow"><?= e($q['name']) ?> <small class="muted">· <?= e(t('qual.' . $q['kind'])) ?></small>
          <?php if ($q['valid_until']): ?><br><small class="<?= $exp || $soon ? 'warn-text' : 'muted' ?>"><?= e(t($exp ? 'qual.expired' : 'qual.valid_until', ['d' => fmt_date($q['valid_until'])])) ?></small><?php endif; ?></span>
          <?php if (can('qualifications.manage')): ?><form method="post" action="/qualifications/<?= (int)$q['id'] ?>/delete"><?= \Meridian\Core\Csrf::field() ?><button class="link" aria-label="<?= e(t('common.delete')) ?>">✕</button></form><?php endif; ?></li>
      <?php endforeach; ?>
      <?php if (!$qualifications): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
    <?php if (can('qualifications.manage')): ?>
      <form method="post" action="/employees/<?= (int)$e['id'] ?>/qualifications" class="stack">
        <?= \Meridian\Core\Csrf::field() ?>
        <div class="row"><input name="name" required maxlength="190" class="grow" placeholder="<?= e(t('qual.name_ph')) ?>" aria-label="<?= e(t('admin.name')) ?>">
          <select name="kind" aria-label="<?= e(t('qual.kind')) ?>"><?php foreach (['certificate', 'license', 'permit', 'training', 'skill'] as $k): ?><option value="<?= $k ?>"><?= e(t('qual.' . $k)) ?></option><?php endforeach; ?></select></div>
        <div class="row"><label class="grow"><?= e(t('qual.valid_until_label')) ?><input type="date" name="valid_until"></label><button class="btn btn--sm">+</button></div>
      </form>
    <?php endif; ?>
  </section>

  <?php if ($assets): ?>
  <section class="panel">
    <h2><?= e(t('nav.assets')) ?></h2>
    <ul class="list"><?php foreach ($assets as $as): ?><li><span class="tag"><?= e(t('asset.type.' . $as['type'])) ?></span> <?= e($as['label']) ?> <small class="muted"><?= e($as['serial_no'] ?? '') ?></small></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <?php if ($trips): ?>
  <section class="panel">
    <h2><?= e(t('nav.trips')) ?></h2>
    <ul class="list"><?php foreach ($trips as $tr): ?><li><?= e($tr['destination_city']) ?> · <?= e(fmt_date($tr['start_date'])) ?>–<?= e(fmt_date($tr['end_date'])) ?> <span class="tag tag--<?= e($tr['status']) ?>"><?= e(t('status.' . $tr['status'])) ?></span></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>

  <?php if ($processes || can('onboarding.manage')): ?>
  <section class="panel">
    <h2><?= e(t('nav.onboarding')) ?></h2>
    <ul class="list"><?php foreach ($processes as $pr): ?><li><a href="/onboarding/<?= (int)$pr['id'] ?>"><?= e(t('process.' . $pr['kind'])) ?></a> · <?= e(fmt_date($pr['key_date'])) ?> <span class="tag"><?= e(t('process.status.' . $pr['status'])) ?></span></li><?php endforeach; ?></ul>
    <?php if (can('onboarding.manage') && !array_filter($processes, fn($pr) => $pr['kind'] === 'offboarding' && $pr['status'] === 'open')): ?>
      <form method="post" action="/onboarding" class="row row--end" data-confirm="<?= e(t('process.offboarding_confirm')) ?>">
        <?= \Meridian\Core\Csrf::field() ?><input type="hidden" name="employee_id" value="<?= (int)$e['id'] ?>"><input type="hidden" name="kind" value="offboarding">
        <label class="grow"><?= e(t('process.last_day')) ?><input type="date" name="key_date" required value="<?= e($e['exit_date'] ?? '') ?>"></label>
        <button class="btn btn--sm"><?= e(t('process.start_offboarding')) ?></button>
      </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($accessLog): ?>
  <section class="panel">
    <h2><?= e(t('privacy.access_log')) ?></h2>
    <ul class="list"><?php foreach ($accessLog as $a): ?><li><span class="date"><?= e(local_time($a['created_at'], user_tz(), 'd.m. H:i')) ?></span> <?= e(t('role.' . $a['role'])) ?></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>
</div>
