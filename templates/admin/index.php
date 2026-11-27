<?php
use Meridian\Core\Auth;
use Meridian\Core\Csrf;
use Meridian\Domain\Permissions;
$me = Auth::user();
?>
<div class="grid">
  <?php if (can('admin.settings')): ?>
  <section class="panel span-2" id="settings">
    <h2><?= e(t('admin.settings')) ?></h2>
    <form method="post" action="/admin/settings" class="stack">
      <?= Csrf::field() ?>
      <fieldset class="stack">
        <legend><?= e(t('admin.globe')) ?></legend>
        <label><?= e(t('setting.globe.max_precision')) ?>
          <select name="globe_max_precision">
            <?php foreach (['location', 'city'] as $p): ?><option value="<?= $p ?>"<?= $settings['globe.max_precision'] === $p ? ' selected' : '' ?>><?= e(t('precision.' . $p)) ?></option><?php endforeach; ?>
          </select></label>
        <label class="check"><input type="checkbox" name="globe_employees_see_names" value="1"<?= $settings['globe.employees_see_names'] === '1' ? ' checked' : '' ?>> <?= e(t('setting.globe.employees_see_names')) ?></label>
        <p class="hint"><span class="ico ico-shield"></span><?= e(t('admin.bv_hint')) ?></p>
      </fieldset>
      <fieldset class="stack">
        <legend><?= e(t('nav.absences')) ?></legend>
        <label class="check"><input type="checkbox" name="absence_two_step" value="1"<?= $settings['absence.two_step'] === '1' ? ' checked' : '' ?>> <?= e(t('setting.absence.two_step')) ?></label>
      </fieldset>
      <fieldset class="stack">
        <legend><?= e(t('admin.phase2')) ?></legend>
        <label class="check"><input type="checkbox" name="recruiting_career_page" value="1"<?= $settings['recruiting.career_page'] === '1' ? ' checked' : '' ?>> <?= e(t('setting.recruiting.career_page')) ?></label>
        <label><?= e(t('setting.reports.min_group')) ?><input type="number" name="reports_min_group" min="2" max="50" value="<?= e($settings['reports.min_group']) ?>"></label>
      </fieldset>
      <fieldset>
        <legend><?= e(t('privacy.retention')) ?></legend>
        <div class="form-grid">
        <?php foreach ($settings as $k => $v): if (!str_starts_with($k, 'retention.')) continue; ?>
          <label><?= e(t('setting.' . $k)) ?><input type="number" min="1" max="36500" name="<?= e(str_replace('.', '_', $k)) ?>" value="<?= e($v) ?>"></label>
        <?php endforeach; ?>
        </div>
      </fieldset>
      <button class="btn btn--primary"><?= e(t('common.save')) ?></button>
    </form>
  </section>

  <section class="panel" id="departments">
    <h2><?= e(t('admin.departments')) ?></h2>
    <ul class="list">
      <?php foreach ($departments as $d): ?>
        <li><form method="post" action="/admin/departments" class="row"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
          <input type="color" name="color" value="<?= e($d['color']) ?>" aria-label="<?= e(t('admin.color')) ?>">
          <input name="name" value="<?= e($d['name']) ?>" class="grow" aria-label="<?= e(t('admin.name')) ?>">
          <small class="muted"><?= (int)$d['headcount'] ?></small>
          <button class="btn btn--sm"><?= e(t('common.save')) ?></button></form></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" action="/admin/departments" class="row"><?= Csrf::field() ?>
      <input type="color" name="color" value="#3b6cf6" aria-label="<?= e(t('admin.color')) ?>">
      <input name="name" placeholder="<?= e(t('admin.new_department')) ?>" class="grow" required>
      <button class="btn btn--sm">+</button></form>
  </section>

  <section class="panel span-3" id="locations">
    <h2><?= e(t('admin.locations')) ?></h2>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th><?= e(t('admin.name')) ?></th><th><?= e(t('admin.city')) ?></th><th><?= e(t('admin.country')) ?>/<?= e(t('admin.region')) ?></th><th>Lat / Lng</th><th><?= e(t('admin.timezone')) ?></th><th><?= e(t('dash.headcount')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($locations as $l): ?>
        <tr><td colspan="7">
          <form method="post" action="/admin/locations" class="row row--table"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <input name="name" value="<?= e($l['name']) ?>" aria-label="<?= e(t('admin.name')) ?>">
            <input name="city" value="<?= e($l['city']) ?>" aria-label="<?= e(t('admin.city')) ?>">
            <span class="row"><input name="country" value="<?= e($l['country']) ?>" size="2" maxlength="2" aria-label="<?= e(t('admin.country')) ?>">
            <input name="region" value="<?= e($l['region'] ?? '') ?>" size="3" maxlength="10" aria-label="<?= e(t('admin.region')) ?>"></span>
            <span class="row"><input name="lat" value="<?= e($l['lat']) ?>" size="7" aria-label="Lat"><input name="lng" value="<?= e($l['lng']) ?>" size="7" aria-label="Lng"></span>
            <input name="timezone" value="<?= e($l['timezone']) ?>" list="tz-list" aria-label="<?= e(t('admin.timezone')) ?>">
            <small class="muted"><?= (int)$l['headcount'] ?></small>
            <button class="btn btn--sm"><?= e(t('common.save')) ?></button>
          </form>
        </td></tr>
      <?php endforeach; ?>
      <tr><td colspan="7">
        <form method="post" action="/admin/locations" class="row row--table"><?= Csrf::field() ?>
          <input name="name" placeholder="<?= e(t('admin.new_location')) ?>" required>
          <input name="city" placeholder="<?= e(t('admin.city')) ?>" required>
          <span class="row"><input name="country" value="DE" size="2" maxlength="2"><input name="region" placeholder="BE" size="3" maxlength="10"></span>
          <span class="row"><input name="lat" placeholder="52.52" size="7" required><input name="lng" placeholder="13.40" size="7" required></span>
          <input name="timezone" value="Europe/Berlin" list="tz-list">
          <span></span>
          <button class="btn btn--sm btn--primary">+</button>
        </form>
      </td></tr>
      </tbody>
    </table>
    </div>
    <datalist id="tz-list"><?php foreach ($timezones as $tz): ?><option value="<?= e($tz) ?>"><?php endforeach; ?></datalist>
  </section>
  <?php endif; ?>

  <?php if (can('admin.users')): ?>
  <section class="panel span-3" id="users">
    <h2><?= e(t('admin.users')) ?></h2>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th><?= e(t('login.email')) ?></th><th><?= e(t('employee.name')) ?></th><th><?= e(t('admin.role')) ?></th><th><?= e(t('admin.last_login')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $usr): ?>
        <tr>
          <td><?= e($usr['email']) ?></td>
          <td><?= e(trim(($usr['first_name'] ?? '') . ' ' . ($usr['last_name'] ?? '')) ?: '–') ?></td>
          <td colspan="3">
            <form method="post" action="/admin/users" class="row"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int)$usr['id'] ?>">
              <select name="role"<?= (int)$usr['id'] === (int)$me['id'] ? ' disabled' : '' ?> aria-label="<?= e(t('admin.role')) ?>">
                <?php foreach (Permissions::ROLES as $r): ?><option value="<?= $r ?>"<?= $usr['role'] === $r ? ' selected' : '' ?>><?= e(t('role.' . $r)) ?></option><?php endforeach; ?>
              </select>
              <select name="active"<?= (int)$usr['id'] === (int)$me['id'] ? ' disabled' : '' ?> aria-label="<?= e(t('common.status')) ?>">
                <option value="1"<?= $usr['active'] ? ' selected' : '' ?>><?= e(t('admin.active')) ?></option>
                <option value="0"<?= !$usr['active'] ? ' selected' : '' ?>><?= e(t('admin.locked')) ?></option>
              </select>
              <small class="muted grow"><?= $usr['last_login_at'] ? e(local_time($usr['last_login_at'], user_tz(), 'd.m.Y H:i')) : '–' ?></small>
              <?php if ((int)$usr['id'] !== (int)$me['id']): ?><button class="btn btn--sm"><?= e(t('common.save')) ?></button><?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php if ($employeesWithoutUser): ?>
    <h3><?= e(t('admin.new_user')) ?></h3>
    <form method="post" action="/admin/users" class="row row--end"><?= Csrf::field() ?>
      <label class="grow"><?= e(t('employee.name')) ?><select name="employee_id" required>
        <?php foreach ($employeesWithoutUser as $ew): ?><option value="<?= (int)$ew['id'] ?>"><?= e($ew['last_name'] . ', ' . $ew['first_name']) ?><?= $ew['email'] ? ' – ' . e($ew['email']) : '' ?></option><?php endforeach; ?>
      </select></label>
      <label><?= e(t('login.email')) ?><input type="email" name="email" placeholder="<?= e(t('admin.email_from_record')) ?>"></label>
      <label><?= e(t('admin.role')) ?><select name="role"><?php foreach (Permissions::ROLES as $r): ?><option value="<?= $r ?>"><?= e(t('role.' . $r)) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>
