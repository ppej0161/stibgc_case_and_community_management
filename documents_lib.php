<?php
require_once 'auth.php';

const MAX_UPLOAD_BYTES = MAX_UPLOAD_MB * 1024 * 1024;
const DOCS_PER_PAGE    = 8;

const DOC_MIME = [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/octet-stream'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];
const DOC_TYPES = ['PDF' => ['pdf'], 'Docs' => ['doc', 'docx'], 'Image' => ['jpg', 'jpeg', 'png']];

function save_document(mysqli $conn, ?array $file, string $case_id, string $stu_id, string $by, string $role, string &$name = ''): ?string {
    $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!$file || $code !== UPLOAD_ERR_OK) {
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) return 'That file is too large. The limit is ' . MAX_UPLOAD_MB . ' MB.';
        if ($code === UPLOAD_ERR_NO_FILE) return 'Please choose a file to upload.';
        return 'The upload failed. Please try again.';
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) return 'That file is too large. The limit is ' . MAX_UPLOAD_MB . ' MB.';
    if ($file['size'] === 0) return 'That file is empty.';

    $original = basename(str_replace('\\', '/', (string)$file['name']));
    $original = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $original) ?? '', 0, 200);
    $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!isset(DOC_MIME[$ext])) return 'Only PDF, Word (.doc/.docx), JPG and PNG files are allowed.';

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, DOC_MIME[$ext], true)) return 'That file does not look like a valid .' . $ext . ' file.';
    $head = (string)file_get_contents($file['tmp_name'], false, null, 0, 8);
    $ole  = strncmp($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 8) === 0;
    if (($ext === 'docx' && strncmp($head, "PK\x03\x04", 4) !== 0) || ($ext === 'doc' && !$ole && strncmp($head, '{\rtf', 5) !== 0)) {
        return 'That file does not look like a valid .' . $ext . ' file.';
    }

    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        error_log('Could not create uploads directory');
        return 'The server could not store the file. Please contact the Discipline Office.';
    }
    if (!is_file($dir . '/.htaccess')) file_put_contents($dir . '/.htaccess', "Require all denied\n");

    $stored = bin2hex(random_bytes(16));
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        error_log('move_uploaded_file failed for ' . $stored);
        return 'The server could not store the file. Please try again.';
    }

    try {
        $size = (int)$file['size']; $by = mb_substr($by, 0, 100);
        $st = $conn->prepare('INSERT INTO case_documents (case_id, stu_id, original_name, stored_name, file_ext, file_size, shared_by, uploaded_by_role)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $st->bind_param('sssssiss', $case_id, $stu_id, $original, $stored, $ext, $size, $by, $role);
        $st->execute(); $st->close();
    } catch (mysqli_sql_exception $ex) {
        @unlink($dir . '/' . $stored);
        error_log('Document insert failed: ' . $ex->getMessage());
        return 'Something went wrong saving the file. Please try again.';
    }

    $name = $original;
    audit_log($conn, 'Uploaded', ($role === 'student' ? 'Uploaded document ' : 'Shared document ') . $original . ($role === 'student' ? ' to case ' : ' on case ') . $case_id, $case_id);
    return null;
}

function delete_document(mysqli $conn, int $id): ?string {
    $d = db_rows($conn, 'SELECT case_id, original_name, stored_name FROM case_documents WHERE doc_id = ?', 'i', [$id]);
    if (!$d) return 'That document no longer exists.';
    $st = $conn->prepare('DELETE FROM case_documents WHERE doc_id = ?');
    $st->bind_param('i', $id); $st->execute(); $st->close();
    @unlink(__DIR__ . '/uploads/' . basename($d[0]['stored_name']));
    audit_log($conn, 'Deleted', 'Deleted document ' . $d[0]['original_name'] . ' from case ' . $d[0]['case_id'], $d[0]['case_id']);
    return null;
}

function list_documents(mysqli $conn, array $f, int $page): array {
    $w = []; $p = []; $t = '';
    if ($f['q'] !== '') {
        $like = '%' . addcslashes($f['q'], '\\%_') . '%';
        $w[] = '(d.original_name LIKE ? OR d.case_id LIKE ? OR s.last_name LIKE ? OR s.first_name LIKE ?)';
        array_push($p, $like, $like, $like, $like); $t .= 'ssss';
    }
    if (isset(DOC_TYPES[$f['type']])) {
        $ext = DOC_TYPES[$f['type']];
        $w[] = 'd.file_ext IN (' . implode(',', array_fill(0, count($ext), '?')) . ')';
        array_push($p, ...$ext); $t .= str_repeat('s', count($ext));
    }
    $from  = 'FROM case_documents d LEFT JOIN student_account s ON s.stu_id = d.stu_id ' . ($w ? 'WHERE ' . implode(' AND ', $w) : '');
    $total = (int)db_rows($conn, "SELECT COUNT(*) n $from", $t, $p)[0]['n'];
    $page  = max(1, min($page, (int)ceil($total / DOCS_PER_PAGE)));
    $rows  = db_rows($conn, "SELECT d.*, s.first_name, s.last_name $from ORDER BY d.date_shared DESC, d.doc_id DESC LIMIT ? OFFSET ?",
                     $t . 'ii', array_merge($p, [DOCS_PER_PAGE, ($page - 1) * DOCS_PER_PAGE]));
    return [$rows, $total, $page];
}

function case_options(mysqli $conn): array {
    return db_rows($conn, 'SELECT c.case_id, c.stu_id, c.offense_type, s.first_name, s.last_name FROM cases c
                           LEFT JOIN student_account s ON s.stu_id = c.stu_id ORDER BY c.date_filed DESC, c.case_id DESC LIMIT 300');
}
