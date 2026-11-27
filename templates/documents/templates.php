<?php use Meridian\Core\Csrf; ?>
<div class="grid">
  <section class="panel">
    <h2><?= e(t('documents.templates')) ?></h2>
    <ul class="list">
      <?php foreach ($templates as $tp): ?>
        <li><a href="?edit=<?= (int)$tp['id'] ?>"<?= $edit && (int)$edit['id'] === (int)$tp['id'] ? ' aria-current="true"' : '' ?>><?= e($tp['name']) ?></a> <small class="muted">· <?= e(t('doccat.' . $tp['category'])) ?></small></li>
      <?php endforeach; ?>
    </ul>
    <a class="btn btn--sm" href="/documents/templates">+ <?= e(t('documents.new_template')) ?></a>
    <p class="hint"><span class="ico ico-shield"></span><?= e(t('documents.generate_hint')) ?></p>
  </section>
  <section class="panel span-2">
    <h2><?= e($edit ? $edit['name'] : t('documents.new_template')) ?></h2>
    <form method="post" action="/documents/templates" class="stack">
      <?= Csrf::field() ?>
      <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="row">
        <label class="grow"><?= e(t('admin.name')) ?><input name="name" required maxlength="190" value="<?= e($edit['name'] ?? '') ?>"></label>
        <label><?= e(t('documents.category')) ?><select name="category"><?php foreach (['letter', 'contract', 'certificate', 'reference', 'other'] as $c): ?><option value="<?= $c ?>"<?= ($edit['category'] ?? '') === $c ? ' selected' : '' ?>><?= e(t('doccat.' . $c)) ?></option><?php endforeach; ?></select></label>
      </div>
      <label><?= e(t('documents.body')) ?><textarea name="body" rows="18" class="mono" required id="tpl-body"><?= e($edit['body'] ?? "# Titel\n\n{{firma.name}}, {{heute}}\n\nText …") ?></textarea></label>
      <details>
        <summary><?= e(t('documents.placeholders')) ?></summary>
        <p class="chips"><?php foreach ($placeholders as $ph): ?><button type="button" class="chip" data-insert="{{<?= e($ph) ?>}}">{{<?= e($ph) ?>}}</button><?php endforeach; ?></p>
        <small class="muted"><?= e(t('documents.syntax')) ?></small>
      </details>
      <button class="btn btn--primary"><?= e(t('common.save')) ?></button>
    </form>
  </section>
</div>
