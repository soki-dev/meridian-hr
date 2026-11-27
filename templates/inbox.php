<?php
use Meridian\Core\Auth;
use Meridian\Core\Csrf;
use Meridian\Core\I18n;
use Meridian\Domain\Absences;
$u = Auth::user();
?>
<div class="grid">
  <section class="panel span-3">
    <h2><?= e(t('inbox.absences')) ?> <span class="badge"><?= count($absences) ?></span></h2>
    <?php if (!$absences): ?><p class="muted"><?= e(t('inbox.empty')) ?></p><?php endif; ?>
    <?php foreach ($absences as $a): ?>
      <article class="request">
        <div class="grow">
          <strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong>
          <span class="swatch" style="--c: <?= e($a['color']) ?>"></span><?= e(Absences::label($a, $u, I18n::locale())) ?>
          · <?= e(fmt_date($a['start_date'])) ?><?= $a['end_date'] !== $a['start_date'] ? ' – ' . e(fmt_date($a['end_date'])) : '' ?>
          · <?= e(t('absence.n_days', ['d' => fmt_days((float)$a['days'])])) ?>
          <?php if ($a['status'] === 'pending_hr'): ?><span class="tag tag--pending_hr"><?= e(t('status.pending_hr')) ?></span><?php endif; ?>
          <?php if ($a['note']): ?><p class="muted">„<?= e($a['note']) ?>“</p><?php endif; ?>
          <?php if ($a['conflicts']): ?>
            <p class="warn"><?= e(t('inbox.conflicts')) ?>:
              <?= e(implode(', ', array_map(fn($c) => $c['first_name'] . ' ' . $c['last_name'] . ' (' . fmt_date($c['start_date']) . '–' . fmt_date($c['end_date']) . ')', $a['conflicts']))) ?></p>
          <?php endif; ?>
        </div>
        <form method="post" action="/inbox/absence/<?= (int)$a['id'] ?>" class="row">
          <?= Csrf::field() ?>
          <input name="note" placeholder="<?= e(t('inbox.note_ph')) ?>" maxlength="500" aria-label="<?= e(t('inbox.note_ph')) ?>">
          <button class="btn" name="decision" value="reject"><?= e(t('inbox.reject')) ?></button>
          <button class="btn btn--primary" name="decision" value="approve"><?= e(t('inbox.approve')) ?></button>
        </form>
      </article>
    <?php endforeach; ?>
  </section>

  <section class="panel span-3">
    <h2><?= e(t('inbox.corrections')) ?> <span class="badge"><?= count($corrections) ?></span></h2>
    <?php if (!$corrections): ?><p class="muted"><?= e(t('inbox.empty')) ?></p><?php endif; ?>
    <?php foreach ($corrections as $c): $tz = $c['timezone'] ?: 'Europe/Berlin'; ?>
      <article class="request">
        <div class="grow">
          <strong><?= e($c['first_name'] . ' ' . $c['last_name']) ?></strong> ·
          <?php if ($c['time_entry_id']): ?>
            <?= e(local_time($c['old_start'], $tz, 'd.m.Y H:i')) ?>–<?= e(local_time($c['old_end'], $tz)) ?> → <strong><?= e(local_time($c['requested_start'], $tz, 'H:i')) ?>–<?= e(local_time($c['requested_end'], $tz)) ?></strong>
          <?php else: ?>
            <?= e(t('inbox.new_entry')) ?>: <strong><?= e(local_time($c['requested_start'], $tz, 'd.m.Y H:i')) ?>–<?= e(local_time($c['requested_end'], $tz)) ?></strong>
          <?php endif; ?>
          <p class="muted">„<?= e($c['reason']) ?>“</p>
        </div>
        <form method="post" action="/inbox/correction/<?= (int)$c['id'] ?>" class="row">
          <?= Csrf::field() ?>
          <button class="btn" name="decision" value="reject"><?= e(t('inbox.reject')) ?></button>
          <button class="btn btn--primary" name="decision" value="approve"><?= e(t('inbox.approve')) ?></button>
        </form>
      </article>
    <?php endforeach; ?>
  </section>
</div>
