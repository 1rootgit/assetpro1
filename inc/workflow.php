<?php
const DI_PRIORITIES = ['Basse', 'Normale', 'Haute', 'Urgente'];

function workflow_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            db()->query('SELECT d.bt_id,d.symptom_code,d.emitter_id,d.recipient_id,d.organe_id FROM intervention_requests d LIMIT 0');
            db()->query('SELECT b.bt_type,b.planned_hours,b.downtime_hours,b.supplier,b.main_technician_id,b.cost FROM work_orders b LIMIT 0');
            db()->query('SELECT id FROM organes LIMIT 0');
            db()->query('SELECT id FROM intervention_steps LIMIT 0');
            db()->query('SELECT id FROM bt_activities LIMIT 0');
            db()->query('SELECT e.family_id,f.name FROM equipment e JOIN equipment_families f ON f.id=e.family_id LIMIT 0');
            $ready = true;
        } catch (PDOException $e) {
            $ready = false;
        }
    }
    return $ready;
}

function require_workflow(): void
{
    if (!workflow_ready()) {
        http_response_code(503);
        page_start('Installation du suivi', 'requests');
        page_header('Maintenance', 'Installation requise',
            'Importez database/user_roles_migration.sql, database/maintenance_workflow.sql, database/dimo_maint_migration.sql, puis database/equipment_family_migration.sql.');
        page_end();
        exit;
    }
}

function workflow_notify(array $users, int $request, string $title, string $message): void
{
    if ($request < 1) return;
    $st = db()->prepare('INSERT INTO workflow_notifications(user_id,request_id,title,message) VALUES(?,?,?,?)');
    foreach (array_unique(array_map('intval', $users)) as $id) {
        if ($id > 0) $st->execute([$id, $request, mb_substr($title, 0, 250), mb_substr($message, 0, 590)]);
    }
}

function workflow_unread(): int
{
    if (!workflow_ready() || !logged_in()) return 0;
    $st = db()->prepare('SELECT COUNT(*) FROM workflow_notifications WHERE user_id=? AND read_at IS NULL');
    $st->execute([current_user()['id']]);
    return (int)$st->fetchColumn();
}

function workflow_notes(int $limit = 8): array
{
    if (!workflow_ready() || !logged_in()) return [];
    $st = db()->prepare('SELECT * FROM workflow_notifications WHERE user_id=? ORDER BY (read_at IS NOT NULL),created_at DESC,id DESC LIMIT ' . max(1, min(100, $limit)));
    $st->execute([current_user()['id']]);
    return $st->fetchAll();
}

function workflow_request(int $id, bool $lock = false): array
{
    $st = db()->prepare('SELECT d.*,e.name equipment_name,e.asset_code,e.service_id equipment_service_id,
        f.name family_name,
        s.name service_name,req.full_name requester_name,em.full_name emitter_name,
        rec.full_name recipient_name,o.name organe_name,
        b.id bt_id,b.bt_type,b.technician_id,b.main_technician_id,b.scheduled_at,b.status bt_status,
        b.report,b.completed_at,b.planned_hours,b.downtime_hours,b.supplier,b.cost bt_cost,
        t.full_name technician_name
        FROM intervention_requests d JOIN equipment e ON e.id=d.equipment_id
        JOIN equipment_families f ON f.id=e.family_id
        LEFT JOIN services s ON s.id=d.service_id
        LEFT JOIN users req ON req.id=d.requester_id
        LEFT JOIN users em ON em.id=d.emitter_id
        LEFT JOIN users rec ON rec.id=d.recipient_id
        LEFT JOIN organes o ON o.id=d.organe_id
        LEFT JOIN work_orders b ON b.id=d.bt_id
        LEFT JOIN users t ON t.id=COALESCE(b.main_technician_id,b.technician_id)
        WHERE d.id=?' . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) abort(404, 'Demande introuvable.');
    if (!has_global_scope() && (int)$r['service_id'] !== (int)(user_service_id() ?? 0)) abort(403, 'Accès refusé.');
    return $r;
}

function workflow_badge(string $status): string
{
    $tone = [
        'Soumise'=>'muted','Acceptée'=>'warn','Convertie en BT'=>'warn','Planifiée'=>'warn',
        'Engagée'=>'warn','En cours'=>'warn','Terminée'=>'ok','Terminé'=>'ok','Validée'=>'ok',
        'En cours de validation'=>'warn','Clôturée'=>'muted','Refusée'=>'danger',
    ];
    return '<span class="badge b-' . ($tone[$status] ?? 'muted') . '">' . e($status) . '</span>';
}

function workflow_ref(string $type, int $id): string
{
    return $type . '-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

function workflow_manager_ids(): array
{
    return array_map('intval', array_column(
        db()->query("SELECT id FROM users WHERE role='chef_maintenance' AND active=1")->fetchAll(), 'id'
    ));
}

function workflow_bell(): string
{
    $count = unread_notifications();
    $notes = [];
    foreach (workflow_notes(5) as $n) { $n['source'] = 'workflow'; $notes[] = $n; }
    foreach (reminder_bell_notes() as $n) { $n['source'] = 'reminder'; $notes[] = $n; }
    usort($notes, fn($a,$b) => [(bool)$a['read_at'], -strtotime($a['created_at'])] <=> [(bool)$b['read_at'], -strtotime($b['created_at'])]);
    $h = '<details class="notification-bell"><summary aria-label="Notifications">' . icon('bell', 22)
       . ($count ? '<span class="bell-count">' . ($count > 99 ? '99+' : $count) . '</span>' : '') . '</summary>'
       . '<div class="bell-menu"><b>Notifications</b>';
    if (!$notes) $h .= '<p class="muted">Aucune notification.</p>';
    foreach (array_slice($notes, 0, 8) as $n) {
        $workflow = $n['source'] === 'workflow';
        $h .= '<form method="post" action="' . ($workflow ? 'workflow_notifications.php' : 'reminders.php') . '">' . csrf_field()
            . '<input type="hidden" name="id" value="' . (int)$n['id'] . '">'
            . ($workflow ? '' : '<input type="hidden" name="action" value="mark_read">')
            . '<button class="bell-note' . ($n['read_at'] ? '' : ' unread') . '"><strong>' . e($n['title'])
            . '</strong><small>' . e(fr_datetime($n['created_at'])) . '</small></button></form>';
    }
    return $h . '<a class="link" href="reminders.php">Toutes les notifications →</a></div></details>';
}

function unread_notifications(): int
{
    return unread_reminder_notifications() + workflow_unread();
}

function reminder_bell_notes(): array
{
    [$scope, $params] = scope_sql('e');
    $st = db()->prepare("SELECT n.id,n.title,n.created_at,n.read_at FROM notifications n
        JOIN equipment e ON e.id=n.equipment_id WHERE e.status <> 'Archivé' $scope
        ORDER BY (n.read_at IS NOT NULL),n.created_at DESC,n.id DESC LIMIT 5");
    $st->execute($params);
    return $st->fetchAll();
}

/** Allowed DIMO-style DI transitions by role. */
function di_allowed_transitions(): array
{
    return [
        'Soumise'                => ['chef_maintenance' => ['Acceptée', 'Refusée']],
        'Acceptée'               => ['chef_maintenance' => ['Convertie en BT']],
        'Convertie en BT'        => ['chef_maintenance' => ['Engagée']],
        'Engagée'                => ['chef_maintenance' => ['Terminée']],
        'Terminée'               => ['chef_service' => ['En cours de validation']],
        'En cours de validation' => ['chef_service' => ['Validée']],
        'Validée'                => ['chef_maintenance' => ['Clôturée']],
        'Refusée'                => [],
        'Clôturée'               => [],
    ];
}

function di_transition_allowed(string $fromStatus, string $toStatus, string $userRole): bool
{
    $map = di_allowed_transitions();
    return in_array($toStatus, $map[$fromStatus][$userRole] ?? [], true);
}

/** Called only inside a transaction after the DI row has been locked. */
function di_transition_in_transaction(PDO $pdo, array &$request, string $newStatus, int $authorId, ?string $note = null): void
{
    $from = (string)$request['status'];
    if (!di_transition_allowed($from, $newStatus, user_role())) {
        throw new RuntimeException('Cette étape n’est pas autorisée pour votre rôle.');
    }
    $pdo->prepare('UPDATE intervention_requests SET status=? WHERE id=?')->execute([$newStatus, $request['id']]);
    $pdo->prepare('INSERT INTO intervention_steps(request_id,step_status,author_id,note) VALUES(?,?,?,?)')
        ->execute([$request['id'], $newStatus, $authorId, $note]);
    $request['status'] = $newStatus;

    $recipients = [(int)$request['requester_id']];
    if (in_array($newStatus, ['Convertie en BT', 'Terminée', 'Validée'], true)) {
        $recipients = array_merge($recipients, workflow_manager_ids());
    }
    workflow_notify($recipients, (int)$request['id'], workflow_ref('DI', (int)$request['id']) . ' — ' . $newStatus,
        $note !== null && $note !== '' ? $note : 'Votre demande est passée au statut « ' . $newStatus . ' ».');
}

function di_step_transition(int $requestId, string $newStatus, int $authorId, ?string $note = null): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM intervention_requests WHERE id=? FOR UPDATE');
        $st->execute([$requestId]);
        $request = $st->fetch();
        if (!$request) throw new RuntimeException('Demande introuvable.');
        di_transition_in_transaction($pdo, $request, $newStatus, $authorId, $note);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function di_steps(int $requestId): array
{
    $st = db()->prepare('SELECT s.*,u.full_name author_name FROM intervention_steps s
        LEFT JOIN users u ON u.id=s.author_id WHERE s.request_id=? ORDER BY s.step_date,s.id');
    $st->execute([$requestId]);
    return $st->fetchAll();
}

function bt_activity_add(int $btId, int $technicianId, ?int $organeId,
    ?string $startDt, ?string $endDt, ?string $symptomCode, ?string $comment): int
{
    $computedHours = null;
    if ($startDt !== null && $startDt !== '' && $endDt !== null && $endDt !== '') {
        $start = new DateTimeImmutable($startDt);
        $end = new DateTimeImmutable($endDt);
        if ($end <= $start) throw new RuntimeException('La fin de l’activité doit être après son début.');
        $computedHours = round(($end->getTimestamp() - $start->getTimestamp()) / 3600, 2);
    }
    $st = db()->prepare('INSERT INTO bt_activities(bt_id,technician_id,organe_id,start_dt,end_dt,computed_hours,symptom_code,comment)
        VALUES(?,?,?,?,?,?,?,?)');
    $st->execute([$btId, $technicianId, $organeId ?: null, $startDt ?: null, $endDt ?: null, $computedHours,
        $symptomCode ?: null, $comment !== '' ? $comment : null]);
    return (int)db()->lastInsertId();
}

function bt_activities(int $btId): array
{
    $st = db()->prepare('SELECT a.*,u.full_name technician_name,o.name organe_name,o.code organe_code
        FROM bt_activities a LEFT JOIN users u ON u.id=a.technician_id LEFT JOIN organes o ON o.id=a.organe_id
        WHERE a.bt_id=? ORDER BY a.start_dt,a.id');
    $st->execute([$btId]);
    return $st->fetchAll();
}

function bt_hours_summary(int $btId): array
{
    $st = db()->prepare('SELECT b.planned_hours,COALESCE(SUM(a.computed_hours),0) actual_hours
        FROM work_orders b LEFT JOIN bt_activities a ON a.bt_id=b.id WHERE b.id=? GROUP BY b.id');
    $st->execute([$btId]);
    $r = $st->fetch() ?: [];
    return ['planned' => (float)($r['planned_hours'] ?? 0), 'actual' => (float)($r['actual_hours'] ?? 0)];
}

function equipment_has_open_bt(int $equipmentId): bool
{
    $st = db()->prepare("SELECT COUNT(*) FROM work_orders b JOIN intervention_requests d ON d.id=b.request_id
        WHERE d.equipment_id=? AND b.status NOT IN ('Clôturée','Annulée')");
    $st->execute([$equipmentId]);
    return (int)$st->fetchColumn() > 0;
}

function bt_linked_dis(int $btId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM intervention_requests WHERE bt_id=?');
    $st->execute([$btId]);
    return (int)$st->fetchColumn();
}
