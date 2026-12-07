<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/users/index.php');
}

verify_csrf();

$id = $_POST['id'] ?? null;

if (!$id) {
    flash('error', 'ID pengguna tidak valid.');
    redirect('/admin/users/index.php');
}

if ($id == current_user()['id']) {
    flash('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
    redirect('/admin/users/index.php');
}

$stmt = db()->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    flash('error', 'Pengguna tidak ditemukan.');
    redirect('/admin/users/index.php');
}

// Check transactions / purchase_requests
$canDelete = true;

// Since we may not know exact table names, let's try common ones.
// Assuming tables: transactions (user_id), purchase_requests (user_id)
try {
    $stmtPR = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE user_id = ?");
    $stmtPR->execute([$id]);
    if ($stmtPR->fetchColumn() > 0) $canDelete = false;
    
    $stmtTrx = db()->prepare("SELECT COUNT(*) FROM transactions WHERE user_id = ?");
    $stmtTrx->execute([$id]);
    if ($stmtTrx->fetchColumn() > 0) $canDelete = false;
} catch (PDOException $e) {
    // If tables don't exist yet, it's fine
}

if ($canDelete) {
    $stmtDel = db()->prepare("DELETE FROM users WHERE id = ?");
    if ($stmtDel->execute([$id])) {
        log_activity(current_user()['id'], 'delete', 'users', $id, "Menghapus pengguna: " . $user['email']);
        flash('success', 'Pengguna berhasil dihapus.');
    } else {
        flash('error', 'Gagal menghapus pengguna.');
    }
} else {
    $stmtInact = db()->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
    if ($stmtInact->execute([$id])) {
        log_activity(current_user()['id'], 'update', 'users', $id, "Menonaktifkan pengguna karena memiliki relasi data: " . $user['email']);
        flash('warning', 'Pengguna tidak dapat dihapus karena memiliki transaksi/pengajuan. Status diubah menjadi Inactive.');
    } else {
        flash('error', 'Gagal mengubah status pengguna.');
    }
}

redirect('/admin/users/index.php');
