<?php
/* ------------------------------------------------------------------ */
/* Constants                                                           */
/* ------------------------------------------------------------------ */

const EQUIPMENT_STATUSES = ['En service', 'En maintenance', 'Hors service', 'Manquant'];
const MAINT_TYPES        = ['Préventive', 'Corrective', 'Réparation', 'Contrôle', 'Vidange'];
const MAINT_STATUSES     = ['Terminée', 'En cours', 'En attente'];

/* ------------------------------------------------------------------ */
/* DI / BT constants (DIMO Maint OM)                                  */
/* ------------------------------------------------------------------ */

const DI_STATUSES = [
  'Soumise', 'Acceptée', 'Convertie en BT', 'Engagée', 'Terminée',
  'En cours de validation', 'Validée', 'Clôturée', 'Refusée',
];

const BT_TYPES = ['Corrective', 'Préventive', 'Réparation', 'Contrôle'];

const SYMPTOM_CODES = [
  'PAN'  => 'Panne mécanique',
  'FUE'  => 'Fuite',
  'USU'  => 'Usure naturelle',
  'ELE'  => 'Pan­ne électrique',
  'CLI'  => 'Climatisation / chauffage',
  'CAR'  => 'Carrosserie',
  'PNE'  => 'Pneumatique',
  'FRE'  => 'Freinage',
  'DIR'  => 'Direction',
  'AUT'  => 'Autre',
];

const RUBRIQUES = [
  'MÉC' => 'Mécanique',
  'ÉLÉ' => 'Électricité',
  'CAR' => 'Carrosserie',
  'CLI' => 'Climatisation',
  'PNE' => 'Pneumatique',
  'FRE' => 'Freinage',
  'GEN' => 'Général',
];

const ALERT_SOON_DAYS   = 30;    // "À venir" window (days)
const ALERT_URGENT_DAYS = 7;     // "Urgent" window (days)
const OIL_KM_SOON       = 1000;  // oil change alert when this many km remain
const OIL_KM_URGENT     = 300;

const PER_PAGE = 25;

/* ------------------------------------------------------------------ */
/* Request / response                                                  */
/* ------------------------------------------------------------------ */

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

/** Trimmed string from $_POST. */
function post_str(string $key): string
{
    return trim((string)($_POST[$key] ?? ''));
}

/** null when empty. */
function nn(?string $v): ?string
{
    return ($v === null || $v === '') ? null : $v;
}

function abort(int $code, string $message): never
{
    http_response_code($code);
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . $code . ' — ' . e(APP_NAME) . '</title><link rel="stylesheet" href="assets/style.css"></head>'
       . '<body class="plain"><div class="abort"><span class="abort-code">' . $code . '</span><p>' . e($message) . '</p>'
       . '<a class="btn" href="dashboard.php">Retour au tableau de bord</a></div></body></html>';
    exit;
}

/* ------------------------------------------------------------------ */
/* Flash messages & CSRF                                               */
/* ------------------------------------------------------------------ */

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['message' => $message, 'type' => $type];
}

function pull_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals((string)($_SESSION['csrf'] ?? ''), $sent)) {
        http_response_code(419);
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Session expirée. Rechargez la page.']);
            exit;
        }
        exit('Session expirée. Rechargez la page puis réessayez.');
    }
}

/* ------------------------------------------------------------------ */
/* Dates / formatting                                                  */
/* ------------------------------------------------------------------ */

/** True for a real calendar date (Y-m-d) between 1990 and 2100. */
function valid_date(?string $s): bool
{
    if ($s === null || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return false;
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    if (!$d || $d->format('Y-m-d') !== $s) return false;
    return $s >= '1990-01-01' && $s <= '2100-12-31';
}

function days_until(?string $date): ?int
{
    if (!$date || !valid_date($date)) return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return (int)(new DateTimeImmutable('today'))->diff($d)->format('%r%a');
}

function add_months(string $date, int $months): string
{
    $d     = new DateTimeImmutable($date);
    $day   = (int)$d->format('j');
    $first = $d->modify('first day of +' . $months . ' months');
    return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), min($day, (int)$first->format('t')))->format('Y-m-d');
}

function fr_date(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date('d/m/Y', $t) : $d;
}

function fr_datetime(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date('d/m/Y H:i', $t) : $d;
}

function fr_days(int $n): string
{
    $n = abs($n);
    return $n . ' jour' . ($n > 1 ? 's' : '');
}

function fr_km(int $n): string
{
    return number_format($n, 0, ',', ' ') . ' km';
}

function money($n): string
{
    return number_format((float)$n, 2, ',', ' ') . ' DA';
}

/* ------------------------------------------------------------------ */
/* URLs & codes                                                        */
/* ------------------------------------------------------------------ */

/** Public base URL of the app, no trailing slash (used in QR codes). */
function app_base_url(): string
{
    if (APP_BASE_URL !== '') return rtrim(APP_BASE_URL, '/');
    $https  = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir    = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
}

/** Inventory code derived from the row id: unique by construction. */
function asset_code_for(int $equipmentId): string
{
    return 'AP-' . str_pad((string)$equipmentId, 5, '0', STR_PAD_LEFT);
}

/* ------------------------------------------------------------------ */
/* Pagination                                                          */
/* ------------------------------------------------------------------ */

/** @return array{0:int,1:int,2:int} page, pages, offset */
function paginate(int $total, int $per = PER_PAGE): array
{
    $pages = max(1, (int)ceil($total / $per));
    $page  = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    return [$page, $pages, ($page - 1) * $per];
}

function page_url(int $page): string
{
    $qs = $_GET;
    $qs['page'] = $page;
    return basename($_SERVER['SCRIPT_NAME']) . '?' . http_build_query($qs);
}

function render_pagination(int $total, int $page, int $per = PER_PAGE): void
{
    $pages = max(1, (int)ceil($total / $per));
    if ($pages <= 1) return;
    echo '<nav class="pagination"><span class="info">' . (($page - 1) * $per + 1) . '–' . min($total, $page * $per) . ' sur ' . $total . '</span>';
    if ($page > 1) echo '<a href="' . e(page_url($page - 1)) . '">‹ Précédent</a>';
    $start = max(1, $page - 2);
    $end   = min($pages, $page + 2);
    if ($start > 1) echo '<a href="' . e(page_url(1)) . '">1</a>' . ($start > 2 ? '<span>…</span>' : '');
    for ($i = $start; $i <= $end; $i++) {
        echo $i === $page ? '<span class="current">' . $i . '</span>' : '<a href="' . e(page_url($i)) . '">' . $i . '</a>';
    }
    if ($end < $pages) echo ($end < $pages - 1 ? '<span>…</span>' : '') . '<a href="' . e(page_url($pages)) . '">' . $pages . '</a>';
    if ($page < $pages) echo '<a href="' . e(page_url($page + 1)) . '">Suivant ›</a>';
    echo '</nav>';
}

/* ------------------------------------------------------------------ */
/* Form helpers                                                        */
/* ------------------------------------------------------------------ */

/** <option> list from [value => label]. */
function options(array $pairs, $selected = '', ?string $placeholder = null): string
{
    $h = $placeholder !== null ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($pairs as $value => $label) {
        $h .= '<option value="' . e($value) . '"' . ((string)$selected === (string)$value ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $h;
}

/** Same list when the value and the label are identical. */
function options_list(array $values, $selected = '', ?string $placeholder = null): string
{
    return options(array_combine($values, $values), $selected, $placeholder);
}

/** <label><input></label>. $o: type, required, wide, attrs (raw, internal use only). */
function form_field(string $label, string $name, $value = '', array $o = []): string
{
    $type = $o['type'] ?? 'text';
    $req  = !empty($o['required']);
    return '<label' . (!empty($o['wide']) ? ' class="wide"' : '') . '>' . e($label) . ($req ? ' <i class="req">*</i>' : '')
         . '<input type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '"' . ($req ? ' required' : '') . ' ' . ($o['attrs'] ?? '') . '></label>';
}

/** Validate an unsigned integer string. Adds an error and returns null if wrong. */
function parse_uint(string $v, string $label, array &$errors, int $max = 9999999): ?int
{
    if ($v === '') return null;
    if (!ctype_digit($v) || (int)$v > $max) {
        $errors[] = "$label doit être un entier positif.";
        return null;
    }
    return (int)$v;
}
