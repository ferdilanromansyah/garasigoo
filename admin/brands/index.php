<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pageTitle = 'Kelola Merek';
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

// Fetch brands with vehicle count
$sql = "SELECT b.*, (SELECT COUNT(*) FROM vehicles v WHERE v.brand_id = b.id) as vehicle_count 
        FROM brands b 
        ORDER BY b.name ASC";
$brands = db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 m-0">Kelola Merek</h1>
                <a href="/admin/brands/create.php" class="btn btn-primary">
                    <i class="icon-plus"></i> Tambah Merek
                </a>
            </div>

            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="data-table w-100">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Logo</th>
                                    <th>Nama</th>
                                    <th>Slug</th>
                                    <th>Negara</th>
                                    <th>Status</th>
                                    <th>Jumlah Kendaraan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($brands)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center empty-state">Tidak ada merek ditemukan.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($brands as $b): ?>
                                        <tr>
                                            <td><?= $b['id'] ?></td>
                                            <td>
                                                <?php if ($b['logo']): ?>
                                                    <img src="/uploads/brands/<?= e($b['logo']) ?>" alt="Logo" width="40" style="object-fit:contain;">
                                                <?php else: ?>
                                                    <div class="badge badge-secondary"><?= e(substr($b['name'], 0, 1)) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e($b['name']) ?></td>
                                            <td><?= e($b['slug']) ?></td>
                                            <td><?= e($b['country'] ?? '-') ?></td>
                                            <td>
                                                <span class="badge badge-<?= $b['status'] == 'active' ? 'success' : 'secondary' ?>">
                                                    <?= e(ucfirst($b['status'])) ?>
                                                </span>
                                            </td>
                                            <td><?= $b['vehicle_count'] ?></td>
                                            <td>
                                                <div class="d-flex gap-2">
                                                    <a href="/admin/brands/edit.php?id=<?= $b['id'] ?>" class="btn btn-sm btn-primary">Edit</a>
                                                    <form method="POST" action="/admin/brands/delete.php" data-confirm="Yakin ingin menghapus merek ini? Merek yang dihapus tidak dapat dipulihkan.">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= $b['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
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

