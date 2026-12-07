<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$sales_id = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $customer_id = $_POST['customer_id'] ?? null;
    $purchase_request_id = !empty($_POST['purchase_request_id']) ? $_POST['purchase_request_id'] : null;
    $follow_up_date = $_POST['follow_up_date'] ?? '';
    $status = $_POST['status'] ?? 'belum_dihubungi';
    $notes = $_POST['notes'] ?? '';

    $errs = validate_required($_POST, ['customer_id', 'follow_up_date', 'status']);
    if (empty($errs)) {
        $stmt = db()->prepare("INSERT INTO sales_follow_ups (sales_id, customer_id, purchase_request_id, follow_up_date, status, notes) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$sales_id, $customer_id, $purchase_request_id, $follow_up_date, $status, $notes]);
        flash('success', 'Follow up berhasil ditambahkan.');
        redirect('/sales/follow-ups.php');
    } else {
        foreach ($errs as $err) flash('error', $err);
    }
}

$stmt = db()->prepare("SELECT fu.*, u.name as customer_name FROM sales_follow_ups fu JOIN users u ON fu.customer_id = u.id WHERE fu.sales_id = ? ORDER BY fu.follow_up_date DESC");
$stmt->execute([$sales_id]);
$follow_ups = $stmt->fetchAll();

$stmt = db()->prepare("SELECT DISTINCT u.id, u.name FROM users u JOIN purchase_requests pr ON u.id = pr.user_id WHERE pr.sales_id = ?");
$stmt->execute([$sales_id]);
$customers = $stmt->fetchAll();

$stmt = db()->prepare("SELECT id, vehicle_id FROM purchase_requests WHERE sales_id = ? AND status NOT IN ('completed', 'rejected')");
$stmt->execute([$sales_id]);
$prs = $stmt->fetchAll();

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
$pageTitle = 'Follow Ups';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <h2>Follow Ups</h2>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="card mb-4">
            <div class="card-header">
                <h3>Tambah Follow Up Baru</h3>
            </div>
            <div class="card-body">
                <form action="" method="POST">
                    <?= csrf_field() ?>
                    <div class="form-group">
                        <label>Customer</label>
                        <select name="customer_id" class="form-control" required>
                            <option value="">Pilih Customer</option>
                            <?php foreach($customers as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Pengajuan Terkait (Opsional)</label>
                        <select name="purchase_request_id" class="form-control">
                            <option value="">Tidak ada</option>
                            <?php foreach($prs as $pr): ?>
                                <option value="<?= $pr['id'] ?>">PR #<?= e($pr['id']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tanggal Follow Up</label>
                        <input type="date" name="follow_up_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control" required>
                            <option value="belum_dihubungi">Belum Dihubungi</option>
                            <option value="sudah_dihubungi">Sudah Dihubungi</option>
                            <option value="follow_up">Follow Up</option>
                            <option value="berminat">Berminat</option>
                            <option value="tidak_berminat">Tidak Berminat</option>
                            <option value="selesai">Selesai</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Catatan</label>
                        <textarea name="notes" class="form-control" rows="3"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Tambah</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>Daftar Follow Up</h3>
            </div>
            <div class="card-body">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Tanggal Target</th>
                            <th>Status</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($follow_ups as $fu): ?>
                        <tr>
                            <td><?= e($fu['customer_name']) ?></td>
                            <td><?= e(date('d M Y', strtotime($fu['follow_up_date']))) ?></td>
                            <td><span class="badge badge-info"><?= e($fu['status']) ?></span></td>
                            <td><?= e($fu['notes']) ?></td>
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
