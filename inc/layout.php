<?php
/* HTML shell: head, sidebar, header, footer. */

function icon(string $name, int $size = 18): string
{
    $paths = [
        'grid'      => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
        'box'       => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'tool'      => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
        'clipboard' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M9 14l2 2 4-4"/>',
        'bell'      => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'sliders'   => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'users'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'search'    => '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'moon'      => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
        'sun'       => '<circle cx="12" cy="12" r="4"/><line x1="12" y1="2" x2="12" y2="4"/><line x1="12" y1="20" x2="12" y2="22"/><line x1="4.93" y1="4.93" x2="6.34" y2="6.34"/><line x1="17.66" y1="17.66" x2="19.07" y2="19.07"/><line x1="2" y1="12" x2="4" y2="12"/><line x1="20" y1="12" x2="22" y2="12"/><line x1="4.93" y1="19.07" x2="6.34" y2="17.66"/><line x1="17.66" y1="6.34" x2="19.07" y2="4.93"/>',
        'menu'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
    ];
    return '<svg class="ico ico-' . $name . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

function html_head(string $title, string $bodyClass = ''): void
{
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="color-scheme" content="light dark">'
       // Apply the saved (or system) theme before first paint to avoid a flash.
       . '<script>(function(){try{var t=localStorage.getItem("ap-theme");if(!t)t=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";document.documentElement.setAttribute("data-theme",t);if(localStorage.getItem("ap-eq-view")==="cards")document.documentElement.setAttribute("data-eq-view","cards")}catch(e){}})()</script>'
       . '<title>' . e($title) . ' — ' . e(APP_NAME) . '</title>'
       . '<link rel="icon" type="image/png" href="assets/assetpro-icon.png">'
       . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap">'
       . '<link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/modern.css?v=8"><link rel="stylesheet" href="assets/workflow.css"></head><body' . ($bodyClass ? ' class="' . e($bodyClass) . '"' : '') . '>';
}

function status_badge(string $status): string
{
    $map = [
        'En service' => 'ok', 'Terminée' => 'ok',
        'En maintenance' => 'warn', 'En cours' => 'warn',
        'Hors service' => 'danger', 'Manquant' => 'purple',
        'En attente' => 'muted', 'Archivé' => 'muted',
    ];
    return '<span class="badge b-' . ($map[$status] ?? 'muted') . '">' . e($status) . '</span>';
}

function page_start(string $title, string $active = ''): void
{
    $u = current_user();
    $nav = [
        ['dashboard',   'dashboard.php',   'Tableau de bord', 'grid'],
        ['equipment',   'equipment.php',   'Équipements',     'box'],
        ['maintenance', 'maintenance.php', 'Maintenance',     'tool'],
        ['requests', 'interventions.php', is_maintenance_manager() ? 'Gestion des DI' : (is_service_manager() ? 'Mes demandes d’intervention' : 'Demandes d’intervention'), 'clipboard'],
        ['workorders', 'work_orders.php', 'Bons de travail', 'tool'],
    ];
    if (!is_maintenance_manager()) $nav[] = ['stocktake', 'stocktake.php', 'Inventaire', 'clipboard'];
    $nav[] = ['reminders', 'reminders.php', 'Rappels', 'bell'];
    $adminNav = [
        ['settings', 'settings.php', 'Paramètres',   'sliders'],
        ['users',    'users.php',    'Utilisateurs', 'users'],
    ];

    html_head($title, $active === 'dashboard' ? 'dashboard-page' : '');
    echo '<div class="app"><aside class="sidebar" id="sidebar">'
       . '<a class="brand" href="dashboard.php"><img class="sidebar-logo" src="assets/assetpro-logo.png" alt="AssetPro"><small class="sidebar-logo-caption">Gestion du parc matériel</small></a>'
       . '<button type="button" class="side-search" data-palette><span>' . icon('search', 16) . 'Rechercher…</span><kbd>Ctrl K</kbd></button>'
       . '<nav class="nav">';

    $link = function (array $n) use ($active): string {
        $badge = '';
        if ($n[0] === 'reminders' && ($c = unread_notifications()) > 0) $badge = '<span class="count">' . ($c > 99 ? '99+' : $c) . '</span>';
        return '<a href="' . $n[1] . '"' . ($active === $n[0] ? ' class="active"' : '') . '>' . icon($n[3]) . '<span>' . e($n[2]) . '</span>' . $badge . '</a>';
    };
    foreach ($nav as $n) echo $link($n);
    if (is_admin()) {
        echo '<div class="nav-sep">Administration</div>';
        foreach ($adminNav as $n) echo $link($n);
    }

    echo '</nav><div class="userbox"><div class="avatar">' . e(mb_strtoupper(mb_substr($u['full_name'] ?? '?', 0, 1))) . '</div>'
       . '<div class="who"><b>' . e($u['full_name'] ?? '') . '</b><small>' . e(user_role_label(user_role())) . '</small></div>'
       . '<button class="icon-btn" type="button" data-theme-toggle title="Changer de thème" aria-label="Changer de thème">' . icon('moon') . icon('sun') . '</button>'
       . '<form method="post" action="logout.php">' . csrf_field() . '<button class="icon-btn" title="Déconnexion" type="submit">' . icon('logout') . '</button></form></div>'
       . '</aside><div class="scrim" id="scrim"></div>'
       . '<div class="main"><header class="mobilebar"><button class="icon-btn" id="menu-btn" type="button" aria-label="Menu" aria-expanded="false" aria-controls="sidebar">' . icon('menu', 22) . '</button><img class="mobile-logo" src="assets/assetpro-logo.png" alt="AssetPro">'
       . '<button class="icon-btn push" type="button" data-palette aria-label="Rechercher">' . icon('search', 20) . '</button>'
       . '<button class="icon-btn" type="button" data-theme-toggle aria-label="Changer de thème">' . icon('moon', 20) . icon('sun', 20) . '</button></header>'
       . '<main class="content"><div class="notification-toolbar">' . workflow_bell() . '</div>';

    // Flash messages are turned into toasts by app.js (the markup stays as a no-JS fallback).
    foreach (pull_flash() as $f) {
        echo '<div class="notice ' . e($f['type']) . '" data-flash>' . e($f['message']) . '</div>';
    }
    if (is_unassigned_manager()) {
        echo '<div class="notice warn"><b>Votre compte n’est rattaché à aucun service.</b> Vous ne verrez aucun équipement tant qu’un administrateur ne vous aura pas affecté un service.</div>';
    }
}

/** $scripts: extra script URLs loaded before app.js. $inline: raw JS appended last. */
function page_end(array $scripts = [], string $inline = ''): void
{
    echo '</main><footer class="foot">' . e(APP_NAME) . ' · Suivi du parc matériel</footer></div></div>';
    foreach ($scripts as $s) echo '<script src="' . e($s) . '"></script>';
    echo '<script src="assets/app.js"></script>';
    if ($inline !== '') echo '<script>' . $inline . '</script>';
    echo '</body></html>';
}

function page_header(string $eyebrow, string $title, string $sub = '', string $actionsHtml = ''): void
{
    echo '<div class="page-head"><div><p class="eyebrow">' . e($eyebrow) . '</p><h1>' . e($title) . '</h1>'
       . ($sub !== '' ? '<p class="sub">' . e($sub) . '</p>' : '') . '</div>'
       . ($actionsHtml !== '' ? '<div class="actions">' . $actionsHtml . '</div>' : '') . '</div>';
}

/** Small inline POST form with a confirmation prompt (delete / archive buttons…). */
function confirm_form(string $action, array $hidden, string $buttonHtml, string $confirm): string
{
    $h = '<form method="post" action="' . e($action) . '" data-confirm="' . e($confirm) . '" class="inline">' . csrf_field();
    foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . $buttonHtml . '</form>';
}

