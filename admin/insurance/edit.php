<?php
require_once __DIR__ . '/../../bootstrap.php';
require_login();
require_role('admin');

$id = $_GET['id'] ?? 0;
$stmt = db()->prepare("SELECT * FROM insurance_products WHERE id = ?");
$stmt->execute([$id]);
$insurance = $stmt->fetch();

if (!$insurance) {
    flash('error', 'Produk asuransi tidak ditemukan.');
    redirect('/admin/insurance/index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['type'] ?? 'All Risk';
    $price = $_POST['price'] ?? '';
    $description = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'active';

    $errors = [];
    if (!$name) $errors[] = "Nama produk wajib diisi.";
    if (!is_numeric($price) || $price < 0) $errors[] = "Harga/Premi tidak valid.";
    if (!in_array($type, ['All Risk', 'TLO', 'Kombinasi'])) $errors[] = "Tipe asuransi tidak valid.";

    if (empty($errors)) {
        $stmt = db()->prepare("UPDATE insurance_products SET name=?, type=?, price=?, description=?, status=? WHERE id=?");
        $stmt->execute([$name, $type, $price, $description, $status, $id]);
        
        log_activity(current_user()['id'], 'update', 'insurance_products', $id, "Mengupdate asuransi: $name");
        
        flash('success', 'Produk asuransi berhasil diupdate.');
        redirect('/admin/insurance/index.php');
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
                <h1 style="margin: 0; font-size: 24px; color: var(--secondary);">Edit Produk Asuransi</h1>
                <a href="/admin/insurance/index.php" style="color: var(--primary); text-decoration: none;">&larr; Kembali</a>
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
                            <label class="form-label" for="name">Nama Produk</label>
                            <input type="text" class="form-control" id="name" name="name" value="<?= e(old('name', $_POST['name'] ?? $insurance['name'])) ?>" required>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="type">Tipe Asuransi</label>
                            <select class="form-control" id="type" name="type">
                                <option value="All Risk" <?= (old('type', $_POST['type'] ?? $insurance['type']) == 'All Risk') ? 'selected' : '' ?>>All Risk</option>
                                <option value="TLO" <?= (old('type', $_POST['type'] ?? $insurance['type']) == 'TLO') ? 'selected' : '' ?>>TLO</option>
                                <option value="Kombinasi" <?= (old('type', $_POST['type'] ?? $insurance['type']) == 'Kombinasi') ? 'selected' : '' ?>>Kombinasi</option>
                            </select>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="price">Premi per Tahun (Rp)</label>
                            <input type="number" class="form-control" id="price" name="price" value="<?= e(old('price', $_POST['price'] ?? $insurance['price'])) ?>" required>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:15px;">
                            <label class="form-label" for="description">Deskripsi</label>
                            <textarea class="form-control" id="description" name="description" rows="3"><?= e(old('description', $_POST['description'] ?? $insurance['description'])) ?></textarea>
                        </div>
                        
                        <div class="form-group" style="margin-bottom:20px;">
                            <label class="form-label" for="status">Status</label>
                            <select class="form-control" id="status" name="status">
                                <option value="active" <?= (old('status', $_POST['status'] ?? $insurance['status']) == 'active') ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= (old('status', $_POST['status'] ?? $insurance['status']) == 'inactive') ? 'selected' : '' ?>>Inactive</option>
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
