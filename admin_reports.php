<?php
require_once 'admin_layout.php';

function report_range(): array {
    $from = get_str('from'); $to = get_str('to');
    if (!is_valid_date($from)) $from = date('Y-01-01');
    if (!is_valid_date($to))   $to   = date('Y-m-d');
    return $from <= $to ? [$from, $to] : [$to, $from];
}

function report_summary(mysqli $conn, string $from, string $to): array {
    $c = db_rows($conn, "SELECT COUNT(*) filed, COALESCE(SUM(status = 'Resolved'), 0) resolved, COUNT(DISTINCT stu_id) students
                         FROM cases WHERE date_filed BETWEEN ? AND ?", 'ss', [$from, $to])[0];
    $h = db_rows($conn, "SELECT COALESCE(SUM(minutes_completed), 0) minutes FROM community_service WHERE status <> 'Cancelled' AND COALESCE(assigned_date, due_date) BETWEEN ? AND ?", 'ss', [$from, $to])[0];
    $a = db_rows($conn, "SELECT COUNT(*) n FROM community_service WHERE status <> 'Cancelled' AND COALESCE(assigned_date, due_date) BETWEEN ? AND ?", 'ss', [$from, $to])[0];
    return [
        'filed' => (int)$c['filed'], 'resolved' => (int)$c['resolved'], 'open' => (int)$c['filed'] - (int)$c['resolved'],
        'students' => (int)$c['students'], 'minutes' => (int)$h['minutes'], 'assignments' => (int)$a['n'],
    ];
}

function report_by_offense(mysqli $conn, string $from, string $to): array {
    return db_rows($conn, "SELECT COALESCE(NULLIF(offense_category, ''), offense_type) label, COUNT(*) filed, COALESCE(SUM(status = 'Resolved'), 0) resolved
                           FROM cases WHERE date_filed BETWEEN ? AND ? GROUP BY label ORDER BY filed DESC, label", 'ss', [$from, $to]);
}

function report_by_site(mysqli $conn, string $from, string $to): array {
    return db_rows($conn, "SELECT COALESCE(NULLIF(location, ''), 'Not set yet') AS location, COUNT(DISTINCT stu_id) students, COUNT(*) assignments, COALESCE(SUM(status = 'Completed'), 0) completed,
                                  COALESCE(SUM(minutes_completed), 0) minutes
                           FROM community_service WHERE status <> 'Cancelled' AND COALESCE(assigned_date, due_date) BETWEEN ? AND ?
                           GROUP BY 1 ORDER BY minutes DESC, location", 'ss', [$from, $to]);
}

function csv_cell($value): string {
    $v = (string)$value;
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

function csv_row(array $r): array {
    $cells = array_map('csv_cell', $r);
    if (isset($r[1]) && ctype_digit((string)$r[1])) $cells[1] = '="' . $r[1] . '"';
    return $cells;
}

function send_report_csv(mysqli $conn, string $which, string $from, string $to): void {
    if ($which === 'cases') {
        $header = ['Case ID', 'Student ID', 'Last name', 'First name', 'Category', 'Offense', 'Sanction', 'Status', 'Date filed', 'Date resolved', 'Assigned to'];
        $rows = db_rows($conn, 'SELECT c.case_id, c.stu_id, s.last_name, s.first_name, c.offense_category, c.offense_type, c.sanction, c.status, c.date_filed, c.date_resolved, ' . CASE_OFFICER_COL . '
                                FROM cases c LEFT JOIN student_account s ON s.stu_id = c.stu_id ' . CASE_OFFICER_JOIN . '
                                WHERE c.date_filed BETWEEN ? AND ? ORDER BY c.date_filed, c.case_id', 'ss', [$from, $to]);
    } else {
        $header = ['Case ID', 'Student ID', 'Last name', 'First name', 'Task', 'Site', 'Hours required', 'Hours done', 'Status', 'Assigned', 'Due'];
        $rows = db_rows($conn, "SELECT cs.case_id, cs.stu_id, s.last_name, s.first_name, cs.task_title, cs.location, cs.hours_required,
                                       ROUND(cs.minutes_completed / 60, 1) hours_done, cs.status, cs.assigned_date, cs.due_date
                                FROM community_service cs LEFT JOIN student_account s ON s.stu_id = cs.stu_id
                                WHERE cs.status <> 'Cancelled' AND COALESCE(cs.assigned_date, cs.due_date) BETWEEN ? AND ? ORDER BY cs.assigned_date, cs.id", 'ss', [$from, $to]);
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $which . '_' . $from . '_to_' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, $header, ',', '"', '\\');
    foreach ($rows as $r) fputcsv($out, csv_row(array_values($r)), ',', '"', '\\');
    fclose($out);
    exit;
}


[$from, $to] = report_range();
if (in_array(get_str('export'), ['cases', 'service'], true)) send_report_csv($conn, get_str('export'), $from, $to);

$sum        = report_summary($conn, $from, $to);
$by_offense = report_by_offense($conn, $from, $to);
$by_site    = report_by_site($conn, $from, $to);
$range      = http_build_query(['from' => $from, 'to' => $to]);
$percent    = $sum['filed'] > 0 ? (int)round($sum['resolved'] / $sum['filed'] * 100) : 0;

admin_header('Reports', 'reports', 'REPORTS', format_date($from) . ' to ' . format_date($to), '', 'theme-student');
?>

    <form class="ac-f ac-statusrow report-bar" method="get" action="admin_reports.php">
      <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
      <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>" max="<?= date('Y-m-d') ?>"></div>
      <button class="btn btn-gold btn-lg">Show report</button>
    </form>

    <section class="stats">
      <div class="stat"><div class="label">Cases filed</div><div class="value"><?= $sum['filed'] ?></div><div class="delta neutral"><?= $sum['students'] ?> student<?= $sum['students'] === 1 ? '' : 's' ?> involved</div></div>
      <div class="stat"><div class="label">Resolved</div><div class="value"><?= $sum['resolved'] ?></div><div class="delta positive"><?= $percent ?>% of cases filed</div></div>
      <div class="stat"><div class="label">Still open</div><div class="value"><?= $sum['open'] ?></div><div class="delta neutral">not resolved yet</div></div>
      <div class="stat"><div class="label">Community service hours</div><div class="value"><?= e(fmt_duration($sum['minutes'])) ?></div><div class="delta neutral"><?= $sum['assignments'] ?> assignment<?= $sum['assignments'] === 1 ? '' : 's' ?></div></div>
    </section>

    <section class="panels">
      <div class="panel">
        <div class="panel-title">Cases by offense</div>
        <div class="panel-sub">Cases filed in this period, by handbook category</div>
        <div class="table-wrap"><table>
          <thead><tr><th>Offense</th><th>Filed</th><th>Resolved</th><th>Open</th></tr></thead>
          <tbody>
            <?php if (!$by_offense): ?><tr><td colspan="4">No cases in this period.</td></tr><?php endif; ?>
            <?php foreach ($by_offense as $r): ?>
              <tr><td class="student"><?= e($r['label']) ?></td><td><?= (int)$r['filed'] ?></td><td><?= (int)$r['resolved'] ?></td><td><?= (int)$r['filed'] - (int)$r['resolved'] ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>

      <div class="panel">
        <div class="panel-title">Community service by site</div>
        <div class="panel-sub">Assignments given in this period (cancelled ones are left out)</div>
        <div class="table-wrap"><table>
          <thead><tr><th>Site</th><th>Students</th><th>Tasks</th><th>Done</th><th>Hours</th></tr></thead>
          <tbody>
            <?php if (!$by_site): ?><tr><td colspan="5">No community service in this period.</td></tr><?php endif; ?>
            <?php foreach ($by_site as $r): ?>
              <tr><td class="student"><?= e($r['location']) ?></td><td><?= (int)$r['students'] ?></td><td><?= (int)$r['assignments'] ?></td><td><?= (int)$r['completed'] ?></td><td><?= e(fmt_duration((int)$r['minutes'])) ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>
    </section>

    <section class="panel">
      <div class="panel-title">Download</div>
      <div class="panel-sub">The lists behind these numbers, as a spreadsheet file (CSV) for the same dates</div>
      <a class="btn btn-gold btn-lg" href="<?= e('admin_reports.php?export=cases&' . $range) ?>">Cases</a>
      <a class="btn btn-lg" href="<?= e('admin_reports.php?export=service&' . $range) ?>">Community service</a>
    </section>

<?php admin_footer();
