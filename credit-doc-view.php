<?php
require_once __DIR__ . '/bootstrap.php';
require_login();

$pdo = db();
$docId = (int)($_GET['id'] ?? 0);
$currentUser = current_user();
$uid = (int)$currentUser['id'];
$role = $currentUser['role'] ?? 'user';

if ($docId <= 0) {
    http_response_code(404);
    die('Dokumen tidak ditemukan.');
}

$stmt = $pdo->prepare("
    SELECT cad.*, ca.user_id AS owner_id, ca.id AS app_id
    FROM credit_application_documents cad
    JOIN credit_applications ca ON cad.application_id = ca.id
    WHERE cad.id = ?
    LIMIT 1
");
$stmt->execute([$docId]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$doc) {
    http_response_code(404);
    die('Dokumen tidak ditemukan.');
}

$authorized = false;
if ($role === 'admin') {
    $authorized = true;
} elseif ($role === 'user' && (int)$doc['owner_id'] === $uid) {
    $authorized = true;
} elseif ($role === 'sales') {
    // Only sales assigned to a purchase_request linked to this credit_application (or legacy match)
    $chk = $pdo->prepare("
        SELECT id FROM purchase_requests
        WHERE credit_application_id = ? AND sales_id = ?
        LIMIT 1
    ");
    $chk->execute([(int)$doc['app_id'], $uid]);
    if ($chk->fetch()) {
        $authorized = true;
    }
}

if (!$authorized) {
    http_response_code(403);
    die('403 Forbidden: Anda tidak memiliki akses ke dokumen ini.');
}

// Log access when opened by sales or admin
if (in_array($role, ['sales', 'admin'], true)) {
    log_activity($uid, 'view_credit_document', 'credit_application_documents', $docId, "Role {$role} membuka dokumen #{$docId} ({$doc['jenis']}) milik aplikasi #{$doc['app_id']}");
}

$storageDir = credit_app_config('storage_dir');
$fullPath = $storageDir . DIRECTORY_SEPARATOR . basename($doc['file_path']);
if (!is_file($fullPath)) {
    http_response_code(404);
    die('Berkas dokumen tidak ditemukan di penyimpanan.');
}

$allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];
$mime = in_array($doc['mime'], $allowedMimes, true) ? $doc['mime'] : 'application/octet-stream';
$disposition = (($_GET['download'] ?? '') === '1') ? 'attachment' : 'inline';
$safeFilename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $doc['nama_asli']);

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($fullPath));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($fullPath);
exit;
