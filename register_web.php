<?php
require_once 'auth.php';
redirect_if_logged_in();

function register_student(mysqli $conn, array $f, string $password): ?string {
    $dup = db_rows($conn, 'SELECT stu_id, email FROM student_account WHERE stu_id = ? OR email = ?', 'ss', [$f['num'], $f['email']]);
    foreach ($dup as $row) {
        if ((int)$row['stu_id'] === (int)$f['num']) return 'Student Number is already registered!';
        if (strcasecmp($row['email'], $f['email']) === 0) return 'Email is already registered!';
    }
    try {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $conn->begin_transaction();
        $st = $conn->prepare('INSERT INTO student_account (first_name, last_name, stu_id, email, password) VALUES (?, ?, ?, ?, ?)');
        $st->bind_param('sssss', $f['first'], $f['last'], $f['num'], $f['email'], $hash);
        $st->execute(); $st->close();
        $st = $conn->prepare('INSERT INTO student_info (stu_id, program) VALUES (?, ?)');
        $st->bind_param('ss', $f['num'], $f['program']);
        $st->execute(); $st->close();
        $conn->commit();
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        if ($ex->getCode() === 1062) return 'Student Number or email is already registered!';
        error_log('Student registration failed: ' . $ex->getMessage());
        return 'Something went wrong. Please try again.';
    }
    return null;
}

$f     = ['first' => '', 'last' => '', 'num' => '', 'program' => '', 'email' => ''];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'config.php';
    $f = ['first' => post_str('student-first-name'), 'last' => post_str('student-last-name'), 'num' => post_str('student-number'), 'program' => post_str('program'), 'email' => post_str('email')];
    $f['num'] = normalize_student_id($f['num']) ?? $f['num'];
    $password = post_raw('password');

    if (!csrf_check())                                           $error = 'Your session expired. Please try again.';
    elseif (in_array('', $f, true) || $password === '')          $error = 'Please fill in all fields.';
    elseif (student_program_title($f['program']) === null)       $error = 'Please choose your program from the list.';
    elseif (!is_valid_name($f['first']) || !is_valid_name($f['last'])) $error = 'Names can only have letters, spaces, hyphens, apostrophes and periods.';
    elseif (normalize_student_id($f['num']) === null)            $error = 'Student Number must be a valid number (digits only, up to 11 digits).';
    elseif (mb_strlen($f['first']) > 255 || mb_strlen($f['last']) > 255 || mb_strlen($f['email']) > 255) $error = 'One of the fields is too long.';
    elseif (!filter_var($f['email'], FILTER_VALIDATE_EMAIL))     $error = 'Please enter a valid email address.';
    elseif (strlen($password) < 8)                               $error = 'Password must be at least 8 characters.';
    elseif ($password !== post_raw('repassword'))                $error = 'Passwords do not match.';
    else                                                         $error = register_student($conn, $f, $password);

    if (!$error) {
        audit_log($conn, 'Created', 'New student account registered: ' . $f['last'] . ', ' . mb_substr($f['first'], 0, 1) . '. (' . $f['num'] . ')', $f['num'],
            ['admin_id' => null, 'name' => $f['first'] . ' ' . $f['last'], 'role' => 'Student']);
        flash_set('register_ok', 'Account created. You can sign in now.');
        redirect('login_web.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Registration - STI BGC</title>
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
        <h2>Create student account</h2>
        <p class="sub">Register to view your case status, compliance records, and community service hours.</p>

        <?php if ($error): ?>
          <div class="error"><?= e($error) ?></div>
        <?php endif; ?>

        <form id="register-form" action="register_web.php" method="POST" novalidate>
          <?= csrf_field() ?>
          <div class="field">
            <label for="student-first-name">First Name</label>
            <input type="text" id="student-first-name" name="student-first-name" value="<?= e($f['first']) ?>" autocomplete="given-name" data-only="name" required>
            <div class="hint"></div>
          </div>

          <div class="field">
            <label for="student-last-name">Last Name</label>
            <input type="text" id="student-last-name" name="student-last-name" value="<?= e($f['last']) ?>" autocomplete="family-name" data-only="name" required>
            <div class="hint"></div>
          </div>

          <div class="field">
            <label for="student-number">Student Number</label>
            <input type="text" id="student-number" name="student-number" value="<?= e($f['num']) ?>" placeholder="e.g. 02000123456" inputmode="numeric" maxlength="11" data-only="digits" required>
            <div class="hint"></div>
          </div>

          <div class="field">
            <label for="program">Program</label>
            <select id="program" name="program" required>
              <option value="">Select your program</option>
              <?php foreach (STUDENT_PROGRAMS as $group => $list): ?>
                <optgroup label="<?= e($group) ?>">
                  <?php foreach ($list as $code => $title): ?>
                    <option value="<?= e($code) ?>"<?= $f['program'] === $code ? ' selected' : '' ?>><?= e($code . ' - ' . $title) ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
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

          <button type="submit" class="submit">Create account</button>
        </form>

        <div class="login-link">
          Already have an account? <a href="login_web.php">Sign in</a>
        </div>
      </div>
    </div>
  </div>

  <script src="<?= e(asset_url('app.js')) ?>"></script>
</body>
</html>
