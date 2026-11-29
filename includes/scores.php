<?php
// Monthly scores: who ticked off the most chores and to-dos. The podium shows the top three.
// On the 1st of the month the winner of the month before gets the award and the monthly prize.

/** Ideas for the monthly prize (tap to use). */
const HS_REWARD_IDEAS = [
    'Picks the Friday dinner',
    'A week without dishes',
    'Chooses the movie night',
    'Breakfast in bed',
    'Skips the bins for a month',
    'Gets 10 € from the house kitty',
    'Chooses the weekend trip',
    'Dessert of their choice',
];

function hs_reward(): string {
    return trim((string)hs_setting('reward', ''));
}

/** First and last moment of a month (local time) as database timestamps (UTC). */
function hs_month_bounds(string $ym): array {
    $tz = new DateTimeZone(date_default_timezone_get());
    $start = new DateTimeImmutable($ym . '-01 00:00:00', $tz);
    $end = $start->modify('+1 month');
    $utc = new DateTimeZone('UTC');
    return [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s')];
}

function hs_month_name(string $ym): string {
    return (new DateTimeImmutable($ym . '-01'))->format('F Y');
}

/** [user_id => chores + to-dos done] for everyone in the house, most first. */
function hs_month_counts(string $ym): array {
    [$a, $b] = hs_month_bounds($ym);
    $counts = array_fill_keys(array_keys(hs_members()), 0);
    $db = hs_db();
    foreach ([
        'SELECT user_id AS uid, COUNT(*) n FROM chore_log WHERE done_at >= ? AND done_at < ? AND via IS NULL GROUP BY user_id',
        'SELECT done_by AS uid, COUNT(*) n FROM todos WHERE done_at >= ? AND done_at < ? AND done_by IS NOT NULL GROUP BY done_by',
    ] as $sql) {
        $st = $db->prepare($sql);
        $st->execute([$a, $b]);
        foreach ($st->fetchAll() as $r) if (isset($counts[(int)$r['uid']])) $counts[(int)$r['uid']] += (int)$r['n'];
    }
    arsort($counts);
    return $counts;
}

/** [user_id => number of awards]. */
function hs_award_totals(): array {
    $t = [];
    foreach (hs_db()->query('SELECT user_id, COUNT(*) n FROM awards GROUP BY user_id ORDER BY n DESC') as $r) $t[(int)$r['user_id']] = (int)$r['n'];
    return $t;
}

/** Past winners, newest first: [['month' => 'YYYY-MM', 'users' => [id => chores]], …] */
function hs_award_history(int $limit = 12): array {
    $out = [];
    foreach (hs_db()->query('SELECT month, user_id, chores FROM awards ORDER BY month DESC, user_id') as $r) {
        $out[$r['month']]['month'] = $r['month'];
        $out[$r['month']]['users'][(int)$r['user_id']] = (int)$r['chores'];
    }
    return array_slice(array_values($out), 0, $limit);
}

/** Hand out last month's award once (called by the reminder check / cron). Returns the month awarded or ''. */
function hs_award_check(): string {
    $prev = (new DateTimeImmutable('first day of last month'))->format('Y-m');
    if ((string)hs_setting('awarded_month', '') >= $prev) return '';
    hs_set_setting('awarded_month', $prev);
    $counts = hs_month_counts($prev);
    $best = $counts ? max($counts) : 0;
    if ($best < 1) return '';
    $winners = array_keys(array_filter($counts, fn($n) => $n === $best));
    $ins = hs_db()->prepare('INSERT OR IGNORE INTO awards (month, user_id, chores) VALUES (?,?,?)');
    foreach ($winners as $w) $ins->execute([$prev, $w, $best]);

    $names = array_map(fn($w) => hs_members()[$w]['name'] ?? '?', $winners);
    $title = '🏆 ' . (new DateTimeImmutable($prev . '-01'))->format('F') . ' champion: ' . implode(' & ', $names) . " ($best done)";
    $board = [];
    foreach ($counts as $uid => $n) $board[] = (hs_members()[$uid]['name'] ?? '?') . ' ' . $n;
    $prize = hs_reward();
    hs_notify_everyone('summary', $title,
        ($prize !== '' ? '🎁 Prize: ' . $prize . '. ' : '') . 'Scores: ' . implode(' · ', $board) . '. A new month starts now — good luck!',
        'scores.php?m=' . $prev, false);
    return $prev;
}

/**
 * The podium: 2nd | 1st | 3rd, with steps that rise and the prize underneath.
 * $counts = hs_month_counts(...) (sorted, most first).
 */
function hs_podium(array $counts, bool $live = true): string {
    $ids = array_keys($counts);
    $top = array_slice($ids, 0, 3);
    if (!$top) return '';
    // Ranks with ties: 5, 5, 3 → 1, 1, 3
    $rank = [];
    $prev = null; $r = 0; $i = 0;
    foreach ($top as $uid) {
        $i++;
        if ($counts[$uid] !== $prev) { $r = $i; $prev = $counts[$uid]; }
        $rank[$uid] = $r;
    }
    $any = max($counts) > 0;
    // Display order: second place on the left, winner in the middle, third on the right
    $order = count($top) === 1 ? [$top[0]] : (count($top) === 2 ? [$top[1], $top[0]] : [$top[1], $top[0], $top[2]]);
    $h = '<div class="podium' . ($any ? '' : ' empty-pod') . '">';
    foreach ($order as $uid) {
        $m = hs_members()[$uid] ?? null;
        if (!$m) continue;
        $rk = $rank[$uid];
        $win = $any && $rk === 1;
        $h .= '<div class="pod r' . min($rk, 3) . ($win ? ' win' : '') . '" style="--c:' . e($m['color']) . '">'
            . '<div class="pod-who">'
            . ($win ? '<span class="crown">' . hs_icon('crown', 30) . '</span>' : '')
            . hs_avatar($uid, 'xl')
            . '<b>' . e($m['name']) . '</b></div>'
            . '<div class="pod-step"><span class="pod-rank">' . $rk . '</span>'
            . '<span class="pod-n">' . (int)$counts[$uid] . '</span><small>done</small></div>'
            . '</div>';
    }
    $h .= '</div>';
    $prize = hs_reward();
    if ($prize !== '') {
        $h .= '<div class="prize">' . hs_icon('gift', 24) . '<span><small>' . ($live ? 'Prize for the winner' : 'The prize was') . '</small><b>' . e($prize) . '</b></span></div>';
    } elseif ($live && hs_is_admin()) {
        $h .= '<a class="prize ghost" href="settings.php#prize">' . hs_icon('gift', 24) . '<span><b>Set a prize for the winner</b></span></a>';
    }
    return $h;
}
