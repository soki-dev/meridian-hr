<?php use Meridian\Core\Csrf; $steps = ['received', 'review', 'interview', 'offer']; $idx = array_search($publicStatus, $steps, true); ?>
<section class="panel status-card">
  <?php if ($publicStatus === 'deleted'): ?>
    <h1><?= e(t('career.deleted_title')) ?></h1>
    <p><?= e(t('career.deleted_text')) ?></p>
    <a class="btn" href="/karriere"><?= e(t('career.all_jobs')) ?></a>
  <?php else: ?>
    <?php if ($fresh): ?><div class="flash flash--ok" role="status"><?= e(t('career.thanks', ['name' => $a['first_name']])) ?></div>
      <p class="hint"><span class="ico ico-shield"></span><?= e(t('career.bookmark')) ?></p><?php endif; ?>
    <h1><?= e($a['title'] ?? t('career.initiative')) ?></h1>
    <p class="muted"><?= e(t('career.received_on', ['d' => fmt_date(substr($a['created_at'], 0, 10))])) ?></p>
    <?php if ($idx !== false): ?>
      <ol class="steps">
        <?php foreach ($steps as $i => $s): ?><li class="<?= $i < $idx ? 'is-done' : ($i === $idx ? 'is-current' : '') ?>"><?= e(t('career.step.' . $s)) ?></li><?php endforeach; ?>
      </ol>
    <?php else: ?>
      <p class="big"><?= e(t('career.step.' . $publicStatus)) ?></p>
    <?php endif; ?>
    <p><?= e(t('career.step_text.' . $publicStatus)) ?></p>
    <?php foreach ($interviews as $i): ?>
      <p class="pill pill--office"><span class="dot"></span><?= e(t('career.interview_on', ['d' => local_time($i['starts_at'], 'Europe/Berlin', 'd.m.Y H:i')])) ?><?= $i['place'] ? ' · ' . e($i['place']) : '' ?></p>
    <?php endforeach; ?>
    <hr>
    <form method="post" action="/bewerbung/status" class="row">
      <?= Csrf::field() ?><input type="hidden" name="token" value="<?= e($a['status_token']) ?>">
      <?php if (!in_array($a['stage'], ['hired', 'rejected', 'withdrawn'], true)): ?>
        <button class="btn" data-confirm-btn="<?= e(t('career.withdraw_confirm')) ?>"><?= e(t('career.withdraw')) ?></button>
      <?php endif; ?>
      <button class="btn btn--danger" name="delete" value="1" data-confirm-btn="<?= e(t('career.delete_confirm')) ?>"><?= e(t('career.delete')) ?></button>
    </form>
    <p class="muted"><small><?= e(t('career.retention_note')) ?></small></p>
  <?php endif; ?>
</section>
