<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
$user_id = current_user()['id'];

// Get user's completed purchases to list their vehicles
$stmt = $pdo->prepare("SELECT pr.id, b.name as brand, v.name as model
                       FROM purchase_requests pr 
                       JOIN vehicles v ON pr.vehicle_id = v.id 
                       JOIN brands b ON v.brand_id = b.id
                       WHERE pr.user_id = ? AND pr.status = 'completed'");
$stmt->execute([$user_id]);
$my_vehicles = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $vehicle_source = $_POST['vehicle_source'] ?? 'manual';
    $vehicle_brand = '';
    $vehicle_model = '';
    
    if ($vehicle_source === 'transaction' && !empty($_POST['purchase_id'])) {
        $p_id = $_POST['purchase_id'];
        $found = array_filter($my_vehicles, fn($v) => $v['id'] == $p_id);
        if ($found) {
            $fv = reset($found);
            $vehicle_brand = $fv['brand'];
            $vehicle_model = $fv['model'];
        }
    } else {
        $vehicle_brand = trim($_POST['vehicle_brand'] ?? '');
        $vehicle_model = trim($_POST['vehicle_model'] ?? '');
    }
    
    $license_plate = trim($_POST['license_plate'] ?? '');
    $service_type = trim($_POST['service_type'] ?? '');
    $service_date = trim($_POST['service_date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    $errors = [];
    if (!$vehicle_brand || !$vehicle_model) $errors[] = 'Informasi kendaraan tidak lengkap.';
    if (!$service_type) $errors[] = 'Jenis servis harus dipilih.';
    if (!$service_date) {
        $errors[] = 'Tanggal servis harus diisi.';
    } elseif (strtotime($service_date) < strtotime(date('Y-m-d'))) {
        $errors[] = 'Tanggal servis tidak boleh di masa lalu.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("INSERT INTO service_bookings (user_id, vehicle_brand, vehicle_model, license_plate, service_type, service_date, notes, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'submitted', NOW(), NOW())");
        $stmt->execute([
            $user_id, $vehicle_brand, $vehicle_model, $license_plate, $service_type, $service_date, $notes
        ]);
        
        $booking_id = $pdo->lastInsertId();
        log_activity($user_id, 'create_service_booking', 'service_bookings', $booking_id, "User booked service for $vehicle_brand $vehicle_model");

        flash('success', 'Jadwal servis berhasil diajukan. Silakan tunggu konfirmasi dari bengkel kami.');
        redirect('/user/service-bookings.php');
    } else {
        foreach ($errors as $e) flash('error', $e);
        $_SESSION['old'] = $_POST;
    }
}

$sidebarTitle = 'User Panel';
$sidebarMenu = [
    ['url' => '/user/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/user/simulations.php', 'label' => 'Simulasi Saya', 'icon' => 'percent'],
    ['url' => '/user/purchases.php', 'label' => 'Pengajuan Pembelian', 'icon' => 'cart'],
    ['url' => '/user/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/user/service-bookings.php', 'label' => 'Booking Servis', 'icon' => 'wrench'],
    ['url' => '/user/profile.php', 'label' => 'Profil', 'icon' => 'user'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3">Buat Booking Servis</h1>
            <a href="/user/service-bookings.php" class="btn btn-outline-secondary">Kembali</a>
        </div>
        
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="card">
            <div class="card-body">
                <form action="" method="POST">
                    <?= csrf_field() ?>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <h5 class="mb-3">Informasi Kendaraan</h5>
                            
                            <?php if (!empty($my_vehicles)): ?>
                            <div class="form-group mb-3">
                                <label class="form-label">Pilih Kendaraan</label>
                                <div class="mb-2">
                                    <label class="me-3"><input type="radio" name="vehicle_source" value="transaction" <?= (old('vehicle_source') == 'transaction' || !old('vehicle_source')) ? 'checked' : '' ?> onchange="toggleVehicleSource()"> Dari Transaksi Pembelian</label>
                                    <label><input type="radio" name="vehicle_source" value="manual" <?= old('vehicle_source') == 'manual' ? 'checked' : '' ?> onchange="toggleVehicleSource()"> Input Manual</label>
                                </div>
                                
                                <select name="purchase_id" id="purchase_id" class="form-control">
                                    <?php foreach ($my_vehicles as $v): ?>
                                        <option value="<?= $v['id'] ?>" <?= old('purchase_id') == $v['id'] ? 'selected' : '' ?>><?= e($v['brand']) ?> <?= e($v['model']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <?php endif; ?>

                            <div id="manual_vehicle_group" style="display: <?= (empty($my_vehicles) || old('vehicle_source') == 'manual') ? 'block' : 'none' ?>;">
                                <div class="form-group mb-3">
                                    <label class="form-label" for="vehicle_brand">Merek Kendaraan</label>
                                    <input type="text" name="vehicle_brand" id="vehicle_brand" class="form-control" value="<?= e(old('vehicle_brand')) ?>" <?= empty($my_vehicles) ? 'required' : '' ?>>
                                </div>
                                <div class="form-group mb-3">
                                    <label class="form-label" for="vehicle_model">Model Kendaraan</label>
                                    <input type="text" name="vehicle_model" id="vehicle_model" class="form-control" value="<?= e(old('vehicle_model')) ?>" <?= empty($my_vehicles) ? 'required' : '' ?>>
                                </div>
                            </div>
                            
                            <div class="form-group mb-3">
                                <label class="form-label" for="license_plate">Plat Nomor (Opsional)</label>
                                <input type="text" name="license_plate" id="license_plate" class="form-control" value="<?= e(old('license_plate')) ?>" placeholder="B 1234 CD">
                            </div>
                        </div>

                        <div class="col-md-6">
                            <h5 class="mb-3">Jadwal Servis</h5>
                            
                            <div class="form-group mb-3">
                                <label class="form-label" for="service_type">Jenis Servis</label>
                                <select name="service_type" id="service_type" class="form-control" required>
                                    <option value="">-- Pilih Jenis --</option>
                                    <?php
                                    $types = ['Servis Berkala', 'Ganti Oli', 'Tune Up', 'Perbaikan Ringan', 'Perbaikan Berat', 'Lainnya'];
                                    foreach ($types as $t): ?>
                                        <option value="<?= $t ?>" <?= old('service_type') == $t ? 'selected' : '' ?>><?= $t ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label" for="service_date">Tanggal Servis</label>
                                <input type="date" name="service_date" id="service_date" class="form-control" value="<?= e(old('service_date')) ?>" min="<?= date('Y-m-d') ?>" required>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label" for="notes">Keluhan / Catatan</label>
                                <textarea name="notes" id="notes" class="form-control" rows="4"><?= e(old('notes')) ?></textarea>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary mt-3">Ajukan Booking Servis</button>
                </form>
            </div>
        </div>
    </div>
</div>
</div>

<script>
function toggleVehicleSource() {
    const isManual = document.querySelector('input[name="vehicle_source"]:checked').value === 'manual';
    const manualGroup = document.getElementById('manual_vehicle_group');
    const purchaseSel = document.getElementById('purchase_id');
    const bInput = document.getElementById('vehicle_brand');
    const mInput = document.getElementById('vehicle_model');
    
    if (isManual) {
        manualGroup.style.display = 'block';
        if (purchaseSel) purchaseSel.disabled = true;
        bInput.required = true;
        mInput.required = true;
    } else {
        manualGroup.style.display = 'none';
        if (purchaseSel) purchaseSel.disabled = false;
        bInput.required = false;
        mInput.required = false;
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
