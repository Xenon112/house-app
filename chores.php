<?php
require __DIR__ . '/includes/boot.php';
$u = hs_require_login();
$area = hs_area($_GET['c'] ?? null);
$A = HS_AREAS[$area];
$zone = $area === 'home' ? hs_zone($_GET['z'] ?? null) : null;       // part of the house (Home only)
$who = ($_GET['who'] ?? 'all') === 'me' ? 'me' : 'all';
$only = $who === 'me' ? (int)$u['id'] : null;
$qs = fn(array $x = []) => '?' . http_build_query(array_filter(array_merge(['c' => $area, 'z' => $zone, 'who' => $who === 'me' ? 'me' : null], $x), fn($v) => $v !== null && $v !== ''));

// "Add selected": the usual chores. For Home they are listed per room and nothing is ticked in advance.
if (hs_is_post()) {
    hs_check_csrf();
    $add = 0;
    $db = hs_db();
    if ($area === 'home') {
        $ins = $db->prepare('INSERT INTO chores (category, zone, title, room, assigned_to, repeat_type, repeat_every, due_date, created_by) VALUES (?,?,?,?,?,?,?,?,?)');
        $flat = hs_home_preset_flat();
        foreach ((array)($_POST['p'] ?? []) as $idx) {
            $p = $flat[(int)$idx] ?? null;
            if (!$p) continue;
            [$pz, $room, $owner, $title, $unit, $every] = $p;
            $due = ($unit === 'months' && $every >= 3) ? date('Y-m-d', strtotime('+7 days')) : hs_today();
            $ins->execute(['home', $pz, $title, $room, hs_member_by_first_name($owner), $unit, $every, $due, $u['id']]);
            $add++;
        }
    } else {
        $ins = $db->prepare('INSERT INTO chores (category, title, room, repeat_type, repeat_every, due_date, created_by) VALUES (?,?,?,?,?,?,?)');
        foreach ((array)($_POST['p'] ?? []) as $idx) {
            $p = HS_PRESETS[$area][(int)$idx] ?? null;
            if (!$p) continue;
            $due = ($p[2] === 'months' && $p[3] >= 3) ? date('Y-m-d', strtotime('+7 days')) : hs_today();
            $ins->execute([$area, $p[0], $p[1], $p[2], $p[3], $due, $u['id']]);
            $add++;
        }
    }
    hs_flash($add ? "$add chores added. Tap one to give it to someone or change the date." : 'Nothing selected.', $add ? 'ok' : 'err');
    hs_redirect('chores.php' . $qs());
}

$today = hs_today();
$week = date('Y-m-d', strtotime('+7 days'));
$groups = ['Overdue' => [], 'Today' => [], 'This week' => [], 'Later' => []];
foreach (hs_chores_open($only, $area, $zone) as $c) {
    $d = $c['due_date'];
    if ($d !== null && $d < $today) $groups['Overdue'][] = $c;
    elseif ($d === null || $d === $today) $groups['Today'][] = $c;
    elseif ($d <= $week) $groups['This week'][] = $c;
    else $groups['Later'][] = $c;
}
$done = hs_chores_recent_done($only, $area, $zone);
$zc = $area === 'home' ? hs_zone_counts() : [];

// Usual chores not added yet
$presetGroups = [];     // [label => [index => [title, unit, every, checkedByDefault]]]
if ($area === 'home') {
    $have = [];
    foreach (hs_db()->query("SELECT title, room, zone FROM chores WHERE category = 'home'") as $r) {
        $have[mb_strtolower(($r['zone'] ?? '') . '|' . $r['room'] . '|' . $r['title'])] = true;
    }
    foreach (hs_home_preset_flat() as $idx => [$pz, $room, $owner, $title, $unit, $every]) {
        if ($zone && $pz !== $zone) continue;
        if (isset($have[mb_strtolower($pz . '|' . $room . '|' . $title)])) continue;
        $presetGroups[HS_ZONES[$pz]['label'] . ' · ' . $room][$idx] = [$title, $unit, $every];
    }
} else {
    $have = array_map('mb_strtolower', hs_db()->query("SELECT title FROM chores WHERE category = " . hs_db()->quote($area))->fetchAll(PDO::FETCH_COLUMN));
    foreach (HS_PRESETS[$area] as $idx => $p) if (!in_array(mb_strtolower($p[0]), $have, true)) $presetGroups['Usual ' . mb_strtolower($A['label']) . ' chores'][$idx] = [$p[0], $p[2], $p[3]];
}
$presetTotal = array_sum(array_map('count', $presetGroups));
$anyChores = (bool)hs_db()->query("SELECT 1 FROM chores WHERE active = 1 AND category = " . hs_db()->quote($area))->fetchColumn();
$tickAll = $area !== 'home';

$newUrl = 'chore_edit.php?' . http_build_query(array_filter(['c' => $area, 'z' => $zone]));
hs_header($A['label'], $area, ['actions' => '<a class="btn" href="' . e($newUrl) . '">' . hs_icon('plus', 22) . ' New chore</a>']);
echo hs_area_tabs($area, 'chores');
?>
<?php if ($area === 'home'): ?>
  <div class="zone-chips" role="tablist" aria-label="Part of the house">
    <a href="<?= e($qs(['z' => null])) ?>" class="<?= $zone === null ? 'active' : '' ?>">All <span><?= array_sum($zc) ?></span></a>
    <?php foreach (HS_ZONES as $zk => $Z): if ($zk === 'other' && !$zc['other'] && $zone !== 'other') continue; ?>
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

<?php $any = false;
foreach ($groups as $label => $list): if (!$list) continue; $any = true; ?>
  <h2><?= e($label) ?> <span class="count"><?= count($list) ?></span></h2>
  <div class="tick-list cols"><?php foreach ($list as $c) echo hs_chore_row($c); ?></div>
<?php endforeach; ?>

<?php if (!$any && !$presetTotal): ?>
  <div class="empty" style="margin-top:1rem">No chores <?= $who === 'me' ? 'for you' : 'here yet' ?>. <a href="<?= e($newUrl) ?>">Add one</a></div>
<?php endif; ?>

<?php if ($presetTotal): ?>
  <form method="post" class="preset-box">
    <?= hs_csrf_field() ?>
    <details <?= $anyChores && !$zone ? '' : 'open' ?>>
      <summary><?= hs_icon('star', 20) ?> <?= $area === 'home' ? 'Pick the usual chores for ' . ($zone ? e(HS_ZONES[$zone]['label']) : 'your home') : ($anyChores ? 'Add the usual ' . mb_strtolower($A['label']) . ' chores' : 'Start with the usual ' . mb_strtolower($A['label']) . ' chores') ?></summary>
      <p class="muted" style="margin:.4rem 0 .8rem"><?= $area === 'home' ? 'Tap the ones you want. Nothing is added until you press the button. Chores in a person\'s own room go to that person.' : 'Untick what you don\'t need. You can change who does them and when afterwards.' ?></p>
      <?php foreach ($presetGroups as $label => $items): $gid = 'g' . substr(md5($label), 0, 6); ?>
        <div class="preset-group" data-group>
          <div class="pg-head"><b><?= e($label) ?></b>
            <span class="pg-actions"><button type="button" data-pg="all">All</button><button type="button" data-pg="none">None</button></span></div>
          <div class="chips preset-chips">
            <?php foreach ($items as $idx => [$title, $unit, $every]): ?>
              <input type="checkbox" name="p[]" value="<?= $idx ?>" id="p<?= $idx ?>" <?= $tickAll ? 'checked' : '' ?>>
              <label for="p<?= $idx ?>"><?= e($title) ?> <small><?= e(hs_repeat_label($unit, $every)) ?></small></label>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <div class="btn-row"><button class="btn big" type="submit"><?= hs_icon('plus', 22) ?> Add selected</button></div>
    </details>
  </form>
<?php endif; ?>

<?php if ($done): ?>
  <h2>Done in the last 24 hours <span class="count"><?= count($done) ?></span></h2>
  <p class="muted" style="margin:-.4rem 0 .6rem;font-size:.9rem">Ticked by mistake? Tap the tick again to undo.</p>
  <div class="tick-list cols"><?php foreach ($done as $c) echo hs_chore_row($c, true); ?></div>
<?php endif; ?>
<script>
document.querySelectorAll('[data-group]').forEach(g => g.addEventListener('click', e => {
  const b = e.target.closest('[data-pg]');
  if (!b) return;
  g.querySelectorAll('input[type=checkbox]').forEach(c => { c.checked = b.dataset.pg === 'all'; });
}));
</script>
<?php hs_footer();
