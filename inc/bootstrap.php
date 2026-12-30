<?php
/**
 * Loaded first by every page: config, session, database, helpers, CSRF guard.
 */
require_once dirname(__DIR__) . '/config.php';

date_default_timezone_set(APP_TIMEZONE);
mb_internal_encoding('UTF-8');

session_name('assetpro');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    return $pdo;
}

set_exception_handler(function (Throwable $t): void {
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Erreur</title>'
       . '<body style="font-family:system-ui;max-width:560px;margin:15vh auto;padding:0 20px">'
       . '<h2>Une erreur est survenue</h2>'
       . '<p>Vérifiez que MySQL est démarré, que la base <b>' . htmlspecialchars(DB_NAME) . '</b> est importée et que <code>config.php</code> est correct.</p>';
    if (APP_DEBUG) echo '<pre>' . htmlspecialchars($t->getMessage()) . '</pre>';
    echo '</body>';
});

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/alerts.php';
require_once __DIR__ . '/vehicles.php';
require_once __DIR__ . '/stocktake.php';
require_once __DIR__ . '/workflow.php';
require_once __DIR__ . '/layout.php';

// Every POST request must carry a valid CSRF token.
if (is_post()) csrf_check();
