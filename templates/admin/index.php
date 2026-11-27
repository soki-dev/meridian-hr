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
        <legend><?= e(t('admin.security')) ?></legend>
        <input type="hidden" name="security_form" value="1">
        <span class="muted"><?= e(t('setting.security.2fa_roles')) ?></span>
        <div class="form-grid">
          <?php $req = array_filter(explode(',', $settings['security.2fa_roles'])); foreach (Permissions::ROLES as $r): ?>
            <label class="check"><input type="checkbox" name="security_2fa_roles[]" value="<?= $r ?>"<?= in_array($r, $req, true) ? ' checked' : '' ?>> <?= e(t('role.' . $r)) ?></label>
          <?php endforeach; ?>
        </div>
        <div class="row">
          <label class="grow"><?= e(t('setting.security.session_minutes')) ?><input type="number" name="security_session_minutes" min="5" max="1440" value="<?= e($settings['security.session_minutes']) ?>"></label>
          <label class="grow"><?= e(t('setting.security.password_min')) ?><input type="number" name="security_password_min" min="8" max="64" value="<?= e($settings['security.password_min']) ?>"></label>
        </div>
      </fieldset>
      <fieldset>
        <legend><?= e(t('admin.modules')) ?></legend>
        <input type="hidden" name="modules_form" value="1">
        <div class="form-grid">
          <?php foreach ($modules as $m => $on): ?>
            <label class="check"><input type="checkbox" name="module_<?= e($m) ?>" value="1"<?= $on ? ' checked' : '' ?>> <?= e(t('module.' . $m)) ?></label>
          <?php endforeach; ?>
        </div>
        <small class="muted"><?= e(t('admin.modules_hint')) ?></small>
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

  <?php if (can('admin.settings')): ?>
  <section class="panel span-3" id="system">
    <h2><?= e(t('admin.system')) ?></h2>
    <div class="form-grid">
      <dl class="facts">
        <dt><?= e(t('admin.version')) ?></dt><dd><?= e($system['version']) ?> · PHP <?= e($system['php']) ?> · <?= e($system['db'] === 'mysql' ? 'MariaDB/MySQL' : 'SQLite') ?></dd>
        <dt><?= e(t('admin.cron_last')) ?></dt><dd><?= $system['cron_last'] ? e(local_time(date('Y-m-d H:i:s', strtotime($system['cron_last'])), user_tz(), 'd.m.Y H:i')) : '<span class="warn-text">' . e(t('admin.cron_never')) . '</span>' ?></dd>
        <dt><?= e(t('admin.mail')) ?></dt><dd><?= $system['mail'] ? e(t('admin.mail_on', ['from' => $system['mail_from']])) : e(t('admin.mail_off')) ?></dd>
        <dt><?= e(t('admin.queue')) ?></dt><dd><?= (int)$system['queue_open'] ?><?= $system['queue_failed'] ? ' · <span class="warn-text">' . e(t('admin.queue_failed', ['n' => $system['queue_failed']])) . '</span>' : '' ?></dd>
        <?php if ($system['last_error']): ?><dt><?= e(t('admin.last_error')) ?></dt><dd><code><?= e($system['last_error']) ?></code></dd><?php endif; ?>
      </dl>
      <div class="stack">
        <?php if ($system['cron_url']): ?>
          <label><?= e(t('admin.cron_url')) ?><input readonly value="<?= e($system['cron_url']) ?>" data-select-all></label>
          <small class="muted"><?= e(t('admin.cron_hint')) ?></small>
        <?php endif; ?>
        <?php if ($system['mail']): ?><form method="post" action="/admin/test-mail"><?= Csrf::field() ?><button class="btn btn--sm"><?= e(t('admin.test_mail')) ?></button></form><?php endif; ?>
        <small class="muted"><?= e(t('admin.config_hint')) ?></small>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if (can('admin.settings')): ?>
  <section class="panel span-3" id="backups">
    <div class="row"><h2 class="grow"><?= e(t('admin.backups')) ?></h2>
      <form method="post" action="/admin/backup"><?= Csrf::field() ?><button class="btn btn--sm btn--primary"><?= e(t('admin.backup_now')) ?></button></form></div>
    <p class="muted"><?= e(t('admin.backup_hint')) ?></p>
    <ul class="filelist">
      <?php foreach ($backups as $b): ?>
        <li><span class="ico ico-file"></span><span class="grow"><a href="/admin/backup?file=<?= e(urlencode($b['name'])) ?>"><?= e($b['name']) ?></a><br>
          <small class="muted"><?= e(date('d.m.Y H:i', $b['time'])) ?> UTC · <?= e(\Meridian\Domain\Files::humanSize($b['size'])) ?></small></span></li>
      <?php endforeach; ?>
      <?php if (!$backups): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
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
              <?php if ((int)$usr['id'] !== (int)$me['id']): ?><button class="btn btn--sm"><?= e(t('common.save')) ?></button>
                <button class="btn btn--sm" name="action" value="reinvite" title="<?= e(t('admin.reinvite_hint')) ?>"><?= e(t('admin.reinvite')) ?></button>
                <?php if ((int)$usr['totp_enabled']): ?><button class="btn btn--sm" name="action" value="reset2fa" data-confirm-btn="<?= e(t('admin.2fa_reset_confirm')) ?>"><?= e(t('admin.2fa_reset_btn')) ?></button><?php endif; ?>
              <?php endif; ?>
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
