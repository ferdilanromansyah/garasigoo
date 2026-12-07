<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pageTitle = 'Manajemen Sales';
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

// Metrics
$stmt = db()->query("SELECT COUNT(*) FROM users WHERE role = 'sales'");
$totalSales = $stmt->fetchColumn();

$stmt = db()->query("SELECT COUNT(*) FROM users WHERE role = 'sales' AND status = 'active'");
$activeSales = $stmt->fetchColumn();

// If transactions table exists with sales_id
$totalTransactions = 0;
try {
    $stmt = db()->query("SELECT COUNT(*) FROM transactions t JOIN users u ON t.sales_id = u.id WHERE u.role = 'sales'");
    $totalTransactions = $stmt->fetchColumn();
} catch (PDOException $e) {}

$query = "SELECT u.*, 
    (SELECT COUNT(*) FROM purchase_requests pr WHERE pr.sales_id = u.id) as total_requests,
    (SELECT COUNT(*) FROM transactions t WHERE t.sales_id = u.id AND t.status = 'completed') as total_completed
    FROM users u WHERE u.role = 'sales' ORDER BY u.created_at DESC";

try {
    $stmt = db()->query($query);
    $salesUsers = $stmt->fetchAll();
} catch (PDOException $e) {
    // fallback if no tables yet
    $stmt = db()->query("SELECT * FROM users WHERE role = 'sales' ORDER BY created_at DESC");
    $salesUsers = $stmt->fetchAll();
    foreach($salesUsers as &$su) {
        $su['total_requests'] = 0;
        $su['total_completed'] = 0;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><?= e($pageTitle) ?></h2>
                <a href="/admin/sales/create.php" class="btn btn-primary">Tambah Staf Sales</a>
            </div>

            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>

            <div class="stats-grid mb-4">
                <div class="stat-card">
                    <div class="stat-icon"><i class="icon-briefcase"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Total Sales</div>
                        <div class="stat-number"><?= e($totalSales) ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="icon-check"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Sales Aktif</div>
                        <div class="stat-number"><?= e($activeSales) ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="icon-chart"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Total Transaksi (Semua Sales)</div>
                        <div class="stat-number"><?= e($totalTransactions) ?></div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Status</th>
                                    <th>Total Pengajuan</th>
                                    <th>Transaksi Selesai</th>
                                    <th>Tanggal Bergabung</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($salesUsers) > 0): ?>
                                    <?php foreach ($salesUsers as $s): ?>
                                        <tr>
                                            <td><?= e($s['id']) ?></td>
                                            <td><?= e($s['name']) ?></td>
                                            <td><?= e($s['email']) ?></td>
                                            <td><?= e($s['phone']) ?></td>
                                            <td>
                                                <?php if ($s['status'] === 'active'): ?>
                                                    <span class="badge badge-success">Active</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e($s['total_requests'] ?? 0) ?></td>
                                            <td><?= e($s['total_completed'] ?? 0) ?></td>
                                            <td><?= e(date('d M Y', strtotime($s['created_at']))) ?></td>
                                            <td>
                                                <a href="/admin/sales/edit.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
                                                <form action="/admin/sales/delete.php" method="POST" class="d-inline" data-confirm="Apakah Anda yakin ingin menghapus akun sales ini?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="9" class="text-center">Tidak ada staf sales ditemukan.</td>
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
