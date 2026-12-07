<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/brands/index.php');
}

if (!verify_csrf()) {
    flash('error', 'Invalid CSRF token.');
    redirect('/admin/brands/index.php');
}

$id = $_POST['id'] ?? null;
if (!$id) {
    flash('error', 'ID tidak valid.');
    redirect('/admin/brands/index.php');
}

// Get brand
$stmt = db()->prepare("SELECT * FROM brands WHERE id = :id");
$stmt->execute(['id' => $id]);
$brand = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$brand) {
    flash('error', 'Merek tidak ditemukan.');
    redirect('/admin/brands/index.php');
}

// Check vehicles
$stmt = db()->prepare("SELECT COUNT(*) FROM vehicles WHERE brand_id = :id");
$stmt->execute(['id' => $id]);
$vehCount = $stmt->fetchColumn();

if ($vehCount > 0) {
    flash('error', 'Merek tidak dapat dihapus karena memiliki kendaraan yang terhubung.');
    redirect('/admin/brands/index.php');
}

// Delete logo
if ($brand['logo']) {
    $path = __DIR__ . '/../../uploads/brands/' . $brand['logo'];
    if (file_exists($path)) {
        unlink($path);
    }
}

// Delete brand
$stmt = db()->prepare("DELETE FROM brands WHERE id = :id");
$stmt->execute(['id' => $id]);

log_activity(current_user()['id'], 'delete', 'brands', $id, "Menghapus merek: " . $brand['name']);

flash('success', 'Merek berhasil dihapus.');
redirect('/admin/brands/index.php');
