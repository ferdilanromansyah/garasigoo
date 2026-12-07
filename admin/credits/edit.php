<?php
require_once __DIR__ . '/../../bootstrap.php';
require_login();
require_role('admin');

$id = $_GET['id'] ?? 0;
$stmt = db()->prepare("SELECT * FROM credit_packages WHERE id = ?");
$stmt->execute([$id]);
$credit = $stmt->fetch();

if (!$credit) {
    flash('error', 'Paket kredit tidak ditemukan.');
    redirect('/admin/credits/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $name = trim($_POST['name'] ?? '');
    $vehicle_condition = $_POST['vehicle_condition'] ?? 'semua';
    $tenor = $_POST['tenor'] ?? '';
    $interest_rate = $_POST['interest_rate'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'active';

    $errors = [];
    if (!$name) $errors[] = "Nama paket wajib diisi.";
    if (!is_numeric($tenor) || $tenor <= 0) $errors[] = "Tenor harus berupa angka positif.";
    if (!is_numeric($interest_rate) || $interest_rate < 0) $errors[] = "Suku bunga tidak valid.";
    if (!in_array($vehicle_condition, ['baru', 'bekas', 'semua'])) $errors[] = "Kondisi kendaraan tidak valid.";

    if (empty($errors)) {
        $stmt = db()->prepare("UPDATE credit_packages SET name=?, vehicle_condition=?, tenor=?, interest_rate=?, description=?, status=? WHERE id=?");
        $stmt->execute([$name, $vehicle_condition, $tenor, $interest_rate, $description, $status, $id]);
        
        log_activity(current_user()['id'], 'update', 'credit_packages', $id, "Mengupdate paket kredit: $name");
        
        flash('success', 'Paket kredit berhasil diupdate.');
        redirect('/admin/credits/index.php');
    }
}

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

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <div style="margin-bottom: 20px;">
                <h1 style="margin: 0; font-size: 24px; color: var(--secondary);">Edit Paket Kredit</h1>
                <a href="/admin/credits/index.php" style="color: var(--primary); text-decoration: none;">&larr; Kembali</a>
            </div>
            
            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul style="margin:0; padding-left:20px;">
                        <?php foreach($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <div class="card">
                <div class="card-body">
                    <form method="POST" action="">
                        <?= csrf_field() ?>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="name">Nama Paket</label>
                            <input type="text" class="form-control" id="name" name="name" value="<?= e(old('name', $_POST['name'] ?? $credit['name'])) ?>" required>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="vehicle_condition">Kondisi Kendaraan</label>
                            <select class="form-control" id="vehicle_condition" name="vehicle_condition">
                                <option value="baru" <?= (old('vehicle_condition', $_POST['vehicle_condition'] ?? $credit['vehicle_condition']) == 'baru') ? 'selected' : '' ?>>Baru</option>
                                <option value="bekas" <?= (old('vehicle_condition', $_POST['vehicle_condition'] ?? $credit['vehicle_condition']) == 'bekas') ? 'selected' : '' ?>>Bekas</option>
                                <option value="semua" <?= (old('vehicle_condition', $_POST['vehicle_condition'] ?? $credit['vehicle_condition']) == 'semua') ? 'selected' : '' ?>>Semua</option>
                            </select>
                        </div>
                        
                        <div style="display: flex; gap: 15px; margin-bottom:15px;">
                            <div class="form-group" style="flex:1;">
                                <label class="form-label" for="tenor">Tenor (Bulan)</label>
                                <input type="number" class="form-control" id="tenor" name="tenor" value="<?= e(old('tenor', $_POST['tenor'] ?? $credit['tenor'])) ?>" required>
                            </div>
                            <div class="form-group" style="flex:1;">
                                <label class="form-label" for="interest_rate">Suku Bunga (% per tahun)</label>
                                <input type="number" step="0.01" class="form-control" id="interest_rate" name="interest_rate" value="<?= e(old('interest_rate', $_POST['interest_rate'] ?? $credit['interest_rate'])) ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="description">Deskripsi</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= e(old('description', $_POST['description'] ?? $credit['description'])) ?></textarea>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:20px;">
                            <label class="form-label" for="status">Status</label>
                            <select class="form-control" id="status" name="status">
                                <option value="active" <?= (old('status', $_POST['status'] ?? $credit['status']) == 'active') ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= (old('status', $_POST['status'] ?? $credit['status']) == 'inactive') ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">Update</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
