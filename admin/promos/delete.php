<?php
require_once __DIR__ . '/../../bootstrap.php';
require_login();
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $id = $_POST['id'] ?? 0;
    $stmt = db()->prepare("SELECT * FROM promos WHERE id = ?");
    $stmt->execute([$id]);
    $promo = $stmt->fetch();

    if ($promo) {
        $stmt = db()->prepare("DELETE FROM promos WHERE id = ?");
        $stmt->execute([$id]);
        
        log_activity(current_user()['id'], 'delete', 'promos', $id, "Menghapus promo: " . $promo['name']);
        flash('success', 'Promo berhasil dihapus.');
    } else {
        flash('error', 'Promo tidak ditemukan.');
    }
}

redirect('/admin/promos/index.php');
