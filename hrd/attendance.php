<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('hrd');

$pdo = db();
$hrdId = (int)current_user()['id'];
$validStatuses = ['hadir', 'terlambat', 'izin', 'sakit', 'alpha'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $salesId = (int)($_POST['sales_id'] ?? 0);
    $tanggal = trim($_POST['tanggal'] ?? '');
    $status = $_POST['status'] ?? '';
    $jamMasuk = trim($_POST['jam_masuk'] ?? '') ?: null;
    $jamPulang = trim($_POST['jam_pulang'] ?? '') ?: null;
    $keterangan = mb_substr(trim($_POST['keterangan'] ?? ''), 0, 255);

    // Verify sales user exists
    $chkSales = $pdo->prepare("SELECT id, name FROM users WHERE id = ? AND role = 'sales'");
    $chkSales->execute([$salesId]);
    $salesUser = $chkSales->fetch();

    if (!$salesUser) {
        flash('error', 'Sales tidak valid.');
    } elseif (!validate_date($tanggal)) {
        flash('error', 'Tanggal tidak valid.');
    } elseif (!in_array($status, $validStatuses, true)) {
        flash('error', 'Status presensi tidak valid.');
    } else {
        if ($jamMasuk && strlen($jamMasuk) === 5) $jamMasuk .= ':00';
        if ($jamPulang && strlen($jamPulang) === 5) $jamPulang .= ':00';
        if (in_array($status, ['izin', 'sakit', 'alpha'], true)) {
            $jamMasuk = null;
            $jamPulang = null;
        }

        $existingStmt = $pdo->prepare("SELECT id, status FROM sales_attendance WHERE sales_id = ? AND tanggal = ?");
        $existingStmt->execute([$salesId, $tanggal]);
        $existing = $existingStmt->fetch();

        if ($existing) {
            $upd = $pdo->prepare("UPDATE sales_attendance SET jam_masuk = ?, jam_pulang = ?, status = ?, keterangan = ?, updated_at = NOW() WHERE id = ?");
            $upd->execute([$jamMasuk, $jamPulang, $status, $keterangan, $existing['id']]);
            log_activity($hrdId, 'update', 'sales_attendance', $existing['id'], "HRD koreksi presensi {$salesUser['name']} ({$tanggal}): {$existing['status']} -> {$status}");
            flash('success', "Presensi {$salesUser['name']} tanggal {$tanggal} berhasil diperbarui.");
        } else {
            $ins = $pdo->prepare("INSERT INTO sales_attendance (sales_id, tanggal, jam_masuk, jam_pulang, status, keterangan, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $ins->execute([$salesId, $tanggal, $jamMasuk, $jamPulang, $status, $keterangan]);
            $newId = $pdo->lastInsertId();
            log_activity($hrdId, 'create', 'sales_attendance', $newId, "HRD input presensi {$salesUser['name']} ({$tanggal}): {$status}");
            flash('success', "Presensi {$salesUser['name']} tanggal {$tanggal} berhasil disimpan.");
        }
    }
    $redirMonth = validate_date($tanggal) ? substr($tanggal, 0, 7) : date('Y-m');
    redirect('/hrd/attendance.php?month=' . urlencode($redirMonth));
}

$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$filterSales = (int)($_GET['sales_id'] ?? 0);
$mStart = $month . '-01';
$mEnd = date('Y-m-t', strtotime($mStart));

$salesUsers = $pdo->query("SELECT id, name, email FROM users WHERE role = 'sales' ORDER BY name ASC")->fetchAll();

$sql = "
    SELECT sa.*, u.name AS sales_name
    FROM sales_attendance sa
    JOIN users u ON sa.sales_id = u.id
    WHERE sa.tanggal BETWEEN ? AND ?
";
$params = [$mStart, $mEnd];
if ($filterSales > 0) {
    $sql .= " AND sa.sales_id = ?";
    $params[] = $filterSales;
}
$sql .= " ORDER BY sa.tanggal DESC, u.name ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll();

$attBadgeMap = [
    'hadir' => ['Hadir', 'badge-success'],
    'terlambat' => ['Terlambat', 'badge-warning'],
    'izin' => ['Izin', 'badge-info'],
    'sakit' => ['Sakit', 'badge-info'],
    'alpha' => ['Alpha', 'badge-danger'],
];

$pageTitle = 'Kelola Presensi Sales';
$breadcrumbs = [
    ['label' => 'Dashboard HRD', 'url' => '/hrd/dashboard.php'],
    ['label' => 'Presensi', 'url' => ''],
];
$sidebarTitle = 'HRD Panel';
$sidebarMenu = hrd_sidebar_menu();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="dashboard-content">
            <div class="card mb-4">
                <div class="card-header">
                    <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Input / Koreksi Presensi Sales</h3>
                </div>
                <div class="card-body">
                    <form method="POST" action="" class="report-filter-form">
                        <?= csrf_field() ?>
                        <div class="form-group">
                            <label class="form-label" for="att_sales_id">Sales</label>
                            <select id="att_sales_id" name="sales_id" class="form-control" required>
                                <option value="">-- Pilih Sales --</option>
                                <?php foreach ($salesUsers as $su): ?>
                                    <option value="<?= (int)$su['id'] ?>"><?= e($su['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="att_tanggal">Tanggal</label>
                            <input type="date" id="att_tanggal" name="tanggal" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="att_status">Status</label>
                            <select id="att_status" name="status" class="form-control" required>
                                <option value="hadir">Hadir</option>
                                <option value="terlambat">Terlambat</option>
                                <option value="izin">Izin</option>
                                <option value="sakit">Sakit</option>
                                <option value="alpha">Alpha</option>
                            </select>
                        </div>
                        <div class="form-group" style="min-width:120px;">
                            <label class="form-label" for="att_masuk">Jam Masuk</label>
                            <input type="time" id="att_masuk" name="jam_masuk" class="form-control" value="08:30">
                        </div>
                        <div class="form-group" style="min-width:120px;">
                            <label class="form-label" for="att_pulang">Jam Pulang</label>
                            <input type="time" id="att_pulang" name="jam_pulang" class="form-control" value="17:00">
                        </div>
                        <div class="form-group" style="flex:1;min-width:180px;">
                            <label class="form-label" for="att_ket">Keterangan</label>
                            <input type="text" id="att_ket" name="keterangan" class="form-control" maxlength="255" placeholder="Catatan koreksi / izin / sakit">
                        </div>
                        <div class="form-group">
                            <button type="submit" class="btn btn-primary">Simpan Presensi</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="report-filter-card">
                <form method="GET" class="report-filter-form">
                    <div class="form-group">
                        <label class="form-label" for="filter_month">Bulan</label>
                        <input type="month" id="filter_month" name="month" class="form-control" value="<?= e($month) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="filter_sales">Filter Sales</label>
                        <select id="filter_sales" name="sales_id" class="form-control">
                            <option value="0">Semua Sales</option>
                            <?php foreach ($salesUsers as $su): ?>
                                <option value="<?= (int)$su['id'] ?>" <?= $filterSales === (int)$su['id'] ? 'selected' : '' ?>><?= e($su['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a href="/hrd/attendance.php" class="btn btn-secondary">Reset</a>
                    </div>
                </form>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Daftar Presensi Bulan <?= e(date('M Y', strtotime($mStart))) ?></h3>
                </div>
                <div class="card-body">
                    <?php if (empty($records)): ?>
                        <div class="empty-state-box">
                            <h4>Tidak ada data presensi pada periode ini</h4>
                            <p>Gunakan formulir di atas untuk mencatat atau mengoreksi presensi sales.</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Nama Sales</th>
                                        <th>Jam Masuk</th>
                                        <th>Jam Pulang</th>
                                        <th>Status</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($records as $r): ?>
                                        <?php $bm = $attBadgeMap[$r['status']] ?? [ucfirst($r['status']), 'badge-primary']; ?>
                                        <tr>
                                            <td><strong><?= e(date('d M Y', strtotime($r['tanggal']))) ?></strong></td>
                                            <td><?= e($r['sales_name']) ?></td>
                                            <td><?= $r['jam_masuk'] ? e(substr($r['jam_masuk'], 0, 5)) . ' WIB' : '-' ?></td>
                                            <td><?= $r['jam_pulang'] ? e(substr($r['jam_pulang'], 0, 5)) . ' WIB' : '-' ?></td>
                                            <td><span class="badge <?= e($bm[1]) ?>"><?= e($bm[0]) ?></span></td>
                                            <td><?= e($r['keterangan'] ?: '-') ?></td>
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
