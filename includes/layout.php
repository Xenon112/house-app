<?php
// Page frame: sidebar on wide screens (tablet landscape, computer), big bottom tab bar on phones / tablet portrait.

const HS_BUILD = '20261129g';

function hs_head(string $title): void {
    $app = e(hs_config()['app_name'] ?? 'Our House');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
    echo '<meta name="csrf-token" content="' . e(hs_csrf_token()) . '">';
    echo '<title>' . e($title) . ' · ' . $app . '</title>';
    echo '<link rel="icon" type="image/svg+xml" href="assets/icons/favicon.svg">';
    echo '<link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">';
    echo '<link rel="manifest" href="manifest.webmanifest">';
    echo '<meta name="theme-color" content="#8a4b2f">';
    echo '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">';
    echo '<meta name="apple-mobile-web-app-title" content="' . $app . '">';
    // Theme before paint (Auto / Light / Dark), same as the dashboard
    echo '<script>try{var t=localStorage.getItem("hs-theme");if(t==="light"||t==="dark")document.documentElement.dataset.theme=t}catch(e){}</script>';
    echo '<link rel="stylesheet" href="assets/css/fonts.css">';
    echo '<link rel="stylesheet" href="assets/css/app.css?v=' . HS_BUILD . '">';
    echo '<link rel="stylesheet" href="assets/css/areas.css?v=' . HS_BUILD . '">';
    echo '</head>';
}

function hs_header(string $title, string $active = '', array $opts = []): void {
    $u = hs_user();
    // Backup for the scheduled task: chore reminders also go out when someone opens the app
    try { hs_run_due_checks(); } catch (Throwable $e) {}
    hs_head($title);
    $app = e(hs_config()['app_name'] ?? 'Our House');
    $unread = $u ? hs_unread_count((int)$u['id']) : 0;
    $GLOBALS['hs_active'] = $active;
    $due = $u ? hs_area_counts() : [];
    $nav = [
        'today'   => ['Today',   'index.php',            'today'],
        'home'    => ['Home',    'chores.php?c=home',    'home'],
        'cooking' => ['Cooking', 'food.php',             'cooking'],
        'car'     => ['Car',     'chores.php?c=car',     'car'],
        'scores'  => ['Scores',  'scores.php',           'trophy'],
        'alerts'  => ['Alerts',  'alerts.php',           'bell'],
    ];
    echo '<body class="has-nav">';
    echo '<div class="shell"><aside class="sidebar">';
    echo '<a class="brand" href="index.php"><img src="assets/icons/logo.svg" width="40" height="40" alt=""><span>' . $app . '</span></a>';
    echo '<nav class="nav">';
    foreach ($nav as $k => [$label, $href, $ico]) {
        $n = $k === 'alerts' ? $unread : (int)($due[$k]['due'] ?? 0);
        $badge = $n ? '<span class="nav-badge">' . $n . '</span>' : '';
        echo '<a href="' . $href . '" class="' . ($active === $k ? 'active' : '') . '"><span class="nav-ico">' . hs_icon($ico, 22) . '</span><span class="nav-label">' . $label . '</span>' . $badge . '</a>';
    }
    echo '</nav>';
    echo '<div class="sidebar-foot">';
    if ($u) echo '<div class="who">' . hs_avatar((int)$u['id']) . '<span>' . e($u['name']) . '</span></div>';
    echo '<div class="foot-row">';
    echo '<a class="foot-btn' . ($active === 'settings' ? ' active' : '') . '" href="settings.php" title="Settings">' . hs_icon('settings', 20) . '</a>';
    echo '<button type="button" class="foot-btn" data-theme-toggle title="Light / dark">' . hs_icon('moon', 20) . '</button>';
    echo '<a class="foot-btn" href="logout.php" title="Log out">' . hs_icon('logout', 20) . '</a>';
    echo '</div></div></aside>';

    echo '<main class="main">';
    echo '<header class="top">';
    if (!empty($opts['back'])) echo '<a class="back-btn" href="' . e($opts['back']) . '" aria-label="Back">' . hs_icon('back', 26) . '</a>';
    echo '<h1>' . e($title) . '</h1>';
    if (!empty($opts['actions'])) echo '<div class="top-actions">' . $opts['actions'] . '</div>';
    echo '<a class="top-settings" href="settings.php" aria-label="Settings">' . hs_icon('settings', 24) . '</a>';
    echo '</header><div class="content">';
    if ($f = hs_flash()) echo '<div class="flash ' . e($f['type']) . '">' . e($f['msg']) . '</div>';
}

function hs_footer(): void {
    $u = hs_user();
    $unread = $u ? hs_unread_count((int)$u['id']) : 0;
    $active = (string)($GLOBALS['hs_active'] ?? '');
    $due = $u ? hs_area_counts() : [];
    $tabs = [
        ['index.php',         'Today',   'today',   'today'],
        ['chores.php?c=home', 'Home',    'home',    'home'],
        ['food.php',          'Cooking', 'cooking', 'cooking'],
        ['chores.php?c=car',  'Car',     'car',     'car'],
        ['alerts.php',        'Alerts',  'bell',    'alerts'],
    ];
    echo '</div></main></div>';
    echo '<nav class="tabbar">';
    foreach ($tabs as [$href, $label, $ico, $key]) {
        $n = $key === 'alerts' ? $unread : (int)($due[$key]['due'] ?? 0);
        $b = $n ? '<span class="nav-badge">' . $n . '</span>' : '';
        echo '<a href="' . $href . '" class="' . ($active === $key ? 'active' : '') . '">' . hs_icon($ico, 26) . '<span>' . $label . '</span>' . $b . '</a>';
    }
    echo '</nav>';
    echo '<div class="toast" id="toast" role="status" aria-live="polite"></div>';
    echo '<script src="assets/js/app.js?v=' . HS_BUILD . '"></script>';
    echo '</body></html>';
}

/** Big touch-friendly choice chips (radio buttons that look like buttons). */
function hs_chips(string $name, array $options, $selected): string {
    $h = '<div class="chips">';
    foreach ($options as $val => $label) {
        $id = 'c_' . $name . '_' . preg_replace('/\W/', '_', (string)$val);
        $h .= '<input type="radio" name="' . e($name) . '" id="' . e($id) . '" value="' . e($val) . '"' . ((string)$val === (string)$selected ? ' checked' : '') . '>'
            . '<label for="' . e($id) . '">' . $label . '</label>';
    }
    return $h . '</div>';
}
