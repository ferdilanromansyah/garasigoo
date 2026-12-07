<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/sales/index.php');
}

verify_csrf();

$id = $_POST['id'] ?? null;

if (!$id) {
    flash('error', 'ID tidak valid.');
    redirect('/admin/sales/index.php');
}

$stmt = db()->prepare("SELECT * FROM users WHERE id = ? AND role = 'sales'");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    flash('error', 'Sales tidak ditemukan.');
    redirect('/admin/sales/index.php');
}

$canDelete = true;

try {
    $stmtPR = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE sales_id = ?");
    $stmtPR->execute([$id]);
    if ($stmtPR->fetchColumn() > 0) $canDelete = false;
    
    $stmtTrx = db()->prepare("SELECT COUNT(*) FROM transactions WHERE sales_id = ?");
    $stmtTrx->execute([$id]);
    if ($stmtTrx->fetchColumn() > 0) $canDelete = false;
} catch (PDOException $e) {}

if ($canDelete) {
    $stmtDel = db()->prepare("DELETE FROM users WHERE id = ?");
    if ($stmtDel->execute([$id])) {
        log_activity(current_user()['id'], 'delete', 'sales', $id, "Menghapus sales: " . $user['email']);
        flash('success', 'Staf sales berhasil dihapus.');
    } else {
        flash('error', 'Gagal menghapus sales.');
    }
} else {
    $stmtInact = db()->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
    if ($stmtInact->execute([$id])) {
        log_activity(current_user()['id'], 'update', 'sales', $id, "Menonaktifkan sales (relasi): " . $user['email']);
        flash('warning', 'Staf sales tidak dapat dihapus karena memiliki transaksi/pengajuan. Status diubah menjadi Inactive.');
    } else {
        flash('error', 'Gagal mengubah status sales.');
    }
}

redirect('/admin/sales/index.php');
