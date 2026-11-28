<?php
require_once 'auth.php';


const ADMIN_ROLES = ['Discipline Officer', 'Administrator'];
const ROLE_DEPARTMENT = ['Discipline Officer' => 'Discipline Office', 'Administrator' => 'Discipline Office'];

const ADMIN_ID_PREFIX = ['Administrator' => 'ADM', 'Discipline Officer' => 'DO'];

function next_admin_id(mysqli $conn, string $role): string {
    $prefix = ADMIN_ID_PREFIX[$role] ?? 'ADM';
    $like   = $prefix . '-%';
    $from   = strlen($prefix) + 2;
    $st = $conn->prepare('SELECT MAX(CAST(SUBSTRING(admin_id, ?) AS UNSIGNED)) FROM admin_account WHERE admin_id LIKE ?');
    $st->bind_param('is', $from, $like); $st->execute();
    $n = (int)$st->get_result()->fetch_row()[0]; $st->close();
    return $prefix . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}

function list_accounts(mysqli $conn): array {
    return $conn->query("SELECT admin_id, first_name, last_name, email, role, status, last_login FROM admin_account
                         ORDER BY FIELD(role, 'Discipline Officer', 'Administrator'), first_name, last_name")
                ->fetch_all(MYSQLI_ASSOC);
}

function role_pill_class(string $role): string {
    return $role === 'Administrator' ? 'role-admin' : 'role-do';
}

function last_active_label(?string $dt): string {
    if (!$dt) return 'Never';
    $t = strtotime($dt); $d = time() - $t;
    if ($d < 60)    return 'Just now';
    if ($d < 3600)  { $m = (int)floor($d / 60);   return $m . ' minute' . ($m === 1 ? '' : 's') . ' ago'; }
    if ($d < 10800) { $h = (int)floor($d / 3600); return $h . ' hour'   . ($h === 1 ? '' : 's') . ' ago'; }
    if (date('Y-m-d', $t) === date('Y-m-d'))                      return 'Today, ' . date('g:i A', $t);
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'Yesterday';
    return date('M j, Y', $t);
}

function other_administrators(mysqli $conn, string $id): int {
    $st = $conn->prepare("SELECT COUNT(*) FROM admin_account WHERE role = 'Administrator' AND status = 'Active' AND admin_id <> ?");
    $st->bind_param('s', $id); $st->execute();
    $n = (int)$st->get_result()->fetch_row()[0]; $st->close();
    return $n;
}
function account_row(mysqli $conn, string $id): ?array {
    $st = $conn->prepare('SELECT admin_id, first_name, last_name, email, role FROM admin_account WHERE admin_id = ?');
    $st->bind_param('s', $id); $st->execute();
    $row = $st->get_result()->fetch_assoc(); $st->close();
    return $row ?: null;
}
function account_role(mysqli $conn, string $id): ?string {
    $st = $conn->prepare('SELECT role FROM admin_account WHERE admin_id = ?');
    $st->bind_param('s', $id); $st->execute();
    $row = $st->get_result()->fetch_assoc(); $st->close();
    return $row['role'] ?? null;
}

function create_account(mysqli $conn, string $role, string $first, string $last, string $email, string $password): array {
    if ($first === '' || $last === '' || $email === '' || $password === '') return ['Please fill in all fields.', null];
    if (mb_strlen($first) > 255 || mb_strlen($last) > 255 || mb_strlen($email) > 255) return ['One of the fields is too long.', null];
    if (!in_array($role, ADMIN_ROLES, true)) return ['Please choose a role.', null];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['Please enter a valid email address.', null];
    if (strlen($password) < 8) return ['Password must be at least 8 characters.', null];
    if (db_rows($conn, 'SELECT 1 FROM admin_account WHERE email = ?', 's', [$email])) return ['That email is already registered!', null];

    $hash = password_hash($password, PASSWORD_DEFAULT);
    for ($try = 0; $try < 3; $try++) {
        $id = next_admin_id($conn, $role);
        try {
            $st = $conn->prepare('INSERT INTO admin_account (admin_id, first_name, last_name, email, password, role) VALUES (?, ?, ?, ?, ?, ?)');
            $st->bind_param('ssssss', $id, $first, $last, $email, $hash, $role);
            $st->execute(); $st->close();
            audit_log($conn, 'Created', "Created $role account $id ($first $last)", $id,
                is_admin() ? null : ['admin_id' => $id, 'name' => "$first $last", 'role' => $role]);
            return [null, $id];
        } catch (mysqli_sql_exception $ex) {
            if ($ex->getCode() !== 1062) { error_log('create_account: ' . $ex->getMessage()); return ['Something went wrong. Please try again.', null]; }
        }
    }
    return ['That email or ID was just taken. Please try again.', null];
}

function update_account(mysqli $conn, array $in): ?string {
    $id    = input_str($in, 'admin_id');
    $first = input_str($in, 'first_name');
    $last  = input_str($in, 'last_name');
    $email = input_str($in, 'email');
    $role  = input_str($in, 'role');
    $pass  = is_string($in['new_password'] ?? null) ? $in['new_password'] : '';

    if ($first === '' || $last === '' || $email === '') return 'Please fill in the name and email.';
    if (mb_strlen($first) > 255 || mb_strlen($last) > 255 || mb_strlen($email) > 255) return 'One of the fields is too long.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
    if (!in_array($role, ADMIN_ROLES, true)) return 'Please choose a valid role.';
    if ($pass !== '' && strlen($pass) < 8) return 'The new password must be at least 8 characters.';

    $st = $conn->prepare('SELECT 1 FROM admin_account WHERE admin_id = ?');
    $st->bind_param('s', $id); $st->execute();
    $exists = $st->get_result()->num_rows > 0; $st->close();
    if (!$exists) return 'That account no longer exists.';
    if (account_role($conn, $id) === 'Administrator' && $role !== 'Administrator' && other_administrators($conn, $id) === 0) {
        return 'There must always be at least one active Administrator.';
    }

    $st = $conn->prepare('SELECT 1 FROM admin_account WHERE email = ? AND admin_id <> ?');
    $st->bind_param('ss', $email, $id); $st->execute();
    $taken = $st->get_result()->num_rows > 0; $st->close();
    if ($taken) return 'That email is already used by another account.';

    $old = account_row($conn, $id);
    if ($pass !== '') {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $st = $conn->prepare('UPDATE admin_account SET first_name=?, last_name=?, email=?, role=?, password=? WHERE admin_id=?');
        $st->bind_param('ssssss', $first, $last, $email, $role, $hash, $id);
    } else {
        $st = $conn->prepare('UPDATE admin_account SET first_name=?, last_name=?, email=?, role=? WHERE admin_id=?');
        $st->bind_param('sssss', $first, $last, $email, $role, $id);
    }
    $st->execute(); $st->close();
    if ($pass !== '') { clear_failed_logins($conn, login_lock_key('admin', $id)); revoke_sessions($conn, 'admin', $id); }
    $full = trim($first . ' ' . $last);
    $st = $conn->prepare('UPDATE cases SET assigned_to = ? WHERE assigned_admin_id = ?');
    $st->bind_param('ss', $full, $id); $st->execute(); $st->close();

    $changes = [];
    if ($old['first_name'] !== $first || $old['last_name'] !== $last) $changes[] = 'name “' . $old['first_name'] . ' ' . $old['last_name'] . '” → “' . $first . ' ' . $last . '”';
    if ($old['email'] !== $email) $changes[] = 'email';
    if ($old['role'] !== $role)   $changes[] = 'role “' . $old['role'] . '” → “' . $role . '”';
    if ($pass !== '')             $changes[] = 'password reset';
    if ($changes) audit_log($conn, 'Updated', "Updated account $id ($first $last): " . implode(', ', $changes), $id);
    return null;
}

function set_account_status(mysqli $conn, string $id, string $status): ?string {
    if (!in_array($status, ['Active', 'Disabled'], true)) return 'Invalid status.';
    if ($status === 'Disabled' && account_role($conn, $id) === 'Administrator' && other_administrators($conn, $id) === 0) {
        return 'There must always be at least one active Administrator.';
    }
    $acct = account_row($conn, $id);
    $st = $conn->prepare('UPDATE admin_account SET status = ? WHERE admin_id = ?');
    $st->bind_param('ss', $status, $id); $st->execute(); $st->close();
    if ($acct) audit_log($conn, 'Updated', ($status === 'Disabled' ? 'Disabled' : 'Enabled') . " account $id (" . $acct['first_name'] . ' ' . $acct['last_name'] . ')', $id);
    return null;
}

function delete_account(mysqli $conn, string $id): ?string {
    $role = account_role($conn, $id);
    if ($role === null) return 'That account no longer exists.';
    if ($role === 'Administrator' && other_administrators($conn, $id) === 0) return 'There must always be at least one active Administrator.';
    $acct = account_row($conn, $id);
    $st = $conn->prepare('UPDATE cases SET assigned_admin_id = NULL WHERE assigned_admin_id = ?');
    $st->bind_param('s', $id); $st->execute(); $st->close();
    $st = $conn->prepare('DELETE FROM admin_account WHERE admin_id = ?');
    $st->bind_param('s', $id); $st->execute(); $st->close();
    audit_log($conn, 'Deleted', "Deleted account $id (" . $acct['first_name'] . ' ' . $acct['last_name'] . ', ' . $acct['role'] . ')', $id);
    return null;
}


const ACCOUNT_TABLES = ['admin' => ['admin_account', 'admin_id'], 'student' => ['student_account', 'stu_id']];

function change_password(mysqli $conn, string $kind, string $id, string $current, string $new, string $confirm): ?string {
    [$table, $column] = ACCOUNT_TABLES[$kind];
    $row = db_rows($conn, "SELECT password FROM $table WHERE $column = ?", 's', [$id]);
    if (!$row || !password_verify($current, $row[0]['password'])) return 'Your current password is not correct.';
    if (strlen($new) < 8)   return 'The new password must be at least 8 characters.';
    if ($new !== $confirm)  return 'The new passwords do not match.';
    if ($new === $current)  return 'Choose a password that is different from the current one.';

    $hash = password_hash($new, PASSWORD_DEFAULT);
    $st = $conn->prepare("UPDATE $table SET password = ? WHERE $column = ?");
    $st->bind_param('ss', $hash, $id); $st->execute(); $st->close();
    session_regenerate_id(true);
    revoke_sessions($conn, $kind, $id);
    audit_log($conn, 'Updated', 'Changed their own password', $id);
    return null;
}

function change_email(mysqli $conn, string $kind, string $id, string $email, string $password): ?string {
    [$table, $column] = ACCOUNT_TABLES[$kind];
    $row = db_rows($conn, "SELECT email, password FROM $table WHERE $column = ?", 's', [$id]);
    if (!$row || !password_verify($password, $row[0]['password'])) return 'Your password is not correct.';
    if ($email === '')                                              return 'Please enter your new email address.';
    if (mb_strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Please enter a valid email address.';
    if (strcasecmp((string)$row[0]['email'], $email) === 0)         return 'That is already your email address.';
    if (db_rows($conn, "SELECT 1 FROM $table WHERE email = ? AND $column <> ?", 'ss', [$email, $id])) return 'That email is already used by another account.';

    try {
        $st = $conn->prepare("UPDATE $table SET email = ? WHERE $column = ?");
        $st->bind_param('ss', $email, $id); $st->execute(); $st->close();
    } catch (mysqli_sql_exception $ex) {
        if ($ex->getCode() === 1062) return 'That email is already used by another account.';
        error_log('change_email: ' . $ex->getMessage());
        return 'Something went wrong. Please try again.';
    }
    audit_log($conn, 'Updated', 'Changed their own email', $id);
    return null;
}

function render_password_form(string $action, bool $in_popup = false): void { ?>
        <form class="pw-form" id="pwForm" method="post" action="<?= e($action) ?>">
          <?= csrf_field() ?>
          <?php render_password_fields(); ?>
          <div class="pw-actions<?= $in_popup ? ' pw-actions-row' : '' ?>">
            <?php if ($in_popup): ?><button type="button" class="btn btn-lg" data-close>Cancel</button><?php endif; ?>
            <button type="submit" class="btn btn-gold btn-lg" id="pwSave">Save password</button>
          </div>
        </form>
<?php }

function render_password_fields(): void { ?>
          <div class="pw-field">
            <label for="pwCur">Current password</label>
            <div class="pw-box">
              <input type="password" id="pwCur" name="current" autocomplete="current-password" required>
              <button type="button" class="pw-toggle" data-toggle="pwCur" aria-pressed="false">Show</button>
            </div>
          </div>

          <div class="pw-field">
            <label for="pwNew">New password</label>
            <div class="pw-box">
              <input type="password" id="pwNew" name="new" autocomplete="new-password" minlength="8" required>
              <button type="button" class="pw-toggle" data-toggle="pwNew" aria-pressed="false">Show</button>
            </div>
            <div class="pw-hint" id="pwNewHint" aria-live="polite">At least 8 characters.</div>
          </div>

          <div class="pw-field">
            <label for="pwRep">Re-enter new password</label>
            <div class="pw-box">
              <input type="password" id="pwRep" name="confirm" autocomplete="new-password" minlength="8" required>
              <button type="button" class="pw-toggle" data-toggle="pwRep" aria-pressed="false">Show</button>
            </div>
            <div class="pw-hint" id="pwRepHint" aria-live="polite"></div>
          </div>
<?php }


function save_student_info(mysqli $conn, string $stu_id, array $in): ?string {
    $f = [];
    foreach (['program', 'year_level', 'section', 'contact_number', 'address', 'guardian_name', 'guardian_contact'] as $k) $f[$k] = input_str($in, $k);

    if ($f['program'] !== '' && student_program_title($f['program']) === null) return 'Please choose your program from the list.';
    if ($f['year_level'] !== '') {
        $group = student_program_group($f['program']);
        if ($group === null) return 'Choose your program before your year level.';
        if (!in_array($f['year_level'], STUDENT_YEAR_LEVELS[$group], true)) return 'Please choose a year level that matches your program.';
    }
    if (mb_strlen($f['section']) > 50)        return 'The section is too long (up to 50 characters).';
    if (mb_strlen($f['address']) > 255)       return 'The address is too long (up to 255 characters).';
    if (mb_strlen($f['guardian_name']) > 150) return 'The guardian\'s name is too long (up to 150 characters).';
    foreach (['contact_number' => 'Your contact number', 'guardian_contact' => 'The guardian\'s contact number'] as $k => $label) {
        if ($f[$k] !== '' && !preg_match('/^[0-9+() \-]{7,20}$/', $f[$k])) return $label . ' can only have digits, spaces, + - ( ) and be 7 to 20 characters long.';
    }

    $v = array_map(fn($x) => $x === '' ? null : $x, $f);
    try {
        $st = $conn->prepare('INSERT INTO student_info (stu_id, program, year_level, section, contact_number, address, guardian_name, guardian_contact)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                              ON DUPLICATE KEY UPDATE program = VALUES(program), year_level = VALUES(year_level), section = VALUES(section),
                                  contact_number = VALUES(contact_number), address = VALUES(address),
                                  guardian_name = VALUES(guardian_name), guardian_contact = VALUES(guardian_contact)');
        $st->bind_param('ssssssss', $stu_id, $v['program'], $v['year_level'], $v['section'], $v['contact_number'], $v['address'], $v['guardian_name'], $v['guardian_contact']);
        $st->execute(); $st->close();
    } catch (mysqli_sql_exception $ex) {
        error_log('save_student_info: ' . $ex->getMessage());
        return 'Something went wrong. Please try again.';
    }
    audit_log($conn, 'Updated', 'Updated their own information', $stu_id);
    return null;
}
