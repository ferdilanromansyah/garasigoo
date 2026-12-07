<?php
require_once __DIR__ . '/../../bootstrap.php';
require_login();
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $id = $_POST['id'] ?? 0;
    $stmt = db()->prepare("SELECT * FROM credit_packages WHERE id = ?");
    $stmt->execute([$id]);
    $credit = $stmt->fetch();

    if ($credit) {
        // Check if used in purchase_requests
        $stmt_check = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE credit_package_id = ?");
        $stmt_check->execute([$id]);
        $count = $stmt_check->fetchColumn();
        
        if ($count > 0) {
            // Set inactive instead of hard delete
            $stmt = db()->prepare("UPDATE credit_packages SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            log_activity(current_user()['id'], 'update', 'credit_packages', $id, "Menonaktifkan paket kredit karena sedang digunakan: " . $credit['name']);
            flash('warning', 'Paket kredit tidak dapat dihapus karena sedang digunakan. Status diubah menjadi inactive.');
        } else {
            $stmt = db()->prepare("DELETE FROM credit_packages WHERE id = ?");
            $stmt->execute([$id]);
            log_activity(current_user()['id'], 'delete', 'credit_packages', $id, "Menghapus paket kredit: " . $credit['name']);
            flash('success', 'Paket kredit berhasil dihapus.');
        }
    } else {
        flash('error', 'Paket kredit tidak ditemukan.');
    }
}

redirect('/admin/credits/index.php');
