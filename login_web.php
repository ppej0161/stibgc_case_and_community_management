<?php
require_once 'auth.php';
redirect_if_logged_in();


function login_fail(string $message, string $form): void {
    usleep(400000);
    flash_set('login_error', $message);
    flash_set('active_form', $form);
    redirect('login_web.php');
}

function sign_in(mysqli $conn, string $role): void {
    $admin = $role === 'admin';
    $id    = post_str('id');
    $pass  = post_raw('password');
    $sid   = $admin ? null : normalize_student_id($id);
    $who   = login_lock_key($role, $id);

    if (is_locked_out($conn, $who)) login_fail('Too many wrong passwords. Please try again in ' . LOCKOUT_MINUTES . ' minutes.', $role);

    $acct = (!$admin && $sid === null) ? null : db_rows($conn, $admin
        ? 'SELECT admin_id, first_name, last_name, password, role, status FROM admin_account WHERE admin_id = ?'
        : 'SELECT stu_id, first_name, last_name, password FROM student_account WHERE stu_id = ?', 's', [$admin ? $id : $sid])[0] ?? null;

    if (!$acct || !password_verify($pass, $acct['password'])) {
        record_failed_login($conn, $who);
        login_fail('Invalid ' . ($admin ? 'Admin' : 'Student') . ' ID or password.', $role);
    }
    if ($admin && $acct['status'] === 'Disabled') login_fail('This account has been disabled. Please contact an administrator.', $role);

    clear_failed_logins($conn, $who);
    $name = $acct['first_name'] . ' ' . $acct['last_name'];
    if ($admin) {
        $now = date('Y-m-d H:i:s');
        $st = $conn->prepare('UPDATE admin_account SET last_login = ? WHERE admin_id = ?');
        $st->bind_param('ss', $now, $acct['admin_id']); $st->execute(); $st->close();
        session_regenerate_id(true);
        unset($_SESSION['student_id'], $_SESSION['student_name']);
        $_SESSION['admin_id']   = $acct['admin_id'];
        $_SESSION['admin_name'] = $name;
        $_SESSION['admin_role'] = $acct['role'];
        set_session_token($conn, 'admin', (string)$acct['admin_id'], true);
        redirect('admin_main_web.php');
    }
    session_regenerate_id(true);
    unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_role']);
    $_SESSION['student_id']   = (string)$acct['stu_id'];
    $_SESSION['student_name'] = $name;
    set_session_token($conn, 'student', (string)$acct['stu_id'], true);
    redirect('student_main_web.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'config.php';
    $role = post_str('role');
    if ($role === 'student' || $role === 'admin') sign_in($conn, $role);
    redirect('login_web.php');
}

$error  = flash_get('login_error');
$ok     = flash_get('register_ok');
$active = flash_get('active_form') === 'admin' ? 'admin' : 'student';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>STI BGC - Student Case &amp; Community Service Management</title>
<link rel="stylesheet" href="<?= e(asset_url('base.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('auth.css')) ?>">
</head>
<body>
  <div class="page">
    <div class="left">
      <div class="brand-top">
        <div class="eyebrow">STI BGC</div>
        <h1>STUDENT CASE &amp; COMMUNITY<br>SERVICE MANAGEMENT</h1>
        <p>One system for discipline records, compliance tracking, case documents, and community service, kept in one place for authorized campus personnel and students.</p>
      </div>
      <ul class="features">
        <li>Manage student cases &amp; documents</li>
        <li>Track compliance &amp; community service</li>
        <li>Role-based access, full audit trail</li>
      </ul>
    </div>

    <div class="right">
      <div class="form-wrap">
        <div class="toggle">
          <button type="button" id="btn-student" data-show-form="student" class="<?= $active === 'student' ? 'active' : '' ?>">Student</button>
          <button type="button" id="btn-admin" data-show-form="admin" class="<?= $active === 'admin' ? 'active' : '' ?>">Admin/Staff</button>
        </div>

        <?php if ($ok): ?>
          <div class="success"><?= e($ok) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
          <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <div id="form-admin" class="<?= $active === 'admin' ? '' : 'hidden' ?>">
          <h2>Discipline Office / Admin sign in</h2>
          <p class="sub">Manage cases, compliance records, and system accounts.</p>

          <form action="login_web.php" method="POST">
            <input type="hidden" name="role" value="admin">

            <div class="field">
              <label for="admin-id">Admin ID</label>
              <input type="text" id="admin-id" name="id" autocomplete="username" required>
            </div>

            <div class="field">
              <label for="admin-password">Password</label>
              <input type="password" id="admin-password" name="password" autocomplete="current-password" required>
            </div>

            <p class="forgot-note">Forgot your password? Ask an Administrator to reset it.</p>

            <button type="submit" class="submit">Sign in as an admin</button>
          </form>
        </div>

        <div id="form-student" class="<?= $active === 'student' ? '' : 'hidden' ?>">
          <h2>Student sign in</h2>
          <p class="sub">View your case status, compliance records, and community service hours.</p>

          <form action="login_web.php" method="POST">
            <input type="hidden" name="role" value="student">

            <div class="field">
              <label for="student-id">Student ID</label>
              <input type="text" id="student-id" name="id" inputmode="numeric" maxlength="11" data-only="digits" autocomplete="username" required>
            </div>

            <div class="field">
              <label for="student-password">Password</label>
              <input type="password" id="student-password" name="password" autocomplete="current-password" required>
            </div>

            <p class="forgot-note">Forgot your password? Ask the Discipline Office to reset it.</p>

            <button type="submit" class="submit">Sign in as a student</button>
            <a href="register_web.php" class="create">Create an account</a>
          </form>
        </div>
      </div>
    </div>
  </div>

  <script src="<?= e(asset_url('app.js')) ?>"></script>
</body>
</html>
