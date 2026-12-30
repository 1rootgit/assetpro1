<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require_workflow();

$btId=(int)($_GET['id'] ?? $_POST['id'] ?? 0);
$st=db()->prepare('SELECT b.*,d.id di_id,d.status di_status,d.requester_id,d.service_id,d.equipment_id,d.description di_description,
    e.name equipment_name,e.asset_code,f.name family_name,s.name service_name,u.full_name technician_name
    FROM work_orders b JOIN intervention_requests d ON d.id=b.request_id JOIN equipment e ON e.id=d.equipment_id
    JOIN equipment_families f ON f.id=e.family_id
    LEFT JOIN services s ON s.id=d.service_id LEFT JOIN users u ON u.id=COALESCE(b.main_technician_id,b.technician_id)
    WHERE b.id=?');
$st->execute([$btId]);
$bt=$st->fetch();
if (!$bt) abort(404,'Bon de travail introuvable.');
$userRole2=user_role(); $myService2=user_service_id() ?? 0;
$canViewBt=$has_global_scope
    || ($userRole2==='chef_service' && (int)$bt['service_id']===$myService2)
    || ($userRole2==='technicien' && ((int)$bt['technician_id']===current_user()['id'] || (int)$bt['main_technician_id']===current_user()['id'] || (int)$bt['service_id']===$myService2));
if (!$canViewBt) abort(403,'Accès refusé.');
$errors=[];

$parseDate=static function(string $value): ?DateTimeImmutable {
    if ($value==='') return null;
    $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value);
    return $d && $d->format('Y-m-d\TH:i')===$value && valid_date($d->format('Y-m-d')) ? $d : null;
};

if (is_post()) {
    $action=post_str('action');
    $canAct=$has_global_scope || $userRole2==='technicien';
    if (!$canAct) abort(403,'Action réservée au Chef de service Maintenance ou au Technicien.');
    $pdo=db();
    $pdo->beginTransaction();
    try {
        $st=$pdo->prepare('SELECT * FROM work_orders WHERE id=? FOR UPDATE');
        $st->execute([$btId]);
        $lockedBt=$st->fetch();
        $st=$pdo->prepare('SELECT * FROM intervention_requests WHERE id=? FOR UPDATE');
        $st->execute([(int)$bt['di_id']]);
        $lockedDi=$st->fetch();
        if (!$lockedBt || !$lockedDi) abort(404,'Bon de travail introuvable.');

        if ($action==='start' && is_maintenance_manager() && $lockedBt['status']==='Planifié' && $lockedDi['status']==='Convertie en BT') {
            $pdo->prepare("UPDATE work_orders SET status='En cours',main_technician_id=? WHERE id=?")
                ->execute([current_user()['id'],$btId]);
            $pdo->prepare("UPDATE equipment SET status='En maintenance' WHERE id=? AND status='En service'")
                ->execute([$lockedDi['equipment_id']]);
            di_transition_in_transaction($pdo,$lockedDi,'Engagée',(int)current_user()['id'],'Début des travaux.');
            $pdo->prepare('INSERT INTO bt_activities(bt_id,technician_id,start_dt,comment) VALUES(?,?,NOW(),?)')
                ->execute([$btId,current_user()['id'],'Début du bon de travail.']);
            $st=$pdo->prepare('INSERT INTO maintenance(bt_id,linked_bt,equipment_id,intervention_date,intervention_type,description,provider,cost,status,created_by)
                VALUES(?,1,?,CURDATE(),?,?,?,0,?,?)');
            $maintType=in_array($lockedBt['bt_type'],MAINT_TYPES,true) ? $lockedBt['bt_type'] : 'Corrective';
            $st->execute([$btId,$lockedDi['equipment_id'],$maintType,$lockedDi['description'],current_user()['full_name'],'En cours',current_user()['id']]);
            $maintenanceId=(int)$pdo->lastInsertId();
            $pdo->prepare('UPDATE work_orders SET maintenance_id=? WHERE id=?')->execute([$maintenanceId,$btId]);

        } elseif ($action==='activity' && $lockedBt['status']==='En cours') {
            $organe=(int)($_POST['organe_id'] ?? 0);
            $symptom=post_str('symptom_code');
            $startValue=post_str('start_dt');
            $endValue=post_str('end_dt');
            $comment=post_str('comment');
            $start=$parseDate($startValue);
            $end=$parseDate($endValue);
            if ($startValue!=='' && !$start) $errors[]='Début d’activité invalide.';
            if ($endValue!=='' && !$end) $errors[]='Fin d’activité invalide.';
            if ($start && $end && $end<=$start) $errors[]='La fin d’activité doit suivre son début.';
            if ($symptom!=='' && !array_key_exists($symptom,SYMPTOM_CODES)) $errors[]='Code symptomatique invalide.';
            if (mb_strlen($comment)>4000) $errors[]='Commentaire limité à 4 000 caractères.';
            if ($organe) {
                $st=$pdo->prepare('SELECT id FROM organes WHERE id=? AND equipment_id=? AND active=1');
                $st->execute([$organe,$lockedDi['equipment_id']]);
                if (!$st->fetchColumn()) $errors[]='Cet organe n’appartient pas à l’équipement de la DI.';
            }
            if (!$errors) {
                bt_activity_add($btId,(int)current_user()['id'],$organe ?: null,
                    $start?->format('Y-m-d H:i:s'),$end?->format('Y-m-d H:i:s'),$symptom ?: null,$comment);
            }

        } elseif ($action==='finish' && is_maintenance_manager() && $lockedBt['status']==='En cours' && $lockedDi['status']==='Engagée') {
            $report=post_str('report');
            $costText=post_str('cost');
            $downtimeText=post_str('downtime_hours');
            $supplier=post_str('supplier');
            if ($report==='' || mb_strlen($report)>4000) $errors[]='Saisissez un compte rendu de 4 000 caractères maximum.';
            $cost=0.0;
            if ($costText!=='') {
                if (!is_numeric($costText) || (float)$costText<0 || (float)$costText>999999999999) $errors[]='Coût invalide.';
                else $cost=(float)$costText;
            }
            $downtime=null;
            if ($downtimeText!=='') {
                if (!is_numeric($downtimeText) || (float)$downtimeText<0 || (float)$downtimeText>99999) $errors[]='Durée d’arrêt invalide.';
                else $downtime=(float)$downtimeText;
            }
            if (mb_strlen($supplier)>120) $errors[]='Prestataire limité à 120 caractères.';
            if (!$errors) {
                $pdo->prepare("UPDATE work_orders SET status='Terminé',report=?,cost=?,downtime_hours=?,supplier=?,completed_at=NOW() WHERE id=?")
                    ->execute([$report,$cost,$downtime,nn($supplier),$btId]);
                $maintenanceDescription=mb_substr($lockedDi['description']."\nCompte rendu : ".$report,0,2000);
                $provider=nn($supplier) ?: $bt['technician_name'];
                if ($lockedBt['maintenance_id']) {
                    $st=$pdo->prepare('UPDATE maintenance SET status=?,description=?,cost=?,provider=?,linked_bt=1,bt_id=? WHERE id=?');
                    $st->execute(['Terminée',$maintenanceDescription,$cost,$provider,$btId,$lockedBt['maintenance_id']]);
                } else {
                    $maintType=in_array($lockedBt['bt_type'],MAINT_TYPES,true) ? $lockedBt['bt_type'] : 'Corrective';
                    $st=$pdo->prepare('INSERT INTO maintenance(bt_id,linked_bt,equipment_id,intervention_date,intervention_type,description,provider,cost,status,created_by)
                        VALUES(?,1,?,CURDATE(),?,?,?,?,?,?)');
                    $st->execute([$btId,$lockedDi['equipment_id'],$maintType,$maintenanceDescription,$provider,$cost,'Terminée',current_user()['id']]);
                }
                $end=date('Y-m-d H:i:s');
                $st=$pdo->prepare('SELECT id,start_dt FROM bt_activities WHERE bt_id=? AND end_dt IS NULL ORDER BY id DESC LIMIT 1');
                $st->execute([$btId]);
                $openActivity=$st->fetch();
                if ($openActivity && $openActivity['start_dt']) {
                    $start=new DateTimeImmutable($openActivity['start_dt']);
                    $finish=new DateTimeImmutable($end);
                    $hours=round(max(0,$finish->getTimestamp()-$start->getTimestamp())/3600,2);
                    $pdo->prepare('UPDATE bt_activities SET end_dt=?,computed_hours=? WHERE id=?')
                        ->execute([$end,$hours,$openActivity['id']]);
                }
                di_transition_in_transaction($pdo,$lockedDi,'Terminée',(int)current_user()['id'],$report);
            }

        } elseif ($action==='close' && is_maintenance_manager() && $lockedBt['status']==='Terminé' && $lockedDi['status']==='Validée') {
            $pdo->prepare("UPDATE work_orders SET status='Clôturée' WHERE id=?")->execute([$btId]);
            di_transition_in_transaction($pdo,$lockedDi,'Clôturée',(int)current_user()['id'],post_str('close_note') ?: null);
            if ($lockedBt['maintenance_id']) $pdo->prepare('UPDATE maintenance SET linked_bt=1 WHERE id=?')->execute([$lockedBt['maintenance_id']]);
            $pdo->prepare("UPDATE equipment SET status='En service' WHERE id=? AND status='En maintenance'")
                ->execute([$lockedDi['equipment_id']]);

        } else {
            $errors[]='Cette action n’est pas disponible pour le statut actuel.';
        }

        if ($errors) $pdo->rollBack();
        else {
            $pdo->commit();
            flash('Bon de travail mis à jour.');
            redirect('work_order_view.php?id='.$btId);
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

$st=db()->prepare('SELECT b.*,d.id di_id,d.status di_status,d.requester_id,d.service_id,d.equipment_id,d.description di_description,
    e.name equipment_name,e.asset_code,f.name family_name,s.name service_name,u.full_name technician_name
    FROM work_orders b JOIN intervention_requests d ON d.id=b.request_id JOIN equipment e ON e.id=d.equipment_id
    JOIN equipment_families f ON f.id=e.family_id
    LEFT JOIN services s ON s.id=d.service_id LEFT JOIN users u ON u.id=COALESCE(b.main_technician_id,b.technician_id)
    WHERE b.id=?');
$st->execute([$btId]);
$bt=$st->fetch();
$activities=bt_activities($btId);
$summary=bt_hours_summary($btId);
$st=db()->prepare('SELECT id,name,code FROM organes WHERE equipment_id=? AND active=1 ORDER BY name');
$st->execute([$bt['equipment_id']]);
$organs=$st->fetchAll();

page_start('Bon de travail','workorders');
page_header('Maintenance',workflow_ref('BT',$btId),$bt['equipment_name'],
    '<a class="btn" href="work_orders.php">← Liste</a><a class="btn" href="intervention_view.php?id='.(int)$bt['di_id'].'">Ouvrir la DI →</a>'
    .'<a class="btn" href="intervention_pdf.php?id='.(int)$bt['di_id'].'&amp;type=bt">PDF BT</a>');
foreach ($errors as $error) echo '<div class="notice error">'.e($error).'</div>';

echo '<section class="panel"><div class="panel-head"><h2>Informations du BT</h2>'.workflow_badge($bt['status']).'</div><div class="workflow-details">';
foreach ([
    'Demande associée'=>workflow_ref('DI',(int)$bt['di_id']),
    'Service'=>$bt['service_name'] ?: '—',
    'Équipement'=>($bt['asset_code'] ? $bt['asset_code'].' · ' : '').$bt['equipment_name'],
    'Famille d’équipement'=>$bt['family_name'],
    'Type'=>$bt['bt_type'],
    'Responsable Maintenance'=>$bt['technician_name'] ?: '—',
    'Planifié le'=>fr_datetime($bt['scheduled_at']),
    'Durée prévue'=>$bt['planned_hours']!==null?number_format((float)$bt['planned_hours'],2,',',' ').' h':'—',
    'Durée réelle'=>number_format($summary['actual'],2,',',' ').' h',
    'Durée d’arrêt'=>$bt['downtime_hours']!==null?number_format((float)$bt['downtime_hours'],2,',',' ').' h':'—',
    'Prestataire'=>$bt['supplier'] ?: '—',
    'Coût'=>money($bt['cost']),
] as $label=>$value) echo '<div><small>'.e($label).'</small><b>'.e($value).'</b></div>';
echo '</div><h3>Description de la DI</h3><p class="workflow-text">'.e($bt['di_description']).'</p>';
if ($bt['report']) echo '<h3>Compte rendu</h3><p class="workflow-text">'.e($bt['report']).'</p>';
echo '</section>';

if (is_maintenance_manager() && $bt['status']==='Terminé' && $bt['di_status']==='Validée') {
    echo '<section class="panel"><h2>Clôture du BT</h2><p class="sub">Le service a validé les travaux. Vous pouvez clôturer le bon de travail.</p>'
       .'<form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.$btId.'">'
       .'<label>Note de clôture<textarea name="close_note" rows="3" maxlength="4000"></textarea></label>'
       .'<button class="btn primary" name="action" value="close">Clôturer le BT</button></form></section>';
}

if (is_maintenance_manager() && $bt['status']==='Planifié') {
    echo '<section class="panel"><h2>Démarrage</h2><form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.$btId.'">'
        .'<button class="btn primary" name="action" value="start">Démarrer les travaux</button></form></section>';
}

if ($bt['status']==='En cours') {
    echo '<section class="panel"><h2>Ajouter une activité</h2><form method="post" class="form-grid">'.csrf_field()
       .'<input type="hidden" name="id" value="'.$btId.'">'
       .'<label>Organe<select name="organe_id"><option value="">— Aucun —</option>';
    foreach ($organs as $organe) echo '<option value="'.(int)$organe['id'].'">'.e(($organe['code']?$organe['code'].' · ':'').$organe['name']).'</option>';
    echo '</select></label><label>Symptôme<select name="symptom_code">'.options(SYMPTOM_CODES,'','— Non précisé —').'</select></label>'
       .form_field('Début','start_dt','',['type'=>'datetime-local'])
       .form_field('Fin','end_dt','',['type'=>'datetime-local'])
       .'<label class="wide">Commentaire<textarea name="comment" rows="3" maxlength="4000"></textarea></label>'
       .'<div class="form-actions wide"><button class="btn" name="action" value="activity">Ajouter l’activité</button></div></form></section>'
       .'<section class="panel"><h2>Terminer les travaux</h2><form method="post" class="form-grid">'.csrf_field()
       .'<input type="hidden" name="id" value="'.$btId.'">'
       .'<label class="wide">Compte rendu<textarea name="report" rows="5" required maxlength="4000"></textarea></label>'
       .form_field('Coût (DA)','cost','',['type'=>'number','attrs'=>'min="0" step="0.01"'])
       .form_field('Durée d’arrêt (heures)','downtime_hours','',['type'=>'number','attrs'=>'min="0" max="99999" step="0.25"'])
       .form_field('Prestataire','supplier',(string)$bt['supplier'],['attrs'=>'maxlength="120"'])
       .'<div class="form-actions wide"><button class="btn primary" name="action" value="finish">Terminer les travaux</button></div></form></section>';
}

echo '<section class="panel"><div class="panel-head"><h2>Activités du bon de travail</h2><span>'.number_format($summary['actual'],2,',',' ').' h</span></div>';
if (!$activities) echo '<p class="empty">Aucune activité enregistrée.</p>';
else {
    echo '<div class="table-wrap"><table><thead><tr><th>Début</th><th>Fin</th><th>Intervenant</th><th>Organe</th><th>Symptôme</th><th>Durée</th><th>Commentaire</th></tr></thead><tbody>';
    foreach ($activities as $activity) {
        $symptom=SYMPTOM_CODES[$activity['symptom_code'] ?? ''] ?? ($activity['symptom_code'] ?? '—');
        echo '<tr><td>'.e(fr_datetime($activity['start_dt'])).'</td><td>'.e(fr_datetime($activity['end_dt'])).'</td>'
            .'<td>'.e($activity['technician_name'] ?: '—').'</td><td>'.e($activity['organe_name'] ?: '—').'</td>'
            .'<td>'.e($symptom ?: '—').'</td><td>'.($activity['computed_hours']!==null?e(number_format((float)$activity['computed_hours'],2,',',' ').' h'):'—').'</td>'
            .'<td>'.e($activity['comment'] ?: '—').'</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</section>';
page_end();
