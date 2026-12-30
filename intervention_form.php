<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();
require_workflow();
if (!is_service_manager()) abort(403, 'Seul un Chef de service peut créer une demande.');

$serviceId = user_service_id();
if ($serviceId === null) abort(403, 'Votre compte n’est rattaché à aucun service.');

$st = db()->prepare("SELECT e.id,e.asset_code,e.name,f.name family_name FROM equipment e
    JOIN equipment_families f ON f.id=e.family_id
    WHERE e.service_id=? AND e.status<>'Archivé' ORDER BY e.name");
$st->execute([$serviceId]);
$equipment = $st->fetchAll();
$allowed = array_map('intval', array_column($equipment, 'id'));

$st = db()->prepare('SELECT o.id,o.equipment_id,o.name,o.code FROM organes o
    JOIN equipment e ON e.id=o.equipment_id WHERE e.service_id=? AND o.active=1 ORDER BY e.name,o.name');
$st->execute([$serviceId]);
$organs = $st->fetchAll();

$recipients = db()->query("SELECT id,full_name FROM users WHERE role='chef_maintenance' AND active=1 ORDER BY full_name")->fetchAll();
$errors = [];
$values = [
    'equipment_id'=>(int)($_POST['equipment_id'] ?? $_GET['equipment_id'] ?? 0),
    'priority'=>post_str('priority') ?: 'Normale',
    'symptom_code'=>post_str('symptom_code'),
    'rubrique'=>post_str('rubrique'),
    'organe_id'=>(int)($_POST['organe_id'] ?? 0),
    'equipment_state'=>post_str('equipment_state'),
    'description'=>post_str('description'),
    'observation'=>post_str('observation'),
    'request_comment'=>post_str('request_comment'),
    'incident_start'=>post_str('incident_start'),
    'desired_start'=>post_str('desired_start'),
    'desired_end'=>post_str('desired_end'),
    'recipient_id'=>(int)($_POST['recipient_id'] ?? 0),
];

$toSqlDate = static function (string $v): ?string {
    if ($v === '') return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v);
    return $d && $d->format('Y-m-d\TH:i') === $v ? $d->format('Y-m-d H:i:s') : null;
};

if (is_post()) {
    if (!in_array($values['equipment_id'], $allowed, true)) $errors[] = 'Sélectionnez un équipement de votre service.';
    if (!in_array($values['priority'], DI_PRIORITIES, true)) $errors[] = 'Priorité invalide.';
    if ($values['symptom_code'] !== '' && !array_key_exists($values['symptom_code'], SYMPTOM_CODES)) $errors[] = 'Code symptomatique invalide.';
    if ($values['rubrique'] !== '' && !array_key_exists($values['rubrique'], RUBRIQUES)) $errors[] = 'Rubrique invalide.';
    if ($values['equipment_state'] !== '' && !in_array($values['equipment_state'], ['En service','En panne','À l’arrêt','Dégradé'], true)) {
        $errors[] = 'État de l’équipement invalide.';
    }
    if ($values['description'] === '' || mb_strlen($values['description']) > 4000) $errors[] = 'Décrivez le problème en 4 000 caractères maximum.';
    if (mb_strlen($values['observation']) > 4000 || mb_strlen($values['request_comment']) > 4000) {
        $errors[] = 'Observation et commentaire sont limités à 4 000 caractères chacun.';
    }

    $incidentSql = $toSqlDate($values['incident_start']);
    $desiredStartSql = $toSqlDate($values['desired_start']);
    $desiredEndSql = $toSqlDate($values['desired_end']);
    foreach ([
        'incident_start'=>$incidentSql,
        'desired_start'=>$desiredStartSql,
        'desired_end'=>$desiredEndSql,
    ] as $key=>$value) {
        if ($values[$key] !== '' && $value === null) $errors[] = 'Une date ou heure saisie est invalide.';
    }
    if ($values['desired_start'] !== '' && $values['desired_end'] !== '' && $values['desired_end'] < $values['desired_start']) {
        $errors[] = 'La fin souhaitée ne peut pas précéder le début souhaité.';
    }

    if ($values['recipient_id'] && !in_array($values['recipient_id'], array_map('intval', array_column($recipients, 'id')), true)) {
        $errors[] = 'Destinataire Maintenance invalide.';
    }
    if ($values['organe_id']) {
        $validOrgane = false;
        foreach ($organs as $organe) {
            if ((int)$organe['id'] === $values['organe_id'] && (int)$organe['equipment_id'] === $values['equipment_id']) {
                $validOrgane = true;
                break;
            }
        }
        if (!$validOrgane) $errors[] = 'L’organe sélectionné ne correspond pas à cet équipement.';
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT INTO intervention_requests(
                equipment_id,service_id,requester_id,emitter_id,recipient_id,description,priority,
                symptom_code,rubrique,organe_id,equipment_state,observation,request_comment,
                incident_start,desired_start,desired_end,status
            ) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $st->execute([
                $values['equipment_id'],$serviceId,current_user()['id'],current_user()['id'],
                $values['recipient_id'] ?: null,$values['description'],$values['priority'],
                $values['symptom_code'] ?: null,$values['rubrique'] ?: null,$values['organe_id'] ?: null,
                $values['equipment_state'] ?: null,$values['observation'] ?: null,$values['request_comment'] ?: null,
                $incidentSql,$desiredStartSql,$desiredEndSql,'Soumise',
            ]);
            $requestId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO intervention_steps(request_id,step_status,author_id,note) VALUES(?,?,?,?)')
                ->execute([$requestId,'Soumise',current_user()['id'],'Création de la demande']);
            $target = $values['recipient_id'] ? [$values['recipient_id']] : workflow_manager_ids();
            workflow_notify($target,$requestId,'Nouvelle demande '.workflow_ref('DI',$requestId),
                'Une demande d’intervention du service '.(current_user()['service_name'] ?? '').' attend votre traitement.');
            $pdo->commit();
            flash('Demande envoyée au service Maintenance.');
            redirect('intervention_view.php?id='.$requestId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}

$selectedEquipment = $values['equipment_id'];
$selectedOrgans = array_values(array_filter($organs, fn($o)=>(int)$o['equipment_id']===$selectedEquipment));
page_start('Nouvelle demande','requests');
page_header('Maintenance','Nouvelle demande d’intervention','Service · '.(current_user()['service_name'] ?? '—'),
    '<a class="btn" href="interventions.php">← Retour</a>');
foreach ($errors as $error) echo '<div class="notice error">'.e($error).'</div>';
if (!$recipients) echo '<div class="notice warn">Aucun Chef de service Maintenance actif. La demande sera enregistrée, mais aucun compte ne recevra la notification.</div>';

echo '<form method="post" class="panel">'.csrf_field().'<div class="form-grid">';
echo '<label>Équipement <i class="req">*</i><select required name="equipment_id" id="di-equipment"><option value="">Choisir un équipement</option>';
foreach ($equipment as $item) {
    echo '<option value="'.(int)$item['id'].'"'.((int)$item['id']===$selectedEquipment?' selected':'').'>'.e(($item['asset_code'] ? $item['asset_code'].' · ' : '').$item['name'].' · Famille : '.$item['family_name']).'</option>';
}
echo '</select></label>';
echo '<label>Priorité<select name="priority">'.options_list(DI_PRIORITIES,$values['priority']).'</select></label>';
echo '<label>Code symptomatique<select name="symptom_code">'.options(SYMPTOM_CODES,$values['symptom_code'],'— Non précisé —').'</select></label>';
echo '<label>Rubrique<select name="rubrique">'.options(RUBRIQUES,$values['rubrique'],'— Non précisée —').'</select></label>';
echo '<label>Organe concerné<select name="organe_id" id="di-organe"><option value="">— Aucun organe —</option>';
foreach ($organs as $organe) {
    $label=($organe['code'] ? $organe['code'].' · ' : '').$organe['name'];
    echo '<option data-equipment="'.(int)$organe['equipment_id'].'" value="'.(int)$organe['id'].'"'
        . ((int)$organe['id']===$values['organe_id']?' selected':'')
        . ((int)$organe['equipment_id']!==$selectedEquipment?' hidden':'').'>'.e($label).'</option>';
}
echo '</select></label>';
echo '<label>État de l’équipement<select name="equipment_state">'.options_list(['En service','En panne','À l’arrêt','Dégradé'],$values['equipment_state'],'— Non précisé —').'</select></label>';
echo '<label>Destinataire Maintenance<select name="recipient_id">'.options(array_column($recipients,'full_name','id'),$values['recipient_id'],'— Équipe Maintenance —').'</select></label>';
echo form_field('Début de l’incident','incident_start',$values['incident_start'],['type'=>'datetime-local']);
echo form_field('Début souhaité','desired_start',$values['desired_start'],['type'=>'datetime-local']);
echo form_field('Fin souhaitée','desired_end',$values['desired_end'],['type'=>'datetime-local']);
echo '<label class="wide">Description du problème <i class="req">*</i><textarea name="description" rows="5" maxlength="4000" required>'.e($values['description']).'</textarea></label>';
echo '<label class="wide">Observation<textarea name="observation" rows="3" maxlength="4000">'.e($values['observation']).'</textarea></label>';
echo '<label class="wide">Commentaire<textarea name="request_comment" rows="3" maxlength="4000">'.e($values['request_comment']).'</textarea></label>';
echo '</div><div class="form-actions"><button class="btn primary"'.(!$equipment?' disabled':'').'>Envoyer la demande</button></div></form>';
page_end([], <<<'JS'
(function(){
  var eq=document.getElementById('di-equipment'),org=document.getElementById('di-organe');
  if(!eq||!org)return;
  function sync(){
    var chosen=eq.value,valid=false;
    Array.prototype.forEach.call(org.options,function(o){
      if(!o.value)return;
      var show=o.dataset.equipment===chosen;
      o.hidden=!show;
      if(!show&&o.selected)o.selected=false;
      if(show&&o.selected)valid=true;
    });
    if(!valid)org.value='';
  }
  eq.addEventListener('change',sync);sync();
})();
JS);
