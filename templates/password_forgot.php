<?php use Meridian\Core\Csrf; ?>
<div class="login login--single">
  <section class="login__card panel">
    <h1><?= e(t('password.forgot_title')) ?></h1>
    <?php if ($sent): ?>
      <div class="flash flash--ok" role="status"><?= e(t('password.forgot_sent')) ?></div>
    <?php elseif (!$mail): ?>
      <p class="warn"><?= e(t('password.no_mail')) ?></p>
    <?php else: ?>
      <p class="muted"><?= e(t('password.forgot_hint')) ?></p>
      <form method="post" action="/password/forgot" class="stack">
        <?= Csrf::field() ?>
        <label><?= e(t('login.email')) ?><input type="email" name="email" required autocomplete="username" autofocus></label>
        <button class="btn btn--primary btn--block"><?= e(t('password.send_link')) ?></button>
      </form>
    <?php endif; ?>
    <p class="center"><a class="link" href="/login">← <?= e(t('login.submit')) ?></a></p>
  </section>
</div>
