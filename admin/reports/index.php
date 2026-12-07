<?php
require_once '../../bootstrap.php';
require_role('admin');

$pageTitle = 'Laporan GarasiGo';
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

$report_type = $_GET['report_type'] ?? 'sales';
$valid_types = ['sales', 'transactions', 'vehicles', 'trade_ins', 'services', 'activity_logs'];
if (!in_array($report_type, $valid_types)) {
    $report_type = 'sales';
}

$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$pdo = db();

// Summary KPIs
$kpi_params = [$date_from, $date_to];

$kpi_omzet = $pdo->prepare("SELECT SUM(total_price) FROM transactions WHERE status = 'completed' AND DATE(created_at) BETWEEN ? AND ?");
$kpi_omzet->execute($kpi_params);
$total_omzet = $kpi_omzet->fetchColumn() ?: 0;

$kpi_unit = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE status = 'completed' AND DATE(created_at) BETWEEN ? AND ?");
$kpi_unit->execute($kpi_params);
$total_unit = $kpi_unit->fetchColumn() ?: 0;

$kpi_pr = $pdo->prepare("SELECT COUNT(*) FROM purchase_requests WHERE DATE(created_at) BETWEEN ? AND ?");
$kpi_pr->execute($kpi_params);
$total_pr = $kpi_pr->fetchColumn() ?: 0;

$kpi_sb = $pdo->prepare("SELECT COUNT(*) FROM service_bookings WHERE DATE(created_at) BETWEEN ? AND ?");
$kpi_sb->execute($kpi_params);
$total_sb = $kpi_sb->fetchColumn() ?: 0;

$kpi_ti = $pdo->prepare("SELECT COUNT(*) FROM trade_ins WHERE DATE(created_at) BETWEEN ? AND ?");
$kpi_ti->execute($kpi_params);
$total_ti = $kpi_ti->fetchColumn() ?: 0;

// Dynamic Query
$results = [];
$params = [$date_from, $date_to];
$whereStr = "DATE(created_at) BETWEEN ? AND ?";

if ($report_type === 'sales') {
    $sql = "SELECT u.name, 
            COUNT(pr.id) as handled, 
            SUM(CASE WHEN pr.status='completed' THEN 1 ELSE 0 END) as completed,
            (SELECT SUM(t.total_price) FROM transactions t JOIN purchase_requests pr2 ON t.purchase_request_id = pr2.id WHERE pr2.sales_id = u.id AND t.status='completed' AND DATE(t.created_at) BETWEEN ? AND ?) as omzet
            FROM users u
            LEFT JOIN purchase_requests pr ON pr.sales_id = u.id AND DATE(pr.created_at) BETWEEN ? AND ?
            WHERE u.role = 'sales'
            GROUP BY u.id
            ORDER BY completed DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$date_from, $date_to, $date_from, $date_to]);
    $results = $stmt->fetchAll();
} elseif ($report_type === 'transactions') {
    $whereStr = "DATE(t.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND t.status = ?"; $params[] = $status; }
    if ($search) { $whereStr .= " AND t.transaction_no LIKE ?"; $params[] = "%$search%"; }
    
    $sql = "SELECT t.*, u.name as customer, v.name as vehicle, s.name as sales
            FROM transactions t
            LEFT JOIN users u ON t.user_id = u.id
            LEFT JOIN vehicles v ON t.vehicle_id = v.id
            LEFT JOIN purchase_requests pr ON t.purchase_request_id = pr.id
            LEFT JOIN users s ON pr.sales_id = s.id
            WHERE $whereStr
            ORDER BY t.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll();
} elseif ($report_type === 'vehicles') {
    $whereStr = "DATE(v.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND v.status = ?"; $params[] = $status; }
    if ($search) { $whereStr .= " AND v.name LIKE ?"; $params[] = "%$search%"; }
    
    $sql = "SELECT v.*, b.name as brand
            FROM vehicles v
            LEFT JOIN brands b ON v.brand_id = b.id
            WHERE $whereStr
            ORDER BY v.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll();
} elseif ($report_type === 'trade_ins') {
    $whereStr = "DATE(ti.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND ti.status = ?"; $params[] = $status; }
    
    $sql = "SELECT ti.*, u.name as customer, s.name as sales
            FROM trade_ins ti
            LEFT JOIN users u ON ti.user_id = u.id
            LEFT JOIN users s ON ti.sales_id = s.id
            WHERE $whereStr
            ORDER BY ti.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll();
} elseif ($report_type === 'services') {
    $whereStr = "DATE(sb.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND sb.status = ?"; $params[] = $status; }
    
    $sql = "SELECT sb.*, u.name as customer, CONCAT(COALESCE(sb.vehicle_brand,''), ' ', COALESCE(sb.vehicle_model,'')) as vehicle
            FROM service_bookings sb
            LEFT JOIN users u ON sb.user_id = u.id
            WHERE $whereStr
            ORDER BY sb.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll();
} elseif ($report_type === 'activity_logs') {
    $whereStr = "DATE(al.created_at) BETWEEN ? AND ?";
    if ($search) { $whereStr .= " AND al.action LIKE ?"; $params[] = "%$search%"; }
    
    $sql = "SELECT al.*, u.name as user_name
            FROM activity_logs al
            LEFT JOIN users u ON al.user_id = u.id
            WHERE $whereStr
            ORDER BY al.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll();
}

$buildParams = function($override = []) {
    $get = $_GET;
    foreach ($override as $k => $v) {
        $get[$k] = $v;
    }
    return http_build_query($get);
};

require '../../includes/header.php';
?>

<style>
@media print {
    body * { visibility: hidden; }
    #printable-area, #printable-area * { visibility: visible; }
    #printable-area { position: absolute; left: 0; top: 0; width: 100%; }
    .no-print { display: none !important; }
    .print-header { display: block !important; margin-bottom: 20px; text-align: center; }
}
.print-header { display: none; }
.stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 20px; }
.stat-card { background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
</style>

<div class="dashboard-layout">
    <?php require '../../includes/sidebar.php'; ?>
    
    <div class="dashboard-main">
        <div class="dashboard-header no-print">
            <h1>Laporan & Analitik</h1>
            <div class="dashboard-actions">
                <a href="export.php?<?= e($_SERVER['QUERY_STRING'] ?? '') ?>" class="btn btn-secondary">Export CSV</a>
                <button onclick="window.print()" class="btn btn-primary">Print / Cetak</button>
            </div>
        </div>

        <div class="dashboard-content">
            <?php require '../../includes/alerts.php'; ?>

            <div class="stats-grid no-print">
                <div class="stat-card">
                    <div class="stat-label">Total Omzet Penjualan</div>
                    <div class="stat-number"><?= format_rupiah($total_omzet) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Total Unit Terjual</div>
                    <div class="stat-number"><?= number_format($total_unit) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Pengajuan Baru</div>
                    <div class="stat-number"><?= number_format($total_pr) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Booking Servis</div>
                    <div class="stat-number"><?= number_format($total_sb) ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Trade-In</div>
                    <div class="stat-number"><?= number_format($total_ti) ?></div>
                </div>
            </div>

            <div class="card mb-4 no-print">
                <div class="card-body">
                    <form method="GET" class="filter-form" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end;">
                        <div class="form-group mb-0">
                            <label class="form-label">Tipe Laporan</label>
                            <select name="report_type" class="form-control" onchange="this.form.submit()">
                                <option value="sales" <?= $report_type === 'sales' ? 'selected' : '' ?>>Kinerja Sales</option>
                                <option value="transactions" <?= $report_type === 'transactions' ? 'selected' : '' ?>>Transaksi Penjualan</option>
                                <option value="vehicles" <?= $report_type === 'vehicles' ? 'selected' : '' ?>>Data Kendaraan</option>
                                <option value="trade_ins" <?= $report_type === 'trade_ins' ? 'selected' : '' ?>>Trade-In</option>
                                <option value="services" <?= $report_type === 'services' ? 'selected' : '' ?>>Booking Servis</option>
                                <option value="activity_logs" <?= $report_type === 'activity_logs' ? 'selected' : '' ?>>Log Aktivitas</option>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Dari Tanggal</label>
                            <input type="date" name="date_from" class="form-control" value="<?= e($date_from) ?>">
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Sampai Tanggal</label>
                            <input type="date" name="date_to" class="form-control" value="<?= e($date_to) ?>">
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control">
                                <option value="">Semua Status</option>
                                <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="processing" <?= $status === 'processing' ? 'selected' : '' ?>>Processing</option>
                                <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="form-group mb-0">
                            <label class="form-label">Cari</label>
                            <input type="text" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Kata kunci...">
                        </div>
                        <div class="form-group mb-0">
                            <button type="submit" class="btn btn-primary">Filter</button>
                            <a href="index.php" class="btn btn-secondary">Reset</a>
                        </div>
                    </form>
                </div>
            </div>

            <div id="printable-area" class="card">
                <div class="print-header">
                    <h2>GarasiGo - Laporan <?= ucwords(str_replace('_', ' ', $report_type)) ?></h2>
                    <p>Periode: <?= e($date_from) ?> s/d <?= e($date_to) ?></p>
                </div>
                
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="data-table">
                            <?php if ($report_type === 'sales'): ?>
                                <thead>
                                    <tr>
                                        <th>Nama Sales</th>
                                        <th>Total Pengajuan Ditangani</th>
                                        <th>Total Transaksi Selesai</th>
                                        <th>Total Nilai Penjualan (Omzet)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $row): ?>
                                    <tr>
                                        <td><?= e($row['name']) ?></td>
                                        <td><?= e($row['handled']) ?></td>
                                        <td><?= e($row['completed']) ?></td>
                                        <td><?= format_rupiah($row['omzet'] ?: 0) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            
                            <?php elseif ($report_type === 'transactions'): ?>
                                <thead>
                                    <tr>
                                        <th>No TRX</th>
                                        <th>Tanggal</th>
                                        <th>Customer</th>
                                        <th>Kendaraan</th>
                                        <th>Sales</th>
                                        <th>Metode Bayar</th>
                                        <th>Total Harga</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $row): ?>
                                    <tr>
                                        <td><?= e($row['transaction_no']) ?></td>
                                        <td><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?></td>
                                        <td><?= e($row['customer']) ?></td>
                                        <td><?= e($row['vehicle']) ?></td>
                                        <td><?= e($row['sales'] ?? '-') ?></td>
                                        <td><?= e(strtoupper($row['payment_method'])) ?></td>
                                        <td><?= format_rupiah($row['total_price']) ?></td>
                                        <td><span class="badge badge-<?= $row['status'] === 'completed' ? 'success' : ($row['status'] === 'cancelled' ? 'danger' : 'warning') ?>"><?= e($row['status']) ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>

                            <?php elseif ($report_type === 'vehicles'): ?>
                                <thead>
                                    <tr>
                                        <th>Merek</th>
                                        <th>Nama/Model</th>
                                        <th>Kondisi</th>
                                        <th>Tahun</th>
                                        <th>Harga</th>
                                        <th>Stok</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $row): ?>
                                    <tr>
                                        <td><?= e($row['brand'] ?? '-') ?></td>
                                        <td><?= e($row['name']) ?></td>
                                        <td><?= e(ucfirst($row['condition'])) ?></td>
                                        <td><?= e($row['year']) ?></td>
                                        <td><?= format_rupiah($row['price']) ?></td>
                                        <td><?= e($row['stock']) ?></td>
                                        <td><?= e($row['status']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>

                            <?php elseif ($report_type === 'trade_ins'): ?>
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Customer</th>
                                        <th>Kendaraan (Merek & Model)</th>
                                        <th>Estimasi Harga</th>
                                        <th>Sales</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $row): ?>
                                    <tr>
                                        <td><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?></td>
                                        <td><?= e($row['customer']) ?></td>
                                        <td><?= e($row['brand']) ?> - <?= e($row['vehicle_name']) ?></td>
                                        <td><?= format_rupiah($row['estimated_price']) ?></td>
                                        <td><?= e($row['sales'] ?? '-') ?></td>
                                        <td><?= e($row['status']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>

                            <?php elseif ($report_type === 'services'): ?>
                                <thead>
                                    <tr>
                                        <th>Tanggal Booking</th>
                                        <th>Customer</th>
                                        <th>Kendaraan (Asal)</th>
                                        <th>Tipe Servis</th>
                                        <th>Tanggal Servis</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $row): ?>
                                    <tr>
                                        <td><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?></td>
                                        <td><?= e($row['customer']) ?></td>
                                        <td><?= e($row['vehicle'] ?? '-') ?></td>
                                        <td><?= e($row['service_type']) ?></td>
                                        <td><?= e(date('d/m/Y', strtotime($row['service_date']))) ?> <?= e($row['service_time']) ?></td>
                                        <td><?= e($row['status']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>

                            <?php elseif ($report_type === 'activity_logs'): ?>
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>User</th>
                                        <th>Aksi</th>
                                        <th>Tabel</th>
                                        <th>ID Rekord</th>
                                        <th>Deskripsi</th>
                                        <th>IP Address</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($results as $row): ?>
                                    <tr>
                                        <td><?= e(date('d/m/Y H:i', strtotime($row['created_at']))) ?></td>
                                        <td><?= e($row['user_name'] ?? 'System') ?></td>
                                        <td><?= e($row['action']) ?></td>
                                        <td><?= e($row['table_name']) ?></td>
                                        <td><?= e($row['record_id']) ?></td>
                                        <td><?= e($row['description']) ?></td>
                                        <td><?= e($row['ip_address']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            <?php endif; ?>

                            <?php if (empty($results)): ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">Tidak ada data ditemukan untuk periode ini.</td>
                                </tr>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php require '../../includes/footer.php'; ?>
