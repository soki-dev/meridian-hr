<?php use Meridian\Core\Csrf; ?>
<p><a class="link" href="/performance">← <?= e(t('nav.performance')) ?></a></p>
<div class="grid">
  <section class="panel span-2">
    <?php if (!$goals): ?><p class="muted"><?= e(t('goal.none')) ?></p><?php endif; ?>
    <ul class="goals">
      <?php foreach ($goals as $g): ?>
        <li class="goal<?= $g['status'] !== 'active' ? ' is-muted' : '' ?>">
          <div class="row"><strong class="grow"><?= e($g['title']) ?></strong><span class="tag"><?= e($g['period']) ?></span><span class="tag"><?= e(t('goal.status.' . $g['status'])) ?></span></div>
          <?php if ($g['description']): ?><p class="muted"><?= e($g['description']) ?></p><?php endif; ?>
          <div class="meter"><span style="--v: <?= (int)$g['progress'] ?>%"></span></div><small><?= (int)$g['progress'] ?> %</small>
          <?php foreach ($g['krs'] as $kr): ?><p class="muted kr"><?= e($kr['title']) ?>: <?= e(rtrim(rtrim((string)$kr['current_value'], '0'), '.')) ?> / <?= e(rtrim(rtrim((string)$kr['target'], '0'), '.')) ?> <?= e($kr['unit'] ?? '') ?></p><?php endforeach; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php if ($canEdit): ?>
  <section class="panel">
    <h2><?= e(t('goal.new')) ?></h2>
    <form method="post" action="/goals" class="stack">
      <?= Csrf::field() ?><input type="hidden" name="employee_id" value="<?= (int)$e['id'] ?>">
      <label><?= e(t('task.title')) ?><input name="title" required maxlength="190"></label>
      <label><?= e(t('goal.description')) ?><textarea name="description" rows="3"></textarea></label>
      <label><?= e(t('goal.period')) ?><input name="period" value="<?= e($period) ?>"></label>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
    </form>
  </section>
  <?php endif; ?>
</div>
