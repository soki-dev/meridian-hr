<?php use Meridian\Core\Auth; use Meridian\Core\Csrf; ?>
<p><a class="link" href="/policies">← <?= e(t('nav.policies')) ?></a></p>
<div class="grid">
  <article class="panel span-2 prose">
    <p class="muted"><?= e(t('policy.version', ['v' => $p['version']])) ?> · <?= e(fmt_date(substr($p['published_at'], 0, 10))) ?></p>
    <?= nl2br(e($p['body'])) ?>
    <?php if ($p['requires_ack'] && Auth::user()['employee_id']): ?>
      <hr>
      <?php if ($myAck): ?>
        <p class="ok">✓ <?= e(t('policy.acked_on', ['d' => local_time($myAck, user_tz(), 'd.m.Y H:i')])) ?></p>
      <?php else: ?>
        <form method="post" action="/policies/<?= (int)$p['id'] ?>/ack"><?= Csrf::field() ?>
          <label class="check"><input type="checkbox" required> <?= e(t('policy.ack_text')) ?></label>
          <button class="btn btn--primary"><?= e(t('policy.ack')) ?></button></form>
      <?php endif; ?>
    <?php endif; ?>
  </article>
  <?php if (can('policies.manage')): ?>
  <div class="stack">
    <?php if ($p['requires_ack']): ?>
    <section class="panel">
      <h2><?= e(t('policy.missing', ['n' => count($missing)])) ?></h2>
      <ul class="list list--scroll"><?php foreach ($missing as $m): ?><li><?= e($m['first_name'] . ' ' . $m['last_name']) ?> <small class="muted"><?= e($m['department'] ?? '') ?></small></li><?php endforeach; ?></ul>
    </section>
    <?php endif; ?>
    <section class="panel">
      <h2><?= e(t('policy.new_version')) ?></h2>
      <form method="post" action="/policies" class="stack">
        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
        <label><?= e(t('news.title')) ?><input name="title" required value="<?= e($p['title']) ?>"></label>
        <label><?= e(t('news.body')) ?><textarea name="body" rows="10" required><?= e($p['body']) ?></textarea></label>
        <label class="check"><input type="checkbox" name="requires_ack" value="1"<?= $p['requires_ack'] ? ' checked' : '' ?>> <?= e(t('policy.requires_ack')) ?></label>
        <button class="btn"><?= e(t('policy.publish_version')) ?></button>
        <small class="muted"><?= e(t('policy.version_hint')) ?></small>
      </form>
    </section>
  </div>
  <?php endif; ?>
</div>
