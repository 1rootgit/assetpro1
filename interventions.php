<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require_workflow();
[$scope,$params] = has_global_scope() ? ['',[]] : [' AND (d.service_id=? OR b.technician_id=?)',[user_service_id() ?? 0,current_user()['id']]];
$filter = (string)($_GET['status'] ?? '');
if (in_array($filter,DI_STATUSES,true)) {
    $scope .= ' AND d.status=?'; $params[]=$filter;
}
$st=db()->prepare("SELECT d.*,e.name equipment_name,e.asset_code,f.name family_name,s.name service_name,b.id bt_id,b.scheduled_at
 FROM intervention_requests d JOIN equipment e ON e.id=d.equipment_id
 JOIN equipment_families f ON f.id=e.family_id
 LEFT JOIN services s ON s.id=d.service_id LEFT JOIN work_orders b ON b.id=d.bt_id
 WHERE 1=1 $scope ORDER BY d.created_at DESC,d.id DESC");
$st->execute($params); $rows=$st->fetchAll();
page_start('Demandes d’intervention','requests');
page_header('Maintenance',is_maintenance_manager() ? 'Gestion des demandes d’intervention' : (is_service_manager() ? 'Mes demandes d’intervention' : 'Demandes d’intervention'),
 'Suivi des demandes et des bons de travail.',
 is_service_manager() && user_service_id() !== null ? '<a class="btn primary" href="intervention_form.php">+ Nouvelle demande</a>' : '');
echo '<section class="panel"><form method="get" class="filters"><label>Statut <select name="status">'
 . options_list(DI_STATUSES,$filter,'Tous les statuts')
 . '</select></label><button class="btn">Filtrer</button></form><div class="table-wrap"><table><thead><tr><th>DI</th><th>Équipement</th><th>Famille</th><th>Service</th><th>Priorité</th><th>Statut</th><th>Créée le</th><th></th></tr></thead><tbody>';
foreach ($rows as $r) {
 echo '<tr><td><b>'.e(workflow_ref('DI',(int)$r['id'])).'</b></td><td>'.e($r['asset_code'].' · '.$r['equipment_name'])
 . '</td><td>'.e($r['family_name']).'</td><td>'.e($r['service_name']).'</td><td>'.e($r['priority']).'</td><td>'.workflow_badge($r['status'])
 . '</td><td>'.e(fr_datetime($r['created_at'])).'</td><td><a class="link" href="intervention_view.php?id='.(int)$r['id'].'">Ouvrir →</a></td></tr>';
}
if (!$rows) echo '<tr><td colspan="8" class="empty">Aucune demande pour ce filtre.</td></tr>';
echo '</tbody></table></div></section>';
page_end();

