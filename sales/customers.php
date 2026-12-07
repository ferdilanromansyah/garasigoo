<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$sidebarTitle = 'Sales Panel';
$sidebarMenu = [
    ['url' => '/sales/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/sales/customers.php', 'label' => 'Customer', 'icon' => 'users'],
    ['url' => '/sales/purchases.php', 'label' => 'Pengajuan', 'icon' => 'cart'],
    ['url' => '/sales/simulations.php', 'label' => 'Simulasi Kredit', 'icon' => 'percent'],
    ['url' => '/sales/follow-ups.php', 'label' => 'Follow Up', 'icon' => 'phone'],
    ['url' => '/sales/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/sales/transactions.php', 'label' => 'Transaksi', 'icon' => 'receipt'],
];

$sales_id = current_user()['id'];
$search = $_GET['search'] ?? '';

$sql = "
    SELECT u.id, u.name, u.email, u.phone, 
           (COUNT(DISTINCT pr.id) + COUNT(DISTINCT ti.id)) as total_pengajuan,
           GREATEST(COALESCE(MAX(pr.created_at), '1970-01-01'), COALESCE(MAX(ti.created_at), '1970-01-01')) as last_activity
    FROM users u
    LEFT JOIN purchase_requests pr ON u.id = pr.user_id AND pr.sales_id = :sales_id_pr
    LEFT JOIN trade_ins ti ON u.id = ti.user_id AND ti.sales_id = :sales_id_ti
    WHERE (pr.id IS NOT NULL OR ti.id IS NOT NULL)
";

$params = [
    ':sales_id_pr' => $sales_id,
    ':sales_id_ti' => $sales_id,
];

if ($search) {
    $sql .= " AND (u.name LIKE :search_name OR u.email LIKE :search_email)";
    $params[':search_name'] = "%{$search}%";
    $params[':search_email'] = "%{$search}%";
}

$sql .= " GROUP BY u.id, u.name, u.email, u.phone ORDER BY last_activity DESC";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$pageTitle = 'Customer List';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2>Daftar Customer</h2>
                <form action="" method="GET" class="d-flex">
                    <input type="text" name="search" class="form-control" placeholder="Cari nama/email..." value="<?= e($search) ?>">
                    <button type="submit" class="btn btn-primary ml-2">Cari</button>
                </form>
            </div>
            <div class="card-body">
                <?php require_once __DIR__ . '/../includes/alerts.php'; ?>
                
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Total Pengajuan</th>
                                <th>Last Activity</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($customers)): ?>
                            <tr>
                                <td colspan="6" class="text-center empty-state">Tidak ada customer ditemukan.</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($customers as $c): ?>
                            <tr>
                                <td><?= e($c['name']) ?></td>
                                <td><?= e($c['email']) ?></td>
                                <td><?= e($c['phone']) ?></td>
                                <td><?= e($c['total_pengajuan']) ?></td>
                                <td><?= e(date('d M Y H:i', strtotime($c['last_activity'] ?? 'now'))) ?></td>
                                <td>
                                    <a href="/sales/customer-detail.php?id=<?= e($c['id']) ?>" class="btn btn-sm btn-info">Detail</a>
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
