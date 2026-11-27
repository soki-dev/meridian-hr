<?php
use Meridian\Core\Auth;
use Meridian\Core\Csrf;
use Meridian\Core\Db;
use Meridian\Core\I18n;
use Meridian\Domain\Inbox;
use Meridian\Domain\Modules;

$u = Auth::user();
$path = request_path();
$inboxCount = $u ? Inbox::count($u) : 0;
$presence = $u && $u['employee_id'] ? Db::one('SELECT status FROM hr_presence WHERE employee_id = ?', [$u['employee_id']]) : null;
$appName = $GLOBALS['config']['app_name'] ?? 'Meridian HR';
$hasEmp = (bool)($u['employee_id'] ?? null);
$openPolicies = $hasEmp ? (int)Db::value('SELECT COUNT(*) FROM hr_policies p WHERE p.company_id = ? AND p.requires_ack = 1
    AND NOT EXISTS (SELECT 1 FROM hr_policy_acks a WHERE a.policy_id = p.id AND a.version = p.version AND a.employee_id = ?)', [$u['company_id'], $u['employee_id']]) : 0;
$unreadDocs = $hasEmp ? (int)Db::value("SELECT COUNT(*) FROM hr_files WHERE owner_type = 'employee' AND owner_id = ? AND visible_to_employee = 1 AND read_at IS NULL", [$u['employee_id']]) : 0;
// Gruppierte Navigation: [Überschrift => [[href, key, icon, sichtbar, badge]]]
$nav = [
    '' => [
        ['/', 'nav.dashboard', 'home', true, 0],
        ['/globe', 'nav.globe', 'globe', can('globe.view'), 0],
        ['/inbox', 'nav.inbox', 'inbox', $inboxCount > 0 || can('absences.approve_team') || can('absences.approve_all') || can('jobs.approve'), $inboxCount],
    ],
    'nav.group.me' => [
        ['/time', 'nav.time', 'clock', $hasEmp, 0],
        ['/absences', 'nav.absences', 'sun', $hasEmp, 0],
        ['/trips', 'nav.trips', 'plane', $hasEmp, 0],
        ['/tasks', 'nav.tasks', 'check', true, 0],
        ['/performance', 'nav.performance', 'target', true, 0],
        ['/expenses', 'nav.expenses', 'receipt', $hasEmp, 0],
        ['/documents', 'nav.documents', 'file', $hasEmp, $unreadDocs],
    ],
    'nav.group.company' => [
        ['/absences/calendar', 'nav.calendar', 'calendar', true, 0],
        ['/org', 'nav.org', 'org', true, 0],
        ['/news', 'nav.news', 'news', true, 0],
        ['/policies', 'nav.policies', 'book', true, $openPolicies],
    ],
    'nav.group.hr' => [
        ['/employees', 'nav.employees', 'users', can('employees.view_all') || can('employees.view_team'), 0],
        ['/recruiting', 'nav.recruiting', 'search', can('recruiting.manage') || can('recruiting.participate') || can('jobs.request') || can('jobs.approve'), 0],
        ['/onboarding', 'nav.onboarding', 'flag', can('onboarding.manage') || can('onboarding.it_tasks') || can('employees.view_team'), 0],
        ['/trips/overview', 'nav.duty_of_care', 'plane', can('trips.duty_of_care'), 0],
        ['/assets', 'nav.assets', 'laptop', can('assets.manage'), 0],
        ['/reports', 'nav.reports', 'chart', can('reports.view'), 0],
    ],
    'nav.group.admin' => [
        ['/privacy', 'nav.privacy', 'shield', true, 0],
        ['/admin', 'nav.admin', 'gear', can('admin.settings') || can('admin.users'), 0],
        ['/admin/audit', 'nav.audit', 'list', can('audit.view'), 0],
    ],
];
$active = function (string $href) use ($path): bool {
    if ($href === '/') {
        return $path === '/';
    }
    return $path === $href || (str_starts_with($path, $href . '/') && !in_array($href, ['/absences', '/admin', '/trips'], true));
};
$flash = flash();
?><!doctype html>
<html lang="<?= e(I18n::locale()) ?>" data-base="<?= e(base_path()) ?>">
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
      <?php foreach ($nav as $group => $items): $items = array_filter($items, fn($i) => $i[3] && !Modules::blocks((int)$u['company_id'], $i[0])); if (!$items) continue; ?>
        <?php if ($group): ?><span class="nav-group"><?= e(t($group)) ?></span><?php endif; ?>
        <?php foreach ($items as [$href, $key, $icon, , $badge]): ?>
        <a href="<?= e($href) ?>" class="<?= $active($href) ? 'is-active' : '' ?>"<?= $active($href) ? ' aria-current="page"' : '' ?>>
          <span class="ico ico-<?= e($icon) ?>" aria-hidden="true"></span><span><?= e(t($key)) ?></span>
          <?php if ($badge): ?><span class="badge"><?= (int)$badge ?></span><?php endif; ?>
        </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar__foot">
      <a class="who" href="/account" title="<?= e(t('nav.account')) ?>">
        <strong><?= e(Auth::displayName()) ?></strong>
        <span><?= e(t('role.' . $u['role'])) ?><?= (int)($u['totp_enabled'] ?? 0) ? ' · 2FA ✓' : '' ?></span>
      </a>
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
          <?= Csrf::field() ?><input type="hidden" name="back" value="<?= e(request_path() . (($q = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY)) ? '?' . $q : '')) ?>">
          <button class="iconbtn" name="locale" value="<?= I18n::locale() === 'de' ? 'en' : 'de' ?>" title="Sprache / Language"><?= I18n::locale() === 'de' ? 'EN' : 'DE' ?></button>
        </form>
        <button class="iconbtn" type="button" data-theme-toggle title="<?= e(t('a11y.theme')) ?>" aria-label="<?= e(t('a11y.theme')) ?>"><span class="ico ico-contrast"></span></button>
        <form method="post" action="/logout" class="inline"><?= Csrf::field() ?><button class="iconbtn" title="<?= e(t('nav.logout')) ?>" aria-label="<?= e(t('nav.logout')) ?>"><span class="ico ico-logout"></span></button></form>
      </div>
    </header>
    <main id="main" tabindex="-1">
      <?php if ((can('admin.settings') || can('admin.users')) && is_file(MERIDIAN_ROOT . '/install.php')): ?><div class="flash flash--warn" role="alert"><?= e(t('admin.installer_present')) ?></div><?php endif; ?>
      <?php if ($flash): ?><div class="flash flash--<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div><?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<script src="/assets/js/app.js"></script>
</body>
</html>
