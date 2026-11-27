<?php use Meridian\Core\Csrf; use Meridian\Core\I18n; ?>
<div class="grid">
  <section class="panel">
    <h2><?= e(t('account.preferences')) ?></h2>
    <dl class="facts"><dt><?= e(t('login.email')) ?></dt><dd><?= e($row['email']) ?></dd>
      <dt><?= e(t('admin.last_login')) ?></dt><dd><?= $row['last_login_at'] ? e(local_time($row['last_login_at'], user_tz(), 'd.m.Y H:i')) : '–' ?></dd></dl>
    <form method="post" action="/account/preferences" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('account.language')) ?><select name="locale">
        <?php foreach (I18n::LOCALES as $l): ?><option value="<?= $l ?>"<?= $row['locale'] === $l ? ' selected' : '' ?>><?= $l === 'de' ? 'Deutsch' : 'English' ?></option><?php endforeach; ?></select></label>
      <label class="check"><input type="checkbox" name="notify_email" value="1"<?= (int)$row['notify_email'] ? ' checked' : '' ?>> <?= e(t('account.notify_email')) ?></label>
      <label class="check"><input type="checkbox" name="notify_push" value="1"<?= (int)($row['notify_push'] ?? 1) ? ' checked' : '' ?>> <?= e(t('account.notify_push')) ?></label>
      <small class="muted"><?= e(t('account.notify_hint')) ?></small>
      <button class="btn"><?= e(t('common.save')) ?></button>
    </form>
  </section>

  <section class="panel" id="password">
    <h2><?= e(t('account.password')) ?></h2>
    <form method="post" action="/account/password" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('password.current')) ?><input type="password" name="current" required autocomplete="current-password"></label>
      <label><?= e(t('password.new')) ?><input type="password" name="new" required minlength="<?= (int)$minLength ?>" autocomplete="new-password"></label>
      <label><?= e(t('password.repeat')) ?><input type="password" name="repeat" required minlength="<?= (int)$minLength ?>" autocomplete="new-password"></label>
      <small class="muted"><?= e(t('password.rules', ['n' => $minLength])) ?></small>
      <button class="btn"><?= e(t('account.change_password')) ?></button>
    </form>
  </section>

  <section class="panel<?= !(int)$row['totp_enabled'] && $required ? ' panel--accent' : '' ?>" id="twofa">
    <h2><?= e(t('2fa.title')) ?> <?= (int)$row['totp_enabled'] ? '<span class="tag tag--done">' . e(t('2fa.on')) . '</span>' : '<span class="tag">' . e(t('2fa.off')) . '</span>' ?></h2>
    <?php if ($recovery): ?>
      <div class="flash flash--warn"><?= e(t('2fa.recovery_save')) ?></div>
      <div class="codes"><?php foreach ($recovery as $c): ?><span><?= e($c) ?></span><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ((int)$row['totp_enabled']): ?>
      <p class="muted"><?= e(t('2fa.on_hint', ['n' => $recoveryLeft])) ?></p>
      <form method="post" action="/account/2fa/recovery"><?= Csrf::field() ?><button class="btn btn--sm"><?= e(t('2fa.new_recovery')) ?></button></form>
      <?php if (!$required): ?>
        <details><summary><?= e(t('2fa.disable')) ?></summary>
          <form method="post" action="/account/2fa/disable" class="stack"><?= Csrf::field() ?>
            <label><?= e(t('password.current')) ?><input type="password" name="current" required autocomplete="current-password"></label>
            <button class="btn btn--danger"><?= e(t('2fa.disable')) ?></button></form>
        </details>
      <?php else: ?><p class="hint"><span class="ico ico-shield"></span><?= e(t('2fa.required_hint')) ?></p><?php endif; ?>
    <?php else: ?>
      <?php if ($required): ?><p class="warn"><?= e(t('2fa.required_notice')) ?></p><?php endif; ?>
      <ol class="setup-steps">
        <li><?= e(t('2fa.step1')) ?></li>
        <li><?= e(t('2fa.step2')) ?><br><span class="secret-key"><?= e(trim(chunk_split($secret, 4, ' '))) ?></span><br>
          <a class="btn btn--sm" href="<?= e($uri) ?>"><?= e(t('2fa.open_app')) ?></a></li>
        <li><?= e(t('2fa.step3')) ?>
          <form method="post" action="/account/2fa" class="row row--end"><?= Csrf::field() ?>
            <input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required class="otp" placeholder="123456" aria-label="<?= e(t('2fa.code')) ?>">
            <button class="btn btn--primary"><?= e(t('2fa.activate')) ?></button></form></li>
      </ol>
    <?php endif; ?>
  </section>
  <section class="panel" id="devices">
    <h2><?= e(t('app.my_devices')) ?></h2>
    <p class="muted"><?= e(t('app.my_devices_hint')) ?></p>
    <?php if ($apk): ?><p><a class="btn btn--sm" href="<?= e($apk) ?>"><?= e(t('app.download_button')) ?></a></p><?php endif; ?>
    <ul class="filelist">
      <?php foreach ($devices as $d): ?>
        <li><span class="grow"><?= e($d['device_name'] ?: 'Android') ?><br><small class="muted"><?= e(t('app.last_used')) ?>: <?= $d['last_used_at'] ? e(local_time($d['last_used_at'], user_tz(), 'd.m.Y H:i')) : '–' ?><?= (int)$d['push'] ? ' · Push' : '' ?></small></span>
          <form method="post" action="/devices/<?= (int)$d['id'] ?>/revoke"><?= Csrf::field() ?><button class="btn btn--sm btn--ghost"><?= e(t('app.revoke')) ?></button></form></li>
      <?php endforeach; ?>
      <?php if (!$devices): ?><li class="muted"><?= e(t('app.no_devices')) ?></li><?php endif; ?>
    </ul>
  </section>
</div>
