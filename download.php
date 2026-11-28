<?php
require_once 'auth.php';
require_once 'config.php';

if (!is_student() && !is_admin()) {
    redirect('login_web.php');
}

if (is_admin()) {
    $chk = $conn->prepare('SELECT status FROM admin_account WHERE admin_id = ?');
    $chk->bind_param('s', $_SESSION['admin_id']);
    $chk->execute();
    $me = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$me || $me['status'] === 'Disabled') redirect('logout.php');
}

require_valid_session($conn);

$id = (int)get_str('id');

if (is_admin()) {
    $stmt = $conn->prepare('SELECT stored_name, original_name, file_ext FROM case_documents WHERE doc_id = ?');
    $stmt->bind_param('i', $id);
} else {
    $stmt = $conn->prepare('SELECT stored_name, original_name, file_ext FROM case_documents WHERE doc_id = ? AND stu_id = ?');
    $stmt->bind_param('is', $id, $_SESSION['student_id']);
}
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();
$stmt->close();

$path = $doc ? __DIR__ . '/uploads/' . basename($doc['stored_name']) : '';
if (!$doc || !is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

$types = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
];

$name = str_replace(['"', "\r", "\n"], '', $doc['original_name']);

while (ob_get_level()) ob_end_clean();
header('Content-Type: ' . ($types[$doc['file_ext']] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
readfile($path);
exit();
