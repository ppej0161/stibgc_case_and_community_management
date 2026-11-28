<?php
require_once 'student_layout.php';

$p        = student_profile($conn, $stu_id);
$cases    = fetch_cases($conn, $stu_id);
$services = fetch_services($conn, $stu_id);
$states   = array_map('service_state', $services);
$counted  = array_filter($states, fn($s) => $s['label'] !== 'Cancelled');
$log      = db_rows($conn, 'SELECT log_date, case_id, activity, hours, minutes, verified_by FROM service_hours_log WHERE stu_id = ? ORDER BY log_date DESC, log_id DESC', 's', [$stu_id]);

$open       = count(array_filter($cases, fn($c) => $c['status'] !== 'Resolved'));
$unfinished = count(array_filter($counted, fn($s) => $s['label'] !== 'Completed'));
$minutes    = array_sum(array_column($counted, 'minutes'));
$required   = array_sum(array_column($counted, 'required'));
$clear      = $open === 0 && $unfinished === 0;

student_header('My Report', 'report', 'MY REPORT', 'A printable summary of your record');
?>
    <style>
      .rep-actions { margin-bottom: 18px; }
      .rep-status { font-weight: 700; }
      .rep-summary { overflow: hidden; margin-bottom: 24px; }
      .rep-summary .stats { margin: 26px -28px -26px; border: 0; border-top: 1px solid var(--border); border-radius: 0; }
      @media (max-width: 800px) { .rep-summary { margin-bottom: 16px; } .rep-summary .stats { margin: 20px -16px -18px; } }
      @page { size: A4; margin: 0; }
      @media print {
        .sidebar, .rep-actions, .m-bar, .nav-backdrop { display: none !important; }
        body.fixed-layout { display: block; height: auto; overflow: visible; background: #fff; color: #000; }
        body.fixed-layout .main { height: auto; overflow: visible; padding: 12mm 10mm; background: #fff !important; }
        .topbar { margin-bottom: 14px; }
        .notice { background: #f1f2f6 !important; }
        .rep-summary { margin-bottom: 14px; }
        .rep-summary .stat { padding: 12px 14px; }
        .rep-summary .stat .value { font-size: 22px; white-space: nowrap; }
        .table-panel { margin-bottom: 14px; }
        .table-panel .table-wrap { padding: 0; }
        .table-panel table { margin-top: 10px; }
        .table-panel thead th,
        .table-panel tbody td { padding: 8px 10px 8px 0; font-size: 12px; }
        .table-panel td.case-id, .table-panel td.status, .table-panel td.student:nth-child(n+4) { white-space: nowrap; }
        .panel, .table-panel, .stat { background: #fff !important; border: 1px solid #bbb !important; box-shadow: none !important; break-inside: avoid; }
        .rep-summary .stats { border: 0 !important; border-top: 1px solid #bbb !important; }
        .rep-summary .stat { border: 0 !important; border-right: 1px solid #bbb !important; }
        .rep-summary .stat:last-child { border-right: 0 !important; }
        *, th, td, .panel-title, .panel-sub { color: #000 !important; }
      }
    </style>

    <div class="rep-actions"><button type="button" class="btn btn-gold btn-lg" onclick="window.print()">Print / save as PDF</button></div>

    <section class="panel rep-summary">
      <div class="panel-title"><?= e(trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''))) ?> - <?= e($stu_id) ?></div>
      <div class="panel-sub">Report generated <?= e(date('F j, Y, g:i A')) ?> - STI BGC Discipline Office</div>
      <div class="notice <?= $clear ? 'good' : 'warn' ?>">
        <div class="notice-title rep-status"><?= $clear ? 'No pending obligations' : 'Pending obligations' ?></div>
        <div class="notice-text"><?= $clear
            ? 'You have no open cases and no unfinished community service as of this date.'
            : e($open . ' open case' . ($open === 1 ? '' : 's') . ' and ' . $unfinished . ' unfinished community service assignment' . ($unfinished === 1 ? '' : 's') . '.') ?>
          This is a self-service summary, not an official clearance. Ask the Discipline Office for a signed clearance.</div>
      </div>

      <div class="stats">
      <div class="stat"><div class="label">Cases</div><div class="value"><?= count($cases) ?></div><div class="delta neutral"><?= $open ?> open</div></div>
      <div class="stat"><div class="label">Hours completed</div><div class="value"><?= e(fmt_duration((int)$minutes)) ?></div></div>
      <div class="stat"><div class="label">Hours assigned</div><div class="value"><?= (int)$required ?></div></div>
      <div class="stat"><div class="label">Hours left</div><div class="value"><?= e(fmt_duration(max(0, (int)$required * 60 - (int)$minutes))) ?></div></div>
      </div>
    </section>

    <section class="table-panel">
      <div class="panel-title">Cases</div><div class="panel-sub">All cases on your record</div>
      <div class="table-wrap"><table>
        <thead><tr><th>Case ID</th><th>Offense</th><th>Status</th><th>Date filed</th><th>Date resolved</th></tr></thead>
        <tbody>
          <?php if (!$cases): ?><tr><td colspan="5">No cases on your record.</td></tr><?php endif; ?>
          <?php foreach ($cases as $c): ?>
            <tr><td class="case-id"><?= e($c['case_id']) ?></td><td class="student"><?= e($c['offense_type']) ?></td>
                <td class="status <?= case_status_class($c['status']) ?>"><?= e($c['status']) ?></td>
                <td class="student"><?= e(format_date($c['date_filed'])) ?></td>
                <td class="student"><?= e($c['status'] === 'Resolved' ? format_date($c['date_resolved']) : '-') ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
    </section>

    <section class="table-panel">
      <div class="panel-title">Community service hours</div><div class="panel-sub">Every verified session</div>
      <div class="table-wrap"><table>
        <thead><tr><th>Date</th><th>Case ID</th><th>Activity</th><th>Time</th><th>Verified by</th></tr></thead>
        <tbody>
          <?php if (!$log): ?><tr><td colspan="5">No hours logged yet.</td></tr><?php endif; ?>
          <?php foreach ($log as $r): $m = isset($r['minutes']) ? (int)$r['minutes'] : (int)$r['hours'] * 60; ?>
            <tr><td class="student"><?= e(format_date($r['log_date'])) ?></td><td class="case-id"><?= e($r['case_id'] ?? '-') ?></td>
                <td class="student"><?= e($r['activity']) ?></td><td class="student"><?= e(fmt_duration($m)) ?></td><td class="student"><?= e($r['verified_by']) ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
    </section>
<?php student_footer();
