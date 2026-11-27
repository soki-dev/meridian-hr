<?php use Meridian\Core\Csrf; ?>
<div class="grid">
  <section class="panel span-2">
    <h2><?= e(t('task.mine')) ?></h2>
    <?php if (!$emp): ?><p class="muted"><?= e(t('error.no_employee')) ?></p><?php endif; ?>
    <ul class="tasklist">
      <?php foreach ($mine as $task): $current = (int)$currentTaskId === (int)$task['id']; ?>
        <li class="<?= $task['status'] === 'done' ? 'is-done' : '' ?><?= $current ? ' is-current' : '' ?>">
          <div class="grow">
            <strong><?= e($task['title']) ?></strong>
            <small class="muted"><?= $task['project'] ? e($task['project']) . ' · ' : '' ?><?= $task['due_date'] ? e(t('task.due')) . ' ' . e(fmt_date($task['due_date'])) : '' ?></small>
            <?php if ($current): ?><span class="tag tag--current"><?= e(t('task.current')) ?></span><?php endif; ?>
          </div>
          <form method="post" action="/tasks/<?= (int)$task['id'] ?>/status" class="row">
            <?= Csrf::field() ?>
            <?php if ($task['status'] !== 'done' && $clockedIn && !$current): ?>
              <button class="btn btn--sm" name="current" value="1" title="<?= e(t('task.set_current_hint')) ?>"><?= e(t('task.set_current')) ?></button>
            <?php endif; ?>
            <select name="status" data-autosubmit aria-label="<?= e(t('common.status')) ?>">
              <?php foreach (['open', 'in_progress', 'done'] as $s): ?><option value="<?= $s ?>"<?= $task['status'] === $s ? ' selected' : '' ?>><?= e(t('task.status.' . $s)) ?></option><?php endforeach; ?>
            </select>
          </form>
        </li>
      <?php endforeach; ?>
      <?php if ($emp && !$mine): ?><li class="muted"><?= e(t('task.none')) ?></li><?php endif; ?>
    </ul>
  </section>

  <section class="panel">
    <h2><?= e(t('task.new')) ?></h2>
    <form method="post" action="/tasks" class="stack">
      <?= Csrf::field() ?>
      <label><?= e(t('task.title')) ?><input name="title" required maxlength="190"></label>
      <label><?= e(t('task.project')) ?><input name="project" maxlength="120"></label>
      <label><?= e(t('task.due')) ?><input type="date" name="due_date"></label>
      <?php if ($assignable): ?>
        <label><?= e(t('task.assignee')) ?>
          <select name="assignee_id">
            <?php if ($emp): ?><option value="<?= (int)$emp['id'] ?>"><?= e(t('task.myself')) ?></option><?php endif; ?>
            <?php foreach ($assignable as $a): if ($emp && (int)$a['id'] === (int)$emp['id']) continue; ?><option value="<?= (int)$a['id'] ?>"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></option><?php endforeach; ?>
          </select>
        </label>
      <?php endif; ?>
      <button class="btn btn--primary"><?= e(t('common.create')) ?></button>
    </form>
  </section>

  <?php if ($teamTasks): ?>
  <section class="panel span-3">
    <h2><?= e(t('task.team')) ?></h2>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th><?= e(t('task.assignee')) ?></th><th><?= e(t('task.title')) ?></th><th><?= e(t('task.project')) ?></th><th><?= e(t('task.due')) ?></th><th><?= e(t('common.status')) ?></th></tr></thead>
      <tbody><?php foreach ($teamTasks as $tt): ?>
        <tr><td><?= e($tt['first_name'] . ' ' . $tt['last_name']) ?></td><td><?= e($tt['title']) ?></td><td><?= e($tt['project'] ?? '') ?></td>
          <td><?= e(fmt_date($tt['due_date'])) ?></td><td><span class="tag tag--<?= e($tt['status']) ?>"><?= e(t('task.status.' . $tt['status'])) ?></span></td></tr>
      <?php endforeach; ?></tbody>
    </table>
    </div>
  </section>
  <?php endif; ?>
</div>
