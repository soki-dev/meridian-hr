<?php use Meridian\Core\I18n; use Meridian\Core\Csrf; ?><!doctype html>
<html lang="<?= e(I18n::locale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($job['title'] ?? null) ? $job['title'] . ' · ' : '') . e(t('career.title')) ?> · <?= e($company['name'] ?? '') ?></title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/css/app.css">
<script src="/assets/js/theme.js"></script>
</head>
<body class="public">
<header class="public__head">
  <a class="brand" href="/karriere">
    <svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="13" fill="none" stroke="currentColor" stroke-width="2"/><ellipse cx="16" cy="16" rx="6" ry="13" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3 16h26" stroke="currentColor" stroke-width="1.6"/><circle cx="21.5" cy="10.5" r="2.6" fill="var(--accent)"/></svg>
    <span><?= e(preg_replace('/\s*\(Demo\)$/', '', $company['name'] ?? '')) ?> · <?= e(t('career.title')) ?></span>
  </a>
  <form method="post" action="/locale" class="inline">
    <?= Csrf::field() ?><input type="hidden" name="back" value="<?= e(request_path() . (($q = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY)) ? '?' . $q : '')) ?>">
    <button class="iconbtn" name="locale" value="<?= I18n::locale() === 'de' ? 'en' : 'de' ?>"><?= I18n::locale() === 'de' ? 'EN' : 'DE' ?></button>
  </form>
</header>
<main class="public__main" id="main"><?= $content ?></main>
<footer class="public__foot muted"><?= e(t('career.footer')) ?></footer>
<script src="/assets/js/app.js"></script>
</body>
</html>
