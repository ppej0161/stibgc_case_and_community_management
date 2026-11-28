<?php
require_once 'student_layout.php';

$all_cases = fetch_cases($conn, $stu_id);
$services  = fetch_services($conn, $stu_id);

$q       = get_str('q');
$status  = get_str('status');
$offense = get_str('offense');

$kind = fn($c) => trim((string)($c['offense_category'] ?? '')) !== '' ? $c['offense_category'] : $c['offense_type'];

$cases = array_values(array_filter($all_cases, function ($c) use ($q, $status, $offense, $kind) {
    if ($status !== ''  && $c['status'] !== $status)         return false;
    if ($offense !== '' && $kind($c) !== $offense)           return false;
    if ($q !== '' && stripos($c['case_id'] . ' ' . $c['offense_type'] . ' ' . $kind($c), $q) === false) return false;
    return true;
}));

$status_options  = array_values(array_unique(array_column($all_cases, 'status')));
$offense_options = array_values(array_unique(array_map($kind, $all_cases)));

$open_count     = count(array_filter($all_cases, fn($c) => $c['status'] !== 'Resolved'));
$resolved_count = count($all_cases) - $open_count;

$selected = null;
foreach ($all_cases as $c) {
    if ($c['case_id'] === get_str('case')) $selected = $c;
}
if (!$selected) {
    foreach ($cases as $c) {
        if ($c['status'] !== 'Resolved') { $selected = $c; break; }
    }
}
if (!$selected && $cases) $selected = $cases[0];

$steps = [];
if ($selected) {
    $steps[] = ['Case filed', format_date($selected['date_filed']), 'done'];

    foreach ($services as $s) {
        if (($s['case_id'] ?? null) === $selected['case_id']) {
            $steps[] = [
                'Community service assigned: ' . (int)$s['hours_required'] . ' hrs' . (trim((string)$s['location']) !== '' ? ' at ' . $s['location'] : ''),
                format_date($s['assigned_date'] ?? $selected['date_filed']),
                'done',
            ];
            if (($s['status'] ?? '') === 'Cancelled') $steps[] = ['Community service no longer needed', format_date($selected['date_resolved']), 'done'];
        }
    }

    if ($selected['status'] === 'Resolved') {
        $steps[] = ['Resolved', format_date($selected['date_resolved']), 'done'];
    } elseif ($selected['status'] === 'Open') {
        $steps[] = ['Awaiting review by ' . case_officer($selected), 'Pending', 'current'];
    } elseif ($selected['status'] === 'Under review') {
        $steps[] = ['Under review by ' . case_officer($selected), 'In progress', 'current'];
    } else {
        $steps[] = [$selected['status'], 'In progress', 'current'];
    }
}

student_header('My Cases', 'cases', 'MY CASES', "$open_count open - $resolved_count resolved");
?>

    <form class="filters" method="get" action="student_cases.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by case ID or offense...">
        <span class="icon"></span>
      </div>
      <select name="status" onchange="this.form.submit()">
        <option value="">All statuses</option>
        <?php foreach ($status_options as $opt): ?>
          <option value="<?= e($opt) ?>"<?= $opt === $status ? ' selected' : '' ?>><?= e($opt) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="offense" onchange="this.form.submit()">
        <option value="">All categories</option>
        <?php foreach ($offense_options as $opt): ?>
          <option value="<?= e($opt) ?>"<?= $opt === $offense ? ' selected' : '' ?>><?= e($opt) ?></option>
        <?php endforeach; ?>
      </select>
    </form>

    <section class="table-panel">
      <div class="panel-title">Cases</div>
      <div class="panel-sub">Cases filed under your student ID</div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Case ID</th><th>Offense Type</th><th>Status</th><th>Date filed</th><th>Assigned to</th><th></th></tr>
          </thead>
          <tbody>
            <?php if (!$cases): ?>
              <tr><td colspan="6">No cases found.</td></tr>
            <?php endif; ?>
            <?php foreach ($cases as $c): ?>
              <tr>
                <td class="case-id"><?= e($c['case_id']) ?></td>
                <td class="student"><?= e($c['offense_type']) ?><?php if (!empty($c['offense_category'])): ?><div class="sub-time"><?= e($c['offense_category']) ?></div><?php endif; ?></td>
                <td class="status <?= case_status_class($c['status']) ?>"><?= e($c['status']) ?></td>
                <td class="student"><?= e(format_date($c['date_filed'])) ?></td>
                <td class="student"><?= e(case_officer($c)) ?></td>
                <td class="action">
                  <a class="btn" href="?<?= e(http_build_query(['case' => $c['case_id'], 'q' => $q, 'status' => $status, 'offense' => $offense])) ?>">View</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <p class="table-footer">Showing <?= $cases ? '1-' . count($cases) : '0' ?> of <?= count($all_cases) ?></p>

    <?php if ($selected): ?>
      <section class="panel">
        <div class="panel-title"><?= e($selected['case_id']) ?> - <?= e($selected['offense_type']) ?></div>
        <div class="panel-sub">Case progress</div>

        <?php if (!empty($selected['description'])): ?>
          <div class="notice" style="margin:0 0 24px">
            <div class="notice-title">What was reported</div>
            <div class="notice-text"><?= nl2br(e($selected['description'])) ?></div>
          </div>
        <?php endif; ?>

        <?php if (!empty($selected['sanction'])): ?>
          <div class="notice warn" style="margin:0 0 24px">
            <div class="notice-title">Sanction under the student handbook<?= !empty($selected['offense_category']) ? ' - ' . e($selected['offense_category']) : '' ?></div>
            <div class="notice-text"><?= e($selected['sanction']) ?></div>
          </div>
        <?php endif; ?>

        <ol class="timeline">
          <?php foreach ($steps as [$label, $note, $state]): ?>
            <li class="<?= $state ?>">
              <div class="timeline-title"><?= e($label) ?></div>
              <div class="timeline-note"><?= e($note) ?></div>
            </li>
          <?php endforeach; ?>
        </ol>
      </section>
    <?php endif; ?>

<?php student_footer();
