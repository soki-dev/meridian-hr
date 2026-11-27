<?php use Meridian\Core\I18n; ?><!doctype html>
<html lang="<?= e(I18n::locale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($GLOBALS['config']['app_name'] ?? 'Meridian HR') ?></title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/css/app.css">
<script src="/assets/js/theme.js"></script>
</head>
<body class="bare">
<?= $content ?>
<script src="/assets/js/app.js"></script>
</body>
</html>
