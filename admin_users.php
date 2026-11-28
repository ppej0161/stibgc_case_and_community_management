<?php
require_once 'admin_layout.php';
require_once 'accounts_lib.php';

if (!is_administrator()) {
    flash_set('access_denied', 'Only an Administrator can manage accounts and roles.');
    redirect('admin_main_web.php');
}

$me = $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { flash_set('users_error', 'Your session expired. Please try again.'); redirect('admin_users.php'); }
    $id     = post_str('admin_id');
    $action = post_str('action');

    if ($action === 'edit') {
        $err = update_account($conn, $_POST);
        $err ? flash_set('users_error', $err) : flash_set('users_ok', 'Account updated.');
    } elseif ($action === 'status') {
        $to = post_str('status') === 'Disabled' ? 'Disabled' : 'Active';
        if ($id === $me) flash_set('users_error', 'You cannot disable your own account.');
        elseif ($err = set_account_status($conn, $id, $to)) flash_set('users_error', $err);
        else flash_set('users_ok', $to === 'Disabled' ? 'Account disabled. They can no longer sign in.' : 'Account enabled.');
    } elseif ($action === 'delete') {
        if ($id === $me) flash_set('users_error', 'You cannot delete your own account.');
        elseif ($err = delete_account($conn, $id)) flash_set('users_error', $err);
        else flash_set('users_ok', 'Account deleted.');
    }
    redirect('admin_users.php');
}

$ok  = flash_get('users_ok') ?? flash_get('admin_register_ok');
$bad = flash_get('users_error');
$accounts = list_accounts($conn);

admin_header('User Roles & Accounts', 'roles', 'USER ROLES &amp; ACCOUNTS', count($accounts) . ' staff account' . (count($accounts) === 1 ? '' : 's') . ' - role-based access center',
             '', 'theme-student');
?>

    <nav class="role-tabs">
      <a href="admin_users.php" class="on">Staff accounts</a>
      <a href="admin_student_accounts.php">Student accounts</a>
      <a class="btn-outline" href="register_web_admin.php">+ Create account</a>
    </nav>

    <?php alerts($ok, $bad); ?>

    <section class="table-panel">
      <div class="panel-title">Accounts</div>
      <div class="panel-sub">All registered accounts in the system</div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>User</th><th>Role</th><th>Department</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($accounts as $a): $off = $a['status'] === 'Disabled'; $self = $a['admin_id'] === $me; ?>
              <tr<?= $off ? ' class="is-off"' : '' ?>>
                <td class="student"><?= e(trim($a['first_name'] . ' ' . $a['last_name'])) ?><div class="sub-time"><?= e($a['admin_id']) ?></div></td>
                <td><span class="role-pill <?= role_pill_class((string)$a['role']) ?>"><?= e($a['role'] ?: 'No role') ?></span></td>
                <td class="dim"><?= e(ROLE_DEPARTMENT[$a['role']] ?? '-') ?></td>
                <td class="student"><span class="st-dot<?= $off ? ' off' : '' ?>"></span><?= e($a['status']) ?></td>
                <td class="student"><?= e(last_active_label($a['last_login'])) ?></td>
                <td class="action">
                  <?php if ($self): ?>
                    <span class="pill-you" title="Your own account: change your password in My Account">You</span>
                  <?php else: ?>
                  <button type="button" class="pill-btn" data-edit="<?= e(json_encode([
                      'admin_id' => $a['admin_id'], 'first_name' => $a['first_name'], 'last_name' => $a['last_name'],
                      'email' => $a['email'], 'role' => $a['role'],
                  ])) ?>">Edit</button>
                    <form method="post" action="admin_users.php" style="display:inline"
                          data-confirm="<?= $off ? 'Enable this account?' : 'Disable this account? They will no longer be able to sign in.' ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="status">
                      <input type="hidden" name="admin_id" value="<?= e($a['admin_id']) ?>">
                      <input type="hidden" name="status" value="<?= $off ? 'Active' : 'Disabled' ?>">
                      <button class="pill-btn"><?= $off ? 'Enable' : 'Disable' ?></button>
                    </form>
                    <form method="post" action="admin_users.php" style="display:inline"
                          data-confirm="Delete this account permanently? This cannot be undone.">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="admin_id" value="<?= e($a['admin_id']) ?>">
                      <button class="pill-btn pill-end">Delete</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

  <div class="ac-ov" id="ovEdit">
    <form class="ac-modal" method="post" action="admin_users.php">
      <h3>Edit account</h3>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="admin_id" id="eId">
      <div class="ac-f">
        <div><label>First name</label><input name="first_name" id="eFirst" required></div>
        <div><label>Last name</label><input name="last_name" id="eLast" required></div>
        <div><label>Role</label><select name="role" id="eRole"><?php foreach (ADMIN_ROLES as $r): ?><option><?= e($r) ?></option><?php endforeach; ?></select></div>
        <div><label>Email</label><input type="email" name="email" id="eEmail" required></div>
        <div class="w"><label>New password (leave blank to keep the current one)</label><input type="password" name="new_password" autocomplete="new-password" minlength="8"></div>
      </div>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Cancel</button><button class="btn btn-gold btn-lg">Save changes</button></div>
    </form>
  </div>

<?php admin_footer();
