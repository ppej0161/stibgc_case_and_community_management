<?php
require_once 'student_layout.php';

$cases    = fetch_cases($conn, $stu_id);
$services = fetch_services($conn, $stu_id);

$open_cases = array_values(array_filter($cases, fn($c) => $c['status'] !== 'Resolved'));

$states         = array_map('service_state', $services);
$counted        = array_filter($states, fn($s) => $s['label'] !== 'Cancelled');
$total_required = array_sum(array_column($counted, 'required'));
$total_minutes  = array_sum(array_column($counted, 'minutes'));
$left_minutes   = max(0, $total_required * 60 - $total_minutes);
$percent        = $total_required > 0 ? min(100, (int)round($total_minutes / ($total_required * 60) * 100)) : 0;
$max_overdue    = $counted ? max(array_column($counted, 'days_over')) : 0;

$deg   = $percent * 3.6;
$donut = $total_required > 0
    ? "conic-gradient(var(--success) 0deg {$deg}deg, var(--danger) {$deg}deg 360deg)"
    : 'conic-gradient(var(--border-input) 0deg 360deg)';

$on_watch = $open_cases || $max_overdue > 0;
if ($on_watch)         { $record = 'On watch';      $record_class = 'warn'; }
elseif ($cases)        { $record = 'Good standing'; $record_class = 'good'; }
else                   { $record = 'Clear';         $record_class = 'good'; }

student_header('My Overview', 'dashboard', 'MY OVERVIEW', student_summary_line($conn, $stu_id));
?>

    <section class="stats cols-3">
      <div class="stat">
        <div class="label">Open cases</div>
        <div class="value"><?= count($open_cases) ?></div>
        <?php if ($open_cases): ?>
          <div class="delta status <?= case_status_class($open_cases[0]['status']) ?>"><?= e($open_cases[0]['status']) ?></div>
        <?php else: ?>
          <div class="delta neutral">No open cases</div>
        <?php endif; ?>
      </div>

      <div class="stat">
        <div class="label">Community service hours</div>
        <div class="value text"><?= e(fmt_duration((int)$total_minutes)) ?> / <?= $total_required ?> hrs</div>
        <?php if ($max_overdue > 0): ?>
          <div class="delta negative">Overdue by <?= plural($max_overdue, 'day') ?></div>
        <?php elseif ($total_required > 0 && $left_minutes === 0): ?>
          <div class="delta positive">All hours completed</div>
        <?php elseif ($total_required > 0): ?>
          <div class="delta neutral"><?= e(fmt_duration($left_minutes)) ?> to go</div>
        <?php else: ?>
          <div class="delta neutral">No assignment</div>
        <?php endif; ?>
      </div>

      <div class="stat">
        <div class="label">Record status</div>
        <div class="value text <?= $record_class ?>"><?= e($record) ?></div>
        <div class="delta neutral"><?= plural(count($cases), 'case') ?> in total</div>
      </div>
    </section>

    <section class="panels">
      <div class="panel">
        <div class="panel-title">Community service</div>
        <div class="panel-sub">Your assigned hours</div>

        <?php if (!$services): ?>
          <p class="empty">No community service assigned to you.</p>
        <?php endif; ?>

        <?php foreach ($services as $i => $s): $st = $states[$i]; ?>
          <div class="service-item">
            <div class="service-head">
              <span class="service-title"><?= e(trim((string)$s['task_title']) !== '' ? $s['task_title'] : 'Community service') ?></span>
              <span class="service-meta"><?= e(fmt_duration($st['minutes'])) ?> / <?= $st['required'] ?> hrs - Due <?= e(format_date($s['due_date'])) ?></span>
            </div>
            <div class="progress"><div class="progress-fill <?= $st['class'] ?>" style="width:<?= $st['percent'] ?>%"></div></div>

            <?php if ($st['label'] === 'Cancelled'): ?>
              <div class="notice"><div class="notice-title">No longer needed</div><div class="notice-text">Your case was resolved, so this community service was cancelled.</div></div>
            <?php elseif ($st['label'] === 'Completed'): ?>
              <div class="notice good"><div class="notice-title">All hours completed</div></div>
            <?php else: ?>
              <div class="notice <?= $st['label'] === 'Overdue' ? 'bad' : 'warn' ?>">
                <div class="notice-title"><?= e(fmt_duration($st['left_minutes'])) ?> left to complete</div>
                <div class="notice-text">
                  <?= $st['label'] === 'Overdue'
                      ? 'Your due date has passed. Visit the Discipline Office to set a new schedule.'
                      : 'Due ' . e(format_date($s['due_date'])) . '.' ?>
                </div>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="panel">
        <div class="panel-title">Hours this term</div>
        <div class="panel-sub">Your community service progress</div>

        <div class="donut-wrap">
          <div class="donut" style="background: <?= $donut ?>"><span><?= $percent ?>%</span></div>
          <div class="legend">
            <div class="legend-item"><span class="dot green"></span>Completed - <?= e(fmt_duration((int)$total_minutes)) ?></div>
            <div class="legend-item"><span class="dot red"></span>Remaining - <?= e(fmt_duration($left_minutes)) ?></div>
          </div>
        </div>
      </div>
    </section>

    <section class="table-panel">
      <div class="panel-title">My cases</div>
      <div class="panel-sub">Latest entries on your record</div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Case ID</th><th>Offense Type</th><th>Status</th><th>Date filed</th><th>Assigned to</th></tr>
          </thead>
          <tbody>
            <?php if (!$cases): ?>
              <tr><td colspan="5">No cases on your record.</td></tr>
            <?php endif; ?>
            <?php foreach (array_slice($cases, 0, 5) as $c): ?>
              <tr>
                <td class="case-id"><?= e($c['case_id']) ?></td>
                <td class="student"><?= e($c['offense_type']) ?></td>
                <td class="status <?= case_status_class($c['status']) ?>"><?= e($c['status']) ?></td>
                <td class="student"><?= e(format_date($c['date_filed'])) ?></td>
                <td class="student"><?= e(case_officer($c)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

<?php student_footer();
