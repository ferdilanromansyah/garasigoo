<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$sales_id = current_user()['id'];
$status = $_GET['status'] ?? '';

$sql = "SELECT pr.*, u.name as customer_name, b.name as brand_name, v.name as vehicle_name, v.model 
        FROM purchase_requests pr 
        JOIN users u ON pr.user_id = u.id 
        JOIN vehicles v ON pr.vehicle_id = v.id 
        JOIN brands b ON v.brand_id = b.id
        WHERE pr.sales_id = :sales_id";
$params = [':sales_id' => $sales_id];

if ($status) {
    $sql .= " AND pr.status = :status";
    $params[':status'] = $status;
}
$sql .= " ORDER BY pr.created_at DESC";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$purchases = $stmt->fetchAll();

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
$pageTitle = 'Daftar Pengajuan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2>Pengajuan Pembelian</h2>
                <form action="" method="GET">
                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="submitted" <?= $status == 'submitted' ? 'selected' : '' ?>>Submitted</option>
                        <option value="processing" <?= $status == 'processing' ? 'selected' : '' ?>>Processing</option>
                        <option value="follow_up" <?= $status == 'follow_up' ? 'selected' : '' ?>>Follow Up</option>
                        <option value="waiting_payment" <?= $status == 'waiting_payment' ? 'selected' : '' ?>>Waiting Payment</option>
                        <option value="completed" <?= $status == 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="rejected" <?= $status == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                    </select>
                </form>
            </div>
            <div class="card-body">
                <?php require_once __DIR__ . '/../includes/alerts.php'; ?>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Kendaraan</th>
                            <th>DP</th>
                            <th>Status</th>
                            <th>Tanggal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($purchases as $p): ?>
                        <tr>
                            <td><?= e($p['customer_name']) ?></td>
                            <td><?= e($p['brand_name'] . ' ' . $p['vehicle_name']) ?></td>
                            <td><?= format_rupiah($p['dp']) ?></td>
                            <td><span class="badge badge-info"><?= e($p['status']) ?></span></td>
                            <td><?= e(date('d M Y', strtotime($p['created_at']))) ?></td>
                            <td>
                                <a href="/sales/purchase-detail.php?id=<?= e($p['id']) ?>" class="btn btn-sm btn-primary">Detail</a>
                            </td>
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
