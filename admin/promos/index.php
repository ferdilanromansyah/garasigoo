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

$stmt = db()->query("
    SELECT p.*, v.name as vehicle_name 
    FROM promos p 
    LEFT JOIN vehicles v ON p.vehicle_id = v.id 
    ORDER BY p.id DESC
");
$promos = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h1 style="margin: 0; font-size: 24px; color: var(--secondary);">Data Promo</h1>
                <a href="/admin/promos/create.php" class="btn btn-primary">Tambah Promo</a>
            </div>
            
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nama Promo</th>
                                    <th>Kendaraan</th>
                                    <th>Diskon</th>
                                    <th>Periode</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($promos as $p): ?>
                                <tr>
                                    <td><?= e($p['id']) ?></td>
                                    <td><?= e($p['name']) ?></td>
                                    <td><?= $p['vehicle_id'] ? e($p['vehicle_name']) : 'Semua Kendaraan' ?></td>
                                    <td><?= format_rupiah($p['discount']) ?></td>
                                    <td><?= date('d M Y', strtotime($p['start_date'])) ?> - <?= date('d M Y', strtotime($p['end_date'])) ?></td>
                                    <td>
                                        <span class="badge badge-<?= $p['status'] === 'active' ? 'success' : 'secondary' ?>">
                                            <?= e(ucfirst($p['status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="/admin/promos/edit.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-info" style="color:white; text-decoration:none;">Edit</a>
                                        <form action="/admin/promos/delete.php" method="POST" style="display:inline;" data-confirm="Hapus promo ini?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(empty($promos)): ?>
                                <tr>
                                    <td colspan="7" class="text-center empty-state">Tidak ada data promo.</td>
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
