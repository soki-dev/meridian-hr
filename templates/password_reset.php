<?php use Meridian\Core\Csrf; ?>
<div class="login login--single">
  <section class="login__card panel">
    <h1><?= e(t($invite ? 'password.invite_title' : 'password.reset_title')) ?></h1>
    <?php if (!$valid): ?>
      <p class="warn"><?= e(t('password.link_invalid')) ?></p>
      <a class="btn" href="/password/forgot"><?= e(t('password.send_link')) ?></a>
    <?php else: ?>
      <p class="muted"><?= e($email) ?></p>
      <?php if ($error): ?><div class="flash flash--error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="/password/reset" class="stack">
        <?= Csrf::field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>"><input type="hidden" name="invite" value="<?= $invite ? '1' : '0' ?>">
        <input type="email" name="username" value="<?= e($email) ?>" autocomplete="username" hidden>
        <label><?= e(t('password.new')) ?><input type="password" name="new" required minlength="<?= (int)$minLength ?>" autocomplete="new-password" autofocus></label>
        <label><?= e(t('password.repeat')) ?><input type="password" name="repeat" required minlength="<?= (int)$minLength ?>" autocomplete="new-password"></label>
        <small class="muted"><?= e(t('password.rules', ['n' => $minLength])) ?></small>
        <button class="btn btn--primary btn--block"><?= e(t('common.save')) ?></button>
      </form>
    <?php endif; ?>
  </section>
</div>
