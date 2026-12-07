<?php
require_once __DIR__ . '/../../bootstrap.php';
require_login();
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $id = $_POST['id'] ?? 0;
    $stmt = db()->prepare("SELECT * FROM insurance_products WHERE id = ?");
    $stmt->execute([$id]);
    $insurance = $stmt->fetch();

    if ($insurance) {
        // Check if used in purchase_requests
        $stmt_check = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE insurance_id = ?");
        $stmt_check->execute([$id]);
        $count = $stmt_check->fetchColumn();
        
        if ($count > 0) {
            // Set inactive
            $stmt = db()->prepare("UPDATE insurance_products SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$id]);
            log_activity(current_user()['id'], 'update', 'insurance_products', $id, "Menonaktifkan asuransi karena sedang digunakan: " . $insurance['name']);
            flash('warning', 'Produk asuransi tidak dapat dihapus karena sedang digunakan. Status diubah menjadi inactive.');
        } else {
            $stmt = db()->prepare("DELETE FROM insurance_products WHERE id = ?");
            $stmt->execute([$id]);
            log_activity(current_user()['id'], 'delete', 'insurance_products', $id, "Menghapus asuransi: " . $insurance['name']);
            flash('success', 'Produk asuransi berhasil dihapus.');
        }
    } else {
        flash('error', 'Produk asuransi tidak ditemukan.');
    }
}

redirect('/admin/insurance/index.php');
