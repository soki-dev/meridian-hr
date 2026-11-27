<?php use Meridian\Core\Csrf; use Meridian\Domain\Expenses; ?>
<?php if (can('expenses.pay')): ?>
<div class="row row--end toolbar">
  <form method="get" action="/expenses/export" class="row row--end"><label><?= e(t('expense.export')) ?><input type="month" name="month" value="<?= gmdate('Y-m') ?>"></label><button class="btn"><?= e(t('common.download')) ?></button></form>
  <a class="btn" href="/expenses/rates"><?= e(t('expense.rates')) ?></a>
</div>
<?php endif; ?>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('expense.mine')) ?></h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('news.title')) ?></th><th><?= e(t('expense.per_diem')) ?></th><th><?= e(t('expense.total')) ?></th><th><?= e(t('common.status')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($mine as $r): ?>
          <tr><td><a href="/expenses/<?= (int)$r['id'] ?>"><strong><?= e($r['title']) ?></strong></a><br><small class="muted"><?= e(fmt_date(substr($r['created_at'], 0, 10))) ?></small></td>
            <td><?= e(Expenses::money((float)$r['per_diem_total'])) ?></td><td><strong><?= e(Expenses::money((float)$r['total'])) ?></strong></td>
            <td><span class="tag tag--exp-<?= e($r['status']) ?>"><?= e(t('expense.status.' . $r['status'])) ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$mine): ?><tr><td colspan="4" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
  <section class="panel">
    <h2><?= e(t('expense.new')) ?></h2>
    <form method="post" action="/expenses" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('expense.for_trip')) ?><select name="trip_id"><option value=""><?= e(t('expense.no_trip')) ?></option>
        <?php foreach ($trips as $tr): ?><option value="<?= (int)$tr['id'] ?>"><?= e($tr['destination_city'] . ' · ' . fmt_date($tr['start_date']) . '–' . fmt_date($tr['end_date'])) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('news.title')) ?><input name="title" maxlength="190" placeholder="<?= e(t('expense.title_ph')) ?>"></label>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
      <small class="muted"><?= e(t('expense.trip_hint')) ?></small>
    </form>
  </section>
  <?php if ($payable): ?>
  <section class="panel span-3">
    <h2><?= e(t('expense.to_pay')) ?> <span class="badge"><?= count($payable) ?></span></h2>
    <?php foreach ($payable as $p): ?>
      <article class="request"><div class="grow"><strong><?= e($p['first_name'] . ' ' . $p['last_name']) ?></strong> · <a href="/expenses/<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a> · <strong><?= e(Expenses::money((float)$p['total'])) ?></strong></div>
        <form method="post" action="/expenses/<?= (int)$p['id'] ?>/paid"><?= Csrf::field() ?><button class="btn btn--primary"><?= e(t('expense.mark_paid')) ?></button></form></article>
    <?php endforeach; ?>
  </section>
  <?php endif; ?>
</div>
