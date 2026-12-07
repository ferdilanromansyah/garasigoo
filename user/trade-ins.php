<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
$user_id = current_user()['id'];

$stmt = $pdo->prepare("SELECT * FROM trade_ins WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$trade_ins = $stmt->fetchAll();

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
            <h1 class="h3">Pengajuan Trade-In</h1>
            <a href="/user/trade-in-create.php" class="btn btn-primary">Ajukan Trade-In</a>
        </div>
        
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="card">
            <div class="card-body">
                <?php if (empty($trade_ins)): ?>
                    <div class="empty-state text-center py-5">
                        <i class="icon-swap icon-3x mb-3 text-muted"></i>
                        <p class="text-muted">Belum ada pengajuan tukar tambah.</p>
                        <a href="/user/trade-in-create.php" class="btn btn-outline-primary mt-2">Buat Pengajuan</a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Merek & Model</th>
                                    <th>Tahun</th>
                                    <th>Estimasi Harga</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($trade_ins as $t): ?>
                                    <tr>
                                        <td><?= e(date('d/m/Y', strtotime($t['created_at']))) ?></td>
                                        <td><strong><?= e($t['brand']) ?></strong><br><?= e($t['vehicle_name']) ?></td>
                                        <td><?= e($t['year']) ?></td>
                                        <td><?= format_rupiah($t['estimated_price']) ?></td>
                                        <td>
                                            <?php
                                            $badgeClass = 'badge-secondary';
                                            if ($t['status'] == 'submitted' || $t['status'] == 'pending') $badgeClass = 'badge-warning';
                                            elseif ($t['status'] == 'inspection' || $t['status'] == 'valuation') $badgeClass = 'badge-info';
                                            elseif ($t['status'] == 'appraised' || $t['status'] == 'approved' || $t['status'] == 'completed') $badgeClass = 'badge-success';
                                            elseif ($t['status'] == 'rejected') $badgeClass = 'badge-danger';
                                            ?>
                                            <span class="badge <?= $badgeClass ?>"><?= e(ucfirst($t['status'])) ?></span>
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
