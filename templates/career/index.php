<section class="hero">
  <h1><?= e(t('career.hero')) ?></h1>
  <p class="muted"><?= e(t('career.hero_sub')) ?></p>
  <form method="get" class="row row--end">
    <label class="grow"><?= e(t('common.search')) ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('career.search_ph')) ?>"></label>
    <?php if ($locations): ?>
    <label><?= e(t('employee.location')) ?><select name="location" data-autosubmit><option value=""><?= e(t('common.all')) ?></option>
      <?php foreach ($locations as $l): ?><option value="<?= (int)$l['id'] ?>"<?= $loc === (int)$l['id'] ? ' selected' : '' ?>><?= e($l['name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <button class="btn btn--primary"><?= e(t('common.search')) ?></button>
  </form>
</section>
<div class="jobcards">
  <?php foreach ($jobs as $j): ?>
    <a class="panel jobcard" href="/karriere/<?= (int)$j['id'] ?>">
      <h2><?= e($j['title']) ?></h2>
      <p class="muted"><?= e(implode(' · ', array_filter([$j['location'] ?? null, $j['department'] ?? null, t('employment.' . $j['employment_type']), $j['remote_ok'] ? t('job.remote_ok') : null]))) ?></p>
      <?php if ($j['show_salary'] && $j['salary_min']): ?><p class="salary"><?= e(number_format((int)$j['salary_min'], 0, ',', '.')) ?><?= $j['salary_max'] ? ' – ' . e(number_format((int)$j['salary_max'], 0, ',', '.')) : '' ?> € <?= e(t('job.per_year')) ?></p><?php endif; ?>
      <span class="link"><?= e(t('career.details')) ?> →</span>
    </a>
  <?php endforeach; ?>
  <?php if (!$jobs): ?><p class="panel muted"><?= e(t('career.no_jobs')) ?></p><?php endif; ?>
  <a class="panel jobcard jobcard--initiative" href="/karriere/initiativ">
    <h2><?= e(t('career.initiative')) ?></h2>
    <p class="muted"><?= e(t('career.initiative_hint')) ?></p>
    <span class="link"><?= e(t('career.apply')) ?> →</span>
  </a>
</div>
