<?php use Meridian\Core\Csrf; use Meridian\Domain\Trips; ?>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('trip.mine')) ?></h2>
    <?php if ($active): ?><p class="hint"><span class="ico ico-plane"></span><?= e(t('trip.active_hint', ['city' => $active['destination_city']])) ?></p><?php endif; ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('trip.destination')) ?></th><th><?= e(t('absence.period')) ?></th><th><?= e(t('trip.purpose')) ?></th><th><?= e(t('common.status')) ?></th><th></th></tr></thead>
      <tbody>
        <?php foreach ($trips as $tr): ?>
          <tr><td><strong><?= e($tr['location'] ?? $tr['destination_city']) ?></strong> <small class="muted"><?= e($tr['destination_country']) ?></small></td>
            <td><?= e(fmt_date($tr['start_date'])) ?><?= $tr['end_date'] !== $tr['start_date'] ? ' – ' . e(fmt_date($tr['end_date'])) : '' ?></td>
            <td><?= e($tr['purpose']) ?><br><small class="muted"><?= e(t('transport.' . $tr['transport'])) ?><?= $tr['estimated_cost'] ? ' · ~' . (int)$tr['estimated_cost'] . ' €' : '' ?></small></td>
            <td><span class="tag tag--<?= e($tr['status']) ?>"><?= e(t('status.' . $tr['status'])) ?></span><?= $tr['decision_note'] ? '<br><small class="muted">' . e($tr['decision_note']) . '</small>' : '' ?></td>
            <td><?php if (in_array($tr['status'], ['pending', 'approved'], true) && $tr['end_date'] >= gmdate('Y-m-d')): ?>
              <form method="post" action="/trips/<?= (int)$tr['id'] ?>/cancel" data-confirm="<?= e(t('absence.cancel_confirm')) ?>"><?= Csrf::field() ?><button class="link"><?= e(t('common.cancel')) ?></button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$trips): ?><tr><td colspan="5" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
  <section class="panel">
    <h2><?= e(t('trip.request')) ?></h2>
    <form method="post" action="/trips" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('trip.to_location')) ?><select name="location_id"><option value=""><?= e(t('trip.other_city')) ?></option>
        <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('trip.city')) ?><input name="city" list="city-list" placeholder="<?= e(t('trip.city_ph')) ?>"></label>
      <datalist id="city-list"><?php foreach ($cities as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
      <div class="row">
        <label class="grow"><?= e(t('absence.from')) ?><input type="date" name="start_date" required></label>
        <label class="grow"><?= e(t('absence.to')) ?><input type="date" name="end_date"></label>
      </div>
      <label><?= e(t('trip.purpose')) ?><input name="purpose" required maxlength="255" placeholder="<?= e(t('trip.purpose_ph')) ?>"></label>
      <div class="row">
        <label class="grow"><?= e(t('trip.transport')) ?><select name="transport"><?php foreach (Trips::TRANSPORT as $tp): ?><option value="<?= $tp ?>"><?= e(t('transport.' . $tp)) ?></option><?php endforeach; ?></select></label>
        <label class="grow"><?= e(t('trip.cost')) ?><input type="number" name="estimated_cost" min="0" step="10"></label>
      </div>
      <p class="hint"><span class="ico ico-globe"></span><?= e(t('trip.globe_hint')) ?></p>
      <button class="btn btn--primary"><?= e(t('absence.submit')) ?></button>
    </form>
  </section>
</div>
