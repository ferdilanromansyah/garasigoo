<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('sales');

expire_old_simulations();

$pdo = db();
$sales_id = (int)current_user()['id'];

// Handle Claim Thread Action ("Ambil Thread")
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'claim_thread') {
    verify_csrf();
    $thread_code = trim($_POST['thread_code'] ?? '');

    if (empty($thread_code)) {
        flash('error', 'Kode thread simulasi tidak valid.');
        redirect('/sales/simulations.php?tab=open');
    }

    // Verify thread exists and has sales_id IS NULL
    $checkStmt = $pdo->prepare("SELECT id, sales_id, status FROM credit_simulations WHERE thread_code = ? ORDER BY id ASC LIMIT 1");
    $checkStmt->execute([$thread_code]);
    $existing = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        flash('error', 'Thread simulasi tidak ditemukan.');
        redirect('/sales/simulations.php?tab=open');
    }

    if ($existing['sales_id'] !== null && (int)$existing['sales_id'] !== $sales_id) {
        flash('error', 'Thread ini sudah diambil oleh sales lain.');
        redirect('/sales/simulations.php?tab=open');
    }

    // Assign to current sales and update status to 'dilihat' if it was 'terkirim'
    $updStmt = $pdo->prepare("
        UPDATE credit_simulations 
        SET sales_id = ?, 
            status = CASE WHEN status = 'terkirim' THEN 'dilihat' ELSE status END,
            updated_at = NOW() 
        WHERE thread_code = ?
    ");
    $updStmt->execute([$sales_id, $thread_code]);

    log_activity($sales_id, 'claim_simulation_thread', 'credit_simulations', $existing['id'], "Sales #{$sales_id} claimed simulation thread #{$thread_code}");

    flash('success', "Berhasil mengambil thread #{$thread_code}! Anda kini ditugaskan menangani simulasi ini.");
    redirect("/sales/simulation-detail.php?thread=" . urlencode($thread_code));
}

// Filters & Tabs
$tab = $_GET['tab'] ?? 'my'; // 'my' = Thread Saya, 'open' = Thread Terbuka
if (!in_array($tab, ['my', 'open'])) {
    $tab = 'my';
}
$status = trim($_GET['status'] ?? '');
$search = trim($_GET['search'] ?? '');

// Count statistics
$cntMyStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT thread_code) FROM credit_simulations WHERE sales_id = ?
");
$cntMyStmt->execute([$sales_id]);
$totalMyThreads = (int)$cntMyStmt->fetchColumn();

$cntOpenStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT thread_code) FROM credit_simulations WHERE sales_id IS NULL AND status IN ('terkirim', 'dilihat')
");
$cntOpenStmt->execute();
$totalOpenThreads = (int)$cntOpenStmt->fetchColumn();

$cntPendingStmt = $pdo->prepare("
    SELECT COUNT(DISTINCT t_grp.thread_code)
    FROM (
        SELECT thread_code, MAX(id) as max_id
        FROM credit_simulations
        WHERE sales_id = ?
        GROUP BY thread_code
    ) t_grp
    JOIN credit_simulations latest ON latest.id = t_grp.max_id
    WHERE latest.pengirim_role = 'user' AND latest.status IN ('terkirim', 'dilihat')
");
$cntPendingStmt->execute([$sales_id]);
$totalPendingAction = (int)$cntPendingStmt->fetchColumn();

// Query threads based on tab and filters
$sql = "
    SELECT 
        t_group.thread_code,
        cs.vehicle_id,
        cs.user_id,
        latest.sales_id,
        v.name AS vehicle_name,
        v.model AS vehicle_model,
        v.year AS vehicle_year,
        v.price AS vehicle_price,
        v.image AS vehicle_image,
        b.name AS brand_name,
        u.name AS customer_name,
        u.email AS customer_email,
        u.phone AS customer_phone,
        s.name AS sales_name,
        COUNT(cs_all.id) AS total_versions,
        latest.id AS latest_id,
        latest.pengirim_role AS latest_sender,
        latest.jenis_bunga AS latest_jenis_bunga,
        latest.dp AS latest_dp,
        latest.tenor AS latest_tenor,
        latest.bunga_per_tahun AS latest_bunga_per_tahun,
        latest.cicilan_awal AS latest_cicilan_awal,
        latest.cicilan_akhir AS latest_cicilan_akhir,
        latest.total_bunga AS latest_total_bunga,
        latest.total_bayar AS latest_total_bayar,
        latest.catatan AS latest_catatan,
        latest.status AS latest_status,
        latest.created_at AS latest_created_at
    FROM (
        SELECT thread_code, MIN(id) AS first_id, MAX(id) AS max_id
        FROM credit_simulations
        GROUP BY thread_code
    ) t_group
    JOIN credit_simulations cs ON cs.id = t_group.first_id
    JOIN credit_simulations latest ON latest.id = t_group.max_id
    JOIN credit_simulations cs_all ON cs_all.thread_code = t_group.thread_code
    JOIN vehicles v ON cs.vehicle_id = v.id
    JOIN brands b ON v.brand_id = b.id
    JOIN users u ON cs.user_id = u.id
    LEFT JOIN users s ON latest.sales_id = s.id
    WHERE 1=1
";

$params = [];

if ($tab === 'open') {
    $sql .= " AND latest.sales_id IS NULL";
} else {
    // Strictly my threads (prevents IDOR: sales can never query or view other sales threads)
    $sql .= " AND latest.sales_id = :sales_id";
    $params[':sales_id'] = $sales_id;
}

if (!empty($status)) {
    $sql .= " AND latest.status = :status";
    $params[':status'] = $status;
}

if (!empty($search)) {
    $sql .= " AND (
        t_group.thread_code LIKE :search 
        OR v.name LIKE :search 
        OR b.name LIKE :search 
        OR u.name LIKE :search 
        OR u.phone LIKE :search 
        OR u.email LIKE :search
    )";
    $params[':search'] = '%' . $search . '%';
}

$sql .= " GROUP BY t_group.thread_code ORDER BY latest.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$threads = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
$pageTitle = 'Simulasi Kredit Dua Arah';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.sim-page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
}
.sim-page-title h1 {
    font-size: 24px;
    font-weight: 700;
    color: var(--secondary);
    margin: 0 0 4px;
}
.sim-page-title p {
    font-size: 13px;
    color: var(--text-muted);
    margin: 0;
}

/* Tab Navigation */
.sim-tabs-row {
    display: flex;
    align-items: center;
    gap: 12px;
    border-bottom: 2px solid var(--border);
    margin-bottom: 20px;
}
.sim-tab-item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 18px;
    font-size: 14px;
    font-weight: 600;
    color: var(--text-muted);
    text-decoration: none;
    border-bottom: 2px solid transparent;
    margin-bottom: -2px;
    transition: all 0.2s ease;
}
.sim-tab-item:hover {
    color: var(--primary);
}
.sim-tab-item.active {
    color: var(--primary);
    border-bottom-color: var(--primary);
}
.sim-tab-badge {
    background: var(--surface);
    color: var(--secondary);
    padding: 2px 8px;
    border-radius: var(--radius-pill);
    font-size: 11px;
    font-weight: 700;
    border: 1px solid var(--border);
}
.sim-tab-item.active .sim-tab-badge {
    background: var(--surface-blue);
    color: var(--primary);
    border-color: rgba(13, 87, 228, 0.3);
}

/* Stats Overview */
.sim-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.sim-stat-box {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 16px 20px;
    box-shadow: var(--shadow-sm);
    display: flex;
    align-items: center;
    gap: 14px;
}
.sim-stat-icon {
    width: 44px;
    height: 44px;
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.sim-stat-num {
    font-size: 22px;
    font-weight: 800;
    color: var(--secondary);
    line-height: 1.2;
}
.sim-stat-lbl {
    font-size: 12px;
    color: var(--text-muted);
    font-weight: 500;
}

/* Filter Bar */
.sim-filter-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 16px 20px;
    box-shadow: var(--shadow-sm);
    margin-bottom: 24px;
}
.sim-filter-form {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.sim-search-input-wrap {
    flex: 1;
    min-width: 240px;
    position: relative;
}
.sim-search-input-wrap svg {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted);
    pointer-events: none;
}
.sim-search-input-wrap input {
    width: 100%;
    padding-left: 36px;
}

/* Thread Cards */
.sim-card-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.sim-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
}
.sim-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-md);
    border-color: var(--border-strong);
}
.sim-card-header {
    padding: 14px 20px;
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.sim-card-body {
    padding: 20px;
    display: grid;
    grid-template-columns: 280px 1fr 200px;
    gap: 20px;
    align-items: center;
}
@media (max-width: 992px) {
    .sim-card-body {
        grid-template-columns: 1fr;
        gap: 16px;
    }
}

.sim-user-meta {
    display: flex;
    align-items: center;
    gap: 12px;
}
.sim-avatar-circle {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--surface-blue);
    color: var(--primary);
    font-weight: 700;
    font-size: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    border: 1px solid rgba(13, 87, 228, 0.2);
}
.sim-veh-meta {
    display: flex;
    align-items: center;
    gap: 14px;
}
.sim-thumb-img {
    width: 72px;
    height: 52px;
    border-radius: var(--radius);
    object-fit: cover;
    background: var(--surface-low);
    border: 1px solid var(--border);
    flex-shrink: 0;
}
.sim-metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 12px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 12px 14px;
}
.sim-metric-item {
    font-size: 12px;
}
.sim-metric-lbl {
    color: var(--text-muted);
    margin-bottom: 2px;
}
.sim-metric-val {
    font-weight: 700;
    color: var(--secondary);
}

.sim-card-footer {
    padding: 12px 20px;
    background: var(--white);
    border-top: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

            <!-- Page Title -->
            <div class="sim-page-header">
                <div class="sim-page-title">
                    <h1>Negosiasi Simulasi Kredit</h1>
                    <p>Kelola simulasi dua arah dari calon pembeli, tinjau penawaran, dan kirimkan simulasi balasan.</p>
                </div>
            </div>

            <!-- Stats Overview -->
            <div class="sim-stats-grid">
                <div class="sim-stat-box">
                    <div class="sim-stat-icon" style="background:var(--surface-blue);color:var(--primary);">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </div>
                    <div>
                        <div class="sim-stat-num"><?= $totalMyThreads ?></div>
                        <div class="sim-stat-lbl">Thread Saya</div>
                    </div>
                </div>
                <div class="sim-stat-box">
                    <div class="sim-stat-icon" style="background:rgba(239, 68, 68, 0.1);color:var(--danger);">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </div>
                    <div>
                        <div class="sim-stat-num"><?= $totalPendingAction ?></div>
                        <div class="sim-stat-lbl">Perlu Respon Segera</div>
                    </div>
                </div>
                <div class="sim-stat-box">
                    <div class="sim-stat-icon" style="background:rgba(245, 158, 11, 0.1);color:var(--warning);">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </div>
                    <div>
                        <div class="sim-stat-num"><?= $totalOpenThreads ?></div>
                        <div class="sim-stat-lbl">Thread Terbuka (Belum Diambil)</div>
                    </div>
                </div>
            </div>

            <!-- Tab Navigation -->
            <div class="sim-tabs-row">
                <a href="/sales/simulations.php?tab=my<?= !empty($status) ? '&status=' . urlencode($status) : '' ?>" class="sim-tab-item <?= $tab === 'my' ? 'active' : '' ?>">
                    <span>Thread Saya</span>
                    <span class="sim-tab-badge"><?= $totalMyThreads ?></span>
                </a>
                <a href="/sales/simulations.php?tab=open<?= !empty($status) ? '&status=' . urlencode($status) : '' ?>" class="sim-tab-item <?= $tab === 'open' ? 'active' : '' ?>">
                    <span>Thread Terbuka (Pool Sales)</span>
                    <span class="sim-tab-badge" style="<?= $totalOpenThreads > 0 ? 'background:var(--warning);color:var(--white);border-color:var(--warning);' : '' ?>"><?= $totalOpenThreads ?></span>
                </a>
            </div>

            <!-- Filter Card -->
            <div class="sim-filter-card">
                <form action="/sales/simulations.php" method="GET" class="sim-filter-form">
                    <input type="hidden" name="tab" value="<?= e($tab) ?>">
                    
                    <div class="sim-search-input-wrap">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="text" name="search" class="form-control" placeholder="Cari kode thread, kendaraan, nama/telp pelanggan..." value="<?= e($search) ?>">
                    </div>

                    <div style="min-width: 180px;">
                        <select name="status" class="form-control" onchange="this.form.submit()">
                            <option value="">Semua Status</option>
                            <option value="terkirim" <?= $status === 'terkirim' ? 'selected' : '' ?>>Terkirim (Baru)</option>
                            <option value="dilihat" <?= $status === 'dilihat' ? 'selected' : '' ?>>Dilihat / Ditinjau</option>
                            <option value="disetujui" <?= $status === 'disetujui' ? 'selected' : '' ?>>Disetujui User</option>
                            <option value="ditolak" <?= $status === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                            <option value="kedaluwarsa" <?= $status === 'kedaluwarsa' ? 'selected' : '' ?>>Kedaluwarsa</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <?php if (!empty($search) || !empty($status)): ?>
                        <a href="/sales/simulations.php?tab=<?= e($tab) ?>" class="btn btn-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Thread List -->
            <?php if (empty($threads)): ?>
                <div class="card" style="text-align:center;padding:48px 24px;">
                    <div style="width:64px;height:64px;border-radius:50%;background:var(--surface);display:inline-flex;align-items:center;justify-content:center;color:var(--text-muted);margin-bottom:16px;">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                    </div>
                    <h3 style="font-size:18px;font-weight:700;color:var(--secondary);margin:0 0 8px;">Tidak Ada Simulasi Ditemukan</h3>
                    <p style="font-size:13px;color:var(--text-muted);max-width:440px;margin:0 auto 16px;">
                        <?= $tab === 'open' 
                            ? 'Saat ini belum ada thread simulasi terbuka di antrian. Calon pembeli yang mengajukan simulasi tanpa memilih sales spesifik akan tampil di sini.' 
                            : 'Belum ada thread simulasi kredit yang ditugaskan kepada Anda sesuai kriteria filter saat ini.' ?>
                    </p>
                    <?php if (!empty($search) || !empty($status)): ?>
                        <a href="/sales/simulations.php?tab=<?= e($tab) ?>" class="btn btn-secondary btn-sm" style="display:inline-flex;">Reset Filter</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="sim-card-list">
                    <?php foreach ($threads as $t): ?>
                        <?php
                        $stClass = 'badge-secondary';
                        $stLabel = ucfirst($t['latest_status']);
                        if ($t['latest_status'] === 'terkirim') { 
                            $stClass = ($t['latest_sender'] === 'user') ? 'badge-warning' : 'badge-primary'; 
                            $stLabel = ($t['latest_sender'] === 'user') ? 'Menunggu Respon Sales' : 'Terkirim ke User'; 
                        }
                        if ($t['latest_status'] === 'dilihat') { $stClass = 'badge-info'; $stLabel = 'Ditinjau'; }
                        if ($t['latest_status'] === 'disetujui') { $stClass = 'badge-success'; $stLabel = 'Disetujui User'; }
                        if ($t['latest_status'] === 'ditolak') { $stClass = 'badge-danger'; $stLabel = 'Ditolak'; }
                        if ($t['latest_status'] === 'kedaluwarsa') { $stClass = 'badge-secondary'; $stLabel = 'Kedaluwarsa'; }

                        $ratePerMonth = round(((float)$t['latest_bunga_per_tahun']) / 12, 4);
                        $isOpenThread = empty($t['sales_id']);
                        ?>
                        <div class="sim-card">
                            <div class="sim-card-header">
                                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                    <span style="font-family:monospace;font-weight:700;font-size:13px;color:var(--primary);">#<?= e($t['thread_code']) ?></span>
                                    <span class="badge <?= $stClass ?>"><?= e($stLabel) ?></span>
                                    <span class="badge badge-secondary" style="font-size:11px;">Versi <?= (int)$t['total_versions'] ?></span>
                                    <?php if ($t['latest_sender'] === 'user'): ?>
                                        <span class="badge badge-warning" style="font-size:11px;">Pelanggan menunggu balasan</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:12px;color:var(--text-muted);">
                                    Diperbarui: <?= date('d M Y, H:i', strtotime($t['latest_created_at'])) ?> WIB
                                </div>
                            </div>

                            <div class="sim-card-body">
                                <!-- Customer Info -->
                                <div class="sim-user-meta">
                                    <div class="sim-avatar-circle">
                                        <?= e(strtoupper(mb_substr($t['customer_name'] ?? 'U', 0, 1))) ?>
                                    </div>
                                    <div>
                                        <div style="font-weight:700;font-size:14px;color:var(--secondary);"><?= e($t['customer_name']) ?></div>
                                        <div style="font-size:12px;color:var(--text-muted);"><?= e($t['customer_phone'] ?? '-') ?></div>
                                        <div style="font-size:11px;color:var(--text-muted);"><?= e($t['customer_email']) ?></div>
                                    </div>
                                </div>

                                <!-- Vehicle & Financial Metrics -->
                                <div>
                                    <div class="sim-veh-meta" style="margin-bottom:12px;">
                                        <?php if (!empty($t['vehicle_image']) && file_exists(__DIR__ . '/../uploads/vehicles/' . $t['vehicle_image'])): ?>
                                            <img src="/uploads/vehicles/<?= e($t['vehicle_image']) ?>" alt="<?= e($t['vehicle_name']) ?>" class="sim-thumb-img">
                                        <?php else: ?>
                                            <div class="sim-thumb-img" style="display:flex;align-items:center;justify-content:center;">
                                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="var(--border-strong)" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                            </div>
                                        <?php endif; ?>
                                        <div>
                                            <div style="font-size:11px;font-weight:700;color:var(--primary);text-transform:uppercase;"><?= e($t['brand_name']) ?></div>
                                            <div style="font-size:14px;font-weight:700;color:var(--secondary);"><?= e($t['vehicle_name']) ?> (<?= e($t['vehicle_year']) ?>)</div>
                                            <div style="font-size:12px;color:var(--text-muted);">OTR: <?= format_rupiah($t['vehicle_price']) ?></div>
                                        </div>
                                    </div>

                                    <div class="sim-metrics-grid">
                                        <div class="sim-metric-item">
                                            <div class="sim-metric-lbl">Uang Muka (DP)</div>
                                            <div class="sim-metric-val"><?= format_rupiah($t['latest_dp']) ?></div>
                                        </div>
                                        <div class="sim-metric-item">
                                            <div class="sim-metric-lbl">Tenor & Skema</div>
                                            <div class="sim-metric-val"><?= (int)$t['latest_tenor'] ?> bln (<?= ucfirst(e($t['latest_jenis_bunga'])) ?>)</div>
                                        </div>
                                        <div class="sim-metric-item">
                                            <div class="sim-metric-lbl">Bunga / Tahun</div>
                                            <div class="sim-metric-val"><?= number_format((float)$t['latest_bunga_per_tahun'], 2, ',', '.') ?>%</div>
                                        </div>
                                        <div class="sim-metric-item">
                                            <div class="sim-metric-lbl">Cicilan / Bulan</div>
                                            <div class="sim-metric-val" style="color:var(--primary);">
                                                <?php if ($t['latest_jenis_bunga'] === 'sliding'): ?>
                                                    <?= format_rupiah($t['latest_cicilan_awal']) ?> - <?= format_rupiah($t['latest_cicilan_akhir']) ?>
                                                <?php else: ?>
                                                    <?= format_rupiah($t['latest_cicilan_awal']) ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Action Buttons -->
                                <div style="display:flex;flex-direction:column;gap:8px;justify-content:center;">
                                    <?php if ($isOpenThread): ?>
                                        <form action="/sales/simulations.php" method="POST" style="margin:0;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="claim_thread">
                                            <input type="hidden" name="thread_code" value="<?= e($t['thread_code']) ?>">
                                            <button type="submit" class="btn btn-primary btn-sm" style="width:100%;display:inline-flex;align-items:center;justify-content:center;gap:6px;">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
                                                <span>Ambil Thread</span>
                                            </button>
                                        </form>
                                        <a href="/sales/simulation-detail.php?thread=<?= urlencode($t['thread_code']) ?>" class="btn btn-secondary btn-sm" style="width:100%;text-align:center;">Pratinjau</a>
                                    <?php else: ?>
                                        <a href="/sales/simulation-detail.php?thread=<?= urlencode($t['thread_code']) ?>" class="btn btn-primary btn-sm" style="width:100%;display:inline-flex;align-items:center;justify-content:center;gap:6px;">
                                            <span>Buka Timeline</span>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="sim-card-footer">
                                <div style="font-size:12px;color:var(--text-muted);display:flex;align-items:center;gap:6px;">
                                    <span>Pengirim terakhir: <strong><?= $t['latest_sender'] === 'sales' ? 'Sales (' . e($t['sales_name'] ?? 'Anda') . ')' : 'Pelanggan (' . e($t['customer_name']) . ')' ?></strong></span>
                                </div>
                                <?php if (!empty($t['latest_catatan'])): ?>
                                    <div style="font-size:12px;color:var(--text-muted);font-style:italic;max-width:500px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                        &ldquo;<?= e(mb_substr($t['latest_catatan'], 0, 80)) ?><?= mb_strlen($t['latest_catatan']) > 80 ? '...' : '' ?>&rdquo;
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
