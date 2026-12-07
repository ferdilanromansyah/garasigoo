<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$sales_id = current_user()['id'];
$pr_id = isset($_GET['pr_id']) ? (int)$_GET['pr_id'] : 0;

$pr = null;
if ($pr_id > 0) {
    $stmt = db()->prepare("SELECT pr.*, IF(pr.credit_package_id IS NOT NULL, 'credit', 'cash') as payment_method, u.name as customer_name, v.price, b.name as brand_name, v.name as vehicle_name, v.model 
                           FROM purchase_requests pr 
                           JOIN users u ON pr.user_id = u.id 
                           JOIN vehicles v ON pr.vehicle_id = v.id 
                           JOIN brands b ON v.brand_id = b.id
                           WHERE pr.id = ? AND pr.sales_id = ? AND pr.status = 'waiting_payment'");
    $stmt->execute([$pr_id, $sales_id]);
    $pr = $stmt->fetch();
}

// Fetch any available purchase requests in waiting_payment for this sales
$stmtWaiting = db()->prepare("SELECT pr.id, IF(pr.credit_package_id IS NOT NULL, 'credit', 'cash') as payment_method, u.name as customer_name, b.name as brand_name, v.name as vehicle_name, v.price
                              FROM purchase_requests pr
                              JOIN users u ON pr.user_id = u.id
                              JOIN vehicles v ON pr.vehicle_id = v.id
                              JOIN brands b ON v.brand_id = b.id
                              WHERE pr.sales_id = ? AND pr.status = 'waiting_payment'
                              ORDER BY pr.created_at DESC");
$stmtWaiting->execute([$sales_id]);
$availablePRs = $stmtWaiting->fetchAll();

if (!$pr && !empty($availablePRs)) {
    // If no specific PR selected or invalid, but waiting PRs exist, pick the first one or prompt selection
    if ($pr_id > 0) {
        flash('warning', 'Pengajuan ID #' . $pr_id . ' tidak valid atau belum dalam status waiting_payment. Silakan pilih pengajuan dari daftar di bawah.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $target_pr_id = (int)($_POST['purchase_request_id'] ?? $pr_id);
    $payment_method = $_POST['payment_method'] ?? 'cash';
    $notes = trim($_POST['notes'] ?? '');
    $trx_no = 'TRX-' . date('Ymd') . '-' . rand(100, 999);

    // Validate the target PR
    $stmtValid = db()->prepare("SELECT pr.*, v.price FROM purchase_requests pr JOIN vehicles v ON pr.vehicle_id = v.id WHERE pr.id = ? AND pr.sales_id = ? AND pr.status = 'waiting_payment'");
    $stmtValid->execute([$target_pr_id, $sales_id]);
    $targetPR = $stmtValid->fetch();

    if ($targetPR) {
        try {
            db()->beginTransaction();

            $stmt = db()->prepare("INSERT INTO transactions (purchase_request_id, transaction_number, transaction_date, user_id, vehicle_id, sales_id, total_price, payment_method, status, notes, created_at, updated_at) VALUES (?, ?, CURDATE(), ?, ?, ?, ?, ?, 'completed', ?, NOW(), NOW())");
            $stmt->execute([$target_pr_id, $trx_no, $targetPR['user_id'], $targetPR['vehicle_id'], $sales_id, $targetPR['price'], $payment_method, $notes]);
            $trx_id = db()->lastInsertId();

            $stmt = db()->prepare("UPDATE purchase_requests SET status = 'completed' WHERE id = ?");
            $stmt->execute([$target_pr_id]);

            $stmt = db()->prepare("UPDATE vehicles SET status = 'terjual' WHERE id = ?");
            $stmt->execute([$targetPR['vehicle_id']]);

            log_activity($sales_id, 'create', 'transactions', $trx_id, "Created transaction {$trx_no}");
            log_activity($sales_id, 'update_status', 'purchase_requests', $target_pr_id, "Status changed to completed (TRX: {$trx_no})");

            db()->commit();
            flash('success', 'Transaksi ' . $trx_no . ' berhasil dibuat.');
            redirect('/sales/transactions.php');
        } catch (Exception $e) {
            db()->rollBack();
            flash('error', 'Gagal membuat transaksi: ' . $e->getMessage());
        }
    } else {
        flash('error', 'Pengajuan tidak valid untuk dibuatkan transaksi.');
    }
}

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
$pageTitle = 'Buat Transaksi';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Buat Transaksi Penjualan</h2>
            <a href="/sales/transactions.php" class="btn btn-secondary">Kembali ke Daftar Transaksi</a>
        </div>
        
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <?php if ($pr): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Detail Pengajuan #<?= e($pr['id']) ?></h3>
                </div>
                <div class="card-body">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 20px;">
                        <div>
                            <span class="text-muted" style="font-size: 13px;">Customer</span>
                            <p style="font-weight: 600; margin: 4px 0 0;"><?= e($pr['customer_name']) ?></p>
                        </div>
                        <div>
                            <span class="text-muted" style="font-size: 13px;">Kendaraan</span>
                            <p style="font-weight: 600; margin: 4px 0 0;"><?= e($pr['brand_name'] . ' ' . $pr['vehicle_name']) ?></p>
                        </div>
                        <div>
                            <span class="text-muted" style="font-size: 13px;">Total Harga</span>
                            <p style="font-weight: 700; color: var(--primary); margin: 4px 0 0; font-size: 18px;"><?= format_rupiah($pr['price']) ?></p>
                        </div>
                    </div>
                    <hr style="margin: 20px 0; border: none; border-top: 1px solid var(--border);">
                    <form action="" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="purchase_request_id" value="<?= e($pr['id']) ?>">
                        <div class="form-group mb-3">
                            <label class="form-label">Metode Pembayaran Aktual</label>
                            <select name="payment_method" class="form-control" required>
                                <option value="cash" <?= $pr['payment_method'] == 'cash' ? 'selected' : '' ?>>Tunai / Transfer Bank (Cash)</option>
                                <option value="credit" <?= $pr['payment_method'] == 'credit' ? 'selected' : '' ?>>Kredit Leasing (Credit)</option>
                            </select>
                        </div>
                        <div class="form-group mb-4">
                            <label class="form-label">Catatan Transaksi</label>
                            <textarea name="notes" class="form-control" rows="3" placeholder="Catatan pelunasan, nomor rekening leasing/bank, dll..."></textarea>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Selesaikan Transaksi & Terbitkan Invoice</button>
                            <a href="/sales/purchase-detail.php?id=<?= e($pr['id']) ?>" class="btn btn-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        <?php elseif (!empty($availablePRs)): ?>
            <div class="card">
                <div class="card-header">
                    <h3>Pilih Pengajuan Pembelian</h3>
                </div>
                <div class="card-body">
                    <p class="text-muted mb-4">Pilih pengajuan yang telah berstatus <strong>waiting_payment</strong> untuk diproses menjadi transaksi final:</p>
                    <table class="data-table mb-4">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Customer</th>
                                <th>Kendaraan</th>
                                <th>Harga</th>
                                <th>Metode Rencana</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($availablePRs as $apr): ?>
                            <tr>
                                <td>#<?= e($apr['id']) ?></td>
                                <td><?= e($apr['customer_name']) ?></td>
                                <td><?= e($apr['brand_name'] . ' ' . $apr['vehicle_name']) ?></td>
                                <td><?= format_rupiah($apr['price']) ?></td>
                                <td><span class="badge badge-primary"><?= e($apr['payment_method']) ?></span></td>
                                <td>
                                    <a href="/sales/transaction-create.php?pr_id=<?= e($apr['id']) ?>" class="btn btn-sm btn-primary">Pilih & Proses Transaksi</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="card">
                <div class="card-body text-center" style="padding: 48px 24px;">
                    <div style="font-size: 48px; margin-bottom: 16px;">📋</div>
                    <h3>Belum Ada Pengajuan Menunggu Pembayaran</h3>
                    <p class="text-muted" style="max-width: 500px; margin: 8px auto 24px;">
                        Transaksi baru dapat dibuat jika terdapat pengajuan pembelian yang telah diverifikasi dan dipindahkan ke status <strong>Menunggu Pembayaran (waiting_payment)</strong>.
                    </p>
                    <a href="/sales/purchases.php" class="btn btn-primary">Lihat Daftar Pengajuan</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
