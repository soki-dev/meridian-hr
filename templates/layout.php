<?php
use Meridian\Core\Auth;
use Meridian\Core\Csrf;
use Meridian\Core\Db;
use Meridian\Core\I18n;
use Meridian\Domain\Inbox;

$u = Auth::user();
$path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
$inboxCount = $u ? Inbox::count($u) : 0;
$presence = $u && $u['employee_id'] ? Db::one('SELECT status FROM hr_presence WHERE employee_id = ?', [$u['employee_id']]) : null;
$appName = $GLOBALS['config']['app_name'] ?? 'Meridian HR';
$nav = [
    ['/', 'nav.dashboard', 'home', true],
    ['/globe', 'nav.globe', 'globe', can('globe.view')],
    ['/time', 'nav.time', 'clock', (bool)($u['employee_id'] ?? null)],
    ['/absences', 'nav.absences', 'sun', (bool)($u['employee_id'] ?? null)],
    ['/absences/calendar', 'nav.calendar', 'calendar', true],
    ['/tasks', 'nav.tasks', 'check', true],
    ['/employees', 'nav.employees', 'users', can('employees.view_all') || can('employees.view_team')],
    ['/inbox', 'nav.inbox', 'inbox', can('absences.approve_team') || can('absences.approve_all')],
    ['/news', 'nav.news', 'news', true],
    ['/privacy', 'nav.privacy', 'shield', true],
    ['/admin', 'nav.admin', 'gear', can('admin.settings') || can('admin.users')],
    ['/admin/audit', 'nav.audit', 'list', can('audit.view')],
];
$active = function (string $href) use ($path): bool {
    if ($href === '/') {
        return $path === '/';
    }
    return $path === $href || (str_starts_with($path, $href . '/') && $href !== '/absences' && $href !== '/admin');
};
$flash = flash();
?><!doctype html>
<html lang="<?= e(I18n::locale()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? '') ? $title . ' · ' : '') . e($appName) ?></title>
<meta name="csrf" content="<?= e(Csrf::token()) ?>">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/css/app.css">
<script src="/assets/js/theme.js"></script>
</head>
<body>
<a class="skip" href="#main"><?= e(t('a11y.skip')) ?></a>
<div class="shell<?= !empty($wide) ? ' shell--wide' : '' ?>">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="/">
      <svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="13" fill="none" stroke="currentColor" stroke-width="2"/><ellipse cx="16" cy="16" rx="6" ry="13" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M3 16h26" stroke="currentColor" stroke-width="1.6"/><circle cx="21.5" cy="10.5" r="2.6" fill="var(--accent)"/></svg>
      <span><?= e($appName) ?></span>
    </a>
    <nav aria-label="<?= e(t('a11y.nav')) ?>">
      <?php foreach ($nav as [$href, $key, $icon, $show]): if (!$show) continue; ?>
        <a href="<?= e($href) ?>" class="<?= $active($href) ? 'is-active' : '' ?>"<?= $active($href) ? ' aria-current="page"' : '' ?>>
          <span class="ico ico-<?= e($icon) ?>" aria-hidden="true"></span><span><?= e(t($key)) ?></span>
          <?php if ($href === '/inbox' && $inboxCount): ?><span class="badge"><?= $inboxCount ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar__foot">
      <div class="who">
        <strong><?= e(Auth::displayName()) ?></strong>
        <span><?= e(t('role.' . $u['role'])) ?></span>
      </div>
    </div>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="iconbtn menu-toggle" type="button" data-toggle-sidebar aria-label="<?= e(t('a11y.menu')) ?>"><span class="ico ico-menu"></span></button>
      <h1 class="topbar__title"><?= e($title ?? '') ?></h1>
      <div class="topbar__actions">
        <?php if ($u['employee_id']): ?>
          <a class="pill pill--<?= e($presence['status'] ?? 'off') ?>" href="/time" title="<?= e(t('time.status')) ?>">
            <span class="dot"></span><?= e($presence ? t('place.' . $presence['status']) : t('time.out')) ?>
          </a>
        <?php endif; ?>
        <form method="post" action="/locale" class="inline">
          <?= Csrf::field() ?><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>">
          <button class="iconbtn" name="locale" value="<?= I18n::locale() === 'de' ? 'en' : 'de' ?>" title="Sprache / Language"><?= I18n::locale() === 'de' ? 'EN' : 'DE' ?></button>
        </form>
        <button class="iconbtn" type="button" data-theme-toggle title="<?= e(t('a11y.theme')) ?>" aria-label="<?= e(t('a11y.theme')) ?>"><span class="ico ico-contrast"></span></button>
        <form method="post" action="/logout" class="inline"><?= Csrf::field() ?><button class="iconbtn" title="<?= e(t('nav.logout')) ?>" aria-label="<?= e(t('nav.logout')) ?>"><span class="ico ico-logout"></span></button></form>
      </div>
    </header>
    <main id="main" tabindex="-1">
      <?php if ($flash): ?><div class="flash flash--<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div><?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
