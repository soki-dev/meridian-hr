<?php use Meridian\Core\Csrf; use Meridian\Domain\Recruiting; ?>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('recruiting.initiative')) ?></h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('employee.name')) ?></th><th><?= e(t('admin.city')) ?></th><th><?= e(t('application.received')) ?></th><th><?= e(t('common.status')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($initiative as $a): ?>
          <tr><td><a href="/recruiting/applications/<?= (int)$a['id'] ?>"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></a></td><td><?= e($a['city'] ?? '') ?></td>
            <td><?= e(fmt_date(substr($a['created_at'], 0, 10))) ?></td><td><span class="tag tag--stage-<?= e($a['stage']) ?>"><?= e(t('stage.' . $a['stage'])) ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$initiative): ?><tr><td colspan="4" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>

    <h2><?= e(t('recruiting.pool')) ?></h2>
    <p class="muted"><?= e(t('recruiting.pool_hint')) ?></p>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('employee.name')) ?></th><th><?= e(t('recruiting.last_job')) ?></th><th><?= e(t('application.pool_until_label')) ?></th><th><?= e(t('recruiting.suggest')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($pool as $c): ?>
          <tr><td><?= $c['last_app'] ? '<a href="/recruiting/applications/' . (int)$c['last_app'] . '">' . e($c['first_name'] . ' ' . $c['last_name']) . '</a>' : e($c['first_name'] . ' ' . $c['last_name']) ?><br><small class="muted"><?= e($c['city'] ?? '') ?></small></td>
            <td><?= e($c['last_job'] ?? t('career.initiative')) ?></td><td><?= e(fmt_date($c['talent_pool_until'])) ?></td>
            <td><?php if ($jobs): ?><form method="post" action="/recruiting/applications" class="row"><?= Csrf::field() ?><input type="hidden" name="candidate_id" value="<?= (int)$c['id'] ?>">
              <select name="job_id" aria-label="<?= e(t('job.title')) ?>"><?php foreach ($jobs as $j): ?><option value="<?= (int)$j['id'] ?>"><?= e($j['title']) ?></option><?php endforeach; ?></select>
              <button class="btn btn--sm"><?= e(t('recruiting.assign')) ?></button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$pool): ?><tr><td colspan="4" class="muted"><?= e(t('common.none')) ?></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>

  <section class="panel">
    <h2><?= e(t('recruiting.manual')) ?></h2>
    <p class="muted"><?= e(t('recruiting.manual_hint')) ?></p>
    <form method="post" action="/recruiting/applications" enctype="multipart/form-data" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('job.title')) ?><select name="job_id"><option value=""><?= e(t('career.initiative')) ?></option>
        <?php foreach ($jobs as $j): ?><option value="<?= (int)$j['id'] ?>"><?= e($j['title']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('employee.first_name')) ?>*<input name="first_name" required></label>
      <label><?= e(t('employee.last_name')) ?>*<input name="last_name" required></label>
      <label><?= e(t('login.email')) ?>*<input type="email" name="email" required></label>
      <label><?= e(t('application.source')) ?><select name="source"><?php foreach (Recruiting::SOURCES as $s): ?><option value="<?= $s ?>"><?= e(t('source.' . $s)) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('career.file')) ?><input type="file" name="file" accept=".pdf,.docx,.png,.jpg,.jpeg"></label>
      <label class="check"><input type="checkbox" name="talent_pool" value="1"> <?= e(t('recruiting.pool_consent_given')) ?></label>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
    </form>
  </section>
</div>
