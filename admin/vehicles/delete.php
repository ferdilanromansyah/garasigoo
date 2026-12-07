<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/vehicles/index.php');
}

if (!verify_csrf()) {
    flash('error', 'Invalid CSRF token.');
    redirect('/admin/vehicles/index.php');
}

$id = $_POST['id'] ?? null;
if (!$id) {
    flash('error', 'ID tidak valid.');
    redirect('/admin/vehicles/index.php');
}

// Get vehicle
$stmt = db()->prepare("SELECT * FROM vehicles WHERE id = :id");
$stmt->execute(['id' => $id]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    flash('error', 'Kendaraan tidak ditemukan.');
    redirect('/admin/vehicles/index.php');
}

// Check transactions/requests
$stmt = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE vehicle_id = :id");
$stmt->execute(['id' => $id]);
$reqCount = $stmt->fetchColumn();

// If you have a transactions table, check it here too. For now we check purchase_requests.
if ($reqCount > 0) {
    flash('error', 'Kendaraan tidak dapat dihapus karena memiliki riwayat pemesanan atau transaksi.');
    redirect('/admin/vehicles/index.php');
}

// Delete images from vehicle_images (if exist)
$stmt = db()->prepare("SELECT image FROM vehicle_images WHERE vehicle_id = :id");
$stmt->execute(['id' => $id]);
$images = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($images as $img) {
    $path = __DIR__ . '/../../uploads/vehicles/' . $img['image'];
    if (file_exists($path)) {
        unlink($path);
    }
}
$stmt = db()->prepare("DELETE FROM vehicle_images WHERE vehicle_id = :id");
$stmt->execute(['id' => $id]);

// Delete main image
if ($vehicle['image']) {
    $path = __DIR__ . '/../../uploads/vehicles/' . $vehicle['image'];
    if (file_exists($path)) {
        unlink($path);
    }
}

// Delete vehicle
$stmt = db()->prepare("DELETE FROM vehicles WHERE id = :id");
$stmt->execute(['id' => $id]);

log_activity(current_user()['id'], 'delete', 'vehicles', $id, "Menghapus kendaraan: " . $vehicle['name']);

flash('success', 'Kendaraan berhasil dihapus.');
redirect('/admin/vehicles/index.php');
