<?php
/** Stempeluhr-Karte. Erwartet $open, $onBreak und optional $presence. */
use Meridian\Core\Csrf;
?>
<section class="panel clock">
  <div class="clock__head">
    <h2><?= e(t('time.clock')) ?></h2>
    <span class="clock__now" data-clock></span>
  </div>
  <?php if ($open): ?>
    <p class="clock__state">
      <span class="pill pill--<?= $onBreak ? 'break' : e($open['work_place']) ?>"><span class="dot"></span><?= e(t($onBreak ? 'place.break' : 'place.' . $open['work_place'])) ?></span>
      <?= e(t('time.since', ['t' => local_time($open['started_at'], user_tz())])) ?>
      · <span data-elapsed="<?= e(gmdate('c', strtotime($open['started_at'] . ' UTC'))) ?>"></span>
    </p>
    <div class="row">
      <form method="post" action="/time/break"><?= Csrf::field() ?><button class="btn"><?= e(t($onBreak ? 'time.break_end' : 'time.break_start')) ?></button></form>
      <form method="post" action="/time/out"><?= Csrf::field() ?><button class="btn btn--danger"><?= e(t('time.clock_out')) ?></button></form>
    </div>
  <?php else: ?>
    <p class="clock__state muted"><?= e(t('time.out_hint')) ?></p>
    <a class="btn btn--primary" href="/time"><?= e(t('time.clock_in')) ?></a>
  <?php endif; ?>
</section>
