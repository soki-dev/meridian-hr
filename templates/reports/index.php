<?php
$bar = function (array $rows, string $valueKey, string $suffix = '') {
    $max = max(1, ...array_map(fn($r) => (float)($r[$valueKey] ?? 0), $rows ?: [['x' => 0]]));
    echo '<ul class="bars-list">';
    foreach ($rows as $r) {
        $v = $r[$valueKey] ?? null;
        echo '<li><span class="bars-list__label">' . e($r['label']) . '</span>';
        if ($v === null) {
            echo '<span class="muted bars-list__hidden">' . e(t('report.too_small')) . '</span>';
        } else {
            $w = max(0, min(100, abs((float)$v) / $max * 100));
            echo '<span class="bars-list__track"><span style="--w:' . round($w, 1) . '%"' . ((float)$v < 0 ? ' class="is-neg"' : '') . '></span></span><strong>' . e(str_replace('.', ',', (string)$v)) . e($suffix) . '</strong>';
        }
        echo '</li>';
    }
    echo '</ul>';
};
$export = fn(string $k) => '<a class="btn btn--sm" href="/reports/export?table=' . $k . '">CSV</a>';
$rec = $recruiting;
?>
<div class="kpis">
  <div class="kpi"><span><?= e(t('dash.headcount')) ?></span><strong><?= (int)$byDept['total'] ?></strong></div>
  <div class="kpi"><span><?= e(t('report.entries_12m')) ?></span><strong><?= (int)$movement['entries'] ?></strong></div>
  <div class="kpi"><span><?= e(t('report.exits_12m')) ?></span><strong><?= (int)$movement['exits'] ?></strong></div>
  <div class="kpi"><span><?= e(t('report.turnover')) ?></span><strong><?= e(str_replace('.', ',', (string)$movement['turnover'])) ?> %</strong></div>
  <div class="kpi"><span><?= e(t('report.open_positions')) ?></span><strong><?= (int)$rec['open_positions'] ?></strong></div>
  <div class="kpi"><span><?= e(t('report.time_to_hire')) ?></span><strong><?= $rec['time_to_hire'] !== null ? (int)$rec['time_to_hire'] . ' ' . e(t('report.days')) : '–' ?></strong></div>
</div>
<p class="hint"><span class="ico ico-shield"></span><?= e(t('report.privacy', ['n' => $minGroup])) ?></p>
<div class="grid">
  <section class="panel"><div class="row"><h2 class="grow"><?= e(t('report.by_department')) ?></h2><?= $export('department') ?></div><?php $bar($byDept['rows'], 'n'); ?></section>
  <section class="panel"><div class="row"><h2 class="grow"><?= e(t('report.by_location')) ?></h2><?= $export('location') ?></div><?php $bar($byLoc['rows'], 'n'); ?></section>
  <section class="panel">
    <div class="row"><h2 class="grow"><?= e(t('report.movement')) ?></h2><?= $export('movement') ?></div>
    <?php $maxM = max(1, ...array_map(fn($m) => max($m['entries'], $m['exits']), $movement['months'])); ?>
    <div class="colchart" role="img" aria-label="<?= e(t('report.movement')) ?>">
      <?php foreach ($movement['months'] as $m): ?>
        <div class="colchart__col" title="<?= e($m['month'] . ': +' . $m['entries'] . ' / −' . $m['exits']) ?>">
          <span class="colchart__in" style="--h: <?= round($m['entries'] / $maxM * 100) ?>%"></span>
          <span class="colchart__out" style="--h: <?= round($m['exits'] / $maxM * 100) ?>%"></span>
          <small><?= e(substr($m['month'], 5)) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="muted"><span class="swatch" style="--c: var(--ok)"></span><?= e(t('report.entries')) ?> <span class="swatch" style="--c: var(--danger)"></span><?= e(t('report.exits')) ?></p>
  </section>
  <section class="panel"><div class="row"><h2 class="grow"><?= e(t('report.sickness')) ?></h2><?= $export('sickness') ?></div><?php $bar($sickness, 'rate', ' %'); ?></section>
  <section class="panel"><div class="row"><h2 class="grow"><?= e(t('report.overtime')) ?></h2><?= $export('overtime') ?></div>
    <?php $bar(array_map(fn($r) => $r + ['h' => $r['avg_balance'] === null ? null : round($r['avg_balance'] / 60, 1)], $overtime), 'h', ' h'); ?>
    <?php $over = array_sum(array_map(fn($r) => (int)$r['over_48h'], $overtime)); if ($over): ?><p class="warn"><?= e(t('report.over_48', ['n' => $over])) ?></p><?php endif; ?></section>
  <section class="panel"><div class="row"><h2 class="grow"><?= e(t('report.vacation')) ?></h2><?= $export('vacation') ?></div><?php $bar($vacation, 'avg_remaining', ' d'); ?>
    <?php $many = array_sum(array_map(fn($r) => (int)$r['many_left'], $vacation)); if ($many): ?><p class="muted"><?= e(t('report.vacation_risk', ['n' => $many])) ?></p><?php endif; ?></section>
  <section class="panel span-2">
    <h2><?= e(t('report.recruiting')) ?></h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('job.title')) ?></th><th><?= e(t('recruiting.applications')) ?></th><th><?= e(t('report.in_interview')) ?></th><th><?= e(t('common.status')) ?></th></tr></thead>
      <tbody><?php foreach ($rec['per_job'] as $j): ?><tr><td><?= e($j['title']) ?></td><td><?= (int)$j['n'] ?></td><td><?= (int)$j['late'] ?></td><td><?= e(t('job.status.' . $j['status'])) ?></td></tr><?php endforeach; ?>
      <?php if (!$rec['per_job']): ?><tr><td colspan="4" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?></tbody>
    </table></div>
  </section>
  <section class="panel">
    <h2><?= e(t('report.sources')) ?></h2>
    <?php $bar(array_map(fn($r) => ['label' => t('source.' . $r['label']), 'n' => (int)$r['n']], $rec['by_source']), 'n'); ?>
    <p class="muted"><?= e(t('report.funnel')) ?>: <?php foreach (['new', 'screening', 'interview', 'offer', 'hired', 'rejected'] as $s): ?><?= e(t('stage.' . $s)) ?> <?= (int)($rec['by_stage'][$s] ?? 0) ?> · <?php endforeach; ?></p>
  </section>
</div>
