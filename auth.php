<?php

date_default_timezone_set('Asia/Manila');
const MAX_UPLOAD_MB = 5;

$on_this_pc = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) && !isset($_SERVER['HTTP_X_FORWARDED_FOR']);
ini_set('display_errors', $on_this_pc ? '1' : '0');
ini_set('log_errors', '1');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

const SESSION_IDLE_SECONDS = 3600;

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)SESSION_IDLE_SECONDS);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    $sess_dir = __DIR__ . '/sessions';
    if (!is_dir($sess_dir)) @mkdir($sess_dir, 0700, true);
    if (is_dir($sess_dir) && is_writable($sess_dir)) {
        if (!is_file($sess_dir . '/.htaccess')) @file_put_contents($sess_dir . '/.htaccess', "Require all denied\n");
        session_save_path($sess_dir);
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
    session_start();
}

if (isset($_SESSION['admin_id']) || isset($_SESSION['student_id'])) {
    if (time() - ($_SESSION['last_seen'] ?? time()) > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash']['login_error'] = 'You were signed out after an hour of inactivity. Please sign in again.';
    } else {
        $_SESSION['last_seen'] = time();
    }
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function input_str(array $source, string $key): string {
    $v = $source[$key] ?? '';
    return is_scalar($v) ? trim((string)$v) : '';
}
function is_valid_name(string $name): bool {
    return preg_match('/^\p{L}[\p{L}\p{M} .\'’-]*$/u', $name) === 1;
}

function get_str(string $key): string  { return input_str($_GET, $key); }
function post_str(string $key): string { return input_str($_POST, $key); }
function post_raw(string $key): string { return is_string($_POST[$key] ?? null) ? $_POST[$key] : ''; }

function db_rows(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function format_date(?string $date): string {
    $time = $date ? strtotime($date) : false;
    return $time ? date('M j, Y', $time) : '-';
}

function case_status_class(string $status): string {
    return ['Open' => 'open', 'Resolved' => 'resolved'][$status] ?? 'review';
}

function fmt_duration(int $m): string {
    $h = intdiv($m, 60); $r = $m % 60;
    return $h > 0 ? $h . 'h' . ($r ? ' ' . $r . 'm' : '') : $r . 'm';
}

function service_status_label(array $s): string {
    $status = (string)($s['status'] ?? '');
    if ($status === 'Cancelled') return 'Cancelled';
    $required = (int)($s['hours_required'] ?? 0);
    $minutes  = isset($s['minutes_completed']) ? (int)$s['minutes_completed'] : (int)($s['hours_completed'] ?? 0) * 60;
    if ($status === 'Completed' || ($required > 0 && $minutes >= $required * 60)) return 'Completed';
    $due = !empty($s['due_date']) ? strtotime((string)$s['due_date']) : false;
    if ($due && $due < strtotime('today')) return 'Overdue';
    return ($minutes > 0 || $status === 'In progress') ? 'In progress' : 'Not started';
}

function service_status_class(string $label): string {
    return ['Completed' => 'resolved', 'Overdue' => 'open', 'Cancelled' => 'cancelled'][$label] ?? 'review';
}

function format_size(int $bytes): string {
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
    return max(1, (int)round($bytes / 1024)) . ' KB';
}

function file_kind(string $ext): array {
    $ext = strtolower($ext);
    if ($ext === 'pdf')                        return ['PDF', 'PDF',   'pdf'];
    if (in_array($ext, ['doc', 'docx'], true)) return ['Docs', 'DOC',  'doc'];
    return ['Image', 'IMG', 'img'];
}

function asset_url(string $file): string {
    $path = __DIR__ . '/' . $file;
    return $file . (is_file($path) ? '?v=' . filemtime($path) : '');
}

function redirect(string $url): void {
    header("Location: $url");
    exit();
}

function flash_set(string $key, string $value): void {
    $_SESSION['flash'][$key] = $value;
}

function flash_get(string $key): ?string {
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

function is_student(): bool { return isset($_SESSION['student_id']); }
function is_admin(): bool   { return isset($_SESSION['admin_id']); }

function is_administrator(): bool { return is_admin() && ($_SESSION['admin_role'] ?? '') === 'Administrator'; }

function require_student(): void {
    if (!is_student()) redirect('login_web.php');
}

function require_admin(): void {
    if (!is_admin()) redirect('login_web.php');
}

function redirect_if_logged_in(): void {
    if (is_admin())   redirect('admin_main_web.php');
    if (is_student()) redirect('student_main_web.php');
}

function admin_registration_allowed(mysqli $conn): bool {
    if (is_admin()) {
        $stmt = $conn->prepare('SELECT role, status FROM admin_account WHERE admin_id = ?');
        $stmt->bind_param('s', $_SESSION['admin_id']);
        $stmt->execute();
        $me = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $me && $me['role'] === 'Administrator' && $me['status'] === 'Active';
    }
    $row = $conn->query('SELECT COUNT(*) AS total FROM admin_account')->fetch_assoc();
    return (int)$row['total'] === 0;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): bool {
    return isset($_SESSION['csrf']) && is_string($_POST['csrf'] ?? null)
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function alerts(?string $ok, ?string $bad): void {
    if ($ok)  echo '<div class="alert good">' . e($ok)  . "</div>\n";
    if ($bad) echo '<div class="alert bad">'  . e($bad) . "</div>\n";
}


const AUTH_TABLES = ['admin' => ['admin_account', 'admin_id'], 'student' => ['student_account', 'stu_id']];

function set_session_token(mysqli $conn, string $kind, string $id, bool $keep_current): void {
    [$table, $column] = AUTH_TABLES[$kind];
    $token = bin2hex(random_bytes(32));
    $st = $conn->prepare("UPDATE $table SET session_token = ? WHERE $column = ?");
    $st->bind_param('ss', $token, $id); $st->execute(); $st->close();
    if ($keep_current) $_SESSION['auth_token'] = $token;
}

function revoke_sessions(mysqli $conn, string $kind, string $id): void {
    $mine = $kind === 'admin' ? ($_SESSION['admin_id'] ?? null) : ($_SESSION['student_id'] ?? null);
    set_session_token($conn, $kind, $id, $mine !== null && (string)$mine === $id);
}

function session_still_valid(mysqli $conn): bool {
    if (is_admin())       { $kind = 'admin';   $id = $_SESSION['admin_id']; }
    elseif (is_student()) { $kind = 'student'; $id = $_SESSION['student_id']; }
    else return true;
    [$table, $column] = AUTH_TABLES[$kind];
    $row  = db_rows($conn, "SELECT session_token FROM $table WHERE $column = ?", 's', [(string)$id]);
    $db   = (string)($row[0]['session_token'] ?? '');
    $mine = (string)($_SESSION['auth_token'] ?? '');
    return $db !== '' && $mine !== '' && hash_equals($db, $mine);
}

function require_valid_session(mysqli $conn): void {
    if (session_still_valid($conn)) return;
    $_SESSION = [];
    session_regenerate_id(true);
    flash_set('login_error', 'You were signed out because this account was signed in somewhere else, or its password was changed. Please sign in again.');
    redirect('login_web.php');
}

const MAX_FAILED_LOGINS = 5;
const LOCKOUT_MINUTES   = 15;

function login_lock_key(string $role, string $id): string {
    $id  = trim($id);
    $key = $role === 'admin' ? strtolower($id) : (normalize_student_id($id) ?? strtolower($id));
    return mb_substr($role . ':' . $key, 0, 70);
}

function is_locked_out(mysqli $conn, string $who): bool {
    $since = date('Y-m-d H:i:s', time() - LOCKOUT_MINUTES * 60);
    return (int)db_rows($conn, 'SELECT COUNT(*) n FROM login_attempts WHERE who = ? AND attempted_at >= ?', 'ss', [$who, $since])[0]['n'] >= MAX_FAILED_LOGINS;
}
function record_failed_login(mysqli $conn, string $who): void {
    $now = date('Y-m-d H:i:s'); $old = date('Y-m-d H:i:s', strtotime('-1 day'));
    $st = $conn->prepare('INSERT INTO login_attempts (who, attempted_at) VALUES (?, ?)');
    $st->bind_param('ss', $who, $now); $st->execute(); $st->close();
    $st = $conn->prepare('DELETE FROM login_attempts WHERE attempted_at < ?');
    $st->bind_param('s', $old); $st->execute(); $st->close();
}
function clear_failed_logins(mysqli $conn, string $who): void {
    $st = $conn->prepare('DELETE FROM login_attempts WHERE who = ?');
    $st->bind_param('s', $who); $st->execute(); $st->close();
}

const CASE_OFFICER_JOIN = 'LEFT JOIN admin_account oa ON oa.admin_id = c.assigned_admin_id';
const CASE_OFFICER_COL  = "COALESCE(NULLIF(TRIM(CONCAT(oa.first_name, ' ', oa.last_name)), ''), c.assigned_to) AS assigned_name";

function case_officer(array $c): string {
    return (string)($c['assigned_name'] ?? $c['assigned_to'] ?? '');
}


function audit_actor(): array {
    if (is_admin())   return ['admin_id' => $_SESSION['admin_id'], 'name' => $_SESSION['admin_name'] ?? 'Admin', 'role' => $_SESSION['admin_role'] ?? 'Admin'];
    if (is_student()) return ['admin_id' => null, 'name' => $_SESSION['student_name'] ?? 'Student', 'role' => 'Student'];
    return ['admin_id' => null, 'name' => 'System', 'role' => 'System'];
}

function audit_student_label(mysqli $conn, $stu_id): string {
    $st = $conn->prepare('SELECT first_name, last_name FROM student_account WHERE stu_id = ?');
    $id = (string)$stu_id;
    $st->bind_param('s', $id); $st->execute();
    $r = $st->get_result()->fetch_assoc(); $st->close();
    if (!$r) return $id;
    return trim($r['last_name']) . ', ' . mb_substr(trim($r['first_name']), 0, 1) . '.';
}

function audit_log(mysqli $conn, string $action, string $details, ?string $record = null, ?array $actor = null): void {
    $a       = $actor ?? audit_actor();
    $details = mb_substr($details, 0, 500);
    $name    = mb_substr((string)($a['name'] ?? 'System'), 0, 120);
    $role    = mb_substr((string)($a['role'] ?? ''), 0, 30);
    $record  = $record !== null ? mb_substr($record, 0, 40) : null;
    $sql     = 'INSERT INTO audit_trail (admin_id, action, details, actor_name, actor_role, record_id) VALUES (?, ?, ?, ?, ?, ?)';
    foreach ([$a['admin_id'] ?? null, null] as $admin_id) {
        try {
            $st = $conn->prepare($sql);
            $st->bind_param('ssssss', $admin_id, $action, $details, $name, $role, $record);
            $st->execute(); $st->close();
            return;
        } catch (mysqli_sql_exception $ex) {
            if ($ex->getCode() !== 1452 || $admin_id === null) { error_log('audit_log: ' . $ex->getMessage()); return; }
        }
    }
}

function audit_dot(string $action): string {
    return ['Created' => 'd-create', 'Updated' => 'd-update', 'Uploaded' => 'd-update', 'Deleted' => 'd-delete'][$action] ?? '';
}


const STUDENT_PROGRAMS = [
    'Senior High School' => [
        'STEM-ETM' => 'Science, Technology, Engineering, and Mathematics',
        'B&E'      => 'Business and Entrepreneurship',
    ],
    'Tertiary programs' => [
        'BSCS'   => 'Bachelor of Science in Computer Science',
        'BSIT'   => 'Bachelor of Science in Information Technology',
        'BSCpE'  => 'Bachelor of Science in Computer Engineering',
        'BSBA'   => 'Bachelor of Science in Business Administration',
        'BSAIS'  => 'Bachelor of Science in Accounting Information System',
        'BSHM'   => 'Bachelor of Science in Hospitality Management',
        'BACOMM' => 'Bachelor of Arts in Communication',
        'BSTM'   => 'Bachelor of Science in Tourism Management',
    ],
];

function student_program_title(string $code): ?string {
    foreach (STUDENT_PROGRAMS as $list) {
        if (isset($list[$code])) return $list[$code];
    }
    return null;
}

function normalize_student_id(string $value): ?string {
    $value = trim($value);
    if ($value === '' || !ctype_digit($value) || strlen($value) > 11 || ltrim($value, '0') === '') return null;
    return str_pad($value, 11, '0', STR_PAD_LEFT);
}

const STUDENT_YEAR_LEVELS = [
    'Senior High School' => ['Grade 11', 'Grade 12'],
    'Tertiary programs'  => ['1st year', '2nd year', '3rd year', '4th year'],
];

function student_program_group(string $code): ?string {
    foreach (STUDENT_PROGRAMS as $group => $list) {
        if (isset($list[$code])) return $group;
    }
    return null;
}
