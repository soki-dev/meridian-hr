<?php
$groups = ['pending' => [], 'open' => [], 'draft' => [], 'other' => []];
foreach ($jobs as $j) {
    $groups[in_array($j['status'], ['pending', 'open', 'draft'], true) ? $j['status'] : 'other'][] = $j;
}
?>
<div class="row row--end toolbar">
  <?php if (can('jobs.request')): ?><a class="btn btn--primary" href="/recruiting/jobs/new">+ <?= e(t(can('recruiting.manage') ? 'job.new' : 'job.request')) ?></a><?php endif; ?>
  <?php if (can('recruiting.manage')): ?>
    <a class="btn" href="/recruiting/pool"><?= e(t('recruiting.pool')) ?> <span class="badge"><?= (int)$initiative + (int)$pool ?></span></a>
  <?php endif; ?>
  <a class="btn" href="/karriere" target="_blank" rel="noopener"><?= e(t('recruiting.career_page')) ?> ↗</a>
</div>

<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('recruiting.jobs')) ?></h2>
    <?php foreach (['pending', 'open', 'draft', 'other'] as $g): if (!$groups[$g]) continue; ?>
      <h3><?= e(t('recruiting.group.' . $g)) ?></h3>
      <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(t('job.title')) ?></th><th><?= e(t('employee.location')) ?></th><th><?= e(t('job.hiring_manager')) ?></th><th><?= e(t('recruiting.applications')) ?></th><th><?= e(t('common.status')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($groups[$g] as $j): ?>
          <tr>
            <td><a href="/recruiting/jobs/<?= (int)$j['id'] ?>"><strong><?= e($j['title']) ?></strong></a><br><small class="muted"><?= e($j['department'] ?? '') ?><?= (int)$j['headcount'] > 1 ? ' · ' . e(t('job.seats_n', ['n' => (int)$j['headcount']])) : '' ?></small></td>
            <td><?= e($j['location'] ?? '–') ?></td>
            <td><?= $j['manager_first'] ? e($j['manager_first'] . ' ' . $j['manager_last']) : '–' ?></td>
            <td><strong><?= (int)$j['active_apps'] ?></strong> <small class="muted">/ <?= (int)$j['total_apps'] ?></small></td>
            <td><span class="tag tag--job-<?= e($j['status']) ?>"><?= e(t('job.status.' . $j['status'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endforeach; ?>
    <?php if (!$jobs): ?><p class="muted"><?= e(t('recruiting.no_jobs')) ?></p><?php endif; ?>
  </section>

  <div class="stack">
    <?php if ($recent): ?>
    <section class="panel">
      <h2><?= e(t('recruiting.new_applications')) ?></h2>
      <ul class="list">
        <?php foreach ($recent as $a): ?>
          <li><a href="/recruiting/applications/<?= (int)$a['id'] ?>"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></a><br>
            <small class="muted"><?= e($a['title'] ?? t('career.initiative')) ?> · <?= e(fmt_date(substr($a['created_at'], 0, 10))) ?></small></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
    <section class="panel">
      <h2><?= e(t('recruiting.interviews')) ?></h2>
      <ul class="list">
        <?php foreach ($upcoming as $i): ?>
          <li><span class="date"><?= e(local_time($i['starts_at'], user_tz(), 'd.m. H:i')) ?></span>
            <a href="/recruiting/applications/<?= (int)$i['application_id'] ?>"><?= e($i['first_name'] . ' ' . $i['last_name']) ?></a>
            <br><small class="muted"><?= e($i['title'] ?? '') ?><?= $i['place'] ? ' · ' . e($i['place']) : '' ?></small></li>
        <?php endforeach; ?>
        <?php if (!$upcoming): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
      </ul>
    </section>
    <section class="panel">
      <h2><?= e(t('recruiting.fair')) ?></h2>
      <p class="hint"><span class="ico ico-shield"></span><?= e(t('recruiting.fair_hint')) ?></p>
    </section>
  </div>
</div>
