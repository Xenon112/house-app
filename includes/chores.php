<?php
// Chores: tick done → repeating chores move to their next date, "take turns" chores pass to the next person.

const HS_REPEATS = [
    'none:1'   => 'Once',
    'days:1'   => 'Every day',
    'weeks:1'  => 'Every week',
    'weeks:2'  => 'Every 2 weeks',
    'months:1' => 'Every month',
];

function hs_repeat_label(string $type, int $every): string {
    $k = $type . ':' . $every;
    if (isset(HS_REPEATS[$k])) return HS_REPEATS[$k];
    $unit = ['days' => 'days', 'weeks' => 'weeks', 'months' => 'months'][$type] ?? 'days';
    return "Every $every $unit";
}

/** Next date after today, keeping the chore's rhythm (e.g. always on Mondays). */
function hs_next_due(?string $due, string $type, int $every): string {
    $every = max(1, $every);
    $today = new DateTimeImmutable(hs_today());
    $d = $due ? new DateTimeImmutable($due) : $today;
    $guard = 0;
    do {
        $d = $d->modify("+$every $type");
    } while ($d <= $today && ++$guard < 1000);
    return $d->format('Y-m-d');
}

function hs_chore(int $id): ?array {
    $st = hs_db()->prepare('SELECT * FROM chores WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function hs_next_member(?int $current): ?int {
    $ids = array_keys(hs_members());
    if (!$ids) return null;
    $i = array_search($current, $ids, true);
    return $ids[$i === false ? 0 : ($i + 1) % count($ids)];
}

/** Tick a chore off. Returns the log id (for Undo) or 0. */
function hs_chore_done(int $id, int $uid, ?int $via = null): int {
    $db = hs_db();
    $c = hs_chore($id);
    if (!$c || !$c['active']) return 0;
    $db->beginTransaction();
    $db->prepare('INSERT INTO chore_log (chore_id, user_id, prev_due, prev_assigned, prev_active, via) VALUES (?,?,?,?,?,?)')
       ->execute([$id, $uid, $c['due_date'], $c['assigned_to'], $c['active'], $via]);
    $logId = (int)$db->lastInsertId();
    $newAssignee = $c['assigned_to'] !== null ? (int)$c['assigned_to'] : null;
    if ($c['repeat_type'] === 'none') {
        $db->prepare('UPDATE chores SET active = 0, reminded_on = NULL WHERE id = ?')->execute([$id]);
    } else {
        $next = (($c['rule'] ?? '') === 'easter')
            ? hs_next_easter_reminder(new DateTimeImmutable(hs_today()))
            : hs_next_due($c['due_date'], $c['repeat_type'], (int)$c['repeat_every']);
        if ($c['rotate']) $newAssignee = hs_next_member($newAssignee);
        $db->prepare('UPDATE chores SET due_date = ?, assigned_to = ?, reminded_on = NULL WHERE id = ?')
           ->execute([$next, $newAssignee, $id]);
    }
    $db->commit();
    if ($via !== null) return $logId;      // ticked because a whole-house chore was done: no extra alerts, no extra point
    // A whole-house chore (vacuum the whole house) also ticks the same job in every room
    $n = 0;
    if (!empty($c['whole']) && !empty($c['task'])) {
        $kids = $db->prepare("SELECT id FROM chores WHERE active = 1 AND category = 'home' AND task = ? AND whole = 0 AND id <> ?");
        $kids->execute([$c['task'], $id]);
        foreach ($kids->fetchAll(PDO::FETCH_COLUMN) as $cid) if (hs_chore_done((int)$cid, $uid, $logId)) $n++;
    }
    $GLOBALS['hs_cascade'] = $n;
    // Tell the house who did what. The person whose chore it was hears that someone did it for them.
    $doer = hs_members()[$uid]['name'] ?? 'Someone';
    $owner = $c['assigned_to'] !== null ? (int)$c['assigned_to'] : 0;
    $others = array_diff(array_keys(hs_members()), [$uid, $owner]);
    if ($owner && $owner !== $uid) {
        hs_notify([$owner], 'done', $doer . ' did your chore: ' . $c['title'], 'You can skip this one. Say thanks!', 'chores.php');
    }
    hs_notify($others, 'done', $doer . ' did: ' . $c['title'],
        ($n ? "Also ticked $n room chores. " : '') . ($owner && $owner !== $uid ? 'It was ' . (hs_members()[$owner]['name'] ?? '?') . "'s chore." : ''), 'chores.php');

    if ($c['rotate'] && $newAssignee && $newAssignee !== (int)$c['assigned_to']) {
        $c2 = hs_chore($id);
        hs_notify([$newAssignee], 'assign', 'Your turn: ' . $c['title'], 'Due ' . hs_due_phrase($c2['due_date']) . '.', 'chores.php?who=me');
    }
    return $logId;
}

/** "I'll do it": take a chore over (from someone else or from "anyone"). */
function hs_chore_take(int $id, int $uid): bool {
    $c = hs_chore($id);
    if (!$c || !$c['active'] || (int)$c['assigned_to'] === $uid) return false;
    hs_db()->prepare('UPDATE chores SET assigned_to = ? WHERE id = ?')->execute([$uid, $id]);
    $me = hs_members()[$uid]['name'] ?? 'Someone';
    if ($c['assigned_to'] !== null) {
        hs_notify([(int)$c['assigned_to']], 'assign', $me . ' took over: ' . $c['title'], 'You don\'t need to do this one.', 'chores.php');
    }
    return true;
}

/** Undo a tick (within a day): the chore goes back to how it was. */
function hs_chore_undo(int $logId): bool {
    $db = hs_db();
    $st = $db->prepare("SELECT * FROM chore_log WHERE id = ? AND done_at >= datetime('now', '-1 day')");
    $st->execute([$logId]);
    $l = $st->fetch();
    if (!$l) return false;
    // Undo the room chores that were ticked together with this one
    $kids = $db->prepare('SELECT id FROM chore_log WHERE via = ?');
    $kids->execute([$logId]);
    foreach ($kids->fetchAll(PDO::FETCH_COLUMN) as $k) hs_chore_undo((int)$k);
    $db->prepare('UPDATE chores SET due_date = ?, assigned_to = ?, active = ? WHERE id = ?')
       ->execute([$l['prev_due'], $l['prev_assigned'], $l['prev_active'], $l['chore_id']]);
    $db->prepare('DELETE FROM chore_log WHERE id = ?')->execute([$logId]);
    return true;
}

/** Active chores, optionally only one person's (their own + "anyone" chores). */
function hs_chores_open(?int $onlyUser = null, ?string $cat = null, ?string $zone = null): array {
    $sql = 'SELECT * FROM chores WHERE active = 1';
    $args = [];
    if ($cat) { $sql .= ' AND category = ?'; $args[] = $cat; }
    if ($zone === 'other') $sql .= " AND (zone = 'other' OR zone IS NULL)";
    elseif ($zone) { $sql .= ' AND zone = ?'; $args[] = $zone; }
    if ($onlyUser) { $sql .= ' AND (assigned_to = ? OR assigned_to IS NULL)'; $args[] = $onlyUser; }
    $sql .= " ORDER BY urgent DESC, CASE WHEN due_date IS NULL THEN 1 ELSE 0 END, due_date, title COLLATE NOCASE";
    $st = hs_db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/** Mark a chore urgent (or not): it moves to the top of the lists and the person is told. Returns the new state. */
function hs_chore_set_urgent(int $id, int $uid): ?bool {
    $c = hs_chore($id);
    if (!$c || !$c['active']) return null;
    $new = $c['urgent'] ? 0 : 1;
    hs_db()->prepare('UPDATE chores SET urgent = ? WHERE id = ?')->execute([$new, $id]);
    if ($new) {
        $me = hs_members()[$uid]['name'] ?? 'Someone';
        $to = $c['assigned_to'] !== null ? [(int)$c['assigned_to']] : array_keys(hs_members());
        hs_notify($to, 'todo', 'Urgent: ' . $c['title'], $me . ' marked it urgent.', 'chores.php?c=' . $c['category']);
    }
    return (bool)$new;
}

/** Ticks of the last 24 hours (shown as "Done", can be undone). */
function hs_chores_recent_done(?int $onlyUser = null, ?string $cat = null, ?string $zone = null): array {
    $sql = "SELECT l.id AS log_id, l.user_id, l.done_at, c.id, c.title, c.room, c.zone, c.category, c.repeat_type, c.repeat_every, c.due_date
            FROM chore_log l JOIN chores c ON c.id = l.chore_id
            WHERE l.done_at >= datetime('now', '-1 day')";
    $args = [];
    if ($cat) { $sql .= ' AND c.category = ?'; $args[] = $cat; }
    if ($zone === 'other') $sql .= " AND (c.zone = 'other' OR c.zone IS NULL)";
    elseif ($zone) { $sql .= ' AND c.zone = ?'; $args[] = $zone; }
    if ($onlyUser) { $sql .= ' AND l.user_id = ?'; $args[] = $onlyUser; }
    $sql .= ' ORDER BY l.id DESC LIMIT 30';
    $st = hs_db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function hs_avatar(?int $uid, string $size = ''): string {
    $m = $uid ? (hs_members()[$uid] ?? null) : null;
    if (!$m) return '<span class="avatar anyone ' . $size . '" title="Anyone">' . hs_icon('users', 16) . '</span>';
    $ini = mb_strtoupper(mb_substr($m['name'], 0, 1));
    return '<span class="avatar ' . $size . '" style="--c:' . e($m['color']) . '" title="' . e($m['name']) . '">' . e($ini) . '</span>';
}

/** One chore row with the big tick button. */
function hs_chore_row(array $c, bool $done = false, bool $showArea = false): string {
    $due = $c['due_date'] ?? null;
    $state = '';
    if (!$done && $due) {
        if ($due < hs_today()) $state = 'overdue';
        elseif ($due === hs_today()) $state = 'today';
    }
    $who = $done ? (int)$c['user_id'] : ($c['assigned_to'] !== null ? (int)$c['assigned_to'] : null);
    $meta = [];
    if ($showArea) $meta[] = hs_icon(HS_AREAS[hs_area($c['category'] ?? null)]['icon'], 14) . ' ' . e(HS_AREAS[hs_area($c['category'] ?? null)]['label']);
    $where = hs_zone_text($c['zone'] ?? null, $c['room'] ?? null);
    if ($where !== '') $meta[] = e($where);
    if ($done) {
        $meta[] = 'Done ' . hs_time_ago($c['done_at']) . ' by ' . e(hs_members()[$who]['name'] ?? '?');
    } else {
        if ($due) $meta[] = '<span class="due ' . $state . '">' . e(hs_due_label($due)) . '</span>';
        if ($c['repeat_type'] !== 'none') $meta[] = hs_icon('repeat', 14) . ' ' . e(hs_repeat_label($c['repeat_type'], (int)$c['repeat_every']));
        if (!empty($c['rotate'])) $meta[] = 'takes turns';
    }
    $tickAttr = $done
        ? 'data-undo="' . (int)$c['log_id'] . '" aria-label="Undo: ' . e($c['title']) . '"'
        : 'data-done="' . (int)$c['id'] . '" aria-label="Done: ' . e($c['title']) . '"';
    // Not mine yet: "I'll do it" takes it over (you can also just tick it — you get the credit)
    $urgent = !$done && !empty($c['urgent']);
    if ($urgent) array_unshift($meta, '<span class="badge urgent">Urgent</span>');
    if (!$done && !empty($c['whole']) && !empty($c['task'])) $meta[] = '<span class="badge whole">also ticks ' . (hs_task_children()[$c['task']] ?? 0) . ' room chores</span>';
    $urg = !$done ? '<button type="button" class="urg' . ($urgent ? ' on' : '') . '" data-curg="' . (int)$c['id'] . '" aria-pressed="' . ($urgent ? 'true' : 'false') . '" aria-label="' . ($urgent ? 'Not urgent: ' : 'Mark urgent: ') . e($c['title']) . '">' . hs_icon('alert', 20) . '<span>Urgent</span></button>' : '';
    $take = (!$done && $who !== hs_uid())
        ? '<button type="button" class="take" data-take="' . (int)$c['id'] . '" aria-label="I\'ll do ' . e($c['title']) . '">' . hs_icon('hand', 18) . '<span>I\'ll do it</span></button>'
        : '';
    return '<div class="tick-row' . ($done ? ' is-done' : '') . ($state ? ' ' . $state : '') . ($urgent ? ' urgent' : '') . '">'
        . '<button type="button" class="tick" ' . $tickAttr . '>' . hs_icon('check', 30) . '</button>'
        . '<a class="tick-body" href="chore_edit.php?id=' . (int)$c['id'] . '">'
        . '<span class="tick-title">' . e($c['title']) . '</span>'
        . '<span class="tick-meta">' . implode('<i>·</i>', $meta) . '</span>'
        . '</a>'
        . $urg . $take
        . hs_avatar($who)
        . '</div>';
}
