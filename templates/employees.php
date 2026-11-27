<section class="panel">
  <form method="get" class="row row--end">
    <label class="grow"><?= e(t('common.search')) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('employee.search_ph')) ?>"></label>
    <label><?= e(t('employee.department')) ?><select name="department_id" data-autosubmit><option value=""><?= e(t('common.all')) ?></option>
      <?php foreach ($departments as $d): ?><option value="<?= (int)$d['id'] ?>"<?= (int)input('department_id') === (int)$d['id'] ? ' selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></label>
    <label><?= e(t('employee.location')) ?><select name="location_id" data-autosubmit><option value=""><?= e(t('common.all')) ?></option>
      <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= (int)input('location_id') === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
    <button class="btn"><?= e(t('common.search')) ?></button>
    <?php if (can('employees.edit')): ?><a class="btn btn--primary" href="/employees/new">+ <?= e(t('employee.new')) ?></a><?php endif; ?>
  </form>
  <p class="muted"><?= e(t('employee.count', ['n' => count($rows)])) ?></p>
  <div class="table-wrap">
  <table class="table">
    <thead><tr><th><?= e(t('employee.name')) ?></th><th><?= e(t('employee.job_title')) ?></th><th><?= e(t('employee.department')) ?></th><th><?= e(t('employee.location')) ?></th><th><?= e(t('time.status')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="/employees/<?= (int)$r['id'] ?>"><?= e($r['last_name'] . ', ' . $r['first_name']) ?></a>
          <?php if ($r['status'] !== 'active'): ?><span class="tag"><?= e(t('employee.status.' . $r['status'])) ?></span><?php endif; ?></td>
        <td><?= e($r['job_title'] ?? '') ?></td>
        <td><?php if ($r['department']): ?><span class="swatch" style="--c: <?= e($r['department_color']) ?>"></span><?= e($r['department']) ?><?php endif; ?></td>
        <td><?= e($r['location'] ?? '') ?></td>
        <td><?php if ($r['presence']): ?><span class="pill pill--<?= e($r['presence']) ?> pill--sm"><span class="dot"></span><?= e(t('place.' . $r['presence'])) ?></span><?php else: ?><span class="muted">–</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
