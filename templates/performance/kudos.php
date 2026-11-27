<?php use Meridian\Core\Auth; use Meridian\Core\Csrf; use Meridian\Domain\Performance; ?>
<div class="grid">
  <section class="panel span-2">
    <ul class="kudos-feed">
      <?php foreach ($rows as $k): ?>
        <li id="k<?= (int)$k['id'] ?>">
          <div class="kudos__head"><strong><?= e($k['t_first'] . ' ' . $k['t_last']) ?></strong>
            <?php if ($k['value_tag']): ?><span class="tag tag--current"><?= e(t('kudos.tag.' . $k['value_tag'])) ?></span><?php endif; ?></div>
          <p><?= nl2br(e($k['message'])) ?></p>
          <div class="row"><small class="muted grow"><?= e(t('kudos.from', ['name' => $k['f_first'] . ' ' . $k['f_last']])) ?> · <?= e(fmt_date(substr($k['created_at'], 0, 10))) ?></small>
            <?php if (Auth::user()['employee_id']): ?><form method="post" action="/kudos/<?= (int)$k['id'] ?>/react"><?= Csrf::field() ?>
              <button class="chip<?= $k['liked'] ? ' is-on' : '' ?>" aria-pressed="<?= $k['liked'] ? 'true' : 'false' ?>">👏 <?= (int)$k['likes'] ?></button></form><?php endif; ?></div>
        </li>
      <?php endforeach; ?>
      <?php if (!$rows): ?><li class="muted"><?= e(t('kudos.none')) ?></li><?php endif; ?>
    </ul>
  </section>
  <?php if (Auth::user()['employee_id']): ?>
  <section class="panel">
    <h2><?= e(t('kudos.give')) ?></h2>
    <form method="post" action="/kudos" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('kudos.to')) ?><select name="to_employee_id" required>
        <?php foreach ($colleagues as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['last_name'] . ', ' . $c['first_name']) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('kudos.value')) ?><select name="value_tag"><option value="">–</option>
        <?php foreach (Performance::KUDOS_TAGS as $tg): ?><option value="<?= $tg ?>"><?= e(t('kudos.tag.' . $tg)) ?></option><?php endforeach; ?></select></label>
      <label><?= e(t('kudos.message')) ?><textarea name="message" rows="4" maxlength="500" required placeholder="<?= e(t('kudos.message_ph')) ?>"></textarea></label>
      <button class="btn btn--primary"><?= e(t('kudos.send')) ?></button>
      <small class="muted"><?= e(t('kudos.hint')) ?></small>
    </form>
  </section>
  <?php endif; ?>
</div>
