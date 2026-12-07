<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
$user_id = current_user()['id'];

$stmt = $pdo->prepare("SELECT pr.*, v.name as vehicle_name, v.price, b.name as brand_name 
                       FROM purchase_requests pr 
                       JOIN vehicles v ON pr.vehicle_id = v.id 
                       JOIN brands b ON v.brand_id = b.id 
                       WHERE pr.user_id = ? 
                       ORDER BY pr.created_at DESC");
$stmt->execute([$user_id]);
$purchases = $stmt->fetchAll();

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
        <div class="dashboard-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h1 class="h3">Pengajuan Pembelian</h1>
            <a href="/vehicles.php" class="btn btn-primary">Ajukan Pembelian Baru</a>
        </div>
        
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="card">
            <div class="card-body">
                <?php if (empty($purchases)): ?>
                    <div class="empty-state text-center py-5">
                        <i class="icon-cart icon-3x mb-3 text-muted"></i>
                        <p class="text-muted">Belum ada pengajuan pembelian.</p>
                        <a href="/vehicles.php" class="btn btn-outline-primary mt-2">Cari Kendaraan</a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Kendaraan</th>
                                    <th>DP</th>
                                    <th>Tenor & Cicilan</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($purchases as $p): ?>
                                    <tr>
                                        <td><?= e(date('d/m/Y H:i', strtotime($p['created_at']))) ?></td>
                                        <td>
                                            <strong><?= e($p['brand_name']) ?> <?= e($p['vehicle_name']) ?></strong><br>
                                            <small class="text-muted"><?= format_rupiah($p['price']) ?></small>
                                        </td>
                                        <td><?= format_rupiah($p['dp']) ?></td>
                                        <td>
                                            <?php if ($p['tenor']): ?>
                                                <?= e($p['tenor']) ?> Bulan<br>
                                                <small class="text-muted"><?= format_rupiah($p['monthly_installment']) ?>/bln</small>
                                            <?php else: ?>
                                                Cash
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php
                                            $badgeClass = 'badge-secondary';
                                            if ($p['status'] == 'pending') $badgeClass = 'badge-warning';
                                            elseif ($p['status'] == 'approved') $badgeClass = 'badge-success';
                                            elseif ($p['status'] == 'rejected' || $p['status'] == 'cancelled') $badgeClass = 'badge-danger';
                                            ?>
                                            <span class="badge <?= $badgeClass ?>"><?= e(ucfirst($p['status'])) ?></span>
                                        </td>
                                        <td>
                                            <a href="/user/purchase-detail.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary">Detail</a>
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
