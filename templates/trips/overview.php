<?php $row = function (array $tr) { ?>
  <tr><td><strong><?= e($tr['first_name'] . ' ' . $tr['last_name']) ?></strong><br><small class="muted"><?= e($tr['home_location'] ?? '') ?></small></td>
    <td><?= e($tr['destination_city']) ?> <small class="muted"><?= e($tr['destination_country']) ?></small></td>
    <td><?= e(fmt_date($tr['start_date'])) ?> – <?= e(fmt_date($tr['end_date'])) ?></td>
    <td><?= e($tr['purpose']) ?><br><small class="muted"><?= e(t('transport.' . $tr['transport'])) ?></small></td>
    <td><?= $tr['phone'] ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', $tr['phone'])) . '">' . e($tr['phone']) . '</a>' : '–' ?><br>
      <a class="link" href="/employees/<?= (int)$tr['employee_id'] ?>"><?= e(t('trip.emergency_contact')) ?></a></td></tr>
<?php }; ?>
<div class="kpis">
  <div class="kpi"><span><?= e(t('trip.now_travelling')) ?></span><strong><?= count($current) ?></strong></div>
  <div class="kpi"><span><?= e(t('trip.countries')) ?></span><strong><?= count($countries) ?></strong></div>
  <div class="kpi"><span><?= e(t('trip.upcoming_30')) ?></span><strong><?= count($upcoming) ?></strong></div>
</div>
<div class="grid">
  <section class="panel span-3">
    <h2><?= e(t('trip.now_travelling')) ?></h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('employee.name')) ?></th><th><?= e(t('trip.destination')) ?></th><th><?= e(t('absence.period')) ?></th><th><?= e(t('trip.purpose')) ?></th><th><?= e(t('trip.reach')) ?></th></tr></thead>
      <tbody><?php foreach ($current as $tr) { $row($tr); } ?><?php if (!$current): ?><tr><td colspan="5" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?></tbody>
    </table></div>
    <?php if ($countries): ?>
      <p class="muted"><?= e(t('trip.advisories')) ?>
        <?php foreach (array_keys($countries) as $cc): ?><a class="chip" href="https://www.auswaertiges-amt.de/de/service/laender" target="_blank" rel="noopener noreferrer"><?= e($cc) ?> ↗</a><?php endforeach; ?></p>
    <?php endif; ?>
  </section>
  <section class="panel span-3">
    <h2><?= e(t('trip.upcoming_30')) ?></h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('employee.name')) ?></th><th><?= e(t('trip.destination')) ?></th><th><?= e(t('absence.period')) ?></th><th><?= e(t('trip.purpose')) ?></th><th><?= e(t('trip.reach')) ?></th></tr></thead>
      <tbody><?php foreach ($upcoming as $tr) { $row($tr); } ?><?php if (!$upcoming): ?><tr><td colspan="5" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?></tbody>
    </table></div>
    <p class="hint"><span class="ico ico-shield"></span><?= e(t('trip.duty_hint')) ?></p>
  </section>
</div>
