<?php
require_once __DIR__ . '/../../bootstrap.php';
require_login();
require_role('admin');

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

$stmt = db()->query("SELECT * FROM insurance_products ORDER BY id DESC");
$insurances = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h1 style="margin: 0; font-size: 24px; color: var(--secondary);">Data Produk Asuransi</h1>
                <a href="/admin/insurance/create.php" class="btn btn-primary">Tambah Produk Asuransi</a>
            </div>
            
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama Produk</th>
                                    <th>Tipe</th>
                                    <th>Premi per Tahun</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($insurances as $i): ?>
                                <tr>
                                    <td><?= e($i['id']) ?></td>
                                    <td><?= e($i['name']) ?></td>
                                    <td><?= e($i['type']) ?></td>
                                    <td><?= format_rupiah($i['price']) ?></td>
                                    <td>
                                        <span class="badge badge-<?= $i['status'] === 'active' ? 'success' : 'secondary' ?>">
                                            <?= e(ucfirst($i['status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="/admin/insurance/edit.php?id=<?= $i['id'] ?>" class="btn btn-sm btn-info" style="color:white; text-decoration:none;">Edit</a>
                                        <form action="/admin/insurance/delete.php" method="POST" style="display:inline;" data-confirm="Apakah Anda yakin ingin menghapus produk asuransi ini?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= $i['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($insurances)): ?>
                                <tr>
                                    <td colspan="6" class="text-center empty-state">Tidak ada data produk asuransi.</td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
