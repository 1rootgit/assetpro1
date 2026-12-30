<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

if (!is_post()) redirect('maintenance.php');

$id = (int)($_POST['id'] ?? 0);
$columns = workflow_ready() ? 'm.equipment_id,m.linked_bt,e.service_id' : 'm.equipment_id,e.service_id';
$st = db()->prepare("SELECT $columns FROM maintenance m JOIN equipment e ON e.id=m.equipment_id WHERE m.id=?");
$st->execute([$id]);
$row = $st->fetch();
if (!$row) abort(404, 'Intervention introuvable.');
if (!can_access_service($row['service_id'] === null ? null : (int)$row['service_id'])) abort(403, 'Accès refusé.');
if (!empty($row['linked_bt'])) abort(403, 'Cette intervention est liée à un BT et ne peut pas être supprimée ici.');

db()->prepare('DELETE FROM maintenance WHERE id=?')->execute([$id]);
recompute_equipment_status((int)$row['equipment_id']);
flash('Intervention supprimée.');

// Only allow redirecting back to an internal equipment page.
$back = (string)($_POST['back'] ?? '');
redirect(preg_match('/^equipment_view\.php\?id=\d+$/', $back) ? $back : 'maintenance.php');
