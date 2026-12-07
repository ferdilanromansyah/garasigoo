<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
$user_id = current_user()['id'];
$purchase_id = $_GET['id'] ?? null;

if (!$purchase_id) {
    redirect('/user/purchases.php');
}

$stmt = $pdo->prepare("SELECT pr.*, v.name as vehicle_name, v.model as vehicle_model, v.year, v.color, v.price, v.image as vehicle_image, v.transmission, v.fuel_type,
                       b.name as brand_name, 
                       cp.name as package_name, cp.interest_rate,
                       s.name as sales_name, s.phone as sales_phone, s.email as sales_email
                       FROM purchase_requests pr 
                       JOIN vehicles v ON pr.vehicle_id = v.id 
                       JOIN brands b ON v.brand_id = b.id 
                       LEFT JOIN credit_packages cp ON pr.credit_package_id = cp.id
                       LEFT JOIN users s ON pr.sales_id = s.id
                       WHERE pr.id = ? AND pr.user_id = ?");
$stmt->execute([$purchase_id, $user_id]);
$purchase = $stmt->fetch();

if (!$purchase) {
    flash('error', 'Pengajuan tidak ditemukan.');
    redirect('/user/purchases.php');
}

// Fetch linked credit application & documents if present
$creditApp = null;
$creditAppDocs = [];
if (!empty($purchase['credit_application_id'])) {
    $caStmt = $pdo->prepare("SELECT * FROM credit_applications WHERE id = ? AND user_id = ? LIMIT 1");
    $caStmt->execute([(int)$purchase['credit_application_id'], $user_id]);
    $creditApp = $caStmt->fetch(PDO::FETCH_ASSOC);
    if ($creditApp) {
        $creditApp['nik_plain'] = ca_decrypt($creditApp['nik']);
        $creditApp['nama_ibu_plain'] = ca_decrypt($creditApp['nama_ibu_kandung']);
        $creditAppDocs = ca_get_application_documents($pdo, (int)$creditApp['id']);
    }
}

// Handle document re-upload when marked perlu_perbaikan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reupload_credit_doc') {
    verify_csrf();
    $docJenis = trim((string)($_POST['doc_jenis'] ?? ''));
    if (!$creditApp || empty($creditAppDocs[$docJenis]) || $creditAppDocs[$docJenis]['status'] !== 'perlu_perbaikan') {
        flash('error', 'Dokumen tidak dapat diunggah ulang.');
    } elseif (empty($_FILES['replacement_file']['name'])) {
        flash('error', 'Silakan pilih file dokumen pengganti.');
    } else {
        $res = ca_store_uploaded_document($pdo, (int)$creditApp['id'], $docJenis, $_FILES['replacement_file']);
        if ($res === true) {
            log_activity($user_id, 'reupload_credit_document', 'credit_application_documents', (int)$creditAppDocs[$docJenis]['id'], "User mengunggah ulang dokumen {$docJenis} untuk pengajuan #{$purchase_id}");
            flash('success', 'Dokumen berhasil diunggah ulang dan menunggu verifikasi sales.');
        } else {
            flash('error', $res);
        }
    }
    redirect('/user/purchase-detail.php?id=' . (int)$purchase_id);
}

// Fetch existing review for this purchase request
$revStmt = $pdo->prepare("SELECT * FROM sales_reviews WHERE purchase_request_id = ? LIMIT 1");
$revStmt->execute([$purchase_id]);
$existingReview = $revStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
    verify_csrf();
    if ($purchase['status'] !== 'completed' || empty($purchase['sales_id'])) {
        flash('error', 'Review hanya dapat diberikan untuk pengajuan yang sudah selesai dan ditangani oleh sales.');
    } elseif ($existingReview) {
        flash('error', 'Anda sudah memberikan review untuk pengajuan ini.');
    } else {
        $rating = (int)($_POST['rating'] ?? 0);
        $komentar = trim($_POST['komentar'] ?? '');
        if ($rating < 1 || $rating > 5) {
            flash('error', 'Rating harus antara 1 sampai 5 bintang.');
        } elseif (mb_strlen($komentar) > 500) {
            flash('error', 'Komentar maksimal 500 karakter.');
        } else {
            $insRev = $pdo->prepare("INSERT INTO sales_reviews (purchase_request_id, user_id, sales_id, rating, komentar, status, created_at) VALUES (?, ?, ?, ?, ?, 'tampil', NOW())");
            $insRev->execute([$purchase_id, $user_id, (int)$purchase['sales_id'], $rating, $komentar]);
            $revId = $pdo->lastInsertId();
            log_activity($user_id, 'create', 'sales_reviews', $revId, "Customer memberi rating {$rating}/5 untuk sales #{$purchase['sales_id']} (PR #{$purchase_id})");
            flash('success', 'Terima kasih! Review Anda berhasil dikirim.');
        }
    }
    redirect('/user/purchase-detail.php?id=' . (int)$purchase_id);
}

$sidebarTitle = 'User Panel';
$sidebarMenu = [
    ['url' => '/user/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/user/simulations.php', 'label' => 'Simulasi Saya', 'icon' => 'percent'],
    ['url' => '/user/purchases.php', 'label' => 'Pengajuan Pembelian', 'icon' => 'cart'],
    ['url' => '/user/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/user/service-bookings.php', 'label' => 'Booking Servis', 'icon' => 'wrench'],
    ['url' => '/user/profile.php', 'label' => 'Profil', 'icon' => 'user'],
];

$pageTitle = 'Detail Pengajuan #' . $purchase['id'];

// Status mappings
$statusBadgeClass = 'badge-secondary';
$statusLabel = ucfirst($purchase['status']);

switch ($purchase['status']) {
    case 'submitted':
    case 'pending':
        $statusBadgeClass = 'badge-warning';
        $statusLabel = 'Menunggu Konfirmasi';
        break;
    case 'processing':
        $statusBadgeClass = 'badge-info';
        $statusLabel = 'Sedang Diproses';
        break;
    case 'follow_up':
        $statusBadgeClass = 'badge-primary';
        $statusLabel = 'Dalam Tindak Lanjut Sales';
        break;
    case 'waiting_payment':
        $statusBadgeClass = 'badge-warning';
        $statusLabel = 'Menunggu Pembayaran';
        break;
    case 'completed':
    case 'approved':
        $statusBadgeClass = 'badge-success';
        $statusLabel = 'Transaksi Selesai';
        break;
    case 'rejected':
    case 'cancelled':
        $statusBadgeClass = 'badge-danger';
        $statusLabel = 'Dibatalkan / Ditolak';
        break;
}

// Stepper index
$stepOrder = ['submitted' => 1, 'pending' => 1, 'processing' => 2, 'follow_up' => 3, 'waiting_payment' => 4, 'completed' => 5];
$currentStep = $stepOrder[$purchase['status']] ?? 1;
$isRejected = in_array($purchase['status'], ['rejected', 'cancelled']);

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.order-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
}
.order-header-title h1 {
    margin: 0;
    font-size: 24px;
    font-weight: 700;
    color: var(--secondary);
    display: flex;
    align-items: center;
    gap: 10px;
}
.order-stepper-box {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 24px 28px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-sm);
}
.order-stepper {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    position: relative;
    gap: 8px;
}
.order-stepper::before {
    content: '';
    position: absolute;
    top: 18px;
    left: 8%;
    right: 8%;
    height: 3px;
    background: var(--surface-low);
    z-index: 1;
}
.stepper-step {
    position: relative;
    z-index: 2;
    text-align: center;
}
.stepper-circle {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: var(--white);
    border: 2px solid var(--border);
    color: var(--text-muted);
    font-size: 14px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 10px;
    transition: all 0.2s ease;
}
.stepper-step.completed .stepper-circle {
    background: var(--primary);
    border-color: var(--primary);
    color: var(--white);
}
.stepper-step.active .stepper-circle {
    background: var(--white);
    border-color: var(--primary);
    color: var(--primary);
    box-shadow: 0 0 0 4px rgba(13, 87, 228, 0.15);
}
.stepper-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--text-muted);
}
.stepper-step.completed .stepper-label,
.stepper-step.active .stepper-label {
    color: var(--secondary);
}

.order-detail-grid {
    display: grid;
    grid-template-columns: 1.7fr 1.1fr;
    gap: 24px;
    align-items: start;
}
@media (max-width: 991px) {
    .order-detail-grid {
        grid-template-columns: 1fr;
    }
    .order-stepper {
        grid-template-columns: repeat(2, 1fr);
        gap: 16px;
    }
    .order-stepper::before {
        display: none;
    }
}

.car-summary-card {
    display: flex;
    gap: 20px;
    padding: 20px;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    background: var(--surface);
    margin-bottom: 20px;
}
@media (max-width: 576px) {
    .car-summary-card {
        flex-direction: column;
    }
}
.car-summary-thumb {
    width: 190px;
    height: 125px;
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--surface-low);
    flex-shrink: 0;
}
.car-summary-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.car-summary-thumb-placeholder {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--surface-low);
    color: var(--text-muted);
}
.car-summary-info {
    flex: 1;
}
.car-summary-brand {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--primary);
    margin-bottom: 4px;
}
.car-summary-name {
    font-size: 18px;
    font-weight: 700;
    color: var(--secondary);
    margin: 0 0 8px;
}
.car-summary-specs {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 12px;
}
.car-spec-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    font-weight: 500;
    color: var(--text-muted);
    background: var(--white);
    border: 1px solid var(--border);
    padding: 3px 10px;
    border-radius: var(--radius-pill);
}
.car-summary-price {
    font-size: 18px;
    font-weight: 800;
    color: var(--secondary);
}

.finance-breakdown-table {
    width: 100%;
    border-collapse: collapse;
}
.finance-breakdown-table tr {
    border-bottom: 1px solid var(--border);
}
.finance-breakdown-table tr:last-child {
    border-bottom: none;
}
.finance-breakdown-table td {
    padding: 12px 0;
    font-size: 14px;
}
.finance-breakdown-table td:first-child {
    color: var(--text-muted);
}
.finance-breakdown-table td:last-child {
    text-align: right;
    font-weight: 600;
    color: var(--secondary);
}

.sales-advisor-card {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    margin-bottom: 16px;
}
.sales-avatar {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: var(--primary);
    color: var(--white);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: 700;
    flex-shrink: 0;
}
.sales-details h4 {
    margin: 0 0 2px;
    font-size: 15px;
    font-weight: 700;
    color: var(--secondary);
}
.sales-details p {
    margin: 0;
    font-size: 13px;
    color: var(--text-muted);
}
.btn-whatsapp {
    background-color: #25D366;
    color: #ffffff !important;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: var(--radius);
    padding: 10px 16px;
    text-decoration: none;
    transition: background-color 0.2s;
    width: 100%;
}
.btn-whatsapp:hover {
    background-color: #1EBE5D;
}
.meta-info-list {
    list-style: none;
    padding: 0;
    margin: 0;
}
.meta-info-list li {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
}
.meta-info-list li:last-child {
    border-bottom: none;
}
.meta-info-list span {
    color: var(--text-muted);
}
.meta-info-list strong {
    color: var(--secondary);
    font-weight: 600;
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

            <!-- Header Action Bar -->
            <div class="order-header-bar">
                <div class="order-header-title">
                    <h1>
                        <span>Pengajuan Pembelian #<?= e($purchase['id']) ?></span>
                        <span class="badge <?= $statusBadgeClass ?>"><?= e($statusLabel) ?></span>
                    </h1>
                </div>
                <div class="d-flex gap-2">
                    <a href="/user/purchases.php" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                        <span>Daftar Pesanan</span>
                    </a>
                    <a href="/vehicle-detail.php?id=<?= e($purchase['vehicle_id']) ?>" class="btn btn-primary btn-sm" target="_blank" style="display:inline-flex;align-items:center;gap:6px;">
                        <span>Lihat Mobil</span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                </div>
            </div>

            <!-- Status Stepper Box -->
            <div class="order-stepper-box">
                <?php if ($isRejected): ?>
                    <div class="alert alert-danger" style="margin:0;display:flex;align-items:center;gap:12px;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                        <div>
                            <strong>Pengajuan ini telah ditutup / dibatalkan.</strong>
                            <div style="font-size:13px;margin-top:2px;">Silakan hubungi konsultan sales kami jika Anda memiliki pertanyaan atau ingin melakukan pengajuan ulang.</div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="order-stepper">
                        <div class="stepper-step <?= $currentStep > 1 ? 'completed' : ($currentStep === 1 ? 'active' : '') ?>">
                            <div class="stepper-circle">
                                <?= $currentStep > 1 ? '✓' : '1' ?>
                            </div>
                            <div class="stepper-label">Diajukan</div>
                        </div>
                        <div class="stepper-step <?= $currentStep > 2 ? 'completed' : ($currentStep === 2 ? 'active' : '') ?>">
                            <div class="stepper-circle">
                                <?= $currentStep > 2 ? '✓' : '2' ?>
                            </div>
                            <div class="stepper-label">Verifikasi Data</div>
                        </div>
                        <div class="stepper-step <?= $currentStep > 3 ? 'completed' : ($currentStep === 3 ? 'active' : '') ?>">
                            <div class="stepper-circle">
                                <?= $currentStep > 3 ? '✓' : '3' ?>
                            </div>
                            <div class="stepper-label">Konsultasi Sales</div>
                        </div>
                        <div class="stepper-step <?= $currentStep > 4 ? 'completed' : ($currentStep === 4 ? 'active' : '') ?>">
                            <div class="stepper-circle">
                                <?= $currentStep > 4 ? '✓' : '4' ?>
                            </div>
                            <div class="stepper-label">Pembayaran</div>
                        </div>
                        <div class="stepper-step <?= $currentStep >= 5 ? 'completed' : '' ?>">
                            <div class="stepper-circle">
                                <?= $currentStep >= 5 ? '✓' : '5' ?>
                            </div>
                            <div class="stepper-label">Serah Terima</div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Two-Column Main Grid -->
            <div class="order-detail-grid">
                <!-- Left Column (Vehicle & Finance Details) -->
                <div>
                    <!-- Vehicle Card -->
                    <div class="card mb-4">
                        <div class="card-header" style="border-bottom:1px solid var(--border);padding:16px 20px;">
                            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Unit Kendaraan</h3>
                        </div>
                        <div class="card-body" style="padding:20px;">
                            <div class="car-summary-card">
                                <div class="car-summary-thumb">
                                    <?php if (!empty($purchase['vehicle_image']) && file_exists(__DIR__ . '/../uploads/vehicles/' . $purchase['vehicle_image'])): ?>
                                        <img src="/uploads/vehicles/<?= e($purchase['vehicle_image']) ?>" alt="<?= e($purchase['vehicle_name']) ?>">
                                    <?php else: ?>
                                        <div class="car-summary-thumb-placeholder">
                                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="car-summary-info">
                                    <div class="car-summary-brand"><?= e($purchase['brand_name']) ?></div>
                                    <h4 class="car-summary-name"><?= e($purchase['vehicle_name']) ?> <?= e($purchase['vehicle_model']) ?></h4>
                                    <div class="car-summary-specs">
                                        <span class="car-spec-pill">Tahun <?= e($purchase['year']) ?></span>
                                        <?php if (!empty($purchase['color'])): ?>
                                            <span class="car-spec-pill">Warna <?= e($purchase['color']) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($purchase['transmission'])): ?>
                                            <span class="car-spec-pill"><?= ucfirst(e($purchase['transmission'])) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($purchase['fuel_type'])): ?>
                                            <span class="car-spec-pill"><?= ucfirst(e($purchase['fuel_type'])) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="car-summary-price"><?= format_rupiah($purchase['price']) ?></div>
                                </div>
                            </div>

                            <a href="/vehicle-detail.php?id=<?= e($purchase['vehicle_id']) ?>" class="btn btn-secondary btn-sm" target="_blank" style="width:100%;text-align:center;">
                                Buka Lembar Spesifikasi Lengkap Mobil &rarr;
                            </a>
                        </div>
                    </div>

                    <!-- Finance Card -->
                    <div class="card mb-4">
                        <div class="card-header" style="border-bottom:1px solid var(--border);padding:16px 20px;display:flex;justify-content:space-between;align-items:center;">
                            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Rincian Pembiayaan</h3>
                            <span class="badge <?= ($purchase['credit_package_id'] || $purchase['tenor']) ? 'badge-primary' : 'badge-success' ?>" style="font-size:12px;">
                                <?= ($purchase['credit_package_id'] || $purchase['tenor']) ? 'Kredit Multiguna' : 'Cash Keras (Tunai)' ?>
                            </span>
                        </div>
                        <div class="card-body" style="padding:20px;">
                            <table class="finance-breakdown-table">
                                <tr>
                                    <td>Metode Pembayaran</td>
                                    <td><?= ($purchase['credit_package_id'] || $purchase['tenor']) ? 'Kredit (Leasing Rekanan)' : 'Pembayaran Tunai (Cash)' ?></td>
                                </tr>
                                <tr>
                                    <td>Harga On The Road (OTR)</td>
                                    <td><?= format_rupiah($purchase['price']) ?></td>
                                </tr>
                                <tr>
                                    <td>Uang Muka (DP Disetorkan)</td>
                                    <td style="color:var(--primary);"><?= format_rupiah($purchase['dp']) ?></td>
                                </tr>
                                <?php if ($purchase['credit_package_id'] || $purchase['tenor']): ?>
                                    <tr>
                                        <td>Paket Kredit</td>
                                        <td><?= !empty($purchase['package_name']) ? e($purchase['package_name']) : 'Kustomisasi Manual' ?></td>
                                    </tr>
                                    <tr>
                                        <td>Skema Bunga</td>
                                        <td>
                                            <?php if (($purchase['jenis_bunga'] ?? 'flat') === 'sliding'): ?>
                                                <span class="badge badge-warning">Efektif Menurun (Sliding)</span>
                                            <?php elseif (($purchase['jenis_bunga'] ?? 'flat') === 'anuitas'): ?>
                                                <span class="badge badge-primary">Efektif (Anuitas)</span>
                                            <?php else: ?>
                                                <span class="badge badge-secondary">Flat</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Suku Bunga</td>
                                        <td><?= e($purchase['interest_rate']) ?>% / tahun</td>
                                    </tr>
                                    <tr>
                                        <td>Masa Angsuran (Tenor)</td>
                                        <td><?= e($purchase['tenor']) ?> Bulan (<?= round($purchase['tenor'] / 12, 1) ?> Tahun)</td>
                                    </tr>
                                    <?php if (!empty($purchase['total_interest'])): ?>
                                        <tr>
                                            <td>Total Beban Bunga</td>
                                            <td style="color:var(--warning);font-weight:600;"><?= format_rupiah($purchase['total_interest']) ?></td>
                                        </tr>
                                    <?php endif; ?>
                                    <tr style="background:var(--surface);border-radius:var(--radius);">
                                        <td style="padding:16px;font-weight:700;color:var(--secondary);font-size:15px;">Cicilan per Bulan</td>
                                        <td style="padding:16px;font-size:20px;font-weight:800;color:var(--primary);">
                                            <?php if (($purchase['jenis_bunga'] ?? 'flat') === 'sliding'): ?>
                                                <?php
                                                $calcDetail = calculate_credit((float)$purchase['price'], (float)$purchase['dp'], (int)$purchase['tenor'], (float)$purchase['interest_rate'], 'sliding');
                                                ?>
                                                <div style="font-size: 16px; font-weight: 800;">
                                                    <?= format_rupiah($calcDetail['first_installment']) ?> (bln 1)
                                                    <span style="font-size:13px;font-weight:600;color:var(--text-muted);display:block;">turun hingga <?= format_rupiah($calcDetail['last_installment']) ?> (bln <?= $purchase['tenor'] ?>)</span>
                                                </div>
                                            <?php else: ?>
                                                <?= format_rupiah($purchase['monthly_installment']) ?>
                                                <span style="font-size:12px;font-weight:500;color:var(--text-muted);display:block;">/ bulan</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <tr style="background:var(--surface);border-radius:var(--radius);">
                                        <td style="padding:16px;font-weight:700;color:var(--secondary);font-size:15px;">Pelunasan Cash</td>
                                        <td style="padding:16px;font-size:20px;font-weight:800;color:var(--success);">
                                            <?= format_rupiah(max(0, $purchase['price'] - $purchase['dp'])) ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </table>

                            <?php if (($purchase['credit_package_id'] || $purchase['tenor']) && !empty($purchase['principal_percentage']) && !empty($purchase['interest_percentage'])): ?>
                                <div style="margin-top: 16px; padding: 12px 14px; background: var(--surface); border-radius: var(--radius-sm); border: 1px solid var(--border);">
                                    <div style="display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; margin-bottom: 6px;">
                                        <span style="color: var(--secondary);">Proporsi Pembayaran:</span>
                                        <span style="color: var(--primary);">Pokok <?= round($purchase['principal_percentage']) ?>% · Bunga <?= round($purchase['interest_percentage']) ?>%</span>
                                    </div>
                                    <div style="height: 8px; width: 100%; border-radius: 4px; overflow: hidden; display: flex; background: #e2e8f0;">
                                        <div style="width: <?= $purchase['principal_percentage'] ?>%; background: var(--primary);"></div>
                                        <div style="width: <?= $purchase['interest_percentage'] ?>%; background: var(--warning);"></div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (($purchase['credit_package_id'] || $purchase['tenor']) && in_array($purchase['jenis_bunga'] ?? 'flat', ['anuitas', 'sliding'])): ?>
                                <?php
                                $isSliding = ($purchase['jenis_bunga'] ?? '') === 'sliding';
                                $amortSchedule = generate_amortization_schedule((float)$purchase['price'], (float)$purchase['dp'], (int)$purchase['tenor'], (float)$purchase['interest_rate'], $isSliding ? 'sliding' : 'anuitas');
                                ?>
                                <details style="margin-top:20px;border:1px solid var(--border);border-radius:var(--radius);overflow:hidden;background:#fff;" <?= $isSliding ? 'open' : '' ?>>
                                    <summary style="padding:12px 16px;background:var(--surface);cursor:pointer;font-weight:600;font-size:14px;color:var(--secondary);display:flex;justify-content:space-between;align-items:center;">
                                        <span>📊 Rincian Angsuran per Bulan (Tabel Amortisasi <?= $isSliding ? 'Efektif Menurun' : 'Anuitas' ?>)</span>
                                        <span style="font-size:11px;color:var(--text-muted);font-weight:normal;">Klik untuk buka/tutup</span>
                                    </summary>
                                    <div style="padding:12px;overflow-x:auto;">
                                        <table class="table" style="width:100%;font-size:12px;border-collapse:collapse;margin:0;">
                                            <thead>
                                                <tr style="background:var(--surface);border-bottom:2px solid var(--border);text-align:left;">
                                                    <th style="padding:8px 6px;">Bulan</th>
                                                    <th style="padding:8px 6px;">Sisa Pokok Awal</th>
                                                    <th style="padding:8px 6px;">Porsi Bunga (% Cicilan)</th>
                                                    <th style="padding:8px 6px;">Porsi Pokok</th>
                                                    <th style="padding:8px 6px;">Cicilan</th>
                                                    <th style="padding:8px 6px;">Sisa Pokok Akhir</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($amortSchedule as $row): ?>
                                                    <tr style="border-bottom:1px solid var(--border);">
                                                        <td style="padding:8px 6px;font-weight:600;"><?= $row['month'] ?></td>
                                                        <td style="padding:8px 6px;"><?= format_rupiah($row['beginning_balance']) ?></td>
                                                        <td style="padding:8px 6px;color:var(--warning);"><?= format_rupiah($row['interest_portion']) ?> <small style="color:var(--text-muted);">(<?= $row['interest_percentage'] ?>%)</small></td>
                                                        <td style="padding:8px 6px;color:var(--primary);"><?= format_rupiah($row['principal_portion']) ?></td>
                                                        <td style="padding:8px 6px;font-weight:600;"><?= format_rupiah($row['monthly_installment']) ?></td>
                                                        <td style="padding:8px 6px;"><?= format_rupiah($row['ending_balance']) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Notes Card -->
                    <?php if (!empty($purchase['notes'])): ?>
                    <div class="card mb-4">
                        <div class="card-header" style="border-bottom:1px solid var(--border);padding:16px 20px;">
                            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Catatan Tambahan</h3>
                        </div>
                        <div class="card-body" style="padding:20px;color:var(--text);line-height:1.6;font-size:14px;">
                            <?= nl2br(e($purchase['notes'])) ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Credit Application Status & Document Revision Card -->
                    <?php if ($creditApp): ?>
                    <?php $caLabels = ca_labels(); ?>
                    <div class="card mb-4" id="aplikasi-kredit">
                        <div class="card-header" style="border-bottom:1px solid var(--border);padding:16px 20px;display:flex;justify-content:space-between;align-items:center;">
                            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Data Aplikasi Kredit (#<?= (int)$creditApp['id'] ?>)</h3>
                            <span class="badge badge-primary"><?= e(ucfirst($creditApp['status'])) ?></span>
                        </div>
                        <div class="card-body" style="padding:20px;">
                            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;font-size:13px;margin-bottom:16px;">
                                <div>Pemohon: <strong><?= e($creditApp['nama_lengkap']) ?></strong></div>
                                <div>NIK: <strong><?= e($creditApp['nik_plain']) ?></strong></div>
                                <div>Pekerjaan: <strong><?= e($caLabels['jenis_pekerjaan'][$creditApp['jenis_pekerjaan'] ?? ''] ?? '-') ?></strong></div>
                                <div>Penghasilan: <strong><?= format_rupiah($creditApp['penghasilan_bulanan']) ?></strong></div>
                            </div>

                            <h4 style="margin:0 0 10px;font-size:14px;font-weight:700;color:var(--secondary);">Status Dokumen Pendukung</h4>
                            <?php foreach ($creditAppDocs as $docKey => $docRow): ?>
                                <?php
                                    $docMeta = $caLabels['dokumen'][$docKey] ?? ['label' => $docKey];
                                    $dStatus = $docRow['status'];
                                    $dBadge = $dStatus === 'diterima' ? 'badge-success' : ($dStatus === 'perlu_perbaikan' ? 'badge-danger' : 'badge-warning');
                                    $dLabel = $dStatus === 'diterima' ? 'Diterima' : ($dStatus === 'perlu_perbaikan' ? 'Perlu Perbaikan' : 'Menunggu Verifikasi');
                                ?>
                                <div style="border:1px solid var(--border);border-radius:var(--radius);padding:12px;margin-bottom:10px;background:var(--surface);">
                                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                                        <div>
                                            <strong><?= e($docMeta['label']) ?></strong>
                                            <span class="badge <?= $dBadge ?>" style="margin-left:6px;"><?= e($dLabel) ?></span>
                                        </div>
                                        <a href="/credit-doc-view.php?id=<?= (int)$docRow['id'] ?>" target="_blank" class="btn btn-sm btn-secondary">Lihat File</a>
                                    </div>
                                    <?php if ($dStatus === 'perlu_perbaikan'): ?>
                                        <div style="margin-top:8px;padding:10px;border-radius:var(--radius-sm);background:var(--white);border-left:3px solid var(--danger);font-size:13px;">
                                            <strong style="color:var(--danger);">Catatan Sales:</strong> <?= e($docRow['catatan_sales'] ?: 'Mohon unggah ulang dokumen yang lebih jelas.') ?>
                                        </div>
                                        <form method="POST" action="" enctype="multipart/form-data" style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reupload_credit_doc">
                                            <input type="hidden" name="doc_jenis" value="<?= e($docKey) ?>">
                                            <input type="file" name="replacement_file" accept=".jpg,.jpeg,.png,.pdf" class="form-control" style="flex:1;min-width:200px;" required>
                                            <button type="submit" class="btn btn-sm btn-primary">Unggah Ulang</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Customer Review Card (only for completed purchase with assigned sales) -->
                    <?php if ($purchase['status'] === 'completed' && !empty($purchase['sales_id'])): ?>
                    <div class="card mb-4" id="review-sales">
                        <div class="card-header" style="border-bottom:1px solid var(--border);padding:16px 20px;">
                            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Penilaian Layanan Sales</h3>
                        </div>
                        <div class="card-body" style="padding:20px;">
                            <?php if ($existingReview): ?>
                                <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                                    <span class="badge badge-success">Review Terkirim</span>
                                    <strong style="color:var(--warning);font-size:16px;"><?= str_repeat('★', (int)$existingReview['rating']) . str_repeat('☆', 5 - (int)$existingReview['rating']) ?></strong>
                                    <span style="font-size:13px;color:var(--text-muted);">(<?= (int)$existingReview['rating'] ?>/5)</span>
                                </div>
                                <?php if (!empty($existingReview['komentar'])): ?>
                                    <p style="margin:0;font-size:14px;color:var(--text);line-height:1.5;"><?= nl2br(e($existingReview['komentar'])) ?></p>
                                <?php endif; ?>
                            <?php else: ?>
                                <form method="POST" action="">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="submit_review">
                                    <div class="form-group">
                                        <label class="form-label">Rating untuk <?= e($purchase['sales_name']) ?> (1&ndash;5 Bintang)</label>
                                        <div>
                                            <div class="star-rating-group" role="radiogroup" aria-label="Rating Sales">
                                                <?php for ($st = 5; $st >= 1; $st--): ?>
                                                    <input type="radio" id="star<?= $st ?>" name="rating" value="<?= $st ?>" <?= $st === 5 ? 'required' : '' ?>>
                                                    <label for="star<?= $st ?>" title="<?= $st ?> Bintang">&#9733;</label>
                                                <?php endfor; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label" for="komentar">Komentar (Opsional, maks 500 karakter)</label>
                                        <textarea id="komentar" name="komentar" class="form-control" rows="3" maxlength="500" placeholder="Bagikan pengalaman Anda dilayani oleh sales kami..."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Kirim Review</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Right Column (Sales Advisor & Meta) -->
                <div>
                    <!-- Sales Advisor Card -->
                    <div class="card mb-4">
                        <div class="card-header" style="border-bottom:1px solid var(--border);padding:16px 20px;">
                            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Konsultan Sales Anda</h3>
                        </div>
                        <div class="card-body" style="padding:20px;">
                            <?php if ($purchase['sales_name']): ?>
                                <div class="sales-advisor-card">
                                    <div class="sales-avatar">
                                        <?= e(strtoupper(mb_substr($purchase['sales_name'], 0, 1))) ?>
                                    </div>
                                    <div class="sales-details">
                                        <h4><?= e($purchase['sales_name']) ?></h4>
                                        <p>Sales Consultant GarasiGo</p>
                                        <p style="font-weight:600;margin-top:2px;color:var(--secondary);"><?= e($purchase['sales_phone']) ?></p>
                                    </div>
                                </div>
                                
                                <?php if (!empty($purchase['sales_phone'])): 
                                    $waNumber = preg_replace('/[^0-9]/', '', $purchase['sales_phone']);
                                    if (str_starts_with($waNumber, '0')) {
                                        $waNumber = '62' . substr($waNumber, 1);
                                    }
                                    $waText = urlencode("Halo {$purchase['sales_name']}, saya ingin menanyakan progres Pengajuan Pembelian #{$purchase['id']} untuk unit {$purchase['brand_name']} {$purchase['vehicle_name']} di GarasiGo.");
                                ?>
                                    <a href="https://wa.me/<?= e($waNumber) ?>?text=<?= $waText ?>" target="_blank" class="btn-whatsapp">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                        <span>Hubungi Sales via WhatsApp</span>
                                    </a>
                                <?php endif; ?>
                            <?php else: ?>
                                <div style="text-align:center;padding:24px 16px;background:var(--surface);border-radius:var(--radius);border:1px dashed var(--border);">
                                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--text-muted)" stroke-width="1.5" style="margin:0 auto 10px;"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                                    <div style="font-weight:600;font-size:14px;color:var(--secondary);margin-bottom:4px;">Menunggu Penugasan Sales</div>
                                    <div style="font-size:13px;color:var(--text-muted);">Admin GarasiGo sedang menugaskan perwakilan sales terdekat untuk menangani berkas Anda.</div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Meta Information Card -->
                    <div class="card mb-4">
                        <div class="card-header" style="border-bottom:1px solid var(--border);padding:16px 20px;">
                            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Informasi Pesanan</h3>
                        </div>
                        <div class="card-body" style="padding:20px;">
                            <ul class="meta-info-list">
                                <li>
                                    <span>Nomor Pengajuan</span>
                                    <strong>#<?= e($purchase['id']) ?></strong>
                                </li>
                                <li>
                                    <span>Tanggal Diajukan</span>
                                    <strong><?= e(date('d M Y, H:i', strtotime($purchase['created_at']))) ?> WIB</strong>
                                </li>
                                <li>
                                    <span>Terakhir Diperbarui</span>
                                    <strong><?= e(date('d M Y, H:i', strtotime($purchase['updated_at']))) ?> WIB</strong>
                                </li>
                                <li>
                                    <span>Status Dokumen</span>
                                    <strong style="color:var(--primary);"><?= e($statusLabel) ?></strong>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Customer Support Card -->
                    <div class="card">
                        <div class="card-body" style="padding:20px;background:var(--surface-blue);border:1px solid rgba(13,87,228,0.2);border-radius:var(--radius-md);">
                            <div style="font-weight:700;font-size:14px;color:var(--primary);margin-bottom:6px;display:flex;align-items:center;gap:6px;">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                                <span>Butuh Bantuan Cepat?</span>
                            </div>
                            <p style="font-size:13px;color:var(--text);margin:0 0 12px;line-height:1.5;">
                                Layanan konsumen GarasiGo siap membantu setiap hari kerja (Senin - Sabtu, 08:30 - 18:00 WIB).
                            </p>
                            <a href="mailto:support@garasigo.local" class="btn btn-secondary btn-sm" style="width:100%;text-align:center;background:var(--white);">
                                Email Bantuan GarasiGo
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
