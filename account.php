<?php
require_once 'auth.php';
if (is_admin())        require_once 'admin_layout.php';
elseif (is_student())  require_once 'student_layout.php';
else                   redirect('login_web.php');
require_once 'accounts_lib.php';

$is_admin = is_admin();
$who      = (string)($is_admin ? $_SESSION['admin_id'] : $stu_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('acct_error', 'Your session expired. Please try again.');
    } elseif (post_str('action') === 'email') {
        $new = post_str('email');
        $err = change_email($conn, $is_admin ? 'admin' : 'student', $who, $new, post_raw('password'));
        if ($err) { flash_set('acct_email_error', $err); flash_set('acct_email_val', $new); }
        else      flash_set('acct_ok', 'Your email was changed.');
    } elseif (!$is_admin && post_str('action') === 'info') {
        $err = save_student_info($conn, $who, $_POST);
        if ($err) { flash_set('acct_error', $err); flash_set('acct_form', json_encode(array_diff_key($_POST, ['csrf' => 1, 'action' => 1]))); }
        else      flash_set('acct_ok', 'Your information was saved.');
    } else {
        $err = change_password($conn, $is_admin ? 'admin' : 'student', $who, post_raw('current'), post_raw('new'), post_raw('confirm'));
        $err ? flash_set('acct_pw_error', $err) : flash_set('acct_ok', 'Your password was changed.');
    }
    redirect('account.php');
}
$ok  = flash_get('acct_ok');
$bad = flash_get('acct_error');
$pw_bad = flash_get('acct_pw_error');
$em_bad = flash_get('acct_email_error');
$em_val = flash_get('acct_email_val');
$draft = json_decode((string)flash_get('acct_form'), true) ?: [];

$me = $is_admin
    ? (db_rows($conn, 'SELECT admin_id, first_name, last_name, email, role, last_login FROM admin_account WHERE admin_id = ?', 's', [$who])[0] ?? [])
    : student_profile($conn, $who);

$full     = trim(($me['first_name'] ?? '') . ' ' . ($me['last_name'] ?? ''));
$initials = mb_strtoupper(mb_substr(trim($me['first_name'] ?? ''), 0, 1) . mb_substr(trim($me['last_name'] ?? ''), 0, 1));
$tag      = $is_admin ? ($me['role'] ?: 'No role') : 'Student';
$program  = trim(($me['program'] ?? '') . ' ' . ($me['year_level'] ?? ''));

if ($is_admin) admin_header('My Account', 'account', 'MY ACCOUNT', $full, '', 'theme-student');
else           student_header('My Account', 'account', 'MY ACCOUNT', student_summary_line($conn, $who));
?>

    <?php alerts($ok, $bad); ?>

    <section class="acct<?= $is_admin ? '' : ' acct-wide' ?>">
      <div class="panel">
        <div class="acct-id">
          <div class="acct-initials" aria-hidden="true"><?= e($initials) ?></div>
          <div><div class="acct-name"><?= e($full) ?></div><span class="acct-tag"><?= e($tag) ?></span></div>
        </div>
        <dl class="kv">
          <div><dt><?= $is_admin ? 'Admin ID' : 'Student number' ?></dt><dd><?= e($who) ?></dd></div>
          <div><dt>Email</dt><dd><?= e($me['email'] ?? '') ?></dd></div>
          <?php if ($is_admin): ?>
            <div><dt>Last sign-in</dt><dd><?= e(format_date($me['last_login'] ?? null)) ?><?= !empty($me['last_login']) ? ', ' . e(date('g:i A', strtotime($me['last_login']))) : '' ?></dd></div>
          <?php else: ?>
            <div><dt>Program</dt><dd><?= e($program !== '' ? $program : 'Not set') ?></dd></div>
            <?php if (trim((string)($me['section'] ?? '')) !== ''): ?><div><dt>Section</dt><dd><?= e($me['section']) ?></dd></div><?php endif; ?>
          <?php endif; ?>
        </dl>
        <p class="fine-print"><?= $is_admin ? 'To change your name or role, ask an Administrator.' : 'To change your name, ask the Discipline Office.' ?></p>
        <div class="acct-sep"></div>
        <div class="acct-btns">
          <button type="button" class="btn btn-lg" data-open-email>Change email</button>
          <button type="button" class="btn btn-lg" data-open-password>Change password</button>
        </div>
      </div>

      <?php if (!$is_admin):
        $val   = fn(string $k) => (string)($draft[$k] ?? $me[$k] ?? '');
        $group = student_program_group($val('program'));
        $map   = [];
        foreach (STUDENT_PROGRAMS as $g => $list) foreach ($list as $code => $title) $map[$code] = $g; ?>
      <div class="panel">
        <form class="info-form" method="post" action="account.php">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="info">

          <div class="panel-title">My information</div>
          <div class="panel-sub">Keep this up to date so the Discipline Office can reach you and your guardian.</div>
          <div class="info-grid">
            <div class="info-field"><label for="inProgram">Program</label>
              <select id="inProgram" name="program" data-groups="<?= e(json_encode($map)) ?>" data-levels="<?= e(json_encode(STUDENT_YEAR_LEVELS)) ?>">
                <option value="">Select your program</option>
                <?php foreach (STUDENT_PROGRAMS as $g => $list): ?>
                  <optgroup label="<?= e($g) ?>">
                    <?php foreach ($list as $code => $title): ?><option value="<?= e($code) ?>"<?= $val('program') === $code ? ' selected' : '' ?>><?= e($code . ' - ' . $title) ?></option><?php endforeach; ?>
                  </optgroup>
                <?php endforeach; ?>
              </select></div>
            <div class="info-field"><label for="inYear">Year level</label>
              <select id="inYear" name="year_level">
                <option value="">Select year level</option>
                <?php foreach (STUDENT_YEAR_LEVELS[$group] ?? [] as $lvl): ?><option<?= $val('year_level') === $lvl ? ' selected' : '' ?>><?= e($lvl) ?></option><?php endforeach; ?>
              </select></div>
            <div class="info-field"><label for="inSection">Section</label><input id="inSection" name="section" maxlength="50" value="<?= e($val('section')) ?>"></div>
            <div class="info-field"><label for="inPhone">Contact number</label><input id="inPhone" name="contact_number" type="tel" maxlength="20" autocomplete="tel" value="<?= e($val('contact_number')) ?>"></div>
            <div class="info-field w"><label for="inAddress">Address</label><input id="inAddress" name="address" maxlength="255" autocomplete="street-address" value="<?= e($val('address')) ?>"></div>
            <div class="info-field"><label for="inGName">Guardian's name</label><input id="inGName" name="guardian_name" maxlength="150" value="<?= e($val('guardian_name')) ?>"></div>
            <div class="info-field"><label for="inGPhone">Guardian's contact number</label><input id="inGPhone" name="guardian_contact" type="tel" maxlength="20" value="<?= e($val('guardian_contact')) ?>"></div>
          </div>

          <div class="info-actions"><button type="submit" class="btn btn-gold btn-lg">Save information</button></div>
        </form>
      </div>
      <?php endif; ?>
    </section>

  <div class="ac-ov<?= $em_bad ? ' show' : '' ?>" id="ovEmail">
    <div class="ac-modal">
      <h3>Change email</h3>
      <?php if ($em_bad): ?><div class="alert bad"><?= e($em_bad) ?></div><?php endif; ?>
      <p class="fine-print">Enter your new email address and your current password to confirm it is you.</p>
      <form class="pw-form" id="emailForm" method="post" action="account.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="email">
        <div class="pw-field">
          <label for="emNew">New email</label>
          <div class="pw-box plain"><input type="email" id="emNew" name="email" maxlength="255" autocomplete="email" required value="<?= e($em_val ?? ($me['email'] ?? '')) ?>"></div>
        </div>
        <div class="pw-field">
          <label for="emPass">Current password</label>
          <div class="pw-box plain"><input type="password" id="emPass" name="password" autocomplete="current-password" required></div>
        </div>
        <div class="pw-actions pw-actions-row">
          <button type="button" class="btn btn-lg" data-close>Cancel</button>
          <button type="submit" class="btn btn-gold btn-lg">Save email</button>
        </div>
      </form>
    </div>
  </div>

  <div class="ac-ov<?= $pw_bad ? ' show' : '' ?>" id="ovPassword">
    <div class="ac-modal">
      <h3>Change password</h3>
      <?php if ($pw_bad): ?><div class="alert bad"><?= e($pw_bad) ?></div><?php endif; ?>
      <p class="fine-print">Use at least 8 characters. You'll stay signed in on this device.</p>
      <?php render_password_form('account.php', true); ?>
    </div>
  </div>

<?php $is_admin ? admin_footer() : student_footer();
