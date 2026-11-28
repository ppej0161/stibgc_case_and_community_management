<?php
require_once 'student_layout.php';
require_once 'documents_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $case_id = post_str('case_id');
    if (!csrf_check()) {
        flash_set('upload_error', 'Upload failed. Your session may have expired, or the file was too large.');
    } elseif (!db_rows($conn, 'SELECT 1 FROM cases WHERE case_id = ? AND stu_id = ?', 'ss', [$case_id, $stu_id])) {
        flash_set('upload_error', 'Please choose one of your cases.');
    } else {
        $name  = '';
        $error = save_document($conn, $_FILES['document'] ?? null, $case_id, $stu_id, $_SESSION['student_name'] ?? 'Student', 'student', $name);
        $error ? flash_set('upload_error', $error) : flash_set('upload_ok', '“' . $name . '” was uploaded to ' . $case_id . '.');
    }
    redirect('student_documents.php');
}

$cases = fetch_cases($conn, $stu_id);
$docs  = db_rows($conn,
    'SELECT doc_id, case_id, original_name, file_ext, file_size, shared_by, uploaded_by_role, date_shared
     FROM case_documents WHERE stu_id = ? ORDER BY date_shared DESC, doc_id DESC', 's', [$stu_id]);

$q    = get_str('q');
$case = get_str('case');
$type = get_str('type');

$shown = array_values(array_filter($docs, function ($d) use ($q, $case, $type) {
    if ($case !== '' && $d['case_id'] !== $case) return false;
    if ($type !== '' && file_kind($d['file_ext'])[0] !== $type) return false;
    if ($q !== '' && stripos($d['original_name'] . ' ' . $d['case_id'], $q) === false) return false;
    return true;
}));

$ok    = flash_get('upload_ok');
$error = flash_get('upload_error');

student_header('My Documents', 'documents', 'MY DOCUMENTS', plural(count($docs), 'file') . ' shared with you');
?>

    <?php alerts($ok, $error); ?>

    <form class="filters" method="get" action="student_documents.php">
      <div class="search">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by file name or case ID...">
        <span class="icon"></span>
      </div>
      <select name="case" onchange="this.form.submit()">
        <option value="">All cases</option>
        <?php foreach ($cases as $c): ?>
          <option value="<?= e($c['case_id']) ?>"<?= $c['case_id'] === $case ? ' selected' : '' ?>><?= e($c['case_id']) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="type" onchange="this.form.submit()">
        <option value="">All types</option>
        <?php foreach (['PDF', 'Docs', 'Image'] as $t): ?>
          <option value="<?= $t ?>"<?= $t === $type ? ' selected' : '' ?>><?= $t ?></option>
        <?php endforeach; ?>
      </select>
    </form>

    <section class="table-panel">
      <div class="panel-title">Documents</div>
      <div class="panel-sub">Files shared on your cases</div>

      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Document</th><th>Case ID</th><th>Type</th><th>Shared by</th><th>Date shared</th><th></th></tr>
          </thead>
          <tbody>
            <?php if (!$shown): ?>
              <tr><td colspan="6">No documents found.</td></tr>
            <?php endif; ?>
            <?php foreach ($shown as $d): [$type_label, $icon_text, $icon_class] = file_kind($d['file_ext']); ?>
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
                <td class="student"><?= e($d['case_id']) ?></td>
                <td class="student"><?= e($type_label) ?></td>
                <td class="student"><?= $d['uploaded_by_role'] === 'student' ? 'You' : e($d['shared_by']) ?></td>
                <td class="student"><?= e(format_date($d['date_shared'])) ?></td>
                <td class="action"><a class="btn btn-gold" href="download.php?id=<?= (int)$d['doc_id'] ?>">Download</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="panel">
      <div class="panel-title">Upload a document</div>
      <div class="panel-sub">Send a file to the Discipline Office for one of your cases (PDF, Word or image, up to <?= MAX_UPLOAD_MB ?> MB)</div>

      <?php if (!$cases): ?>
        <p class="empty">You need a case on file before you can upload documents.</p>
      <?php else: ?>
        <form class="upload-form" action="student_documents.php" method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>

          <label>
            <span>Case</span>
            <select name="case_id" required>
              <?php foreach ($cases as $c): ?>
                <option value="<?= e($c['case_id']) ?>"><?= e($c['case_id'] . ' - ' . $c['offense_type']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <label>
            <span>File</span>
            <input type="file" name="document" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" required>
          </label>

          <button type="submit" class="btn btn-gold btn-lg">Upload</button>
        </form>
      <?php endif; ?>
    </section>

<?php student_footer();
