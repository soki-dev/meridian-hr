<?php
$contains = function (int $managerId) use (&$contains, $tree, $focus): bool {
    foreach ($tree[$managerId] ?? [] as $p) {
        if ((int)$p['id'] === $focus || $contains((int)$p['id'])) {
            return true;
        }
    }
    return false;
};
$render = function (int $managerId, int $depth) use (&$render, $tree, $canOpen, $focus, $contains) {
    if (empty($tree[$managerId])) {
        return;
    }
    echo '<ul class="org__level">';
    foreach ($tree[$managerId] as $p) {
        $id = (int)$p['id'];
        $hasKids = !empty($tree[$id]);
        echo '<li>';
        echo '<div class="org__node' . ($id === $focus ? ' is-me' : '') . '" style="--c:' . e($p['color'] ?? '#8a94a6') . '">';
        $name = e($p['first_name'] . ' ' . $p['last_name']);
        echo $canOpen($id) ? '<a href="/employees/' . $id . '"><strong>' . $name . '</strong></a>' : '<strong>' . $name . '</strong>';
        echo '<small>' . e($p['job_title'] ?? '') . '</small><small class="muted">' . e(trim(($p['department'] ?? '') . ' · ' . ($p['city'] ?? ''), ' ·')) . '</small>';
        if ($hasKids) {
            echo '<span class="org__count">' . count($tree[$id]) . '</span>';
        }
        echo '</div>';
        if ($hasKids) {
            echo $depth < 1 ? '' : '<details' . ($contains($id) ? ' open' : '') . '><summary>' . e(t('org.team', ['n' => count($tree[$id])])) . '</summary>';
            $render($id, $depth + 1);
            echo $depth < 1 ? '' : '</details>';
        }
        echo '</li>';
    }
    echo '</ul>';
};
?>
<section class="panel org">
  <p class="muted"><?= e(t('org.hint')) ?></p>
  <?php $render(0, 0); ?>
</section>
