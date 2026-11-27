<?php use Meridian\Core\Csrf; ?>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('nav.policies')) ?></h2>
    <ul class="filelist">
      <?php foreach ($policies as $p): ?>
        <li class="<?= $p['requires_ack'] && !$p['my_ack'] && $emp ? 'is-unread' : '' ?>">
          <span class="ico ico-book"></span>
          <span class="grow"><a href="/policies/<?= (int)$p['id'] ?>"><strong><?= e($p['title']) ?></strong></a><br>
            <small class="muted"><?= e(t('policy.version', ['v' => $p['version']])) ?> · <?= e(fmt_date(substr($p['published_at'], 0, 10))) ?></small></span>
          <?php if ($p['requires_ack']): ?>
            <?php if ($emp): ?><span class="tag tag--<?= $p['my_ack'] ? 'done' : 'pending' ?>"><?= e(t($p['my_ack'] ? 'policy.confirmed' : 'policy.to_confirm')) ?></span><?php endif; ?>
            <?php if (can('policies.manage')): ?><small class="muted"><?= (int)$p['acks'] ?>/<?= (int)$active ?></small><?php endif; ?>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if (!$policies): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
  </section>
  <?php if (can('policies.manage')): ?>
  <section class="panel">
    <h2><?= e(t('policy.new')) ?></h2>
    <form method="post" action="/policies" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('news.title')) ?><input name="title" required maxlength="190"></label>
      <label><?= e(t('news.body')) ?><textarea name="body" rows="10" required></textarea></label>
      <label class="check"><input type="checkbox" name="requires_ack" value="1" checked> <?= e(t('policy.requires_ack')) ?></label>
      <button class="btn btn--primary"><?= e(t('news.publish')) ?></button>
    </form>
  </section>
  <?php endif; ?>
</div>
