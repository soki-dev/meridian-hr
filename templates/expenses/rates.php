<?php use Meridian\Core\Csrf; ?>
<p><a class="link" href="/expenses">← <?= e(t('nav.expenses')) ?></a></p>
<div class="grid">
  <section class="panel span-2">
    <p class="warn"><?= e(t('expense.rates_disclaimer')) ?></p>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('admin.country')) ?></th><th><?= e(t('expense.kind.full')) ?></th><th><?= e(t('expense.kind.partial')) ?></th><th><?= e(t('expense.valid_from')) ?></th></tr></thead>
      <tbody><?php foreach ($rates as $r): ?><tr><td><?= e($r['label']) ?> <small class="muted"><?= e($r['country']) ?></small></td>
        <td><?= e(number_format((float)$r['full_day'], 2, ',', '.')) ?> €</td><td><?= e(number_format((float)$r['partial_day'], 2, ',', '.')) ?> €</td><td><?= e(fmt_date($r['valid_from'])) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
  </section>
  <section class="panel">
    <h2><?= e(t('expense.new_rate')) ?></h2>
    <form method="post" action="/expenses/rates" class="stack">
      <?= Csrf::field() ?>
      <div class="row"><label><?= e(t('admin.country')) ?><input name="country" maxlength="2" size="3" required placeholder="DE"></label>
        <label class="grow"><?= e(t('admin.name')) ?><input name="label" required></label></div>
      <div class="row"><label class="grow"><?= e(t('expense.kind.full')) ?><input name="full_day" required inputmode="decimal"></label>
        <label class="grow"><?= e(t('expense.kind.partial')) ?><input name="partial_day" required inputmode="decimal"></label></div>
      <label><?= e(t('expense.valid_from')) ?><input type="date" name="valid_from" value="<?= gmdate('Y') ?>-01-01"></label>
      <button class="btn btn--primary"><?= e(t('common.save')) ?></button>
      <small class="muted"><?= e(t('expense.rates_hint')) ?></small>
    </form>
  </section>
</div>
