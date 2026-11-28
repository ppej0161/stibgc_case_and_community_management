<?php
require_once 'auth.php';
require_once 'config.php';
require_once 'accounts_lib.php';

if (!admin_registration_allowed($conn)) {
    redirect(is_admin() ? 'admin_main_web.php' : 'login_web.php');
}

$roles = is_admin() ? ADMIN_ROLES : ['Administrator'];
$f     = ['first' => '', 'last' => '', 'email' => '', 'role' => $roles[0]];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = ['first' => post_str('admin-first-name'), 'last' => post_str('admin-last-name'), 'email' => post_str('email'),
          'role'  => is_admin() ? post_str('role') : 'Administrator'];
    $password = post_raw('password');

    if (!csrf_check())                            $error = 'Your session expired. Please try again.';
    elseif ($password !== post_raw('repassword')) $error = 'Passwords do not match.';
    elseif (!is_valid_name($f['first']) || !is_valid_name($f['last'])) $error = 'Names can only have letters, spaces, hyphens, apostrophes and periods.';
    else {
        [$error, $new_id] = create_account($conn, $f['role'], $f['first'], $f['last'], $f['email'], $password);
        if (!$error) {
            if (is_admin()) {
                flash_set('admin_register_ok', $f['first'] . ' ' . $f['last'] . ' was added as ' . $f['role'] . " ($new_id).");
                redirect('admin_users.php');
            }
            flash_set('register_ok', 'Administrator account created. You can sign in now.');
            redirect('login_web.php');
        }
    }
}

$ids = [];
foreach ($roles as $r) $ids[$r] = next_admin_id($conn, $r);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Registration - STI BGC</title>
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
        <h2>Create Admin/Staff account</h2>
        <p class="sub">Register a Discipline Office / Admin account.</p>

        <?php if ($error): ?>
          <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form id="register-form" action="register_web_admin.php" method="POST" novalidate>
          <?= csrf_field() ?>
          <div class="field">
            <label for="role">Role</label>
            <select id="role" name="role" required>
              <?php foreach ($roles as $r): ?>
                <option<?= $r === $f['role'] ? ' selected' : '' ?>><?= e($r) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="hint"><?= is_admin() ? '' : 'The first account is always the Administrator.' ?></div>
          </div>

          <div class="field">
            <label for="admin-id">Admin ID</label>
            <input type="text" id="admin-id" value="<?= e($ids[$f['role']] ?? reset($ids)) ?>" data-ids="<?= e(json_encode($ids)) ?>" readonly>
            <div class="hint">Given automatically from the role: ADM-0001 for Administrators, DO-0001 for Discipline Officers.</div>
          </div>

          <div class="field">
            <label for="admin-first-name">First Name</label>
            <input type="text" id="admin-first-name" name="admin-first-name" value="<?= e($f['first']) ?>" autocomplete="given-name" data-only="name" required>
            <div class="hint"></div>
          </div>

          <div class="field">
            <label for="admin-last-name">Last Name</label>
            <input type="text" id="admin-last-name" name="admin-last-name" value="<?= e($f['last']) ?>" autocomplete="family-name" data-only="name" required>
            <div class="hint"></div>
          </div>

          <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= e($f['email']) ?>" placeholder="you@example.com" autocomplete="email" required>
            <div class="hint"></div>
          </div>

          <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="new-password" required>
            <div class="hint">At least 8 characters.</div>
          </div>

          <div class="field" id="repassword-field">
            <label for="repassword">Re-enter Password</label>
            <input type="password" id="repassword" name="repassword" autocomplete="new-password" required>
            <div class="hint"></div>
          </div>

          <button type="submit" class="submit">Create admin account</button>
        </form>

        <div class="login-link">
          <?php if (is_admin()): ?>
            <a href="admin_users.php">Back to user roles</a>
          <?php else: ?>
            Already have an account? <a href="login_web.php">Sign in</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <script src="<?= e(asset_url('app.js')) ?>"></script>
</body>
</html>
