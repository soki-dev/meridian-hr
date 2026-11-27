<?php use Meridian\Core\Auth; use Meridian\Core\Csrf; use Meridian\Domain\Files; $u = Auth::user(); ?>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('documents.inbox')) ?></h2>
    <p class="muted"><?= e(t('documents.inbox_hint')) ?></p>
    <ul class="filelist">
      <?php foreach ($files as $f): ?>
        <li class="<?= $f['visible_to_employee'] && !$f['read_at'] && (int)$f['uploaded_by'] !== (int)$u['id'] ? 'is-unread' : '' ?>">
          <span class="ico ico-file"></span>
          <span class="grow"><a href="/files/<?= (int)$f['id'] ?>" target="_blank" rel="noopener"><?= e($f['title']) ?></a><br>
            <small class="muted"><?= e(t('filecat.' . $f['category'])) ?> · <?= e(fmt_date(substr($f['created_at'], 0, 10))) ?> · <?= e(Files::humanSize((int)$f['size'])) ?></small></span>
          <?php if ((int)$f['uploaded_by'] === (int)$u['id']): ?>
            <form method="post" action="/files/<?= (int)$f['id'] ?>/delete" data-confirm="<?= e(t('file.delete_confirm')) ?>"><?= Csrf::field() ?><button class="link"><?= e(t('common.delete')) ?></button></form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if (!$files): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
  </section>
  <section class="panel">
    <h2><?= e(t('documents.upload_own')) ?></h2>
    <p class="muted"><?= e(t('documents.upload_own_hint')) ?></p>
    <form method="post" action="/employees/<?= (int)$u['employee_id'] ?>/files" enctype="multipart/form-data" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('news.title')) ?><input name="title" required maxlength="190" placeholder="<?= e(t('documents.title_ph')) ?>"></label>
      <label><?= e(t('documents.file')) ?><input type="file" name="file" required accept=".pdf,.docx,.png,.jpg,.jpeg"></label>
      <button class="btn btn--primary"><?= e(t('documents.upload')) ?></button>
    </form>
  </section>
</div>
