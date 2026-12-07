<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$sales_id = current_user()['id'];

$stmt = db()->prepare("SELECT t.*, u.name as customer_name, b.name as brand_name, v.name as vehicle_name, v.model 
                       FROM transactions t 
                       JOIN users u ON t.user_id = u.id 
                       JOIN vehicles v ON t.vehicle_id = v.id 
                       JOIN brands b ON v.brand_id = b.id 
                       WHERE t.sales_id = ? 
                       ORDER BY t.created_at DESC");
$stmt->execute([$sales_id]);
$transactions = $stmt->fetchAll();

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
$pageTitle = 'Daftar Transaksi';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <h2>Daftar Transaksi</h2>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>
        
        <div class="card">
            <div class="card-body">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>No Transaksi</th>
                            <th>Customer</th>
                            <th>Kendaraan</th>
                            <th>Total</th>
                            <th>Metode</th>
                            <th>Status</th>
                            <th>Tanggal</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($transactions as $t): ?>
                        <tr>
                            <td><?= e($t['transaction_number']) ?></td>
                            <td><?= e($t['customer_name']) ?></td>
                            <td><?= e($t['brand_name'] . ' ' . $t['vehicle_name']) ?></td>
                            <td><?= format_rupiah($t['total_price']) ?></td>
                            <td><?= e($t['payment_method']) ?></td>
                            <td><span class="badge badge-success"><?= e($t['status']) ?></span></td>
                            <td><?= e(date('d M Y', strtotime($t['created_at']))) ?></td>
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
