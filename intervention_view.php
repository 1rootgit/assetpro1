<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require_workflow();

$id=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
$request=workflow_request($id);
$errors=[];

$localDateTime=static function (string $value): ?DateTimeImmutable {
    if ($value==='') return null;
    $dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value);
    return $dt && $dt->format('Y-m-d\TH:i')===$value && valid_date($dt->format('Y-m-d')) ? $dt : null;
};

if (is_post()) {
    $action=post_str('action');
    $pdo=db();
    $pdo->beginTransaction();
    try {
        $st=$pdo->prepare('SELECT * FROM intervention_requests WHERE id=? FOR UPDATE');
        $st->execute([$id]);
        $locked=$st->fetch();
        if (!$locked) abort(404,'Demande introuvable.');

        if ($action==='reject' && is_maintenance_manager() && $locked['status']==='Soumise') {
            $reason=post_str('decision_note');
            if ($reason==='' || mb_strlen($reason)>4000) $errors[]='Indiquez un motif de refus (4 000 caractères maximum).';
            if (!$errors) di_transition_in_transaction($pdo,$locked,'Refusée',(int)current_user()['id'],$reason);

        } elseif ($action==='approve' && is_maintenance_manager() && $locked['status']==='Soumise') {
            $recipient=(int)($_POST['recipient_id'] ?? 0);
            $scheduled=post_str('scheduled_at');
            $btType=post_str('bt_type');
            $plannedRaw=post_str('planned_hours');
            $supplier=post_str('supplier');
            $st=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='chef_maintenance' AND active=1");
            $st->execute([$recipient]);
            if (!$st->fetchColumn()) $errors[]='Choisissez un Chef de service Maintenance actif.';
            $date=$localDateTime($scheduled);
            if (!$date) $errors[]='Date de planification invalide.';
            if (!in_array($btType,BT_TYPES,true)) $errors[]='Type de BT invalide.';
            $planned=null;
            if ($plannedRaw!=='') {
                if (!is_numeric($plannedRaw) || (float)$plannedRaw<=0 || (float)$plannedRaw>99999) $errors[]='Durée prévue invalide.';
                else $planned=(float)$plannedRaw;
            }
            if (mb_strlen($supplier)>120) $errors[]='Prestataire limité à 120 caractères.';
            if (!$errors) {
                di_transition_in_transaction($pdo,$locked,'Acceptée',(int)current_user()['id']);
                $st=$pdo->prepare('INSERT INTO work_orders(request_id,technician_id,bt_type,planned_hours,supplier,main_technician_id,scheduled_at,status)
                    VALUES(?,?,?,?,?,?,?,?)');
                $st->execute([$id,$recipient,$btType,$planned,nn($supplier),$recipient,$date->format('Y-m-d H:i:s'),'Planifié']);
                $btId=(int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE intervention_requests SET bt_id=?,recipient_id=? WHERE id=?')->execute([$btId,$recipient,$id]);
                $locked['bt_id']=$btId;
                $locked['recipient_id']=$recipient;
                di_transition_in_transaction($pdo,$locked,'Convertie en BT',(int)current_user()['id'],
                    'Bon de travail '.workflow_ref('BT',$btId).' créé automatiquement.');
            }

        } elseif ($action==='reschedule' && is_maintenance_manager() && $request['bt_id'] && $request['bt_status']==='Planifié') {
            $recipient=(int)($_POST['recipient_id'] ?? 0);
            $scheduled=post_str('scheduled_at');
            $date=$localDateTime($scheduled);
            $st=$pdo->prepare("SELECT id FROM users WHERE id=? AND role='chef_maintenance' AND active=1");
            $st->execute([$recipient]);
            if (!$st->fetchColumn()) $errors[]='Choisissez un Chef de service Maintenance actif.';
            if (!$date) $errors[]='Date de planification invalide.';
            if (!$errors) {
                $pdo->prepare('UPDATE work_orders SET technician_id=?,main_technician_id=?,scheduled_at=? WHERE id=?')
                    ->execute([$recipient,$recipient,$date->format('Y-m-d H:i:s'),$request['bt_id']]);
                $pdo->prepare('UPDATE intervention_requests SET recipient_id=? WHERE id=?')->execute([$recipient,$id]);
                $pdo->prepare('INSERT INTO intervention_steps(request_id,step_status,author_id,note) VALUES(?,?,?,?)')
                    ->execute([$id,$locked['status'],current_user()['id'],'BT replanifié le '.$date->format('d/m/Y H:i')]);
                workflow_notify([(int)$locked['requester_id'],(int)$request['technician_id'],$recipient],$id,
                    'Planification modifiée',workflow_ref('BT',(int)$request['bt_id']).' · Le BT a été replanifié.');
            }
        } elseif ($action==='validate_start' && is_service_manager() && (int)$request['service_id']===(int)user_service_id()
            && $locked['status']==='Terminée') {
            di_transition_in_transaction($pdo,$locked,'En cours de validation',(int)current_user()['id'],post_str('validation_note') ?: null);
        } elseif ($action==='validate' && is_service_manager() && (int)$request['service_id']===(int)user_service_id()
            && $locked['status']==='En cours de validation') {
            di_transition_in_transaction($pdo,$locked,'Validée',(int)current_user()['id'],post_str('validation_note') ?: null);
        } else {
            $errors[]='Cette action n’est pas disponible pour votre rôle ou le statut actuel.';
        }

        if ($errors) $pdo->rollBack();
        else {
            $pdo->commit();
            flash('Demande mise à jour.');
            redirect('intervention_view.php?id='.$id);
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

$request=workflow_request($id);
$steps=di_steps($id);
page_start('Détail de la demande','requests');
$actions='<a class="btn" href="interventions.php">← Liste</a><a class="btn" href="intervention_pdf.php?id='.$id.'&amp;type=di">PDF DI</a>';
page_header('Demande d’intervention',workflow_ref('DI',$id),$request['service_name'] ?? '—',$actions);
foreach ($errors as $error) echo '<div class="notice error">'.e($error).'</div>';

$codeLabel=SYMPTOM_CODES[$request['symptom_code'] ?? ''] ?? ($request['symptom_code'] ?? '—');
$rubriqueLabel=RUBRIQUES[$request['rubrique'] ?? ''] ?? ($request['rubrique'] ?? '—');
echo '<section class="panel"><div class="panel-head"><h2>Demande</h2>'.workflow_badge($request['status']).'</div><div class="workflow-details">';
$details=[
    'Équipement'=>($request['asset_code'] ? $request['asset_code'].' · ' : '').$request['equipment_name'],
    'Famille d’équipement'=>$request['family_name'] ?: '—',
    'Service'=>$request['service_name'] ?: '—',
    'Demandeur'=>$request['requester_name'] ?: '—',
    'Priorité'=>$request['priority'],
    'Émetteur'=>$request['emitter_name'] ?: '—',
    'Destinataire Maintenance'=>$request['recipient_name'] ?: 'Équipe Maintenance',
    'Type de symptôme'=>$codeLabel,
    'Rubrique'=>$rubriqueLabel,
    'Organe'=>$request['organe_name'] ?: '—',
    'État déclaré'=>$request['equipment_state'] ?: '—',
    'Incident commencé'=>fr_datetime($request['incident_start']),
    'Début souhaité'=>fr_datetime($request['desired_start']),
    'Fin souhaitée'=>fr_datetime($request['desired_end']),
    'Créée le'=>fr_datetime($request['created_at']),
];
foreach ($details as $label=>$value) echo '<div><small>'.e($label).'</small><b>'.e($value).'</b></div>';
echo '</div><h3>Description du problème</h3><p class="workflow-text">'.e($request['description']).'</p>';
if ($request['observation']) echo '<h3>Observation</h3><p class="workflow-text">'.e($request['observation']).'</p>';
if ($request['request_comment']) echo '<h3>Commentaire</h3><p class="workflow-text">'.e($request['request_comment']).'</p>';
if ($request['decision_note']) echo '<h3>Motif du refus</h3><p class="workflow-text">'.e($request['decision_note']).'</p>';
echo '</section>';

if (is_maintenance_manager() && $request['status']==='Soumise') {
    $maintUsers=db()->query("SELECT id,full_name FROM users WHERE role='chef_maintenance' AND active=1 ORDER BY full_name")->fetchAll();
    echo '<section class="panel"><h2>Accepter et créer le bon de travail</h2>';
    if (!$maintUsers) echo '<p class="notice warn">Créez un compte Chef de service Maintenance actif avant de planifier le BT.</p>';
    echo '<form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><div class="form-grid">'
       . '<label>Responsable Maintenance<select name="recipient_id" required><option value="">Choisir un compte</option>';
    foreach ($maintUsers as $user) echo '<option value="'.(int)$user['id'].'"'.((int)$request['recipient_id']===(int)$user['id']?' selected':'').'>'.e($user['full_name']).'</option>';
    echo '</select></label><label>Type du BT<select name="bt_type">'.options_list(BT_TYPES,'Corrective').'</select></label>'
       . '<label>Date et heure prévue<input type="datetime-local" name="scheduled_at" required value="'.e($request['desired_start'] ? date('Y-m-d\TH:i',strtotime($request['desired_start'])) : '').'"></label>'
       . '<label>Durée prévue (heures)<input type="number" name="planned_hours" min="0.25" max="99999" step="0.25"></label>'
       . form_field('Prestataire','supplier','',['attrs'=>'maxlength="120"'])
       . '</div><div class="form-actions"><button class="btn primary" name="action" value="approve"'.(!$maintUsers?' disabled':'').'>Accepter et créer le BT</button></div></form>'
       . '<form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><label>Motif de refus<textarea name="decision_note" required maxlength="4000" rows="3"></textarea></label>'
       . '<button class="btn danger" name="action" value="reject">Refuser la demande</button></form></section>';
}

if ($request['bt_id']) {
    echo '<section class="panel"><div class="panel-head"><h2>'.e(workflow_ref('BT',(int)$request['bt_id'])).'</h2>'
       . workflow_badge($request['bt_status'] ?? 'Planifié')
       . '<a class="btn" href="work_order_view.php?id='.(int)$request['bt_id'].'">Ouvrir le BT →</a>'
       . '<a class="btn" href="intervention_pdf.php?id='.$id.'&amp;type=bt">PDF BT</a></div>'
       . '<p>'.e($request['bt_type'] ?? 'Corrective').' · '.e($request['technician_name'] ?? '—').' · '.e(fr_datetime($request['scheduled_at'])).'</p>';
    if (is_maintenance_manager() && $request['bt_status']==='Planifié') {
        $maintUsers=db()->query("SELECT id,full_name FROM users WHERE role='chef_maintenance' AND active=1 ORDER BY full_name")->fetchAll();
        echo '<form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><div class="form-grid"><label>Responsable Maintenance<select name="recipient_id" required>';
        foreach ($maintUsers as $user) echo '<option value="'.(int)$user['id'].'"'.((int)$request['technician_id']===(int)$user['id']?' selected':'').'>'.e($user['full_name']).'</option>';
        echo '</select></label><label>Nouvelle date<input type="datetime-local" name="scheduled_at" required value="'.e(date('Y-m-d\TH:i',strtotime($request['scheduled_at']))).'"></label></div>'
            .'<button class="btn" name="action" value="reschedule">Modifier la planification</button></form>';
    }
    echo '</section>';
}

if (is_service_manager() && (int)$request['service_id']===(int)user_service_id()
    && $request['status']==='Terminée') {
    echo '<section class="panel"><h2>Validation du service</h2><form method="post">'.csrf_field()
      .'<input type="hidden" name="id" value="'.$id.'"><label>Commentaire de validation<textarea name="validation_note" maxlength="4000"></textarea></label>'
      .'<button class="btn primary" name="action" value="validate_start">Envoyer en validation</button></form></section>';
} elseif (is_service_manager() && (int)$request['service_id']===(int)user_service_id()
    && $request['status']==='En cours de validation') {
    echo '<section class="panel"><h2>Valider les travaux</h2><form method="post">'.csrf_field()
      .'<input type="hidden" name="id" value="'.$id.'"><label>Commentaire<textarea name="validation_note" maxlength="4000"></textarea></label>'
      .'<button class="btn primary" name="action" value="validate">Valider la demande</button></form></section>';
}

echo '<section class="panel"><h2>Historique de la demande</h2>';
if (!$steps) echo '<p class="empty">Aucune étape enregistrée.</p>';
else {
    echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Étape</th><th>Par</th><th>Note</th></tr></thead><tbody>';
    foreach ($steps as $step) echo '<tr><td>'.e(fr_datetime($step['step_date'])).'</td><td>'.workflow_badge($step['step_status']).'</td>'
        .'<td>'.e($step['author_name'] ?: '—').'</td><td>'.e($step['note'] ?: '—').'</td></tr>';
    echo '</tbody></table></div>';
}
echo '</section>';
page_end();
