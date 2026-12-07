<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$sales_id = current_user()['id'];

$stmt = db()->prepare("SELECT ti.*, u.name as customer_name FROM trade_ins ti JOIN users u ON ti.user_id = u.id WHERE ti.sales_id = ? ORDER BY ti.created_at DESC");
$stmt->execute([$sales_id]);
$trade_ins = $stmt->fetchAll();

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
$pageTitle = 'Daftar Trade In';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <h2>Daftar Trade In</h2>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>
        
        <div class="card">
            <div class="card-body">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Kendaraan</th>
                            <th>Tahun</th>
                            <th>Estimasi Harga</th>
                            <th>Status</th>
                            <th>Tanggal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($trade_ins as $ti): ?>
                        <tr>
                            <td><?= e($ti['customer_name']) ?></td>
                            <td><?= e($ti['brand'] . ' ' . $ti['vehicle_name'] . ($ti['model'] ? ' (' . $ti['model'] . ')' : '')) ?></td>
                            <td><?= e($ti['year']) ?></td>
                            <td><?= format_rupiah($ti['estimated_price'] ?? 0) ?></td>
                            <td><span class="badge badge-info"><?= e($ti['status']) ?></span></td>
                            <td><?= e(date('d M Y', strtotime($ti['created_at']))) ?></td>
                            <td><a href="/sales/trade-in-detail.php?id=<?= e($ti['id']) ?>" class="btn btn-sm btn-primary">Detail</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
