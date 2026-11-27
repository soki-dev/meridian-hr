<?php use Meridian\Core\Csrf; ?>
<div class="grid">
  <section class="panel span-2">
    <?php foreach ($items as $n): ?>
      <article class="news">
        <h3><?= e($n['title']) ?></h3>
        <p><?= nl2br(e($n['body'])) ?></p>
        <small class="muted"><?= e(fmt_date(substr($n['published_at'], 0, 10))) ?><?= $n['location'] ? ' · ' . e($n['location']) : ' · ' . e(t('news.everyone')) ?></small>
      </article>
    <?php endforeach; ?>
    <?php if (!$items): ?><p class="muted"><?= e(t('news.none')) ?></p><?php endif; ?>
  </section>
  <?php if (can('news.publish')): ?>
  <section class="panel">
    <h2><?= e(t('news.new')) ?></h2>
    <form method="post" action="/news" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('news.title')) ?><input name="title" required maxlength="190"></label>
      <label><?= e(t('news.body')) ?><textarea name="body" rows="6" required maxlength="5000"></textarea></label>
      <label><?= e(t('news.audience')) ?><select name="location_id"><option value=""><?= e(t('news.everyone')) ?></option>
        <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn--primary"><?= e(t('news.publish')) ?></button>
    </form>
  </section>
  <?php endif; ?>
</div>
