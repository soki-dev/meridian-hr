<?php use Meridian\Core\Csrf; $o = fn(string $k) => e($old[$k] ?? ''); ?>
<p><a class="link" href="/karriere">← <?= e(t('career.all_jobs')) ?></a></p>
<div class="grid grid--career">
  <article class="panel span-2 prose">
    <?php if ($job): ?>
      <h1><?= e($job['title']) ?></h1>
      <p class="muted"><?= e(implode(' · ', array_filter([$job['location'] ?? null, $job['department'] ?? null, t('employment.' . $job['employment_type']), $job['remote_ok'] ? t('job.remote_ok') : null]))) ?></p>
      <?php if ($job['show_salary'] && $job['salary_min']): ?>
        <p class="salary"><?= e(t('job.salary')) ?>: <?= e(number_format((int)$job['salary_min'], 0, ',', '.')) ?><?= $job['salary_max'] ? ' – ' . e(number_format((int)$job['salary_max'], 0, ',', '.')) : '' ?> € <?= e(t('job.per_year')) ?></p>
      <?php endif; ?>
      <?php foreach (['description' => 'job.description', 'requirements' => 'job.requirements', 'offer' => 'job.offer'] as $field => $label): if (!$job[$field]) continue; ?>
        <h2><?= e(t($label)) ?></h2>
        <?= nl2br(e($job[$field])) ?>
      <?php endforeach; ?>
    <?php else: ?>
      <h1><?= e(t('career.initiative')) ?></h1>
      <p><?= e(t('career.initiative_hint')) ?></p>
    <?php endif; ?>
  </article>

  <section class="panel" id="apply">
    <h2><?= e(t('career.apply_now')) ?></h2>
    <?php if ($error): ?><div class="flash flash--error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" action="<?= $job ? '/karriere/' . (int)$job['id'] : '/karriere/initiativ' ?>" class="stack">
      <?= Csrf::field() ?>
      <div class="row">
        <label class="grow"><?= e(t('employee.first_name')) ?>*<input name="first_name" required maxlength="120" value="<?= $o('first_name') ?>" autocomplete="given-name"></label>
        <label class="grow"><?= e(t('employee.last_name')) ?>*<input name="last_name" required maxlength="120" value="<?= $o('last_name') ?>" autocomplete="family-name"></label>
      </div>
      <label><?= e(t('login.email')) ?>*<input type="email" name="email" required value="<?= $o('email') ?>" autocomplete="email"></label>
      <div class="row">
        <label class="grow"><?= e(t('employee.phone')) ?><input name="phone" maxlength="60" value="<?= $o('phone') ?>" autocomplete="tel"></label>
        <label class="grow"><?= e(t('admin.city')) ?><input name="city" maxlength="120" value="<?= $o('city') ?>"></label>
      </div>
      <label><?= e(t('career.profile_url')) ?><input type="url" name="profile_url" placeholder="https://" value="<?= $o('profile_url') ?>"></label>
      <div class="row">
        <label class="grow"><?= e(t('career.available_from')) ?><input type="date" name="available_from" value="<?= $o('available_from') ?>"></label>
        <label class="grow"><?= e(t('career.salary_expectation')) ?><input type="number" name="salary_expectation" min="0" step="1000" value="<?= $o('salary_expectation') ?>"></label>
      </div>
      <label><?= e(t('career.message')) ?><textarea name="message" rows="5" maxlength="5000"><?= $o('message') ?></textarea></label>
      <label><?= e(t('career.file')) ?><input type="file" name="file" accept=".pdf,.docx,.png,.jpg,.jpeg"></label>
      <small class="muted"><?= e(t('career.file_hint')) ?></small>
      <label class="hp" aria-hidden="true">Website<input name="website" tabindex="-1" autocomplete="off"></label>
      <label class="check"><input type="checkbox" name="privacy" value="1" required> <?= e(t('career.privacy')) ?></label>
      <label class="check"><input type="checkbox" name="talent_pool" value="1"<?= !empty($old['talent_pool']) ? ' checked' : '' ?>> <?= e(t('career.talent_pool')) ?></label>
      <button class="btn btn--primary btn--lg"><?= e(t('career.send')) ?></button>
    </form>
  </section>
</div>
