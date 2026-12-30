<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
load_equipment($id); // 404 / 403 checks
if (is_post() && str_starts_with(post_str('action'), 'organe_')) {
    if (!is_admin() && !is_maintenance_manager()) abort(403, 'Gestion des organes réservée à l’Administration IT et au service Maintenance.');
    $action = post_str('action');
    $organeId = (int)($_POST['organe_id'] ?? 0);
    if ($action === 'organe_add') {
        $name = post_str('organe_name');
        $code = post_str('organe_code');
        if ($name === '' || mb_strlen($name) > 120 || mb_strlen($code) > 40) {
            flash('Nom ou code d’organe invalide.', 'error');
        } else {
            db()->prepare('INSERT INTO organes(equipment_id,name,code) VALUES(?,?,?)')->execute([$id,$name,nn($code)]);
            flash('Organe ajouté.');
        }
    } elseif (in_array($action, ['organe_update','organe_toggle'], true)) {
        $st = db()->prepare('SELECT id FROM organes WHERE id=? AND equipment_id=?');
        $st->execute([$organeId,$id]);
        if (!$st->fetchColumn()) abort(404, 'Organe introuvable.');
        if ($action === 'organe_toggle') {
            db()->prepare('UPDATE organes SET active=1-active WHERE id=?')->execute([$organeId]);
            flash('État de l’organe modifié.');
        } else {
            $name = post_str('organe_name');
            $code = post_str('organe_code');
            if ($name === '' || mb_strlen($name) > 120 || mb_strlen($code) > 40) flash('Nom ou code d’organe invalide.', 'error');
            else {
                db()->prepare('UPDATE organes SET name=?,code=? WHERE id=?')->execute([$name,nn($code),$organeId]);
                flash('Organe modifié.');
            }
        }
    }
    redirect('equipment_view.php?id=' . $id);
}
$st = db()->prepare('SELECT e.*,s.name service_name,c.name category_name,f.name family_name,u1.full_name created_by_name,u2.full_name updated_by_name
    FROM equipment e
    LEFT JOIN services s ON s.id=e.service_id
    LEFT JOIN categories c ON c.id=e.category_id
    LEFT JOIN equipment_families f ON f.id=e.family_id
    LEFT JOIN users u1 ON u1.id=e.created_by
    LEFT JOIN users u2 ON u2.id=e.updated_by
    WHERE e.id=?');
$st->execute([$id]);
$e = $st->fetch();

$st = db()->prepare('SELECT * FROM vehicles WHERE equipment_id=?');
$st->execute([$id]);
$veh = $st->fetch();

$st = db()->prepare('SELECT m.*,u.full_name FROM maintenance m LEFT JOIN users u ON u.id=m.created_by
    WHERE m.equipment_id=? ORDER BY m.intervention_date DESC, m.id DESC');
$st->execute([$id]);
$logs = $st->fetchAll();

$st = db()->prepare('SELECT * FROM organes WHERE equipment_id=? ORDER BY active DESC,name');
$st->execute([$id]);
$organeRows = $st->fetchAll();

$myAlerts = array_values(array_filter(get_alerts(), fn($a) => $a['equipment_id'] === $id));
$qrUrl    = app_base_url() . '/equipment_view.php?id=' . $id;

page_start('Fiche équipement', 'equipment');
page_header($e['asset_code'] ?: 'Équipement', $e['name'],
    trim(trim(($e['brand'] ?? '') . ' ' . ($e['model'] ?? '')) . ' · ' . ($e['category_name'] ?: 'Sans catégorie'), ' ·'),
    '<a class="btn" href="equipment.php">← Registre</a>'
    . '<button class="btn" type="button" data-copy="' . e($qrUrl) . '">Copier le lien</button>'
    . '<a class="btn primary" href="equipment_form.php?id=' . $id . '">Modifier</a>');

echo '<div class="meta-row">' . status_badge($e['status'])
   . '<span class="chip">' . e($e['service_name'] ?: 'Sans service') . '</span>'
   . '<span class="chip">' . e($e['location'] ?: 'Emplacement non renseigné') . '</span>'
   . '<span class="chip">Famille : ' . e($e['family_name'] ?: 'À classer') . '</span>'
   . ($e['asset_code'] ? '<span class="chip"><code>' . e($e['asset_code']) . '</code></span>' : '')
   . '</div>';

if ($e['status'] === 'Archivé') echo '<div class="notice warn">Cet équipement est archivé. Modifiez-le pour le remettre en service.</div>';

if ($myAlerts) {
    echo '<section class="panel"><div class="panel-head"><h2>Alertes et échéances</h2></div>';
    render_alerts($myAlerts);
    echo '</section>';
}

/* ---------- General info + QR ---------- */
$rows = [
    'Code inventaire'       => $e['asset_code'],
    'Marque'                => $e['brand'],
    'Modèle'                => $e['model'],
    'Numéro de série'       => $e['serial_number'],
    'Catégorie'             => $e['category_name'],
    'Famille d’équipement'  => $e['family_name'],
    'Service responsable'   => $e['service_name'],
    'Emplacement'           => $e['location'],
    'Date d’acquisition'    => fr_date($e['acquisition_date']),
    'Prix d’acquisition'    => money($e['acquisition_price']),
    'Prochaine maintenance' => fr_date($e['next_maintenance_date']),
    'Description'           => $e['description'],
    'Créé le'               => fr_datetime($e['created_at']) . ($e['created_by_name'] ? ' · ' . $e['created_by_name'] : ''),
    'Dernière modification' => fr_datetime($e['updated_at']) . ($e['updated_by_name'] ? ' · ' . $e['updated_by_name'] : ''),
];

echo '<div class="split"><section class="panel"><div class="panel-head"><h2>Informations générales</h2>' . status_badge($e['status']) . '</div><dl class="details">';
foreach ($rows as $k => $v) echo '<div><dt>' . e($k) . '</dt><dd>' . e(($v !== '' && $v !== null) ? $v : '—') . '</dd></div>';
echo '</dl></section>';

echo '<aside class="panel qr-panel"><h2>Traçabilité QR</h2><p class="sub">Scannez pour ouvrir cette fiche.</p>'
   . '<div class="qr-box" data-qr="' . e($qrUrl) . '" data-size="180"></div>'
   . '<code>' . e($e['asset_code']) . '</code>'
   . '<button class="btn dark block" type="button" onclick="window.print()">Imprimer la fiche</button>'
   . '<p class="hint">' . e($qrUrl) . '</p></aside></div>';

/* ---------- Vehicle ---------- */
if ($veh) {
    $tag = function (?string $date): string {
        $d = days_until($date);
        $l = $d === null ? null : level_from_days($d);
        return $l ? ' <span class="badge b-' . $l . '">' . e(level_label($l)) . '</span>' : '';
    };
    $remKm = ($veh['current_km'] !== null && $veh['next_oil_km'] !== null) ? (int)$veh['next_oil_km'] - (int)$veh['current_km'] : null;
    $company = trim(($veh['insurance_company'] ?? '') . ($veh['insurance_policy'] ? ' · ' . $veh['insurance_policy'] : ''));

    $vrows = [
        ['Immatriculation', e($veh['plate'])],
        ['Assureur / police', e($company ?: '—')],
        ['Expiration de l’assurance', e(fr_date($veh['insurance_expiry'])) . $tag($veh['insurance_expiry'])],
        ['Kilométrage actuel', $veh['current_km'] !== null ? e(fr_km((int)$veh['current_km'])) : '—'],
        ['Dernière vidange', e(fr_date($veh['last_oil_date'])) . ($veh['last_oil_km'] !== null ? ' · ' . e(fr_km((int)$veh['last_oil_km'])) : '')],
        ['Prochaine vidange (date)', e(fr_date($veh['next_oil_date'])) . $tag($veh['next_oil_date'])],
        ['Prochaine vidange (km)', $veh['next_oil_km'] !== null
            ? e(fr_km((int)$veh['next_oil_km'])) . ($remKm !== null ? ' · ' . ($remKm < 0 ? 'dépassée de ' . e(fr_km(-$remKm)) : 'reste ' . e(fr_km($remKm))) : '')
            : '—'],
        ['Intervalle', e(fr_km((int)$veh['oil_interval_km'])) . ' / ' . (int)$veh['oil_interval_months'] . ' mois'],
    ];
    echo '<section class="panel"><div class="panel-head"><div><h2>Véhicule — assurance et vidange</h2><p class="sub">Échéances suivies avec alertes automatiques.</p></div>'
       . '<a class="btn sm" href="equipment_form.php?id=' . $id . '">Mettre à jour</a></div><dl class="details">';
    foreach ($vrows as [$k, $html]) echo '<div><dt>' . e($k) . '</dt><dd>' . $html . '</dd></div>';
    echo '</dl></section>';
}

echo '<section class="panel"><div class="panel-head"><div><h2>Organes et sous-ensembles</h2><p class="sub">Repères utilisés dans les DI et activités des BT.</p></div></div>';
if (!$organeRows) echo '<p class="empty">Aucun organe défini pour cet équipement.</p>';
else {
    echo '<div class="table-wrap"><table><thead><tr><th>Code</th><th>Organe</th><th>État</th>'
       . ((is_admin() || is_maintenance_manager()) ? '<th></th>' : '') . '</tr></thead><tbody>';
    foreach ($organeRows as $organe) {
        echo '<tr><td>' . e($organe['code'] ?: '—') . '</td><td>' . e($organe['name']) . '</td><td>'
           . ($organe['active'] ? '<span class="badge b-ok">Actif</span>' : '<span class="badge b-muted">Inactif</span>') . '</td>';
        if (is_admin() || is_maintenance_manager()) {
            echo '<td class="row-actions"><form method="post" class="inline">' . csrf_field()
               . '<input type="hidden" name="action" value="organe_toggle"><input type="hidden" name="organe_id" value="' . (int)$organe['id'] . '">'
               . '<button class="link">' . ($organe['active'] ? 'Désactiver' : 'Réactiver') . '</button></form></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
if (is_admin() || is_maintenance_manager()) {
    echo '<form method="post" class="form-grid organe-form">' . csrf_field()
       . '<input type="hidden" name="action" value="organe_add">'
       . form_field('Nouvel organe', 'organe_name', '', ['required'=>true,'attrs'=>'maxlength="120"'])
       . form_field('Code', 'organe_code', '', ['attrs'=>'maxlength="40"'])
       . '<div class="form-actions"><button class="btn">Ajouter l’organe</button></div></form>';
}
echo '</section>';

/* ---------- Maintenance history ---------- */
echo '<section class="panel"><div class="panel-head"><div><h2>Historique de maintenance</h2><p class="sub">Interventions et coûts de cet équipement.</p></div>'
   . '<a class="btn primary sm" href="maintenance_form.php?equipment_id=' . $id . '">+ Ajouter une intervention</a></div>';
if (!$logs) {
    echo '<div class="empty">Aucune intervention enregistrée.</div>';
} else {
    $sum = array_sum(array_column($logs, 'cost'));
    echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Prestataire</th><th class="right">Coût</th><th>État</th><th></th></tr></thead><tbody>';
    foreach ($logs as $m) {
        $linkedBt = !empty($m['linked_bt']) && !empty($m['bt_id']);
        echo '<tr><td>' . e(fr_date($m['intervention_date'])) . '</td><td>' . e($m['intervention_type']) . '</td><td>' . e($m['description']) . '</td>'
           . '<td>' . e($m['provider'] ?: '—') . '</td><td class="right">' . e(money($m['cost'])) . '</td><td>' . status_badge($m['status']) . '</td>'
           . '<td class="row-actions">'
           . ($linkedBt
                ? '<a class="link" href="work_order_view.php?id=' . (int)$m['bt_id'] . '">BT lié →</a>'
                : '<a class="link" href="maintenance_form.php?id=' . (int)$m['id'] . '">Modifier</a>'
                  . confirm_form('maintenance_delete.php', ['id' => (int)$m['id'], 'back' => 'equipment_view.php?id=' . $id],
                                 '<button class="link danger" type="submit">Supprimer</button>', 'Supprimer cette intervention ?'))
           . '</td></tr>';
    }
    echo '</tbody><tfoot><tr><td colspan="4">Total</td><td class="right"><b>' . e(money($sum)) . '</b></td><td colspan="2"></td></tr></tfoot></table></div>';
}
echo '</section>';

if (is_admin() && $e['status'] !== 'Archivé') {
    echo '<div class="danger-zone">'
       . confirm_form('equipment_archive.php', ['id' => $id], '<button class="btn danger" type="submit">Archiver l’équipement</button>',
                      'Archiver cet équipement ? Il restera conservé dans la base.')
       . '</div>';
}

page_end(['https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js']);
