<?php
use Meridian\Core\Csrf;
use Meridian\Domain\Recruiting;
$cols = [];
foreach (array_merge(Recruiting::PIPELINE, ['rejected']) as $s) {
    $cols[$s] = [];
}
foreach ($apps as $a) {
    $cols[$a['stage'] === 'withdrawn' ? 'rejected' : $a['stage']][] = $a;
}
$actions = ['draft' => ['submit', 'close'], 'rejected' => ['submit'], 'pending' => can('jobs.approve') ? ['approve', 'reject'] : [], 'open' => ['pause', 'close'], 'paused' => ['resume', 'close'], 'closed' => []];
?>
<section class="panel jobhead">
  <div class="grow">
    <p class="muted"><?= e(implode(' · ', array_filter([$job['department'], $job['location'], t('employment.' . $job['employment_type']), t('job.seats_n', ['n' => (int)$job['headcount']])]))) ?></p>
    <p><span class="tag tag--job-<?= e($job['status']) ?>"><?= e(t('job.status.' . $job['status'])) ?></span>
      <?php if ($job['manager_first']): ?> · <?= e(t('job.hiring_manager')) ?>: <?= e($job['manager_first'] . ' ' . $job['manager_last']) ?><?php endif; ?>
      <?php if ($job['salary_min']): ?> · <?= e(number_format((int)$job['salary_min'], 0, ',', '.')) ?>–<?= e(number_format((int)$job['salary_max'], 0, ',', '.')) ?> €<?php endif; ?>
      <?php if ($job['budget_note']): ?> · <?= e($job['budget_note']) ?><?php endif; ?></p>
    <?php if ($criteria): ?><p class="muted"><?= e(t('job.criteria')) ?>: <?= e(implode(', ', array_map(fn($c) => $c['name'] . ' ×' . $c['weight'], $criteria))) ?></p><?php endif; ?>
  </div>
  <div class="row">
    <?php if ($job['status'] === 'open'): ?><a class="btn" href="/karriere/<?= (int)$job['id'] ?>" target="_blank" rel="noopener"><?= e(t('job.view_public')) ?> ↗</a><?php endif; ?>
    <?php if (can('recruiting.manage') || in_array($job['status'], ['draft', 'rejected'], true)): ?><a class="btn" href="/recruiting/jobs/<?= (int)$job['id'] ?>/edit"><?= e(t('common.edit')) ?></a><?php endif; ?>
    <?php foreach ($actions[$job['status']] ?? [] as $act): if (in_array($act, ['pause', 'resume', 'close'], true) && !can('recruiting.manage')) continue; ?>
      <form method="post" action="/recruiting/jobs/<?= (int)$job['id'] ?>/action"><?= Csrf::field() ?><button class="btn<?= in_array($act, ['approve', 'submit'], true) ? ' btn--primary' : '' ?>" name="action" value="<?= $act ?>"><?= e(t('job.action.' . $act)) ?></button></form>
    <?php endforeach; ?>
  </div>
</section>

<?php if (can('recruiting.manage') || $apps): ?>
<div class="kanban">
  <?php foreach ($cols as $stage => $list): ?>
    <section class="kanban__col">
      <h2><?= e(t('stage.' . $stage)) ?> <span class="badge badge--muted"><?= count($list) ?></span></h2>
      <?php foreach ($list as $a): ?>
        <a class="kanban__card" href="/recruiting/applications/<?= (int)$a['id'] ?>">
          <strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong>
          <small class="muted"><?= e(implode(' · ', array_filter([$a['city'] ?? '', fmt_date(substr($a['created_at'], 0, 10))]))) ?></small>
          <span class="row">
            <?php if ($a['score']): ?><span class="stars" title="<?= e(t('application.score')) ?>">★ <?= e(str_replace('.', ',', (string)$a['score']['avg'])) ?> <small>(<?= (int)$a['score']['raters'] ?>)</small></span><?php endif; ?>
            <?php if ($a['files']): ?><span class="ico ico-file" title="<?= e(t('application.files')) ?>"></span><?php endif; ?>
            <?php if ($a['stage'] === 'withdrawn'): ?><span class="tag"><?= e(t('stage.withdrawn')) ?></span><?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</div>
<?php else: ?>
  <p class="panel muted"><?= e(t('job.no_access_apps')) ?></p>
<?php endif; ?>
