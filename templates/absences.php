<?php
use Meridian\Core\Auth;
use Meridian\Core\Csrf;
use Meridian\Core\I18n;
use Meridian\Domain\Absences;
$u = Auth::user();
$loc = I18n::locale();
?>
<div class="grid">
  <section class="panel">
    <h2><?= e(t('absence.balance')) ?> <?= gmdate('Y') ?></h2>
    <div class="balance">
      <div><strong><?= e(fmt_days($balance['remaining'])) ?></strong><span><?= e(t('absence.remaining')) ?></span></div>
      <div><strong><?= e(fmt_days($balance['approved'])) ?></strong><span><?= e(t('absence.taken')) ?></span></div>
      <div><strong><?= e(fmt_days($balance['pending'])) ?></strong><span><?= e(t('absence.pending')) ?></span></div>
    </div>
    <p class="muted"><?= e(t('absence.entitlement', ['d' => fmt_days($balance['entitlement'])])) ?></p>
  </section>

  <section class="panel span-2">
    <h2><?= e(t('absence.request')) ?></h2>
    <form method="post" action="/absences" class="stack">
      <?= Csrf::field() ?>
      <div class="row">
        <label class="grow"><?= e(t('absence.type')) ?>
          <select name="type_id" required id="absence-type">
            <?php foreach ($types as $ty): ?>
              <option value="<?= (int)$ty['id'] ?>" data-sensitive="<?= (int)$ty['is_sensitive'] ?>"><?= e($loc === 'de' ? $ty['name_de'] : $ty['name_en']) ?><?= (int)$ty['needs_approval'] ? '' : ' (' . e(t('absence.notify_only')) . ')' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label><?= e(t('absence.from')) ?><input type="date" name="start_date" required min="<?= gmdate('Y') - 1 ?>-01-01"></label>
        <label><?= e(t('absence.to')) ?><input type="date" name="end_date"></label>
      </div>
      <div class="row">
        <label class="check"><input type="checkbox" name="half_day" value="1"> <?= e(t('absence.half_day')) ?></label>
        <label class="grow"><?= e(t('absence.substitute')) ?>
          <select name="substitute_id"><option value="">–</option>
            <?php foreach ($colleagues as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['first_name'] . ' ' . $c['last_name']) ?></option><?php endforeach; ?>
          </select>
        </label>
      </div>
      <label data-note><?= e(t('absence.note')) ?><input name="note" maxlength="500"></label>
      <p class="hint" data-sensitive-hint hidden><span class="ico ico-shield"></span><?= e(t('absence.sick_hint')) ?></p>
      <button class="btn btn--primary"><?= e(t('absence.submit')) ?></button>
    </form>
  </section>

  <section class="panel span-2">
    <h2><?= e(t('absence.mine')) ?></h2>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th><?= e(t('absence.type')) ?></th><th><?= e(t('absence.period')) ?></th><th><?= e(t('absence.days')) ?></th><th><?= e(t('common.status')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($mine as $a): ?>
        <tr>
          <td><span class="swatch" style="--c: <?= e($a['color']) ?>"></span><?= e(Absences::label($a, $u, $loc)) ?></td>
          <td><?= e(fmt_date($a['start_date'])) ?><?= $a['end_date'] !== $a['start_date'] ? ' – ' . e(fmt_date($a['end_date'])) : '' ?></td>
          <td><?= e(fmt_days((float)$a['days'])) ?></td>
          <td><span class="tag tag--<?= e($a['status']) ?>"><?= e(t('status.' . $a['status'])) ?></span></td>
          <td><?php if (in_array($a['status'], Absences::OPEN, true) || ($a['status'] === 'approved' && $a['start_date'] > gmdate('Y-m-d'))): ?>
            <form method="post" action="/absences/<?= (int)$a['id'] ?>/cancel" data-confirm="<?= e(t('absence.cancel_confirm')) ?>"><?= Csrf::field() ?><button class="link"><?= e(t('common.cancel')) ?></button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine): ?><tr><td colspan="5" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table>
    </div>
  </section>

  <section class="panel">
    <h2><?= e(t('absence.holidays')) ?></h2>
    <ul class="list">
      <?php foreach (array_slice($holidays, 0, 8, true) as $date => $name): ?><li><span class="date"><?= e(fmt_date($date)) ?></span> <?= e($name) ?></li><?php endforeach; ?>
      <?php if (!$holidays): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
    <a class="link" href="/absences/calendar"><?= e(t('nav.calendar')) ?> →</a>
  </section>
</div>
