<?php
require_once 'admin_layout.php';

$denied = flash_get('access_denied');
$d      = dashboard_data($conn);
$recent    = recent_cases($conn, 5);
$attention = attention_items($conn);
$total  = max(1, array_sum($d['counts']));
$diff   = $d['resolved_m'] - $d['resolved_p'];

$svc_total = max(1, array_sum($d['svc']));
$pct = fn(string $k) => (int)round($d['svc'][$k] / $svc_total * 100);
$g = $pct('Completed'); $y = (int)round(($d['svc']['In progress'] + $d['svc']['Not started']) / $svc_total * 100); $r = max(0, 100 - $g - $y);
$donut = array_sum($d['svc']) === 0
    ? 'conic-gradient(var(--border-input) 0deg 360deg)'
    : sprintf('conic-gradient(var(--success) 0 %1$d%%, var(--warning) %1$d%% %2$d%%, var(--danger) %2$d%% 100%%)', $g, $g + $y);

admin_header('Discipline Office Overview', 'dashboard', 'DISCIPLINE OFFICE<br>OVERVIEW', '',
    '<form class="search" method="get" action="admin_cases.php"><input type="text" name="q" placeholder="Search student, case ID, or offense..."><span class="icon"></span></form>',
    'theme-student');
?>

    <?php alerts(null, $denied); ?>

    <section class="stats">
      <div class="stat">
        <div class="label">Active cases</div>
        <div class="value"><?= $d['active'] ?></div>
        <div class="delta positive"><?= $d['week'] ?> filed this week</div>
      </div>
      <div class="stat">
        <div class="label">Compliance pending</div>
        <div class="value"><?= $d['counts']['Compliance pending'] ?></div>
        <div class="delta negative"><?= $d['svc']['Overdue'] ?> overdue</div>
      </div>
      <div class="stat">
        <div class="label">Active community service</div>
        <div class="value"><?= $d['svc_active'] ?></div>
        <div class="delta neutral"><?= $d['due_week'] ?> due this week</div>
      </div>
      <div class="stat">
        <div class="label">Resolved this month</div>
        <div class="value"><?= $d['resolved_m'] ?></div>
        <div class="delta positive"><?= ($diff >= 0 ? '+' : '') . $diff ?> vs. last month</div>
      </div>
    </section>

    <section class="panels">
      <div class="panel">
        <div class="panel-title">Cases by status</div>
        <div class="panel-sub">Distribution of all active and recently closed cases</div>
        <?php foreach ($d['counts'] as $label => $n): ?>
          <div class="bar-row">
            <div class="bar-label"><?= e($label) ?></div>
            <div class="bar-track"><div class="bar-fill" style="width:<?= round($n / $total * 100) ?>%"></div></div>
            <div class="bar-value"><?= $n ?></div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="panel">
        <div class="panel-title">Compliance status</div>
        <div class="panel-sub">All community service assignments</div>
        <div class="donut-wrap">
          <div class="donut" style="background: <?= $donut ?>"><span><?= $g ?>%</span></div>
          <div class="legend">
            <div class="legend-item"><span class="dot green"></span>Compliant - <?= $g ?>%</div>
            <div class="legend-item"><span class="dot yellow"></span>In progress or not started - <?= $y ?>%</div>
            <div class="legend-item"><span class="dot red"></span>Overdue - <?= array_sum($d['svc']) ? $r : 0 ?>%</div>
          </div>
        </div>
      </div>
    </section>

    <section class="table-panel">
      <div class="panel-title">Needs attention</div>
      <div class="panel-sub">Overdue community service, and cases waiting more than a week</div>
      <div class="table-wrap">
        <table>
          <tbody>
            <?php if (!$attention): ?><tr><td>Nothing needs attention right now.</td></tr><?php endif; ?>
            <?php foreach ($attention as [$dot, $text, $link]): ?>
              <tr>
                <td class="student"><span class="audit-dot <?= e($dot) ?>"></span><?= e($text) ?></td>
                <td class="action"><a class="btn btn-view" href="<?= e($link) ?>">View</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="table-panel">
      <div class="panel-title">Recent cases</div>
      <div class="panel-sub">Latest entries across all offense categories</div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Case ID</th><th>Student</th><th>Offense type</th><th>Status</th><th>Date filed</th></tr></thead>
          <tbody>
            <?php if (!$recent): ?><tr><td colspan="5">No cases yet.</td></tr><?php endif; ?>
            <?php foreach ($recent as $c): ?>
              <tr>
                <td class="case-id"><?= e($c['case_id']) ?></td>
                <td class="student"><?= e(student_label($c)) ?></td>
                <td><?= e($c['offense_type']) ?></td>
                <td class="status <?= case_status_class($c['status']) ?>"><?= e($c['status']) ?></td>
                <td><?= e(format_date($c['date_filed'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

<?php admin_footer();
