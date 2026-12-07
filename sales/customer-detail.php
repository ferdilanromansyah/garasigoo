<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$customer_id = $_GET['id'] ?? 0;
$sales_id = current_user()['id'];

// Verify ownership (either via purchase_requests or trade_ins)
$stmt = db()->prepare("
    SELECT (
        (SELECT COUNT(*) FROM purchase_requests WHERE user_id = ? AND sales_id = ?) +
        (SELECT COUNT(*) FROM trade_ins WHERE user_id = ? AND sales_id = ?)
    ) as total
");
$stmt->execute([$customer_id, $sales_id, $customer_id, $sales_id]);
if ($stmt->fetchColumn() == 0) {
    flash('error', 'Customer tidak ditemukan atau tidak memiliki akses.');
    redirect('/sales/customers.php');
}

$stmt = db()->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$customer_id]);
$customer = $stmt->fetch();

$stmt = db()->prepare("SELECT pr.*, b.name as brand_name, v.name as vehicle_name, v.model FROM purchase_requests pr JOIN vehicles v ON pr.vehicle_id = v.id JOIN brands b ON v.brand_id = b.id WHERE pr.user_id = ? AND pr.sales_id = ? ORDER BY pr.created_at DESC");
$stmt->execute([$customer_id, $sales_id]);
$requests = $stmt->fetchAll();

$stmt = db()->prepare("SELECT ti.* FROM trade_ins ti WHERE ti.user_id = ? AND ti.sales_id = ? ORDER BY ti.created_at DESC");
$stmt->execute([$customer_id, $sales_id]);
$trade_ins = $stmt->fetchAll();

$stmt = db()->prepare("SELECT t.*, b.name as brand_name, v.name as vehicle_name, v.model FROM transactions t LEFT JOIN vehicles v ON t.vehicle_id = v.id LEFT JOIN brands b ON v.brand_id = b.id WHERE t.user_id = ? AND t.sales_id = ? ORDER BY t.created_at DESC");
$stmt->execute([$customer_id, $sales_id]);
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
$pageTitle = 'Customer Detail';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <h2>Detail Customer: <?= e($customer['name']) ?></h2>
        
        <div class="card mb-4">
            <div class="card-body">
                <p><strong>Email:</strong> <?= e($customer['email']) ?></p>
                <p><strong>Phone:</strong> <?= e($customer['phone']) ?></p>
                <p><strong>Bergabung:</strong> <?= e(date('d M Y', strtotime($customer['created_at']))) ?></p>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h3>Riwayat Pengajuan Pembelian</h3>
            </div>
            <div class="card-body">
                <table class="data-table">
                    <thead>
                        <tr><th>Tanggal</th><th>Kendaraan</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($requests as $r): ?>
                        <tr>
                            <td><?= e(date('d M Y', strtotime($r['created_at']))) ?></td>
                            <td><?= e($r['brand_name'] . ' ' . $r['vehicle_name']) ?></td>
                            <td><span class="badge badge-<?= e($r['status'] == 'completed' ? 'success' : 'info') ?>"><?= e($r['status']) ?></span></td>
                            <td><a href="/sales/purchase-detail.php?id=<?= e($r['id']) ?>" class="btn btn-sm btn-primary">Detail</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h3>Riwayat Trade-In</h3>
            </div>
            <div class="card-body">
                <table class="data-table">
                    <thead>
                        <tr><th>Tanggal</th><th>Kendaraan Trade-in</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($trade_ins as $ti): ?>
                        <tr>
                            <td><?= e(date('d M Y', strtotime($ti['created_at']))) ?></td>
                            <td><?= e($ti['brand'] . ' ' . $ti['vehicle_name']) ?></td>
                            <td><span class="badge badge-<?= e($ti['status'] == 'completed' ? 'success' : 'info') ?>"><?= e($ti['status']) ?></span></td>
                            <td><a href="/sales/trade-in-detail.php?id=<?= e($ti['id']) ?>" class="btn btn-sm btn-primary">Detail</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">
                <h3>Riwayat Transaksi</h3>
            </div>
            <div class="card-body">
                <table class="data-table">
                    <thead>
                        <tr><th>Tanggal</th><th>No TRX</th><th>Kendaraan</th><th>Total</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach($transactions as $t): ?>
                        <tr>
                            <td><?= e(date('d M Y', strtotime($t['created_at']))) ?></td>
                            <td><?= e($t['transaction_number']) ?></td>
                            <td><?= e($t['brand_name'] . ' ' . $t['vehicle_name']) ?></td>
                            <td><?= format_rupiah($t['total_price']) ?></td>
                            <td><span class="badge badge-<?= e($t['status'] == 'completed' ? 'success' : 'info') ?>"><?= e($t['status']) ?></span></td>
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
