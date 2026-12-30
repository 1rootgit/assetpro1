<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

[$scope, $params] = scope_sql('e');
$isManager = is_service_manager();
$svcName   = (string)(current_user()['service_name'] ?? '');
$pdo = db();

/* ---------- KPIs + status breakdown (one query) ---------- */
$st = $pdo->prepare("SELECT e.status, COUNT(*) c FROM equipment e WHERE e.status <> 'Archivé' $scope GROUP BY e.status");
$st->execute($params);
$statusCounts = array_fill_keys(EQUIPMENT_STATUSES, 0);
foreach ($st->fetchAll() as $r) $statusCounts[$r['status']] = (int)$r['c'];
$total = array_sum($statusCounts);

/* ---------- Maintenance: total cost, 6-month trend, by type ---------- */
$st = $pdo->prepare("SELECT DATE_FORMAT(m.intervention_date,'%Y-%m') ym, SUM(m.cost) total
    FROM maintenance m JOIN equipment e ON e.id=m.equipment_id
    WHERE e.status <> 'Archivé' $scope GROUP BY ym");
$st->execute($params);
$byMonth = [];
$totalCost = 0.0;
foreach ($st->fetchAll() as $r) { $byMonth[$r['ym']] = (float)$r['total']; $totalCost += (float)$r['total']; }

$monthShort = ['01'=>'Jan','02'=>'Fév','03'=>'Mar','04'=>'Avr','05'=>'Mai','06'=>'Juin','07'=>'Juil','08'=>'Août','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Déc'];
$trendLabels = $trendData = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("first day of -$i month");
    $trendLabels[] = $monthShort[date('m', $ts)] . ' ' . date('y', $ts);
    $trendData[]   = $byMonth[date('Y-m', $ts)] ?? 0;
}

$st = $pdo->prepare("SELECT m.intervention_type t, COUNT(*) c FROM maintenance m JOIN equipment e ON e.id=m.equipment_id
    WHERE e.status <> 'Archivé' $scope GROUP BY m.intervention_type");
$st->execute($params);
$typeCounts = array_fill_keys(MAINT_TYPES, 0);
foreach ($st->fetchAll() as $r) $typeCounts[$r['t']] = (int)$r['c'];

/* ---------- By service (admin) / by category (service manager: one service = one bar, so group by category) ---------- */
if ($isManager) {
    $serviceChartTitle = 'Équipements par catégorie';
    $st = $pdo->prepare("SELECT COALESCE(cat.name,'Sans catégorie') label, COUNT(e.id) c FROM equipment e
        LEFT JOIN categories cat ON cat.id=e.category_id WHERE e.status <> 'Archivé' $scope GROUP BY cat.id, cat.name ORDER BY c DESC, label");
} else {
    $serviceChartTitle = 'Équipements par service';
    $st = $pdo->prepare("SELECT COALESCE(s.name,'Non affecté') label, COUNT(e.id) c FROM equipment e
        LEFT JOIN services s ON s.id=e.service_id WHERE e.status <> 'Archivé' $scope GROUP BY s.id, s.name ORDER BY c DESC, label");
}
$st->execute($params);
$serviceRows = $st->fetchAll();

/* ---------- Recent equipment ---------- */
$st = $pdo->prepare("SELECT e.id,e.asset_code,e.name,e.status,e.location,s.name service_name
    FROM equipment e LEFT JOIN services s ON s.id=e.service_id
    WHERE e.status <> 'Archivé' $scope ORDER BY e.updated_at DESC LIMIT 8");
$st->execute($params);
$recent = $st->fetchAll();

function stat_card(string $label, $value, string $sub, string $tone = '', string $href = ''): string
{
    $tag = $href ? 'a href="' . e($href) . '"' : 'div';
    $end = $href ? 'a' : 'div';
    return "<$tag class=\"stat" . ($tone ? " tone-$tone" : '') . '"><span><i class="kpi-icon">' . icon(str_contains($label, 'maintenance') ? 'tool' : (str_contains($label, 'manquants') ? 'bell' : 'box'), 20) . '</i>' . e($label) . '</span><strong>' . $value . '</strong><small>' . e($sub) . "</small></$end>";
}

$dashAlerts = get_alerts();
$inService  = (int)$statusCounts['En service'];
$health     = $total > 0 ? (int)round($inService / $total * 100) : 0;
$healthTone = $health >= 85 ? 'ok' : ($health >= 60 ? 'warn' : 'danger');
$hour = (int)date('G');
$hello = $hour < 12 ? 'Bonjour' : ($hour < 18 ? 'Bon après-midi' : 'Bonsoir');
$weekdays = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$todayLabel = ucfirst($weekdays[(int)date('w')]) . ' ' . date('j') . ' ' . $months[(int)date('n') - 1];

page_start('Tableau de bord', 'dashboard');
echo '<link rel="stylesheet" href="assets/dashboard-theme.css?v=6">';

$first = explode(' ', trim((string)(current_user()['full_name'] ?? '')))[0];
page_header($isManager ? 'Service ' . ($svcName !== '' ? $svcName : '—') : 'Vue d’ensemble', 'Tableau de bord',
    ($first !== '' ? $hello . ' ' . $first . ' — ' : $hello . ' — ')
      . ($isManager ? 'voici l’état du parc de votre service.' : 'voici l’état du parc de tous les services.'),
    '<a class="btn primary" href="equipment_form.php">+ Ajouter un équipement</a>');

echo '<p class="dash-when"><time data-clock>--:--</time><span>' . e($todayLabel) . '</span></p>';

echo '<section class="stats">'
   . stat_card('Équipements du parc', $total, 'Ouvrir le registre', '', 'equipment.php')
   . stat_card('En maintenance', $statusCounts['En maintenance'], 'Voir les fiches concernées', 'warn', 'equipment.php?status=' . rawurlencode('En maintenance'))
   . stat_card('Équipements manquants', $statusCounts['Manquant'], 'À vérifier à l’inventaire', 'danger', 'equipment.php?status=' . rawurlencode('Manquant'))
   . stat_card('Coût cumulé des interventions', money($totalCost), 'Historique enregistré', '', 'maintenance.php')
   . '</section>';

$bars = [
    ['En service', $statusCounts['En service'], 'var(--ok)', 'En service'],
    ['En maintenance', $statusCounts['En maintenance'], 'var(--warn)', 'En maintenance'],
    ['Hors service', $statusCounts['Hors service'], 'var(--danger)', 'Hors service'],
    ['Manquant', $statusCounts['Manquant'], 'var(--purple)', 'Manquant'],
];
echo '<section class="dash-split"><div class="dash-left">';
echo '<div class="panel health-panel"><h2>Santé du parc</h2>';
if ($total === 0) {
    echo '<p class="sub">Aucun équipement actif. Le premier ajout lance le suivi.</p>'
       . '<a class="btn primary" href="equipment_form.php">Ajouter un équipement</a>';
} else {
    echo '<div class="health"><div class="health-ring tone-' . $healthTone . '" style="--p:' . $health . '"><div class="health-core"><strong>' . $health . '%</strong><span>en service</span></div></div>'
       . '<div><p class="sub">' . ($health >= 85
            ? 'La majorité du parc est disponible.'
            : ($health >= 60 ? 'Une part notable du parc n’est pas disponible.' : 'Beaucoup d’équipements sont indisponibles.'))
       . '</p><div class="health-bars">';
    foreach ($bars as [$label, $count, $color, $status]) {
        $w = $total > 0 ? round($count / $total * 100) : 0;
        echo '<a class="hbar" href="equipment.php?status=' . rawurlencode($status) . '"><span>' . e($label) . '</span>'
           . '<i><b style="--w:' . $w . '%;--c:' . $color . '"></b></i><em>' . (int)$count . '</em></a>';
    }
    echo '</div></div></div>';
}
echo '</div>';

$st = $pdo->prepare("SELECT m.id,m.intervention_date,m.intervention_type,m.status,e.name,e.id equipment_id
    FROM maintenance m JOIN equipment e ON e.id=m.equipment_id
    WHERE e.status <> 'Archivé' $scope ORDER BY m.intervention_date DESC,m.id DESC LIMIT 4");
$st->execute($params);
$latest = $st->fetchAll();
echo '<section class="panel latest-maint"><div class="panel-head"><h2>Dernières interventions</h2><a class="link" href="maintenance.php">Voir tout →</a></div>';
if (!$latest) echo '<p class="empty">Aucune intervention enregistrée.</p>';
foreach ($latest as $m) {
    echo '<div class="latest-row"><span>' . e(fr_date($m['intervention_date'])) . '</span><a href="equipment_view.php?id=' . (int)$m['equipment_id'] . '">' . e($m['intervention_type'] . ' – ' . $m['name']) . '</a>' . status_badge($m['status']) . '</div>';
}
echo '</section></div>';

echo '<section class="charts">'
   . '<div class="panel chart"><h3>Équipements par état</h3><p class="chart-hint">Cliquez un segment pour filtrer le registre.</p><div class="chart-box"><canvas id="chartStatus"></canvas></div></div>'
   . '<div class="panel chart"><h3>' . e($serviceChartTitle) . '</h3><p class="chart-hint">Répartition du parc actif.</p><div class="chart-box"><canvas id="chartService"></canvas></div></div>'
   . '<div class="panel chart"><h3>Coût de maintenance · 6 mois</h3><p class="chart-hint">Somme des interventions enregistrées.</p><div class="chart-box"><canvas id="chartTrend"></canvas></div></div>'
   . '<div class="panel chart"><h3>Interventions par type</h3><p class="chart-hint">Cliquez un segment pour ouvrir la liste.</p><div class="chart-box"><canvas id="chartType"></canvas></div></div>'
   . '</section>';

if (workflow_ready()) {
    $ws=has_global_scope() ? '' : ' AND d.service_id=?';
    $wp=has_global_scope() ? [] : [user_service_id() ?? 0];
    $st=$pdo->prepare("SELECT d.status,COUNT(*) c FROM intervention_requests d WHERE 1=1 $ws GROUP BY d.status");
    $st->execute($wp); $counts=array_fill_keys(DI_STATUSES,0);
    foreach ($st->fetchAll() as $row) $counts[$row['status']]=(int)$row['c'];
    echo '<section class="panel workflow-overview"><div class="panel-head"><h2>Suivi des interventions</h2><a class="link" href="interventions.php">Voir les DI →</a></div><div class="workflow-stats">';
    foreach ($counts as $label=>$count) {
        echo '<a href="interventions.php?status='.rawurlencode($label).'"><small>'.e($label).'</small><strong>'.$count.'</strong></a>';
    }
    echo '</div>';
    $st=$pdo->prepare("SELECT
      COALESCE(SUM(b.status IN ('Planifié','En cours') AND b.scheduled_at < NOW()),0) overdue,
      COALESCE(SUM(b.status IN ('Terminé','Clôturée')),0) completed,
      COALESCE(AVG(CASE WHEN b.status IN ('Terminé','Clôturée') THEN TIMESTAMPDIFF(MINUTE,d.created_at,b.completed_at)/60.0 END),0) avg_hours
      FROM work_orders b JOIN intervention_requests d ON d.id=b.request_id WHERE 1=1 $ws");
    $st->execute($wp); $btStats=$st->fetch();
    echo '<div class="workflow-stats"><a href="work_orders.php"><small>BT en retard</small><strong>'.(int)$btStats['overdue'].'</strong></a>'
      . '<a href="work_orders.php"><small>BT terminés</small><strong>'.(int)$btStats['completed'].'</strong></a>'
      . '<div><small>Délai moyen DI à clôture</small><strong>'.e(number_format((float)$btStats['avg_hours'],1,',',' ')).' h</strong></div></div></section>';
}

echo '<div class="panel attention-panel"><div class="panel-head"><div><h2>À traiter</h2><p class="sub">Échéances d’assurance, de vidange et de maintenance préventive.</p></div>'
   . '<a class="link" href="reminders.php">Tous les rappels →</a></div>';
if ($dashAlerts) {
    render_alerts($dashAlerts, 3);
    if (count($dashAlerts) > 3) {
        echo '<p class="more-alerts"><a class="link" href="reminders.php">' . (count($dashAlerts) - 3) . ' autre(s) échéance(s) →</a></p>';
    }
} else {
    echo '<div class="calm"><span class="calm-mark" aria-hidden="true">✓</span><div><b>Rien d’urgent</b><p>Aucune échéance en retard ou à venir dans la fenêtre d’alerte.</p></div></div>';
}
echo '</div></section>';

echo '<section class="panel"><div class="panel-head"><div><h2>Derniers équipements modifiés</h2></div><a class="link" href="equipment.php">Voir tout →</a></div>';
if (!$recent) {
    echo '<div class="empty">Aucun équipement enregistré. Commencez par ajouter le premier.</div>';
} else {
    echo '<div class="table-wrap"><table data-rowlink><thead><tr><th>Code</th><th>Équipement</th><th>Service</th><th>Emplacement</th><th>État</th><th></th></tr></thead><tbody>';
    foreach ($recent as $r) {
        echo '<tr><td><code>' . e($r['asset_code'] ?: '—') . '</code></td><td><b>' . e($r['name']) . '</b></td><td>' . e($r['service_name'] ?: '—')
           . '</td><td>' . e($r['location'] ?: '—') . '</td><td>' . status_badge($r['status'])
           . '</td><td class="right"><a class="link" href="equipment_view.php?id=' . (int)$r['id'] . '">Ouvrir →</a></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</section>';

echo '<script type="application/json" id="chart-data">' . json_encode([
    'status'  => ['labels' => array_keys($statusCounts), 'data' => array_values($statusCounts)],
    'service' => ['labels' => array_column($serviceRows, 'label'), 'data' => array_map('intval', array_column($serviceRows, 'c'))],
    'trend'   => ['labels' => $trendLabels, 'data' => $trendData],
    'type'    => ['labels' => array_keys($typeCounts), 'data' => array_values($typeCounts)],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';

page_end(['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', 'assets/dashboard.js']);
