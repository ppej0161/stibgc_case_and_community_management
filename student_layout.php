<?php
require_once 'auth.php';
require_once 'config.php';
require_once 'admin_lib.php';
require_student();
require_valid_session($conn);

$stu_id = $_SESSION['student_id'];
if (!student_profile($conn, $stu_id)) redirect('logout.php');
auto_finish_sessions($conn);


function plural(int $n, string $word): string {
    return $n . ' ' . $word . ($n === 1 ? '' : 's');
}

function service_state(array $s): array {
    $required  = (int)($s['hours_required'] ?? 0);
    $completed = (int)($s['hours_completed'] ?? 0);
    $minutes   = (int)($s['minutes_completed'] ?? $completed * 60);
    $remaining = max(0, $required - $completed);
    $percent   = $required > 0 ? min(100, (int)round($minutes / ($required * 60) * 100)) : 0;
    $left_minutes = max(0, $required * 60 - $minutes);
    $label     = service_status_label($s);
    $class     = service_status_class($label);
    $days_over = 0;
    if ($label === 'Overdue') $days_over = (int)floor((strtotime('today') - strtotime((string)$s['due_date'])) / 86400);

    return compact('required', 'completed', 'minutes', 'left_minutes', 'remaining', 'percent', 'days_over', 'label', 'class');
}


function fetch_cases(mysqli $conn, string $stu_id): array {
    return db_rows($conn,
        'SELECT c.*, ' . CASE_OFFICER_COL . ' FROM cases c ' . CASE_OFFICER_JOIN . ' WHERE c.stu_id = ? ORDER BY c.date_filed DESC, c.case_id DESC', 's', [$stu_id]);
}

function fetch_services(mysqli $conn, string $stu_id): array {
    return db_rows($conn,
        'SELECT * FROM community_service WHERE stu_id = ? ORDER BY due_date', 's', [$stu_id]);
}

function student_profile(mysqli $conn, string $stu_id): array {
    static $profile = null;
    if ($profile === null) {
        $rows = db_rows($conn, 'SELECT a.first_name, a.last_name, a.stu_id, a.email,
                                       i.program, i.year_level,
                                       i.section, i.contact_number, i.address, i.guardian_name, i.guardian_contact
                                FROM student_account a LEFT JOIN student_info i ON i.stu_id = a.stu_id WHERE a.stu_id = ?', 's', [$stu_id]);
        $profile = $rows[0] ?? [];
        unset($profile['password']);
    }
    return $profile;
}

function student_summary_line(mysqli $conn, string $stu_id): string {
    $p     = student_profile($conn, $stu_id);
    $first = trim($p['first_name'] ?? '');
    $last  = trim($p['last_name'] ?? '');
    $name  = $last . ($first !== '' ? ', ' . mb_substr($first, 0, 1) . '.' : '');
    $program = trim(($p['program'] ?? '') . ' ' . ($p['year_level'] ?? ''));
    return implode(' - ', array_filter([$name, $program, $stu_id]));
}


function student_header(string $title, string $active, string $heading, string $subtitle = ''): void {
    global $conn, $stu_id;

    $p       = student_profile($conn, $stu_id);
    $first   = trim($p['first_name'] ?? '');
    $last    = trim($p['last_name'] ?? '');
    $sidebar = trim(($first !== '' ? mb_substr($first, 0, 1) . '. ' : '') . $last);
    if ($sidebar === '') $sidebar = $_SESSION['student_name'] ?? 'Student';

    $nav = [
        'dashboard' => ['student_main_web.php', 'Dashboard'],
        'cases'     => ['student_cases.php',    'My Cases'],
        'service'   => ['student_service.php',  'Community Service'],
        'documents' => ['student_documents.php','My Documents'],
        'report'    => ['student_report.php',   'My Report'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?> - STI BGC</title>
<link rel="stylesheet" href="<?= e(asset_url('base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('dashboard.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('layout.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('mobile.css')) ?>">
</head>
<body class="theme-student fixed-layout">

  <div class="m-bar">
    <button type="button" class="nav-toggle" id="navToggle" aria-label="Open menu" aria-expanded="false" aria-controls="sideNav"><span></span></button>
    <div class="m-brand">STI BGC<small>Case &amp; Community Service</small></div>
  </div>
  <div class="nav-backdrop" data-close-nav></div>

  <aside class="sidebar" id="sideNav">
    <div>
      <div class="brand">
        <div class="eyebrow">STI BGC</div>
        <h1>CASE &amp; COMMUNITY<br>SERVICE</h1>
      </div>
      <div class="divider"></div>
      <nav>
        <ul>
          <?php foreach ($nav as $key => [$href, $label]): ?>
            <li><a href="<?= e($href) ?>"<?= $key === $active ? ' class="active"' : '' ?>><?= e($label) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </nav>
    </div>

    <div class="sidebar-footer">
      <div class="user-card">
        <div class="avatar"></div>
        <div>
          <div class="name"><?= e(mb_strtoupper($sidebar)) ?></div>
          <div class="role">STUDENT</div>
        </div>
      </div>
      <a href="account.php" class="account-link">My Account</a>
      <a href="logout.php" class="signout">Sign out</a>
    </div>
  </aside>

  <main class="main">
    <div class="topbar">
      <div>
        <h2><?= e($heading) ?></h2>
        <?php if ($subtitle !== ''): ?><p class="page-sub"><?= e($subtitle) ?></p><?php endif; ?>
      </div>
    </div>
<?php
}

function student_footer(): void {
    echo "  </main>\n";
    echo '  <script src="' . e(asset_url('app.js')) . "\"></script>\n";
    echo "</body>\n</html>\n";
}
