<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$id = $_GET['id'] ?? null;
if (!$id) {
    flash('error', 'ID tidak valid.');
    redirect('/admin/vehicles/index.php');
}

$stmt = db()->prepare("SELECT * FROM vehicles WHERE id = :id");
$stmt->execute(['id' => $id]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    flash('error', 'Kendaraan tidak ditemukan.');
    redirect('/admin/vehicles/index.php');
}

$pageTitle = 'Edit Kendaraan';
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

$brands = db()->query("SELECT id, name FROM brands ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

$stmtGal = db()->prepare("SELECT * FROM vehicle_images WHERE vehicle_id = ? ORDER BY sort_order ASC, id ASC");
$stmtGal->execute([$id]);
$currentGallery = $stmtGal->fetchAll(PDO::FETCH_ASSOC);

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

        $filename = $vehicle['image'];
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
                    if (move_uploaded_file($tmp, $uploadDir . $filename)) {
                        // Delete old image if exists
                        if ($vehicle['image'] && file_exists($uploadDir . $vehicle['image'])) {
                            unlink($uploadDir . $vehicle['image']);
                        }
                    } else {
                        $errors['image'] = 'Gagal mengupload gambar.';
                    }
                }
            }
        }

        // Handle individual gallery image deletion
        if (isset($_POST['delete_gallery_id'])) {
            $delId = (int)$_POST['delete_gallery_id'];
            $stmtG = db()->prepare("SELECT * FROM vehicle_images WHERE id = ? AND vehicle_id = ?");
            $stmtG->execute([$delId, $id]);
            $gRow = $stmtG->fetch(PDO::FETCH_ASSOC);
            if ($gRow) {
                $imgPath = __DIR__ . '/../../uploads/vehicles/' . $gRow['image'];
                if (file_exists($imgPath) && $gRow['image'] !== $vehicle['image']) {
                    @unlink($imgPath);
                }
                db()->prepare("DELETE FROM vehicle_images WHERE id = ?")->execute([$delId]);
                flash('success', 'Foto galeri berhasil dihapus.');
                redirect('/admin/vehicles/edit.php?id=' . $id);
            }
        }

        if (empty($errors)) {
            $sql = "UPDATE vehicles SET 
                    brand_id = :brand_id, name = :name, model = :model, type = :type, `condition` = :condition, 
                    year = :year, price = :price, mileage = :mileage, transmission = :transmission, 
                    fuel_type = :fuel_type, engine_capacity = :engine_capacity, color = :color, 
                    location = :location, description = :description, specification = :specification, 
                    features = :features, stock = :stock, image = :image, status = :status 
                    WHERE id = :id";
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
                'id' => $id
            ]);

            // If primary image was updated, update sort_order 0 in vehicle_images
            if ($filename !== $vehicle['image'] && !empty($filename)) {
                $stmtCheck = db()->prepare("SELECT id FROM vehicle_images WHERE vehicle_id = ? AND sort_order = 0");
                $stmtCheck->execute([$id]);
                if ($stmtCheck->fetch()) {
                    db()->prepare("UPDATE vehicle_images SET image = ? WHERE vehicle_id = ? AND sort_order = 0")->execute([$filename, $id]);
                } else {
                    db()->prepare("INSERT INTO vehicle_images (vehicle_id, image, sort_order) VALUES (?, ?, 0)")->execute([$id, $filename]);
                }
            }

            // Handle additional gallery photos upload
            if (isset($_FILES['gallery']) && is_array($_FILES['gallery']['name'])) {
                $galleryCount = count($_FILES['gallery']['name']);
                $uploadDir = __DIR__ . '/../../uploads/vehicles/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

                $stmtMax = db()->prepare("SELECT MAX(sort_order) FROM vehicle_images WHERE vehicle_id = ?");
                $stmtMax->execute([$id]);
                $maxSort = (int)$stmtMax->fetchColumn();
                $sortOrder = $maxSort + 1;

                for ($i = 0; $i < $galleryCount; $i++) {
                    if ($_FILES['gallery']['error'][$i] === UPLOAD_ERR_OK) {
                        $tmpG = $_FILES['gallery']['tmp_name'][$i];
                        $extG = strtolower(pathinfo($_FILES['gallery']['name'][$i], PATHINFO_EXTENSION));
                        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
                        if (in_array($extG, $allowed) && $_FILES['gallery']['size'][$i] <= 5 * 1024 * 1024) {
                            $gFilename = uniqid('veh_') . '.' . $extG;
                            if (move_uploaded_file($tmpG, $uploadDir . $gFilename)) {
                                $stmtG = db()->prepare("INSERT INTO vehicle_images (vehicle_id, image, sort_order) VALUES (?, ?, ?)");
                                $stmtG->execute([$id, $gFilename, $sortOrder]);
                                $sortOrder++;
                            }
                        }
                    }
                }
            }
            
            log_activity(current_user()['id'], 'update', 'vehicles', $id, "Mengupdate kendaraan: $name");
            
            flash('success', 'Kendaraan dan foto galeri berhasil diupdate.');
            redirect('/admin/vehicles/index.php');
        } else {
            $_SESSION['old'] = $_POST;
            $errorMsg = is_array($errors) ? implode('<br>', $errors) : 'Terdapat kesalahan pada form.';
            flash('error', $errorMsg);
        }
    }
}

// Fallback to existing data if no old data
$old = $_SESSION['old'] ?? $vehicle;

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 m-0">Edit Kendaraan</h1>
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
                                        <option value="<?= $b['id'] ?>" <?= $old['brand_id'] == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nama Kendaraan *</label>
                                <input type="text" name="name" class="form-control" value="<?= e($old['name']) ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Model *</label>
                                <input type="text" name="model" class="form-control" value="<?= e($old['model']) ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tipe</label>
                                <select name="type" class="form-control">
                                    <?php $types = ['SUV','MPV','Sedan','Hatchback','Pickup','LCGC','Crossover','Sport','Van']; ?>
                                    <option value="">Pilih Tipe</option>
                                    <?php foreach ($types as $t): ?>
                                        <option value="<?= $t ?>" <?= $old['type'] == $t ? 'selected' : '' ?>><?= $t ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kondisi</label>
                                <select name="condition" class="form-control">
                                    <option value="baru" <?= $old['condition'] == 'baru' ? 'selected' : '' ?>>Baru</option>
                                    <option value="bekas" <?= $old['condition'] == 'bekas' ? 'selected' : '' ?>>Bekas</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tahun *</label>
                                <input type="number" name="year" class="form-control" value="<?= e($old['year']) ?>" min="1900" max="<?= date('Y') + 1 ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Harga *</label>
                                <input type="number" name="price" class="form-control" value="<?= e($old['price']) ?>" required>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Jarak Tempuh (km)</label>
                                <input type="number" name="mileage" class="form-control" value="<?= e($old['mileage'] ?? '0') ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Transmisi</label>
                                <select name="transmission" class="form-control">
                                    <option value="Manual" <?= $old['transmission'] == 'Manual' ? 'selected' : '' ?>>Manual</option>
                                    <option value="Automatic" <?= $old['transmission'] == 'Automatic' ? 'selected' : '' ?>>Automatic</option>
                                    <option value="CVT" <?= $old['transmission'] == 'CVT' ? 'selected' : '' ?>>CVT</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Bahan Bakar</label>
                                <select name="fuel_type" class="form-control">
                                    <option value="Bensin" <?= $old['fuel_type'] == 'Bensin' ? 'selected' : '' ?>>Bensin</option>
                                    <option value="Diesel" <?= $old['fuel_type'] == 'Diesel' ? 'selected' : '' ?>>Diesel</option>
                                    <option value="Hybrid" <?= $old['fuel_type'] == 'Hybrid' ? 'selected' : '' ?>>Hybrid</option>
                                    <option value="Listrik" <?= $old['fuel_type'] == 'Listrik' ? 'selected' : '' ?>>Listrik</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Kapasitas Mesin (cc)</label>
                                <input type="text" name="engine_capacity" class="form-control" value="<?= e($old['engine_capacity']) ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Warna</label>
                                <input type="text" name="color" class="form-control" value="<?= e($old['color']) ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Lokasi</label>
                                <input type="text" name="location" class="form-control" value="<?= e($old['location']) ?>">
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Stok</label>
                                <input type="number" name="stock" class="form-control" value="<?= e($old['stock']) ?>" min="0">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Status</label>
                                <select name="status" class="form-control">
                                    <option value="tersedia" <?= $old['status'] == 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                                    <option value="terjual" <?= $old['status'] == 'terjual' ? 'selected' : '' ?>>Terjual</option>
                                    <option value="dipesan" <?= $old['status'] == 'dipesan' ? 'selected' : '' ?>>Dipesan</option>
                                </select>
                            </div>
                            
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Gambar Utama (Cover)</label>
                                <?php if ($vehicle['image'] && file_exists(__DIR__ . '/../../uploads/vehicles/' . $vehicle['image'])): ?>
                                    <div class="mb-2" style="display:flex;align-items:center;gap:10px;">
                                        <img src="/uploads/vehicles/<?= e($vehicle['image']) ?>" alt="Cover" style="height:60px;width:90px;object-fit:cover;border-radius:6px;border:1px solid #cbd5e1;">
                                        <span class="badge badge-info">Cover Saat Ini</span>
                                    </div>
                                <?php endif; ?>
                                <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted">Biarkan kosong jika tidak ingin mengubah cover. Maks 5MB.</small>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Tambah Foto Galeri Baru (Multiple)</label>
                                <input type="file" name="gallery[]" multiple class="form-control" accept="image/jpeg,image/png,image/webp">
                                <small class="text-muted">Pilih beberapa foto baru untuk ditambahkan ke carousel mobil ini.</small>
                            </div>

                            <?php if (!empty($currentGallery)): ?>
                            <div class="col-12 mb-3">
                                <label class="form-label">Foto Galeri Saat Ini (<?= count($currentGallery) ?> Foto)</label>
                                <div style="display:flex;flex-wrap:wrap;gap:12px;padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
                                    <?php foreach ($currentGallery as $gItem): ?>
                                    <div style="position:relative;width:120px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;overflow:hidden;text-align:center;">
                                        <?php if (file_exists(__DIR__ . '/../../uploads/vehicles/' . $gItem['image'])): ?>
                                            <img src="/uploads/vehicles/<?= e($gItem['image']) ?>" alt="Gallery" style="width:100%;height:80px;object-fit:cover;display:block;">
                                        <?php else: ?>
                                            <div style="width:100%;height:80px;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-size:10px;color:#64748b;">Hilang</div>
                                        <?php endif; ?>
                                        <div style="padding:6px;font-size:11px;background:#f1f5f9;display:flex;justify-content:space-between;align-items:center;">
                                            <span>#<?= $gItem['sort_order'] ?></span>
                                            <button type="submit" name="delete_gallery_id" value="<?= $gItem['id'] ?>" class="btn btn-sm btn-danger" style="padding:2px 6px;font-size:10px;" onclick="return confirm('Hapus foto ini dari galeri?')">Hapus</button>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Deskripsi</label>
                                <textarea name="description" class="form-control" rows="4"><?= e($old['description']) ?></textarea>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Spesifikasi</label>
                                <textarea name="specification" class="form-control" rows="4"><?= e($old['specification']) ?></textarea>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">Fitur</label>
                                <textarea name="features" class="form-control" rows="4"><?= e($old['features']) ?></textarea>
                            </div>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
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
