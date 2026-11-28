<?php
require_once 'admin_layout.php';

$admin_name = $_SESSION['admin_name'];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) { flash_set('svc_error', 'Your session expired. Please try again.'); redirect('admin_service.php'); }
    $action = post_str('action');
    if ($action === 'assign') {
        $errors = create_service($conn, $_POST);
        if (!$errors) { flash_set('svc_ok', 'Community service assigned. Press Start when the student begins.'); redirect('admin_service.php'); }
    } elseif ($action === 'start' || $action === 'end') {
        $id  = post_str('service_id');
        $err = $action === 'start'
            ? start_session($conn, $id, $admin_name, post_str('task_title'), post_str('location'))
            : end_session($conn, $id, $admin_name);
        if ($err) flash_set('svc_error', $err);
        elseif ($action === 'start') flash_set('svc_ok', 'Session started. The start time was recorded.');
        else {
            $after = db_rows($conn, 'SELECT status FROM community_service WHERE id = ?', 's', [$id]);
            flash_set('svc_ok', ($after[0]['status'] ?? '') === 'Completed'
                ? 'All hours are completed. The community service is finished and the case was marked Resolved.'
                : 'Session ended. The time was added to the total.');
        }
        $back = post_str('back');
        redirect(preg_match('/^admin_service\.php(\?[\w=&%+.\-]*)?$/', $back) ? $back : 'admin_service.php');
    }
}
$ok  = flash_get('svc_ok');
$bad = flash_get('svc_error');

$all   = list_services($conn);
$open  = open_sessions($conn);
$stats = service_stats($all);
$q = get_str('q'); $fs = get_str('status');
$rows = array_values(array_filter($all, function ($r) use ($q, $fs) {
    if ($fs !== '' && service_status_label($r) !== $fs) return false;
    return $q === '' || stripos($r['case_id'] . ' ' . student_label($r) . ' ' . $r['stu_id'] . ' ' . $r['location'] . ' ' . $r['task_title'], $q) !== false;
}));
$total = count($rows);
$pages = max(1, (int)ceil($total / SERVICE_PER_PAGE));
$page  = max(1, min((int)get_str('page'), $pages));
$shown = array_slice($rows, ($page - 1) * SERVICE_PER_PAGE, SERVICE_PER_PAGE);
$page_url = fn(int $p) => 'admin_service.php?' . http_build_query(array_filter(['q' => $q, 'status' => $fs]) + ['page' => $p]);
$cases = assignable_cases($conn);
$hist  = session_history($conn, array_map(fn($r) => (string)$r['id'], $shown));

admin_header('Community Service', 'service', 'COMMUNITY SERVICE',
    "{$stats['students']} student" . ($stats['students'] === 1 ? '' : 's') . " currently assigned - {$stats['sites']} partner site" . ($stats['sites'] === 1 ? '' : 's'),
    '<button type="button" class="btn-outline" data-open-assign>+ Assign community service</button>', 'theme-student');
?>

    <?php alerts($ok, $bad); ?>

    <section class="stats">
      <div class="stat"><div class="label">In progress</div><div class="value"><?= $stats['In progress'] ?></div></div>
      <div class="stat"><div class="label">Completed</div><div class="value"><?= $stats['Completed'] ?></div></div>
      <div class="stat"><div class="label">Overdue</div><div class="value"><?= $stats['Overdue'] ?></div></div>
      <div class="stat"><div class="label">Avg. hours assigned</div><div class="value"><?= $stats['avg'] ?></div></div>
    </section>

    <form class="filters" method="get" action="admin_service.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by student, case ID or site...">
        <span class="icon"></span>
      </div>
      <select name="status" onchange="this.form.submit()">
        <option value="">All statuses</option>
        <?php foreach (['Not started', 'In progress', 'Completed', 'Overdue', 'Cancelled'] as $s): ?><option<?= $s === $fs ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
      </select>
    </form>

    <section class="table-panel">
      <div class="panel-title">Community service</div>
      <div class="panel-sub">Progress of students' community service</div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Case ID</th><th>Student</th><th>Site</th><th>Progress</th><th>Due</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php if (!$shown): ?><tr><td colspan="7">No community service found.</td></tr><?php endif; ?>
            <?php foreach ($shown as $r):
              $id = (string)$r['id']; $label = service_status_label($r); $req = (int)$r['hours_required'];
              $mins = service_minutes($r); $pct = $req > 0 ? min(100, (int)round($mins / ($req * 60) * 100)) : 0;
              $run = $open[$id] ?? null; $cls = service_status_class($label); ?>
              <tr>
                <td class="case-id"><?= e($r['case_id'] ?? '-') ?></td>
                <td class="student"><?= e(student_label($r)) ?></td>
                <td class="student"><?= trim((string)$r['location']) !== '' ? e($r['location']) : '<span class="dim">Not set yet</span>' ?>
                  <?php if (trim((string)$r['task_title']) !== ''): ?><div class="sub-time"><?= e($r['task_title']) ?></div><?php endif; ?>
                  <div class="sub-time"><?php
                    if ($run) echo '<span class="run-dot"></span>Running since ' . e(fmt_time($run));
                    elseif ($label === 'Completed') echo 'Finished';
                    elseif ($label === 'Cancelled') echo 'Case resolved';
                    elseif (!empty($r['start_time'])) echo 'Started ' . e(fmt_time($r['start_time']));
                    else echo 'Not started'; ?></div></td>
                <td><div class="prog-cell">
                  <div class="progress"><div class="progress-fill <?= $cls ?>" style="width:<?= $pct ?>%"></div></div>
                  <span class="prog-text"><?= e(fmt_duration($mins)) ?> / <?= $req ?> hrs</span></div></td>
                <td class="student"><?= e(format_date($r['due_date'])) ?></td>
                <td class="status <?= $cls ?>"><?= e($label) ?></td>
                <td class="action">
                  <?php if ($label === 'Completed' || $label === 'Cancelled'): ?>
                    <button type="button" class="pill-btn" data-assign-next="<?= e($r['stu_id']) ?>">Assign next task</button>
                  <?php elseif ($run): ?>
                    <span class="run-timer" data-elapsed="<?= max(0, time() - strtotime($run)) ?>" data-remaining="<?= max(0, ($req * 60 - $mins) * 60 - (time() - strtotime($run))) ?>"></span>
                    <form method="post" action="admin_service.php" style="display:inline" data-confirm="End this session? The end time is recorded now and the time is added to the total.">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="end">
                      <input type="hidden" name="service_id" value="<?= e($id) ?>">
                      <input type="hidden" name="back" value="<?= e($page_url($page)) ?>">
                      <button class="pill-btn pill-end">End session</button>
                    </form>
                  <?php else: ?>
                    <button type="button" class="pill-btn" data-start="<?= e(json_encode(['service_id' => $id, 'student' => student_label($r), 'task' => $r['task_title'], 'site' => $r['location']])) ?>">Start</button>
                  <?php endif; ?>
                  <?php if (!empty($hist[$id])): ?>
                    <button type="button" class="pill-btn pill-soft" data-history="<?= e(json_encode(['student' => student_label($r), 'rows' => $hist[$id]])) ?>">History</button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php admin_pager($page, $pages, $total, SERVICE_PER_PAGE, count($shown), $page_url); ?>

  <div class="ac-ov<?= $errors ? ' show' : '' ?>" id="ovAssign">
    <form class="ac-modal" method="post" action="admin_service.php">
      <h3>Assign community service</h3>
      <?php foreach ($errors as $er): ?><div class="alert bad"><?= e($er) ?></div><?php endforeach; ?>
      <?php if (!$cases): ?><div class="alert bad">No open case can take a new community service: resolved cases need none, and a student can only do one task at a time.</div><?php endif; ?>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="assign">
      <div class="ac-f">
        <div class="w"><label>Case / student *</label>
          <select name="case_id" id="aCase" required>
            <?php foreach ($cases as $c): ?>
              <option value="<?= e($c['case_id']) ?>" data-stu="<?= e($c['stu_id']) ?>"<?= post_str('case_id') === $c['case_id'] ? ' selected' : '' ?>><?= e($c['case_id'] . ' - ' . student_label($c) . ' (' . $c['offense_type'] . ')') ?></option>
            <?php endforeach; ?>
          </select></div>
        <div><label>Total hours to complete *</label><input type="number" name="hours_required" min="1" max="500" required value="<?= e(post_str('hours_required') ?: '48') ?>"></div>
        <div><label>Due date *</label><input type="date" name="due_date" required min="<?= date('Y-m-d') ?>" value="<?= e(post_str('due_date') ?: date('Y-m-d', strtotime('+30 days'))) ?>"></div>
      </div>
      <p class="fine-print">The task and site are asked when you press Start. The start and end times are recorded automatically when you press Start and End Session. The case becomes Compliance pending and is marked Resolved automatically once all the hours are done. If the case is resolved first, this community service is cancelled. A student can do one task at a time.</p>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Cancel</button><button class="btn btn-gold btn-lg"<?= $cases ? '' : ' disabled' ?>>Assign</button></div>
    </form>
  </div>

  <div class="ac-ov" id="ovStart">
    <form class="ac-modal" method="post" action="admin_service.php">
      <h3>Start session</h3>
      <p class="fine-print" id="sInfo" style="margin-top:0"></p>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="start">
      <input type="hidden" name="service_id" id="sId">
      <input type="hidden" name="back" value="<?= e($page_url($page)) ?>">
      <div class="ac-f">
        <div class="w"><label>Task the student will do *</label><input name="task_title" id="sTask" maxlength="100" required pattern=".*\S.*" title="Please fill in the task" list="tasks" placeholder="e.g. Shelving books" autocomplete="off"></div>
        <div class="w"><label>Site *</label><input name="location" id="sSite" maxlength="100" required pattern=".*\S.*" title="Please fill in the site" list="sites" placeholder="e.g. Library" autocomplete="off"></div>
      </div>
      <datalist id="tasks"><?php foreach (array_unique(array_filter(array_column($all, 'task_title'), fn($v) => trim((string)$v) !== '')) as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
      <datalist id="sites"><?php foreach (array_unique(array_filter(array_column($all, 'location'), fn($v) => trim((string)$v) !== '')) as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
      <p class="fine-print">Change the task or site if the student is doing something different this time. The start time is recorded automatically when you press Start, and the task is saved with this session.</p>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Cancel</button><button class="btn btn-gold btn-lg">Start</button></div>
    </form>
  </div>

  <div class="ac-ov" id="ovHist">
    <div class="ac-modal" style="max-width:680px">
      <h3>Session history</h3>
      <p class="fine-print" id="hInfo" style="margin-top:0"></p>
      <div class="table-wrap"><table>
        <thead><tr><th>Date</th><th>Task done</th><th>Time</th><th>Duration</th></tr></thead>
        <tbody id="hBody"></tbody>
      </table></div>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Close</button></div>
    </div>
  </div>

<?php admin_footer();
