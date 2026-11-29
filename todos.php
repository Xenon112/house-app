<?php
require __DIR__ . '/includes/boot.php';
$u = hs_require_login();
$area = hs_area($_GET['c'] ?? null);
$A = HS_AREAS[$area];
$zone = $area === 'home' ? hs_zone($_GET['z'] ?? null) : null;
$who = ($_GET['who'] ?? 'all') === 'me' ? 'me' : 'all';
$only = $who === 'me' ? (int)$u['id'] : null;
$qs = fn(array $x = []) => '?' . http_build_query(array_filter(array_merge(['c' => $area, 'z' => $zone, 'who' => $who === 'me' ? 'me' : null], $x), fn($v) => $v !== null && $v !== ''));

// Quick add: type it, tap Add. Details can be filled in afterwards.
if (hs_is_post()) {
    hs_check_csrf();
    $title = trim((string)($_POST['title'] ?? ''));
    $urgent = !empty($_POST['urgent']) ? 1 : 0;
    if ($title === '') {
        hs_flash('Type what needs to be done.', 'err');
    } else {
        hs_db()->prepare('INSERT INTO todos (title, category, zone, urgent, created_by) VALUES (?,?,?,?,?)')
            ->execute([mb_substr($title, 0, 120), $area, $zone, $urgent, $u['id']]);
        hs_notify_everyone('todo', $u['name'] . ' added a to-do: ' . $title, ($urgent ? 'Urgent · ' : '') . $A['label'] . ' — can anyone do it?', 'todos.php?c=' . $area);
        hs_flash('Added: ' . $title);
    }
    hs_redirect('todos.php' . $qs());
}

$open = hs_todos_open($area, $only, $zone);
$zc = array_fill_keys(array_keys(HS_ZONES), 0);
if ($area === 'home') foreach (hs_todos_open('home') as $t) $zc[hs_zone($t['zone']) ?? 'other']++;
$urgent = array_values(array_filter($open, fn($t) => $t['urgent']));
$normal = array_values(array_filter($open, fn($t) => !$t['urgent']));
$done = hs_todos_recent_done($area);
$ideas = $area === 'car'
    ? ['Change the wiper blades', 'Book the TÜV appointment', 'Replace the cabin filter', 'Fix the scratch']
    : ['Fix the shelf', 'Paint the wall', 'Tidy the cellar', 'Change a light bulb', 'Fix the leaking tap'];

hs_header($A['label'], $area, ['actions' => '<a class="btn secondary" href="todo_edit.php?' . e(http_build_query(array_filter(['c' => $area, 'z' => $zone]))) . '">' . hs_icon('edit', 22) . ' New with details</a>']);
echo hs_area_tabs($area, 'todos');
?>
<form method="post" class="quick-add panel">
  <?= hs_csrf_field() ?>
  <div class="qa-row">
    <input type="text" name="title" id="qaTitle" placeholder="What needs doing? e.g. <?= e($ideas[0]) ?>" maxlength="120" autocomplete="off" aria-label="New to-do">
    <button class="btn big" type="submit"><?= hs_icon('plus', 22) ?> Add</button>
  </div>
  <div class="qa-meta">
    <label class="mini-switch"><input type="checkbox" name="urgent" value="1"> <span>Urgent</span></label>
    <div class="idea-chips"><?php foreach ($ideas as $i): ?><button type="button" data-fill="<?= e($i) ?>"><?= e($i) ?></button><?php endforeach; ?></div>
  </div>
</form>

<?php if ($area === 'home'): ?>
  <div class="zone-chips" role="tablist" aria-label="Part of the house">
    <a href="<?= e($qs(['z' => null])) ?>" class="<?= $zone === null ? 'active' : '' ?>">All <span><?= array_sum($zc) ?></span></a>
    <?php foreach (HS_ZONES as $zk => $Z): if (in_array($zk, ['house', 'other'], true) && !$zc[$zk] && $zone !== $zk) continue; ?>
      <a href="<?= e($qs(['z' => $zk])) ?>" class="<?= $zone === $zk ? 'active' : '' ?>"><?= e($Z['label']) ?> <span><?= $zc[$zk] ?></span></a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<div class="toolbar">
  <div class="seg">
    <a href="<?= e($qs(['who' => null])) ?>" class="<?= $who === 'all' ? 'active' : '' ?>"><?= hs_icon('users', 20) ?> Everyone</a>
    <a href="<?= e($qs(['who' => 'me'])) ?>" class="<?= $who === 'me' ? 'active' : '' ?>"><?= hs_avatar((int)$u['id'], 'sm') ?> Mine</a>
  </div>
</div>

<?php if ($urgent): ?>
  <h2><span class="dot urgent"></span> Urgent <span class="count"><?= count($urgent) ?></span></h2>
  <div class="tick-list cols"><?php foreach ($urgent as $t) echo hs_todo_row($t); ?></div>
<?php endif; ?>
<?php if ($normal): ?>
  <h2>To do <span class="count"><?= count($normal) ?></span></h2>
  <div class="tick-list cols"><?php foreach ($normal as $t) echo hs_todo_row($t); ?></div>
<?php endif; ?>
<?php if (!$open): ?>
  <div class="empty" style="margin-top:1rem">Nothing on the list<?= $who === 'me' ? ' for you' : '' ?>. Great — or add the first job above.</div>
<?php endif; ?>

<?php if ($done): ?>
  <h2>Done in the last 24 hours <span class="count"><?= count($done) ?></span></h2>
  <p class="muted" style="margin:-.4rem 0 .6rem;font-size:.9rem">Ticked by mistake? Tap the tick again to undo.</p>
  <div class="tick-list cols"><?php foreach ($done as $t) echo hs_todo_row($t, true); ?></div>
<?php endif; ?>
<?php hs_footer();
