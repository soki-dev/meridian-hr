<?php use Meridian\Core\Csrf; ?>
<p><a class="link" href="/performance">← <?= e(t('nav.performance')) ?></a></p>
<div class="grid">
  <?php foreach (array_merge($templates, [['id' => 0, 'name' => '', 'questions' => ""]]) as $tp): ?>
    <section class="panel">
      <h2><?= e($tp['id'] ? $tp['name'] : t('documents.new_template')) ?></h2>
      <form method="post" action="/reviews/templates" class="stack">
        <?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$tp['id'] ?>">
        <label><?= e(t('admin.name')) ?><input name="name" required value="<?= e($tp['name']) ?>"></label>
        <label><?= e(t('perf.questions')) ?><textarea name="questions" rows="10" class="mono" required><?= e($tp['questions']) ?></textarea></label>
        <small class="muted"><?= e(t('perf.questions_hint')) ?></small>
        <button class="btn"><?= e(t('common.save')) ?></button>
      </form>
    </section>
  <?php endforeach; ?>
</div>
