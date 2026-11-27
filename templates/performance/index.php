<?php use Meridian\Core\Csrf; $goalList = function (array $goals) { ?>
  <ul class="goals">
    <?php foreach ($goals as $g): ?>
      <li class="goal<?= $g['status'] !== 'active' ? ' is-muted' : '' ?>">
        <div class="row"><strong class="grow"><?= e($g['title']) ?></strong><span class="tag"><?= e($g['period']) ?></span>
          <?php if ($g['status'] !== 'active'): ?><span class="tag tag--<?= $g['status'] === 'done' ? 'done' : 'cancelled' ?>"><?= e(t('goal.status.' . $g['status'])) ?></span><?php endif; ?></div>
        <?php if ($g['description']): ?><p class="muted"><?= e($g['description']) ?></p><?php endif; ?>
        <div class="meter"><span style="--v: <?= (int)$g['progress'] ?>%"></span></div>
        <form method="post" action="/goals/<?= (int)$g['id'] ?>" class="stack goal__form">
          <?= Csrf::field() ?>
          <?php foreach ($g['krs'] as $kr): ?>
            <label class="row kr"><span class="grow"><?= e($kr['title']) ?></span>
              <input name="kr[<?= (int)$kr['id'] ?>]" value="<?= e(rtrim(rtrim((string)$kr['current_value'], '0'), '.')) ?>" size="6" aria-label="<?= e($kr['title']) ?>">
              <small class="muted">/ <?= e(rtrim(rtrim((string)$kr['target'], '0'), '.')) ?> <?= e($kr['unit'] ?? '') ?></small></label>
          <?php endforeach; ?>
          <div class="row">
            <?php if (!$g['krs']): ?><label class="grow"><?= e(t('goal.progress')) ?> <input type="range" name="progress" min="0" max="100" step="5" value="<?= (int)$g['progress'] ?>"></label><?php endif; ?>
            <span class="grow"><strong><?= (int)$g['progress'] ?> %</strong></span>
            <select name="status" aria-label="<?= e(t('common.status')) ?>"><?php foreach (['active', 'done', 'dropped'] as $s): ?><option value="<?= $s ?>"<?= $g['status'] === $s ? ' selected' : '' ?>><?= e(t('goal.status.' . $s)) ?></option><?php endforeach; ?></select>
            <button class="btn btn--sm"><?= e(t('common.save')) ?></button>
          </div>
          <details><summary><?= e(t('goal.add_kr')) ?></summary>
            <div class="row"><input name="kr_title" placeholder="<?= e(t('goal.kr_ph')) ?>" class="grow" aria-label="<?= e(t('goal.add_kr')) ?>">
              <input name="kr_target" value="100" size="5" aria-label="<?= e(t('goal.target')) ?>"><input name="kr_unit" placeholder="%" size="4" aria-label="<?= e(t('goal.unit')) ?>"></div>
          </details>
        </form>
      </li>
    <?php endforeach; ?>
    <?php if (!$goals): ?><li class="muted"><?= e(t('goal.none')) ?></li><?php endif; ?>
  </ul>
<?php }; ?>
<div class="row row--end toolbar">
  <a class="btn" href="/kudos">💬 <?= e(t('perf.kudos')) ?></a>
  <?php if ($emp && $emp['manager_id']): ?><a class="btn" href="/one-on-ones"><?= e(t('perf.my_one_on_ones')) ?></a><?php endif; ?>
  <?php if (can('employees.edit')): ?><a class="btn" href="/reviews/templates"><?= e(t('perf.templates')) ?></a><?php endif; ?>
</div>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('perf.reviews')) ?></h2>
    <ul class="list">
      <?php foreach ($reviews as $r): $mine = (int)$r['employee_id'] === (int)($emp['id'] ?? 0); ?>
        <li class="row"><span class="grow"><a href="/reviews/<?= (int)$r['id'] ?>"><strong><?= e($r['title']) ?></strong></a><br>
          <small class="muted"><?= e($mine ? t('perf.with', ['name' => $r['m_first'] . ' ' . $r['m_last']]) : $r['e_first'] . ' ' . $r['e_last']) ?>
            <?= $r['scheduled_at'] ? ' · ' . e(local_time($r['scheduled_at'], user_tz(), 'd.m.Y H:i')) : '' ?></small></span>
          <span class="tag tag--review-<?= e($r['status']) ?>"><?= e(t('review.status.' . $r['status'])) ?></span></li>
      <?php endforeach; ?>
      <?php if (!$reviews): ?><li class="muted"><?= e(t('perf.no_reviews')) ?></li><?php endif; ?>
    </ul>
  </section>
  <section class="panel">
    <h2><?= e(t('perf.kudos_latest')) ?></h2>
    <ul class="list"><?php foreach ($kudos as $k): ?><li><strong><?= e($k['t_first']) ?></strong> <small class="muted">← <?= e($k['f_first']) ?></small><br><?= e(mb_strimwidth($k['message'], 0, 90, '…')) ?></li><?php endforeach; ?></ul>
    <a class="link" href="/kudos"><?= e(t('kudos.give')) ?> →</a>
  </section>

  <?php if ($emp): ?>
  <section class="panel span-2">
    <h2><?= e(t('perf.my_goals')) ?></h2>
    <?php $goalList($goals); ?>
  </section>
  <section class="panel">
    <h2><?= e(t('goal.new')) ?></h2>
    <form method="post" action="/goals" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('task.title')) ?><input name="title" required maxlength="190"></label>
      <label><?= e(t('goal.description')) ?><textarea name="description" rows="3"></textarea></label>
      <label><?= e(t('goal.period')) ?><input name="period" value="<?= e($period) ?>" pattern="\d{4}-(H[12]|Q[1-4])"></label>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
      <small class="muted"><?= e(t('goal.hint')) ?></small>
    </form>
  </section>
  <?php endif; ?>

  <?php if ($team): ?>
  <section class="panel span-3">
    <h2><?= e(t('perf.my_team')) ?></h2>
    <div class="table-wrap"><table class="table">
      <thead><tr><th><?= e(t('employee.name')) ?></th><th><?= e(t('perf.last_review')) ?></th><th><?= e(t('perf.goals')) ?></th><th><?= e(t('perf.last_1on1')) ?></th><th></th></tr></thead>
      <tbody>
        <?php foreach ($team as $tm): $s = $teamStats[$tm['id']]; ?>
          <tr><td><strong><?= e($tm['first_name'] . ' ' . $tm['last_name']) ?></strong><br><small class="muted"><?= e($tm['job_title'] ?? '') ?></small></td>
            <td><?= $s['open_review'] ? '<a href="/reviews/' . (int)$s['open_review'] . '">' . e(t('perf.review_open')) . '</a>' : ($s['last_review'] ? e(fmt_date(substr($s['last_review'], 0, 10))) : '<span class="muted">–</span>') ?></td>
            <td><a href="/goals?employee=<?= (int)$tm['id'] ?>"><?= (int)$s['goals']['n'] ?> · Ø <?= (int)round((float)$s['goals']['avg']) ?> %</a></td>
            <td><a href="/one-on-ones?employee=<?= (int)$tm['id'] ?>"><?= $s['last_1on1'] ? e(fmt_date($s['last_1on1'])) : e(t('perf.start_1on1')) ?></a></td>
            <td><details><summary><?= e(t('perf.plan_review')) ?></summary>
              <form method="post" action="/reviews" class="stack"><?= Csrf::field() ?><input type="hidden" name="employee_id" value="<?= (int)$tm['id'] ?>">
                <select name="template_id" aria-label="<?= e(t('onboarding.template')) ?>"><?php foreach ($templates as $tp): ?><option value="<?= (int)$tp['id'] ?>"><?= e($tp['name']) ?></option><?php endforeach; ?></select>
                <div class="row"><input type="date" name="date" aria-label="<?= e(t('common.date')) ?>"><input type="time" name="time" aria-label="<?= e(t('time.start')) ?>"></div>
                <button class="btn btn--sm btn--primary"><?= e(t('common.create')) ?></button></form></details></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="hint"><span class="ico ico-shield"></span><?= e(t('perf.privacy')) ?></p>
  </section>
  <?php endif; ?>
</div>
