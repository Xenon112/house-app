<?php
require __DIR__ . '/includes/boot.php';
$u = hs_require_login();
$area = hs_area($_GET['c'] ?? null);
$A = HS_AREAS[$area];
$who = ($_GET['who'] ?? 'all') === 'me' ? 'me' : 'all';
$only = $who === 'me' ? (int)$u['id'] : null;
$qs = fn(array $x = []) => '?' . http_build_query(array_merge(['c' => $area], $x));

// One tap: add the usual chores of this area
if (hs_is_post()) {
    hs_check_csrf();
    $add = 0;
    $ins = hs_db()->prepare('INSERT INTO chores (category, title, room, repeat_type, repeat_every, due_date, created_by) VALUES (?,?,?,?,?,?,?)');
    foreach ((array)($_POST['p'] ?? []) as $idx) {
        $p = HS_PRESETS[$area][(int)$idx] ?? null;
        if (!$p) continue;
        // Rare jobs (every 3 months or more) start in a week, so they don't all land on today
        $due = ($p[2] === 'months' && $p[3] >= 3) ? date('Y-m-d', strtotime('+7 days')) : hs_today();
        $ins->execute([$area, $p[0], $p[1], $p[2], $p[3], $due, $u['id']]);
        $add++;
    }
    hs_flash($add ? "$add chores added. Tap one to give it to someone or change the date." : 'Nothing selected.', $add ? 'ok' : 'err');
    hs_redirect('chores.php?c=' . $area);
}

$today = hs_today();
$week = date('Y-m-d', strtotime('+7 days'));
$groups = ['Overdue' => [], 'Today' => [], 'This week' => [], 'Later' => []];
foreach (hs_chores_open($only, $area) as $c) {
    $d = $c['due_date'];
    if ($d !== null && $d < $today) $groups['Overdue'][] = $c;
    elseif ($d === null || $d === $today) $groups['Today'][] = $c;
    elseif ($d <= $week) $groups['This week'][] = $c;
    else $groups['Later'][] = $c;
}
$done = hs_chores_recent_done($only, $area);

// Presets not added yet
$have = array_map('mb_strtolower', hs_db()->query("SELECT title FROM chores WHERE category = " . hs_db()->quote($area))->fetchAll(PDO::FETCH_COLUMN));
$presets = [];
foreach (HS_PRESETS[$area] as $idx => $p) if (!in_array(mb_strtolower($p[0]), $have, true)) $presets[$idx] = $p;
$anyChores = (bool)hs_db()->query("SELECT 1 FROM chores WHERE active = 1 AND category = " . hs_db()->quote($area))->fetchColumn();

hs_header($A['label'], $area, ['actions' => '<a class="btn" href="chore_edit.php?c=' . $area . '">' . hs_icon('plus', 22) . ' New chore</a>']);
echo hs_area_tabs($area, 'chores');
?>
<div class="toolbar">
  <div class="seg">
    <a href="<?= $qs(['who' => 'all']) ?>" class="<?= $who === 'all' ? 'active' : '' ?>"><?= hs_icon('users', 20) ?> Everyone</a>
    <a href="<?= $qs(['who' => 'me']) ?>" class="<?= $who === 'me' ? 'active' : '' ?>"><?= hs_avatar((int)$u['id'], 'sm') ?> Mine</a>
  </div>
</div>

<?php $any = false;
foreach ($groups as $label => $list): if (!$list) continue; $any = true; ?>
  <h2><?= e($label) ?> <span class="count"><?= count($list) ?></span></h2>
  <div class="tick-list cols"><?php foreach ($list as $c) echo hs_chore_row($c); ?></div>
<?php endforeach; ?>

<?php if (!$any && !$presets): ?>
  <div class="empty" style="margin-top:1rem">No chores <?= $who === 'me' ? 'for you' : 'yet' ?>. <a href="chore_edit.php?c=<?= $area ?>">Add one</a></div>
<?php endif; ?>

<?php if ($presets): ?>
  <form method="post" class="preset-box <?= $anyChores ? 'compact' : '' ?>">
    <?= hs_csrf_field() ?>
    <details <?= $anyChores ? '' : 'open' ?>>
      <summary><?= hs_icon('star', 20) ?> <?= $anyChores ? 'Add the usual ' . mb_strtolower($A['label']) . ' chores' : 'Start with the usual ' . mb_strtolower($A['label']) . ' chores' ?></summary>
      <p class="muted" style="margin:.4rem 0 .8rem">Untick what you don't need. You can change who does them and when afterwards.</p>
      <div class="chips preset-chips">
        <?php foreach ($presets as $idx => $p): ?>
          <input type="checkbox" name="p[]" value="<?= $idx ?>" id="p<?= $idx ?>" checked>
          <label for="p<?= $idx ?>"><?= e($p[0]) ?> <small><?= e(hs_repeat_label($p[2], $p[3])) ?></small></label>
        <?php endforeach; ?>
      </div>
      <div class="btn-row"><button class="btn big" type="submit"><?= hs_icon('plus', 22) ?> Add selected</button></div>
    </details>
  </form>
<?php endif; ?>

<?php if ($done): ?>
  <h2>Done in the last 24 hours <span class="count"><?= count($done) ?></span></h2>
  <p class="muted" style="margin:-.4rem 0 .6rem;font-size:.9rem">Ticked by mistake? Tap the tick again to undo.</p>
  <div class="tick-list cols"><?php foreach ($done as $c) echo hs_chore_row($c, true); ?></div>
<?php endif; ?>
<?php hs_footer();
