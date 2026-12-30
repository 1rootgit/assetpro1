<?php
require __DIR__ . '/inc/bootstrap.php';
require_login(); require_workflow();
$scope=has_global_scope() ? '' : ' WHERE d.service_id=? OR b.technician_id=?';
$params=has_global_scope() ? [] : [user_service_id() ?? 0,current_user()['id']];
$st=db()->prepare("SELECT b.*,d.id di_id,d.priority,e.name equipment_name,e.asset_code,f.name family_name,u.full_name technician_name,s.name service_name
 FROM work_orders b JOIN intervention_requests d ON d.id=b.request_id JOIN equipment e ON e.id=d.equipment_id
 JOIN equipment_families f ON f.id=e.family_id
 LEFT JOIN users u ON u.id=COALESCE(b.main_technician_id,b.technician_id) LEFT JOIN services s ON s.id=d.service_id $scope ORDER BY b.scheduled_at DESC,b.id DESC");
$st->execute($params); $rows=$st->fetchAll();
page_start('Bons de travail','workorders');
page_header('Maintenance','Bons de travail','Interventions planifiées et suivi des travaux.');
echo '<section class="panel"><div class="table-wrap"><table><thead><tr><th>BT</th><th>DI</th><th>Service</th><th>Équipement</th><th>Famille</th><th>Type</th><th>Responsable</th><th>Planification</th><th>Statut</th><th></th></tr></thead><tbody>';
foreach ($rows as $r) echo '<tr><td><b>'.e(workflow_ref('BT',(int)$r['id'])).'</b></td><td>'.e(workflow_ref('DI',(int)$r['di_id']))
 . '</td><td>'.e($r['service_name'] ?: '—').'</td><td>'.e($r['asset_code'].' · '.$r['equipment_name']).'</td><td>'.e($r['family_name']).'</td><td>'.e($r['bt_type'] ?? 'Corrective').'</td><td>'.e($r['technician_name']).'</td><td>'.e(fr_datetime($r['scheduled_at']))
 . '</td><td>'.workflow_badge($r['status']).'</td><td><a class="link" href="work_order_view.php?id='.(int)$r['id'].'">Ouvrir →</a></td></tr>';
if (!$rows) echo '<tr><td colspan="10" class="empty">Aucun bon de travail.</td></tr>';
echo '</tbody></table></div></section>'; page_end();

