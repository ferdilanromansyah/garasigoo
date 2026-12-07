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

$stmt = db()->query("SELECT * FROM credit_packages ORDER BY id DESC");
$credits = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h1 style="margin: 0; font-size: 24px; color: var(--secondary);">Data Paket Kredit</h1>
                <a href="/admin/credits/create.php" class="btn btn-primary">Tambah Paket Kredit</a>
            </div>
            
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama Paket</th>
                                    <th>Kondisi Kendaraan</th>
                                    <th>Tenor (Bulan)</th>
                                    <th>Suku Bunga (%/thn)</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($credits as $c): ?>
                                <tr>
                                    <td><?= e($c['id']) ?></td>
                                    <td><?= e($c['name']) ?></td>
                                    <td><?= e(ucfirst($c['vehicle_condition'])) ?></td>
                                    <td><?= e($c['tenor']) ?> Bulan</td>
                                    <td><?= e(number_format($c['interest_rate'], 2)) ?>%</td>
                                    <td>
                                        <span class="badge badge-<?= $c['status'] === 'active' ? 'success' : 'secondary' ?>">
                                            <?= e(ucfirst($c['status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="/admin/credits/edit.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-info" style="color:white; text-decoration:none;">Edit</a>
                                        <form action="/admin/credits/delete.php" method="POST" style="display:inline;" data-confirm="Apakah Anda yakin ingin menghapus paket kredit ini?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($credits)): ?>
                                <tr>
                                    <td colspan="7" class="text-center empty-state">Tidak ada data paket kredit.</td>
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
