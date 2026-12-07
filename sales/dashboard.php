<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('sales');

$user = current_user();
$salesId = $user['id'];

// Stats
$customerCount = db()->prepare("SELECT COUNT(DISTINCT user_id) FROM purchase_requests WHERE sales_id = ?");
$customerCount->execute([$salesId]);
$totalCustomers = $customerCount->fetchColumn();

$newRequests = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE sales_id = ? AND status = 'submitted'");
$newRequests->execute([$salesId]);
$totalNewRequests = $newRequests->fetchColumn();

$processingRequests = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE sales_id = ? AND status IN ('processing','follow_up','waiting_payment')");
$processingRequests->execute([$salesId]);
$totalProcessing = $processingRequests->fetchColumn();

$completedTx = db()->prepare("SELECT COUNT(*) FROM transactions WHERE sales_id = ? AND status = 'completed'");
$completedTx->execute([$salesId]);
$totalCompleted = $completedTx->fetchColumn();

$tradeInCount = db()->prepare("SELECT COUNT(*) FROM trade_ins WHERE sales_id = ?");
$tradeInCount->execute([$salesId]);
$totalTradeIns = $tradeInCount->fetchColumn();

// Own reward score & rank for current month (no other sales details exposed)
$rewardPeriodStart = date('Y-m-01');
$rewardPeriodEnd = date('Y-m-d');
$rewardCalc = calculate_sales_reward_scores(db(), $rewardPeriodStart, $rewardPeriodEnd);
$myReward = null;
$totalSalesCount = count($rewardCalc['rows']);
foreach ($rewardCalc['rows'] as $rr) {
    if ((int)$rr['sales_id'] === (int)$salesId) {
        $myReward = $rr;
        break;
    }
}

// Recent purchase requests
$recentPR = db()->prepare("SELECT pr.*, v.name AS vehicle_name, b.name AS brand_name, u.name AS customer_name FROM purchase_requests pr JOIN vehicles v ON pr.vehicle_id = v.id JOIN brands b ON v.brand_id = b.id JOIN users u ON pr.user_id = u.id WHERE pr.sales_id = ? ORDER BY pr.created_at DESC LIMIT 5");
$recentPR->execute([$salesId]);
$recentPurchases = $recentPR->fetchAll();

$pageTitle = 'Dashboard Sales';

$statusLabels = [
    'submitted' => 'Diajukan',
    'processing' => 'Diproses',
    'follow_up' => 'Follow Up',
    'waiting_payment' => 'Menunggu Pembayaran',
    'completed' => 'Selesai',
    'rejected' => 'Ditolak',
];

$statusColors = [
    'submitted' => 'info',
    'processing' => 'warning',
    'follow_up' => 'info',
    'waiting_payment' => 'warning',
    'completed' => 'success',
    'rejected' => 'danger',
];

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

require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>
        
        <div class="dashboard-content">
            <!-- Own Reward Score & Attendance Quick Card -->
            <?php if ($myReward): ?>
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Skor &amp; Peringkat Reward Saya (Bulan Berjalan)</h3>
                        <small style="color:var(--text-muted);">Periode <?= e(date('d M Y', strtotime($rewardPeriodStart))) ?> &ndash; <?= e(date('d M Y', strtotime($rewardPeriodEnd))) ?></small>
                    </div>
                    <a href="/sales/attendance.php" class="btn btn-primary btn-sm">Absen / Presensi</a>
                </div>
                <div class="card-body">
                    <div class="stats-grid" style="margin-bottom:0;">
                        <div class="stat-card" style="box-shadow:none;border:1px solid var(--border);">
                            <div class="stat-info">
                                <div class="stat-label">Peringkat Saya</div>
                                <div class="stat-number">#<?= (int)$myReward['peringkat'] ?> <span style="font-size:13px;font-weight:500;color:var(--text-muted);">dari <?= (int)$totalSalesCount ?></span></div>
                            </div>
                        </div>
                        <div class="stat-card" style="box-shadow:none;border:1px solid var(--border);">
                            <div class="stat-info">
                                <div class="stat-label">Skor Akhir</div>
                                <div class="stat-number" style="color:var(--primary);"><?= number_format($myReward['skor_akhir'], 2) ?></div>
                            </div>
                        </div>
                        <div class="stat-card" style="box-shadow:none;border:1px solid var(--border);">
                            <div class="stat-info">
                                <div class="stat-label">Skor Presensi</div>
                                <div class="stat-number"><?= number_format($myReward['skor_presensi'], 1) ?>%</div>
                                <div style="font-size:12px;color:var(--text-muted);"><?= (int)$myReward['hari_hadir'] ?> Hadir, <?= (int)$myReward['hari_terlambat'] ?> Terlambat</div>
                            </div>
                        </div>
                        <div class="stat-card" style="box-shadow:none;border:1px solid var(--border);">
                            <div class="stat-info">
                                <div class="stat-label">Skor Penjualan &amp; Review</div>
                                <div class="stat-number"><?= number_format($myReward['skor_penjualan'], 1) ?> / <?= number_format($myReward['skor_review'], 1) ?></div>
                                <div style="font-size:12px;color:var(--text-muted);">Rating: <?= number_format($myReward['rata_rating'], 1) ?> (<?= (int)$myReward['jumlah_review'] ?> rev)</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background:var(--surface-blue);color:var(--primary);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalCustomers ?></div>
                        <div class="stat-label">Total Customer</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:#FEF3C7;color:var(--warning);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalNewRequests ?></div>
                        <div class="stat-label">Pengajuan Baru</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:#DBEAFE;color:#2563EB;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalProcessing ?></div>
                        <div class="stat-label">Sedang Diproses</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:#F0FDF4;color:var(--success);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalCompleted ?></div>
                        <div class="stat-label">Transaksi Selesai</div>
                    </div>
                </div>
            </div>

            <!-- Recent Purchase Requests -->
            <div class="card">
                <div class="card-header">
                    <h3 class="headline-sm">Pengajuan Terbaru</h3>
                    <a href="/sales/purchases.php" class="btn btn-secondary btn-sm">Lihat Semua</a>
                </div>
                <div class="card-body">
                    <?php if (empty($recentPurchases)): ?>
                    <div class="empty-state">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#CBD5E1" stroke-width="1.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/></svg>
                        <p>Belum ada pengajuan pembelian.</p>
                    </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Customer</th>
                                    <th>Kendaraan</th>
                                    <th>Tanggal</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentPurchases as $pr): ?>
                                <tr>
                                    <td><?= e($pr['customer_name']) ?></td>
                                    <td><strong><?= e($pr['brand_name']) ?></strong> <?= e($pr['vehicle_name']) ?></td>
                                    <td><?= date('d M Y', strtotime($pr['created_at'])) ?></td>
                                    <td>
                                        <span class="badge badge-<?= $statusColors[$pr['status']] ?? 'info' ?>">
                                            <?= e($statusLabels[$pr['status']] ?? $pr['status']) ?>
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
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

