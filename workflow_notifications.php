<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require_workflow();
if (!is_post()) redirect('reminders.php');
$id = (int)($_POST['id'] ?? 0);
$st = db()->prepare('SELECT request_id FROM workflow_notifications WHERE id=? AND user_id=?');
$st->execute([$id, current_user()['id']]);
$request = $st->fetchColumn();
if (!$request) abort(404, 'Notification introuvable.');
db()->prepare('UPDATE workflow_notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=? AND user_id=?')
    ->execute([$id, current_user()['id']]);
redirect('intervention_view.php?id=' . (int)$request);

