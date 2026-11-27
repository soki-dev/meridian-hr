<?php
use Meridian\Core\Csrf;
use Meridian\Domain\TimeClock;
$diff = $weekMinutes - $weeklyTarget;
?>
<div class="grid">
  <section class="panel span-2">
    <div class="clock__head"><h2><?= e(t('time.clock')) ?></h2><span class="clock__now" data-clock></span></div>
    <?php if ($open): ?>
      <p class="clock__state">
        <span class="pill pill--<?= $onBreak ? 'break' : e($open['work_place']) ?>"><span class="dot"></span><?= e(t($onBreak ? 'place.break' : 'place.' . $open['work_place'])) ?></span>
        <?= e(t('time.since', ['t' => local_time($open['started_at'], $tz)])) ?> ·
        <span data-elapsed="<?= e(gmdate('c', strtotime($open['started_at'] . ' UTC'))) ?>"></span>
      </p>
      <div class="row">
        <form method="post" action="/time/break"><?= Csrf::field() ?><button class="btn"><?= e(t($onBreak ? 'time.break_end' : 'time.break_start')) ?></button></form>
        <form method="post" action="/time/out"><?= Csrf::field() ?><button class="btn btn--danger"><?= e(t('time.clock_out')) ?></button></form>
      </div>
      <form method="post" action="/time/task" class="row row--end">
        <?= Csrf::field() ?>
        <label class="grow"><?= e(t('time.current_task')) ?>
          <select name="task_id">
            <option value=""><?= e(t('time.no_task')) ?></option>
            <?php foreach ($tasks as $task): ?><option value="<?= (int)$task['id'] ?>"<?= (int)$open['task_id'] === (int)$task['id'] ? ' selected' : '' ?>><?= e($task['title']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <button class="btn"><?= e(t('common.save')) ?></button>
      </form>
    <?php else: ?>
      <form method="post" action="/time/in" class="stack" id="clockin-form">
        <?= Csrf::field() ?>
        <fieldset class="choices">
          <legend><?= e(t('time.where')) ?></legend>
          <?php foreach (TimeClock::PLACES as $i => $p): ?>
            <label class="choice"><input type="radio" name="place" value="<?= e($p) ?>"<?= $i === 0 ? ' checked' : '' ?>>
              <span class="ico ico-place-<?= e($p) ?>"></span><span><?= e(t('place.' . $p)) ?></span></label>
          <?php endforeach; ?>
        </fieldset>
        <div class="row" data-show-for="client travel" hidden>
          <label class="grow"><?= e(t('time.destination')) ?>
            <select name="location_id">
              <option value=""><?= e(t('time.home_location')) ?></option>
              <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"><?= e($l['name']) ?></option><?php endforeach; ?>
            </select>
          </label>
          <label class="grow"><?= e(t('time.place_label')) ?><input name="place_label" maxlength="190" placeholder="<?= e(t('time.place_label_ph')) ?>"></label>
        </div>
        <?php if ($cityMode): ?>
          <div data-show-for="client travel" hidden>
            <label class="check"><input type="checkbox" id="share-city"> <?= e(t('time.share_city')) ?></label>
            <input type="hidden" name="approx_lat"><input type="hidden" name="approx_lng">
            <small class="muted"><?= e(t('time.share_city_hint')) ?></small>
          </div>
        <?php endif; ?>
        <label><?= e(t('time.task')) ?>
          <select name="task_id">
            <option value=""><?= e(t('time.no_task')) ?></option>
            <?php foreach ($tasks as $task): ?><option value="<?= (int)$task['id'] ?>"><?= e($task['title']) ?><?= $task['project'] ? ' · ' . e($task['project']) : '' ?></option><?php endforeach; ?>
          </select>
        </label>
        <p class="hint"><span class="ico ico-shield"></span><?= e(t('time.visibility_hint')) ?></p>
        <button class="btn btn--primary btn--lg"><?= e(t('time.clock_in')) ?></button>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2><?= e(t('time.week')) ?></h2>
    <p class="big"><?= e(fmt_minutes($weekMinutes)) ?></p>
    <p class="muted"><?= e(t('time.target', ['h' => fmt_minutes($weeklyTarget)])) ?></p>
    <div class="meter"><span style="--v: <?= min(100, $weeklyTarget ? (int)round($weekMinutes / $weeklyTarget * 100) : 0) ?>%"></span></div>
    <p class="<?= $diff > 0 ? 'ok' : 'muted' ?>"><?= e(t('time.diff', ['h' => fmt_minutes($diff)])) ?></p>
    <?php if (can('time.export')): ?>
      <form method="get" action="/time/export" class="row row--end">
        <label class="grow"><?= e(t('time.export')) ?><input type="month" name="month" value="<?= gmdate('Y-m') ?>"></label>
        <button class="btn"><?= e(t('common.download')) ?></button>
      </form>
    <?php endif; ?>
  </section>

  <section class="panel span-3">
    <h2><?= e(t('time.history')) ?></h2>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('time.entries')) ?></th><th><?= e(t('time.breaks')) ?></th><th><?= e(t('time.worked')) ?></th><th><?= e(t('time.checks')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($days as $date => $d): ?>
        <tr>
          <td><?= e(fmt_date($date)) ?></td>
          <td><?php foreach ($d['entries'] as $en): ?>
            <div><?= e(local_time($en['started_at'], $tz)) ?>–<?= $en['ended_at'] ? e(local_time($en['ended_at'], $tz)) : '…' ?>
              <small class="muted"><?= e(t('place.' . $en['work_place'])) ?><?= $en['source'] === 'correction' ? ' · ' . e(t('time.corrected')) : '' ?></small></div>
          <?php endforeach; ?><?= !$d['entries'] ? '<span class="muted">–</span>' : '' ?></td>
          <td><?= e(fmt_minutes($d['breaks'])) ?></td>
          <td><strong><?= e(fmt_minutes($d['work'])) ?></strong></td>
          <td><?php foreach ($d['warnings'] as $w): ?><div class="warn"><?= e(t($w['code'], $w['vars'])) ?></div><?php endforeach; ?>
            <?= !$d['warnings'] && $d['entries'] ? '<span class="ok">✓</span>' : '' ?></td>
          <td>
            <?php $last = end($d['entries']); if ($last && $last['ended_at']): ?>
              <button class="link" type="button" data-correct='<?= e(json_encode(['entry' => (int)$last['id'], 'date' => $date,
                  'start' => local_time($last['started_at'], $tz), 'end' => local_time($last['ended_at'], $tz)])) ?>'><?= e(t('time.correct')) ?></button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>

  <section class="panel span-2" id="correction">
    <h2><?= e(t('time.correction')) ?></h2>
    <p class="muted"><?= e(t('time.correction_hint')) ?></p>
    <form method="post" action="/time/correction" class="stack" id="correction-form">
      <?= Csrf::field() ?>
      <input type="hidden" name="entry_id" value="">
      <div class="row">
        <label><?= e(t('common.date')) ?><input type="date" name="date" required value="<?= e((new DateTimeImmutable('yesterday'))->format('Y-m-d')) ?>"></label>
        <label><?= e(t('time.start')) ?><input type="time" name="start" required></label>
        <label><?= e(t('time.end')) ?><input type="time" name="end" required></label>
      </div>
      <label><?= e(t('time.reason')) ?><input name="reason" required minlength="5" maxlength="500"></label>
      <button class="btn"><?= e(t('time.correction_send')) ?></button>
    </form>
  </section>

  <section class="panel">
    <h2><?= e(t('time.my_corrections')) ?></h2>
    <ul class="list">
      <?php foreach ($corrections as $c): ?>
        <li><span class="tag tag--<?= e($c['status']) ?>"><?= e(t('status.' . $c['status'])) ?></span>
          <?= e(local_time($c['requested_start'], $tz, 'd.m. H:i')) ?>–<?= e(local_time($c['requested_end'], $tz)) ?></li>
      <?php endforeach; ?>
      <?php if (!$corrections): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
  </section>
</div>
