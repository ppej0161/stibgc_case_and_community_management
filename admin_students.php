<?php
require_once 'admin_layout.php';

$f = ['q' => get_str('q'), 'record' => get_str('record')];
[$rows, $total, $page] = list_students($conn, $f, max(1, (int)get_str('page')));
$pages    = max(1, (int)ceil($total / STUDENTS_PER_PAGE));
$page_url = fn(int $p) => 'admin_students.php?' . http_build_query(array_filter($f) + ['page' => $p]);
$details  = student_details($conn, array_map(fn($r) => (string)$r['stu_id'], $rows));

admin_header('Student Records', 'records', 'STUDENT RECORDS', $total . ' student' . ($total === 1 ? '' : 's') . ' registered', '', 'theme-student');
?>

    <form class="filters" method="get" action="admin_students.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($f['q']) ?>" placeholder="Search by name, student ID or email...">
        <span class="icon"></span>
      </div>
      <select name="record" onchange="this.form.submit()">
        <option value="">All students</option>
        <option value="open"<?= $f['record'] === 'open' ? ' selected' : '' ?>>With open cases</option>
        <option value="clear"<?= $f['record'] === 'clear' ? ' selected' : '' ?>>No open cases</option>
      </select>
    </form>

    <section class="table-panel">
      <div class="panel-title">Students</div>
      <div class="panel-sub">Every registered student with their cases and community service</div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Student</th><th>Email</th><th>Cases (open / total)</th><th>Community service</th><th>Record</th><th></th></tr></thead>
          <tbody>
            <?php if (!$rows): ?><tr><td colspan="6">No students found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r):
              $sid = (string)$r['stu_id']; [$rec, $rec_class] = student_record_status((int)$r['cases_open'], (int)$r['cases_total']);
              $data = [
                  'id' => $sid, 'name' => student_label($r), 'email' => $r['email'], 'program' => trim(($r['program'] ?? '') . ' ' . ($r['year_level'] ?? '')),
                  'record' => [$rec, $rec_class], 'open' => (int)$r['cases_open'], 'total' => (int)$r['cases_total'],
                  'hours' => (int)$r['svc_required'] > 0 ? fmt_duration((int)$r['svc_minutes']) . ' / ' . (int)$r['svc_required'] . ' hrs' : '-',
                  'cases' => array_map(fn($c) => [$c['case_id'], $c['offense_type'], [$c['status'], case_status_class($c['status'])], format_date($c['date_filed'])], $details['cases'][$sid] ?? []),
                  'services' => array_map(function ($s) {
                      $label = service_status_label($s); $cls = service_status_class($label);
                      $what = trim(trim((string)$s['task_title']) . ' - ' . trim((string)$s['location']), ' -');
                      return [$s['case_id'] ?? '-', $what !== '' ? $what : 'Task and site set on start',
                              fmt_duration((int)$s['minutes_completed']) . ' / ' . (int)$s['hours_required'] . ' hrs', [$label, $cls], format_date($s['due_date'])];
                  }, $details['services'][$sid] ?? []),
              ]; ?>
              <tr>
                <td class="student"><?= e(student_label($r)) ?><div class="sub-time"><?= e($sid) ?></div></td>
                <td class="dim"><?= e($r['email']) ?></td>
                <td class="student"><?= (int)$r['cases_open'] ?> / <?= (int)$r['cases_total'] ?></td>
                <td class="student"><?= (int)$r['svc_required'] > 0 ? e(fmt_duration((int)$r['svc_minutes']) . ' / ' . (int)$r['svc_required'] . ' hrs') : '-' ?></td>
                <td class="status <?= $rec_class ?>"><?= e($rec) ?></td>
                <td class="action"><button type="button" class="btn btn-view" data-student="<?= e(json_encode($data)) ?>">View</button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php admin_pager($page, $pages, $total, STUDENTS_PER_PAGE, count($rows), $page_url); ?>

  <div class="ac-ov" id="ovStudent">
    <div class="ac-modal sr-modal">
      <div class="sr-head">
        <div>
          <div class="sr-name" id="sName"></div>
          <div class="sr-meta">
            <span class="sr-chip" id="sId"></span>
            <span class="sr-chip" id="sEmail"></span>
            <span class="sr-chip" id="sProgram"></span>
          </div>
        </div>
        <span class="sr-rec status" id="sRec"></span>
      </div>

      <div class="sr-body">
        <div class="sr-tiles">
          <div class="sr-tile"><div class="sr-tile-label">Open cases</div><div class="sr-tile-value" id="sOpen"></div></div>
          <div class="sr-tile"><div class="sr-tile-label">Total cases</div><div class="sr-tile-value" id="sTotal"></div></div>
          <div class="sr-tile"><div class="sr-tile-label">Service hours</div><div class="sr-tile-value" id="sHours"></div></div>
        </div>

        <div class="sr-section">
          <div class="sr-title">Cases <span class="sr-count" id="sCasesN"></span></div>
          <div class="table-wrap"><table class="sr-table">
            <thead><tr><th>Case ID</th><th>Offense</th><th>Status</th><th>Filed</th></tr></thead>
            <tbody id="sCases"></tbody>
          </table></div>
        </div>

        <div class="sr-section">
          <div class="sr-title">Community service <span class="sr-count" id="sSvcN"></span></div>
          <div class="table-wrap"><table class="sr-table">
            <thead><tr><th>Case</th><th>Task and site</th><th>Progress</th><th>Status</th><th>Due</th></tr></thead>
            <tbody id="sService"></tbody>
          </table></div>
        </div>
      </div>

      <div class="sr-foot"><button type="button" class="btn btn-lg" data-close>Close</button></div>
    </div>
  </div>

<?php admin_footer();
