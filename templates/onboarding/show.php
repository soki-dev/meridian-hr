<?php
use Meridian\Core\Csrf;
use Meridian\Domain\Onboarding;
$pct = $progress['total'] ? (int)round($progress['done'] / $progress['total'] * 100) : 0;
$byResp = [];
foreach ($tasks as $t) {
    $byResp[$t['responsible']][] = $t;
}
?>
<div class="grid">
  <section class="panel span-2">
    <div class="row">
      <div class="grow">
        <p><span class="tag tag--<?= $p['status'] === 'done' ? 'done' : 'open' ?>"><?= e(t('process.status.' . $p['status'])) ?></span>
          · <?= e(t($p['kind'] === 'onboarding' ? 'process.first_day' : 'process.last_day')) ?>: <strong><?= e(fmt_date($p['key_date'])) ?></strong>
          <?php if ($p['buddy_first']): ?> · <?= e(t('process.buddy')) ?>: <?= e($p['buddy_first'] . ' ' . $p['buddy_last']) ?><?php endif; ?></p>
        <div class="meter meter--lg"><span style="--v: <?= $pct ?>%"></span></div>
        <p class="muted"><?= e(t('process.done_of', ['d' => $progress['done'], 't' => $progress['total']])) ?></p>
      </div>
      <a class="btn" href="/employees/<?= (int)$p['employee_id'] ?>"><?= e(t('globe.profile')) ?></a>
    </div>
    <?php foreach (Onboarding::RESPONSIBLE as $r): if (empty($byResp[$r])) continue; ?>
      <h3><?= e(t('resp.' . $r)) ?></h3>
      <ul class="checklist">
        <?php foreach ($byResp[$r] as $t): $late = !$t['done_at'] && $t['due_date'] < gmdate('Y-m-d'); ?>
          <li class="<?= $t['done_at'] ? 'is-done' : '' ?>">
            <?php if ($t['can']): ?>
              <form method="post" action="/onboarding/tasks/<?= (int)$t['id'] ?>/toggle"><?= Csrf::field() ?><button class="checkbox<?= $t['done_at'] ? ' is-checked' : '' ?>" aria-label="<?= e(t('process.done')) ?>" aria-pressed="<?= $t['done_at'] ? 'true' : 'false' ?>"></button></form>
            <?php else: ?><span class="checkbox is-readonly<?= $t['done_at'] ? ' is-checked' : '' ?>"></span><?php endif; ?>
            <span class="grow"><?= e($t['title']) ?></span>
            <small class="<?= $late ? 'warn-text' : 'muted' ?>"><?= e(fmt_date($t['due_date'])) ?><?= $t['done_at'] ? ' · ✓ ' . e($t['done_email'] ?? '') : '' ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endforeach; ?>
  </section>
  <div class="stack">
    <?php if ($p['kind'] === 'offboarding'): ?>
    <section class="panel">
      <h2><?= e(t('process.offboarding_facts')) ?></h2>
      <dl class="facts">
        <dt><?= e(t('absence.remaining')) ?></dt><dd><?= e(fmt_days($remaining['remaining'])) ?> <?= e(t('absence.days')) ?></dd>
        <dt><?= e(t('nav.assets')) ?></dt><dd><?= count($assets) ?></dd>
      </dl>
      <ul class="list"><?php foreach ($assets as $as): ?><li><?= e($as['label']) ?> <small class="muted"><?= e($as['serial_no'] ?? '') ?></small></li><?php endforeach; ?></ul>
      <p class="hint"><span class="ico ico-shield"></span><?= e(t('process.offboarding_hint')) ?></p>
    </section>
    <?php endif; ?>
    <?php if (can('onboarding.manage') && $p['status'] === 'open'): ?>
    <section class="panel">
      <h2><?= e(t('process.add_task')) ?></h2>
      <form method="post" action="/onboarding/<?= (int)$p['id'] ?>/tasks" class="stack">
        <?= Csrf::field() ?>
        <label><?= e(t('task.title')) ?><input name="title" required maxlength="190"></label>
        <label><?= e(t('process.responsible')) ?><select name="responsible"><?php foreach (Onboarding::RESPONSIBLE as $r): ?><option value="<?= $r ?>"><?= e(t('resp.' . $r)) ?></option><?php endforeach; ?></select></label>
        <label><?= e(t('task.due')) ?><input type="date" name="due_date" value="<?= e($p['key_date']) ?>"></label>
        <button class="btn"><?= e(t('common.create')) ?></button>
      </form>
      <form method="post" action="/onboarding/<?= (int)$p['id'] ?>/cancel" data-confirm="<?= e(t('process.cancel_confirm')) ?>"><?= Csrf::field() ?><button class="link"><?= e(t('process.cancel')) ?></button></form>
    </section>
    <?php endif; ?>
  </div>
</div>
