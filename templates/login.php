<?php
use Meridian\Core\Csrf;
use Meridian\Core\I18n;
use Meridian\Domain\DemoSeeder;
?>
<div class="login">
  <section class="login__card panel">
    <div class="brand brand--big">
      <svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="13" fill="none" stroke="currentColor" stroke-width="2"/><ellipse cx="16" cy="16" rx="6" ry="13" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3 16h26" stroke="currentColor" stroke-width="1.6"/><circle cx="21.5" cy="10.5" r="2.6" fill="var(--accent)"/></svg>
      <span><?= e($GLOBALS['config']['app_name'] ?? 'Meridian HR') ?></span>
    </div>
    <p class="muted"><?= e(t('login.tagline')) ?></p>
    <?php if ($error): ?><div class="flash flash--error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($f = flash()): ?><div class="flash flash--<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div><?php endif; ?>
    <form method="post" action="/login" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('login.email')) ?><input type="email" name="email" autocomplete="username" required value="<?= e($email ?? '') ?>" autofocus></label>
      <label><?= e(t('login.password')) ?><input type="password" name="password" autocomplete="current-password" required></label>
      <button class="btn btn--primary btn--block"><?= e(t('login.submit')) ?></button>
    </form>
    <p class="center"><a class="link" href="/password/forgot"><?= e(t('login.forgot')) ?></a></p>
    <form method="post" action="/locale" class="login__lang">
      <?= Csrf::field() ?><input type="hidden" name="back" value="/login">
      <button class="link" name="locale" value="<?= I18n::locale() === 'de' ? 'en' : 'de' ?>"><?= I18n::locale() === 'de' ? 'English' : 'Deutsch' ?></button>
    </form>
  </section>
  <?php if ($demo): ?>
  <section class="login__demo panel">
    <h2><?= e(t('login.demo_title')) ?></h2>
    <p class="muted"><?= e(t('login.demo_hint', ['pw' => DemoSeeder::PASSWORD])) ?></p>
    <div class="demo-grid">
      <?php foreach (DemoSeeder::ACCOUNTS as $mail => [$role]): ?>
        <form method="post" action="/login">
          <?= Csrf::field() ?>
          <input type="hidden" name="email" value="<?= e($mail) ?>"><input type="hidden" name="password" value="<?= e(DemoSeeder::PASSWORD) ?>">
          <button class="demo-btn"><strong><?= e(t('role.' . $role)) ?></strong><span><?= e($mail) ?></span></button>
        </form>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</div>
