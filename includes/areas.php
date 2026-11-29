<?php
// The three areas of the house: Home, Cooking, Car. Each has chores (repeating) and, for Home and Car, one-off to-dos.

const HS_AREAS = [
    'home'    => ['label' => 'Home',    'icon' => 'home',    'blurb' => 'Cleaning, fixing, tidying'],
    'cooking' => ['label' => 'Cooking', 'icon' => 'cooking', 'blurb' => 'Food, recipes, kitchen'],
    'car'     => ['label' => 'Car',     'icon' => 'car',     'blurb' => 'Care, checks, papers'],
];

function hs_area(?string $c, string $default = 'home'): string {
    return isset(HS_AREAS[(string)$c]) ? (string)$c : $default;
}

/** Tab strip at the top of every page inside an area. */
function hs_area_tabs(string $area, string $active): string {
    $tabs = ['chores' => ['Chores', 'chores', 'chores.php?c=' . $area]];
    if ($area !== 'cooking') $tabs['todos'] = ['To-do', 'todo', 'todos.php?c=' . $area];
    if ($area === 'cooking') {
        $shop = count(hs_shopping_list());
        $tabs = [
            'stock'   => ['Stock', 'food', 'food.php'],
            'list'    => ['Shopping' . ($shop ? ' <span class="nav-badge">' . $shop . '</span>' : ''), 'cart', 'food.php?view=list'],
            'recipes' => ['Recipes', 'recipes', 'recipes.php'],
            'chores'  => ['Chores', 'chores', 'chores.php?c=cooking'],
        ];
    }
    $h = '<div class="area-tabs" role="tablist">';
    foreach ($tabs as $k => [$label, $ico, $href]) {
        $h .= '<a href="' . $href . '" class="' . ($active === $k ? 'active' : '') . '">' . hs_icon($ico, 20) . '<span>' . $label . '</span></a>';
    }
    return $h . '</div>';
}

/**
 * Work per area for the badges: chores due (today or late), open to-dos, and "due" = what needs attention now
 * (due chores + urgent or late to-dos). Cooking also counts food that is running low.
 */
function hs_area_counts(): array {
    static $out = null;
    if ($out !== null) return $out;
    $today = hs_today();
    $out = [];
    foreach (array_keys(HS_AREAS) as $a) $out[$a] = ['chores' => 0, 'todos' => 0, 'due' => 0];
    foreach (hs_db()->query('SELECT category, due_date FROM chores WHERE active = 1') as $r) {
        if ($r['due_date'] === null || $r['due_date'] <= $today) { $out[hs_area($r['category'])]['chores']++; $out[hs_area($r['category'])]['due']++; }
    }
    foreach (hs_db()->query('SELECT category, urgent, due_date FROM todos WHERE done_at IS NULL') as $r) {
        $a = hs_area($r['category']);
        $out[$a]['todos']++;
        if ($r['urgent'] || ($r['due_date'] !== null && $r['due_date'] <= $today)) $out[$a]['due']++;
    }
    $out['cooking']['due'] += (int)hs_db()->query('SELECT COUNT(*) FROM items WHERE qty <= min_qty OR on_list = 1')->fetchColumn();
    return $out;
}

/** Ready-made chores you can add with one tap: [title, room, repeat_type, repeat_every] */
const HS_PRESETS = [
    'home' => [
        ['Vacuum the floors',      'Whole house', 'weeks', 1],
        ['Clean the bathroom',     'Bathroom',    'weeks', 1],
        ['Take out the bins',      'Kitchen',     'weeks', 1],
        ['Change the bed sheets',  'Bedroom',     'weeks', 2],
        ['Do the laundry',         'Laundry',     'weeks', 1],
        ['Water the plants',       'Living room', 'weeks', 1],
        ['Clean the windows',      'Whole house', 'months', 2],
        ['Tidy the cellar',        'Cellar',      'months', 3],
    ],
    'cooking' => [
        ['Empty the dishwasher',   'Kitchen', 'days', 1],
        ['Wipe the kitchen counters', 'Kitchen', 'days', 1],
        ['Clean the fridge',       'Kitchen', 'months', 1],
        ['Clean the oven',         'Kitchen', 'months', 2],
        ['Descale the kettle and coffee machine', 'Kitchen', 'months', 2],
        ['Check best-before dates', 'Kitchen', 'weeks', 1],
    ],
    'car' => [
        ['Check tyre pressure',        'Car', 'months', 1],
        ['Wash the car',               'Car', 'weeks', 2],
        ['Vacuum the car inside',      'Car', 'months', 1],
        ['Check oil level',            'Car', 'months', 1],
        ['Top up washer fluid',        'Car', 'months', 2],
        ['Check lights and wipers',    'Car', 'months', 3],
        ['Service (oil + filters)',    'Car', 'months', 12],
    ],
];

/** Common place names for the "Place" field. */
const HS_PLACES = [
    'home'    => ['Living room', 'Kitchen', 'Bathroom', 'Bedroom', 'Kids room', 'Hallway', 'Cellar', 'Attic', 'Garden', 'Balcony', 'Garage'],
    'cooking' => ['Kitchen', 'Pantry', 'Fridge'],
    'car'     => ['Car', 'Garage'],
];

/** Easter Sunday of a year (Gregorian calendar). */
function hs_easter(int $y): DateTimeImmutable {
    $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100;
    $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31);
    $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $month, $day));
}

/** Summer tyres: reminder two weeks before Easter, the next one after $after. */
function hs_next_easter_reminder(?DateTimeImmutable $after = null): string {
    $after = $after ?? new DateTimeImmutable(hs_today());
    for ($y = (int)$after->format('Y'); $y < (int)$after->format('Y') + 3; $y++) {
        $d = hs_easter($y)->modify('-14 days');
        if ($d > $after) return $d->format('Y-m-d');
    }
    return $after->modify('+1 year')->format('Y-m-d');
}

/** Winter tyres: reminder on 1 October, the next one after $after. */
function hs_next_october(?DateTimeImmutable $after = null): string {
    $after = $after ?? new DateTimeImmutable(hs_today());
    $y = (int)$after->format('Y');
    $d = new DateTimeImmutable("$y-10-01");
    return ($d > $after ? $d : new DateTimeImmutable(($y + 1) . '-10-01'))->format('Y-m-d');
}

/**
 * Car papers and tyres with their own reminder dates.
 * 'ask' = the person enters a date (reminder = that date minus 'lead' days); the others are set automatically.
 */
const HS_CAR_DATED = [
    'tuv' => [
        'title' => 'TÜV / HU inspection', 'ask' => 'The TÜV sticker runs out on', 'lead' => 28, 'unit' => 'months', 'every' => 24, 'default' => null,
        'note' => 'Reminder 4 weeks before the TÜV (HU) runs out, so there is time to book an appointment. Repeats every 2 years.',
    ],
    'tax' => [
        'title' => 'Car tax (Kfz-Steuer)', 'ask' => 'Next payment date', 'lead' => 14, 'unit' => 'months', 'every' => 12, 'default' => null,
        'note' => 'Reminder 2 weeks before the car tax is collected. Check the account has enough money.',
    ],
    'insurance' => [
        'title' => 'Car insurance: compare and cancel', 'ask' => 'Cancellation deadline (usually 30 November)', 'lead' => 30, 'unit' => 'months', 'every' => 12, 'default' => 'nov30',
        'note' => 'Reminder 30 days before the cancellation deadline. Compare prices and switch if it is cheaper. Check the date in your policy.',
    ],
];