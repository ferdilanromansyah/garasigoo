<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$sales_id = current_user()['id'];
$id = $_GET['id'] ?? 0;

$stmt = db()->prepare("SELECT ti.*, u.name as customer_name, u.phone FROM trade_ins ti JOIN users u ON ti.user_id = u.id WHERE ti.id = ? AND ti.sales_id = ?");
$stmt->execute([$id, $sales_id]);
$ti = $stmt->fetch();

if (!$ti) {
    flash('error', 'Trade in tidak ditemukan atau bukan wewenang anda.');
    redirect('/sales/trade-ins.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $new_status = $_POST['status'] ?? '';
    $notes = $_POST['notes'] ?? '';
    $estimated_price = !empty($_POST['estimated_price']) ? $_POST['estimated_price'] : ($ti['estimated_price'] ?? 0);

    $allowed = false;
    $current = $ti['status'];
    if ($current == 'submitted' && in_array($new_status, ['inspection', 'rejected'])) $allowed = true;
    if ($current == 'inspection' && in_array($new_status, ['valuation', 'rejected'])) $allowed = true;
    if ($current == 'valuation' && in_array($new_status, ['approved', 'rejected'])) $allowed = true;
    if ($current == 'approved' && in_array($new_status, ['completed', 'rejected'])) $allowed = true;

    if ($allowed) {
        $stmt = db()->prepare("UPDATE trade_ins SET status = ?, notes = ?, estimated_price = ? WHERE id = ?");
        $stmt->execute([$new_status, $notes, $estimated_price, $id]);
        log_activity($sales_id, 'update_status', 'trade_ins', $id, "Status changed from {$current} to {$new_status}");
        flash('success', 'Status trade in berhasil diupdate.');
        redirect("/sales/trade-in-detail.php?id={$id}");
    } else {
        flash('error', 'Transisi status tidak valid.');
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
$pageTitle = 'Trade In Detail';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <h2>Detail Trade In #<?= e($ti['id']) ?></h2>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="card mb-4">
            <div class="card-body">
                <p><strong>Customer:</strong> <?= e($ti['customer_name']) ?> (<?= e($ti['phone']) ?>)</p>
                <p><strong>Kendaraan:</strong> <?= e($ti['brand'] . ' ' . $ti['vehicle_name'] . ($ti['model'] ? ' (' . $ti['model'] . ')' : '')) ?> (<?= e($ti['year']) ?>)</p>
                <p><strong>Kondisi:</strong> <?= e($ti['condition']) ?></p>
                <p><strong>Estimasi:</strong> <?= format_rupiah($ti['estimated_price'] ?? 0) ?></p>
                <p><strong>Catatan:</strong> <?= e($ti['notes'] ?? '-') ?></p>
                <p><strong>Status Saat Ini:</strong> <?= e($ti['status']) ?></p>
                <?php if (!empty($ti['image'])): ?>
                    <div class="mt-3">
                        <img src="/uploads/trade-ins/<?= e($ti['image']) ?>" alt="Trade in Image" style="max-width: 250px; border-radius: 8px;">
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!in_array($ti['status'], ['completed', 'rejected'])): ?>
        <div class="card">
            <div class="card-header">
                <h3>Update Status</h3>
            </div>
            <div class="card-body">
                <form action="" method="POST">
                    <?= csrf_field() ?>
                    <div class="form-group">
                        <label>Status Baru</label>
                        <select name="status" class="form-control" required>
                            <option value="">Pilih Status</option>
                            <?php if ($ti['status'] == 'submitted'): ?>
                                <option value="inspection">Inspection</option>
                                <option value="rejected">Rejected</option>
                            <?php elseif ($ti['status'] == 'inspection'): ?>
                                <option value="valuation">Valuation</option>
                                <option value="rejected">Rejected</option>
                            <?php elseif ($ti['status'] == 'valuation'): ?>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            <?php elseif ($ti['status'] == 'approved'): ?>
                                <option value="completed">Completed</option>
                                <option value="rejected">Rejected</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Update Estimasi Nilai (Rp)</label>
                        <input type="number" name="estimated_price" class="form-control" value="<?= e($ti['estimated_price'] ?? 0) ?>">
                    </div>
                    <div class="form-group">
                        <label>Catatan Tambahan</label>
                        <textarea name="notes" class="form-control" rows="3"><?= e($ti['notes']) ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Update Status</button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
