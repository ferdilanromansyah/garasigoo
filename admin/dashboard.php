<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('admin');

// Stats
$totalVehicles = db()->query("SELECT COUNT(*) FROM vehicles")->fetchColumn();
$totalUsers = db()->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$totalSales = db()->query("SELECT COUNT(*) FROM users WHERE role = 'sales'")->fetchColumn();
$totalCustomers = db()->query("SELECT COUNT(DISTINCT user_id) FROM purchase_requests")->fetchColumn();
$totalTransactions = db()->query("SELECT COUNT(*) FROM transactions")->fetchColumn();
$totalRequests = db()->query("SELECT COUNT(*) FROM purchase_requests")->fetchColumn();
$totalAvailable = db()->query("SELECT COUNT(*) FROM vehicles WHERE status = 'tersedia'")->fetchColumn();
$totalBrands = db()->query("SELECT COUNT(*) FROM brands WHERE status = 'active'")->fetchColumn();

// Top Brand (1 Year)
$saleDateExpr = sale_date_sql('pr');
$topBrandStmt = db()->prepare("
    SELECT b.name AS brand_name, COUNT(*) AS units, COALESCE(SUM(v.price), 0) AS nilai
    FROM purchase_requests pr
    JOIN vehicles v ON pr.vehicle_id = v.id
    JOIN brands b ON v.brand_id = b.id
    WHERE pr.status = 'completed' AND DATE({$saleDateExpr}) BETWEEN ? AND ?
    GROUP BY b.id, b.name
    ORDER BY units DESC, nilai DESC
    LIMIT 1
");
$topBrandStmt->execute([date('Y-m-d', strtotime('-1 year')), date('Y-m-d')]);
$topBrand = $topBrandStmt->fetch();

// Recent transactions
$recentTx = db()->query("SELECT t.*, u.name AS customer_name, v.name AS vehicle_name, s.name AS sales_name FROM transactions t JOIN users u ON t.user_id = u.id JOIN vehicles v ON t.vehicle_id = v.id LEFT JOIN users s ON t.sales_id = s.id ORDER BY t.created_at DESC LIMIT 5")->fetchAll();

$pageTitle = 'Dashboard Admin';

$txStatusLabels = [
    'pending' => 'Pending',
    'paid' => 'Dibayar',
    'completed' => 'Selesai',
    'cancelled' => 'Dibatalkan',
];

$txStatusColors = [
    'pending' => 'warning',
    'paid' => 'info',
    'completed' => 'success',
    'cancelled' => 'danger',
];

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

require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>
        
        <div class="dashboard-content">
            <!-- Quick Actions Toolbar -->
            <div class="dashboard-quick-bar">
                <div class="quick-bar-left">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
                    <span>Aksi Cepat Admin</span>
                </div>
                <div class="quick-bar-actions">
                    <a href="/admin/vehicles/create.php" class="quick-btn primary">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Tambah Kendaraan
                    </a>
                    <a href="/admin/users/create.php" class="quick-btn">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                        Tambah User
                    </a>
                    <a href="/admin/promos/index.php" class="quick-btn">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>
                        Kelola Promo
                    </a>
                    <a href="/admin/reports/index.php" class="quick-btn">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                        Laporan Sistem
                    </a>
                </div>
            </div>

            <!-- Compact 8-Tile Stats Grid -->
            <div class="stats-grid-compact">
                <!-- 1. Total Kendaraan -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#EFF6FF;color:#2563EB;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalVehicles ?></div>
                        <div class="stat-label-compact">Total Kendaraan</div>
                    </div>
                </div>

                <!-- 2. Kendaraan Tersedia -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#ECFDF5;color:#059669;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalAvailable ?></div>
                        <div class="stat-label-compact">Unit Tersedia</div>
                    </div>
                </div>

                <!-- 3. Total Pengajuan -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#EEF2FF;color:#4F46E5;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalRequests ?></div>
                        <div class="stat-label-compact">Total Pengajuan</div>
                    </div>
                </div>

                <!-- 4. Total Transaksi -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#FAF5FF;color:#7C3AED;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalTransactions ?></div>
                        <div class="stat-label-compact">Total Transaksi</div>
                    </div>
                </div>

                <!-- 5. Total Users -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#F0FDFA;color:#0D9488;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalUsers ?></div>
                        <div class="stat-label-compact">Total User</div>
                    </div>
                </div>

                <!-- 6. Total Sales -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#FFFBEB;color:#D97706;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalSales ?></div>
                        <div class="stat-label-compact">Total Sales</div>
                    </div>
                </div>

                <!-- 7. Total Customer Unik -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#FFF1F2;color:#E11D48;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalCustomers ?></div>
                        <div class="stat-label-compact">Customer Unik</div>
                    </div>
                </div>

                <!-- 8. Merek Aktif -->
                <div class="stat-card-compact">
                    <div class="stat-icon-compact" style="background:#F0F9FF;color:#0284C7;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 01-2.83 0L2 12V2h10l8.59 8.59a2 2 0 010 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact"><?= (int)$totalBrands ?></div>
                        <div class="stat-label-compact">Merek Aktif</div>
                    </div>
                </div>

                <!-- 9. Merek Terlaris (Link ke Fitur 2) -->
                <a href="/admin/reports/top-brands-1-year.php" class="stat-card-compact" style="text-decoration:none;border-color:var(--primary);">
                    <div class="stat-icon-compact" style="background:var(--surface-blue);color:var(--primary);">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                    </div>
                    <div class="stat-info-compact">
                        <div class="stat-number-compact" style="font-size:16px;"><?= $topBrand ? e($topBrand['brand_name']) : '-' ?></div>
                        <div class="stat-label-compact">Merek Terlaris (<?= $topBrand ? (int)$topBrand['units'] . ' unit' : '0' ?>) &rarr;</div>
                    </div>
                </a>
            </div>

            <!-- Recent Transactions -->
            <div class="card">
                <div class="card-header" style="padding:14px 18px;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <h3 class="headline-sm" style="font-size:16px;margin:0;">Transaksi Terbaru</h3>
                        <span class="badge badge-info badge-sm">5 Terakhir</span>
                    </div>
                    <a href="/admin/reports/index.php?tab=transactions" class="btn btn-sm btn-outline" style="font-size:12px;padding:4px 10px;">
                        Lihat Semua Transaksi &rarr;
                    </a>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($recentTx)): ?>
                    <div class="empty-state" style="padding:32px 16px;">
                        <p>Belum ada transaksi tercatat.</p>
                    </div>
                    <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table data-table-compact">
                            <thead>
                                <tr>
                                    <th style="min-width:130px;">No. Transaksi</th>
                                    <th style="min-width:130px;">Customer</th>
                                    <th style="min-width:180px;">Kendaraan</th>
                                    <th style="min-width:110px;">Sales</th>
                                    <th style="min-width:120px;">Total</th>
                                    <th style="min-width:90px;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentTx as $tx): ?>
                                <tr>
                                    <td><strong><?= e($tx['transaction_number']) ?></strong></td>
                                    <td><?= e($tx['customer_name']) ?></td>
                                    <td>
                                        <div class="text-truncate-cell" title="<?= e($tx['vehicle_name']) ?>">
                                            <?= e($tx['vehicle_name']) ?>
                                        </div>
                                    </td>
                                    <td><?= e($tx['sales_name'] ?? '-') ?></td>
                                    <td><strong><?= format_rupiah($tx['total_price']) ?></strong></td>
                                    <td>
                                        <span class="badge badge-<?= $txStatusColors[$tx['status']] ?? 'info' ?> badge-sm">
                                            <?= e($txStatusLabels[$tx['status']] ?? $tx['status']) ?>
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

