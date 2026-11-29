<?php
require __DIR__ . '/includes/boot.php';
$u = hs_require_login();
$uid = (int)$u['id'];

$today = hs_today();
$dueMine = array_values(array_filter(hs_chores_open($uid), fn($c) => $c['due_date'] === null || $c['due_date'] <= $today));
$todosMine = array_values(array_filter(hs_todos_open(null, $uid), fn($t) => $t['urgent'] || ($t['due_date'] !== null && $t['due_date'] <= $today) || (int)$t['assigned_to'] === $uid));
$doneToday = hs_chores_recent_done($uid);
$shop = hs_shopping_list();
$cookable = hs_recipes_cookable();
$counts = hs_month_counts(date('Y-m'));
$areas = hs_area_counts();
$daysLeft = (int)(new DateTimeImmutable('last day of this month'))->format('j') - (int)date('j');

$h = (int)date('G');
$greet = $h < 12 ? 'Good morning' : ($h < 18 ? 'Good afternoon' : 'Good evening');

hs_header('Today', 'today');
?>
<p class="hello"><?= e($greet) ?>, <?= e($u['name']) ?> · <?= e(date('l j F')) ?></p>

<section class="podium-card">
  <div class="podium-head">
    <div><h2 style="margin:0"><?= hs_icon('trophy', 24) ?> <?= e(date('F')) ?> podium</h2>
      <span class="muted"><?= $daysLeft ?> day<?= $daysLeft === 1 ? '' : 's' ?> left · chores and to-dos count</span></div>
    <a class="btn secondary" href="scores.php">All scores</a>
  </div>
  <?= hs_podium($counts) ?>
</section>

<div class="area-tiles">
  <?php foreach (HS_AREAS as $k => $A):
      $href = $k === 'cooking' ? 'food.php' : 'chores.php?c=' . $k;
      $n = $areas[$k]['due']; ?>
    <a class="area-tile <?= $k ?><?= $n ? ' hot' : '' ?>" href="<?= $href ?>">
      <span class="ico-wrap"><?= hs_icon($A['icon'], 30) ?></span>
      <span class="at-text"><b><?= e($A['label']) ?></b>
        <small><?php
          if ($k === 'cooking') echo count($shop) . ' to buy · ' . $cookable . ' can cook';
          else echo $areas[$k]['chores'] . ' chore' . ($areas[$k]['chores'] === 1 ? '' : 's') . ' due · ' . $areas[$k]['todos'] . ' to-do';
        ?></small></span>
      <?php if ($n): ?><span class="nav-badge"><?= $n ?></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>

<div class="home-cols">
  <section>
    <h2>For me today <span class="count"><?= count($dueMine) + count($todosMine) ?></span></h2>
    <div class="tick-list">
      <?php
      $mine = [];
      foreach ($dueMine as $c) $mine[] = [(int)!empty($c['urgent']), hs_chore_row($c, false, true)];
      foreach ($todosMine as $t) $mine[] = [(int)!empty($t['urgent']), hs_todo_row($t, false, true)];
      usort($mine, fn($a, $b) => $b[0] <=> $a[0]);   // urgent first, otherwise the order stays
      foreach ($mine as [, $html]) echo $html; ?>
      <?php foreach (array_slice($doneToday, 0, 4) as $c) echo hs_chore_row($c, true, true); ?>
    </div>
    <?php if (!$dueMine && !$todosMine && !$doneToday): ?>
      <div class="empty">Nothing to do today. Enjoy! Or <a href="todos.php?c=home">add a to-do</a>.</div>
    <?php elseif (!$dueMine && !$todosMine): ?>
      <p class="muted" style="margin-top:.8rem">All done for today — nice work!</p>
    <?php endif; ?>
  </section>
  <section>
    <h2><?= hs_icon('cart', 22) ?> Shopping list <span class="count"><?= count($shop) ?></span></h2>
    <div class="tick-list">
      <?php foreach (array_slice($shop, 0, 6) as $i) echo hs_list_row($i); ?>
    </div>
    <?php if (!$shop): ?><div class="empty">Nothing is running low.</div><?php endif; ?>
    <div class="btn-row" style="margin-top:.8rem">
      <a class="btn secondary" href="receipt.php"><?= hs_icon('camera', 20) ?> Scan receipt</a>
      <?php if (count($shop) > 6): ?><a class="btn secondary" href="food.php?view=list">All <?= count($shop) ?> →</a><?php endif; ?>
    </div>
  </section>
</div>
<?php hs_footer();
