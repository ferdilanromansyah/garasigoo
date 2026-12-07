<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('sales');

expire_old_simulations();

$pdo = db();
$sales_id = (int)current_user()['id'];
$thread_code = trim($_GET['thread'] ?? '');

if (empty($thread_code)) {
    flash('error', 'Kode simulasi tidak valid.');
    redirect('/sales/simulations.php');
}

// Fetch thread versions
$stmt = $pdo->prepare("
    SELECT cs.*, 
           v.name AS vehicle_name, v.model AS vehicle_model, v.year AS vehicle_year, v.price AS vehicle_price, v.image AS vehicle_image,
           b.name AS brand_name,
           u.name AS customer_name, u.phone AS customer_phone, u.email AS customer_email,
           s.name AS sales_name, s.phone AS sales_phone, s.email AS sales_email,
           cp.name AS package_name
    FROM credit_simulations cs
    JOIN vehicles v ON cs.vehicle_id = v.id
    JOIN brands b ON v.brand_id = b.id
    JOIN users u ON cs.user_id = u.id
    LEFT JOIN users s ON cs.sales_id = s.id
    LEFT JOIN credit_packages cp ON cs.credit_package_id = cp.id
    WHERE cs.thread_code = ?
    ORDER BY cs.id ASC
");
$stmt->execute([$thread_code]);
$versions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($versions)) {
    flash('error', 'Thread simulasi tidak ditemukan.');
    redirect('/sales/simulations.php');
}

$firstVersion = $versions[0];
$latestVersion = end($versions);
$assignedSalesId = $latestVersion['sales_id'];

// Strict IDOR Prevention:
// Sales may ONLY view and reply to threads assigned to them, OR unassigned threads (open pool).
// If a thread belongs to another sales agent, access MUST be denied.
if ($assignedSalesId !== null && (int)$assignedSalesId !== $sales_id) {
    flash('error', 'Akses ditolak. Anda tidak memiliki izin untuk melihat atau mengelola simulasi milik sales lain.');
    redirect('/sales/simulations.php');
}

$isUnassigned = ($assignedSalesId === null);
$isFinished = in_array($latestVersion['status'], ['disetujui', 'ditolak', 'kedaluwarsa']);
$canReply = (!$isUnassigned && !$isFinished);

// Auto-mark status as 'dilihat' if thread is assigned to current sales and latest sender is user
if (!$isUnassigned && $latestVersion['status'] === 'terkirim' && $latestVersion['pengirim_role'] === 'user') {
    $updStatus = $pdo->prepare("UPDATE credit_simulations SET status = 'dilihat', updated_at = NOW() WHERE id = ?");
    $updStatus->execute([$latestVersion['id']]);
    $latestVersion['status'] = 'dilihat';
    log_activity($sales_id, 'view_simulation', 'credit_simulations', $latestVersion['id'], "Sales #{$sales_id} viewed simulation thread #{$thread_code}");
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // Action 1: Claim unassigned thread
    if ($action === 'claim_thread') {
        if (!$isUnassigned) {
            flash('error', 'Thread ini sudah memiliki sales yang menangani.');
            redirect("/sales/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        $updClaim = $pdo->prepare("
            UPDATE credit_simulations 
            SET sales_id = ?, 
                status = CASE WHEN status = 'terkirim' THEN 'dilihat' ELSE status END,
                updated_at = NOW()
            WHERE thread_code = ?
        ");
        $updClaim->execute([$sales_id, $thread_code]);

        log_activity($sales_id, 'claim_simulation_thread', 'credit_simulations', $firstVersion['id'], "Sales #{$sales_id} claimed unassigned simulation thread #{$thread_code}");

        flash('success', 'Thread simulasi berhasil diambil! Anda kini dapat mengirimkan simulasi balasan.');
        redirect("/sales/simulation-detail.php?thread=" . urlencode($thread_code));
    }

    // Action 2: Sales sends counter-reply ("Kirim Simulasi Balasan")
    if ($action === 'reply_simulation') {
        if (!$canReply) {
            flash('error', 'Anda tidak dapat mengirimkan balasan pada status simulasi saat ini.');
            redirect("/sales/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        $dp = (float)($_POST['dp'] ?? 0);
        $tenor = (int)($_POST['tenor'] ?? 0);
        $rate = (float)($_POST['bunga'] ?? 0);
        $scheme = $_POST['jenis_bunga'] ?? 'flat';
        $creditPackageId = !empty($_POST['credit_package_id']) ? (int)$_POST['credit_package_id'] : null;
        $notes = mb_substr(trim($_POST['catatan'] ?? ''), 0, 1000);

        $price = (float)$firstVersion['harga_otr'];

        if ($dp < 0 || $dp >= $price || $tenor <= 0 || $rate < 0 || !in_array($scheme, ['flat', 'anuitas', 'sliding'])) {
            flash('error', 'Parameter simulasi balasan tidak valid.');
            redirect("/sales/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        // Server recalculation (Do not trust client numbers)
        $calc = calculate_credit($price, $dp, $tenor, $rate, $scheme);
        if (!$calc['valid']) {
            flash('error', 'Gagal menghitung simulasi kredit.');
            redirect("/sales/simulation-detail.php?thread=" . urlencode($thread_code));
        }

        $insReply = $pdo->prepare("
            INSERT INTO credit_simulations 
            (vehicle_id, user_id, sales_id, parent_id, thread_code, pengirim_role, jenis_bunga, credit_package_id, harga_otr, dp, plafon, tenor, bunga_per_tahun, cicilan_awal, cicilan_akhir, total_bunga, total_bayar, catatan, status, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, 'sales', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'terkirim', NOW(), NOW())
        ");
        $insReply->execute([
            $firstVersion['vehicle_id'],
            $firstVersion['user_id'],
            $sales_id,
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
        log_activity($sales_id, 'reply_simulation', 'credit_simulations', $newId, "Sales #{$sales_id} replied to simulation {$thread_code} with DP {$dp}, Tenor {$tenor}, Bunga {$rate}%");

        flash('success', 'Simulasi balasan berhasil dikirimkan ke pelanggan!');
        redirect("/sales/simulation-detail.php?thread=" . urlencode($thread_code));
    }
}

// Fetch active credit packages for preset options
$pkgStmt = $pdo->prepare("SELECT * FROM credit_packages WHERE status = 'active' ORDER BY tenor ASC, interest_rate ASC");
$pkgStmt->execute();
$credit_packages = $pkgStmt->fetchAll(PDO::FETCH_ASSOC);

// Clean customer phone number for WhatsApp link
$custPhone = !empty($firstVersion['customer_phone']) ? preg_replace('/[^0-9]/', '', $firstVersion['customer_phone']) : '';
if (str_starts_with($custPhone, '0')) {
    $custPhone = '62' . substr($custPhone, 1);
}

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
$pageTitle = 'Detail Simulasi #' . $thread_code;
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

/* Customer Highlight Card */
.sim-cust-summary {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 16px 20px;
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}
.sim-cust-meta {
    display: flex;
    align-items: center;
    gap: 14px;
}
.sim-cust-avatar {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: var(--surface-blue);
    color: var(--primary);
    font-weight: 700;
    font-size: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid rgba(13, 87, 228, 0.2);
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
.timeline-item.by-user .timeline-marker {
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
.timeline-item.by-user .timeline-bubble {
    border-left: 4px solid var(--secondary);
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

/* Rates badges */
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

/* Counter Proposal Box */
.counter-box {
    background: var(--white);
    border: 2px solid rgba(13, 87, 228, 0.35);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-md);
    padding: 24px;
    margin-top: 24px;
}
.counter-box-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--border);
}

/* Comparison Diff Card */
.comparison-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 16px;
    margin-bottom: 24px;
}
.comparison-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
}
.comp-col-title {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: var(--text-muted);
    margin-bottom: 8px;
}
.comp-val-main {
    font-size: 16px;
    font-weight: 800;
    color: var(--secondary);
}
.comp-diff-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: var(--radius-pill);
    margin-top: 4px;
}
.diff-lighter {
    background: rgba(16, 185, 129, 0.15);
    color: var(--success);
}
.diff-higher {
    background: rgba(239, 68, 68, 0.15);
    color: var(--danger);
}
.diff-equal {
    background: var(--surface);
    color: var(--text-muted);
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
                        <h2 style="font-size:22px;font-weight:700;color:var(--secondary);margin:0;">Negosiasi Simulasi #<?= e($thread_code) ?></h2>
                        <?php
                        $stClass = 'badge-secondary';
                        $stLabel = ucfirst($latestVersion['status']);
                        if ($latestVersion['status'] === 'terkirim') { 
                            $stClass = ($latestVersion['pengirim_role'] === 'user') ? 'badge-warning' : 'badge-primary'; 
                            $stLabel = ($latestVersion['pengirim_role'] === 'user') ? 'Menunggu Respon Sales' : 'Terkirim ke Pelanggan'; 
                        }
                        if ($latestVersion['status'] === 'dilihat') { $stClass = 'badge-info'; $stLabel = 'Sedang Ditinjau'; }
                        if ($latestVersion['status'] === 'disetujui') { $stClass = 'badge-success'; $stLabel = 'Disetujui Pelanggan'; }
                        if ($latestVersion['status'] === 'ditolak') { $stClass = 'badge-danger'; $stLabel = 'Ditolak'; }
                        if ($latestVersion['status'] === 'kedaluwarsa') { $stClass = 'badge-secondary'; $stLabel = 'Kedaluwarsa'; }
                        ?>
                        <span class="badge <?= $stClass ?>"><?= e($stLabel) ?></span>
                    </div>
                    <div style="font-size:13px;color:var(--text-muted);">
                        Total Versi: <strong><?= count($versions) ?> Iterasi</strong> &bull; Terakhir Diperbarui: <?= date('d M Y, H:i', strtotime($latestVersion['updated_at'] ?? $latestVersion['created_at'])) ?> WIB
                    </div>
                </div>
                <div>
                    <a href="/sales/simulations.php" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                        <span>Kembali ke Daftar Simulasi</span>
                    </a>
                </div>
            </div>

            <!-- Customer Summary Box -->
            <div class="sim-cust-summary">
                <div class="sim-cust-meta">
                    <div class="sim-cust-avatar">
                        <?= e(strtoupper(mb_substr($firstVersion['customer_name'] ?? 'U', 0, 1))) ?>
                    </div>
                    <div>
                        <div style="font-size:11px;font-weight:700;color:var(--primary);text-transform:uppercase;">Data Calon Pembeli</div>
                        <h4 style="margin:2px 0;font-size:16px;font-weight:700;color:var(--secondary);"><?= e($firstVersion['customer_name']) ?></h4>
                        <div style="font-size:12px;color:var(--text-muted);">
                            Email: <?= e($firstVersion['customer_email']) ?> &bull; Telp: <?= e($firstVersion['customer_phone'] ?? '-') ?>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:10px;align-items:center;">
                    <?php if (!empty($custPhone)): ?>
                        <a href="https://wa.me/<?= e($custPhone) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm" style="display:inline-flex;align-items:center;gap:6px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                            <span>Hubungi WhatsApp</span>
                        </a>
                    <?php endif; ?>
                    <a href="/sales/customers.php?search=<?= urlencode($firstVersion['customer_email']) ?>" class="btn btn-secondary btn-sm">Profil Customer</a>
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
                        <span>Lihat Katalog Unit</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                </div>
            </div>

            <!-- Unassigned Claim Warning Box -->
            <?php if ($isUnassigned): ?>
                <div class="card" style="border:2px dashed var(--warning);background:rgba(245, 158, 11, 0.05);padding:24px;margin-bottom:24px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">
                        <div style="display:flex;align-items:center;gap:14px;">
                            <div style="width:44px;height:44px;border-radius:50%;background:rgba(245, 158, 11, 0.2);color:var(--warning);display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                            </div>
                            <div>
                                <h4 style="margin:0 0 4px;font-size:16px;font-weight:700;color:var(--secondary);">Thread Ini Belum Memiliki Sales Ditugaskan</h4>
                                <p style="margin:0;font-size:13px;color:var(--text-muted);">Ambil thread ini untuk menangani simulasi dan mengirimkan simulasi balasan terbaik kepada pelanggan.</p>
                            </div>
                        </div>
                        <form action="/sales/simulation-detail.php?thread=<?= urlencode($thread_code) ?>" method="POST" style="margin:0;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="claim_thread">
                            <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:8px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/></svg>
                                <span>Ambil & Tangani Thread Ini</span>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Status Banner if Finished -->
            <?php if ($latestVersion['status'] === 'disetujui'): ?>
                <div class="alert alert-success" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;margin-bottom:24px;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                        <div>
                            <strong>Simulasi ini telah Disetujui Pelanggan!</strong>
                            <div style="font-size:13px;margin-top:2px;">Pengajuan pembelian unit resmi telah otomatis diterbitkan di GarasiGo.</div>
                        </div>
                    </div>
                    <?php if (!empty($latestVersion['purchase_request_id'])): ?>
                        <a href="/sales/purchase-detail.php?id=<?= (int)$latestVersion['purchase_request_id'] ?>" class="btn btn-primary btn-sm" style="background:var(--success);border-color:var(--success);">
                            Buka Detail Pengajuan #<?= (int)$latestVersion['purchase_request_id'] ?> &rarr;
                        </a>
                    <?php endif; ?>
                </div>
            <?php elseif ($latestVersion['status'] === 'ditolak'): ?>
                <div class="alert alert-error" style="display:flex;align-items:center;gap:12px;margin-bottom:24px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    <div>
                        <strong>Simulasi Ditandai Ditolak.</strong>
                        <div style="font-size:13px;margin-top:2px;">Pelanggan atau sistem telah menutup penawaran pada thread ini.</div>
                    </div>
                </div>
            <?php elseif ($latestVersion['status'] === 'kedaluwarsa'): ?>
                <div class="alert alert-warning" style="display:flex;align-items:center;gap:12px;margin-bottom:24px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    <div>
                        <strong>Simulasi Telah Kedaluwarsa.</strong>
                        <div style="font-size:13px;margin-top:2px;">Masa berlaku simulasi telah melewati batas 7 hari sejak pembaruan terakhir.</div>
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
                                        <span style="color:var(--primary);">Versi <?= $versionNumber ?> &bull; Penawaran Anda (Sales)</span>
                                    <?php else: ?>
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--secondary)" stroke-width="2"><circle cx="12" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/></svg>
                                        <span style="color:var(--secondary);">Versi <?= $versionNumber ?> &bull; Simulasi Pelanggan (<?= e($v['customer_name'] ?? 'User') ?>)</span>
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
                                    <?php if (!empty($v['package_name'])): ?>
                                        <div class="rate-badge-item">
                                            Paket: <strong><?= e($v['package_name']) ?></strong>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <!-- Financial Breakdown Table -->
                                <table class="sim-calc-table">
                                    <tr>
                                        <td>Harga On The Road (OTR)</td>
                                        <td><?= format_rupiah($v['harga_otr']) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Uang Muka (DP)</td>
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
                                        <strong>Catatan <?= $isSales ? 'Penawaran Anda' : 'Pelanggan' ?>:</strong><br>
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
                                            <thead>
                                                <tr>
                                                    <th style="padding:8px 12px;position:sticky;top:0;background:var(--surface-low);z-index:1;">Bln</th>
                                                    <th style="padding:8px 12px;position:sticky;top:0;background:var(--surface-low);z-index:1;">Saldo Awal</th>
                                                    <th style="padding:8px 12px;position:sticky;top:0;background:var(--surface-low);z-index:1;">Pokok</th>
                                                    <th style="padding:8px 12px;position:sticky;top:0;background:var(--surface-low);z-index:1;">Bunga</th>
                                                    <th style="padding:8px 12px;position:sticky;top:0;background:var(--surface-low);z-index:1;">Total Angsuran</th>
                                                    <th style="padding:8px 12px;position:sticky;top:0;background:var(--surface-low);z-index:1;">Saldo Akhir</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($versionAmort as $row): ?>
                                                    <tr>
                                                        <td style="padding:6px 12px;font-weight:600;"><?= $row['month'] ?></td>
                                                        <td style="padding:6px 12px;"><?= format_rupiah($row['beginning_balance']) ?></td>
                                                        <td style="padding:6px 12px;color:var(--secondary);font-weight:600;"><?= format_rupiah($row['principal_portion']) ?></td>
                                                        <td style="padding:6px 12px;color:var(--warning);"><?= format_rupiah($row['interest_portion']) ?></td>
                                                        <td style="padding:6px 12px;font-weight:700;color:var(--primary);"><?= format_rupiah($row['monthly_installment']) ?></td>
                                                        <td style="padding:6px 12px;font-weight:600;"><?= format_rupiah($row['ending_balance']) ?></td>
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

            <!-- Counter Reply Area for Sales -->
            <?php if ($canReply): ?>
                <div class="counter-box" id="salesReplyFormBox">
                    <div class="counter-box-header">
                        <div>
                            <h3 style="margin:0 0 4px;font-size:18px;font-weight:700;color:var(--secondary);">Kirim Simulasi Balasan ke Pelanggan</h3>
                            <p style="margin:0;font-size:13px;color:var(--text-muted);">Sesuaikan DP, tenor, suku bunga atau skema pembiayaan untuk memberikan penawaran kredit terbaik.</p>
                        </div>
                        <span class="badge badge-primary">Versi <?= count($versions) + 1 ?> (Draft Baru)</span>
                    </div>

                    <!-- Comparison Diff Preview against Latest Version -->
                    <div class="comparison-card">
                        <div style="font-size:13px;font-weight:700;color:var(--secondary);margin-bottom:12px;display:flex;align-items:center;gap:6px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 3h5v5"/><path d="M8 21H3v-5"/><path d="M21 3l-7 7"/><path d="M3 21l7-7"/></svg>
                            <span>Perbandingan Realtime vs Versi Terakhir (Pelanggan)</span>
                        </div>
                        <div class="comparison-grid">
                            <div>
                                <div class="comp-col-title">Cicilan Bulanan</div>
                                <div style="font-size:12px;color:var(--text-muted);">Versi Sebelumnya: <strong><?= format_rupiah($latestVersion['cicilan_awal']) ?></strong></div>
                                <div class="comp-val-main" id="diffInstallmentVal"><?= format_rupiah($latestVersion['cicilan_awal']) ?></div>
                                <div id="diffInstallmentBadge" class="comp-diff-pill diff-equal">Sama dengan sebelumnya</div>
                            </div>
                            <div>
                                <div class="comp-col-title">Total Pembayaran</div>
                                <div style="font-size:12px;color:var(--text-muted);">Versi Sebelumnya: <strong><?= format_rupiah($latestVersion['total_bayar']) ?></strong></div>
                                <div class="comp-val-main" id="diffTotalPaymentVal"><?= format_rupiah($latestVersion['total_bayar']) ?></div>
                                <div id="diffTotalPaymentBadge" class="comp-diff-pill diff-equal">Sama dengan sebelumnya</div>
                            </div>
                            <div>
                                <div class="comp-col-title">Uang Muka (DP)</div>
                                <div style="font-size:12px;color:var(--text-muted);">Versi Sebelumnya: <strong><?= format_rupiah($latestVersion['dp']) ?></strong></div>
                                <div class="comp-val-main" id="diffDpVal"><?= format_rupiah($latestVersion['dp']) ?></div>
                                <div id="diffDpBadge" class="comp-diff-pill diff-equal">Sama dengan sebelumnya</div>
                            </div>
                        </div>
                    </div>

                    <!-- Counter Reply Form -->
                    <form action="/sales/simulation-detail.php?thread=<?= urlencode($thread_code) ?>" method="POST" id="salesReplyForm">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="reply_simulation">

                        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:16px;margin-bottom:16px;">
                            <!-- Paket Kredit Preset -->
                            <div class="form-group">
                                <label for="replyCreditPkg" class="form-label">Paket Kredit Leasing</label>
                                <select name="credit_package_id" id="replyCreditPkg" class="form-control">
                                    <option value="" data-rate="" data-tenor="" data-scheme="">-- Bunga / Skema Kustom --</option>
                                    <?php foreach ($credit_packages as $cp): ?>
                                        <option value="<?= $cp['id'] ?>" 
                                                data-rate="<?= (float)$cp['interest_rate'] ?>" 
                                                data-tenor="<?= (int)$cp['tenor'] ?>"
                                                data-scheme="<?= e($cp['jenis_bunga'] ?? 'flat') ?>"
                                                <?= ($latestVersion['credit_package_id'] == $cp['id']) ? 'selected' : '' ?>>
                                            <?= e($cp['name']) ?> (<?= (int)$cp['tenor'] ?> bln - <?= (float)$cp['interest_rate'] ?>% <?= ucfirst(e($cp['jenis_bunga'] ?? 'Flat')) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Jenis Bunga -->
                            <div class="form-group">
                                <label for="replyScheme" class="form-label">Skema Suku Bunga <span class="text-danger">*</span></label>
                                <select name="jenis_bunga" id="replyScheme" class="form-control" required>
                                    <option value="flat" <?= $latestVersion['jenis_bunga'] === 'flat' ? 'selected' : '' ?>>Bunga Flat</option>
                                    <option value="anuitas" <?= $latestVersion['jenis_bunga'] === 'anuitas' ? 'selected' : '' ?>>Efektif Anuitas (Cicilan Tetap)</option>
                                    <option value="sliding" <?= $latestVersion['jenis_bunga'] === 'sliding' ? 'selected' : '' ?>>Efektif Menurun (Sliding)</option>
                                </select>
                            </div>

                            <!-- Tenor -->
                            <div class="form-group">
                                <label for="replyTenor" class="form-label">Tenor (Bulan) <span class="text-danger">*</span></label>
                                <select name="tenor" id="replyTenor" class="form-control" required>
                                    <?php foreach ([12, 24, 36, 48, 60] as $tn): ?>
                                        <option value="<?= $tn ?>" <?= (int)$latestVersion['tenor'] === $tn ? 'selected' : '' ?>><?= $tn ?> Bulan (<?= round($tn / 12, 1) ?> Tahun)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Suku Bunga per Tahun -->
                            <div class="form-group">
                                <label for="replyRate" class="form-label">Bunga per Tahun (%) <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" max="50" name="bunga" id="replyRate" class="form-control" value="<?= (float)$latestVersion['bunga_per_tahun'] ?>" required>
                                <small class="text-muted" id="replyMonthlyRateHint">Bunga per bulan: ~0,0000%</small>
                            </div>
                        </div>

                        <!-- Uang Muka DP -->
                        <div class="form-group" style="margin-bottom:16px;">
                            <label for="replyDp" class="form-label">Uang Muka (DP) <span class="text-danger">*</span></label>
                            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                                <div style="flex:1;min-width:240px;">
                                    <input type="number" step="100000" min="0" max="<?= (float)$firstVersion['harga_otr'] - 1 ?>" name="dp" id="replyDp" class="form-control" value="<?= (float)$latestVersion['dp'] ?>" required>
                                </div>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <button type="button" class="btn btn-secondary btn-sm dp-preset-btn" data-pct="0.20">20%</button>
                                    <button type="button" class="btn btn-secondary btn-sm dp-preset-btn" data-pct="0.30">30%</button>
                                    <button type="button" class="btn btn-secondary btn-sm dp-preset-btn" data-pct="0.40">40%</button>
                                    <button type="button" class="btn btn-secondary btn-sm dp-preset-btn" data-pct="0.50">50%</button>
                                </div>
                            </div>
                            <small class="text-muted" id="replyDpPctHint">Persentase DP: ~0% dari harga OTR (<?= format_rupiah($firstVersion['harga_otr']) ?>)</small>
                        </div>

                        <!-- Catatan / Penawaran Sales -->
                        <div class="form-group" style="margin-bottom:20px;">
                            <label for="replyCatatan" class="form-label">Catatan & Penjelasan Penawaran untuk Pelanggan (Maks. 1.000 karakter)</label>
                            <textarea name="catatan" id="replyCatatan" class="form-control" rows="3" maxlength="1000" placeholder="Tuliskan keuntungan penawaran ini (misal promo diskon DP, asuransi bonus, tenor yang lebih fleksibel, atau penyesuaian suku bunga leasing)..."></textarea>
                            <small class="text-muted"><span id="replyCharCount">0</span>/1000 karakter</small>
                        </div>

                        <!-- Actions -->
                        <div style="display:flex;align-items:center;justify-content:flex-end;gap:12px;flex-wrap:wrap;">
                            <button type="submit" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:8px;">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                                <span>Kirim Simulasi Balasan ke Pelanggan</span>
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<!-- Load Exact Canonical JS Calculator -->
<script src="/assets/js/credit-simulation-calc.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const vehiclePrice = <?= (float)$firstVersion['harga_otr'] ?>;
    const prevInstallment = <?= (float)$latestVersion['cicilan_awal'] ?>;
    const prevTotalPay = <?= (float)$latestVersion['total_bayar'] ?>;
    const prevDp = <?= (float)$latestVersion['dp'] ?>;

    const dpInput = document.getElementById('replyDp');
    const tenorSelect = document.getElementById('replyTenor');
    const rateInput = document.getElementById('replyRate');
    const schemeSelect = document.getElementById('replyScheme');
    const pkgSelect = document.getElementById('replyCreditPkg');
    const catatanTextarea = document.getElementById('replyCatatan');
    const charCount = document.getElementById('replyCharCount');

    const diffInstVal = document.getElementById('diffInstallmentVal');
    const diffInstBadge = document.getElementById('diffInstallmentBadge');
    const diffTotVal = document.getElementById('diffTotalPaymentVal');
    const diffTotBadge = document.getElementById('diffTotalPaymentBadge');
    const diffDpVal = document.getElementById('diffDpVal');
    const diffDpBadge = document.getElementById('diffDpBadge');
    const monthlyRateHint = document.getElementById('replyMonthlyRateHint');
    const dpPctHint = document.getElementById('replyDpPctHint');

    function formatRupiahJS(number) {
        return 'Rp ' + Math.round(number).toLocaleString('id-ID');
    }

    function recalculateLive() {
        if (!dpInput || !tenorSelect || !rateInput || !schemeSelect) return;

        const dp = parseFloat(dpInput.value) || 0;
        const tenor = parseInt(tenorSelect.value) || 12;
        const rate = parseFloat(rateInput.value) || 0;
        const scheme = schemeSelect.value || 'flat';

        // Monthly rate label
        const rPerMonth = (rate / 12).toFixed(4);
        if (monthlyRateHint) {
            monthlyRateHint.textContent = `Bunga per bulan: ${rPerMonth.replace('.', ',')}%`;
        }

        // DP percentage label
        const dpPct = ((dp / vehiclePrice) * 100).toFixed(1);
        if (dpPctHint) {
            dpPctHint.textContent = `Persentase DP: ${dpPct}% dari harga OTR (${formatRupiahJS(vehiclePrice)})`;
        }

        // Recalculate using canonical JS engine
        if (typeof calculateCreditJS === 'function') {
            const res = calculateCreditJS(vehiclePrice, dp, tenor, rate, scheme);
            if (res && res.valid) {
                // Update DP comparison
                if (diffDpVal) diffDpVal.textContent = formatRupiahJS(dp);
                const dpDiff = dp - prevDp;
                if (diffDpBadge) {
                    if (Math.abs(dpDiff) < 100) {
                        diffDpBadge.className = 'comp-diff-pill diff-equal';
                        diffDpBadge.textContent = 'Sama dengan sebelumnya';
                    } else if (dpDiff < 0) {
                        diffDpBadge.className = 'comp-diff-pill diff-lighter';
                        diffDpBadge.textContent = `DP lebih ringan ${formatRupiahJS(Math.abs(dpDiff))}`;
                    } else {
                        diffDpBadge.className = 'comp-diff-pill diff-higher';
                        diffDpBadge.textContent = `DP naik ${formatRupiahJS(dpDiff)}`;
                    }
                }

                // Update installment comparison
                if (diffInstVal) {
                    if (scheme === 'sliding') {
                        diffInstVal.textContent = `${formatRupiahJS(res.first_installment)} - ${formatRupiahJS(res.last_installment)}`;
                    } else {
                        diffInstVal.textContent = `${formatRupiahJS(res.first_installment)} / bln`;
                    }
                }
                const instDiff = res.first_installment - prevInstallment;
                if (diffInstBadge) {
                    if (Math.abs(instDiff) < 100) {
                        diffInstBadge.className = 'comp-diff-pill diff-equal';
                        diffInstBadge.textContent = 'Cicilan sama';
                    } else if (instDiff < 0) {
                        diffInstBadge.className = 'comp-diff-pill diff-lighter';
                        diffInstBadge.textContent = `Lebih hemat ${formatRupiahJS(Math.abs(instDiff))}/bln`;
                    } else {
                        diffInstBadge.className = 'comp-diff-pill diff-higher';
                        diffInstBadge.textContent = `Cicilan naik ${formatRupiahJS(instDiff)}/bln`;
                    }
                }

                // Update total payment comparison
                if (diffTotVal) diffTotVal.textContent = formatRupiahJS(res.total_payment);
                const totDiff = res.total_payment - prevTotalPay;
                if (diffTotBadge) {
                    if (Math.abs(totDiff) < 100) {
                        diffTotBadge.className = 'comp-diff-pill diff-equal';
                        diffTotBadge.textContent = 'Total bayar sama';
                    } else if (totDiff < 0) {
                        diffTotBadge.className = 'comp-diff-pill diff-lighter';
                        diffTotBadge.textContent = `Hemat total ${formatRupiahJS(Math.abs(totDiff))}`;
                    } else {
                        diffTotBadge.className = 'comp-diff-pill diff-higher';
                        diffTotBadge.textContent = `Selisih total +${formatRupiahJS(totDiff)}`;
                    }
                }
            }
        }
    }

    if (dpInput) dpInput.addEventListener('input', recalculateLive);
    if (tenorSelect) tenorSelect.addEventListener('change', recalculateLive);
    if (rateInput) rateInput.addEventListener('input', recalculateLive);
    if (schemeSelect) schemeSelect.addEventListener('change', recalculateLive);

    // Preset buttons
    document.querySelectorAll('.dp-preset-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const pct = parseFloat(this.getAttribute('data-pct'));
            const newDp = Math.round(vehiclePrice * pct);
            if (dpInput) {
                dpInput.value = newDp;
                recalculateLive();
            }
        });
    });

    // Package selection preset
    if (pkgSelect) {
        pkgSelect.addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];
            const pRate = opt.getAttribute('data-rate');
            const pTenor = opt.getAttribute('data-tenor');
            const pScheme = opt.getAttribute('data-scheme');

            if (pRate) rateInput.value = pRate;
            if (pTenor) tenorSelect.value = pTenor;
            if (pScheme && ['flat', 'anuitas', 'sliding'].includes(pScheme)) {
                schemeSelect.value = pScheme;
            }
            recalculateLive();
        });
    }

    // Char counter
    if (catatanTextarea && charCount) {
        catatanTextarea.addEventListener('input', function() {
            charCount.textContent = this.value.length;
        });
        charCount.textContent = catatanTextarea.value.length;
    }

    // Initial run
    recalculateLive();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
