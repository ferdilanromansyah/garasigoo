<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$pdo = db();
$salesId = (int)current_user()['id'];
$today = date('Y-m-d');
$settings = get_reward_settings($pdo);
$jamBatas = $settings['jam_batas_masuk'] ?? '09:00:00';

// Fetch today's attendance
$stmtToday = $pdo->prepare("SELECT * FROM sales_attendance WHERE sales_id = ? AND tanggal = ?");
$stmtToday->execute([$salesId, $today]);
$todayAtt = $stmtToday->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $serverTime = date('H:i:s');
    $serverDate = date('Y-m-d');

    if ($action === 'check_in') {
        $stmtCheck = $pdo->prepare("SELECT id FROM sales_attendance WHERE sales_id = ? AND tanggal = ?");
        $stmtCheck->execute([$salesId, $serverDate]);
        if ($stmtCheck->fetch()) {
            flash('error', 'Anda sudah melakukan absen masuk hari ini.');
        } else {
            $status = ($serverTime > $jamBatas) ? 'terlambat' : 'hadir';
            $stmtIns = $pdo->prepare("INSERT INTO sales_attendance (sales_id, tanggal, jam_masuk, status, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())");
            $stmtIns->execute([$salesId, $serverDate, $serverTime, $status]);
            $attId = $pdo->lastInsertId();
            log_activity($salesId, 'check_in', 'sales_attendance', $attId, "Absen masuk pukul {$serverTime} ({$status})");
            flash('success', 'Absen masuk berhasil dicatat pukul ' . substr($serverTime, 0, 5) . ' WIB (' . ucfirst($status) . ').');
        }
        redirect('/sales/attendance.php');
    } elseif ($action === 'check_out') {
        if (!$todayAtt || empty($todayAtt['jam_masuk'])) {
            flash('error', 'Anda belum melakukan absen masuk hari ini.');
        } elseif (!empty($todayAtt['jam_pulang'])) {
            flash('error', 'Anda sudah melakukan absen pulang hari ini.');
        } else {
            $stmtUpd = $pdo->prepare("UPDATE sales_attendance SET jam_pulang = ?, updated_at = NOW() WHERE id = ? AND sales_id = ?");
            $stmtUpd->execute([$serverTime, $todayAtt['id'], $salesId]);
            log_activity($salesId, 'check_out', 'sales_attendance', $todayAtt['id'], "Absen pulang pukul {$serverTime}");
            flash('success', 'Absen pulang berhasil dicatat pukul ' . substr($serverTime, 0, 5) . ' WIB.');
        }
        redirect('/sales/attendance.php');
    }
}

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$mStart = $month . '-01';
$mEnd = date('Y-m-t', strtotime($mStart));

$histStmt = $pdo->prepare("SELECT * FROM sales_attendance WHERE sales_id = ? AND tanggal BETWEEN ? AND ? ORDER BY tanggal DESC");
$histStmt->execute([$salesId, $mStart, $mEnd]);
$history = $histStmt->fetchAll();

$attBadgeMap = [
    'hadir' => ['Hadir', 'badge-success'],
    'terlambat' => ['Terlambat', 'badge-warning'],
    'izin' => ['Izin', 'badge-info'],
    'sakit' => ['Sakit', 'badge-info'],
    'alpha' => ['Alpha', 'badge-danger'],
];

$pageTitle = 'Presensi Sales';
$breadcrumbs = [
    ['label' => 'Dashboard Sales', 'url' => '/sales/dashboard.php'],
    ['label' => 'Presensi', 'url' => ''],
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
    ['url' => '/sales/attendance.php', 'label' => 'Presensi', 'icon' => 'clock'],
];

require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="dashboard-content">
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Presensi Hari Ini (<?= e(date('d M Y')) ?>)</h3>
                        <small style="color:var(--text-muted);">Jam batas masuk: <?= e(substr($jamBatas, 0, 5)) ?> WIB (waktu dicatat dari server)</small>
                    </div>
                    <div class="report-period-pill">Waktu Server: <?= e(date('H:i')) ?> WIB</div>
                </div>
                <div class="card-body">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-4">
                        <div>
                            <?php if ($todayAtt): ?>
                                <?php $bm = $attBadgeMap[$todayAtt['status']] ?? [ucfirst($todayAtt['status']), 'badge-primary']; ?>
                                <div style="margin-bottom:8px;">
                                    Status Hari Ini: <span class="badge <?= e($bm[1]) ?>"><?= e($bm[0]) ?></span>
                                </div>
                                <div style="font-size:14px;color:var(--text);">
                                    Jam Masuk: <strong><?= $todayAtt['jam_masuk'] ? e(substr($todayAtt['jam_masuk'], 0, 5)) . ' WIB' : '-' ?></strong>
                                    &nbsp;&bull;&nbsp;
                                    Jam Pulang: <strong><?= $todayAtt['jam_pulang'] ? e(substr($todayAtt['jam_pulang'], 0, 5)) . ' WIB' : '-' ?></strong>
                                </div>
                            <?php else: ?>
                                <div style="font-size:14px;color:var(--text-muted);">Anda belum melakukan absen masuk hari ini.</div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex gap-3 flex-wrap">
                            <form method="POST" action="">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="check_in">
                                <button type="submit" class="btn btn-primary" <?= $todayAtt ? 'disabled' : '' ?>>
                                    Absen Masuk
                                </button>
                            </form>
                            <form method="POST" action="">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="check_out">
                                <button type="submit" class="btn btn-secondary" <?= (!$todayAtt || empty($todayAtt['jam_masuk']) || !empty($todayAtt['jam_pulang'])) ? 'disabled' : '' ?>>
                                    Absen Pulang
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Riwayat Presensi Saya</h3>
                    <form method="GET" class="d-flex gap-2 align-items-center">
                        <input type="month" name="month" class="form-control" value="<?= e($month) ?>" style="width:auto;">
                        <button type="submit" class="btn btn-secondary btn-sm">Tampilkan</button>
                    </form>
                </div>
                <div class="card-body">
                    <?php if (empty($history)): ?>
                        <div class="empty-state-box">
                            <h4>Belum ada catatan presensi pada bulan ini</h4>
                            <p>Silakan lakukan Absen Masuk setiap hari kerja.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Jam Masuk</th>
                                        <th>Jam Pulang</th>
                                        <th>Status</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $h): ?>
                                        <?php $bm = $attBadgeMap[$h['status']] ?? [ucfirst($h['status']), 'badge-primary']; ?>
                                        <tr>
                                            <td><strong><?= e(date('d M Y', strtotime($h['tanggal']))) ?></strong></td>
                                            <td><?= $h['jam_masuk'] ? e(substr($h['jam_masuk'], 0, 5)) . ' WIB' : '-' ?></td>
                                            <td><?= $h['jam_pulang'] ? e(substr($h['jam_pulang'], 0, 5)) . ' WIB' : '-' ?></td>
                                            <td><span class="badge <?= e($bm[1]) ?>"><?= e($bm[0]) ?></span></td>
                                            <td><?= e($h['keterangan'] ?: '-') ?></td>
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
