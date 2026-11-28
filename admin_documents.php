<?php
require_once 'admin_layout.php';
require_once 'documents_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = post_str('back');
    $back = preg_match('/^admin_documents\.php(\?[\w=&%+.\-]*)?$/', $back) ? $back : 'admin_documents.php';

    if (!csrf_check()) {
        flash_set('docs_error', 'Upload failed. Your session may have expired, or the file was too large.');
        redirect($back);
    }
    $action = post_str('action');
    if ($action === 'upload') {
        $case = db_rows($conn, 'SELECT stu_id FROM cases WHERE case_id = ?', 's', [post_str('case_id')]);
        if (!$case) flash_set('docs_error', 'Choose a case.');
        else {
            $name  = '';
            $error = save_document($conn, $_FILES['document'] ?? null, post_str('case_id'), (string)$case[0]['stu_id'], $_SESSION['admin_name'], 'admin', $name);
            $error ? flash_set('docs_error', $error) : flash_set('docs_ok', '“' . $name . '” was shared with the student.');
        }
    } elseif ($action === 'delete') {
        $error = delete_document($conn, (int)post_str('doc_id'));
        $error ? flash_set('docs_error', $error) : flash_set('docs_ok', 'Document deleted.');
    }
    redirect($back);
}
$ok  = flash_get('docs_ok');
$bad = flash_get('docs_error');

$f = ['q' => get_str('q'), 'type' => get_str('type')];
[$rows, $total, $page] = list_documents($conn, $f, max(1, (int)get_str('page')));
$pages    = max(1, (int)ceil($total / DOCS_PER_PAGE));
$page_url = fn(int $p) => 'admin_documents.php?' . http_build_query(array_filter($f) + ['page' => $p]);
$cases    = case_options($conn);

admin_header('Case Documents', 'documents', 'CASE DOCUMENTS', $total . ' file' . ($total === 1 ? '' : 's') . ' on record',
             '<button type="button" class="btn-outline" data-open-upload>+ Share document</button>', 'theme-student');
?>

    <?php alerts($ok, $bad); ?>

    <form class="filters" method="get" action="admin_documents.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($f['q']) ?>" placeholder="Search by file name, case ID or student...">
        <span class="icon"></span>
      </div>
      <select name="type" onchange="this.form.submit()">
        <option value="">All types</option>
        <?php foreach (array_keys(DOC_TYPES) as $t): ?><option<?= $t === $f['type'] ? ' selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
      </select>
    </form>

    <section class="table-panel">
      <div class="panel-title">Documents</div>
      <div class="panel-sub">Files students uploaded and files shared with them</div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Document</th><th>Case ID</th><th>Student</th><th>Shared by</th><th>Date</th><th></th></tr></thead>
          <tbody>
            <?php if (!$rows): ?><tr><td colspan="6">No documents found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $d): [, $icon_text, $icon_class] = file_kind($d['file_ext']); ?>
              <tr>
                <td>
                  <div class="file-cell">
                    <span class="file-icon <?= $icon_class ?>"><?= $icon_text ?></span>
                    <div>
                      <div class="file-name"><?= e($d['original_name']) ?></div>
                      <div class="file-size"><?= e(format_size((int)$d['file_size'])) ?></div>
                    </div>
                  </div>
                </td>
                <td class="case-id"><?= e($d['case_id']) ?></td>
                <td class="student"><?= e(student_label($d)) ?></td>
                <td class="student"><?= e($d['shared_by']) ?><div class="sub-time"><?= $d['uploaded_by_role'] === 'student' ? 'Student' : 'Discipline Office' ?></div></td>
                <td class="student"><?= e(format_date($d['date_shared'])) ?></td>
                <td class="action">
                  <a class="btn btn-gold" href="download.php?id=<?= (int)$d['doc_id'] ?>">Download</a>
                  <form method="post" action="admin_documents.php" style="display:inline" data-confirm="Delete this document? The student will no longer see it.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="doc_id" value="<?= (int)$d['doc_id'] ?>">
                    <input type="hidden" name="back" value="<?= e($page_url($page)) ?>">
                    <button class="pill-btn pill-end">Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php admin_pager($page, $pages, $total, DOCS_PER_PAGE, count($rows), $page_url); ?>

  <div class="ac-ov" id="ovUpload">
    <form class="ac-modal" method="post" action="admin_documents.php" enctype="multipart/form-data">
      <h3>Share document</h3>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload">
      <input type="hidden" name="back" value="<?= e($page_url($page)) ?>">
      <div class="ac-f">
        <div class="w"><label>Case / student *</label>
          <select name="case_id" required>
            <?php foreach ($cases as $c): ?>
              <option value="<?= e($c['case_id']) ?>"><?= e($c['case_id'] . ' - ' . student_label($c) . ' (' . $c['offense_type'] . ')') ?></option>
            <?php endforeach; ?>
          </select></div>
        <div class="w"><label>File * (PDF, Word or image, up to <?= MAX_UPLOAD_MB ?> MB)</label>
          <input type="file" name="document" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required></div>
      </div>
      <p class="fine-print">The student can see and download this file in their My Documents page.</p>
      <div class="ac-acts"><button type="button" class="btn btn-lg" data-close>Cancel</button><button class="btn btn-gold btn-lg"<?= $cases ? '' : ' disabled' ?>>Share</button></div>
    </form>
  </div>

<?php admin_footer();
