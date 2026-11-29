<?php
// Home is split into parts of the house: Kitchen, 1st Floor, 2nd Floor (and "Other" for hallway, cellar, garden…).
// Every chore and to-do in Home belongs to one part and, inside it, to a room.

const HS_ZONES = [
    'kitchen' => ['label' => 'Kitchen',   'rooms' => ['Kitchen']],
    'floor1'  => ['label' => '1st Floor', 'rooms' => ["Xheni's room", 'Bathroom', 'Living room']],
    'floor2'  => ['label' => '2nd Floor', 'rooms' => ["Yara's room", 'Bathroom', 'Bedroom']],
    'house'   => ['label' => 'Whole house', 'rooms' => ['Whole house']],
    'other'   => ['label' => 'Other',     'rooms' => ['Hallway & stairs', 'Cellar', 'Laundry', 'Garden', 'Garage']],
];

function hs_zone($z): ?string {
    return isset(HS_ZONES[(string)$z]) ? (string)$z : null;
}

/** "1st Floor · Bathroom" for a chore or to-do row. */
function hs_zone_text(?string $zone, ?string $room): string {
    $parts = [];
    if (hs_zone($zone)) $parts[] = HS_ZONES[$zone]['label'];
    if ($room !== null && $room !== '' && !(hs_zone($zone) && mb_strtolower($room) === mb_strtolower(HS_ZONES[$zone]['label']))) $parts[] = $room;
    return implode(' · ', $parts);
}

/** Open chores and to-dos per part of the house (for the filter chips). */
function hs_zone_counts(): array {
    $out = array_fill_keys(array_keys(HS_ZONES), 0);
    foreach (hs_db()->query("SELECT zone FROM chores WHERE active = 1 AND category = 'home'") as $r) $out[hs_zone($r['zone']) ?? 'other']++;
    return $out;
}

/**
 * Jobs that exist per room AND for the whole house. A "whole house" chore with the same job also ticks every room chore of that job.
 */
const HS_TASKS = [
    'vacuum'  => 'Vacuum',
    'mop'     => 'Mop',
    'dust'    => 'Dust',
    'windows' => 'Windows',
    'bins'    => 'Bins',
    'sheets'  => 'Bed sheets',
    'tidy'    => 'Tidy up',
];

/** Room chore titles that belong to a job (used for the usual-chores list and for chores added before this existed). */
const HS_TASK_TITLES = [
    'vacuum'  => ['Vacuum the room', 'Vacuum the floor', 'Vacuum the stairs'],
    'mop'     => ['Mop the floor', 'Sweep and mop the floor', 'Mop the hallway'],
    'dust'    => ['Dust the surfaces'],
    'windows' => ['Clean the window', 'Clean the windows', 'Clean the kitchen windows'],
    'bins'    => ['Empty the bin', 'Take out the bins'],
    'sheets'  => ['Change the bed sheets'],
    'tidy'    => ['Tidy the room', 'Tidy up', 'Tidy the shoes and coats'],
];

function hs_task_of_title(string $title): ?string {
    foreach (HS_TASK_TITLES as $task => $titles) if (in_array($title, $titles, true)) return $task;
    return null;
}

/** [task => number of room chores] a whole-house chore of that job would tick. */
function hs_task_children(): array {
    static $n = null;
    if ($n === null) {
        $n = [];
        foreach (hs_db()->query("SELECT task, COUNT(*) c FROM chores WHERE active = 1 AND category = 'home' AND whole = 0 AND task IS NOT NULL GROUP BY task") as $r) $n[$r['task']] = (int)$r['c'];
    }
    return $n;
}

/**
 * The usual chores per room. Nothing is added until a person ticks it.
 * Each group: zone, room, owner (first name of the person whose room it is, they get the chores), items [title, repeat unit, every].
 */
const HS_HOME_PRESETS = [
    ['zone' => 'kitchen', 'room' => 'Kitchen', 'owner' => null, 'items' => [
        ['Sweep and mop the floor',        'weeks', 1],
        ['Clean the sink and tap',         'weeks', 1],
        ['Wipe the stove top',             'weeks', 1],
        ['Take out the bins',              'weeks', 1],
        ['Take out paper and glass',       'weeks', 2],
        ['Wipe the cabinet fronts',        'months', 1],
        ['Clean the microwave',            'weeks', 2],
        ['Clean the extractor hood filter', 'months', 3],
        ['Clean the kitchen windows',      'months', 2],
    ]],
    ['zone' => 'floor1', 'room' => "Xheni's room", 'owner' => 'Xheni', 'items' => [
        ['Make the bed',                   'days', 1],
        ['Tidy the room',                  'weeks', 1],
        ['Vacuum the room',                'weeks', 1],
        ['Dust the surfaces',              'weeks', 1],
        ['Change the bed sheets',          'weeks', 2],
        ['Empty the bin',                  'weeks', 1],
        ['Put the laundry away',           'weeks', 1],
        ['Clean the window',               'months', 2],
    ]],
    ['zone' => 'floor1', 'room' => 'Bathroom', 'owner' => null, 'items' => [
        ['Clean the toilet',               'weeks', 1],
        ['Clean the shower or bath',       'weeks', 1],
        ['Clean the sink and mirror',      'weeks', 1],
        ['Mop the floor',                  'weeks', 1],
        ['Change the towels',              'weeks', 1],
        ['Empty the bin',                  'weeks', 1],
        ['Clean the drains',               'months', 1],
        ['Descale the shower head',        'months', 3],
    ]],
    ['zone' => 'floor1', 'room' => 'Living room', 'owner' => null, 'items' => [
        ['Tidy up',                        'days', 1],
        ['Vacuum the floor',               'weeks', 1],
        ['Dust the surfaces',              'weeks', 1],
        ['Water the plants',               'weeks', 1],
        ['Vacuum the sofa',                'months', 1],
        ['Wash the cushion covers and throws', 'months', 2],
        ['Clean the windows',              'months', 2],
    ]],
    ['zone' => 'floor2', 'room' => "Yara's room", 'owner' => 'Yara', 'items' => [
        ['Make the bed',                   'days', 1],
        ['Tidy the room',                  'weeks', 1],
        ['Vacuum the room',                'weeks', 1],
        ['Dust the surfaces',              'weeks', 1],
        ['Change the bed sheets',          'weeks', 2],
        ['Empty the bin',                  'weeks', 1],
        ['Put the laundry away',           'weeks', 1],
        ['Clean the window',               'months', 2],
    ]],
    ['zone' => 'floor2', 'room' => 'Bathroom', 'owner' => null, 'items' => [
        ['Clean the toilet',               'weeks', 1],
        ['Clean the shower or bath',       'weeks', 1],
        ['Clean the sink and mirror',      'weeks', 1],
        ['Mop the floor',                  'weeks', 1],
        ['Change the towels',              'weeks', 1],
        ['Empty the bin',                  'weeks', 1],
        ['Clean the drains',               'months', 1],
        ['Descale the shower head',        'months', 3],
    ]],
    ['zone' => 'floor2', 'room' => 'Bedroom', 'owner' => null, 'items' => [
        ['Air the room and make the bed',  'days', 1],
        ['Change the bed sheets',          'weeks', 2],
        ['Vacuum the floor',               'weeks', 1],
        ['Dust the surfaces',              'weeks', 1],
        ['Turn the mattress',              'months', 3],
        ['Wash the duvet and pillows',     'months', 6],
        ['Tidy the wardrobe',              'months', 3],
        ['Clean the windows',              'months', 2],
    ]],
    ['zone' => 'house', 'room' => 'Whole house', 'owner' => null, 'whole' => true, 'items' => [
        ['Vacuum the whole house',         'weeks', 1, 'vacuum'],
        ['Mop the whole house',            'weeks', 1, 'mop'],
        ['Dust the whole house',           'weeks', 1, 'dust'],
        ['Empty all the bins',             'weeks', 1, 'bins'],
        ['Change all the bed sheets',      'weeks', 2, 'sheets'],
        ['Tidy up the whole house',        'weeks', 1, 'tidy'],
        ['Clean all the windows',          'months', 2, 'windows'],
    ]],
    ['zone' => 'other', 'room' => 'Hallway & stairs', 'owner' => null, 'items' => [
        ['Vacuum the stairs',              'weeks', 1],
        ['Mop the hallway',                'weeks', 2],
        ['Tidy the shoes and coats',       'weeks', 1],
    ]],
    ['zone' => 'other', 'room' => 'Laundry', 'owner' => null, 'items' => [
        ['Do the laundry',                 'weeks', 1],
        ['Clean the washing machine',      'months', 3],
        ['Clean the dryer filter',         'weeks', 2],
    ]],
    ['zone' => 'other', 'room' => 'Cellar', 'owner' => null, 'items' => [
        ['Tidy the cellar',                'months', 3],
    ]],
    ['zone' => 'other', 'room' => 'Garden', 'owner' => null, 'items' => [
        ['Water the garden and balcony plants', 'weeks', 1],
        ['Sweep the terrace',              'months', 1],
    ]],
];

/** All home presets in one list: index → [zone, room, owner, title, unit, every, task, whole]. The index is what the form posts. */
function hs_home_preset_flat(): array {
    static $flat = null;
    if ($flat === null) {
        $flat = [];
        foreach (HS_HOME_PRESETS as $g) foreach ($g['items'] as $it) {
            $whole = !empty($g['whole']);
            $task = $it[3] ?? hs_task_of_title($it[0]);
            $flat[] = [$g['zone'], $g['room'], $g['owner'], $it[0], $it[1], $it[2], $task, $whole];
        }
    }
    return $flat;
}

/** Household member whose first name starts with this (for "Xheni's room"). */
function hs_member_by_first_name(?string $first): ?int {
    if (!$first) return null;
    foreach (hs_members() as $id => $m) {
        if (mb_stripos(trim($m['name']), $first) === 0) return (int)$id;
    }
    return null;
}
