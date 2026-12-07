<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pageTitle = 'Tambah Kendaraan';
$sidebarTitle = 'Admin Panel';

$sidebarMenu = [
    ['url' => '/admin/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/admin/vehicles/index.php', 'label' => 'Kendaraan', 'icon' => 'car'],
    ['url' => '/admin/brands/index.php', 'label' => 'Merek', 'icon' => 'tag'],
    ['url' => '/admin/users/index.php', 'label' => 'Users', 'icon' => 'users'],
    ['url' => '/admin/sales/index.php', 'label' => 'Sales', 'icon' => 'briefcase'],
    ['url' => '/admin/promos/index.php', 'label' => 'Promo', 'icon' => 'percent'],
    ['url' => '/admin/credits/index.php', 'label' => 'Kredit', 'icon' => 'credit'],
    ['url' => '/admin/insurance/index.php', 'label' => 'Asuransi', 'icon' => 'shield'],
    ['url' => '/admin/reports/index.php', 'label' => 'Laporan', 'icon' => 'chart'],
];

$brands = db()->query("SELECT id, name FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $errors[] = 'Invalid CSRF token.';
    } else {
        $brand_id = $_POST['brand_id'] ?? '';
        $name = trim($_POST['name'] ?? '');
        $model = trim($_POST['model'] ?? '');
        $type = $_POST['type'] ?? '';
        $condition = $_POST['condition'] ?? '';
        $year = $_POST['year'] ?? '';
        $price = str_replace(['Rp', '.', ','], '', $_POST['price'] ?? '0');
        $mileage = $_POST['mileage'] ?? '0';
        $transmission = $_POST['transmission'] ?? '';
        $fuel_type = $_POST['fuel_type'] ?? '';
        $engine_capacity = trim($_POST['engine_capacity'] ?? '');
        $color = trim($_POST['color'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $specification = trim($_POST['specification'] ?? '');
        $features = trim($_POST['features'] ?? '');
        $stock = $_POST['stock'] ?? '1';
        $status = $_POST['status'] ?? 'tersedia';

        if (empty($brand_id)) $errors['brand_id'] = 'Merek harus diisi.';
        if (empty($name)) $errors['name'] = 'Nama harus diisi.';
        if (empty($model)) $errors['model'] = 'Model harus diisi.';
        if (empty($year) || !is_numeric($year)) $errors['year'] = 'Tahun valid harus diisi.';
        if (empty($price) || !is_numeric($price)) $errors['price'] = 'Harga valid harus diisi.';

        $filename = '';
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['image']['tmp_name'];
            $size = $_FILES['image']['size'];
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp'];
            
            if (!in_array($ext, $allowed)) {
                $errors['image'] = 'Format gambar tidak diizinkan. Gunakan JPG, PNG, atau WEBP.';
            } elseif ($size > 5 * 1024 * 1024) {
                $errors['image'] = 'Ukuran gambar maksimal 5MB.';
            } else {
                $mime = mime_content_type($tmp);
                if (strpos($mime, 'image/') !== 0) {
                    $errors['image'] = 'File harus berupa gambar.';
                } else {
                    $uploadDir = __DIR__ . '/../../uploads/vehicles/';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    $filename = uniqid('veh_') . '.' . $ext;
                    if (!move_uploaded_file($tmp, $uploadDir . $filename)) {
                        $errors['image'] = 'Gagal mengupload gambar.';
                    }
                }
            }
        }

        if (empty($errors)) {
            $sql = "INSERT INTO vehicles (brand_id, name, model, type, `condition`, year, price, mileage, transmission, fuel_type, engine_capacity, color, location, description, specification, features, stock, image, status, created_at) 
                    VALUES (:brand_id, :name, :model, :type, :condition, :year, :price, :mileage, :transmission, :fuel_type, :engine_capacity, :color, :location, :description, :specification, :features, :stock, :image, :status, NOW())";
            $stmt = db()->prepare($sql);
            $stmt->execute([
                'brand_id' => $brand_id,
                'name' => $name,
                'model' => $model,
                'type' => $type,
                'condition' => $condition,
                'year' => $year,
                'price' => $price,
                'mileage' => $mileage,
                'transmission' => $transmission,
                'fuel_type' => $fuel_type,
                'engine_capacity' => $engine_capacity,
                'color' => $color,
                'location' => $location,
                'description' => $description,
                'specification' => $specification,
                'features' => $features,
                'stock' => $stock,
                'image' => $filename,
                'status' => $status,
            ]);
            $vehicleId = db()->lastInsertId();
            
            // If primary image was uploaded, register in vehicle_images with sort_order = 0
            if (!empty($filename)) {
                $stmtImg0 = db()->prepare("INSERT INTO vehicle_images (vehicle_id, image, sort_order) VALUES (?, ?, 0)");
                $stmtImg0->execute([$vehicleId, $filename]);
            }
            
            // Handle multiple gallery photos
            if (isset($_FILES['gallery']) && is_array($_FILES['gallery']['name'])) {
                $galleryCount = count($_FILES['gallery']['name']);
                $uploadDir = __DIR__ . '/../../uploads/vehicles/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $sortOrder = 1;
                for ($i = 0; $i < $galleryCount; $i++) {
                    if ($_FILES['gallery']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmpG = $_FILES['gallery']['tmp_name'][$i];
                        $extG = strtolower(pathinfo($_FILES['gallery']['name'][$i], PATHINFO_EXTENSION));
                        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                        if (in_array($extG, $allowed) && $_FILES['gallery']['size'][$i] <= 5 * 1024 * 1024) {
                            $gFilename = uniqid('veh_') . '.' . $extG;
                            if (move_uploaded_file($tmpG, $uploadDir . $gFilename)) {
                                $stmtG = db()->prepare("INSERT INTO vehicle_images (vehicle_id, image, sort_order) VALUES (?, ?, ?)");
                                $stmtG->execute([$vehicleId, $gFilename, $sortOrder]);
                                $sortOrder++;
                            }
                        }
                    }
                }
            }
            
            log_activity(current_user()['id'], 'create', 'vehicles', $vehicleId, "Membuat kendaraan: $name");
            
            flash('success', 'Kendaraan dan foto galeri berhasil ditambahkan.');
            redirect('/admin/vehicles/index.php');
        } else {
            $_SESSION['old'] = $_POST;
            $errorMsg = is_array($errors) ? implode('<br>', $errors) : 'Terdapat kesalahan pada form.';
            flash('error', $errorMsg);
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 m-0">Tambah Kendaraan</h1>
                <a href="/admin/vehicles/index.php" class="btn btn-secondary">
                    <i class="icon-arrow-left"></i> Kembali
                </a>
            </div>

            <div class="card">
                <div class="card-body">
                    <form method="POST" action="" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Merek *</label>
                                <select name="brand_id" class="form-control" required>
                                    <option value="">Pilih Merek</option>
                                    <?php foreach ($brands as $b): ?>
                                        <option value="<?= $b['id'] ?>" <?= old('brand_id') == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Kendaraan *</label>
                                <input type="text" name="name" class="form-control" value="<?= e(old('name')) ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Model *</label>
                                <input type="text" name="model" class="form-control" value="<?= e(old('model')) ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tipe</label>
                                <select name="type" class="form-control">
                                    <?php $types = ['SUV','MPV','Sedan','Hatchback','Pickup','LCGC','Crossover','Sport','Van']; ?>
                                    <option value="">Pilih Tipe</option>
                                    <?php foreach ($types as $t): ?>
                                        <option value="<?= $t ?>" <?= old('type') == $t ? 'selected' : '' ?>><?= $t ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kondisi</label>
                                <select name="condition" class="form-control">
                                    <option value="baru" <?= old('condition') == 'baru' ? 'selected' : '' ?>>Baru</option>
                                    <option value="bekas" <?= old('condition') == 'bekas' ? 'selected' : '' ?>>Bekas</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tahun *</label>
                                <input type="number" name="year" class="form-control" value="<?= e(old('year')) ?>" min="1900" max="<?= date('Y') + 1 ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Harga *</label>
                                <input type="number" name="price" class="form-control" value="<?= e(old('price')) ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Jarak Tempuh (km)</label>
                                <input type="number" name="mileage" class="form-control" value="<?= e(old('mileage', '0')) ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Transmisi</label>
                                <select name="transmission" class="form-control">
                                    <option value="Manual" <?= old('transmission') == 'Manual' ? 'selected' : '' ?>>Manual</option>
                                    <option value="Automatic" <?= old('transmission') == 'Automatic' ? 'selected' : '' ?>>Automatic</option>
                                    <option value="CVT" <?= old('transmission') == 'CVT' ? 'selected' : '' ?>>CVT</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bahan Bakar</label>
                                <select name="fuel_type" class="form-control">
                                    <option value="Bensin" <?= old('fuel_type') == 'Bensin' ? 'selected' : '' ?>>Bensin</option>
                                    <option value="Diesel" <?= old('fuel_type') == 'Diesel' ? 'selected' : '' ?>>Diesel</option>
                                    <option value="Hybrid" <?= old('fuel_type') == 'Hybrid' ? 'selected' : '' ?>>Hybrid</option>
                                    <option value="Listrik" <?= old('fuel_type') == 'Listrik' ? 'selected' : '' ?>>Listrik</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kapasitas Mesin (cc)</label>
                                <input type="text" name="engine_capacity" class="form-control" value="<?= e(old('engine_capacity')) ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Warna</label>
                                <input type="text" name="color" class="form-control" value="<?= e(old('color')) ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Lokasi</label>
                                <input type="text" name="location" class="form-control" value="<?= e(old('location')) ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Stok</label>
                                <input type="number" name="stock" class="form-control" value="<?= e(old('stock', '1')) ?>" min="0">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-control">
                                    <option value="tersedia" <?= old('status') == 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                                    <option value="terjual" <?= old('status') == 'terjual' ? 'selected' : '' ?>>Terjual</option>
                                    <option value="dipesan" <?= old('status') == 'dipesan' ? 'selected' : '' ?>>Dipesan</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Gambar Utama (Cover)</label>
                                <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted">Maks 5MB. Format: JPG, PNG, WEBP.</small>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Foto Galeri Tambahan (Multiple)</label>
                                <input type="file" name="gallery[]" multiple class="form-control" accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted">Pilih satu atau beberapa foto untuk carousel/slider detail mobil.</small>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Deskripsi</label>
                                <textarea name="description" class="form-control" rows="4"><?= e(old('description')) ?></textarea>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Spesifikasi</label>
                                <textarea name="specification" class="form-control" rows="4"><?= e(old('specification')) ?></textarea>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Fitur</label>
                                <textarea name="features" class="form-control" rows="4"><?= e(old('features')) ?></textarea>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary">Simpan Kendaraan</button>
                            <a href="/admin/vehicles/index.php" class="btn btn-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
unset($_SESSION['old']);
require_once __DIR__ . '/../../includes/footer.php'; 
?>
