<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

expire_old_simulations();

$pdo = db();
$user_id = (int)current_user()['id'];

// Fetch all simulation threads for this user grouped by thread_code
$sql = "
    SELECT 
        cs.thread_code,
        cs.vehicle_id,
        cs.sales_id,
        v.name AS vehicle_name,
        v.model AS vehicle_model,
        v.year AS vehicle_year,
        v.price AS vehicle_price,
        v.image AS vehicle_image,
        b.name AS brand_name,
        s.name AS sales_name,
        s.phone AS sales_phone,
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
        WHERE user_id = :uid
        GROUP BY thread_code
    ) t_group
    JOIN credit_simulations cs ON cs.id = t_group.first_id
    JOIN credit_simulations latest ON latest.id = t_group.max_id
    JOIN credit_simulations cs_all ON cs_all.thread_code = cs.thread_code
    JOIN vehicles v ON cs.vehicle_id = v.id
    JOIN brands b ON v.brand_id = b.id
    LEFT JOIN users s ON latest.sales_id = s.id
    GROUP BY cs.thread_code
    ORDER BY latest.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([':uid' => $user_id]);
$threads = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sidebarTitle = 'User Panel';
$sidebarMenu = [
    ['url' => '/user/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/user/simulations.php', 'label' => 'Simulasi Saya', 'icon' => 'percent'],
    ['url' => '/user/purchases.php', 'label' => 'Pengajuan Pembelian', 'icon' => 'cart'],
    ['url' => '/user/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/user/service-bookings.php', 'label' => 'Booking Servis', 'icon' => 'wrench'],
    ['url' => '/user/profile.php', 'label' => 'Profil', 'icon' => 'user'],
];
$pageTitle = 'Simulasi Kredit Saya';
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
.sim-thread-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    margin-bottom: 20px;
    overflow: hidden;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.sim-thread-card:hover {
    box-shadow: var(--shadow-md);
    transform: translateY(-2px);
}
.sim-thread-header {
    padding: 16px 20px;
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
.sim-thread-code-tag {
    font-family: monospace;
    font-size: 13px;
    font-weight: 700;
    color: var(--primary);
    background: var(--surface-blue);
    padding: 4px 10px;
    border-radius: var(--radius-sm);
    border: 1px solid rgba(13, 87, 228, 0.2);
}
.sim-thread-body {
    padding: 20px;
    display: grid;
    grid-template-columns: 180px 1fr auto;
    gap: 20px;
    align-items: center;
}
@media (max-width: 991px) {
    .sim-thread-body {
        grid-template-columns: 1fr;
        gap: 16px;
    }
}
.sim-veh-thumb {
    width: 100%;
    height: 120px;
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--surface-low);
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--border);
}
.sim-veh-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.sim-thread-main h3 {
    font-size: 17px;
    font-weight: 700;
    color: var(--secondary);
    margin: 0 0 6px;
}
.sim-meta-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 12px;
}
.sim-meta-pill {
    font-size: 12px;
    font-weight: 600;
    background: var(--surface);
    color: var(--text-muted);
    padding: 3px 8px;
    border-radius: var(--radius-pill);
    border: 1px solid var(--border);
}
.sim-metrics-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    background: var(--surface);
    padding: 12px 14px;
    border-radius: var(--radius);
    border: 1px solid var(--border);
}
@media (max-width: 640px) {
    .sim-metrics-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
.sim-metric-item {
    font-size: 11px;
    color: var(--text-muted);
}
.sim-metric-val {
    font-size: 13px;
    font-weight: 700;
    color: var(--secondary);
    margin-top: 2px;
}
.sim-thread-actions {
    display: flex;
    flex-direction: column;
    gap: 8px;
    align-items: flex-end;
}
@media (max-width: 991px) {
    .sim-thread-actions {
        align-items: stretch;
    }
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

            <div class="sim-page-header">
                <div class="sim-page-title">
                    <h1>Simulasi Kredit Saya</h1>
                    <p>Daftar simulasi dua arah dan penawaran langsung dari tim konsultan sales GarasiGo</p>
                </div>
                <div>
                    <a href="/credit-simulation.php" class="btn btn-primary" style="display:inline-flex;align-items:center;gap:8px;font-weight:700;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                        <span>Hitung Simulasi Baru</span>
                    </a>
                </div>
            </div>

            <?php if (empty($threads)): ?>
                <div class="card">
                    <div class="card-body empty-state" style="padding:56px 24px;text-align:center;">
                        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="var(--border-strong)" stroke-width="1.5" style="margin:0 auto 16px;">
                            <rect width="16" height="20" x="4" y="2" rx="2"/>
                            <line x1="8" x2="16" y1="6" y2="6"/>
                            <line x1="16" x2="16" y1="14" y2="18"/>
                            <path d="M16 10h.01M12 10h.01M8 10h.01M16 14h.01M12 14h.01M8 14h.01M16 18h.01M12 18h.01M8 18h.01"/>
                        </svg>
                        <h3 style="font-size:18px;font-weight:700;color:var(--secondary);margin-bottom:6px;">Belum Ada Riwayat Simulasi</h3>
                        <p style="font-size:14px;color:var(--text-muted);max-width:480px;margin:0 auto 20px;">
                            Anda belum memiliki percakapan simulasi kredit dengan sales. Gunakan kalkulator pembiayaan resmi GarasiGo dan kirimkan simulasi pertama Anda!
                        </p>
                        <a href="/credit-simulation.php" class="btn btn-primary">Buka Kalkulator Simulasi</a>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($threads as $t): ?>
                    <?php
                    $statusClass = 'badge-secondary';
                    $statusText = ucfirst($t['latest_status']);
                    switch ($t['latest_status']) {
                        case 'terkirim':
                            $statusClass = ($t['latest_sender'] === 'sales') ? 'badge-primary' : 'badge-warning';
                            $statusText = ($t['latest_sender'] === 'sales') ? 'Ada Balasan Sales' : 'Terkirim ke Sales';
                            break;
                        case 'dilihat':
                            $statusClass = 'badge-info';
                            $statusText = 'Sedang Ditinjau Sales';
                            break;
                        case 'disetujui':
                            $statusClass = 'badge-success';
                            $statusText = 'Disetujui (Jadi Pengajuan)';
                            break;
                        case 'ditolak':
                            $statusClass = 'badge-danger';
                            $statusText = 'Ditolak';
                            break;
                        case 'kedaluwarsa':
                            $statusClass = 'badge-secondary';
                            $statusText = 'Kedaluwarsa';
                            break;
                    }

                    $rateMonthly = round(((float)$t['latest_bunga_per_tahun']) / 12, 4);
                    $schemeLabel = ucfirst($t['latest_jenis_bunga']);
                    if ($t['latest_jenis_bunga'] === 'sliding') $schemeLabel = 'Efektif Menurun';
                    if ($t['latest_jenis_bunga'] === 'anuitas') $schemeLabel = 'Efektif Anuitas';
                    ?>
                    <div class="sim-thread-card">
                        <div class="sim-thread-header">
                            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                <span class="sim-thread-code-tag"><?= e($t['thread_code']) ?></span>
                                <span class="badge <?= $statusClass ?>"><?= e($statusText) ?></span>
                                <span style="font-size:12px;color:var(--text-muted);">
                                    Versi <?= (int)$t['total_versions'] ?> &bull; Update: <?= date('d M Y, H:i', strtotime($t['latest_created_at'])) ?> WIB
                                </span>
                            </div>
                            <div>
                                <span style="font-size:13px;font-weight:600;color:var(--secondary);">
                                    Sales: <?= !empty($t['sales_name']) ? e($t['sales_name']) : '<em class="text-muted">Ditugaskan Otomatis</em>' ?>
                                </span>
                            </div>
                        </div>

                        <div class="sim-thread-body">
                            <!-- Thumbnail -->
                            <div class="sim-veh-thumb">
                                <?php if (!empty($t['vehicle_image']) && file_exists(__DIR__ . '/../uploads/vehicles/' . $t['vehicle_image'])): ?>
                                    <img src="/uploads/vehicles/<?= e($t['vehicle_image']) ?>" alt="<?= e($t['vehicle_name']) ?>">
                                <?php else: ?>
                                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--border-strong)" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                <?php endif; ?>
                            </div>

                            <!-- Main Vehicle & Latest Parameters -->
                            <div class="sim-thread-main">
                                <h3><?= e($t['brand_name'] . ' ' . $t['vehicle_name']) ?></h3>
                                <div class="sim-meta-pills">
                                    <span class="sim-meta-pill">Tahun <?= e($t['vehicle_year']) ?></span>
                                    <span class="sim-meta-pill">Harga OTR: <?= format_rupiah($t['vehicle_price']) ?></span>
                                    <span class="sim-meta-pill" style="color:var(--primary);font-weight:700;">Skema: <?= e($schemeLabel) ?></span>
                                </div>

                                <div class="sim-metrics-grid">
                                    <div class="sim-metric-item">
                                        <div>Uang Muka (DP)</div>
                                        <div class="sim-metric-val"><?= format_rupiah($t['latest_dp']) ?></div>
                                    </div>
                                    <div class="sim-metric-item">
                                        <div>Tenor (Bulan)</div>
                                        <div class="sim-metric-val"><?= (int)$t['latest_tenor'] ?> Bln (<?= round($t['latest_tenor']/12, 1) ?> Thn)</div>
                                    </div>
                                    <div class="sim-metric-item">
                                        <div>Suku Bunga / Thn</div>
                                        <div class="sim-metric-val" style="color:var(--primary);"><?= (float)$t['latest_bunga_per_tahun'] ?>%</div>
                                    </div>
                                    <div class="sim-metric-item">
                                        <div>Cicilan per Bulan</div>
                                        <div class="sim-metric-val" style="color:var(--primary);">
                                            <?php if ($t['latest_jenis_bunga'] === 'sliding'): ?>
                                                <?= format_rupiah($t['latest_cicilan_awal']) ?>
                                            <?php else: ?>
                                                <?= format_rupiah($t['latest_cicilan_awal']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- CTA Button -->
                            <div class="sim-thread-actions">
                                <a href="/user/simulation-detail.php?thread=<?= urlencode($t['thread_code']) ?>" class="btn btn-primary" style="white-space:nowrap;font-weight:700;">
                                    <span>Lihat Riwayat Versi &rarr;</span>
                                </a>
                                <?php if ($t['latest_sender'] === 'sales' && in_array($t['latest_status'], ['terkirim', 'dilihat'])): ?>
                                    <span style="font-size:11px;font-weight:700;color:var(--primary);display:inline-flex;align-items:center;gap:4px;">
                                        <span style="width:6px;height:6px;border-radius:50%;background:var(--primary);"></span>
                                        Perlu tanggapan Anda
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
