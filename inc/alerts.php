<?php
/* Alerts (insurance, oil change, preventive maintenance) and notifications. */

function alert_kind_label(string $k): string
{
    return [
        'insurance'   => 'Assurance',
        'oil_date'    => 'Vidange (date)',
        'oil_km'      => 'Vidange (kilométrage)',
        'maintenance' => 'Maintenance préventive',
    ][$k] ?? $k;
}

function level_label(string $l): string
{
    return ['overdue' => 'En retard', 'urgent' => 'Urgent', 'soon' => 'À venir'][$l] ?? $l;
}

function level_from_days(int $d): ?string
{
    if ($d < 0) return 'overdue';
    if ($d <= ALERT_URGENT_DAYS) return 'urgent';
    if ($d <= ALERT_SOON_DAYS) return 'soon';
    return null;
}

function alert_label(array $a): string
{
    $ref = $a['plate'] ?: ($a['asset_code'] ?: '');
    return ($ref !== '' ? $ref . ' · ' : '') . $a['name'];
}

function make_alert(array $r, string $kind, string $level, ?string $due, int $sort, string $headline, string $action, string $link, string $ref): array
{
    return [
        'equipment_id' => (int)$r['id'], 'asset_code' => $r['asset_code'] ?? '', 'name' => $r['name'], 'plate' => $r['plate'] ?? null,
        'kind' => $kind, 'level' => $level, 'due' => $due, 'sort' => $sort,
        'headline' => $headline, 'action' => $action, 'link' => $link, 'ref' => $ref,
    ];
}

/** Active alerts sorted by severity then urgency. $all = ignore the user's service scope. */
function get_alerts(bool $all = false): array
{
    [$scope, $params] = $all ? ['', []] : scope_sql('e');
    $soon   = ALERT_SOON_DAYS;
    $kmSoon = OIL_KM_SOON;
    $alerts = [];

    // ---- Vehicles: insurance + oil change (only rows that can possibly alert) ----
    $st = db()->prepare("SELECT e.id,e.asset_code,e.name,v.plate,v.insurance_company,v.insurance_expiry,v.current_km,v.next_oil_date,v.next_oil_km
        FROM vehicles v JOIN equipment e ON e.id=v.equipment_id
        WHERE e.status <> 'Archivé' $scope
          AND ( v.insurance_expiry <= DATE_ADD(CURDATE(), INTERVAL $soon DAY)
             OR v.next_oil_date    <= DATE_ADD(CURDATE(), INTERVAL $soon DAY)
             OR CAST(v.next_oil_km AS SIGNED) - CAST(v.current_km AS SIGNED) <= $kmSoon )");
    $st->execute($params);

    foreach ($st->fetchAll() as $r) {
        $id = (int)$r['id'];

        if ($r['insurance_expiry'] && ($d = days_until($r['insurance_expiry'])) !== null && ($lvl = level_from_days($d))) {
            $date = fr_date($r['insurance_expiry']);
            $co   = $r['insurance_company'] ? ' (' . $r['insurance_company'] . ')' : '';
            $headline = $d < 0 ? 'Assurance expirée depuis ' . fr_days($d) . ' (le ' . $date . ')'
                : ($d === 0 ? "Assurance expire aujourd'hui" : 'Assurance expire dans ' . fr_days($d) . ' (le ' . $date . ')');
            $action = $d < 0
                ? "Véhicule non assuré : renouveler l'assurance{$co} sans délai, puis mettre à jour la date d'expiration."
                : "Renouveler l'assurance{$co} avant le {$date}, puis mettre à jour la date d'expiration.";
            $alerts[] = make_alert($r, 'insurance', $lvl, $r['insurance_expiry'], $d, $headline, $action, 'equipment_form.php?id=' . $id, $r['insurance_expiry']);
        }

        if ($r['next_oil_date'] && ($d = days_until($r['next_oil_date'])) !== null && ($lvl = level_from_days($d))) {
            $date = fr_date($r['next_oil_date']);
            $headline = $d < 0 ? 'Vidange en retard de ' . fr_days($d) . ' (prévue le ' . $date . ')'
                : ($d === 0 ? "Vidange à effectuer aujourd'hui" : 'Vidange prévue dans ' . fr_days($d) . ' (le ' . $date . ')');
            $action = 'Effectuer la vidange puis l’enregistrer en maintenance (type « Vidange ») pour remettre les compteurs à zéro.';
            $alerts[] = make_alert($r, 'oil_date', $lvl, $r['next_oil_date'], $d, $headline, $action, 'maintenance_form.php?equipment_id=' . $id . '&type=Vidange', $r['next_oil_date']);
        }

        if ($r['current_km'] !== null && $r['next_oil_km'] !== null) {
            $rem = (int)$r['next_oil_km'] - (int)$r['current_km'];
            if ($rem <= OIL_KM_SOON) {
                $lvl = $rem < 0 ? 'overdue' : ($rem <= OIL_KM_URGENT ? 'urgent' : 'soon');
                $due = fr_km((int)$r['next_oil_km']);
                $headline = $rem < 0 ? 'Vidange dépassée de ' . fr_km(-$rem) . " (échéance $due)"
                    : ($rem === 0 ? "Vidange à effectuer maintenant ($due)" : 'Vidange dans ' . fr_km($rem) . " (échéance $due)");
                $action = 'Planifier la vidange puis l’enregistrer en maintenance en indiquant le kilométrage.';
                $alerts[] = make_alert($r, 'oil_km', $lvl, null, intdiv($rem, 100), $headline, $action, 'maintenance_form.php?equipment_id=' . $id . '&type=Vidange', 'km' . (int)$r['next_oil_km']);
            }
        }
    }

    // ---- Preventive maintenance (all equipment) ----
    $st = db()->prepare("SELECT e.id,e.asset_code,e.name,e.next_maintenance_date,v.plate
        FROM equipment e LEFT JOIN vehicles v ON v.equipment_id=e.id
        WHERE e.status <> 'Archivé' AND e.next_maintenance_date IS NOT NULL
          AND e.next_maintenance_date <= DATE_ADD(CURDATE(), INTERVAL $soon DAY) $scope");
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $d = days_until($r['next_maintenance_date']);
        if ($d === null || !($lvl = level_from_days($d))) continue;
        $date = fr_date($r['next_maintenance_date']);
        $headline = $d < 0 ? 'Maintenance préventive en retard de ' . fr_days($d) . ' (prévue le ' . $date . ')'
            : ($d === 0 ? "Maintenance préventive prévue aujourd'hui" : 'Maintenance préventive dans ' . fr_days($d) . ' (le ' . $date . ')');
        $action = 'Réaliser la maintenance, l’enregistrer dans l’historique, puis fixer la prochaine date.';
        $alerts[] = make_alert($r, 'maintenance', $lvl, $r['next_maintenance_date'], $d, $headline, $action,
            'maintenance_form.php?equipment_id=' . (int)$r['id'] . '&type=Préventive', $r['next_maintenance_date']);
    }

    $rank = ['overdue' => 0, 'urgent' => 1, 'soon' => 2];
    usort($alerts, fn($a, $b) => [$rank[$a['level']], $a['sort']] <=> [$rank[$b['level']], $b['sort']]);
    return $alerts;
}

function render_alerts(array $alerts, int $limit = 0): void
{
    if ($limit > 0) $alerts = array_slice($alerts, 0, $limit);
    echo '<div class="alert-list">';
    foreach ($alerts as $a) {
        echo '<div class="alert-item lvl-' . e($a['level']) . '">'
           . '<div class="alert-body">'
           . '<div class="alert-head"><span class="badge b-' . e($a['level']) . '">' . e(level_label($a['level'])) . '</span> '
           . '<b>' . e(alert_kind_label($a['kind'])) . '</b> · '
           . '<a class="link" href="equipment_view.php?id=' . (int)$a['equipment_id'] . '">' . e(alert_label($a)) . '</a></div>'
           . '<div class="alert-deadline">' . e($a['headline']) . '</div>'
           . '<div class="alert-action">' . e($a['action']) . '</div></div>'
           . '<a class="btn sm" href="' . e($a['link']) . '">Traiter →</a></div>';
    }
    echo '</div>';
}

/* ------------------------------------------------------------------ */
/* Notifications                                                       */
/* ------------------------------------------------------------------ */

/** One notification per (item, kind, level, deadline); resolved ones are closed automatically. */
function sync_notifications(bool $force = false): void
{
    if (!$force && (time() - (int)($_SESSION['notif_sync'] ?? 0)) < 600) return;
    $_SESSION['notif_sync'] = time();
    try {
        $keys = [];
        $ins  = db()->prepare('INSERT IGNORE INTO notifications(equipment_id,kind,level,due_date,dedupe_key,title,message) VALUES(?,?,?,?,?,?,?)');
        foreach (get_alerts(true) as $a) {
            $key = $a['equipment_id'] . '|' . $a['kind'] . '|' . $a['level'] . '|' . $a['ref'];
            $keys[$key] = true;
            $title = mb_substr(level_label($a['level']) . ' — ' . alert_kind_label($a['kind']) . ' — ' . alert_label($a), 0, 250);
            $msg   = mb_substr($a['headline'] . '. ' . $a['action'], 0, 590);
            $ins->execute([$a['equipment_id'], $a['kind'], $a['level'], $a['due'], $key, $title, $msg]);
        }
        $stale = [];
        foreach (db()->query('SELECT id,dedupe_key FROM notifications WHERE read_at IS NULL')->fetchAll() as $n) {
            if (!isset($keys[$n['dedupe_key']])) $stale[] = (int)$n['id'];
        }
        foreach (array_chunk($stale, 500) as $chunk) {
            db()->exec('UPDATE notifications SET read_at=NOW() WHERE id IN (' . implode(',', $chunk) . ')');
        }
    } catch (Throwable $e) { /* never block a page */ }
}

function unread_reminder_notifications(): int
{
    static $count = null;
    if ($count !== null) return $count;
    try {
        [$s, $p] = scope_sql('e');
        $st = db()->prepare("SELECT COUNT(*) FROM notifications n JOIN equipment e ON e.id=n.equipment_id WHERE n.read_at IS NULL AND e.status <> 'Archivé' $s");
        $st->execute($p);
        $count = (int)$st->fetchColumn();
    } catch (Throwable $e) {
        $count = 0;
    }
    return $count;
}
