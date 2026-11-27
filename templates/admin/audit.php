<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('audit.changes')) ?></h2>
    <div class="table-wrap">
    <table class="table table--dense">
      <thead><tr><th><?= e(t('common.date')) ?></th><th><?= e(t('audit.user')) ?></th><th><?= e(t('audit.action')) ?></th><th><?= e(t('audit.object')) ?></th><th><?= e(t('audit.details')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e(local_time($r['created_at'], user_tz(), 'd.m.Y H:i')) ?></td>
          <td><?= e($r['email'] ?? 'System') ?></td>
          <td><?= e(t('audit.' . $r['action'])) ?></td>
          <td><?= e($r['entity']) ?> #<?= (int)$r['entity_id'] ?></td>
          <td><code><?= e(mb_strimwidth((string)$r['details'], 0, 140, '…')) ?></code></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </section>
  <section class="panel">
    <h2><?= e(t('privacy.access_log')) ?></h2>
    <ul class="list">
      <?php foreach ($access as $a): ?>
        <li><span class="date"><?= e(local_time($a['created_at'], user_tz(), 'd.m. H:i')) ?></span>
          <?= e($a['email']) ?> → <?= e($a['first_name'] . ' ' . $a['last_name']) ?></li>
      <?php endforeach; ?>
      <?php if (!$access): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
  </section>
</div>
