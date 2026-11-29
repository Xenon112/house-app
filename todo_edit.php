<?php
require __DIR__ . '/includes/boot.php';
$u = hs_require_login();
$db = hs_db();
$id = (int)($_GET['id'] ?? 0);
$t = $id ? hs_todo($id) : null;
if ($id && !$t) hs_redirect('index.php');
$area = hs_area($t['category'] ?? ($_GET['c'] ?? null));
$zone = $area === 'home' ? hs_zone($t['zone'] ?? ($_GET['z'] ?? null)) : null;

if (hs_is_post()) {
    hs_check_csrf();
    if (isset($_POST['delete']) && $t) {
        $db->prepare('DELETE FROM todos WHERE id = ?')->execute([$id]);
        hs_flash('To-do deleted.');
        hs_redirect('todos.php?c=' . $t['category']);
    }
    $area = hs_area($_POST['category'] ?? null);
    $zone = $area === 'home' ? hs_zone($_POST['zone'] ?? null) : null;
    $title = trim((string)($_POST['title'] ?? ''));
    $place = trim((string)($_POST['place'] ?? ''));
    $notes = trim((string)($_POST['notes'] ?? ''));
    $urgent = !empty($_POST['urgent']) ? 1 : 0;
    $assigned = (int)($_POST['assigned_to'] ?? 0);
    $assigned = isset(hs_members()[$assigned]) ? $assigned : null;
    $due = (string)($_POST['due_date'] ?? '');
    $due = preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : null;
    if ($title === '') {
        hs_flash('Give the to-do a name.', 'err');
    } else {
        if ($t) {
            $db->prepare('UPDATE todos SET title=?, category=?, zone=?, place=?, notes=?, urgent=?, assigned_to=?, due_date=? WHERE id=?')
               ->execute([$title, $area, $zone, $place ?: null, $notes ?: null, $urgent, $assigned, $due, $id]);
        } else {
            $db->prepare('INSERT INTO todos (title, category, zone, place, notes, urgent, assigned_to, due_date, created_by) VALUES (?,?,?,?,?,?,?,?,?)')
               ->execute([$title, $area, $zone, $place ?: null, $notes ?: null, $urgent, $assigned, $due, $u['id']]);
            $id = (int)$db->lastInsertId();
            hs_notify(array_diff(array_keys(hs_members()), [(int)$assigned]), 'todo', $u['name'] . ' added a to-do: ' . $title,
                ($urgent ? 'Urgent · ' : '') . HS_AREAS[$area]['label'] . ($place ? ' · ' . $place : ''), 'todos.php?c=' . $area);
        }
        $before = $t && $t['assigned_to'] !== null ? (int)$t['assigned_to'] : null;
        if ($assigned && $assigned !== $before) {
            hs_notify([$assigned], 'assign', 'New to-do for you: ' . $title,
                $u['name'] . ' gave it to you' . ($due ? ' · due ' . hs_due_phrase($due) : ''), 'todos.php?c=' . $area);
        }
        hs_flash($t ? 'Saved.' : 'To-do added.');
        hs_redirect('todos.php?c=' . $area . ($zone ? '&z=' . $zone : ''));
    }
}

$cur = $t ?? ['title' => '', 'notes' => '', 'place' => '', 'urgent' => 0, 'assigned_to' => null, 'due_date' => null];
$who = ['0' => hs_avatar(null, 'sm') . ' Anyone'];
foreach (hs_members() as $mid => $m) $who[$mid] = hs_avatar($mid, 'sm') . ' ' . e($m['name']);
$areaOpts = [];
foreach (HS_AREAS as $k => $a) if ($k !== 'cooking' || $area === 'cooking') $areaOpts[$k] = hs_icon($a['icon'], 20) . ' ' . $a['label'];
$places = array_unique(array_merge(
    $db->query("SELECT DISTINCT place FROM todos WHERE place IS NOT NULL AND place <> '' ORDER BY place")->fetchAll(PDO::FETCH_COLUMN),
    HS_PLACES['home'], HS_PLACES['car']));
$sat = date('Y-m-d', strtotime('saturday this week'));
if ($sat < hs_today()) $sat = date('Y-m-d', strtotime('next saturday'));

hs_header($t ? 'Edit to-do' : 'New to-do', $area, ['back' => 'todos.php?c=' . $area]);
?>
<form method="post" class="panel" style="max-width:760px">
  <?= hs_csrf_field() ?>
  <label class="lbl" for="title">What needs doing?</label>
  <input type="text" id="title" name="title" value="<?= e($cur['title']) ?>" placeholder="e.g. Fix the shelf in the hallway" required autofocus maxlength="120">

  <label class="lbl">Where does it belong?</label>
  <?= hs_chips('category', $areaOpts, $area) ?>

  <div id="zoneBox" <?= $area === 'home' ? '' : 'hidden' ?>>
    <label class="lbl">Which part of the house?</label>
    <?= hs_chips('zone', array_map(fn($z) => e($z['label']), HS_ZONES), $zone ?? '') ?>
  </div>

  <label class="switch-row" style="margin-top:.6rem"><span>Urgent — show it at the top</span>
    <input type="checkbox" name="urgent" value="1" <?= $cur['urgent'] ? 'checked' : '' ?>></label>

  <label class="lbl">Who does it?</label>
  <?= hs_chips('assigned_to', $who, (string)($cur['assigned_to'] ?? '0')) ?>

  <label class="lbl" for="due">Do it by (optional)</label>
  <div class="chips" style="margin-bottom:.5rem">
    <button type="button" class="btn secondary" data-set-date="<?= hs_today() ?>">Today</button>
    <button type="button" class="btn secondary" data-set-date="<?= date('Y-m-d', strtotime('+1 day')) ?>">Tomorrow</button>
    <button type="button" class="btn secondary" data-set-date="<?= $sat ?>">This weekend</button>
    <button type="button" class="btn secondary" data-set-date="">No date</button>
  </div>
  <input type="date" id="due" name="due_date" value="<?= e($cur['due_date'] ?? '') ?>">

  <label class="lbl" for="place">Place (optional)</label>
  <div class="idea-chips" id="roomIdeas" style="margin-bottom:.5rem"></div>
  <input type="text" id="place" name="place" value="<?= e($cur['place']) ?>" list="places" placeholder="e.g. Cellar" maxlength="60">
  <datalist id="places"><?php foreach ($places as $p) echo '<option value="' . e($p) . '">'; ?></datalist>

  <label class="lbl" for="notes">Notes (optional)</label>
  <textarea id="notes" name="notes" maxlength="1500" placeholder="What is broken, what do we need to buy…"><?= e($cur['notes']) ?></textarea>

  <div class="btn-row">
    <button class="btn big grow" type="submit"><?= hs_icon('check', 22) ?> Save</button>
    <?php if ($t): ?><button class="btn big ghost-danger" type="submit" name="delete" value="1" data-confirm="Delete this to-do?"><?= hs_icon('trash', 22) ?></button><?php endif; ?>
  </div>
</form>
<script>
const ZONES = <?= json_encode(array_map(fn($z) => $z['rooms'], HS_ZONES), JSON_UNESCAPED_UNICODE) ?>;
function showRooms() {
  const z = document.querySelector('input[name=zone]:checked')?.value;
  const box = document.getElementById('roomIdeas');
  box.innerHTML = '';
  (ZONES[z] || []).forEach(r => { const b = document.createElement('button'); b.type = 'button'; b.textContent = r; b.dataset.fill = r; b.dataset.fillId = 'place'; box.appendChild(b); });
}
document.querySelectorAll('input[name=zone]').forEach(r => r.addEventListener('change', showRooms));
document.querySelectorAll('input[name=category]').forEach(r => r.addEventListener('change', () => { document.getElementById('zoneBox').hidden = document.querySelector('input[name=category]:checked').value !== 'home'; }));
showRooms();
document.querySelectorAll('[data-set-date]').forEach(b => b.addEventListener('click', () => { document.getElementById('due').value = b.dataset.setDate; }));
</script>
<?php hs_footer();
