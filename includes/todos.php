<?php
// One-off to-dos ("fix the shelf", "paint the wall", "tidy the cellar", "change the wiper blades").
// Ticking one counts for the monthly podium, just like a chore.

function hs_todo(int $id): ?array {
    $st = hs_db()->prepare('SELECT * FROM todos WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Open to-dos, urgent first, then by due date. $cat null = all areas. */
function hs_todos_open(?string $cat = null, ?int $onlyUser = null, ?string $zone = null): array {
    $sql = 'SELECT * FROM todos WHERE done_at IS NULL';
    $args = [];
    if ($cat) { $sql .= ' AND category = ?'; $args[] = $cat; }
    if ($zone === 'other') $sql .= " AND (zone = 'other' OR zone IS NULL)";
    elseif ($zone) { $sql .= ' AND zone = ?'; $args[] = $zone; }
    if ($onlyUser) { $sql .= ' AND (assigned_to = ? OR assigned_to IS NULL)'; $args[] = $onlyUser; }
    $sql .= ' ORDER BY urgent DESC, CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date, id DESC';
    $st = hs_db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/** Done in the last 24 hours (can be undone). */
function hs_todos_recent_done(?string $cat = null): array {
    $sql = "SELECT * FROM todos WHERE done_at >= datetime('now', '-1 day')";
    $args = [];
    if ($cat) { $sql .= ' AND category = ?'; $args[] = $cat; }
    $st = hs_db()->prepare($sql . ' ORDER BY done_at DESC LIMIT 20');
    $st->execute($args);
    return $st->fetchAll();
}

function hs_todo_done(int $id, int $uid): bool {
    $t = hs_todo($id);
    if (!$t || $t['done_at'] !== null) return false;
    hs_db()->prepare('UPDATE todos SET done_at = CURRENT_TIMESTAMP, done_by = ? WHERE id = ?')->execute([$uid, $id]);
    $doer = hs_members()[$uid]['name'] ?? 'Someone';
    $owner = $t['assigned_to'] !== null ? (int)$t['assigned_to'] : 0;
    $url = 'todos.php?c=' . $t['category'];
    if ($owner && $owner !== $uid) {
        hs_notify([$owner], 'done', $doer . ' did your to-do: ' . $t['title'], 'You can cross it off. Say thanks!', $url);
    }
    hs_notify(array_diff(array_keys(hs_members()), [$uid, $owner]), 'done', $doer . ' did: ' . $t['title'],
        $owner && $owner !== $uid ? 'It was ' . (hs_members()[$owner]['name'] ?? '?') . "'s to-do." : '', $url);
    return true;
}

function hs_todo_set_urgent(int $id, int $uid): ?bool {
    $t = hs_todo($id);
    if (!$t || $t['done_at'] !== null) return null;
    $new = $t['urgent'] ? 0 : 1;
    hs_db()->prepare('UPDATE todos SET urgent = ? WHERE id = ?')->execute([$new, $id]);
    if ($new) {
        $me = hs_members()[$uid]['name'] ?? 'Someone';
        $to = $t['assigned_to'] !== null ? [(int)$t['assigned_to']] : array_keys(hs_members());
        hs_notify($to, 'todo', 'Urgent: ' . $t['title'], $me . ' marked it urgent.', 'todos.php?c=' . $t['category']);
    }
    return (bool)$new;
}

function hs_todo_undo(int $id): bool {
    $st = hs_db()->prepare("UPDATE todos SET done_at = NULL, done_by = NULL WHERE id = ? AND done_at >= datetime('now', '-1 day')");
    $st->execute([$id]);
    return $st->rowCount() > 0;
}

function hs_todo_take(int $id, int $uid): bool {
    $t = hs_todo($id);
    if (!$t || $t['done_at'] !== null || (int)$t['assigned_to'] === $uid) return false;
    hs_db()->prepare('UPDATE todos SET assigned_to = ? WHERE id = ?')->execute([$uid, $id]);
    if ($t['assigned_to'] !== null) {
        hs_notify([(int)$t['assigned_to']], 'assign', (hs_members()[$uid]['name'] ?? 'Someone') . ' took over: ' . $t['title'],
            'You don\'t need to do this one.', 'todos.php?c=' . $t['category']);
    }
    return true;
}

/** One to-do row with the big tick (same look as a chore). */
function hs_todo_row(array $t, bool $done = false, bool $showArea = false): string {
    $due = $t['due_date'] ?? null;
    $state = '';
    if (!$done && $due) {
        if ($due < hs_today()) $state = 'overdue';
        elseif ($due === hs_today()) $state = 'today';
    }
    $who = $done ? (int)$t['done_by'] : ($t['assigned_to'] !== null ? (int)$t['assigned_to'] : null);
    $meta = [];
    if ($showArea) $meta[] = hs_icon(HS_AREAS[hs_area($t['category'])]['icon'], 14) . ' ' . e(HS_AREAS[hs_area($t['category'])]['label']);
    if (!$done && $t['urgent']) $meta[] = '<span class="badge urgent">Urgent</span>';
    $where = hs_zone_text($t['category'] === 'home' ? ($t['zone'] ?? null) : null, $t['place'] ?? null);
    if ($where !== '') $meta[] = e($where);
    if ($done) $meta[] = 'Done ' . hs_time_ago($t['done_at']) . ' by ' . e(hs_members()[$who]['name'] ?? '?');
    elseif ($due) $meta[] = '<span class="due ' . $state . '">' . e(hs_due_label($due)) . '</span>';
    if (!$done && !$meta) $meta[] = 'Added ' . hs_time_ago($t['created_at']);
    $tickAttr = $done
        ? 'data-tundo="' . (int)$t['id'] . '" aria-label="Undo: ' . e($t['title']) . '"'
        : 'data-tdone="' . (int)$t['id'] . '" aria-label="Done: ' . e($t['title']) . '"';
    $urg = !$done ? '<button type="button" class="urg' . ($t['urgent'] ? ' on' : '') . '" data-turg="' . (int)$t['id'] . '" aria-pressed="' . ($t['urgent'] ? 'true' : 'false') . '" aria-label="' . ($t['urgent'] ? 'Not urgent: ' : 'Mark urgent: ') . e($t['title']) . '">' . hs_icon('alert', 20) . '<span>Urgent</span></button>' : '';
    $take = (!$done && $who !== hs_uid())
        ? '<button type="button" class="take" data-ttake="' . (int)$t['id'] . '" aria-label="I\'ll do ' . e($t['title']) . '">' . hs_icon('hand', 18) . '<span>I\'ll do it</span></button>'
        : '';
    return '<div class="tick-row' . ($done ? ' is-done' : '') . ($state ? ' ' . $state : '') . (!$done && $t['urgent'] ? ' urgent' : '') . '">'
        . '<button type="button" class="tick" ' . $tickAttr . '>' . hs_icon('check', 30) . '</button>'
        . '<a class="tick-body" href="todo_edit.php?id=' . (int)$t['id'] . '">'
        . '<span class="tick-title">' . e($t['title']) . '</span>'
        . '<span class="tick-meta">' . implode('<i>·</i>', $meta) . '</span></a>'
        . $urg . $take . hs_avatar($who) . '</div>';
}
