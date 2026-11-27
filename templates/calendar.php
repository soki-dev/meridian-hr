<?php
$days = [];
for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
    $days[] = $d;
}
$wd = ['de' => ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'], 'en' => ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su']][\Meridian\Core\I18n::locale()];
$today = gmdate('Y-m-d');
?>
<section class="panel">
  <form method="get" class="row row--end">
    <a class="btn" href="?from=<?= e($start->modify('-28 days')->format('Y-m-d')) ?>&department=<?= (int)$deptFilter ?>">←</a>
    <strong class="grow center"><?= e(fmt_date($start->format('Y-m-d'))) ?> – <?= e(fmt_date($end->format('Y-m-d'))) ?></strong>
    <?php if ($departments): ?>
      <label><?= e(t('employee.department')) ?>
        <select name="department" data-autosubmit><option value="0"><?= e(t('common.all')) ?></option>
          <?php foreach ($departments as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)$d['id'] === $deptFilter ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <input type="hidden" name="from" value="<?= e($start->format('Y-m-d')) ?>">
    <?php endif; ?>
    <a class="btn" href="?from=<?= e($start->modify('+28 days')->format('Y-m-d')) ?>&department=<?= (int)$deptFilter ?>">→</a>
  </form>
  <div class="table-wrap">
  <table class="cal">
    <thead><tr><th class="cal__name"></th>
      <?php foreach ($days as $d): $iso = $d->format('Y-m-d'); ?>
        <th class="<?= (int)$d->format('N') > 5 || isset($holidays[$iso]) ? 'is-off' : '' ?><?= $iso === $today ? ' is-today' : '' ?>" title="<?= e($holidays[$iso] ?? '') ?>">
          <small><?= e($wd[(int)$d->format('N') - 1]) ?></small><br><?= $d->format('j') ?></th>
      <?php endforeach; ?></tr></thead>
    <tbody>
      <?php $lastDept = null; foreach ($people as $p): ?>
        <?php if ($p['department'] !== $lastDept): $lastDept = $p['department']; ?>
          <tr class="cal__group"><th colspan="<?= count($days) + 1 ?>"><?= e($p['department'] ?? '–') ?></th></tr>
        <?php endif; ?>
        <tr>
          <th class="cal__name"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></th>
          <?php foreach ($days as $d): $iso = $d->format('Y-m-d'); $c = $cells[$p['id']][$iso] ?? null; ?>
            <td class="<?= (int)$d->format('N') > 5 || isset($holidays[$iso]) ? 'is-off' : '' ?><?= $iso === $today ? ' is-today' : '' ?>">
              <?php if ($c && (int)$d->format('N') <= 5): ?><span class="cal__bar<?= $c['pending'] ? ' is-pending' : '' ?>" style="--c: <?= e($c['color']) ?>" title="<?= e($c['label'] . ($c['pending'] ? ' (' . t('status.pending') . ')' : '')) ?>"></span><?php endif; ?>
            </td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <p class="muted"><span class="cal__bar is-pending cal__bar--inline"></span> <?= e(t('calendar.pending')) ?> · <?= e(t('calendar.privacy')) ?></p>
</section>
