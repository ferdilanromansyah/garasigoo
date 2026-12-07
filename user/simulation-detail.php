<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

expire_old_simulations();

$pdo = db();
$user_id = (int)current_user()['id'];
$thread_code = trim($_GET['thread'] ?? '');

if (empty($thread_code)) {
    flash('error', 'Kode simulasi tidak valid.');
    redirect('/user/simulations.php');
}

// Fetch thread versions with ownership check (IDOR Protection)
$stmt = $pdo->prepare("
    SELECT cs.*, v.name AS vehicle_name, v.model AS vehicle_model, v.year AS vehicle_year, v.price AS vehicle_price, v.image AS vehicle_image,
           b.name AS brand_name,
           s.name AS sales_name, s.phone AS sales_phone, s.email AS sales_email,
           cp.name AS package_name
    FROM credit_simulations cs
    JOIN vehicles v ON cs.vehicle_id = v.id
    JOIN brands b ON v.brand_id = b.id
    LEFT JOIN users s ON cs.sales_id = s.id
    LEFT JOIN credit_packages cp ON cs.credit_package_id = cp.id
    WHERE cs.thread_code = ? AND cs.user_id = ?
    ORDER BY cs.id ASC
");
$stmt->execute([$thread_code, $user_id]);
$versions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($versions)) {
    flash('error', 'Thread simulasi tidak ditemukan atau Anda tidak memiliki hak akses.');
    redirect('/user/simulations.php');
}

$firstVersion = $versions[0];
$latestVersion = end($versions);
$isFinished = in_array($latestVersion['status'], ['disetujui', 'ditolak', 'kedaluwarsa']);
$canRespond = (!$isFinished && $latestVersion['pengirim_role'] === 'sales');

// Handle User Responses (Approve / Reject / Counter-Simulation)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'approve') {
        if (!$canRespond) {
            flash('error', 'Tindakan persetujuan tidak dapat dilakukan pada status simulasi saat ini.');
            redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        // Check whether user already has a 'lengkap' credit application for this vehicle
        $readyCreditApp = ca_get_ready_application($pdo, $user_id, (int)$latestVersion['vehicle_id']);
        if (!$readyCreditApp) {
            $q = http_build_query(array_filter([
                'vehicle_id' => (int)$latestVersion['vehicle_id'],
                'credit_package_id' => $latestVersion['credit_package_id'] ?: 'custom',
                'jenis_bunga' => $latestVersion['jenis_bunga'] ?: 'flat',
                'dp' => (float)$latestVersion['dp'],
                'tenor' => (int)$latestVersion['tenor'],
                'from_thread' => $thread_code,
            ], fn($v) => $v !== null && $v !== ''));
            flash('info', 'Sebelum menyetujui pengajuan kredit, lengkapi Data Aplikasi Kredit Anda terlebih dahulu.');
            redirect('/user/credit-application.php?' . $q);
        }

        // Snapshot latest version into purchase_requests & lock credit_application
        $calc = calculate_credit((float)$latestVersion['harga_otr'], (float)$latestVersion['dp'], (int)$latestVersion['tenor'], (float)$latestVersion['bunga_per_tahun'], $latestVersion['jenis_bunga']);

        $pdo->beginTransaction();
        try {
            $insPr = $pdo->prepare("
                INSERT INTO purchase_requests 
                (user_id, vehicle_id, sales_id, credit_package_id, credit_application_id, dp, tenor, interest_rate, jenis_bunga, monthly_installment, total_interest, total_payment, interest_percentage, principal_percentage, status, notes, created_at, updated_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, NOW(), NOW())
            ");
            $notesSnapshot = "Disetujui dari simulasi dua arah #" . $thread_code . " (Versi " . count($versions) . "). Catatan penawaran: " . ($latestVersion['catatan'] ?? '-');
            $insPr->execute([
                $user_id,
                $latestVersion['vehicle_id'],
                $latestVersion['sales_id'],
                $latestVersion['credit_package_id'],
                (int)$readyCreditApp['id'],
                $latestVersion['dp'],
                $latestVersion['tenor'],
                $latestVersion['bunga_per_tahun'],
                $latestVersion['jenis_bunga'],
                $latestVersion['cicilan_awal'],
                $latestVersion['total_bunga'],
                $latestVersion['total_bayar'],
                $calc['interest_percentage'],
                $calc['principal_percentage'],
                $notesSnapshot
            ]);
            $prId = (int)$pdo->lastInsertId();

            $pdo->prepare("UPDATE credit_applications SET status = 'terkunci', updated_at = NOW() WHERE id = ? AND user_id = ?")
                ->execute([(int)$readyCreditApp['id'], $user_id]);

            // Update all rows in thread to 'disetujui' and link purchase_request_id
            $updSim = $pdo->prepare("UPDATE credit_simulations SET status = 'disetujui', purchase_request_id = ? WHERE thread_code = ?");
            $updSim->execute([$prId, $thread_code]);

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            flash('error', 'Gagal memproses persetujuan simulasi.');
            redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        log_activity($user_id, 'approve_simulation', 'credit_simulations', $latestVersion['id'], "User approved simulation {$thread_code}, created purchase request #{$prId} with credit application #{$readyCreditApp['id']}");

        flash('success', 'Simulasi disetujui! Pengajuan pembelian resmi telah dibuat otomatis berdasarkan angka simulasi yang Anda sepakati.');
        redirect("/user/purchase-detail.php?id={$prId}");
    }

    if ($action === 'reject') {
        if (!$canRespond) {
            flash('error', 'Tindakan penolakan tidak dapat dilakukan.');
            redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        $rejectReason = mb_substr(trim($_POST['reject_reason'] ?? ''), 0, 500);

        // Update thread status to 'ditolak'
        $updSim = $pdo->prepare("UPDATE credit_simulations SET status = 'ditolak' WHERE thread_code = ?");
        $updSim->execute([$thread_code]);

        // Insert log row or update latest notes if provided
        log_activity($user_id, 'reject_simulation', 'credit_simulations', $latestVersion['id'], "User rejected simulation {$thread_code}. Alasan: " . ($rejectReason ?: '-'));

        flash('info', 'Penawaran simulasi sales telah ditolak.');
        redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
    }

    if ($action === 'counter') {
        if ($isFinished) {
            flash('error', 'Thread simulasi sudah ditutup.');
            redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        $dp = (float)($_POST['dp'] ?? 0);
        $tenor = (int)($_POST['tenor'] ?? 0);
        $rate = (float)($_POST['bunga'] ?? 0);
        $scheme = $_POST['jenis_bunga'] ?? 'flat';
        $creditPackageId = !empty($_POST['credit_package_id']) ? (int)$_POST['credit_package_id'] : null;
        $notes = mb_substr(trim($_POST['catatan'] ?? ''), 0, 1000);

        $price = (float)$firstVersion['harga_otr'];

        if ($dp < 0 || $dp >= $price || $tenor <= 0 || $rate < 0 || !in_array($scheme, ['flat', 'anuitas', 'sliding'])) {
            flash('error', 'Parameter simulasi tandingan tidak valid.');
            redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        // Server recalculation
        $calc = calculate_credit($price, $dp, $tenor, $rate, $scheme);
        if (!$calc['valid']) {
            flash('error', 'Gagal menghitung simulasi kredit.');
            redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        $insCounter = $pdo->prepare("
            INSERT INTO credit_simulations 
            (vehicle_id, user_id, sales_id, parent_id, thread_code, pengirim_role, jenis_bunga, credit_package_id, harga_otr, dp, plafon, tenor, bunga_per_tahun, cicilan_awal, cicilan_akhir, total_bunga, total_bayar, catatan, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 'user', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'terkirim', NOW(), NOW())
        ");
        $insCounter->execute([
            $firstVersion['vehicle_id'],
            $user_id,
            $latestVersion['sales_id'],
            $latestVersion['id'],
            $thread_code,
            $scheme,
            $creditPackageId,
            $price,
            $dp,
            $calc['principal'],
            $tenor,
            $rate,
            $calc['first_installment'],
            $calc['last_installment'],
            $calc['total_interest'],
            $calc['total_payment'],
            $notes
        ]);

        $newId = (int)$pdo->lastInsertId();
        log_activity($user_id, 'counter_simulation', 'credit_simulations', $newId, "User submitted counter-simulation for thread {$thread_code}");

        flash('success', 'Simulasi tandingan berhasil dikirimkan ke konsultan sales!');
        redirect("/user/simulation-detail.php?thread=" . urlencode($thread_code));
    }
}

// Fetch active credit packages for counter form
$pkgStmt = $pdo->prepare("SELECT * FROM credit_packages WHERE status = 'active' ORDER BY tenor ASC, interest_rate ASC");
$pkgStmt->execute();
$credit_packages = $pkgStmt->fetchAll(PDO::FETCH_ASSOC);

$sidebarTitle = 'User Panel';
$sidebarMenu = [
    ['url' => '/user/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/user/simulations.php', 'label' => 'Simulasi Saya', 'icon' => 'percent'],
    ['url' => '/user/purchases.php', 'label' => 'Pengajuan Pembelian', 'icon' => 'cart'],
    ['url' => '/user/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/user/service-bookings.php', 'label' => 'Booking Servis', 'icon' => 'wrench'],
    ['url' => '/user/profile.php', 'label' => 'Profil', 'icon' => 'user'],
];
$pageTitle = 'Timeline Simulasi #' . $thread_code;
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.sim-detail-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
}
.sim-veh-summary-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    padding: 20px;
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}
.sim-veh-left {
    display: flex;
    align-items: center;
    gap: 16px;
}
.sim-veh-thumb-sm {
    width: 80px;
    height: 60px;
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--surface-low);
    border: 1px solid var(--border);
    flex-shrink: 0;
}
.sim-veh-thumb-sm img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

/* Timeline & Bubble Styling */
.timeline-container {
    position: relative;
    padding-left: 28px;
    margin-bottom: 32px;
}
.timeline-container::before {
    content: '';
    position: absolute;
    left: 8px;
    top: 14px;
    bottom: 14px;
    width: 2px;
    background: var(--border-strong);
}
.timeline-item {
    position: relative;
    margin-bottom: 28px;
}
.timeline-item:last-child {
    margin-bottom: 0;
}
.timeline-marker {
    position: absolute;
    left: -28px;
    top: 16px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: var(--white);
    border: 3px solid var(--primary);
    z-index: 2;
}
.timeline-item.by-sales .timeline-marker {
    border-color: var(--tertiary);
    background: var(--surface-blue);
}
.timeline-bubble {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    transition: box-shadow 0.2s ease;
}
.timeline-item.by-sales .timeline-bubble {
    border-left: 4px solid var(--primary);
}
.timeline-bubble-header {
    padding: 14px 20px;
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.timeline-sender-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    font-weight: 700;
}
.timeline-bubble-body {
    padding: 20px;
}
.rates-badges-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 16px;
}
.rate-badge-item {
    background: var(--surface);
    border: 1px solid var(--border);
    padding: 6px 12px;
    border-radius: var(--radius);
    font-size: 12px;
    font-weight: 600;
    color: var(--secondary);
}
.rate-badge-item strong {
    color: var(--primary);
}
.sim-calc-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 16px;
    font-size: 13px;
}
.sim-calc-table tr {
    border-bottom: 1px solid var(--border);
}
.sim-calc-table tr:last-child {
    border-bottom: none;
}
.sim-calc-table td {
    padding: 8px 0;
}
.sim-calc-table td:first-child {
    color: var(--text-muted);
}
.sim-calc-table td:last-child {
    text-align: right;
    font-weight: 600;
    color: var(--secondary);
}

.timeline-notes-box {
    background: var(--surface);
    border-left: 3px solid var(--border-strong);
    padding: 12px 16px;
    border-radius: 0 var(--radius) var(--radius) 0;
    font-size: 13px;
    line-height: 1.5;
    color: var(--text);
    margin-top: 14px;
}

/* User Action Box */
.user-action-box {
    background: var(--white);
    border: 2px solid rgba(13, 87, 228, 0.3);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-md);
    padding: 24px;
    margin-top: 24px;
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

            <div class="sim-detail-header">
                <div>
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:4px;flex-wrap:wrap;">
                        <h2 style="font-size:22px;font-weight:700;color:var(--secondary);margin:0;">Simulasi Dua Arah #<?= e($thread_code) ?></h2>
                        <?php
                        $stClass = 'badge-secondary';
                        $stLabel = ucfirst($latestVersion['status']);
                        if ($latestVersion['status'] === 'terkirim') { $stClass = ($latestVersion['pengirim_role'] === 'sales') ? 'badge-primary' : 'badge-warning'; $stLabel = ($latestVersion['pengirim_role'] === 'sales') ? 'Ada Balasan Sales' : 'Menunggu Respon Sales'; }
                        if ($latestVersion['status'] === 'dilihat') { $stClass = 'badge-info'; $stLabel = 'Ditinjau Sales'; }
                        if ($latestVersion['status'] === 'disetujui') { $stClass = 'badge-success'; $stLabel = 'Telah Disetujui'; }
                        if ($latestVersion['status'] === 'ditolak') { $stClass = 'badge-danger'; $stLabel = 'Ditolak'; }
                        if ($latestVersion['status'] === 'kedaluwarsa') { $stClass = 'badge-secondary'; $stLabel = 'Kedaluwarsa'; }
                        ?>
                        <span class="badge <?= $stClass ?>"><?= e($stLabel) ?></span>
                    </div>
                    <div style="font-size:13px;color:var(--text-muted);">
                        Konsultan Sales: <strong><?= !empty($firstVersion['sales_name']) ? e($firstVersion['sales_name']) : 'Ditugaskan Otomatis' ?></strong>
                        <?php if (!empty($firstVersion['sales_phone'])): ?>
                            &bull; Telp/WA: <?= e($firstVersion['sales_phone']) ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div>
                    <a href="/user/simulations.php" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                        <span>Daftar Simulasi Saya</span>
                    </a>
                </div>
            </div>

            <!-- Vehicle Summary Bar -->
            <div class="sim-veh-summary-card">
                <div class="sim-veh-left">
                    <div class="sim-veh-thumb-sm">
                        <?php if (!empty($firstVersion['vehicle_image']) && file_exists(__DIR__ . '/../uploads/vehicles/' . $firstVersion['vehicle_image'])): ?>
                            <img src="/uploads/vehicles/<?= e($firstVersion['vehicle_image']) ?>" alt="<?= e($firstVersion['vehicle_name']) ?>">
                        <?php else: ?>
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="var(--border-strong)" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div style="font-size:11px;font-weight:700;color:var(--primary);text-transform:uppercase;letter-spacing:0.04em;"><?= e($firstVersion['brand_name']) ?></div>
                        <h4 style="margin:2px 0;font-size:16px;font-weight:700;color:var(--secondary);"><?= e($firstVersion['vehicle_name']) ?> (Tahun <?= e($firstVersion['vehicle_year']) ?>)</h4>
                        <div style="font-size:12px;color:var(--text-muted);">Harga OTR Resmi: <?= format_rupiah($firstVersion['harga_otr']) ?></div>
                    </div>
                </div>
                <div>
                    <a href="/vehicle-detail.php?id=<?= e($firstVersion['vehicle_id']) ?>" target="_blank" class="btn btn-secondary btn-sm">
                        <span>Lihat Brosur Unit</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                </div>
            </div>

            <!-- Status Banner if Finished -->
            <?php if ($latestVersion['status'] === 'disetujui'): ?>
                <div class="alert alert-success" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                        <div>
                            <strong>Simulasi ini telah Disetujui!</strong>
                            <div style="font-size:13px;margin-top:2px;">Pengajuan pembelian unit ini telah dibuat otomatis di sistem GarasiGo.</div>
                        </div>
                    </div>
                    <?php if (!empty($latestVersion['purchase_request_id'])): ?>
                        <a href="/user/purchase-detail.php?id=<?= (int)$latestVersion['purchase_request_id'] ?>" class="btn btn-primary btn-sm" style="background:var(--success);border-color:var(--success);">
                            Buka Detail Pengajuan #<?= (int)$latestVersion['purchase_request_id'] ?> &rarr;
                        </a>
                    <?php endif; ?>
                </div>
            <?php elseif ($latestVersion['status'] === 'ditolak'): ?>
                <div class="alert alert-error" style="display:flex;align-items:center;gap:12px;margin-bottom:24px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    <div>
                        <strong>Simulasi Ditolak.</strong>
                        <div style="font-size:13px;margin-top:2px;">Thread simulasi ini telah ditandai ditolak. Anda dapat membuat simulasi baru dari katalog mobil kapan saja.</div>
                    </div>
                </div>
            <?php elseif ($latestVersion['status'] === 'kedaluwarsa'): ?>
                <div class="alert alert-warning" style="display:flex;align-items:center;gap:12px;margin-bottom:24px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    <div>
                        <strong>Simulasi Telah Kedaluwarsa.</strong>
                        <div style="font-size:13px;margin-top:2px;">Masa berlaku simulasi telah melewati batas 7 hari. Silakan ajukan simulasi kredit terbaru.</div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Timeline of Versions -->
            <div class="timeline-container">
                <?php foreach ($versions as $idx => $v): ?>
                    <?php
                    $versionNumber = $idx + 1;
                    $isSales = ($v['pengirim_role'] === 'sales');
                    $ratePerMonth = round(((float)$v['bunga_per_tahun']) / 12, 4);
                    $tenorYears = round(((int)$v['tenor']) / 12, 1);
                    $tenorYearsText = ($tenorYears == (int)$tenorYears) ? (int)$tenorYears : $tenorYears;

                    $schemeDisplay = 'Flat';
                    if ($v['jenis_bunga'] === 'anuitas') $schemeDisplay = 'Efektif (Anuitas)';
                    if ($v['jenis_bunga'] === 'sliding') $schemeDisplay = 'Efektif Menurun (Sliding)';
                    ?>
                    <div class="timeline-item <?= $isSales ? 'by-sales' : 'by-user' ?>" id="version-<?= $versionNumber ?>">
                        <div class="timeline-marker"></div>
                        <div class="timeline-bubble">
                            <div class="timeline-bubble-header">
                                <div class="timeline-sender-pill">
                                    <?php if ($isSales): ?>
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                        <span style="color:var(--primary);">Versi <?= $versionNumber ?> &bull; Penawaran Sales (<?= e($v['sales_name'] ?? 'Konsultan') ?>)</span>
                                    <?php else: ?>
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--secondary)" stroke-width="2"><circle cx="12" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/></svg>
                                        <span style="color:var(--secondary);">Versi <?= $versionNumber ?> &bull; Simulasi Pelanggan (Anda)</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:12px;color:var(--text-muted);">
                                    <?= date('d M Y, H:i', strtotime($v['created_at'])) ?> WIB
                                </div>
                            </div>

                            <div class="timeline-bubble-body">
                                <!-- Mandatory Section F explicit labels -->
                                <div class="rates-badges-row">
                                    <div class="rate-badge-item">
                                        Suku Bunga per Tahun: <strong><?= number_format((float)$v['bunga_per_tahun'], 2, ',', '.') ?>%</strong>
                                    </div>
                                    <div class="rate-badge-item">
                                        Suku Bunga per Bulan: <strong><?= number_format($ratePerMonth, 4, ',', '.') ?>%</strong>
                                    </div>
                                    <div class="rate-badge-item">
                                        Tenor: <strong><?= (int)$v['tenor'] ?> Bulan (<?= $tenorYearsText ?> Tahun)</strong>
                                    </div>
                                    <div class="rate-badge-item">
                                        Skema: <strong><?= e($schemeDisplay) ?></strong>
                                    </div>
                                </div>

                                <!-- Financial Breakdown Table -->
                                <table class="sim-calc-table">
                                    <tr>
                                        <td>Harga On The Road (OTR)</td>
                                        <td><?= format_rupiah($v['harga_otr']) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Uang Muka (DP Disetorkan)</td>
                                        <td style="color:var(--primary);"><?= format_rupiah($v['dp']) ?> (<?= round(($v['dp'] / $v['harga_otr']) * 100, 1) ?>%)</td>
                                    </tr>
                                    <tr>
                                        <td>Plafon Pembiayaan (Pokok Pinjaman)</td>
                                        <td><?= format_rupiah($v['plafon']) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Total Beban Bunga</td>
                                        <td style="color:var(--warning);"><?= format_rupiah($v['total_bunga']) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Total Pembayaran</td>
                                        <td style="font-weight:700;color:var(--secondary);"><?= format_rupiah($v['total_bayar']) ?></td>
                                    </tr>
                                    <tr style="background:var(--surface);border-radius:var(--radius);">
                                        <td style="padding:10px;font-weight:700;color:var(--secondary);">Cicilan Bulanan</td>
                                        <td style="padding:10px;font-size:16px;font-weight:800;color:var(--primary);">
                                            <?php if ($v['jenis_bunga'] === 'sliding'): ?>
                                                <?= format_rupiah($v['cicilan_awal']) ?> (bln 1) turun ke <?= format_rupiah($v['cicilan_akhir']) ?> (bln <?= $v['tenor'] ?>)
                                            <?php else: ?>
                                                <?= format_rupiah($v['cicilan_awal']) ?> <span style="font-size:12px;font-weight:500;color:var(--text-muted);">/ bulan</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                </table>

                                <!-- Notes if present -->
                                <?php if (!empty($v['catatan'])): ?>
                                    <div class="timeline-notes-box">
                                        <strong>Catatan <?= $isSales ? 'Sales Konsultan' : 'Anda' ?>:</strong><br>
                                        <?= nl2br(e($v['catatan'])) ?>
                                    </div>
                                <?php endif; ?>

                                <!-- Collapsible Amortization Table for this Version -->
                                <?php
                                $versionAmort = generate_amortization_schedule((float)$v['harga_otr'], (float)$v['dp'], (int)$v['tenor'], (float)$v['bunga_per_tahun'], $v['jenis_bunga']);
                                ?>
                                <details style="margin-top:16px;border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;background:var(--white);">
                                    <summary style="padding:10px 14px;background:var(--surface);cursor:pointer;font-weight:600;font-size:13px;color:var(--secondary);display:flex;justify-content:space-between;align-items:center;">
                                        <span>📊 Tabel Amortisasi Angsuran (<?= count($versionAmort) ?> Bulan)</span>
                                        <span style="font-size:11px;color:var(--text-muted);font-weight:normal;">Klik untuk buka/tutup</span>
                                    </summary>
                                    <div style="max-height:360px;overflow-x:auto;overflow-y:auto;padding:0;">
                                        <table class="data-table" style="width:100%;min-width:600px;font-size:12px;margin:0;">
                                            <thead style="position:sticky;top:0;background:var(--surface-low);z-index:2;">
                                                <tr>
                                                    <th style="width:60px;text-align:center;">Bulan</th>
                                                    <th>Sisa Pokok Awal</th>
                                                    <th>Porsi Bunga</th>
                                                    <th>Porsi Pokok</th>
                                                    <th>Cicilan</th>
                                                    <th>Sisa Pokok Akhir</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($versionAmort as $r): ?>
                                                    <tr>
                                                        <td style="text-align:center;font-weight:700;"><?= $r['month'] ?></td>
                                                        <td><?= format_rupiah($r['beginning_balance']) ?></td>
                                                        <td style="color:var(--warning);"><?= format_rupiah($r['interest_portion']) ?></td>
                                                        <td style="color:var(--primary);"><?= format_rupiah($r['principal_portion']) ?></td>
                                                        <td style="font-weight:700;"><?= format_rupiah($r['monthly_installment']) ?></td>
                                                        <td><?= format_rupiah($r['ending_balance']) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Response Action Section for User -->
            <?php if ($canRespond): ?>
                <div class="user-action-box">
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;">
                        <span class="badge badge-primary" style="font-size:13px;padding:6px 12px;">Tanggapan Anda</span>
                        <h3 style="margin:0;font-size:18px;font-weight:800;color:var(--secondary);">Pilih Tindakan untuk Penawaran Sales Terbaru</h3>
                    </div>
                    <p style="font-size:13px;color:var(--text-muted);margin:0 0 20px;">
                        Sales konsultan telah memberikan simulasi penawaran di atas. Anda dapat menyetujui langsung untuk melanjutkan ke proses pengajuan pembiayaan resmi, menolak penawaran, atau mengajukan simulasi tandingan.
                    </p>

                    <div style="display:flex;flex-wrap:wrap;gap:12px;margin-bottom:20px;">
                        <!-- Action 1: Setujui -->
                        <form method="POST" action="" onsubmit="return confirm('Apakah Anda yakin menyetujui penawaran simulasi ini? Pengajuan pembelian resmi akan dibuat secara otomatis.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="approve">
                            <button type="submit" class="btn btn-primary" style="background:var(--success);border-color:var(--success);font-weight:700;padding:12px 20px;">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 12 2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
                                <span>Setujui Penawaran Ini &rarr;</span>
                            </button>
                        </form>

                        <!-- Action 2: Tolak -->
                        <button type="button" class="btn btn-danger" onclick="toggleRejectForm()" style="font-weight:700;padding:12px 20px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                            <span>Tolak Penawaran</span>
                        </button>

                        <!-- Action 3: Balas Tandingan Toggle -->
                        <button type="button" class="btn btn-secondary" onclick="toggleCounterForm()" style="font-weight:700;padding:12px 20px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            <span>Ajukan Simulasi Tandingan</span>
                        </button>
                    </div>

                    <!-- Reject Form (Collapsible) -->
                    <div id="rejectFormBox" style="display:none;margin-top:16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:18px;">
                        <h4 style="margin:0 0 8px;font-size:15px;color:var(--danger);font-weight:700;">Konfirmasi Penolakan Penawaran</h4>
                        <form method="POST" action="" onsubmit="return confirm('Apakah Anda yakin ingin menolak penawaran ini secara permanen?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="reject">
                            <div class="form-group" style="margin-bottom:12px;">
                                <label class="form-label" for="rejectReason">Alasan Penolakan (Opsional)</label>
                                <textarea name="reject_reason" id="rejectReason" class="form-control" rows="2" placeholder="Contoh: DP masih terlalu tinggi, atau ingin mencari unit lain..."></textarea>
                            </div>
                            <div style="display:flex;gap:8px;">
                                <button type="submit" class="btn btn-danger btn-sm">Ya, Tolak Penawaran</button>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleRejectForm()">Batal</button>
                            </div>
                        </form>
                    </div>

                    <!-- Counter Simulation Form (Collapsible) -->
                    <div id="counterFormBox" style="display:none;margin-top:16px;background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:20px;">
                        <h4 style="margin:0 0 12px;font-size:16px;font-weight:700;color:var(--secondary);">Formulir Simulasi Tandingan</h4>
                        <form method="POST" action="" id="formCounter">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="counter">

                            <div style="display:grid;grid-template-columns:repeat(2, 1fr);gap:16px;margin-bottom:16px;">
                                <div class="form-group" style="margin:0;">
                                    <label class="form-label" for="counterDp">Rencana Uang Muka (DP)</label>
                                    <input type="number" name="dp" id="counterDp" class="form-control" value="<?= e($latestVersion['dp']) ?>" min="0" max="<?= e($firstVersion['harga_otr']) ?>" required>
                                </div>
                                <div class="form-group" style="margin:0;">
                                    <label class="form-label" for="counterTenor">Tenor (Bulan)</label>
                                    <select name="tenor" id="counterTenor" class="form-control form-select" required>
                                        <?php foreach ([12, 24, 36, 48, 60] as $tn): ?>
                                            <option value="<?= $tn ?>" <?= ($latestVersion['tenor'] == $tn) ? 'selected' : '' ?>><?= $tn ?> Bulan (<?= $tn/12 ?> Tahun)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div style="display:grid;grid-template-columns:repeat(2, 1fr);gap:16px;margin-bottom:16px;">
                                <div class="form-group" style="margin:0;">
                                    <label class="form-label" for="counterScheme">Skema Bunga</label>
                                    <select name="jenis_bunga" id="counterScheme" class="form-control form-select" required>
                                        <option value="flat" <?= ($latestVersion['jenis_bunga'] === 'flat') ? 'selected' : '' ?>>Flat</option>
                                        <option value="anuitas" <?= ($latestVersion['jenis_bunga'] === 'anuitas') ? 'selected' : '' ?>>Efektif (Anuitas)</option>
                                        <option value="sliding" <?= ($latestVersion['jenis_bunga'] === 'sliding') ? 'selected' : '' ?>>Efektif Menurun (Sliding)</option>
                                    </select>
                                </div>
                                <div class="form-group" style="margin:0;">
                                    <label class="form-label" for="counterRate">Suku Bunga (% per tahun)</label>
                                    <input type="number" step="0.01" name="bunga" id="counterRate" class="form-control" value="<?= e($latestVersion['bunga_per_tahun']) ?>" min="0" max="100" required>
                                </div>
                            </div>

                            <!-- Realtime Preview of Counter Simulation -->
                            <div style="background:var(--surface-blue);border:1px solid rgba(13,87,228,0.2);border-radius:var(--radius);padding:14px;margin-bottom:16px;">
                                <div style="font-size:12px;font-weight:700;color:var(--primary);text-transform:uppercase;margin-bottom:4px;">Estimasi Cicilan Tandingan Anda</div>
                                <div style="font-size:18px;font-weight:800;color:var(--secondary);" id="counterPreviewVal">Rp 0</div>
                                <div style="font-size:12px;color:var(--text-muted);margin-top:2px;" id="counterPreviewSub">Total Pembayaran: Rp 0</div>
                            </div>

                            <div class="form-group" style="margin-bottom:16px;">
                                <label class="form-label" for="counterNotes">Catatan untuk Sales Konsultan</label>
                                <textarea name="catatan" id="counterNotes" class="form-control" rows="3" placeholder="Contoh: Saya berharap bisa mendapatkan bunga 3,5% jika DP dinaikkan ke 70jt. Apakah memungkinkan?"></textarea>
                            </div>

                            <div style="display:flex;gap:10px;justify-content:flex-end;">
                                <button type="button" class="btn btn-secondary" onclick="toggleCounterForm()">Tutup</button>
                                <button type="submit" class="btn btn-primary" style="font-weight:700;">Kirimkan Simulasi Tandingan</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="/assets/js/credit-simulation-calc.js"></script>
<script>
function toggleRejectForm() {
    const box = document.getElementById('rejectFormBox');
    if (box) box.style.display = (box.style.display === 'none' ? 'block' : 'none');
}

function toggleCounterForm() {
    const box = document.getElementById('counterFormBox');
    if (box) {
        const isHidden = box.style.display === 'none';
        box.style.display = isHidden ? 'block' : 'none';
        if (isHidden) updateCounterPreview();
    }
}

const vehiclePrice = <?= (float)$firstVersion['harga_otr'] ?>;

function updateCounterPreview() {
    const dpInput = document.getElementById('counterDp');
    const tenorInput = document.getElementById('counterTenor');
    const schemeInput = document.getElementById('counterScheme');
    const rateInput = document.getElementById('counterRate');
    const previewVal = document.getElementById('counterPreviewVal');
    const previewSub = document.getElementById('counterPreviewSub');

    if (!dpInput || !tenorInput || !previewVal) return;

    const dp = parseFloat(dpInput.value) || 0;
    const tenor = parseInt(tenorInput.value) || 0;
    const scheme = schemeInput ? schemeInput.value : 'flat';
    const rate = parseFloat(rateInput.value) || 0;

    if (typeof calculateCreditJS === 'function') {
        const res = calculateCreditJS(vehiclePrice, dp, tenor, rate, scheme);
        if (res.valid) {
            if (scheme === 'sliding') {
                previewVal.textContent = formatRupiahJS(res.first_installment) + ' (bln 1) s/d ' + formatRupiahJS(res.last_installment) + ' (bln ' + tenor + ')';
            } else {
                previewVal.textContent = formatRupiahJS(res.monthly_installment) + ' / bulan';
            }
            previewSub.textContent = 'Total Bunga: ' + formatRupiahJS(res.total_interest) + ' • Total Bayar: ' + formatRupiahJS(res.total_payment);
        } else {
            previewVal.textContent = 'Rp 0';
            previewSub.textContent = 'Parameter belum valid';
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    ['counterDp', 'counterTenor', 'counterScheme', 'counterRate'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', updateCounterPreview);
        if (el) el.addEventListener('change', updateCounterPreview);
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
