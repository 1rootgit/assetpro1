<?php
function logged_in(): bool
{
    return !empty($_SESSION['user']['id']);
}

function current_user(): array
{
    return $_SESSION['user'] ?? [];
}

function user_role(): string
{
    return (string)(current_user()['role'] ?? '');
}

function is_admin(): bool
{
    return user_role() === 'admin_it';
}

function is_maintenance_manager(): bool
{
    return user_role() === 'chef_maintenance';
}

function is_service_manager(): bool
{
    return user_role() === 'chef_service';
}

function has_global_scope(): bool
{
    return is_admin() || is_maintenance_manager();
}

function user_role_label(string $role): string
{
    return [
        'admin_it' => 'Administrateur IT',
        'chef_maintenance' => 'Chef de service Maintenance',
        'chef_service' => 'Chef de service',
        'technicien'   => 'Technicien',
    ][$role] ?? $role;
}

/** Service id of the logged-in user (null for global roles or unassigned chefs). */
function user_service_id(): ?int
{
    $s = current_user()['service_id'] ?? null;
    return $s !== null ? (int)$s : null;
}

/** A chef de service without an assignment sees no department equipment. */
function is_unassigned_manager(): bool
{
    return logged_in() && is_service_manager() && user_service_id() === null;
}

function logout_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Must be called at the top of every protected page.
 * Reloads the user row on each request so role / service / deactivation apply immediately.
 */
function require_login(): void
{
    if (!logged_in()) redirect('login.php');
    $st = db()->prepare('SELECT u.id,u.username,u.full_name,u.role,u.service_id,u.active,s.name AS service_name
                         FROM users u LEFT JOIN services s ON s.id=u.service_id WHERE u.id=?');
    $st->execute([(int)$_SESSION['user']['id']]);
    $u = $st->fetch();
    if (!$u || !$u['active']) {
        logout_session();
        redirect('login.php');
    }
    $_SESSION['user'] = [
        'id'           => (int)$u['id'],
        'username'     => $u['username'],
        'full_name'    => $u['full_name'],
        'role'         => $u['role'],
        'service_id'   => $u['service_id'] !== null ? (int)$u['service_id'] : null,
        'service_name' => $u['service_name'],
    ];
    sync_notifications();
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) abort(403, 'Accès réservé à l’Administrateur IT.');
}

/** Global roles can access any service. Chef de service is limited to their own. */
function can_access_service(?int $serviceId): bool
{
    if (has_global_scope()) return true;
    return $serviceId !== null && (int)(current_user()['service_id'] ?? 0) === $serviceId;
}

/** SQL fragment + params restricting a service-scoped role to their department. */
function scope_sql(string $alias = 'e'): array
{
    if (has_global_scope()) return ['', []];
    return [" AND {$alias}.service_id = ?", [(int)(current_user()['service_id'] ?? 0)]];
}

/** Fetch one equipment row the current user may access, or abort. */
function load_equipment(int $id, string $columns = 'e.*'): array
{
    $st = db()->prepare("SELECT $columns FROM equipment e WHERE e.id=?");
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) abort(404, 'Équipement introuvable.');
    if (!can_access_service($row['service_id'] === null ? null : (int)$row['service_id'])) abort(403, 'Accès refusé.');
    return $row;
}

function get_services(): array
{
    return db()->query('SELECT id,name FROM services ORDER BY name')->fetchAll();
}

function get_categories(): array
{
    return db()->query('SELECT id,name,is_vehicle FROM categories ORDER BY name')->fetchAll();
}
