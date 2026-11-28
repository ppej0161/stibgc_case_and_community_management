<?php
require_once 'student_layout.php';

$services = fetch_services($conn, $stu_id);
$states   = array_map('service_state', $services);
$counted  = array_filter($states, fn($s) => $s['label'] !== 'Cancelled');

$log = db_rows($conn,
    'SELECT * FROM service_hours_log
     WHERE stu_id = ? ORDER BY log_date DESC, log_id DESC', 's', [$stu_id]);

$total_required = array_sum(array_column($counted, 'required'));
$total_minutes  = array_sum(array_column($counted, 'minutes'));
$left_minutes   = max(0, $total_required * 60 - $total_minutes);

$overall = ['None', 'neutral'];
if ($counted) {
    $labels = array_column($counted, 'label');
    if (in_array('Overdue', $labels, true))                                  $overall = ['Overdue', 'danger'];
    elseif (array_diff($labels, ['Completed']))                              $overall = ['In progress', 'warn'];
    else                                                                     $overall = ['Completed', 'good'];
}

$active = array_filter($counted, fn($s) => $s['label'] !== 'Completed');
$sub = count($active) . ' active assignment' . (count($active) === 1 ? '' : 's');
$sites = array_unique(array_filter(array_column(array_intersect_key($services, $active), 'location'), fn($v) => trim((string)$v) !== ''));
if ($active && $sites) $sub .= ' - ' . implode(', ', $sites);

$current = []; $past = [];
foreach ($services as $i => $s) {
    if (in_array($states[$i]['label'], ['Completed', 'Cancelled'], true)) $past[] = [$s, $states[$i]];
    else                                                                   $current[] = [$s, $states[$i]];
}
$past = array_reverse($past);

student_header('Community Service', 'service', 'COMMUNITY SERVICE', $sub);
?>

    <section class="stats">
      <div class="stat">
        <div class="label">Hours completed</div>
        <div class="value"><?= e(fmt_duration((int)$total_minutes)) ?></div>
      </div>
      <div class="stat">
        <div class="label">Hours remaining</div>
        <div class="value"><?= e(fmt_duration($left_minutes)) ?></div>
      </div>
      <div class="stat">
        <div class="label">Assigned hours</div>
        <div class="value"><?= $total_required ?></div>
      </div>
      <div class="stat">
        <div class="label">Status</div>
        <div class="value text <?= $overall[1] ?>"><?= e($overall[0]) ?></div>
      </div>
    </section>

    <section class="panels">
      <div class="panel">
        <div class="panel-title">Hours log</div>
        <div class="panel-sub">Sessions recorded by the Discipline Office</div>

        <div class="table-wrap svc-log">
          <table>
            <thead>
              <tr><th>Date</th><th>Activity</th><th>Hours</th><th>Verified by</th></tr>
            </thead>
            <tbody>
              <?php if (!$log): ?>
                <tr><td colspan="4">No hours logged yet. Your sessions appear here once the Discipline Office records them.</td></tr>
              <?php endif; ?>
              <?php foreach ($log as $row): ?>
                <tr>
                  <td class="case-id"><?= e(format_date($row['log_date'])) ?></td>
                  <td class="student"><?= e($row['activity']) ?></td>
                  <td class="student"><?= e(fmt_duration(isset($row['minutes']) ? (int)$row['minutes'] : (int)$row['hours'] * 60)) ?></td>
                  <td class="status resolved"><?= e($row['verified_by']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="panel">
        <div class="panel-title">Assignments</div>
        <div class="panel-sub"><?= e(count($current) . ' active' . ($past ? ', ' . count($past) . ' past' : '')) ?></div>

        <?php if (!$services): ?>
          <p class="empty">No community service assigned to you yet. When the Discipline Office assigns hours, they show up here.</p>
        <?php elseif (!$current): ?>
          <p class="empty">Nothing to do right now. You have no active community service.</p>
        <?php endif; ?>

        <?php foreach ($current as [$s, $st]):
            $left = !empty($s['due_date']) ? (int)ceil((strtotime($s['due_date']) - strtotime('today')) / 86400) : null; ?>
          <div class="svc-card">
            <div class="svc-top">
              <div>
                <div class="svc-task"><?= e(trim((string)$s['task_title']) !== '' ? $s['task_title'] : 'Community service') ?></div>
                <div class="svc-where"><?= trim((string)$s['location']) !== '' ? e($s['location']) . (!empty($s['case_id']) ? ', ' : '') : '' ?><?= !empty($s['case_id']) ? 'case ' . e($s['case_id']) : '' ?><?= trim((string)$s['location']) === '' ? ' (task and site are set when you start)' : '' ?></div>
              </div>
              <span class="svc-chip <?= e($st['class']) ?>"><?= e($st['label']) ?></span>
            </div>

            <div class="kv-progress"><span>Progress</span><span><?= e(fmt_duration($st['minutes'])) ?> / <?= $st['required'] ?> hrs</span></div>
            <div class="progress"><div class="progress-fill <?= e($st['class']) ?>" style="width:<?= (int)$st['percent'] ?>%"></div></div>

            <div class="svc-due<?= $st['label'] === 'Overdue' ? ' bad' : '' ?>">
              Due <?= e(format_date($s['due_date'])) ?>
              <?php if ($st['label'] === 'Overdue'): ?>(<?= e(plural($st['days_over'], 'day')) ?> overdue)
              <?php elseif ($left === 0): ?>(today)
              <?php elseif ($left === 1): ?>(tomorrow)
              <?php elseif ($left !== null && $left > 1): ?>(<?= $left ?> days left)<?php endif; ?>
            </div>
            <?php if ($st['label'] === 'Overdue'): ?>
              <p class="fine-print">Need a new schedule? Bring your student ID to the Discipline Office.</p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <?php if ($past): ?>
          <details class="svc-past"<?= $current ? '' : ' open' ?>>
            <summary>Past assignments (<?= count($past) ?>)</summary>
            <ul class="svc-list">
              <?php foreach ($past as [$s, $st]): ?>
                <li>
                  <div>
                    <div class="svc-task"><?= e(trim((string)$s['task_title']) !== '' ? $s['task_title'] : 'Community service') ?></div>
                    <div class="svc-where"><?= trim((string)$s['location']) !== '' ? e($s['location']) . (!empty($s['case_id']) ? ', ' : '') : '' ?><?= !empty($s['case_id']) ? 'case ' . e($s['case_id']) : '' ?></div>
                    <div class="svc-where"><?= $st['label'] === 'Cancelled'
                        ? 'No longer needed: the case was resolved.'
                        : e(fmt_duration($st['minutes']) . ' / ' . $st['required'] . ' hrs done') ?></div>
                  </div>
                  <span class="svc-chip <?= e($st['class']) ?>"><?= e($st['label']) ?></span>
                </li>
              <?php endforeach; ?>
            </ul>
          </details>
        <?php endif; ?>
      </div>
    </section>

<?php student_footer();
