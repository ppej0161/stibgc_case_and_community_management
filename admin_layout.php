<?php
require_once 'auth.php';
require_once 'config.php';
require_once 'admin_lib.php';
require_admin();

$stmt = $conn->prepare('SELECT first_name, last_name, role, status FROM admin_account WHERE admin_id = ?');
$stmt->bind_param('s', $_SESSION['admin_id']);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$account || $account['status'] === 'Disabled') redirect('logout.php');
require_valid_session($conn);
$_SESSION['admin_name'] = $account['first_name'] . ' ' . $account['last_name'];
$_SESSION['admin_role'] = $account['role'];

auto_finish_sessions($conn);

function admin_header(string $title, string $active, string $heading, string $subtitle = '', string $actions = '', string $body_class = ''): void {
    $parts = preg_split('/\s+/', trim($_SESSION['admin_name']));
    $name  = count($parts) > 1 ? mb_strtoupper(mb_substr($parts[0], 0, 1) . '. ' . end($parts)) : mb_strtoupper($parts[0]);
    $role  = mb_strtoupper($_SESSION['admin_role'] ?: 'Admin');
    $nav = [
        'dashboard' => ['admin_main_web.php', 'Dashboard'],
        'cases'     => ['admin_cases.php',    'Student Cases'],
        'records'   => ['admin_students.php',  'Student Records'],
        'service'   => ['admin_service.php',  'Community Service'],
        'documents' => ['admin_documents.php', 'Case Documents'],
        'reports'   => ['admin_reports.php',   'Reports'],
        'audit'     => ['admin_audit.php',    'Audit Trail'],
        'roles'     => ['admin_users.php',    'User Roles'],
    ];
    if (!is_administrator()) unset($nav['roles'], $nav['audit']);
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
<link rel="stylesheet" href="<?= e(asset_url('admin.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('mobile.css')) ?>">
</head>
<body class="admin-app fixed-layout<?= $body_class !== '' ? ' ' . e($body_class) : '' ?>">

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
          <div class="name"><?= e($name) ?></div>
          <div class="role"><?= e($role) ?></div>
        </div>
      </div>
      <a href="account.php" class="account-link">My Account</a>
      <a href="logout.php" class="signout">Sign out</a>
    </div>
  </aside>

  <main class="main">
    <div class="topbar">
      <div>
        <h2><?= $heading ?></h2>
        <?php if ($subtitle !== ''): ?><p class="page-sub"><?= e($subtitle) ?></p><?php endif; ?>
      </div>
      <?= $actions ?>
    </div>
<?php
}

function admin_footer(): void {
    echo "  </main>\n";
    echo '  <script src="' . e(asset_url('app.js')) . "\"></script>\n";
    echo "</body>\n</html>\n";
}

function admin_pager(int $page, int $pages, int $total, int $per, int $shown, callable $url): void { ?>
    <div class="ac-foot">
      <p class="table-footer">Showing <?= $total ? ($page - 1) * $per + 1 : 0 ?>-<?= ($page - 1) * $per + $shown ?> of <?= $total ?></p>
      <div class="pager">
        <?php foreach (pager_items($page, $pages) as $i): ?>
          <?php if (is_int($i)): ?><a href="<?= e($url($i)) ?>"<?= $i === $page ? ' class="on"' : '' ?>><?= $i ?></a>
          <?php else: ?><span><?= $i ?></span><?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
<?php }
