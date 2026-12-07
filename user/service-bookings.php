<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
$user_id = current_user()['id'];

$stmt = $pdo->prepare("SELECT * FROM service_bookings WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$bookings = $stmt->fetchAll();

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
            <h1 class="h3">Booking Servis</h1>
            <a href="/user/service-booking-create.php" class="btn btn-primary">Booking Baru</a>
        </div>
        
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="card">
            <div class="card-body">
                <?php if (empty($bookings)): ?>
                    <div class="empty-state text-center py-5">
                        <i class="icon-wrench icon-3x mb-3 text-muted"></i>
                        <p class="text-muted">Belum ada jadwal servis.</p>
                        <a href="/user/service-booking-create.php" class="btn btn-outline-primary mt-2">Buat Booking</a>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Tgl Pengajuan</th>
                                    <th>Kendaraan</th>
                                    <th>Jenis Servis</th>
                                    <th>Jadwal Servis</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $b): ?>
                                    <tr>
                                        <td><?= e(date('d/m/Y', strtotime($b['created_at']))) ?></td>
                                        <td>
                                            <strong><?= e($b['vehicle_brand'] . ' ' . $b['vehicle_model']) ?></strong>
                                            <?php if ($b['license_plate']): ?><br><small class="text-muted"><?= e($b['license_plate']) ?></small><?php endif; ?>
                                        </td>
                                        <td><?= e($b['service_type']) ?></td>
                                        <td><strong><?= e(date('d/m/Y', strtotime($b['service_date']))) ?></strong></td>
                                        <td>
                                            <?php
                                            $badgeClass = 'badge-secondary';
                                            if ($b['status'] == 'pending' || $b['status'] == 'submitted') $badgeClass = 'badge-warning';
                                            elseif ($b['status'] == 'confirmed') $badgeClass = 'badge-primary';
                                            elseif ($b['status'] == 'completed') $badgeClass = 'badge-success';
                                            elseif ($b['status'] == 'cancelled') $badgeClass = 'badge-danger';
                                            ?>
                                            <span class="badge <?= $badgeClass ?>"><?= e(ucfirst($b['status'])) ?></span>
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
