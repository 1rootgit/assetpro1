<?php
require __DIR__ . '/inc/bootstrap.php';
require_admin();

if (is_post()) {
    $name     = post_str('full_name');
    $username = post_str('username');
    $password = (string)($_POST['password'] ?? '');
    $role     = post_str('role');
    $service  = post_str('service_id') !== '' ? (int)post_str('service_id') : null;

    if ($name === '' || mb_strlen($name) > 150 || !preg_match('/^[a-zA-Z0-9._-]{3,80}$/', $username)
        || strlen($password) < 8 || !in_array($role, ['admin_it', 'chef_maintenance', 'chef_service', 'technicien'], true)) {
        flash('Vérifiez les champs (identifiant : lettres/chiffres/._- ; mot de passe : 8 caractères minimum).', 'error');
        redirect('users.php');
    }
    $validServices = array_map('intval', array_column(get_services(), 'id'));
    if ($role === 'chef_service' && ($service === null || !in_array($service, $validServices, true))) {
        flash('Un chef de service doit être affecté à un service existant.', 'error');
        redirect('users.php');
    }
    try {
        db()->prepare('INSERT INTO users(username,full_name,password_hash,role,service_id) VALUES(?,?,?,?,?)')
            ->execute([$username, $name, password_hash($password, PASSWORD_DEFAULT), $role, $role === 'chef_service' ? $service : null]);
        flash('Compte créé.');
    } catch (PDOException $ex) {
        flash('Ce nom d’utilisateur existe déjà.', 'error');
    }
    redirect('users.php');
}

$users = db()->query('SELECT u.id,u.username,u.full_name,u.role,u.active,s.name service_name FROM users u LEFT JOIN services s ON s.id=u.service_id ORDER BY u.id')->fetchAll();
$services = array_column(get_services(), 'name', 'id');

page_start('Utilisateurs', 'users');
page_header('Accès et autorisations', 'Utilisateurs', 'Créez, modifiez ou désactivez un compte.');

echo '<section class="panel"><h2>Créer un compte</h2><form method="post" class="form-grid">' . csrf_field()
   . form_field('Nom complet', 'full_name', '', ['required' => true, 'attrs' => 'maxlength="150"'])
   . form_field('Nom d’utilisateur', 'username', '', ['required' => true, 'attrs' => 'minlength="3" maxlength="80" autocomplete="off"'])
   . form_field('Mot de passe', 'password', '', ['type' => 'password', 'required' => true, 'attrs' => 'minlength="8" autocomplete="new-password"'])
   . '<label>Rôle<select name="role"><option value="chef_service">Chef de service</option><option value="chef_maintenance">Chef de service Maintenance</option><option value="technicien">Technicien</option><option value="admin_it">Administrateur IT</option></select></label>'
   . '<label>Service affecté<select name="service_id">' . options($services, '', '— Aucun —') . '</select></label>'
   . '<div class="form-actions"><button class="btn primary">Créer le compte</button></div></form></section>';

echo '<section class="panel flush"><div class="panel-head pad"><h2>Comptes existants</h2></div><div class="table-wrap"><table><thead><tr>'
   . '<th>Utilisateur</th><th>Nom complet</th><th>Rôle</th><th>Service</th><th>État</th><th></th></tr></thead><tbody>';
foreach ($users as $u) {
    echo '<tr><td><code>' . e($u['username']) . '</code></td><td>' . e($u['full_name']) . '</td>'
       . '<td>' . e(user_role_label($u['role'])) . '</td>'
       . '<td>' . e($u['service_name'] ?: '—') . '</td>'
       . '<td>' . ($u['active'] ? '<span class="badge b-ok">Actif</span>' : '<span class="badge b-muted">Désactivé</span>') . '</td>'
       . '<td class="right"><a class="link" href="user_edit.php?id=' . (int)$u['id'] . '">Modifier →</a></td></tr>';
}
echo '</tbody></table></div></section>';

page_end([], <<<'JS'
(function(){
  // Only a chef de service is tied to a department.
  var r=document.querySelector('select[name=role]'),s=document.querySelector('select[name=service_id]');
  if(!r||!s)return;
  function sync(){var needsService=r.value==='chef_service';s.disabled=!needsService;if(!needsService)s.value='';s.required=needsService;}
  r.addEventListener('change',sync);sync();
})();
JS);
