<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('hrd');

$pdo = db();
$today = date('Y-m-d');
$monthStart = date('Y-m-01');

// KPIs
$totalSales = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'sales' AND status = 'active'")->fetchColumn();

$attTodayStmt = $pdo->prepare("SELECT status, COUNT(*) AS cnt FROM sales_attendance WHERE tanggal = ? GROUP BY status");
$attTodayStmt->execute([$today]);
$attToday = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'sakit' => 0, 'alpha' => 0];
foreach ($attTodayStmt->fetchAll() as $row) {
    $attToday[$row['status']] = (int)$row['cnt'];
}
$presentToday = $attToday['hadir'] + $attToday['terlambat'];

$saleDateExpr = sale_date_sql('pr');
$monthSalesStmt = $pdo->prepare("
    SELECT COUNT(*) AS units, COALESCE(SUM(v.price), 0) AS nilai
    FROM purchase_requests pr
    JOIN vehicles v ON pr.vehicle_id = v.id
    WHERE pr.status = 'completed' AND DATE({$saleDateExpr}) BETWEEN ? AND ?
");
$monthSalesStmt->execute([$monthStart, $today]);
$monthSales = $monthSalesStmt->fetch();

$latestWinner = $pdo->query("
    SELECT rw.*, u.name AS sales_name
    FROM reward_winners rw
    JOIN users u ON rw.sales_id = u.id
    WHERE rw.peringkat = 1
    ORDER BY rw.periode_akhir DESC, rw.created_at DESC
    LIMIT 1
")->fetch();

// Recent attendance
$recentAttendance = $pdo->query("
    SELECT sa.*, u.name AS sales_name
    FROM sales_attendance sa
    JOIN users u ON sa.sales_id = u.id
    ORDER BY sa.tanggal DESC, sa.updated_at DESC
    LIMIT 6
")->fetchAll();

// Recent reviews
$recentReviews = $pdo->query("
    SELECT sr.*, u.name AS customer_name, s.name AS sales_name
    FROM sales_reviews sr
    JOIN users u ON sr.user_id = u.id
    JOIN users s ON sr.sales_id = s.id
    ORDER BY sr.created_at DESC
    LIMIT 5
")->fetchAll();

$pageTitle = 'Dashboard HRD';
$sidebarTitle = 'HRD Panel';
$sidebarMenu = hrd_sidebar_menu();

$attBadgeMap = [
    'hadir' => ['Hadir', 'badge-success'],
    'terlambat' => ['Terlambat', 'badge-warning'],
    'izin' => ['Izin', 'badge-info'],
    'sakit' => ['Sakit', 'badge-info'],
    'alpha' => ['Alpha', 'badge-danger'],
];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="dashboard-content">
            <div class="dashboard-quick-bar">
                <div class="quick-bar-left">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                    <span>Aksi Cepat HRD</span>
                </div>
                <div class="quick-bar-actions">
                    <a href="/hrd/attendance.php" class="quick-btn primary">Kelola Presensi</a>
                    <a href="/hrd/reports/sales-reward.php" class="quick-btn">Laporan Reward Sales</a>
                    <a href="/hrd/sales-performance.php" class="quick-btn">Performa Sales (1 Tahun)</a>
                    <a href="/hrd/reward-settings.php" class="quick-btn">Pengaturan Bobot</a>
                </div>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background:var(--surface-blue);color:var(--primary);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Sales Aktif</div>
                        <div class="stat-number"><?= number_format($totalSales) ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:var(--surface);color:var(--success);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Presensi Hari Ini</div>
                        <div class="stat-number"><?= number_format($presentToday) ?> / <?= number_format($totalSales) ?></div>
                        <div style="font-size:12px;color:var(--text-muted);">Terlambat: <?= $attToday['terlambat'] ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:var(--surface-blue);color:var(--primary);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Penjualan Bulan Ini</div>
                        <div class="stat-number"><?= number_format((int)$monthSales['units']) ?> Unit</div>
                        <div style="font-size:12px;color:var(--text-muted);"><?= format_rupiah($monthSales['nilai']) ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:var(--surface);color:var(--warning);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-label">Juara 1 Terakhir</div>
                        <div class="stat-number" style="font-size:18px;"><?= $latestWinner ? e($latestWinner['sales_name']) : 'Belum Ada' ?></div>
                        <?php if ($latestWinner): ?>
                            <div style="font-size:12px;color:var(--text-muted);">Skor <?= number_format((float)$latestWinner['skor_akhir'], 2) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="report-grid-2">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Presensi Sales Terbaru</h3>
                        <a href="/hrd/attendance.php" class="btn btn-sm btn-secondary">Kelola</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recentAttendance)): ?>
                            <div class="empty-state-box">
                                <h4>Belum ada data presensi</h4>
                                <p>Data absensi sales akan muncul di sini.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table data-table-compact">
                                    <thead>
                                        <tr>
                                            <th>Tanggal</th>
                                            <th>Sales</th>
                                            <th>Masuk</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentAttendance as $ra): ?>
                                            <?php $bm = $attBadgeMap[$ra['status']] ?? [ucfirst($ra['status']), 'badge-primary']; ?>
                                            <tr>
                                                <td><?= e(date('d/m/Y', strtotime($ra['tanggal']))) ?></td>
                                                <td><?= e($ra['sales_name']) ?></td>
                                                <td><?= $ra['jam_masuk'] ? e(substr($ra['jam_masuk'], 0, 5)) : '-' ?></td>
                                                <td><span class="badge <?= e($bm[1]) ?>"><?= e($bm[0]) ?></span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Review Customer Terbaru</h3>
                        <a href="/hrd/reports/sales-reward.php#moderasi-review" class="btn btn-sm btn-secondary">Moderasi</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recentReviews)): ?>
                            <div class="empty-state-box">
                                <h4>Belum ada review customer</h4>
                                <p>Review dari transaksi selesai akan tampil di sini.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table data-table-compact">
                                    <thead>
                                        <tr>
                                            <th>Sales</th>
                                            <th>Customer</th>
                                            <th>Rating</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recentReviews as $rv): ?>
                                            <tr>
                                                <td><?= e($rv['sales_name']) ?></td>
                                                <td><?= e($rv['customer_name']) ?></td>
                                                <td><strong><?= (int)$rv['rating'] ?>/5</strong></td>
                                                <td>
                                                    <span class="badge <?= $rv['status'] === 'tampil' ? 'badge-success' : 'badge-danger' ?>">
                                                        <?= $rv['status'] === 'tampil' ? 'Tampil' : 'Disembunyikan' ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
