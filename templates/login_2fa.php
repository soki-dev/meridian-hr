<?php use Meridian\Core\Csrf; ?>
<div class="login login--single">
  <section class="login__card panel">
    <h1><?= e(t('2fa.title')) ?></h1>
    <p class="muted"><?= e(t('login.2fa_hint')) ?></p>
    <?php if ($error): ?><div class="flash flash--error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="/login/2fa" class="stack">
      <?= Csrf::field() ?>
      <input name="code" class="otp" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="12" aria-label="<?= e(t('2fa.code')) ?>" placeholder="123456">
      <button class="btn btn--primary btn--block"><?= e(t('login.submit')) ?></button>
    </form>
    <p class="muted"><small><?= e(t('login.2fa_recovery')) ?></small></p>
    <p class="center"><a class="link" href="/login"><?= e(t('common.cancel')) ?></a></p>
  </section>
</div>
