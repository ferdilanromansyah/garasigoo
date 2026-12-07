<?php
require_once __DIR__ . '/../../bootstrap.php';
require_login();
require_role('admin');

$id = $_GET['id'] ?? 0;
$stmt = db()->prepare("SELECT * FROM promos WHERE id = ?");
$stmt->execute([$id]);
$promo = $stmt->fetch();

if (!$promo) {
    flash('error', 'Promo tidak ditemukan.');
    redirect('/admin/promos/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $name = trim($_POST['name'] ?? '');
    $vehicle_id = $_POST['vehicle_id'] !== '' ? $_POST['vehicle_id'] : null;
    $discount = $_POST['discount'] ?? 0;
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'active';

    $errors = [];
    if (!$name) $errors[] = "Nama promo wajib diisi.";
    if (!is_numeric($discount) || $discount < 0) $errors[] = "Diskon tidak valid.";
    if (!$start_date || !$end_date) $errors[] = "Periode tanggal wajib diisi.";
    elseif (strtotime($end_date) < strtotime($start_date)) $errors[] = "Tanggal akhir harus lebih besar atau sama dengan tanggal mulai.";

    if (empty($errors)) {
        $stmt = db()->prepare("UPDATE promos SET name=?, vehicle_id=?, discount=?, start_date=?, end_date=?, description=?, status=? WHERE id=?");
        $stmt->execute([$name, $vehicle_id, $discount, $start_date, $end_date, $description, $status, $id]);
        
        log_activity(current_user()['id'], 'update', 'promos', $id, "Mengupdate promo: $name");
        
        flash('success', 'Promo berhasil diupdate.');
        redirect('/admin/promos/index.php');
    }
}

$vehicles = db()->query("SELECT id, name FROM vehicles ORDER BY name ASC")->fetchAll();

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
                <h1 style="margin: 0; font-size: 24px; color: var(--secondary);">Edit Promo</h1>
                <a href="/admin/promos/index.php" style="color: var(--primary); text-decoration: none;">&larr; Kembali</a>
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
                            <label class="form-label" for="name">Nama Promo</label>
                            <input type="text" class="form-control" id="name" name="name" value="<?= e(old('name', $_POST['name'] ?? $promo['name'])) ?>" required>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="vehicle_id">Kendaraan</label>
                            <select class="form-control" id="vehicle_id" name="vehicle_id">
                                <option value="">Semua Kendaraan</option>
                                <?php foreach($vehicles as $v): ?>
                                <option value="<?= $v['id'] ?>" <?= (old('vehicle_id', $_POST['vehicle_id'] ?? $promo['vehicle_id']) == $v['id']) ? 'selected' : '' ?>><?= e($v['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="discount">Diskon (Rp)</label>
                            <input type="number" class="form-control" id="discount" name="discount" value="<?= e(old('discount', $_POST['discount'] ?? $promo['discount'])) ?>" required>
                        </div>
                        
                        <div style="display: flex; gap: 15px; margin-bottom:15px;">
                            <div class="form-group" style="flex:1;">
                                <label class="form-label" for="start_date">Tanggal Mulai</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" value="<?= e(old('start_date', $_POST['start_date'] ?? $promo['start_date'])) ?>" required>
                            </div>
                            <div class="form-group" style="flex:1;">
                                <label class="form-label" for="end_date">Tanggal Akhir</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" value="<?= e(old('end_date', $_POST['end_date'] ?? $promo['end_date'])) ?>" required>
                            </div>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="description">Deskripsi</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= e(old('description', $_POST['description'] ?? $promo['description'])) ?></textarea>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:20px;">
                            <label class="form-label" for="status">Status</label>
                            <select class="form-control" id="status" name="status">
                                <option value="active" <?= (old('status', $_POST['status'] ?? $promo['status']) == 'active') ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= (old('status', $_POST['status'] ?? $promo['status']) == 'inactive') ? 'selected' : '' ?>>Inactive</option>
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
