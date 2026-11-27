<?php use Meridian\Core\Csrf; use Meridian\Domain\Expenses; ?>
<p><a class="link" href="/expenses">← <?= e(t('nav.expenses')) ?></a></p>
<div class="kpis">
  <div class="kpi"><span><?= e(t('expense.per_diem')) ?></span><strong><?= e(Expenses::money((float)$r['per_diem_total'])) ?></strong></div>
  <div class="kpi"><span><?= e(t('expense.receipts')) ?></span><strong><?= e(Expenses::money((float)$r['total'] - (float)$r['per_diem_total'])) ?></strong></div>
  <div class="kpi"><span><?= e(t('expense.total')) ?></span><strong><?= e(Expenses::money((float)$r['total'])) ?></strong></div>
  <div class="kpi"><span><?= e(t('common.status')) ?></span><strong><span class="tag tag--exp-<?= e($r['status']) ?>"><?= e(t('expense.status.' . $r['status'])) ?></span></strong></div>
</div>
<p class="muted"><?= e($emp['first_name'] . ' ' . $emp['last_name']) ?><?= $trip ? ' · ' . e(t('expense.trip_to', ['city' => $trip['destination_city'], 'from' => fmt_date($trip['start_date']), 'to' => fmt_date($trip['end_date'])])) : '' ?>
  <?= $r['decision_note'] ? ' · „' . e($r['decision_note']) . '“' : '' ?></p>

<div class="grid">
  <section class="panel span-2" id="items">
    <h2><?= e(t('expense.receipts')) ?></h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('expense.category')) ?></th><th><?= e(t('expense.description')) ?></th><th><?= e(t('expense.amount')) ?></th><th></th></tr></thead>
      <tbody>
        <?php foreach ($items as $i): ?>
          <tr><td><?= e(fmt_date($i['expense_date'])) ?></td><td><?= e(t('expense.cat.' . $i['category'])) ?></td>
            <td><?= e($i['description']) ?><?= $i['file_id'] ? ' <a href="/files/' . (int)$i['file_id'] . '" target="_blank" rel="noopener" title="' . e(t('expense.receipt')) . '"><span class="ico ico-file"></span></a>' : '' ?></td>
            <td><strong><?= e(Expenses::money((float)$i['amount'])) ?></strong><?= $i['original_currency'] ? '<br><small class="muted">' . e(number_format((float)$i['original_amount'], 2, ',', '.') . ' ' . $i['original_currency']) . '</small>' : '' ?></td>
            <td><?php if ($editable): ?><form method="post" action="/expenses/items/<?= (int)$i['id'] ?>/delete"><?= Csrf::field() ?><button class="link" aria-label="<?= e(t('common.delete')) ?>">✕</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$items): ?><tr><td colspan="5" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?php if ($editable): ?>
      <form method="post" action="/expenses/<?= (int)$r['id'] ?>/items" enctype="multipart/form-data" class="form-grid">
        <?= Csrf::field() ?>
        <label><?= e(t('common.date')) ?><input type="date" name="expense_date" required value="<?= e($trip['start_date'] ?? gmdate('Y-m-d')) ?>"></label>
        <label><?= e(t('expense.category')) ?><select name="category"><?php foreach (Expenses::CATEGORIES as $c): ?><option value="<?= $c ?>"><?= e(t('expense.cat.' . $c)) ?></option><?php endforeach; ?></select></label>
        <label class="span-all"><?= e(t('expense.description')) ?><input name="description" required maxlength="255" placeholder="<?= e(t('expense.description_ph')) ?>"></label>
        <label><?= e(t('expense.amount_eur')) ?><input name="amount" required inputmode="decimal" placeholder="0,00"></label>
        <label><?= e(t('expense.original')) ?><span class="row"><input name="original_amount" inputmode="decimal" size="7" aria-label="<?= e(t('expense.original')) ?>">
          <select name="currency" aria-label="<?= e(t('expense.currency')) ?>"><?php foreach (Expenses::CURRENCIES as $cur): ?><option><?= $cur ?></option><?php endforeach; ?></select></span></label>
        <label class="span-all"><?= e(t('expense.receipt')) ?><input type="file" name="receipt" accept=".pdf,.png,.jpg,.jpeg"></label>
        <button class="btn"><?= e(t('expense.add_item')) ?></button>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel" id="days">
    <h2><?= e(t('expense.per_diem')) ?></h2>
    <form method="post" action="/expenses/<?= (int)$r['id'] ?>/days" class="stack">
      <?= Csrf::field() ?>
      <?php foreach ($days as $d): $k = (int)$d['id']; ?>
        <div class="perdiem">
          <div class="row"><strong class="grow"><?= e(fmt_date($d['day'])) ?> <small class="muted"><?= e($d['country']) ?></small></strong><strong><?= e(Expenses::money((float)$d['amount'])) ?></strong></div>
          <?php if ($editable): ?>
            <div class="row">
              <select name="kind[<?= $k ?>]" aria-label="<?= e(t('expense.day_kind')) ?>"><option value="partial"<?= $d['kind'] === 'partial' ? ' selected' : '' ?>><?= e(t('expense.kind.partial')) ?></option><option value="full"<?= $d['kind'] === 'full' ? ' selected' : '' ?>><?= e(t('expense.kind.full')) ?></option></select>
              <?php foreach (['breakfast', 'lunch', 'dinner'] as $meal): ?><label class="check"><input type="checkbox" name="<?= $meal ?>[<?= $k ?>]" value="1"<?= $d[$meal] ? ' checked' : '' ?>> <?= e(t('expense.meal.' . $meal)) ?></label><?php endforeach; ?>
              <label class="check"><input type="checkbox" name="remove[<?= $k ?>]" value="1"> ✕</label>
            </div>
          <?php else: ?><small class="muted"><?= e(t('expense.kind.' . $d['kind'])) ?><?= ($d['breakfast'] || $d['lunch'] || $d['dinner']) ? ' · ' . e(t('expense.meals_provided')) : '' ?></small><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (!$days): ?><p class="muted"><?= e(t('expense.no_days')) ?></p><?php endif; ?>
      <?php if ($editable): ?>
        <details><summary><?= e(t('expense.add_day')) ?></summary>
          <div class="row"><input type="date" name="new_day" aria-label="<?= e(t('common.date')) ?>">
            <select name="new_country" aria-label="<?= e(t('admin.country')) ?>"><?php foreach ($countries as $c): ?><option value="<?= e($c['country']) ?>"<?= $c['country'] === ($trip['destination_country'] ?? 'DE') ? ' selected' : '' ?>><?= e($c['label']) ?></option><?php endforeach; ?></select>
            <select name="new_kind" aria-label="<?= e(t('expense.day_kind')) ?>"><option value="partial"><?= e(t('expense.kind.partial')) ?></option><option value="full"><?= e(t('expense.kind.full')) ?></option></select></div>
        </details>
        <button class="btn btn--sm"><?= e(t('expense.recalc')) ?></button>
      <?php endif; ?>
      <small class="muted"><?= e(t('expense.per_diem_hint')) ?></small>
    </form>
  </section>

  <section class="panel span-3 row row--end">
    <?php if ($editable): ?>
      <form method="post" action="/expenses/<?= (int)$r['id'] ?>/submit"><?= Csrf::field() ?><button class="btn btn--primary" data-confirm-btn="<?= e(t('expense.submit_confirm')) ?>"><?= e(t('expense.submit')) ?></button></form>
    <?php endif; ?>
    <?php if ($canDecide): ?>
      <form method="post" action="/inbox/expense/<?= (int)$r['id'] ?>" class="row"><?= Csrf::field() ?>
        <input name="note" placeholder="<?= e(t('inbox.note_ph')) ?>" aria-label="<?= e(t('inbox.note_ph')) ?>">
        <button class="btn" name="decision" value="reject"><?= e(t('inbox.reject')) ?></button>
        <button class="btn btn--primary" name="decision" value="approve"><?= e(t('inbox.approve')) ?></button></form>
    <?php endif; ?>
    <?php if ($canPay): ?><form method="post" action="/expenses/<?= (int)$r['id'] ?>/paid"><?= Csrf::field() ?><button class="btn btn--primary"><?= e(t('expense.mark_paid')) ?></button></form><?php endif; ?>
  </section>
</div>
