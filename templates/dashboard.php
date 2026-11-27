<?php
use Meridian\Core\Auth;
$u = Auth::user();
?>
<p class="greeting"><?= e(t('dash.hello', ['name' => $u['first_name'] ?? Auth::displayName()])) ?></p>

<?php if ($stats): ?>
<div class="kpis">
  <div class="kpi"><span><?= e(t('dash.headcount')) ?></span><strong><?= $stats['headcount'] ?></strong></div>
  <div class="kpi"><span><?= e(t('dash.present')) ?></span><strong><?= $stats['present'] ?></strong></div>
  <div class="kpi"><span><?= e(t('dash.travel')) ?></span><strong><?= $stats['travel'] ?></strong></div>
  <div class="kpi"><span><?= e(t('dash.locations')) ?></span><strong><?= $stats['locations'] ?></strong></div>
</div>
<?php endif; ?>

<div class="grid">
  <?php if ($emp): ?>
    <?php require __DIR__ . '/partials/clock.php'; ?>

    <section class="panel">
      <h2><?= e(t('privacy.visible_as')) ?></h2>
      <?php if (!empty($presence)): ?>
        <p class="visible-as"><span class="ico ico-globe"></span><span>
          <?= e(($presence['city'] ?: ($presence['location'] ?? '–')) . ' · ' . t('place.' . $presence['status'])) ?>
          <?php if ($presence['task_label']): ?><small class="muted"><?= e(t('globe.working_on')) ?>: <?= e($presence['task_label']) ?></small><?php endif; ?>
        </span></p>
      <?php else: ?>
        <p class="visible-as visible-as--off"><span class="ico ico-shield"></span><span><?= e(t('privacy.invisible')) ?></span></p>
      <?php endif; ?>
      <a class="link" href="/privacy"><?= e(t('privacy.details')) ?> →</a>
    </section>

    <section class="panel">
      <h2><?= e(t('absence.balance')) ?> <?= gmdate('Y') ?></h2>
      <div class="balance">
        <div><strong><?= e(fmt_days($balance['remaining'])) ?></strong><span><?= e(t('absence.remaining')) ?></span></div>
        <div><strong><?= e(fmt_days($balance['approved'])) ?></strong><span><?= e(t('absence.taken')) ?></span></div>
        <div><strong><?= e(fmt_days($balance['pending'])) ?></strong><span><?= e(t('absence.pending')) ?></span></div>
      </div>
      <a class="link" href="/absences"><?= e(t('absence.request')) ?> →</a>
    </section>

    <section class="panel">
      <h2><?= e(t('dash.today')) ?></h2>
      <p class="big"><?= e(fmt_minutes($today['work'])) ?> <small class="muted"><?= e(t('time.worked')) ?></small></p>
      <?php foreach ($today['warnings'] as $w): ?><p class="warn"><?= e(t($w['code'], $w['vars'])) ?></p><?php endforeach; ?>
    </section>

    <section class="panel span-2">
      <h2><?= e(t('nav.tasks')) ?></h2>
      <?php if (!$tasks): ?><p class="muted"><?= e(t('task.none')) ?></p><?php endif; ?>
      <ul class="list">
        <?php foreach ($tasks as $task): ?>
          <li><span class="tag tag--<?= e($task['status']) ?>"><?= e(t('task.status.' . $task['status'])) ?></span> <?= e($task['title']) ?>
            <?php if ($task['due_date']): ?><small class="muted"> · <?= e(t('task.due')) ?> <?= e(fmt_date($task['due_date'])) ?></small><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
      <a class="link" href="/tasks"><?= e(t('task.all')) ?> →</a>
    </section>
  <?php endif; ?>

  <?php if ($openPolicies): ?>
    <section class="panel panel--accent">
      <h2><?= e(t('dash.policies_open')) ?></h2>
      <ul class="list"><?php foreach ($openPolicies as $op): ?><li><a href="/policies/<?= (int)$op['id'] ?>"><?= e($op['title']) ?></a></li><?php endforeach; ?></ul>
    </section>
  <?php endif; ?>

  <?php if ($myProcess): ?>
    <a class="panel panel--accent" href="/onboarding/<?= (int)$myProcess['id'] ?>">
      <h2><?= e(t('dash.my_' . $myProcess['kind'])) ?></h2>
      <p class="muted"><?= e(t('dash.my_process_hint', ['d' => fmt_date($myProcess['key_date'])])) ?></p>
    </a>
  <?php endif; ?>

  <?php if ($processTasks): ?>
    <section class="panel">
      <h2><?= e(t('onboarding.my_tasks')) ?> <span class="badge"><?= count($processTasks) ?></span></h2>
      <ul class="list"><?php foreach (array_slice($processTasks, 0, 4) as $pt): ?><li><?= e($pt['title']) ?><br><small class="muted"><?= e($pt['first_name'] . ' ' . $pt['last_name']) ?> · <?= e(fmt_date($pt['due_date'])) ?></small></li><?php endforeach; ?></ul>
      <a class="link" href="/onboarding"><?= e(t('task.all')) ?> →</a>
    </section>
  <?php endif; ?>

  <?php if (!empty($nextTrip)): ?>
    <a class="panel" href="/trips">
      <h2><?= e(t('dash.next_trip')) ?></h2>
      <p><span class="ico ico-plane"></span> <strong><?= e($nextTrip['destination_city']) ?></strong> · <?= e(fmt_date($nextTrip['start_date'])) ?> <span class="tag tag--<?= e($nextTrip['status']) ?>"><?= e(t('status.' . $nextTrip['status'])) ?></span></p>
    </a>
  <?php endif; ?>

  <?php if ($inboxCount): ?>
    <section class="panel panel--accent">
      <h2><?= e(t('nav.inbox')) ?></h2>
      <p class="big"><?= $inboxCount ?> <small><?= e(t('dash.open_requests')) ?></small></p>
      <a class="btn btn--primary" href="/inbox"><?= e(t('dash.review')) ?></a>
    </section>
  <?php endif; ?>

  <?php if ($deadlines): ?>
    <section class="panel span-2">
      <h2><?= e(t('dash.deadlines')) ?></h2>
      <ul class="list">
        <?php foreach ($deadlines as $d): ?>
          <li><span class="date"><?= e(fmt_date($d['date'])) ?></span>
            <a href="/employees/<?= (int)$d['employee_id'] ?>"><?= e($d['name']) ?></a> –
            <?= e(t('deadline.' . $d['kind'], ['y' => $d['years'] ?? '', 'what' => $d['what'] ?? ''])) ?></li>
        <?php endforeach; ?>
      </ul>
    </section>
  <?php endif; ?>

  <?php if (can('globe.view')): ?>
    <a class="panel globe-teaser" href="/globe">
      <h2><?= e(t('nav.globe')) ?></h2>
      <p class="muted"><?= e(t('dash.globe_teaser')) ?></p>
      <span class="ico ico-globe ico-xl" aria-hidden="true"></span>
    </a>
  <?php endif; ?>

  <section class="panel span-2">
    <h2><?= e(t('nav.news')) ?></h2>
    <?php foreach ($news as $n): ?>
      <article class="news">
        <h3><?= e($n['title']) ?></h3>
        <p><?= nl2br(e($n['body'])) ?></p>
        <small class="muted"><?= e(fmt_date(substr($n['published_at'], 0, 10))) ?><?= $n['location'] ? ' · ' . e($n['location']) : '' ?></small>
      </article>
    <?php endforeach; ?>
    <?php if (!$news): ?><p class="muted"><?= e(t('news.none')) ?></p><?php endif; ?>
  </section>
</div>
