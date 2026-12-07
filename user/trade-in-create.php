<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
$user_id = current_user()['id'];

$stmt = $pdo->prepare("SELECT name FROM brands ORDER BY name ASC");
$stmt->execute();
$brands = $stmt->fetchAll(PDO::FETCH_COLUMN);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $brand = trim($_POST['brand'] ?? '');
    if ($brand === 'Lainnya') {
        $brand = trim($_POST['other_brand'] ?? '');
    }
    
    $vehicle_name = trim($_POST['vehicle_name'] ?? '');
    $model = trim($_POST['model'] ?? '');
    $year = (int)($_POST['year'] ?? 0);
    $condition_desc = trim($_POST['condition_desc'] ?? '');
    $estimated_price = str_replace(['.', ','], '', $_POST['estimated_price'] ?? '0');
    $notes = trim($_POST['notes'] ?? '');

    $errors = [];
    if (!$brand) $errors[] = 'Merek harus diisi.';
    if (!$vehicle_name) $errors[] = 'Nama kendaraan harus diisi.';
    if (!$year || $year < 1900 || $year > (int)date('Y') + 1) $errors[] = 'Tahun tidak valid.';
    if (!$condition_desc) $errors[] = 'Kondisi harus dipilih.';
    if (!is_numeric($estimated_price) || $estimated_price <= 0) $errors[] = 'Estimasi harga tidak valid.';

    // Image Upload
    $image_filename = null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $uploadDir = __DIR__ . '/../uploads/trade-ins/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }
        
        $fileInfo = pathinfo($_FILES['image']['name']);
        $ext = strtolower($fileInfo['extension'] ?? '');
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        
        if (!in_array($ext, $allowedExt)) {
            $errors[] = 'Format gambar harus JPG, PNG, atau WEBP.';
        } elseif ($_FILES['image']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Ukuran gambar maksimal 5MB.';
        } else {
            $mime = mime_content_type($_FILES['image']['tmp_name']);
            if (!in_array($mime, $allowedMimes)) {
                $errors[] = 'File harus berupa gambar JPG, PNG, atau WEBP valid.';
            } else {
                $filename = generate_filename($ext);
                if (move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $filename)) {
                    $image_filename = $filename;
                } else {
                    $errors[] = 'Gagal mengupload gambar.';
                }
            }
        }
    }

    if (empty($errors)) {
        // assign random active sales
        $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'sales' AND status = 'active' ORDER BY RAND() LIMIT 1");
        $stmt->execute();
        $sales = $stmt->fetch();
        $sales_id = $sales ? $sales['id'] : null;

        $stmt = $pdo->prepare("INSERT INTO trade_ins (user_id, sales_id, brand, vehicle_name, model, year, `condition`, estimated_price, image, notes, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', NOW(), NOW())");
        $stmt->execute([
            $user_id, $sales_id, $brand, $vehicle_name, $model, $year, $condition_desc, $estimated_price, $image_filename, $notes
        ]);
        
        $trade_id = $pdo->lastInsertId();
        log_activity($user_id, 'create_trade_in', 'trade_ins', $trade_id, "User submitted trade-in for $brand $vehicle_name");

        flash('success', 'Pengajuan trade-in berhasil dikirim.');
        redirect('/user/trade-ins.php');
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
            <h1 class="h3">Ajukan Trade-In</h1>
            <a href="/user/trade-ins.php" class="btn btn-outline-secondary">Kembali</a>
        </div>
        
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="card">
            <div class="card-body">
                <form action="" method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label class="form-label" for="brand">Merek Kendaraan</label>
                                <select name="brand" id="brand" class="form-control" required onchange="toggleOtherBrand(this)">
                                    <option value="">-- Pilih Merek --</option>
                                    <?php foreach ($brands as $b): ?>
                                        <option value="<?= e($b) ?>" <?= old('brand') == $b ? 'selected' : '' ?>><?= e($b) ?></option>
                                    <?php endforeach; ?>
                                    <option value="Lainnya" <?= old('brand') == 'Lainnya' ? 'selected' : '' ?>>Lainnya...</option>
                                </select>
                            </div>
                            
                            <div class="form-group mb-3" id="otherBrandGroup" style="display: <?= old('brand') == 'Lainnya' ? 'block' : 'none' ?>;">
                                <label class="form-label" for="other_brand">Merek Lainnya</label>
                                <input type="text" name="other_brand" id="other_brand" class="form-control" value="<?= e(old('other_brand')) ?>">
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label" for="vehicle_name">Nama Kendaraan</label>
                                <input type="text" name="vehicle_name" id="vehicle_name" class="form-control" value="<?= e(old('vehicle_name')) ?>" required placeholder="Contoh: Avanza">
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label" for="model">Tipe/Model (Opsional)</label>
                                <input type="text" name="model" id="model" class="form-control" value="<?= e(old('model')) ?>" placeholder="Contoh: 1.5 G MT">
                            </div>
                            
                            <div class="form-group mb-3">
                                <label class="form-label" for="year">Tahun Pembuatan</label>
                                <input type="number" name="year" id="year" class="form-control" value="<?= e(old('year')) ?>" min="1900" max="<?= date('Y') ?>" required>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-group mb-3">
                                <label class="form-label" for="condition_desc">Kondisi</label>
                                <select name="condition_desc" id="condition_desc" class="form-control" required>
                                    <option value="">-- Pilih Kondisi --</option>
                                    <option value="Sangat Baik" <?= old('condition_desc') == 'Sangat Baik' ? 'selected' : '' ?>>Sangat Baik</option>
                                    <option value="Baik" <?= old('condition_desc') == 'Baik' ? 'selected' : '' ?>>Baik</option>
                                    <option value="Cukup" <?= old('condition_desc') == 'Cukup' ? 'selected' : '' ?>>Cukup</option>
                                    <option value="Kurang" <?= old('condition_desc') == 'Kurang' ? 'selected' : '' ?>>Kurang</option>
                                </select>
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label" for="estimated_price">Estimasi Harga yang Diharapkan (Rp)</label>
                                <input type="number" name="estimated_price" id="estimated_price" class="form-control" value="<?= e(old('estimated_price')) ?>" required min="0">
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label" for="image">Foto Kendaraan (Opsional, Max 5MB)</label>
                                <input type="file" name="image" id="image" class="form-control" accept="image/jpeg,image/png">
                            </div>

                            <div class="form-group mb-3">
                                <label class="form-label" for="notes">Catatan Tambahan (Opsional)</label>
                                <textarea name="notes" id="notes" class="form-control" rows="3"><?= e(old('notes')) ?></textarea>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary mt-3">Kirim Pengajuan Trade-In</button>
                </form>
            </div>
        </div>
    </div>
</div>
</div>

<script>
function toggleOtherBrand(select) {
    const otherDiv = document.getElementById('otherBrandGroup');
    if (select.value === 'Lainnya') {
        otherDiv.style.display = 'block';
        document.getElementById('other_brand').setAttribute('required', 'required');
    } else {
        otherDiv.style.display = 'none';
        document.getElementById('other_brand').removeAttribute('required');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
