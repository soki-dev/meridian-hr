<?php use Meridian\Controller\AssetController; use Meridian\Core\Csrf; ?>
<div class="grid">
  <section class="panel span-2">
    <div class="row">
      <h2 class="grow"><?= e(t('nav.assets')) ?></h2>
      <?php foreach (['' => 'common.all', 'issued' => 'asset.issued', 'free' => 'asset.free'] as $f => $label): ?>
        <a class="btn btn--sm<?= $filter === $f ? ' btn--primary' : '' ?>" href="?filter=<?= e($f) ?>"><?= e(t($label)) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('asset.label')) ?></th><th><?= e(t('asset.serial')) ?></th><th><?= e(t('asset.holder')) ?></th><th></th></tr></thead>
      <tbody>
        <?php foreach ($assets as $a): ?>
          <tr>
            <td><span class="tag"><?= e(t('asset.type.' . $a['type'])) ?></span> <?= e($a['label']) ?><?= $a['note'] ? '<br><small class="muted">' . e($a['note']) . '</small>' : '' ?></td>
            <td><code><?= e($a['serial_no'] ?? '') ?></code></td>
            <td><?php if ($a['employee_id']): ?><a href="/employees/<?= (int)$a['employee_id'] ?>"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></a>
              <br><small class="muted"><?= e(t('asset.since', ['d' => fmt_date($a['issued_at'])])) ?></small>
              <?php if ($a['exit_date']): ?><br><span class="tag tag--pending"><?= e(t('asset.return_by', ['d' => fmt_date($a['exit_date'])])) ?></span><?php endif; ?>
            <?php else: ?><span class="muted"><?= e(t('asset.in_stock')) ?></span><?php endif; ?></td>
            <td><form method="post" action="/assets/<?= (int)$a['id'] ?>/move" class="row"><?= Csrf::field() ?>
              <select name="employee_id" aria-label="<?= e(t('asset.holder')) ?>"><option value=""><?= e(t('asset.in_stock')) ?></option>
                <?php foreach ($employees as $e): ?><option value="<?= (int)$e['id'] ?>"<?= (int)$a['employee_id'] === (int)$e['id'] ? ' selected' : '' ?>><?= e($e['last_name'] . ', ' . $e['first_name']) ?></option><?php endforeach; ?></select>
              <button class="btn btn--sm"><?= e(t('common.save')) ?></button></form></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$assets): ?><tr><td colspan="4" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
  <section class="panel">
    <h2><?= e(t('asset.new')) ?></h2>
    <form method="post" action="/assets" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('asset.type')) ?><select name="type"><?php foreach (AssetController::TYPES as $tp): ?><option value="<?= $tp ?>"><?= e(t('asset.type.' . $tp)) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('asset.label')) ?><input name="label" required maxlength="190" placeholder="MacBook Air 13″"></label>
      <label><?= e(t('asset.serial')) ?><input name="serial_no" maxlength="120"></label>
      <label><?= e(t('asset.note')) ?><input name="note" maxlength="255"></label>
      <label><?= e(t('asset.holder')) ?><select name="employee_id"><option value=""><?= e(t('asset.in_stock')) ?></option>
        <?php foreach ($employees as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['last_name'] . ', ' . $e['first_name']) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
    </form>
  </section>
</div>
