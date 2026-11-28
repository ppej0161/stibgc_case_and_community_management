<?php
require_once 'admin_layout.php';

const AUDIT_ACTIONS  = ['Created', 'Updated', 'Deleted', 'Uploaded'];
const AUDIT_PER_PAGE = 10;

function list_audit(mysqli $conn, array $f, int $page): array {
    $w = []; $p = []; $t = '';
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '\\%_') . '%';
        $w[] = '(actor_name LIKE ? OR record_id LIKE ? OR details LIKE ?)';
        array_push($p, $like, $like, $like); $t .= 'sss';
    }
    if (in_array($f['action'], AUDIT_ACTIONS, true)) { $w[] = 'action = ?';     $p[] = $f['action']; $t .= 's'; }
    if ($f['user'] !== '')                           { $w[] = 'actor_name = ?'; $p[] = $f['user'];   $t .= 's'; }
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';

    $run = function (string $sql, string $types, array $params) use ($conn): array {
        $st = $conn->prepare($sql);
        if ($types !== '') $st->bind_param($types, ...$params);
        $st->execute(); $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC); $st->close();
        return $rows;
    };
    $total = (int)$run("SELECT COUNT(*) n FROM audit_trail $where", $t, $p)[0]['n'];
    $page  = max(1, min($page, (int)ceil($total / AUDIT_PER_PAGE)));
    $rows  = $run("SELECT id, action, details, record_id, created_at, actor_role,
                          COALESCE(NULLIF(actor_name, ''), admin_id, 'System') AS who
                   FROM audit_trail $where ORDER BY id DESC LIMIT ? OFFSET ?",
                  $t . 'ii', array_merge($p, [AUDIT_PER_PAGE, ($page - 1) * AUDIT_PER_PAGE]));
    return [$rows, $total, $page];
}

function audit_users(mysqli $conn): array {
    return array_column($conn->query("SELECT DISTINCT actor_name FROM audit_trail WHERE actor_name IS NOT NULL AND actor_name <> '' ORDER BY actor_name")
                             ->fetch_all(MYSQLI_ASSOC), 'actor_name');
}


if (!is_administrator()) {
    flash_set('access_denied', 'Only an Administrator can view the audit trail.');
    redirect('admin_main_web.php');
}

$f = ['q' => get_str('q'), 'action' => get_str('action'), 'user' => get_str('user')];
[$rows, $total, $page] = list_audit($conn, $f, max(1, (int)get_str('page')));
$pages    = max(1, (int)ceil($total / AUDIT_PER_PAGE));
$page_url = fn(int $p) => 'admin_audit.php?' . http_build_query(array_filter($f) + ['page' => $p]);
$users    = audit_users($conn);

admin_header('Audit Trail', 'audit', 'AUDIT TRAIL', $total . ' change' . ($total === 1 ? '' : 's') . ' recorded', '', 'theme-student');
?>

    <form class="filters" method="get" action="admin_audit.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($f['q']) ?>" placeholder="Search by user or record ID...">
        <span class="icon"></span>
      </div>
      <select name="action" onchange="this.form.submit()">
        <option value="">All actions</option>
        <?php foreach (AUDIT_ACTIONS as $a): ?><option<?= $a === $f['action'] ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
      </select>
      <select name="user" onchange="this.form.submit()">
        <option value="">All users</option>
        <?php foreach ($users as $u): ?><option<?= $u === $f['user'] ? ' selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?>
      </select>
    </form>

    <section class="table-panel">
      <div class="panel-title">Changes</div>
      <div class="panel-sub">All recent changes in the system</div>
      <div class="table-wrap">
        <table class="audit-table">
          <thead><tr><th>User</th><th>Changes</th><th>Date</th></tr></thead>
          <tbody>
            <?php if (!$rows): ?><tr><td colspan="3">No changes recorded yet.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
              <tr>
                <td class="audit-who"><?= e($r['who']) ?><?php if ($r['actor_role']): ?><div class="sub-time"><?= e($r['actor_role']) ?></div><?php endif; ?></td>
                <td class="student audit-what"><div class="audit-change"><span class="audit-dot <?= audit_dot($r['action']) ?>" title="<?= e($r['action']) ?>"></span><span><?= e($r['details']) ?></span></div></td>
                <td class="student audit-when"><?= e(format_date($r['created_at'])) ?><div class="sub-time"><?= e(date('g:i A', strtotime($r['created_at']))) ?></div></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php admin_pager($page, $pages, $total, AUDIT_PER_PAGE, count($rows), $page_url); ?>

<?php admin_footer();
