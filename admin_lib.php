<?php
require_once 'auth.php';
require_once 'offenses_lib.php';


const CASE_STATUSES  = ['Open', 'Under review', 'Compliance pending', 'Resolved'];
const CASES_PER_PAGE = 5;

function is_valid_date(string $d): bool {
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) === 1 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function student_label(array $r): string {
    $last = trim($r['last_name'] ?? ''); $first = trim($r['first_name'] ?? '');
    return $last === '' ? (string)$r['stu_id'] : $last . ($first !== '' ? ', ' . mb_substr($first, 0, 1) . '.' : '');
}

function list_officers(mysqli $conn): array {
    return db_rows($conn, "SELECT admin_id, first_name, last_name, role FROM admin_account WHERE status = 'Active' ORDER BY first_name, last_name");
}

function next_case_id(mysqli $conn): string {
    $prefix = 'CS-' . date('Y') . '-';
    $row = db_rows($conn, "SELECT MAX(CAST(SUBSTRING_INDEX(case_id, '-', -1) AS UNSIGNED)) AS n FROM cases WHERE case_id LIKE ?", 's', [$prefix . '%']);
    return $prefix . str_pad((string)((int)($row[0]['n'] ?? 0) + 1), 3, '0', STR_PAD_LEFT);
}

function create_case(mysqli $conn, array $in): array {
    $stu  = input_str($in, 'stu_id');
    $stu  = normalize_student_id($stu) ?? $stu;
    $off  = input_str($in, 'offense_type');
    $date = input_str($in, 'date_filed');
    $desc = input_str($in, 'description');
    $as   = '';

    $err = [];
    if (normalize_student_id($stu) === null) $err[] = 'Enter the student\'s ID number (digits only).';
    $category = offense_category_of($off);
    if ($category === null) $err[] = 'Choose an offense from the list.';
    if (!is_valid_date($date) || $date > date('Y-m-d')) $err[] = 'Date filed must be a real date, today or earlier.';
    $assign_id = input_str($in, 'assigned_to');
    $officer = db_rows($conn, "SELECT first_name, last_name FROM admin_account WHERE admin_id = ? AND status = 'Active'", 's', [$assign_id]);
    if (!$officer) $err[] = 'Choose an officer from the list.';
    else $as = trim($officer[0]['first_name'] . ' ' . $officer[0]['last_name']);
    if ($desc === '') $err[] = 'Please add a description of the incident.';
    if (mb_strlen($desc) > 2000) $err[] = 'The description is too long (2000 characters max).';
    if ($err) return [$err, null];

    $acct = db_rows($conn, 'SELECT stu_id, first_name, last_name FROM student_account WHERE stu_id = ?', 's', [$stu]);
    if (!$acct) return [['No registered student has ID ' . $stu . '. The student must create an account first.'], null];
    $stu = (string)$acct[0]['stu_id'];
    $sanction = offense_sanction($category, prior_offenses($conn, $stu, $category));

    for ($try = 0; $try < 3; $try++) {
        $id = next_case_id($conn);
        try {
            $st = $conn->prepare("INSERT INTO cases (case_id, stu_id, offense_type, offense_category, sanction, status, date_filed, assigned_to, assigned_admin_id, description) VALUES (?, ?, ?, ?, ?, 'Open', ?, ?, ?, ?)");
            $st->bind_param('sssssssss', $id, $stu, $off, $category, $sanction, $date, $as, $assign_id, $desc);
            $st->execute(); $st->close();
            audit_log($conn, 'Created', 'Created case ' . $id . ' for ' . student_label($acct[0]) . ' (' . $category . ': ' . $off . '). Sanction: ' . $sanction, $id);
            return [[], $id];
        } catch (mysqli_sql_exception $ex) {
            if ($ex->getCode() !== 1062) { error_log('create_case: ' . $ex->getMessage()); break; }
        }
    }
    return [['Could not save the case. Please try again.'], null];
}

function update_case_status(mysqli $conn, string $case_id, string $status): ?string {
    if (!in_array($status, CASE_STATUSES, true)) return 'Choose a valid status.';
    $old = db_rows($conn, 'SELECT status FROM cases WHERE case_id = ?', 's', [$case_id]);
    if (!$old) return 'That case no longer exists.';
    if ($old[0]['status'] === $status) return null;

    $unfinished = unfinished_services($conn, $case_id) > 0;
    if ($status === 'Compliance pending' && !$unfinished) {
        return 'A case becomes Compliance pending when community service is assigned to it. Assign it from the Community Service page.';
    }
    if ($unfinished && ($status === 'Open' || $status === 'Under review')) {
        return 'This case has an unfinished community service, so it can only stay Compliance pending or be marked Resolved (which cancels the service).';
    }

    $day = $status === 'Resolved' ? date('Y-m-d') : null;
    $st = $conn->prepare('UPDATE cases SET status = ?, date_resolved = ? WHERE case_id = ?');
    $st->bind_param('sss', $status, $day, $case_id);
    $st->execute(); $st->close();
    audit_log($conn, 'Updated', 'Updated status on case ' . $case_id . ' from “' . $old[0]['status'] . '” to “' . $status . '”', $case_id);
    if ($status === 'Resolved') cancel_case_service($conn, $case_id);
    return null;
}

function unfinished_services(mysqli $conn, string $case_id): int {
    return (int)db_rows($conn, "SELECT COUNT(*) n FROM community_service WHERE case_id = ? AND status NOT IN ('Completed', 'Cancelled')", 's', [$case_id])[0]['n'];
}

function cases_with_service(mysqli $conn): array {
    return array_column(db_rows($conn, "SELECT DISTINCT case_id FROM community_service WHERE case_id IS NOT NULL AND status NOT IN ('Completed', 'Cancelled')"), 'case_id');
}

function cancel_case_service(mysqli $conn, string $case_id): int {
    $rows  = db_rows($conn, "SELECT id, stu_id, hours_required, minutes_completed FROM community_service WHERE case_id = ? AND status NOT IN ('Completed', 'Cancelled')", 's', [$case_id]);
    $actor = audit_actor()['name'];
    $count = 0;
    foreach ($rows as $r) {
        $id = (int)$r['id']; $need = (int)$r['hours_required'] * 60; $minutes = (int)$r['minutes_completed'];
        try {
            $conn->begin_transaction();
            $ses = db_rows($conn, 'SELECT session_id, started_at, task FROM service_sessions WHERE service_id = ? AND ended_at IS NULL FOR UPDATE', 'i', [$id]);
            if ($ses) {
                $now    = date('Y-m-d H:i:s');
                $credit = min(max(0, intdiv(strtotime($now) - strtotime($ses[0]['started_at']), 60)), max(0, $need - $minutes));
                $st = $conn->prepare('UPDATE service_sessions SET ended_at = ?, minutes = ?, ended_by = ? WHERE session_id = ?');
                $st->bind_param('sisi', $now, $credit, $actor, $ses[0]['session_id']); $st->execute(); $st->close();
                if ($credit > 0) {
                    $day = date('Y-m-d'); $h = intdiv($credit, 60); $what = $ses[0]['task'] ?: 'Community service';
                    $st = $conn->prepare('INSERT INTO service_hours_log (stu_id, case_id, log_date, activity, hours, minutes, verified_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $st->bind_param('ssssiis', $r['stu_id'], $case_id, $day, $what, $h, $credit, $actor); $st->execute(); $st->close();
                }
                $minutes += $credit;
            }
            $hours = intdiv($minutes, 60);
            $st = $conn->prepare("UPDATE community_service SET status = 'Cancelled', minutes_completed = ?, hours_completed = ? WHERE id = ?");
            $st->bind_param('iii', $minutes, $hours, $id); $st->execute(); $st->close();
            $conn->commit();
        } catch (mysqli_sql_exception $ex) {
            $conn->rollback(); error_log('cancel_case_service: ' . $ex->getMessage());
            continue;
        }
        audit_log($conn, 'Updated', 'Cancelled community service for ' . audit_student_label($conn, $r['stu_id']) . " on case $case_id: the case was resolved (" . intdiv($minutes, 60) . ' of ' . (int)$r['hours_required'] . ' hrs done)', $case_id);
        $count++;
    }
    return $count;
}

function delete_case(mysqli $conn, string $case_id): bool {
    if (db_rows($conn, 'SELECT 1 FROM community_service WHERE case_id = ? LIMIT 1', 's', [$case_id])
        || db_rows($conn, 'SELECT 1 FROM case_documents WHERE case_id = ? LIMIT 1', 's', [$case_id])) return false;
    $row = db_rows($conn, 'SELECT stu_id, offense_type FROM cases WHERE case_id = ?', 's', [$case_id]);
    $st = $conn->prepare('DELETE FROM cases WHERE case_id = ?');
    $st->bind_param('s', $case_id); $st->execute(); $st->close();
    if ($row) audit_log($conn, 'Deleted', 'Deleted case ' . $case_id . ' (' . $row[0]['offense_type'] . ') of ' . audit_student_label($conn, $row[0]['stu_id']), $case_id);
    return true;
}

function list_cases(mysqli $conn, array $f, int $page): array {
    $w = []; $p = []; $t = '';
    if ($f['q'] !== '') {
        $w[] = '(c.case_id LIKE ? OR c.stu_id LIKE ? OR s.last_name LIKE ? OR s.first_name LIKE ? OR c.offense_type LIKE ? OR c.offense_category LIKE ?)';
        $like = '%' . addcslashes($f['q'], '\\%_') . '%'; array_push($p, $like, $like, $like, $like, $like, $like); $t .= 'ssssss';
    }
    if (in_array($f['status'], CASE_STATUSES, true))  { $w[] = 'c.status = ?';       $p[] = $f['status'];  $t .= 's'; }
    if (isset(OFFENSE_CATALOG[$f['offense']]))        { $w[] = 'c.offense_category = ?'; $p[] = $f['offense']; $t .= 's'; }
    $from = 'FROM cases c LEFT JOIN student_account s ON s.stu_id = c.stu_id ' . CASE_OFFICER_JOIN . ' ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '');

    $total = (int)db_rows($conn, "SELECT COUNT(*) n $from", $t, $p)[0]['n'];
    $page  = max(1, min($page, (int)ceil($total / CASES_PER_PAGE)));
    $rows  = db_rows($conn, "SELECT c.*, s.first_name, s.last_name, " . CASE_OFFICER_COL . " $from ORDER BY c.date_filed DESC, c.case_id DESC LIMIT ? OFFSET ?",
                     $t . 'ii', array_merge($p, [CASES_PER_PAGE, ($page - 1) * CASES_PER_PAGE]));
    return [$rows, $total, $page];
}

function pager_items(int $page, int $pages): array {
    if ($pages <= 5) return range(1, $pages);
    $set = array_unique(array_filter([1, $pages, $page - 1, $page, $page + 1], fn($i) => $i >= 1 && $i <= $pages));
    sort($set);
    $out = []; $prev = 0;
    foreach ($set as $i) { if ($prev && $i - $prev > 1) $out[] = '…'; $out[] = $i; $prev = $i; }
    return $out;
}

function recent_cases(mysqli $conn, int $n = 5): array {
    return db_rows($conn, 'SELECT c.*, s.first_name, s.last_name FROM cases c LEFT JOIN student_account s ON s.stu_id = c.stu_id
                           ORDER BY c.date_filed DESC, c.case_id DESC LIMIT ?', 'i', [$n]);
}

function case_summary(mysqli $conn): array {
    $one = fn(string $sql) => (int)$conn->query($sql)->fetch_row()[0];
    return [
        'active'     => $one("SELECT COUNT(*) FROM cases WHERE status <> 'Resolved'"),
        'week'       => $one('SELECT COUNT(*) FROM cases WHERE date_filed >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)'),
        'resolved_m' => $one("SELECT COUNT(*) FROM cases WHERE status = 'Resolved' AND date_resolved >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
        'resolved_p' => $one("SELECT COUNT(*) FROM cases WHERE status = 'Resolved' AND date_resolved >= DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01') AND date_resolved < DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
    ];
}

function dashboard_data(mysqli $conn): array {
    $counts = array_fill_keys(CASE_STATUSES, 0);
    foreach (db_rows($conn, 'SELECT status, COUNT(*) n FROM cases GROUP BY status') as $r) {
        if (isset($counts[$r['status']])) $counts[$r['status']] = (int)$r['n'];
    }
    $svc = ['Completed' => 0, 'In progress' => 0, 'Not started' => 0, 'Overdue' => 0]; $due_week = 0;
    foreach (db_rows($conn, 'SELECT hours_required, hours_completed, minutes_completed, due_date, status FROM community_service') as $s) {
        $l = service_status_label($s);
        if ($l === 'Cancelled') continue;
        $svc[$l]++;
        $due = !empty($s['due_date']) ? strtotime($s['due_date']) : false;
        if ($l !== 'Completed' && $due && $due >= strtotime('today') && $due <= strtotime('+7 days')) $due_week++;
    }
    return case_summary($conn) + [
        'counts'     => $counts,
        'svc'        => $svc,
        'svc_active' => $svc['In progress'] + $svc['Not started'] + $svc['Overdue'],
        'due_week'   => $due_week,
    ];
}


const SERVICE_PER_PAGE = 8;

function fmt_time(?string $t): string { return $t ? date('g:i A', strtotime($t)) : ''; }

function service_minutes(array $r): int { return (int)($r['minutes_completed'] ?? ((int)$r['hours_completed'] * 60)); }

function list_services(mysqli $conn): array {
    return db_rows($conn, 'SELECT cs.*, s.first_name, s.last_name FROM community_service cs
                           LEFT JOIN student_account s ON s.stu_id = cs.stu_id ORDER BY cs.due_date DESC, cs.id DESC');
}

function open_sessions(mysqli $conn): array {
    return array_column(db_rows($conn, 'SELECT service_id, started_at FROM service_sessions WHERE ended_at IS NULL'), 'started_at', 'service_id');
}

function assignable_cases(mysqli $conn): array {
    return db_rows($conn, "SELECT c.case_id, c.stu_id, c.offense_type, s.first_name, s.last_name FROM cases c
        LEFT JOIN student_account s ON s.stu_id = c.stu_id
        WHERE c.status <> 'Resolved'
          AND NOT EXISTS (SELECT 1 FROM community_service x WHERE x.stu_id = c.stu_id AND x.status NOT IN ('Completed', 'Cancelled'))
        ORDER BY c.date_filed DESC, c.case_id DESC LIMIT 300");
}

function service_stats(array $rows): array {
    $n = ['In progress' => 0, 'Not started' => 0, 'Completed' => 0, 'Overdue' => 0, 'Cancelled' => 0]; $students = []; $sites = []; $hours = 0; $counted = 0;
    foreach ($rows as $r) {
        $l = service_status_label($r); $n[$l]++;
        if ($l === 'Cancelled') continue;
        $hours += (int)$r['hours_required']; $counted++;
        if ($l !== 'Completed') { $students[$r['stu_id']] = 1; if (trim((string)$r['location']) !== '') $sites[strtolower(trim((string)$r['location']))] = 1; }
    }
    return $n + ['students' => count($students), 'sites' => count($sites), 'avg' => $counted ? round($hours / $counted, 1) : 0];
}

function create_service(mysqli $conn, array $in): array {
    $case  = input_str($in, 'case_id');
    $hours = (int)input_str($in, 'hours_required');
    $due   = input_str($in, 'due_date');

    $err = [];
    $row = db_rows($conn, 'SELECT stu_id, status FROM cases WHERE case_id = ?', 's', [$case]);
    if (!$row) $err[] = 'Choose a case.';
    elseif ($row[0]['status'] === 'Resolved') $err[] = 'This case is already resolved, so no community service is needed.';
    elseif (db_rows($conn, "SELECT 1 FROM community_service WHERE stu_id = ? AND status NOT IN ('Completed', 'Cancelled') LIMIT 1", 's', [$row[0]['stu_id']])) {
        $err[] = 'This student still has an unfinished community service. Assign the next task once it is completed.';
    }
    if ($hours < 1 || $hours > 500) $err[] = 'Total hours must be between 1 and 500.';
    if (!is_valid_date($due) || $due < date('Y-m-d')) $err[] = 'The due date must be a real date, today or later.';
    if ($err) return $err;

    try {
        $conn->begin_transaction();
        $st = $conn->prepare("INSERT INTO community_service (stu_id, case_id, task_title, location, hours_required, hours_completed, minutes_completed, due_date, status, assigned_date)
                              VALUES (?, ?, '', '', ?, 0, 0, ?, 'Pending', CURDATE())");
        $st->bind_param('ssis', $row[0]['stu_id'], $case, $hours, $due);
        $st->execute(); $st->close();
        $oldCase = db_rows($conn, 'SELECT status FROM cases WHERE case_id = ?', 's', [$case]);
        $st = $conn->prepare("UPDATE cases SET status = 'Compliance pending', date_resolved = NULL WHERE case_id = ?");
        $st->bind_param('s', $case); $st->execute(); $st->close();
        $conn->commit();
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        error_log('create_service: ' . $ex->getMessage());
        return ['Could not save the assignment. Please try again.'];
    }
    $who = audit_student_label($conn, $row[0]['stu_id']);
    audit_log($conn, 'Created', "Assigned community service to $who on case $case: $hours hrs, due $due", $case);
    if (($oldCase[0]['status'] ?? 'Compliance pending') !== 'Compliance pending') {
        audit_log($conn, 'Updated', "Updated status on case $case from “{$oldCase[0]['status']}” to “Compliance pending”", $case);
    }
    return [];
}

function start_session(mysqli $conn, string $id, string $by, string $task, string $site): ?string {
    $task = trim($task); $site = trim($site);
    if ($task === '' || mb_strlen($task) > 100) return 'Enter the task the student will do (up to 100 characters).';
    if ($site === '' || mb_strlen($site) > 100) return 'Enter the site (up to 100 characters).';
    try {
        $conn->begin_transaction();
        $row = db_rows($conn, 'SELECT stu_id, status FROM community_service WHERE id = ? FOR UPDATE', 's', [$id]);
        if (!$row) { $conn->rollback(); return 'Assignment not found.'; }
        if ($row[0]['status'] === 'Completed') { $conn->rollback(); return 'This community service is already completed.'; }
        if ($row[0]['status'] === 'Cancelled') { $conn->rollback(); return 'This community service was cancelled because its case is resolved.'; }
        if (db_rows($conn, 'SELECT 1 FROM service_sessions WHERE service_id = ? AND ended_at IS NULL', 's', [$id])) { $conn->rollback(); return 'A session is already running.'; }

        $now = date('Y-m-d H:i:s'); $time = date('H:i:s');
        $st = $conn->prepare('INSERT INTO service_sessions (service_id, stu_id, started_at, started_by, task) VALUES (?, ?, ?, ?, ?)');
        $st->bind_param('sssss', $id, $row[0]['stu_id'], $now, $by, $task); $st->execute(); $st->close();
        $st = $conn->prepare("UPDATE community_service SET status = 'In progress', task_title = ?, location = ?, start_time = COALESCE(start_time, ?) WHERE id = ?");
        $st->bind_param('ssss', $task, $site, $time, $id); $st->execute(); $st->close();
        $conn->commit();
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback(); error_log('start_session: ' . $ex->getMessage());
        return 'Could not start the session. Please try again.';
    }
    $case = db_rows($conn, 'SELECT case_id FROM community_service WHERE id = ?', 's', [$id])[0]['case_id'] ?? null;
    audit_log($conn, 'Updated', 'Started a community service session for ' . audit_student_label($conn, $row[0]['stu_id']) . ": $task at $site", $case);
    return null;
}

function end_session(mysqli $conn, string $id, string $by, ?string $endAt = null): ?string {
    try {
        $conn->begin_transaction();
        $ses = db_rows($conn, 'SELECT session_id, stu_id, started_at, started_by, task FROM service_sessions WHERE service_id = ? AND ended_at IS NULL FOR UPDATE', 's', [$id]);
        $svc = db_rows($conn, 'SELECT case_id, task_title, hours_required, minutes_completed FROM community_service WHERE id = ? FOR UPDATE', 's', [$id]);
        if (!$ses || !$svc) { $conn->rollback(); return 'There is no running session to end.'; }

        $by      = $by !== '' ? $by : $ses[0]['started_by'];
        $now     = $endAt ?? date('Y-m-d H:i:s');
        $elapsed = max(0, intdiv(strtotime($now) - strtotime($ses[0]['started_at']), 60));
        $need    = (int)$svc[0]['hours_required'] * 60;
        $before  = (int)$svc[0]['minutes_completed'];
        $credit  = min($elapsed, max(0, $need - $before));
        $total   = $before + $credit;
        $done    = $total >= $need;
        $hours   = $done ? (int)$svc[0]['hours_required'] : intdiv($total, 60);
        $status  = $done ? 'Completed' : 'In progress';
        $day     = date('Y-m-d', strtotime($now));

        $st = $conn->prepare('UPDATE service_sessions SET ended_at = ?, minutes = ?, ended_by = ? WHERE session_id = ?');
        $st->bind_param('sisi', $now, $credit, $by, $ses[0]['session_id']); $st->execute(); $st->close();
        $st = $conn->prepare('UPDATE community_service SET minutes_completed = ?, hours_completed = ?, status = ? WHERE id = ?');
        $st->bind_param('iiss', $total, $hours, $status, $id); $st->execute(); $st->close();
        if ($credit > 0) {
            $what = $ses[0]['task'] ?: $svc[0]['task_title'];
            $st = $conn->prepare('INSERT INTO service_hours_log (stu_id, case_id, log_date, activity, hours, minutes, verified_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $h = intdiv($credit, 60);
            $st->bind_param('ssssiis', $ses[0]['stu_id'], $svc[0]['case_id'], $day, $what, $h, $credit, $by);
            $st->execute(); $st->close();
        }
        if ($done && $svc[0]['case_id']) {
            $st = $conn->prepare("UPDATE cases SET status = 'Resolved', date_resolved = ? WHERE case_id = ?");
            $st->bind_param('ss', $day, $svc[0]['case_id']); $st->execute(); $st->close();
        }
        $conn->commit();
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback(); error_log('end_session: ' . $ex->getMessage());
        return 'Could not end the session. Please try again.';
    }
    $actor = $endAt !== null ? ['admin_id' => null, 'name' => 'System', 'role' => 'System'] : null;
    $label = audit_student_label($conn, $ses[0]['stu_id']);
    audit_log($conn, 'Updated', "Ended a community service session for $label: " . fmt_duration($credit) . ' recorded (' . fmt_duration($total) . ' of ' . (int)$svc[0]['hours_required'] . ' hrs)', $svc[0]['case_id'], $actor);
    if ($done) {
        audit_log($conn, 'Updated', "Community service completed for $label (" . (int)$svc[0]['hours_required'] . ' hrs)' . ($svc[0]['case_id'] ? ', case ' . $svc[0]['case_id'] . ' marked “Resolved”' : ''), $svc[0]['case_id'], $actor);
    }
    return null;
}

function session_history(mysqli $conn, array $ids): array {
    if (!$ids) return [];
    $rows = db_rows($conn, 'SELECT service_id, task, started_at, ended_at, minutes FROM service_sessions
                            WHERE service_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY started_at DESC',
                    str_repeat('s', count($ids)), $ids);
    $out = [];
    foreach ($rows as $r) {
        $out[$r['service_id']][] = [
            'date' => format_date($r['started_at']),
            'task' => $r['task'] ?: '-',
            'time' => fmt_time($r['started_at']) . ' - ' . ($r['ended_at'] ? fmt_time($r['ended_at']) : 'running'),
            'dur'  => $r['ended_at'] ? fmt_duration((int)$r['minutes']) : 'running',
        ];
    }
    return $out;
}

function attention_items(mysqli $conn, int $limit = 8): array {
    $items = [];
    $svc = db_rows($conn, "SELECT cs.case_id, cs.stu_id, cs.due_date, s.first_name, s.last_name FROM community_service cs
                           LEFT JOIN student_account s ON s.stu_id = cs.stu_id
                           WHERE cs.status NOT IN ('Completed', 'Cancelled') AND cs.due_date IS NOT NULL AND cs.due_date <= DATE_ADD(CURDATE(), INTERVAL 3 DAY)
                           ORDER BY cs.due_date LIMIT 20");
    foreach ($svc as $r) {
        $days = intdiv(strtotime($r['due_date']) - strtotime('today'), 86400);
        $who  = student_label($r);
        $link = 'admin_service.php?q=' . urlencode((string)$r['case_id']);
        if ($days < 0) {
            $items[] = ['d-delete', "$who is " . abs($days) . ' day' . (abs($days) === 1 ? '' : 's') . ' overdue on community service (case ' . $r['case_id'] . ')', $link];
        } else {
            $when = $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : "in $days days");
            $items[] = ['d-update', "Community service for $who is due $when (case " . $r['case_id'] . ')', $link];
        }
    }
    $cases = db_rows($conn, "SELECT case_id, offense_type, status, date_filed FROM cases
                             WHERE status IN ('Open', 'Under review') AND date_filed <= DATE_SUB(CURDATE(), INTERVAL 7 DAY) ORDER BY date_filed LIMIT 20");
    foreach ($cases as $r) {
        $days = intdiv(strtotime('today') - strtotime($r['date_filed']), 86400);
        $items[] = ['d-update', 'Case ' . $r['case_id'] . ' (' . $r['offense_type'] . ') has been ' . $r['status'] . " for $days days", 'admin_cases.php?q=' . urlencode($r['case_id'])];
    }
    return array_slice($items, 0, $limit);
}

function auto_finish_sessions(mysqli $conn): void {
    $rows = db_rows($conn, 'SELECT s.service_id, s.started_at, c.hours_required, c.minutes_completed
                            FROM service_sessions s JOIN community_service c ON c.id = s.service_id WHERE s.ended_at IS NULL');
    foreach ($rows as $r) {
        $left  = max(0, (int)$r['hours_required'] * 60 - (int)$r['minutes_completed']);
        $reach = strtotime($r['started_at']) + $left * 60;
        if (time() >= $reach) end_session($conn, (string)$r['service_id'], '', date('Y-m-d H:i:s', $reach));
    }
}


const STUDENTS_PER_PAGE = 10;

function list_students(mysqli $conn, array $f, int $page): array {
    $w = []; $p = []; $t = '';
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '\\%_') . '%';
        $w[] = "(t.first_name LIKE ? OR t.last_name LIKE ? OR CONCAT(t.first_name, ' ', t.last_name) LIKE ? OR CAST(t.stu_id AS CHAR) LIKE ? OR t.email LIKE ?)";
        array_push($p, $like, $like, $like, $like, $like); $t .= 'sssss';
    }
    if ($f['record'] === 'open')  $w[] = 't.cases_open > 0';
    if ($f['record'] === 'clear') $w[] = 't.cases_open = 0';

    $base = "SELECT s.stu_id, s.first_name, s.last_name, s.email, i.program, i.year_level,
        (SELECT COUNT(*) FROM cases c WHERE c.stu_id = s.stu_id) AS cases_total,
        (SELECT COUNT(*) FROM cases c WHERE c.stu_id = s.stu_id AND c.status <> 'Resolved') AS cases_open,
        (SELECT COALESCE(SUM(x.minutes_completed), 0) FROM community_service x WHERE x.stu_id = s.stu_id AND x.status <> 'Cancelled') AS svc_minutes,
        (SELECT COALESCE(SUM(x.hours_required), 0) FROM community_service x WHERE x.stu_id = s.stu_id AND x.status <> 'Cancelled') AS svc_required
        FROM student_account s LEFT JOIN student_info i ON i.stu_id = s.stu_id";
    $from  = "FROM ($base) t " . ($w ? 'WHERE ' . implode(' AND ', $w) : '');
    $total = (int)db_rows($conn, "SELECT COUNT(*) n $from", $t, $p)[0]['n'];
    $page  = max(1, min($page, (int)ceil($total / STUDENTS_PER_PAGE)));
    $rows  = db_rows($conn, "SELECT t.* $from ORDER BY t.last_name, t.first_name LIMIT ? OFFSET ?",
                     $t . 'ii', array_merge($p, [STUDENTS_PER_PAGE, ($page - 1) * STUDENTS_PER_PAGE]));
    return [$rows, $total, $page];
}

function student_details(mysqli $conn, array $ids): array {
    $out = ['cases' => [], 'services' => []];
    if (!$ids) return $out;
    $in = implode(',', array_fill(0, count($ids), '?')); $types = str_repeat('s', count($ids));
    foreach (db_rows($conn, "SELECT stu_id, case_id, offense_type, status, date_filed FROM cases WHERE stu_id IN ($in) ORDER BY date_filed DESC, case_id DESC", $types, $ids) as $r) {
        $out['cases'][(string)$r['stu_id']][] = $r;
    }
    foreach (db_rows($conn, "SELECT stu_id, case_id, task_title, location, hours_required, minutes_completed, status, due_date FROM community_service WHERE stu_id IN ($in) ORDER BY due_date DESC", $types, $ids) as $r) {
        $out['services'][(string)$r['stu_id']][] = $r;
    }
    return $out;
}

function student_record_status(int $open, int $total): array {
    if ($open > 0)  return ['On watch', 'review'];
    if ($total > 0) return ['Good standing', 'resolved'];
    return ['Clear', 'resolved'];
}

function reset_student_password(mysqli $conn, string $stu_id, string $password): ?string {
    if (strlen($password) < 8) return 'The new password must be at least 8 characters.';
    $acct = db_rows($conn, 'SELECT first_name, last_name FROM student_account WHERE stu_id = ?', 's', [$stu_id]);
    if (!$acct) return 'That student no longer exists.';
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $st = $conn->prepare('UPDATE student_account SET password = ? WHERE stu_id = ?');
    $st->bind_param('ss', $hash, $stu_id); $st->execute(); $st->close();
    clear_failed_logins($conn, login_lock_key('student', $stu_id));
    revoke_sessions($conn, 'student', $stu_id);
    audit_log($conn, 'Updated', 'Reset the password of student ' . $acct[0]['last_name'] . ', ' . mb_substr($acct[0]['first_name'], 0, 1) . '. (' . $stu_id . ')', $stu_id);
    return null;
}
