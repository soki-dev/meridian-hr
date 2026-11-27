<?php
use Meridian\Core\Csrf;
use Meridian\Domain\Files;
use Meridian\Domain\Recruiting;
$closed = in_array($a['stage'], Recruiting::CLOSED, true);
?>
<p><a class="link" href="<?= $a['job_id'] ? '/recruiting/jobs/' . (int)$a['job_id'] : '/recruiting/pool' ?>">← <?= e($a['title'] ?? t('career.initiative')) ?></a></p>
<div class="grid">
  <section class="panel span-2">
    <div class="row">
      <div class="grow">
        <p><span class="tag tag--stage-<?= e($a['stage']) ?>"><?= e(t('stage.' . $a['stage'])) ?></span>
          <?php if ($score): ?> <span class="stars">★ <?= e(str_replace('.', ',', (string)$score['avg'])) ?></span> <small class="muted"><?= e(t('application.raters', ['n' => $score['raters']])) ?></small><?php endif; ?></p>
      </div>
    </div>
    <ol class="steps steps--compact">
      <?php $idx = array_search($a['stage'], Recruiting::PIPELINE, true); foreach (Recruiting::PIPELINE as $i => $s): ?>
        <li class="<?= $idx !== false && $i < $idx ? 'is-done' : ($i === $idx ? 'is-current' : '') ?>"><?= e(t('stage.' . $s)) ?></li>
      <?php endforeach; ?>
    </ol>
    <?php if (!$closed): ?>
      <form method="post" action="/recruiting/applications/<?= (int)$a['id'] ?>/stage" class="row">
        <?= Csrf::field() ?>
        <?php foreach (['screening', 'interview', 'offer'] as $s): if ($s === $a['stage']) continue; ?>
          <button class="btn btn--sm" name="stage" value="<?= $s ?>">→ <?= e(t('stage.' . $s)) ?></button>
        <?php endforeach; ?>
        <?php if (can('recruiting.manage')): ?>
          <input name="reason" placeholder="<?= e(t('application.reason_ph')) ?>" maxlength="255" aria-label="<?= e(t('application.reason_ph')) ?>">
          <label class="check"><input type="checkbox" name="notify" value="1" checked> <?= e(t('application.notify_reject')) ?></label>
          <button class="btn btn--sm btn--danger" name="stage" value="rejected"><?= e(t('application.reject')) ?></button>
        <?php endif; ?>
      </form>
    <?php elseif ($a['rejection_reason']): ?>
      <p class="muted"><?= e(t('application.reason')) ?>: <?= e($a['rejection_reason']) ?></p>
    <?php endif; ?>
    <dl class="facts">
      <dt><?= e(t('login.email')) ?></dt><dd><a href="mailto:<?= e($a['email']) ?>"><?= e($a['email']) ?></a></dd>
      <dt><?= e(t('employee.phone')) ?></dt><dd><?= e($a['phone'] ?? '–') ?></dd>
      <dt><?= e(t('admin.city')) ?></dt><dd><?= e($a['city'] ?? '–') ?></dd>
      <dt><?= e(t('career.profile_url')) ?></dt><dd><?= $a['profile_url'] ? '<a href="' . e($a['profile_url']) . '" target="_blank" rel="noopener noreferrer">' . e($a['profile_url']) . '</a>' : '–' ?></dd>
      <dt><?= e(t('career.available_from')) ?></dt><dd><?= e(fmt_date($a['available_from'])) ?></dd>
      <dt><?= e(t('career.salary_expectation')) ?></dt><dd><?= $a['salary_expectation'] ? e(number_format((int)$a['salary_expectation'], 0, ',', '.')) . ' €' : '–' ?></dd>
      <dt><?= e(t('application.source')) ?></dt><dd><?= e(t('source.' . ($a['source'] ?? 'other'))) ?></dd>
      <dt><?= e(t('application.received')) ?></dt><dd><?= e(fmt_date(substr($a['created_at'], 0, 10))) ?></dd>
      <dt><?= e(t('application.talent_pool')) ?></dt><dd><?= $a['talent_pool_until'] ? e(t('application.pool_until', ['d' => fmt_date($a['talent_pool_until'])])) : e(t('common.no')) ?></dd>
      <?php if ($a['delete_after']): ?><dt><?= e(t('application.delete_after')) ?></dt><dd><?= e(fmt_date($a['delete_after'])) ?></dd><?php endif; ?>
    </dl>
    <?php if ($a['message']): ?><h3><?= e(t('career.message')) ?></h3><p class="prose"><?= nl2br(e($a['message'])) ?></p><?php endif; ?>
    <h3><?= e(t('application.files')) ?></h3>
    <ul class="list">
      <?php foreach ($files as $f): ?><li><span class="ico ico-file"></span> <a href="/files/<?= (int)$f['id'] ?>" target="_blank" rel="noopener"><?= e($f['original_name']) ?></a> <small class="muted"><?= e(Files::humanSize((int)$f['size'])) ?></small></li><?php endforeach; ?>
      <?php if (!$files): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
  </section>

  <div class="stack">
    <section class="panel">
      <h2><?= e(t('application.rating')) ?></h2>
      <?php if ($criteria): ?>
        <form method="post" action="/recruiting/applications/<?= (int)$a['id'] ?>/rate" class="stack">
          <?= Csrf::field() ?>
          <?php foreach ($criteria as $c): ?>
            <fieldset class="rating">
              <legend><?= e($c['name']) ?> <small class="muted">×<?= (int)$c['weight'] ?><?= isset($perCriterion[$c['id']]) ? ' · Ø ' . e(str_replace('.', ',', (string)$perCriterion[$c['id']]['avg'])) : '' ?></small></legend>
              <?php for ($s = 1; $s <= 5; $s++): ?>
                <label><input type="radio" name="score[<?= (int)$c['id'] ?>]" value="<?= $s ?>"<?= ($mine[$c['id']] ?? 0) === $s ? ' checked' : '' ?>><span><?= $s ?></span></label>
              <?php endfor; ?>
            </fieldset>
          <?php endforeach; ?>
          <button class="btn"><?= e(t('application.save_rating')) ?></button>
          <small class="muted"><?= e(t('application.rating_hint')) ?></small>
        </form>
      <?php else: ?><p class="muted"><?= e(t('application.no_criteria')) ?></p><?php endif; ?>
    </section>

    <?php if (can('recruiting.manage') && !$closed): ?>
    <section class="panel panel--accent">
      <h2><?= e(t('application.hire')) ?></h2>
      <form method="post" action="/recruiting/applications/<?= (int)$a['id'] ?>/hire" class="stack" data-confirm="<?= e(t('application.hire_confirm')) ?>">
        <?= Csrf::field() ?>
        <label><?= e(t('contract.start')) ?><input type="date" name="start_date" required value="<?= e($a['available_from'] ?? '') ?>"></label>
        <div class="row">
          <label class="grow"><?= e(t('contract.hours')) ?><input type="number" name="weekly_hours" value="40" min="1" max="60" step="0.5"></label>
          <label class="grow"><?= e(t('contract.vacation')) ?><input type="number" name="vacation_days" value="30" min="0" max="60"></label>
        </div>
        <?php if (can('employees.sensitive')): ?><label><?= e(t('field.salary_annual')) ?><input type="number" name="salary" min="0" step="500"></label><?php endif; ?>
        <label><?= e(t('process.buddy')) ?><select name="buddy_id"><option value="">–</option>
          <?php foreach ($buddies as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['last_name'] . ', ' . $b['first_name']) ?></option><?php endforeach; ?></select></label>
        <button class="btn btn--primary"><?= e(t('application.hire_btn')) ?></button>
        <small class="muted"><?= e(t('application.hire_hint')) ?></small>
      </form>
    </section>
    <?php elseif ($a['hired_employee_id']): ?>
      <section class="panel"><a class="btn" href="/employees/<?= (int)$a['hired_employee_id'] ?>"><?= e(t('application.to_record')) ?> →</a></section>
    <?php endif; ?>
  </div>

  <section class="panel span-2" id="interviews">
    <h2><?= e(t('recruiting.interviews')) ?></h2>
    <ul class="list">
      <?php foreach ($interviews as $i): ?>
        <li class="row">
          <span class="grow"><strong><?= e(local_time($i['starts_at'], user_tz(), 'd.m.Y H:i')) ?></strong> · <?= (int)$i['duration_min'] ?> min
            <?= $i['place'] ? ' · ' . e($i['place']) : '' ?><?= $i['interviewers'] ? '<br><small class="muted">' . e($i['interviewers']) . '</small>' : '' ?></span>
          <span class="tag tag--<?= $i['status'] === 'done' ? 'done' : ($i['status'] === 'cancelled' ? 'cancelled' : 'open') ?>"><?= e(t('interview.status.' . $i['status'])) ?></span>
          <a class="btn btn--sm" href="/recruiting/interviews/<?= (int)$i['id'] ?>/ics"><?= e(t('interview.calendar')) ?></a>
          <?php if ($i['status'] === 'planned'): ?>
            <form method="post" action="/recruiting/applications/<?= (int)$a['id'] ?>/interview" class="row"><?= Csrf::field() ?><input type="hidden" name="interview_id" value="<?= (int)$i['id'] ?>">
              <button class="btn btn--sm" name="status" value="done">✓</button><button class="btn btn--sm" name="status" value="cancelled">✕</button></form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if (!$interviews): ?><li class="muted"><?= e(t('common.none')) ?></li><?php endif; ?>
    </ul>
    <?php if (!$closed): ?>
    <form method="post" action="/recruiting/applications/<?= (int)$a['id'] ?>/interview" class="row row--end">
      <?= Csrf::field() ?>
      <label><?= e(t('common.date')) ?><input type="date" name="date" required></label>
      <label><?= e(t('time.start')) ?><input type="time" name="time" required></label>
      <label><?= e(t('interview.duration')) ?><input type="number" name="duration" value="60" min="15" max="480" step="15"></label>
      <label class="grow"><?= e(t('interview.place')) ?><input name="place" maxlength="255" placeholder="<?= e(t('interview.place_ph')) ?>"></label>
      <label class="grow"><?= e(t('interview.interviewers')) ?><input name="interviewers" maxlength="255"></label>
      <label class="check"><input type="checkbox" name="invite" value="1" checked> <?= e(t('interview.send_invite')) ?></label>
      <button class="btn btn--primary"><?= e(t('interview.plan')) ?></button>
    </form>
    <?php endif; ?>
  </section>

  <section class="panel" id="notes">
    <h2><?= e(t('application.notes')) ?></h2>
    <ul class="list">
      <?php foreach ($notes as $n): ?><li><?= nl2br(e($n['body'])) ?><br><small class="muted"><?= e($n['email']) ?> · <?= e(local_time($n['created_at'], user_tz(), 'd.m. H:i')) ?></small></li><?php endforeach; ?>
    </ul>
    <form method="post" action="/recruiting/applications/<?= (int)$a['id'] ?>/note" class="stack">
      <?= Csrf::field() ?>
      <textarea name="body" rows="3" required maxlength="3000" aria-label="<?= e(t('application.notes')) ?>" placeholder="<?= e(t('application.note_ph')) ?>"></textarea>
      <button class="btn btn--sm"><?= e(t('common.save')) ?></button>
    </form>
  </section>

  <section class="panel span-2">
    <h2><?= e(t('employee.history')) ?></h2>
    <ul class="list">
      <?php foreach ($history as $h): $d = json_decode((string)$h['details'], true) ?: []; ?>
        <li><span class="date"><?= e(local_time($h['created_at'], user_tz(), 'd.m. H:i')) ?></span> <?= e(t('audit.' . $h['action'])) ?>
          <?php if (isset($d['to'])): ?>→ <?= e(t('stage.' . $d['to'])) ?><?php endif; ?> <small class="muted"><?= e($h['email'] ?? t('application.candidate')) ?></small></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php if (can('recruiting.manage')): ?>
  <section class="panel">
    <h2><?= e(t('application.privacy')) ?></h2>
    <p class="muted"><?= e(t('application.privacy_hint')) ?></p>
    <form method="post" action="/recruiting/applications/<?= (int)$a['id'] ?>/delete" data-confirm="<?= e(t('application.delete_confirm')) ?>"><?= Csrf::field() ?><button class="btn btn--danger"><?= e(t('application.delete_now')) ?></button></form>
  </section>
  <?php endif; ?>
</div>
