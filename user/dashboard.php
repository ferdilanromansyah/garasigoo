<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$user = current_user();
$userId = $user['id'];

// Stats
$purchaseCount = db()->prepare("SELECT COUNT(*) FROM purchase_requests WHERE user_id = ?");
$purchaseCount->execute([$userId]);
$totalPurchases = $purchaseCount->fetchColumn();

$tradeInCount = db()->prepare("SELECT COUNT(*) FROM trade_ins WHERE user_id = ?");
$tradeInCount->execute([$userId]);
$totalTradeIns = $tradeInCount->fetchColumn();

$serviceCount = db()->prepare("SELECT COUNT(*) FROM service_bookings WHERE user_id = ?");
$serviceCount->execute([$userId]);
$totalServices = $serviceCount->fetchColumn();

$transactionCount = db()->prepare("SELECT COUNT(*) FROM transactions WHERE user_id = ?");
$transactionCount->execute([$userId]);
$totalTransactions = $transactionCount->fetchColumn();

// Recent purchase requests
$recentPurchases = db()->prepare("SELECT pr.*, v.name AS vehicle_name, b.name AS brand_name FROM purchase_requests pr JOIN vehicles v ON pr.vehicle_id = v.id JOIN brands b ON v.brand_id = b.id WHERE pr.user_id = ? ORDER BY pr.created_at DESC LIMIT 5");
$recentPurchases->execute([$userId]);
$recentPurchases = $recentPurchases->fetchAll();

$pageTitle = 'Dashboard';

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

$sidebarTitle = 'User Panel';
$sidebarMenu = [
    ['url' => '/user/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/user/simulations.php', 'label' => 'Simulasi Saya', 'icon' => 'percent'],
    ['url' => '/user/purchases.php', 'label' => 'Pengajuan Pembelian', 'icon' => 'cart'],
    ['url' => '/user/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/user/service-bookings.php', 'label' => 'Booking Servis', 'icon' => 'wrench'],
    ['url' => '/user/profile.php', 'label' => 'Profil', 'icon' => 'user'],
];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>
        
        <div class="dashboard-content">
            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background:var(--surface-blue);color:var(--primary);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalPurchases ?></div>
                        <div class="stat-label">Pengajuan Pembelian</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:#F0FDF4;color:var(--success);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 3h5v5"/><path d="M8 21H3v-5"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalTradeIns ?></div>
                        <div class="stat-label">Trade-In</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:#FFFBEB;color:var(--warning);">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalServices ?></div>
                        <div class="stat-label">Booking Servis</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:#F5F3FF;color:#7C3AED;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?= $totalTransactions ?></div>
                        <div class="stat-label">Transaksi</div>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card" style="margin-bottom:24px;">
                <div class="card-header">
                    <h3 class="headline-sm">Aksi Cepat</h3>
                </div>
                <div class="card-body">
                    <div class="quick-actions">
                        <a href="/public/vehicles.php" class="quick-action-btn">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            Cari Kendaraan
                        </a>
                        <a href="/public/credit-simulation.php" class="quick-action-btn">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                            Simulasi Kredit
                        </a>
                        <a href="/public/insurance-simulation.php" class="quick-action-btn">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                            Simulasi Asuransi
                        </a>
                    </div>
                </div>
            </div>

            <!-- Recent Purchase Requests -->
            <div class="card">
                <div class="card-header">
                    <h3 class="headline-sm">Pengajuan Terbaru</h3>
                    <?php if ($totalPurchases > 0): ?>
                    <a href="/user/purchases.php" class="btn btn-secondary btn-sm">Lihat Semua</a>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <?php if (empty($recentPurchases)): ?>
                    <div class="empty-state">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#CBD5E1" stroke-width="1.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
                        <p>Belum ada pengajuan pembelian.</p>
                        <a href="/public/vehicles.php" class="btn btn-primary btn-sm">Lihat Katalog</a>
                    </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Kendaraan</th>
                                    <th>Tanggal</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentPurchases as $pr): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($pr['brand_name']) ?></strong> <?= e($pr['vehicle_name']) ?>
                                    </td>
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

