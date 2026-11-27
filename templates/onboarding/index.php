<?php use Meridian\Core\Csrf; ?>
<div class="grid">
  <section class="panel span-2">
    <div class="row"><h2 class="grow"><?= e(t('onboarding.processes')) ?></h2>
      <?php if (can('onboarding.manage')): ?><a class="btn btn--sm" href="/onboarding/templates"><?= e(t('onboarding.templates')) ?></a><?php endif; ?></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('employee.name')) ?></th><th><?= e(t('process.kind')) ?></th><th><?= e(t('process.key_date')) ?></th><th><?= e(t('process.progress')) ?></th><th><?= e(t('common.status')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($processes as $p): $pr = $p['progress']; $pct = $pr['total'] ? (int)round($pr['done'] / $pr['total'] * 100) : 0; ?>
          <tr class="<?= $p['status'] !== 'open' ? 'is-muted' : '' ?>">
            <td><a href="/onboarding/<?= (int)$p['id'] ?>"><strong><?= e($p['first_name'] . ' ' . $p['last_name']) ?></strong></a><br><small class="muted"><?= e($p['job_title'] ?? '') ?><?= $p['department'] ? ' · ' . e($p['department']) : '' ?></small></td>
            <td><span class="tag tag--<?= $p['kind'] === 'onboarding' ? 'in_progress' : 'pending' ?>"><?= e(t('process.' . $p['kind'])) ?></span></td>
            <td><?= e(fmt_date($p['key_date'])) ?></td>
            <td class="progress-cell"><div class="meter"><span style="--v: <?= $pct ?>%"></span></div><small><?= $pr['done'] ?>/<?= $pr['total'] ?><?= $pr['overdue'] ? ' · <span class="warn-text">' . e(t('process.overdue', ['n' => $pr['overdue']])) . '</span>' : '' ?></small></td>
            <td><span class="tag tag--<?= $p['status'] === 'done' ? 'done' : ($p['status'] === 'cancelled' ? 'cancelled' : 'open') ?>"><?= e(t('process.status.' . $p['status'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$processes): ?><tr><td colspan="5" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>

  <div class="stack">
    <section class="panel">
      <h2><?= e(t('onboarding.my_tasks')) ?></h2>
      <ul class="list">
        <?php foreach ($myTasks as $t): ?>
          <li class="row">
            <form method="post" action="/onboarding/tasks/<?= (int)$t['id'] ?>/toggle"><?= Csrf::field() ?><button class="checkbox" aria-label="<?= e(t('process.done')) ?>"></button></form>
            <span class="grow"><?= e($t['title']) ?><br><small class="muted"><a href="/onboarding/<?= (int)$t['process_id'] ?>"><?= e($t['first_name'] . ' ' . $t['last_name']) ?></a> · <?= e(fmt_date($t['due_date'])) ?></small></span>
            <?php if ($t['due_date'] < gmdate('Y-m-d')): ?><span class="tag tag--rejected"><?= e(t('process.late')) ?></span><?php endif; ?>
          </li>
        <?php endforeach; ?>
        <?php if (!$myTasks): ?><li class="muted"><?= e(t('onboarding.no_tasks')) ?></li><?php endif; ?>
      </ul>
    </section>

    <?php if (can('onboarding.manage')): ?>
    <section class="panel">
      <h2><?= e(t('onboarding.start')) ?></h2>
      <form method="post" action="/onboarding" class="stack">
        <?= Csrf::field() ?>
        <label><?= e(t('employee.name')) ?><select name="employee_id" required>
          <?php foreach ($employees as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['last_name'] . ', ' . $e['first_name']) ?><?= $e['status'] === 'onboarding' ? ' (' . e(t('employee.status.onboarding')) . ')' : '' ?></option><?php endforeach; ?></select></label>
        <label><?= e(t('process.kind')) ?><select name="kind"><option value="onboarding"><?= e(t('process.onboarding')) ?></option><option value="offboarding"><?= e(t('process.offboarding')) ?></option></select></label>
        <label><?= e(t('process.key_date_label')) ?><input type="date" name="key_date" required></label>
        <label><?= e(t('onboarding.template')) ?><select name="template_id"><option value=""><?= e(t('onboarding.auto_template')) ?></option>
          <?php foreach ($templates as $tp): ?><option value="<?= (int)$tp['id'] ?>"><?= e(t('process.' . $tp['kind'])) ?>: <?= e($tp['name']) ?></option><?php endforeach; ?></select></label>
        <label><?= e(t('process.buddy')) ?><select name="buddy_id"><option value="">–</option>
          <?php foreach ($employees as $e): if ($e['status'] !== 'active') continue; ?><option value="<?= (int)$e['id'] ?>"><?= e($e['last_name'] . ', ' . $e['first_name']) ?></option><?php endforeach; ?></select></label>
        <button class="btn btn--primary"><?= e(t('onboarding.start_btn')) ?></button>
      </form>
    </section>
    <?php endif; ?>
  </div>
</div>
