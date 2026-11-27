<?php
use Meridian\Core\Csrf;
$steps = ['preparation', 'meeting', 'completed', 'acknowledged'];
$idx = array_search($r['status'], $steps, true);
$canEdit = in_array($role, ['employee', 'manager'], true) && !$done && !$mineShared;
?>
<p><a class="link" href="/performance">← <?= e(t('nav.performance')) ?></a></p>
<section class="panel">
  <p class="muted"><?= e($r['e_first'] . ' ' . $r['e_last']) ?> · <?= e(t('perf.with', ['name' => $r['m_first'] . ' ' . $r['m_last']])) ?>
    <?= $r['scheduled_at'] ? ' · ' . e(local_time($r['scheduled_at'], user_tz(), 'd.m.Y H:i')) : '' ?></p>
  <ol class="steps"><?php foreach ($steps as $i => $s): ?><li class="<?= $i < $idx ? 'is-done' : ($i === $idx ? 'is-current' : '') ?>"><?= e(t('review.status.' . $s)) ?></li><?php endforeach; ?></ol>
  <?php if (!$done && $role !== 'hr'): ?><p class="hint"><span class="ico ico-shield"></span><?= e(t('review.privacy_hint')) ?></p><?php endif; ?>
</section>

<form method="post" action="/reviews/<?= (int)$r['id'] ?>/answers">
  <?= Csrf::field() ?>
  <section class="panel review">
    <div class="review__head">
      <span></span>
      <strong><?= e(t('review.self')) ?></strong>
      <strong><?= e(t('review.manager')) ?></strong>
    </div>
    <?php foreach ($questions as $q): ?>
      <?php if (isset($q['section'])): ?><h3><?= e($q['section']) ?></h3><?php continue; endif; ?>
      <div class="review__row">
        <p class="review__q"><?= e($q['q']) ?></p>
        <?php foreach (['self' => 'employee', 'manager' => 'manager'] as $side => $sideRole): $vals = ${$side}; ?>
          <div class="review__a">
            <?php if ($role === $sideRole && $canEdit): ?>
              <textarea name="a[<?= e($q['key']) ?>]" rows="3" aria-label="<?= e($q['q']) ?>"><?= e($vals[$q['key']] ?? '') ?></textarea>
            <?php elseif ($vals === null): ?>
              <span class="muted review__hidden"><?= e(t('review.not_shared')) ?></span>
            <?php else: ?>
              <p><?= nl2br(e($vals[$q['key']] ?? '–')) ?></p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
    <?php if ($canEdit): ?>
      <div class="row row--end">
        <button class="btn"><?= e(t('review.save_draft')) ?></button>
        <button class="btn btn--primary" name="share" value="1" data-confirm-btn="<?= e(t('review.share_confirm')) ?>"><?= e(t('review.share')) ?></button>
      </div>
    <?php elseif ($mineShared && !$done): ?><p class="ok">✓ <?= e(t('review.you_shared')) ?></p><?php endif; ?>
  </section>
</form>

<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('review.agreements')) ?></h2>
    <?php if ($role === 'manager' && !$done): ?>
      <form method="post" action="/reviews/<?= (int)$r['id'] ?>/complete" class="stack">
        <?= Csrf::field() ?>
        <textarea name="agreements" rows="6" placeholder="<?= e(t('review.agreements_ph')) ?>"><?= e($r['agreements'] ?? '') ?></textarea>
        <button class="btn btn--primary" data-confirm-btn="<?= e(t('review.complete_confirm')) ?>"><?= e(t('review.complete')) ?></button>
      </form>
    <?php elseif ($r['agreements']): ?>
      <p class="prose"><?= nl2br(e($r['agreements'])) ?></p>
    <?php else: ?><p class="muted"><?= e(t('review.agreements_pending')) ?></p><?php endif; ?>
    <?php if ($role === 'employee' && $r['status'] === 'completed'): ?>
      <form method="post" action="/reviews/<?= (int)$r['id'] ?>/ack" class="stack">
        <?= Csrf::field() ?>
        <label><?= e(t('review.comment')) ?><textarea name="comment" rows="3"></textarea></label>
        <button class="btn btn--primary"><?= e(t('review.acknowledge')) ?></button>
        <small class="muted"><?= e(t('review.ack_hint')) ?></small>
      </form>
    <?php elseif ($r['acknowledged_at']): ?>
      <p class="ok">✓ <?= e(t('review.acked_on', ['d' => local_time($r['acknowledged_at'], user_tz(), 'd.m.Y')])) ?></p>
      <?php if ($r['employee_comment']): ?><p class="muted">„<?= e($r['employee_comment']) ?>“</p><?php endif; ?>
    <?php endif; ?>
  </section>
  <section class="panel">
    <h2><?= e(t('perf.goals')) ?></h2>
    <ul class="list"><?php foreach ($goals as $g): ?><li><?= e($g['title']) ?> <small class="muted"><?= (int)$g['progress'] ?> %</small></li><?php endforeach; ?></ul>
    <?php if (in_array($role, ['employee', 'manager'], true)): ?>
      <form method="post" action="/goals" class="stack"><?= Csrf::field() ?>
        <input type="hidden" name="employee_id" value="<?= (int)$r['employee_id'] ?>"><input type="hidden" name="review_id" value="<?= (int)$r['id'] ?>">
        <input name="title" required placeholder="<?= e(t('goal.new')) ?>" aria-label="<?= e(t('goal.new')) ?>">
        <button class="btn btn--sm"><?= e(t('common.create')) ?></button></form>
    <?php endif; ?>
  </section>
</div>
