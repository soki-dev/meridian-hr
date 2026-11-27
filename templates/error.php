<?php if (!\Meridian\Core\Auth::user()): ?>
<!doctype html><html lang="<?= e(\Meridian\Core\I18n::locale()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/assets/css/app.css"><script src="/assets/js/theme.js"></script><title><?= (int)$code ?></title></head><body class="bare">
<?php endif; ?>
<section class="panel empty">
  <h2><?= (int)$code ?></h2>
  <p><?= e(t('error.' . (int)$code)) ?></p>
  <a class="btn" href="/"><?= e(t('error.home')) ?></a>
</section>
<?php if (!\Meridian\Core\Auth::user()): ?></body></html><?php endif; ?>
