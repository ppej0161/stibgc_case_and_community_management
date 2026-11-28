<?php
require_once 'admin_layout.php';

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post_str('action');
    $back   = post_str('back');
    $back   = preg_match('/^admin_cases\.php(\?[\w=&%+.\-]*)?$/', $back) ? $back : 'admin_cases.php';

    if (!csrf_check()) {
        flash_set('cases_error', 'Your session expired. Please try again.');
        redirect($back);
    }
    if ($action === 'create') {
        [$errors, $new_id] = create_case($conn, $_POST);
        if (!$errors) {
            flash_set('cases_ok', "Case $new_id was created.");
            redirect('admin_cases.php');
        }
    } elseif ($action === 'status') {
        $cid = post_str('case_id'); $new = post_str('status');
        $was = db_rows($conn, 'SELECT status FROM cases WHERE case_id = ?', 's', [$cid])[0]['status'] ?? '';
        $pending = $new === 'Resolved' ? unfinished_services($conn, $cid) : 0;
        $err = update_case_status($conn, $cid, $new);
        if ($err)                                           flash_set('cases_error', $err);
        elseif ($was === 'Resolved' && $new !== 'Resolved') flash_set('cases_ok', 'Case reopened. Community service that was cancelled when it was resolved is not restored: assign a new one if the student still needs it.');
        elseif ($pending)                                   flash_set('cases_ok', 'Status updated. The unfinished community service for this case was cancelled.');
        else                                                flash_set('cases_ok', 'Status updated.');
        redirect($back);
    } elseif ($action === 'delete') {
        delete_case($conn, post_str('case_id'))
            ? flash_set('cases_ok', 'Case deleted.')
            : flash_set('cases_error', 'This case still has documents or service records linked to it, so it was not deleted.');
        redirect('admin_cases.php');
    }
}
$ok  = flash_get('cases_ok');
$bad = flash_get('cases_error');

$f = ['q' => get_str('q'), 'status' => get_str('status'), 'offense' => get_str('offense')];
[$rows, $total, $page] = list_cases($conn, $f, max(1, (int)get_str('page')));
$pages = max(1, (int)ceil($total / CASES_PER_PAGE));
$page_url = fn(int $p) => 'admin_cases.php?' . http_build_query(array_filter($f) + ['page' => $p]);
$d = case_summary($conn);
$officers = list_officers($conn);
$with_service = cases_with_service($conn);

admin_header('Student Cases', 'cases', 'STUDENT CASES', "{$d['active']} active - {$d['resolved_m']} resolved this month",
             '<button type="button" class="btn-outline" data-open-new>+ New case</button>',
             'theme-student');
?>

    <?php alerts($ok, $bad); ?>

    <form class="filters" method="get" action="admin_cases.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($f['q']) ?>" placeholder="Search by student name, student ID or case ID...">
        <span class="icon"></span>
      </div>
      <select name="status" onchange="this.form.submit()">
        <option value="">All statuses</option>
        <?php foreach (CASE_STATUSES as $s): ?><option<?= $s === $f['status'] ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select>
      <select name="offense" onchange="this.form.submit()">
        <option value="">All categories</option>
        <?php foreach (offense_category_labels() as $o): ?><option<?= $o === $f['offense'] ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
      </select>
    </form>

    <section class="table-panel">
      <div class="panel-title">Cases</div>
      <div class="panel-sub">Latest entries across all offense categories</div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Case ID</th><th>Student</th><th>Offense Type</th><th>Status</th><th>Date filed</th><th>Assigned to</th><th></th></tr></thead>
          <tbody>
            <?php if (!$rows): ?><tr><td colspan="7">No cases found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td class="case-id"><?= e($r['case_id']) ?></td>
                <td class="student"><?= e(student_label($r)) ?></td>
                <td class="student"><?= e($r['offense_type']) ?><?php if (!empty($r['offense_category'])): ?><div class="sub-time"><?= e($r['offense_category']) ?></div><?php endif; ?></td>
                <td class="status <?= case_status_class($r['status']) ?>"><?= e($r['status']) ?></td>
                <td class="student"><?= e(format_date($r['date_filed'])) ?></td>
                <td class="student"><?= e(case_officer($r)) ?></td>
                <td class="action"><button type="button" class="btn btn-view" data-view="<?= e(json_encode([
                    'case_id' => $r['case_id'], 'stu_id' => $r['stu_id'], 'student' => student_label($r),
                    'offense_type' => $r['offense_type'], 'category' => $r['offense_category'] ?? '', 'sanction' => $r['sanction'] ?? '',
                    'status' => $r['status'], 'assigned_to' => case_officer($r),
                    'date_filed' => format_date($r['date_filed']), 'description' => $r['description'] ?? '',
                    'has_service' => in_array($r['case_id'], $with_service, true),
                ])) ?>">View</button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php admin_pager($page, $pages, $total, CASES_PER_PAGE, count($rows), $page_url); ?>

  <div class="ac-ov<?= $errors ? ' show' : '' ?>" id="ovNew">
    <form class="ac-modal" method="post" action="admin_cases.php">
      <h3>New case</h3>
      <?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="ac-f">
        <div><label>Student ID *</label><input name="stu_id" required inputmode="numeric" placeholder="e.g. 02000123456" value="<?= e(post_str('stu_id')) ?>"></div>
        <div><label>Date filed *</label><input type="date" name="date_filed" required max="<?= date('Y-m-d') ?>" value="<?= e(post_str('date_filed') ?: date('Y-m-d')) ?>"></div>
        <div class="w"><label>Offense (STI Student Handbook) *</label>
          <select name="offense_type" id="nOffense" data-map="<?= e(json_encode(offense_map())) ?>" data-ladders="<?= e(json_encode(array_map(fn($d) => $d['sanctions'], OFFENSE_CATALOG))) ?>">
            <?php foreach (OFFENSE_CATALOG as $cat => $d): ?>
              <optgroup label="<?= e($cat) ?>">
                <?php foreach ($d['offenses'] as $o): ?><option<?= post_str('offense_type') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
              </optgroup>
            <?php endforeach; ?>
          </select>
          <p class="fine-print" id="nLadder" style="margin-top:8px"></p></div>
        <div class="w"><label>Assigned to</label>
          <select name="assigned_to">
            <?php $pick = post_str('assigned_to') ?: $_SESSION['admin_id']; foreach ($officers as $o): ?>
              <option value="<?= e($o['admin_id']) ?>"<?= (string)$o['admin_id'] === (string)$pick ? ' selected' : '' ?>><?= e(trim($o['first_name'] . ' ' . $o['last_name']) . (trim($o['role'] ?? '') !== '' ? ' (' . $o['role'] . ')' : '')) ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="w"><label>Description / incident details *</label><textarea name="description" required maxlength="2000" placeholder="What happened, where and when, and who was involved..."><?= e(post_str('description')) ?></textarea></div>
      </div>
      <p class="fine-print">The student will see this case in their My Cases page. New cases start as <b>Open</b>. The sanction is picked automatically from the student's earlier cases in the same category.</p>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Cancel</button><button class="btn btn-gold btn-lg">Create case</button></div>
    </form>
  </div>

  <div class="ac-ov" id="ovView">
    <div class="ac-modal">
      <h3 id="vTitle"></h3>
      <dl id="vDl"></dl>
      <form method="post" action="admin_cases.php" class="ac-f ac-statusrow" id="vStatusForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="status">
        <input type="hidden" name="case_id" id="vId">
        <input type="hidden" name="back" value="<?= e($page_url($page)) ?>">
        <div><label>Status</label><select name="status" id="vStatus"><?php foreach (CASE_STATUSES as $s): ?><option><?= e($s) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-gold btn-lg">Save status</button>
      </form>
      <div class="ac-split">
        <form method="post" action="admin_cases.php" data-confirm="Delete this case? This cannot be undone.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="case_id" id="vDid">
          <button class="btn btn-lg btn-danger">Delete</button>
        </form>
        <button type="button" class="btn btn-lg" data-close>Close</button>
      </div>
    </div>
  </div>

<?php admin_footer();