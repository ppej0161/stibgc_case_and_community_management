<?php
require_once 'admin_layout.php';

if (!is_administrator()) {
    flash_set('access_denied', 'Only an Administrator can manage accounts and roles.');
    redirect('admin_main_web.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = post_str('back');
    $back = preg_match('/^admin_student_accounts\.php(\?[\w=&%+.\-]*)?$/', $back) ? $back : 'admin_student_accounts.php';

    if (!csrf_check()) flash_set('stuacc_error', 'Your session expired. Please try again.');
    elseif (post_str('action') === 'reset') {
        $err = reset_student_password($conn, post_str('stu_id'), post_raw('new_password'));
        $err ? flash_set('stuacc_error', $err) : flash_set('stuacc_ok', 'Password changed and any sign-in lockout was lifted. Give the student the new password.');
    }
    redirect($back);
}
$ok  = flash_get('stuacc_ok');
$bad = flash_get('stuacc_error');

$f = ['q' => get_str('q'), 'record' => ''];
[$rows, $total, $page] = list_students($conn, $f, max(1, (int)get_str('page')));
$pages    = max(1, (int)ceil($total / STUDENTS_PER_PAGE));
$info = [];
if ($rows) {
    $ids = array_map(fn($r) => (string)$r['stu_id'], $rows);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_rows($conn, "SELECT stu_id, program, year_level, section, contact_number, address, guardian_name, guardian_contact FROM student_info WHERE stu_id IN ($marks)", str_repeat('s', count($ids)), $ids) as $i) {
        $info[(string)$i['stu_id']] = $i;
    }
}
$page_url = fn(int $p) => 'admin_student_accounts.php?' . http_build_query(array_filter(['q' => $f['q']]) + ['page' => $p]);

admin_header('Student Accounts', 'roles', 'USER ROLES &amp; ACCOUNTS', $total . ' student account' . ($total === 1 ? '' : 's') . ' - reset a password for a student who is locked out',
             '', 'theme-student');
?>

    <nav class="role-tabs">
      <a href="admin_users.php">Staff accounts</a>
      <a href="admin_student_accounts.php" class="on">Student accounts</a>
    </nav>

    <?php alerts($ok, $bad); ?>

    <form class="filters" method="get" action="admin_student_accounts.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($f['q']) ?>" placeholder="Search by name, student ID or email...">
        <span class="icon"></span>
      </div>
    </form>

    <section class="table-panel">
      <div class="panel-title">Student accounts</div>
      <div class="panel-sub">Every registered student. Their cases and community service are under Student Records.</div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Student</th><th>Email</th><th>Program</th><th></th></tr></thead>
          <tbody>
            <?php if (!$rows): ?><tr><td colspan="4">No students found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): $sid = (string)$r['stu_id']; $program = trim(($r['program'] ?? '') . ' ' . ($r['year_level'] ?? ''));
              $i = $info[$sid] ?? []; $code = (string)($i['program'] ?? $r['program'] ?? '');
              $details = [
                  'id' => $sid, 'name' => trim($r['first_name'] . ' ' . $r['last_name']), 'email' => (string)$r['email'],
                  'program' => $code !== '' ? $code . (($t = student_program_title($code)) ? ' - ' . $t : '') : '',
                  'year_level' => (string)($i['year_level'] ?? $r['year_level'] ?? ''), 'section' => (string)($i['section'] ?? ''),
                  'contact_number' => (string)($i['contact_number'] ?? ''), 'address' => (string)($i['address'] ?? ''),
                  'guardian_name' => (string)($i['guardian_name'] ?? ''), 'guardian_contact' => (string)($i['guardian_contact'] ?? ''),
              ]; ?>
              <tr>
                <td class="student"><?= e(student_label($r)) ?><div class="sub-time"><?= e($sid) ?></div></td>
                <td class="dim"><?= e($r['email']) ?></td>
                <td class="student"><?php if ($program !== ''): ?><?= e($program) ?><?php if ($full = student_program_title((string)($r['program'] ?? ''))): ?><div class="sub-time"><?= e($full) ?></div><?php endif; ?><?php else: ?><span class="dim">Not set</span><?php endif; ?></td>
                <td class="action"><button type="button" class="pill-btn pill-soft" data-info="<?= e(json_encode($details)) ?>">Show info</button><button type="button" class="pill-btn" data-reset="<?= e(json_encode(['id' => $sid, 'name' => student_label($r)])) ?>">Reset password</button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php admin_pager($page, $pages, $total, STUDENTS_PER_PAGE, count($rows), $page_url); ?>

  <div class="ac-ov" id="ovInfo">
    <div class="ac-modal">
      <h3 id="iName"></h3>
      <dl class="info-dl" id="iDl"></dl>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Close</button></div>
    </div>
  </div>

  <div class="ac-ov" id="ovReset">
    <form class="ac-modal" method="post" action="admin_student_accounts.php">
      <h3>Reset password</h3>
      <p class="fine-print" id="rInfo" style="margin-top:0"></p>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset">
      <input type="hidden" name="stu_id" id="rId">
      <input type="hidden" name="back" value="<?= e($page_url($page)) ?>">
      <div class="ac-f">
        <div class="w"><label>New password (at least 8 characters) *</label>
          <input type="password" name="new_password" id="rPass" minlength="8" required autocomplete="new-password"></div>
      </div>
      <p class="fine-print">The student's old password stops working right away. Give them the new one and ask them to change it from My Account.</p>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Cancel</button><button class="btn btn-gold btn-lg">Reset password</button></div>
    </form>
  </div>

<?php admin_footer();
