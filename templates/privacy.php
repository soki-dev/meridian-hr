<?php
use Meridian\Core\Csrf;
use Meridian\Domain\Permissions;
$capGroups = ['globe.view', 'globe.names_team', 'globe.names_all', 'employees.view_team', 'employees.view_all', 'employees.sensitive',
    'absences.see_type', 'time.export', 'reports.view', 'audit.view'];
?>
<div class="grid">
  <?php if ($emp): ?>
  <section class="panel span-2 panel--accent">
    <h2><?= e(t('privacy.visible_as')) ?></h2>
    <?php if ($presence): ?>
      <p class="visible-as"><span class="ico ico-globe"></span><span>
        <?= e(($presence['city'] ?: ($presence['location'] ?? '–')) . ' · ' . t('place.' . $presence['status'])) ?>
        <?php if ($presence['task_label']): ?> · <?= e(t('globe.working_on')) ?>: <?= e($presence['task_label']) ?><?php endif; ?></span></p>
      <p class="muted"><?= e(t('privacy.visible_to')) ?></p>
    <?php else: ?>
      <p class="visible-as visible-as--off"><span class="ico ico-shield"></span><span><?= e(t('privacy.invisible')) ?></span></p>
    <?php endif; ?>
    <ul class="list list--plain">
      <li>✓ <?= e(t('privacy.rule_clocked_in')) ?></li>
      <li>✓ <?= e(t('privacy.rule_coarse')) ?></li>
      <li>✓ <?= e(t('privacy.rule_no_history')) ?></li>
      <li>✓ <?= e(t('privacy.rule_no_reason')) ?></li>
    </ul>
  </section>

  <section class="panel">
    <h2><?= e(t('privacy.my_data')) ?></h2>
    <p class="muted"><?= e(t('privacy.export_hint')) ?></p>
    <a class="btn" href="/privacy/export"><?= e(t('privacy.export')) ?></a>
    <?php if ($settings['globe.max_precision'] === 'city'): ?>
      <h3><?= e(t('privacy.city_mode')) ?></h3>
      <p class="muted"><?= e(t('privacy.city_mode_hint')) ?></p>
      <form method="post" action="/privacy/consent"><?= Csrf::field() ?>
        <?php if ((int)$emp['city_consent']): ?>
          <button class="btn" name="city_consent" value="0"><?= e(t('privacy.withdraw')) ?></button>
        <?php else: ?>
          <button class="btn btn--primary" name="city_consent" value="1"><?= e(t('privacy.consent')) ?></button>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="panel span-2">
    <h2><?= e(t('privacy.who_sees')) ?></h2>
    <div class="table-wrap">
    <table class="table table--matrix">
      <thead><tr><th></th><?php foreach (Permissions::ROLES as $r): ?><th><?= e(t('role.' . $r)) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($capGroups as $cap): ?>
          <tr><th><?= e(t('cap.' . $cap)) ?></th>
            <?php foreach (Permissions::ROLES as $r): ?><td><?= in_array($r, $matrix[$cap], true) ? '●' : '<span class="muted">–</span>' ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>

  <section class="panel">
    <h2><?= e(t('privacy.settings')) ?></h2>
    <dl class="facts">
      <dt><?= e(t('setting.globe.max_precision')) ?></dt><dd><?= e(t('precision.' . $settings['globe.max_precision'])) ?></dd>
      <dt><?= e(t('setting.globe.employees_see_names')) ?></dt><dd><?= e(t($settings['globe.employees_see_names'] === '1' ? 'common.yes' : 'common.no')) ?></dd>
      <dt><?= e(t('privacy.live_mode')) ?></dt><dd><?= e(t('privacy.live_off')) ?></dd>
    </dl>
    <h3><?= e(t('privacy.retention')) ?></h3>
    <dl class="facts">
      <?php foreach ($settings as $k => $val): if (!str_starts_with($k, 'retention.')) continue; ?>
        <dt><?= e(t('setting.' . $k)) ?></dt><dd><?= e(t('privacy.days', ['d' => $val])) ?></dd>
      <?php endforeach; ?>
      <dt><?= e(t('privacy.presence')) ?></dt><dd><?= e(t('privacy.presence_deleted')) ?></dd>
    </dl>
  </section>

  <?php if ($accessLog): ?>
  <section class="panel span-3">
    <h2><?= e(t('privacy.access_log')) ?></h2>
    <p class="muted"><?= e(t('privacy.access_log_hint')) ?></p>
    <ul class="list"><?php foreach ($accessLog as $a): ?><li><span class="date"><?= e(local_time($a['created_at'], user_tz(), 'd.m.Y H:i')) ?></span> <?= e(t('role.' . $a['role'])) ?></li><?php endforeach; ?></ul>
  </section>
  <?php endif; ?>
</div>
