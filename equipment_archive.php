<?php
require __DIR__ . '/inc/bootstrap.php';
require_admin();

if (!is_post()) redirect('equipment.php');

$id = (int)($_POST['id'] ?? 0);
if (workflow_ready() && equipment_has_open_bt($id)) {
    flash('Clôturez les BT en cours avant d’archiver cet équipement.', 'error');
    redirect('equipment_view.php?id=' . $id);
}
db()->prepare("UPDATE equipment SET status='Archivé', updated_by=? WHERE id=?")->execute([current_user()['id'], $id]);
sync_notifications(true);
flash('Équipement archivé. Il reste conservé dans la base.');
redirect('equipment.php');
