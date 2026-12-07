<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
cleanup_expired_rejected_credit_applications($pdo);
$user_id = (int)current_user()['id'];

// Fetch latest applicant details from database
$userStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$user_id]);
$applicant = $userStmt->fetch(PDO::FETCH_ASSOC) ?: current_user();

// URL parameter parsing
$vehicle_id = $_GET['vehicle_id'] ?? null;
$selectedPackageId = $_GET['credit_package_id'] ?? null;
$paramDp = isset($_GET['dp']) && is_numeric($_GET['dp']) ? (float)$_GET['dp'] : null;
$paramTenor = isset($_GET['tenor']) && is_numeric($_GET['tenor']) ? (int)$_GET['tenor'] : null;
$paymentMode = strtolower(trim($_GET['payment'] ?? ''));
$fromThread = trim((string)($_GET['from_thread'] ?? ''));
$hasCreditIntentParam = ($paymentMode !== 'cash') && (
    !empty($_GET['credit_package_id']) ||
    !empty($_GET['jenis_bunga']) ||
    isset($_GET['dp']) ||
    isset($_GET['tenor'])
);
$initialJenisBunga = strtolower(trim($_GET['jenis_bunga'] ?? 'flat'));
if (!in_array($initialJenisBunga, ['flat', 'anuitas', 'sliding'])) {
    $initialJenisBunga = 'flat';
}

$vehicle = null;
if (!empty($vehicle_id) && is_numeric($vehicle_id)) {
    $stmt = $pdo->prepare("
        SELECT v.*, b.name as brand_name 
        FROM vehicles v 
        JOIN brands b ON v.brand_id = b.id 
        WHERE v.id = ? AND v.status = 'tersedia'
    ");
    $stmt->execute([(int)$vehicle_id]);
    $vehicle = $stmt->fetch(PDO::FETCH_ASSOC);
}

$readyCreditApp = $vehicle ? ca_get_ready_application($pdo, $user_id, (int)$vehicle['id']) : null;
$creditAppQuery = [];
if ($vehicle) {
    $creditAppQuery['vehicle_id'] = (int)$vehicle['id'];
    if ($selectedPackageId !== null && $selectedPackageId !== '') {
        $creditAppQuery['credit_package_id'] = $selectedPackageId;
    } elseif ($hasCreditIntentParam) {
        $creditAppQuery['credit_package_id'] = 'custom';
    }
    $creditAppQuery['jenis_bunga'] = $initialJenisBunga;
    if ($paramDp !== null) $creditAppQuery['dp'] = $paramDp;
    if ($paramTenor !== null) $creditAppQuery['tenor'] = $paramTenor;
    if ($fromThread !== '') $creditAppQuery['from_thread'] = $fromThread;
}
$creditAppUrl = '/user/credit-application.php?' . http_build_query($creditAppQuery);

// Redirect to credit-application.php if arriving with credit intent and no 'lengkap' credit application
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $vehicle && $hasCreditIntentParam && !$readyCreditApp) {
    redirect($creditAppUrl);
}

if ($hasCreditIntentParam && empty($selectedPackageId)) {
    $selectedPackageId = 'custom';
}

// Active credit packages for vehicle condition
$credit_packages = [];
if ($vehicle) {
    $stmt = $pdo->prepare("
        SELECT * FROM credit_packages 
        WHERE (vehicle_condition = ? OR vehicle_condition = 'semua') AND status = 'active' 
        ORDER BY tenor ASC, interest_rate ASC, name ASC, FIELD(jenis_bunga, 'flat', 'anuitas', 'sliding') ASC
    ");
    $stmt->execute([$vehicle['condition']]);
    $credit_packages = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Active sales list for selection
$salesList = get_active_sales_with_load($user_id);

// Handle POST Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $vehicle) {
    verify_csrf();
    
    $dp_amount = (float)($_POST['dp_amount'] ?? 0);
    $credit_package_id = (!empty($_POST['credit_package_id']) && $_POST['credit_package_id'] !== 'custom') ? (int)$_POST['credit_package_id'] : null;
    $is_credit = !empty($_POST['credit_package_id']);
    $notes = mb_substr(trim($_POST['notes'] ?? ''), 0, 1000);

    if (!is_numeric($_POST['dp_amount']) || $dp_amount < 0 || $dp_amount >= (float)$vehicle['price']) {
        flash('error', 'Nominal Uang Muka (DP) tidak valid. DP tidak boleh melebihi atau sama dengan harga OTR kendaraan.');
        $_SESSION['old'] = $_POST;
        redirect('/user/purchase-create.php?vehicle_id=' . $vehicle['id'] . ($selectedPackageId ? "&credit_package_id={$selectedPackageId}" : '') . "&jenis_bunga={$initialJenisBunga}");
    }
    
    $tenor = null;
    $rate = null;
    $jenis_bunga = 'flat';
    $monthly_installment = null;
    $total_interest = null;
    $total_payment = null;
    $interest_pct = null;
    $principal_pct = null;
    
    if ($is_credit) {
        if ($credit_package_id) {
            $stmt = $pdo->prepare("SELECT * FROM credit_packages WHERE id = ?");
            $stmt->execute([$credit_package_id]);
            $pkg = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($pkg) {
                $tenor = (int)$pkg['tenor'];
                $rate = (float)$pkg['interest_rate'];
                $jenis_bunga = $pkg['jenis_bunga'] ?? 'flat';
            }
        } else {
            // Manual customization
            $tenor = max(1, (int)($_POST['manual_tenor'] ?? 36));
            $rate = max(0, (float)($_POST['manual_rate'] ?? 4.2));
            $manualJenis = $_POST['manual_jenis_bunga'] ?? 'flat';
            $jenis_bunga = in_array($manualJenis, ['flat', 'anuitas', 'sliding']) ? $manualJenis : 'flat';
        }

        if ($tenor && $rate !== null) {
            $calc = calculate_credit((float)$vehicle['price'], $dp_amount, $tenor, $rate, $jenis_bunga);
            $monthly_installment = $calc['monthly_installment'];
            $total_interest = $calc['total_interest'];
            $total_payment = $calc['total_payment'];
            $interest_pct = $calc['interest_percentage'];
            $principal_pct = $calc['principal_percentage'];
        }
    }

    // Sales selection:
    $sales_id = null;
    $selected_sales_id = !empty($_POST['sales_id']) && $_POST['sales_id'] !== 'auto' ? (int)$_POST['sales_id'] : null;
    if ($selected_sales_id) {
        $sCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'sales' AND status = 'active'");
        $sCheck->execute([$selected_sales_id]);
        $sales_id = $sCheck->fetchColumn() ?: null;
    }
    if (!$sales_id) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'sales' AND status = 'active' ORDER BY RAND() LIMIT 1");
        $stmt->execute();
        $sales = $stmt->fetch(PDO::FETCH_ASSOC);
        $sales_id = $sales ? $sales['id'] : null;
    }

    if ($is_credit && !$readyCreditApp) {
        flash('error', 'Untuk pembelian kredit, silakan lengkapi Data Aplikasi Kredit terlebih dahulu.');
        redirect($creditAppUrl);
    }

    $creditApplicationId = ($is_credit && $readyCreditApp) ? (int)$readyCreditApp['id'] : null;

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO purchase_requests 
            (user_id, vehicle_id, sales_id, credit_package_id, credit_application_id, dp, tenor, interest_rate, jenis_bunga, monthly_installment, total_interest, total_payment, interest_percentage, principal_percentage, status, notes, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, NOW(), NOW())
        ");
        $stmt->execute([
            $user_id, 
            $vehicle['id'], 
            $sales_id, 
            $credit_package_id,
            $creditApplicationId,
            $dp_amount, 
            $tenor, 
            $rate, 
            $jenis_bunga, 
            $monthly_installment, 
            $total_interest, 
            $total_payment, 
            $interest_pct, 
            $principal_pct, 
            $notes
        ]);
        $purchase_id = (int)$pdo->lastInsertId();

        if ($creditApplicationId) {
            $pdo->prepare("UPDATE credit_applications SET status = 'terkunci', vehicle_id = COALESCE(vehicle_id, ?), updated_at = NOW() WHERE id = ? AND user_id = ?")
                ->execute([$vehicle['id'], $creditApplicationId, $user_id]);
        }

        if ($fromThread !== '') {
            $pdo->prepare("UPDATE credit_simulations SET status = 'disetujui', purchase_request_id = ? WHERE thread_code = ? AND user_id = ?")
                ->execute([$purchase_id, $fromThread, $user_id]);
        }

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        flash('error', 'Gagal menyimpan pengajuan pembelian.');
        redirect('/user/purchase-create.php?vehicle_id=' . $vehicle['id']);
    }

    log_activity($user_id, 'create_purchase_request', 'purchase_requests', $purchase_id, "User submitted purchase request (#{$purchase_id}, {$jenis_bunga}) for vehicle {$vehicle['id']}" . ($creditApplicationId ? " with credit app #{$creditApplicationId}" : ' (cash)'));

    flash('success', 'Pengajuan pembelian berhasil dikirim! Tim sales konsultan kami akan segera menghubungi Anda.');
    redirect('/user/purchases.php');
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

$pageTitle = $vehicle ? ('Ajukan Pembelian: ' . $vehicle['brand_name'] . ' ' . $vehicle['name']) : 'Ajukan Pembelian Kendaraan';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
/* Purchase Create Page - Precision Velocity Design System */
.purchase-page-container {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

/* Breadcrumb */
.purchase-breadcrumb {
    margin-bottom: 12px;
}
.purchase-breadcrumb ol {
    list-style: none;
    padding: 0;
    margin: 0;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: var(--text-muted);
}
.purchase-breadcrumb a {
    color: var(--text-muted);
    text-decoration: none;
    transition: color 0.15s ease;
}
.purchase-breadcrumb a:hover {
    color: var(--primary);
}
.purchase-breadcrumb .active {
    color: var(--secondary);
    font-weight: 600;
}
.purchase-breadcrumb .breadcrumb-sep {
    color: var(--border-strong);
}

/* Header & Title */
.purchase-header-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
}
.purchase-title {
    font-size: 24px;
    font-weight: 800;
    color: var(--secondary);
    letter-spacing: -0.02em;
    margin: 0 0 4px;
}
.purchase-subtitle {
    font-size: 13px;
    color: var(--text-muted);
    margin: 0;
}

/* Stepper Indicator */
.purchase-stepper-box {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 16px 24px;
    box-shadow: var(--shadow-sm);
    margin-bottom: 24px;
}
.purchase-stepper {
    display: flex;
    align-items: center;
    justify-content: space-between;
    max-width: 720px;
    margin: 0 auto;
    position: relative;
}
.purchase-step {
    display: flex;
    align-items: center;
    gap: 10px;
    z-index: 2;
    background: var(--white);
    padding: 0 8px;
}
.purchase-step-icon {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 700;
    background: var(--surface-low);
    color: var(--text-muted);
    border: 2px solid var(--border);
    transition: all 0.2s ease;
}
.purchase-step.active .purchase-step-icon {
    background: var(--primary);
    color: var(--white);
    border-color: var(--primary);
    box-shadow: 0 0 0 4px var(--surface-blue);
}
.purchase-step.completed .purchase-step-icon {
    background: var(--success);
    color: var(--white);
    border-color: var(--success);
}
.purchase-step-meta {
    display: flex;
    flex-direction: column;
}
.purchase-step-num {
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.04em;
    color: var(--text-muted);
}
.purchase-step-name {
    font-size: 13px;
    font-weight: 700;
    color: var(--secondary);
}
.purchase-step.active .purchase-step-name {
    color: var(--primary);
}
.purchase-step-line {
    flex: 1;
    height: 2px;
    background: var(--border);
    margin: 0 -4px;
    z-index: 1;
}
.purchase-step-line.completed {
    background: var(--success);
}
@media (max-width: 640px) {
    .purchase-step-meta {
        display: none;
    }
}

/* Two-Column Grid */
.purchase-layout-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 420px;
    gap: 24px;
    align-items: flex-start;
}
@media (max-width: 992px) {
    .purchase-layout-grid {
        grid-template-columns: 1fr;
    }
}

/* Cards & Components */
.form-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    margin-bottom: 24px;
    overflow: hidden;
}
.form-card-header {
    padding: 16px 20px;
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.form-card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--secondary);
    display: flex;
    align-items: center;
    gap: 8px;
}
.form-card-body {
    padding: 20px;
}

/* Data Pemohon Read-Only Grid */
.applicant-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
}
.applicant-item {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 12px 14px;
}
.applicant-label {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    color: var(--text-muted);
    margin-bottom: 4px;
}
.applicant-value {
    font-size: 14px;
    font-weight: 700;
    color: var(--secondary);
    word-break: break-word;
}

/* Segmented Control */
.segmented-control {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    background: var(--surface-low);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 4px;
    gap: 4px;
    margin-bottom: 16px;
}
.segmented-option {
    position: relative;
    cursor: pointer;
    text-align: center;
    margin: 0;
}
.segmented-option input[type="radio"] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
    margin: 0;
}
.segmented-label {
    display: block;
    padding: 8px 10px;
    font-size: 12px;
    font-weight: 600;
    color: var(--text-muted);
    border-radius: var(--radius-sm);
    transition: all 0.2s ease;
    user-select: none;
}
.segmented-option input[type="radio"]:checked + .segmented-label {
    background: var(--white);
    color: var(--primary);
    font-weight: 700;
    box-shadow: var(--shadow-sm);
}
.segmented-option:focus-within .segmented-label {
    outline: 2px solid var(--primary);
}

/* DP Shortcut Pills */
.dp-shortcuts-row {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 8px;
}
.btn-dp-shortcut {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    padding: 5px 10px;
    font-size: 12px;
    font-weight: 600;
    color: var(--secondary);
    cursor: pointer;
    transition: all 0.15s ease;
}
.btn-dp-shortcut:hover {
    background: var(--surface-blue);
    border-color: rgba(13, 87, 228, 0.3);
    color: var(--primary);
}
.btn-dp-shortcut:focus-visible {
    outline: 2px solid var(--primary);
}
.btn-dp-shortcut.active {
    background: var(--primary);
    border-color: var(--primary);
    color: var(--white);
}

/* Sticky Right Column */
.sticky-right-panel {
    position: sticky;
    top: 88px;
}
@media (max-width: 992px) {
    .sticky-right-panel {
        position: static;
    }
}

/* Vehicle Hero Thumbnail Card */
.veh-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    margin-bottom: 20px;
}
.veh-thumb-wrap {
    width: 100%;
    height: 180px;
    background: var(--surface-low);
    position: relative;
    overflow: hidden;
}
.veh-thumb-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.veh-body {
    padding: 18px 20px;
}
.veh-brand-pill {
    font-size: 11px;
    font-weight: 700;
    color: var(--primary);
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 2px;
}
.veh-title {
    font-size: 17px;
    font-weight: 800;
    color: var(--secondary);
    margin: 0 0 10px;
}
.veh-price-tag {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-top: 10px;
    border-top: 1px solid var(--border);
}
.veh-price-num {
    font-size: 18px;
    font-weight: 800;
    color: var(--primary);
}

/* Summary Card */
.summary-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    padding: 20px;
    margin-bottom: 20px;
}
.summary-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    margin-bottom: 16px;
}
.summary-table tr {
    border-bottom: 1px solid var(--border);
}
.summary-table tr:last-child {
    border-bottom: none;
}
.summary-table td {
    padding: 8px 0;
}
.summary-table td:first-child {
    color: var(--text-muted);
}
.summary-table td:last-child {
    text-align: right;
    font-weight: 600;
    color: var(--secondary);
}

/* Installment Banner */
.installment-hero {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px;
    text-align: center;
    margin-bottom: 16px;
}
.installment-hero-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: var(--text-muted);
    margin-bottom: 4px;
}
.installment-hero-amount {
    font-size: 20px;
    font-weight: 800;
    color: var(--primary);
}
.installment-hero-sub {
    font-size: 11px;
    color: var(--text-muted);
    margin-top: 2px;
}

/* Proportion Bar */
.prop-bar-box {
    margin-bottom: 16px;
}
.prop-bar-label {
    display: flex;
    justify-content: space-between;
    font-size: 11px;
    font-weight: 700;
    color: var(--secondary);
    margin-bottom: 6px;
}
.prop-bar-track {
    height: 8px;
    width: 100%;
    border-radius: var(--radius-pill);
    background: var(--surface-low);
    overflow: hidden;
    display: flex;
}
.prop-bar-principal {
    background: var(--primary);
    transition: width 0.3s ease;
}
.prop-bar-interest {
    background: var(--warning);
    transition: width 0.3s ease;
}

/* Collapsible Amortization Table */
.amort-details-box {
    border: 1px solid var(--border);
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--white);
    margin-bottom: 20px;
}
.amort-summary {
    padding: 10px 14px;
    background: var(--surface);
    cursor: pointer;
    font-size: 12px;
    font-weight: 700;
    color: var(--secondary);
    display: flex;
    justify-content: space-between;
    align-items: center;
    user-select: none;
}
.amort-summary::-webkit-details-marker {
    display: none;
}
.amort-table-wrap {
    overflow-x: auto;
    max-height: 260px;
    overflow-y: auto;
}
.amort-table {
    width: 100%;
    min-width: 480px;
    border-collapse: collapse;
    font-size: 11px;
    margin: 0;
}
.amort-table th {
    position: sticky;
    top: 0;
    background: var(--surface-low);
    padding: 6px 10px;
    text-align: left;
    font-weight: 700;
    color: var(--secondary);
    z-index: 1;
    border-bottom: 1px solid var(--border);
}
.amort-table td {
    padding: 6px 10px;
    border-bottom: 1px solid var(--border);
}
.amort-table tr:last-child td {
    border-bottom: none;
}

/* Secondary Action Buttons */
.secondary-actions-box {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

/* Form Controls & Focus States */
.form-control:focus, .form-select:focus {
    border-color: var(--primary);
    outline: 2px solid var(--primary);
    box-shadow: 0 0 0 3px var(--surface-blue);
}
.invalid-feedback-inline {
    display: none;
    color: var(--danger);
    font-size: 12px;
    font-weight: 600;
    margin-top: 4px;
}
.form-control.is-invalid {
    border-color: var(--danger) !important;
    background-color: rgba(220, 38, 38, 0.03);
}

/* Spinner */
.spin {
    animation: spin 0.8s linear infinite;
}
@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content purchase-page-container">
            <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

            <!-- Case 1: Kendaraan Tidak Ditemukan / Parameter Kosong -->
            <?php if (!$vehicle): ?>
                <div class="card" style="text-align:center;padding:56px 24px;max-width:540px;margin:40px auto;border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);">
                    <div style="width:68px;height:68px;border-radius:50%;background:var(--surface-blue);color:var(--primary);display:inline-flex;align-items:center;justify-content:center;margin-bottom:20px;">
                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                    </div>
                    <h2 style="font-size:20px;font-weight:800;color:var(--secondary);margin:0 0 8px;">Unit Kendaraan Belum Dipilih</h2>
                    <p style="font-size:13px;color:var(--text-muted);line-height:1.5;margin:0 0 24px;">
                        Untuk melanjutkan proses pengajuan pembelian resmi, silakan pilih salah satu unit mobil yang tersedia di katalog GarasiGo.
                    </p>
                    <a href="/vehicles.php" class="btn btn-primary" style="display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 24px;font-weight:700;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                        <span>Jelajahi Katalog Mobil Sekarang</span>
                    </a>
                </div>
            <?php else: ?>
                <!-- Case 2: Form Pengajuan Pembelian Valid -->

                <!-- 1. Breadcrumb -->
                <nav class="purchase-breadcrumb" aria-label="Breadcrumb">
                    <ol class="breadcrumb-list">
                        <li><a href="/">Beranda</a></li>
                        <li><span class="breadcrumb-sep">/</span></li>
                        <li><a href="/vehicles.php">Katalog</a></li>
                        <li><span class="breadcrumb-sep">/</span></li>
                        <li><a href="/vehicle-detail.php?id=<?= $vehicle['id'] ?>"><?= e($vehicle['brand_name'] . ' ' . $vehicle['name']) ?></a></li>
                        <li><span class="breadcrumb-sep">/</span></li>
                        <li class="active" aria-current="page">Ajukan Pembelian</li>
                    </ol>
                </nav>

                <!-- 2. Header & Action Row -->
                <div class="purchase-header-row">
                    <div>
                        <h1 class="purchase-title">Ajukan Pembelian</h1>
                        <p class="purchase-subtitle">Isi formulir pembiayaan unit <strong><?= e($vehicle['brand_name'] . ' ' . $vehicle['name']) ?></strong> untuk memproses SPK resmi.</p>
                    </div>
                    <a href="/vehicle-detail.php?id=<?= $vehicle['id'] ?>" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                        <span>Lihat Brosur Unit</span>
                    </a>
                </div>

                <!-- 3. Simple Step Stepper Indicator -->
                <div class="purchase-stepper-box">
                    <div class="purchase-stepper">
                        <div class="purchase-step completed">
                            <div class="purchase-step-icon">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                            </div>
                            <div class="purchase-step-meta">
                                <span class="purchase-step-num">Langkah 1</span>
                                <span class="purchase-step-name">Tinjau Unit</span>
                            </div>
                        </div>
                        <div class="purchase-step-line completed"></div>
                        <div class="purchase-step active">
                            <div class="purchase-step-icon">2</div>
                            <div class="purchase-step-meta">
                                <span class="purchase-step-num">Langkah 2</span>
                                <span class="purchase-step-name">Skema Kredit</span>
                            </div>
                        </div>
                        <div class="purchase-step-line"></div>
                        <div class="purchase-step">
                            <div class="purchase-step-icon">3</div>
                            <div class="purchase-step-meta">
                                <span class="purchase-step-num">Langkah 3</span>
                                <span class="purchase-step-name">Konfirmasi &amp; SPK</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Two-Column Layout -->
                <form action="" method="POST" id="purchaseForm" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" id="vehiclePrice" data-price="<?= (float)$vehicle['price'] ?>" value="<?= (float)$vehicle['price'] ?>">

                    <div class="purchase-layout-grid">
                        <!-- ================= KOLOM KIRI (FORM INPUT) ================= -->
                        <div>
                            <!-- Kartu A: Data Pemohon (Read-Only dari Akun) -->
                            <div class="form-card">
                                <div class="form-card-header">
                                    <h3 class="form-card-title">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                        <span>Data Calon Pembeli (Pemohon)</span>
                                    </h3>
                                    <span class="badge badge-success" style="font-size:11px;">Akun Terverifikasi</span>
                                </div>
                                <div class="form-card-body">
                                    <div class="applicant-grid">
                                        <div class="applicant-item">
                                            <div class="applicant-label">Nama Lengkap</div>
                                            <div class="applicant-value"><?= e($applicant['name'] ?? current_user()['name']) ?></div>
                                        </div>
                                        <div class="applicant-item">
                                            <div class="applicant-label">Alamat Email</div>
                                            <div class="applicant-value"><?= e($applicant['email'] ?? current_user()['email']) ?></div>
                                        </div>
                                        <div class="applicant-item">
                                            <div class="applicant-label">No. Telepon / WhatsApp</div>
                                            <div class="applicant-value"><?= !empty($applicant['phone']) ? e($applicant['phone']) : '<span style="color:var(--text-muted);font-weight:normal;">Belum diisi</span>' ?></div>
                                        </div>
                                        <div class="applicant-item">
                                            <div class="applicant-label">Domisili</div>
                                            <div class="applicant-value"><?= !empty($applicant['address']) ? e(mb_substr($applicant['address'], 0, 35)) . (mb_strlen($applicant['address']) > 35 ? '...' : '') : '<span style="color:var(--text-muted);font-weight:normal;">Alamat belum dicantumkan</span>' ?></div>
                                        </div>
                                    </div>
                                    <div style="font-size:12px;color:var(--text-muted);margin-top:12px;display:flex;align-items:center;gap:6px;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                                        <span>Data kontak di atas diambil otomatis dari akun Anda. Untuk mengubah profil, buka menu <a href="/user/profile.php" target="_blank" style="color:var(--primary);font-weight:600;">Profil Saya</a>.</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Kartu B: Skema Pembiayaan -->
                            <div class="form-card">
                                <div class="form-card-header">
                                    <h3 class="form-card-title">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                                        <span>Skema Pembiayaan &amp; Simulasi</span>
                                    </h3>
                                    <span class="badge badge-primary" id="selectedSchemePill">Kredit Flat</span>
                                </div>
                                <div class="form-card-body">
                                    <!-- 1. Dropdown Paket Kredit -->
                                    <div class="form-group mb-3">
                                        <label class="form-label" for="credit_package_id" style="font-weight:700;">Paket Pembiayaan Leasing Rekanan</label>
                                        <select name="credit_package_id" id="credit_package_id" class="form-control form-select" style="font-weight:600;">
                                            <option value="">-- Beli Cash (Tunai Tanpa Kredit) --</option>
                                            <?php foreach ($credit_packages as $pkg): ?>
                                                <?php
                                                $schemeName = 'Flat';
                                                if ($pkg['jenis_bunga'] === 'anuitas') $schemeName = 'Anuitas';
                                                if ($pkg['jenis_bunga'] === 'sliding') $schemeName = 'Efektif Menurun';
                                                $isSelected = (old('credit_package_id', $selectedPackageId) == $pkg['id']);
                                                ?>
                                                <option value="<?= $pkg['id'] ?>"
                                                        data-tenor="<?= (int)$pkg['tenor'] ?>"
                                                        data-rate="<?= (float)$pkg['interest_rate'] ?>"
                                                        data-scheme="<?= e($pkg['jenis_bunga']) ?>"
                                                        data-name="<?= e($pkg['name']) ?>"
                                                        <?= $isSelected ? 'selected' : '' ?>>
                                                    <?= e($pkg['name']) ?> &bull; <?= (int)$pkg['tenor'] ?> Bln &bull; Bunga <?= floatval($pkg['interest_rate']) ?>% (<?= $schemeName ?>)
                                                </option>
                                            <?php endforeach; ?>
                                            <option value="custom" <?= (old('credit_package_id', $selectedPackageId) === 'custom') ? 'selected' : '' ?>>
                                                Kustomisasi Manual (Tenor &amp; Bunga Sendiri)
                                            </option>
                                        </select>
                                        <small class="text-muted" style="display:block;margin-top:4px;">Pilih salah satu paket leasing rekanan terdaftar atau sesuaikan secara manual.</small>
                                    </div>

                                    <!-- 2. Segmented Control Pilihan Jenis Bunga -->
                                    <div class="form-group mb-3" id="schemeSegmentedGroup">
                                        <label class="form-label" style="font-weight:700;display:block;margin-bottom:6px;">Pilihan Jenis Suku Bunga</label>
                                        <div class="segmented-control" role="radiogroup" aria-label="Pilihan Jenis Suku Bunga">
                                            <label class="segmented-option">
                                                <input type="radio" name="manual_jenis_bunga" value="flat" <?= ($initialJenisBunga === 'flat') ? 'checked' : '' ?>>
                                                <span class="segmented-label">Flat (Bunga Tetap)</span>
                                            </label>
                                            <label class="segmented-option">
                                                <input type="radio" name="manual_jenis_bunga" value="anuitas" <?= ($initialJenisBunga === 'anuitas') ? 'checked' : '' ?>>
                                                <span class="segmented-label">Efektif (Anuitas)</span>
                                            </label>
                                            <label class="segmented-option">
                                                <input type="radio" name="manual_jenis_bunga" value="sliding" <?= ($initialJenisBunga === 'sliding') ? 'checked' : '' ?>>
                                                <span class="segmented-label">Efektif Menurun</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- 3. Input DP dengan Tombol Pintasan -->
                                    <div class="form-group mb-3">
                                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                                            <label class="form-label" for="dp_amount" style="font-weight:700;margin:0;">Uang Muka (DP) - Rp <span class="text-danger">*</span></label>
                                            <span id="dpPercentBadge" class="badge badge-info" style="font-size:11px;">20.0% dari OTR</span>
                                        </div>
                                        <input type="number" step="100000" name="dp_amount" id="dp_amount" class="form-control" 
                                               value="<?= e(old('dp_amount', $paramDp !== null ? round($paramDp) : round((float)$vehicle['price'] * 0.2))) ?>" 
                                               min="0" max="<?= (float)$vehicle['price'] - 1 ?>" required>
                                        
                                        <!-- Tombol Pintasan DP -->
                                        <div class="dp-shortcuts-row">
                                            <span style="font-size:11px;color:var(--text-muted);align-self:center;margin-right:2px;">Pintasan:</span>
                                            <button type="button" class="btn-dp-shortcut active" data-pct="0.20">20%</button>
                                            <button type="button" class="btn-dp-shortcut" data-pct="0.25">25%</button>
                                            <button type="button" class="btn-dp-shortcut" data-pct="0.30">30%</button>
                                            <button type="button" class="btn-dp-shortcut" data-pct="0.40">40%</button>
                                            <button type="button" class="btn-dp-shortcut" data-pct="0.50">50%</button>
                                        </div>
                                        <div class="invalid-feedback-inline" id="dpInlineError">
                                            Nominal DP tidak valid. DP tidak boleh melebihi atau sama dengan harga OTR (<?= format_rupiah($vehicle['price']) ?>).
                                        </div>
                                    </div>

                                    <!-- 4. Tenor & Bunga (Custom / Linked) -->
                                    <div class="row" id="rowTenorRate" style="margin-bottom:16px;">
                                        <div class="col-md-6 mb-2">
                                            <label class="form-label" for="manual_tenor" style="font-weight:700;">Jangka Waktu Tenor (Bulan) <span class="text-danger">*</span></label>
                                            <select name="manual_tenor" id="manual_tenor" class="form-control form-select">
                                                <?php $defaultTenor = $paramTenor ?: 36; ?>
                                                <?php foreach ([12, 24, 36, 48, 60] as $tn): ?>
                                                    <option value="<?= $tn ?>" <?= ($defaultTenor == $tn) ? 'selected' : '' ?>><?= $tn ?> Bulan (<?= $tn / 12 ?> Tahun)</option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div class="invalid-feedback-inline" id="tenorInlineError">Pilihan tenor tidak valid.</div>
                                        </div>
                                        <div class="col-md-6 mb-2">
                                            <label class="form-label" for="manual_rate" style="font-weight:700;">Suku Bunga per Tahun (%) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" min="0" max="40" name="manual_rate" id="manual_rate" class="form-control" value="6.5">
                                            <small class="text-muted" id="calcRatePerMonthHint" style="display:block;margin-top:4px;">Bunga per bulan: ~0,5417%</small>
                                        </div>
                                    </div>

                                    <!-- 5. Pilihan Sales Konsultan -->
                                    <div class="form-group mb-3">
                                        <label class="form-label" for="selectSales" style="font-weight:700;">Pilih Sales Konsultan (Opsional)</label>
                                        <select name="sales_id" id="selectSales" class="form-control form-select">
                                            <option value="auto">Biarkan GarasiGo yang menentukan (Rekomendasi Otomatis)</option>
                                            <?php foreach ($salesList as $s): ?>
                                                <option value="<?= $s['id'] ?>" <?= !empty($s['is_prior']) ? 'selected' : '' ?>>
                                                    <?= e($s['name']) ?> (<?= $s['active_count'] ?> thread aktif) <?= !empty($s['is_prior']) ? '★ Sales Terakhir Anda' : '' ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted" style="display:block;margin-top:4px;">Sales konsultan akan mendampingi proses verifikasi berkas, persetujuan leasing, dan serah terima unit.</small>
                                    </div>

                                    <!-- 6. Kolom Catatan Tambahan -->
                                    <div class="form-group mb-3">
                                        <label class="form-label" for="notes" style="font-weight:700;">Catatan / Keterangan Tambahan (Opsional)</label>
                                        <textarea name="notes" id="notes" class="form-control" rows="3" maxlength="1000" placeholder="Tuliskan catatan khusus, misalnya permintaan warna alternatif, jadwal pengambilan unit, atau pertanyaan terkait asuransi..."><?= e(old('notes')) ?></textarea>
                                        <small class="text-muted" style="display:block;text-align:right;margin-top:2px;"><span id="notesCount">0</span>/1000 karakter</small>
                                    </div>

                                    <!-- 7. Checkbox Persetujuan -->
                                    <div class="form-group mb-4" style="background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:14px;">
                                        <label class="form-check-label" style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;line-height:1.4;">
                                            <input type="checkbox" name="agree_terms" id="agreeTerms" value="1" required style="margin-top:2px;width:16px;height:16px;cursor:pointer;">
                                            <span>
                                                Saya menyatakan data yang diberikan telah benar dan menyetujui ketentuan simulasi serta pemrosesan data pengajuan pembelian resmi oleh <strong>GarasiGo</strong>.
                                            </span>
                                        </label>
                                        <div class="invalid-feedback-inline" id="termsInlineError" style="margin-top:6px;">Harap centang persetujuan sebelum mengirimkan pengajuan.</div>
                                    </div>

                                    <!-- 7.5 Status Data Aplikasi Kredit -->
                                    <div id="creditAppGateBox" class="form-group mb-4" style="border:1px solid <?= $readyCreditApp ? 'var(--success)' : 'var(--warning)' ?>;background:var(--surface);border-radius:var(--radius);padding:14px;">
                                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                                            <div>
                                                <div style="font-size:13px;font-weight:700;color:var(--secondary);">
                                                    Data Aplikasi Kredit:
                                                    <?php if ($readyCreditApp): ?>
                                                        <span class="badge badge-success" style="margin-left:6px;">Lengkap</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-warning" style="margin-left:6px;">Belum Lengkap</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div style="font-size:12px;color:var(--text-muted);margin-top:4px;">
                                                    <?php if ($readyCreditApp): ?>
                                                        Aplikasi #<?= (int)$readyCreditApp['id'] ?> siap dikunci sebagai snapshot saat Anda mengirim pengajuan kredit.
                                                    <?php else: ?>
                                                        Untuk pembelian kredit, tombol Ajukan Pembelian aktif setelah Data Aplikasi Kredit berstatus Lengkap.
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <a href="<?= e($creditAppUrl) ?>" id="creditAppCtaLink" class="btn btn-sm <?= $readyCreditApp ? 'btn-secondary' : 'btn-primary' ?>">
                                                <?= $readyCreditApp ? 'Tinjau / Ubah Data' : 'Isi Data Aplikasi Kredit' ?>
                                            </a>
                                        </div>
                                    </div>

                                    <!-- 8. Tombol Ajukan Pembelian Submit -->
                                    <div>
                                        <button type="submit" id="btnSubmitPurchase" class="btn btn-primary btn-lg" style="width:100%;display:flex;align-items:center;justify-content:center;gap:10px;font-weight:800;padding:14px 20px;">
                                            <span id="btnSubmitIcon">
                                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                            </span>
                                            <span id="btnSubmitText">Ajukan Pembelian Sekarang</span>
                                        </button>
                                        <small class="text-muted" style="display:block;text-align:center;margin-top:8px;font-size:12px;">Pengajuan akan langsung diteruskan ke sistem sales untuk diterbitkan Surat Pesanan Kendaraan (SPK).</small>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- ================= KOLOM KANAN (RINGKASAN STICKY) ================= -->
                        <div>
                            <div class="sticky-right-panel">
                                <!-- Kartu Unit Kendaraan -->
                                <div class="veh-card">
                                    <div class="veh-thumb-wrap">
                                        <?php if (!empty($vehicle['image']) && file_exists(__DIR__ . '/../uploads/vehicles/' . $vehicle['image'])): ?>
                                            <img src="/uploads/vehicles/<?= e($vehicle['image']) ?>" alt="<?= e($vehicle['name']) ?>">
                                        <?php else: ?>
                                            <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--text-muted);">
                                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                            </div>
                                        <?php endif; ?>
                                        <span class="badge <?= ($vehicle['condition'] === 'bekas') ? 'badge-warning' : 'badge-primary' ?>" style="position:absolute;top:12px;left:12px;box-shadow:var(--shadow-sm);">
                                            <?= ucfirst(e($vehicle['condition'])) ?> &bull; Tahun <?= e($vehicle['year']) ?>
                                        </span>
                                    </div>
                                    <div class="veh-body">
                                        <div class="veh-brand-pill"><?= e($vehicle['brand_name']) ?></div>
                                        <h4 class="veh-title"><?= e($vehicle['name']) ?></h4>
                                        <div class="veh-price-tag">
                                            <span style="font-size:12px;color:var(--text-muted);font-weight:600;">Harga On The Road:</span>
                                            <span class="veh-price-num"><?= format_rupiah($vehicle['price']) ?></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Ringkasan Kredit Realtime -->
                                <div class="summary-card" id="summaryCardBox">
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid var(--border);">
                                        <h4 style="margin:0;font-size:15px;font-weight:700;color:var(--secondary);display:flex;align-items:center;gap:6px;">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                                            <span>Rincian Estimasi Kredit</span>
                                        </h4>
                                        <span class="badge badge-info" id="rtSchemeBadge">Flat</span>
                                    </div>

                                    <!-- Highlight Banner Cicilan -->
                                    <div class="installment-hero">
                                        <div class="installment-hero-label">Estimasi Cicilan per Bulan</div>
                                        <div class="installment-hero-amount" id="rtInstallmentAmount">Rp 0</div>
                                        <div class="installment-hero-sub" id="rtInstallmentSub">per bulan &bull; Tenor 36 Bulan (3.0 Tahun)</div>
                                    </div>

                                    <!-- Tabel Rincian Keuangan -->
                                    <table class="summary-table">
                                        <tr>
                                            <td>Uang Muka (DP)</td>
                                            <td id="rtDpAmount" style="color:var(--primary);">Rp 0</td>
                                        </tr>
                                        <tr>
                                            <td>Plafon Pembiayaan (Pokok)</td>
                                            <td id="rtPrincipalAmount">Rp 0</td>
                                        </tr>
                                        <tr>
                                            <td>Suku Bunga per Tahun</td>
                                            <td id="rtRateAnnual">0.00% / thn</td>
                                        </tr>
                                        <tr>
                                            <td>Suku Bunga per Bulan</td>
                                            <td id="rtRateMonthly">0.0000% / bln</td>
                                        </tr>
                                        <tr>
                                            <td>Masa Tenor</td>
                                            <td id="rtTenorText">36 Bulan (3.0 Tahun)</td>
                                        </tr>
                                        <tr>
                                            <td>Total Beban Bunga</td>
                                            <td id="rtTotalInterest" style="color:var(--warning);">Rp 0</td>
                                        </tr>
                                        <tr>
                                            <td>Total Pembayaran</td>
                                            <td id="rtTotalPayment" style="font-weight:800;color:var(--secondary);">Rp 0</td>
                                        </tr>
                                    </table>

                                    <!-- Bar Proporsional Pokok vs Bunga CSS -->
                                    <div class="prop-bar-box" id="propBarWrapper">
                                        <div class="prop-bar-label">
                                            <span>Proporsi Pembayaran:</span>
                                            <span id="rtPropRatioText" style="color:var(--primary);">Pokok 80% &bull; Bunga 20%</span>
                                        </div>
                                        <div class="prop-bar-track">
                                            <div id="rtPropPrincipal" class="prop-bar-principal" style="width: 80%;" title="Porsi Pokok"></div>
                                            <div id="rtPropInterest" class="prop-bar-interest" style="width: 20%;" title="Porsi Bunga"></div>
                                        </div>
                                    </div>

                                    <!-- Tabel Amortisasi Collapsible -->
                                    <details class="amort-details-box" id="calcAmortDetails">
                                        <summary class="amort-summary">
                                            <span>📊 Tabel Amortisasi Angsuran (<span id="amortMonthCount">36</span> Bulan)</span>
                                            <span style="font-size:11px;color:var(--text-muted);font-weight:normal;">Buka/Tutup</span>
                                        </summary>
                                        <div class="amort-table-wrap">
                                            <table class="amort-table">
                                                <thead>
                                                    <tr>
                                                        <th>Bln</th>
                                                        <th>Saldo Awal</th>
                                                        <th>Pokok</th>
                                                        <th>Bunga</th>
                                                        <th>Angsuran</th>
                                                        <th>Saldo Akhir</th>
                                                    </tr>
                                                </thead>
                                                <tbody id="calcAmortRows">
                                                    <!-- Generated dynamically via JS -->
                                                </tbody>
                                            </table>
                                        </div>
                                    </details>
                                </div>

                                <!-- Tombol Aksi Sekunder -->
                                <div class="secondary-actions-box">
                                    <a href="/credit-simulation.php?vehicle_id=<?= $vehicle['id'] ?>" class="btn btn-secondary btn-sm" style="display:flex;align-items:center;justify-content:center;gap:6px;width:100%;">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                                        <span>Kirim Simulasi ke Sales (Negosiasi Dua Arah)</span>
                                    </a>
                                    <a href="/credit-simulation.php?vehicle_id=<?= $vehicle['id'] ?>" class="btn btn-outline-secondary btn-sm" style="display:flex;align-items:center;justify-content:center;gap:6px;width:100%;">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/></svg>
                                        <span>Kembali ke Kalkulator Simulasi</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Load Exact Canonical JS Calculator Engine -->
<script src="/assets/js/credit-simulation-calc.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const priceEl = document.getElementById('vehiclePrice');
    if (!priceEl) return;

    const price = parseFloat(priceEl.dataset.price) || 0;
    const dpInput = document.getElementById('dp_amount');
    const pkgSelect = document.getElementById('credit_package_id');
    const tenorSelect = document.getElementById('manual_tenor');
    const rateInput = document.getElementById('manual_rate');
    const radioSchemes = document.querySelectorAll('input[name="manual_jenis_bunga"]');
    const segmentedOptions = document.querySelectorAll('.segmented-option');
    const dpShortcuts = document.querySelectorAll('.btn-dp-shortcut');
    const dpBadge = document.getElementById('dpPercentBadge');
    const dpError = document.getElementById('dpInlineError');
    const termsCheckbox = document.getElementById('agreeTerms');
    const termsError = document.getElementById('termsInlineError');
    const btnSubmit = document.getElementById('btnSubmitPurchase');
    const purchaseForm = document.getElementById('purchaseForm');
    const notesTextarea = document.getElementById('notes');
    const notesCount = document.getElementById('notesCount');

    // Realtime right column elements
    const rtSchemeBadge = document.getElementById('rtSchemeBadge');
    const selectedSchemePill = document.getElementById('selectedSchemePill');
    const rtInstallmentAmount = document.getElementById('rtInstallmentAmount');
    const rtInstallmentSub = document.getElementById('rtInstallmentSub');
    const rtDpAmount = document.getElementById('rtDpAmount');
    const rtPrincipalAmount = document.getElementById('rtPrincipalAmount');
    const rtRateAnnual = document.getElementById('rtRateAnnual');
    const rtRateMonthly = document.getElementById('rtRateMonthly');
    const rtTenorText = document.getElementById('rtTenorText');
    const rtTotalInterest = document.getElementById('rtTotalInterest');
    const rtTotalPayment = document.getElementById('rtTotalPayment');
    const rtPropRatioText = document.getElementById('rtPropRatioText');
    const rtPropPrincipal = document.getElementById('rtPropPrincipal');
    const rtPropInterest = document.getElementById('rtPropInterest');
    const calcAmortRows = document.getElementById('calcAmortRows');
    const amortMonthCount = document.getElementById('amortMonthCount');
    const calcRatePerMonthHint = document.getElementById('calcRatePerMonthHint');
    const summaryCardBox = document.getElementById('summaryCardBox');
    const rowTenorRate = document.getElementById('rowTenorRate');
    const schemeSegmentedGroup = document.getElementById('schemeSegmentedGroup');

    function formatRupiahJS(number) {
        return 'Rp ' + Math.round(number).toLocaleString('id-ID');
    }

    function getActiveScheme() {
        const checked = document.querySelector('input[name="manual_jenis_bunga"]:checked');
        return checked ? checked.value : 'flat';
    }

    function setActiveScheme(scheme) {
        radioSchemes.forEach(radio => {
            const isMatch = (radio.value === scheme);
            radio.checked = isMatch;
            const parentLabel = radio.closest('.segmented-option');
            if (parentLabel) {
                if (isMatch) {
                    parentLabel.classList.add('active');
                } else {
                    parentLabel.classList.remove('active');
                }
            }
        });
    }

    function validateInline() {
        const dp = parseFloat(dpInput.value) || 0;
        let isValid = true;

        if (dp < 0 || dp >= price) {
            dpInput.classList.add('is-invalid');
            if (dpError) dpError.style.display = 'block';
            isValid = false;
        } else {
            dpInput.classList.remove('is-invalid');
            if (dpError) dpError.style.display = 'none';
        }

        if (termsCheckbox && !termsCheckbox.checked) {
            isValid = false;
        }

        return isValid;
    }

    function calculate() {
        const dp = parseFloat(dpInput.value) || 0;
        const selectedOpt = pkgSelect.options[pkgSelect.selectedIndex];
        const isCredit = (selectedOpt && selectedOpt.value !== '');
        const hasReadyCreditApp = <?= $readyCreditApp ? 'true' : 'false' ?>;
        const creditAppGateBox = document.getElementById('creditAppGateBox');

        if (creditAppGateBox) {
            creditAppGateBox.style.display = isCredit ? 'block' : 'none';
        }
        if (btnSubmit) {
            const blocked = (isCredit && !hasReadyCreditApp);
            btnSubmit.disabled = blocked;
            btnSubmit.style.opacity = blocked ? '0.6' : '1';
            btnSubmit.style.cursor = blocked ? 'not-allowed' : 'pointer';
        }

        // Update DP percentage badge
        const dpPct = price > 0 ? ((dp / price) * 100).toFixed(1) : '0';
        if (dpBadge) {
            dpBadge.textContent = dpPct + '% dari OTR';
        }

        // Highlight matching shortcut pill
        dpShortcuts.forEach(btn => {
            const btnPct = parseFloat(btn.getAttribute('data-pct'));
            const targetVal = Math.round(price * btnPct);
            if (Math.abs(dp - targetVal) < 1000) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });

        validateInline();

        if (!isCredit) {
            // Cash mode
            if (rowTenorRate) rowTenorRate.style.display = 'none';
            if (schemeSegmentedGroup) schemeSegmentedGroup.style.display = 'none';
            if (selectedSchemePill) selectedSchemePill.textContent = 'Tunai (Cash)';
            if (rtSchemeBadge) rtSchemeBadge.textContent = 'Cash Keras';

            const remainingCash = Math.max(0, price - dp);
            if (rtInstallmentAmount) rtInstallmentAmount.textContent = formatRupiahJS(remainingCash);
            if (rtInstallmentSub) rtInstallmentSub.textContent = 'Pelunasan tunai langsung (tanpa bunga angsuran)';
            if (rtDpAmount) rtDpAmount.textContent = formatRupiahJS(dp) + ' (' + dpPct + '%)';
            if (rtPrincipalAmount) rtPrincipalAmount.textContent = formatRupiahJS(remainingCash);
            if (rtRateAnnual) rtRateAnnual.textContent = '0% (Cash)';
            if (rtRateMonthly) rtRateMonthly.textContent = '0% / bln';
            if (rtTenorText) rtTenorText.textContent = 'Tanpa Tenor';
            if (rtTotalInterest) rtTotalInterest.textContent = 'Rp 0';
            if (rtTotalPayment) rtTotalPayment.textContent = formatRupiahJS(price);
            if (rtPropRatioText) rtPropRatioText.textContent = 'Pokok 100% · Bunga 0%';
            if (rtPropPrincipal) rtPropPrincipal.style.width = '100%';
            if (rtPropInterest) rtPropInterest.style.width = '0%';
            if (calcAmortRows) calcAmortRows.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:12px;color:var(--text-muted);">Pembayaran tunai langsung tidak memerlukan jadwal amortisasi kredit.</td></tr>';
            return;
        }

        // Credit mode active
        if (rowTenorRate) rowTenorRate.style.display = 'flex';
        if (schemeSegmentedGroup) schemeSegmentedGroup.style.display = 'block';

        let tenor = parseInt(tenorSelect.value) || 36;
        let rate = parseFloat(rateInput.value) || 0;
        let scheme = getActiveScheme();

        if (selectedOpt && selectedOpt.value && selectedOpt.value !== 'custom') {
            tenor = parseInt(selectedOpt.getAttribute('data-tenor')) || tenor;
            rate = parseFloat(selectedOpt.getAttribute('data-rate')) || rate;
            scheme = selectedOpt.getAttribute('data-scheme') || scheme;
            
            // Sync input controls
            tenorSelect.value = tenor;
            rateInput.value = rate;
            setActiveScheme(scheme);
        }

        // Update scheme pill and monthly rate hint
        const ratePerMonth = (rate / 12).toFixed(4).replace('.', ',');
        if (calcRatePerMonthHint) {
            calcRatePerMonthHint.textContent = `Bunga per bulan: ~${ratePerMonth}%`;
        }

        let schemeLabel = 'Flat';
        if (scheme === 'anuitas') schemeLabel = 'Efektif (Anuitas)';
        if (scheme === 'sliding') schemeLabel = 'Efektif Menurun';

        if (selectedSchemePill) selectedSchemePill.textContent = 'Kredit ' + schemeLabel;
        if (rtSchemeBadge) rtSchemeBadge.textContent = schemeLabel;

        const tenorYears = (tenor / 12).toFixed(1);
        const tenorText = (tenorYears % 1 === 0 ? parseInt(tenorYears) : tenorYears) + ' Tahun';

        // Canonical calculation engine call
        let calcRes = null;
        if (typeof calculateCreditJS === 'function') {
            calcRes = calculateCreditJS(price, dp, tenor, rate, scheme);
        }

        if (calcRes && calcRes.valid) {
            const principal = calcRes.principal;
            const totalInterest = calcRes.total_interest;
            const totalPayment = calcRes.total_payment;

            // Highlight installment
            if (scheme === 'sliding') {
                rtInstallmentAmount.textContent = formatRupiahJS(calcRes.first_installment) + ' s/d ' + formatRupiahJS(calcRes.last_installment);
                rtInstallmentSub.textContent = `Cicilan menurun setiap bulan · Tenor ${tenor} Bulan (${tenorText})`;
            } else {
                rtInstallmentAmount.textContent = formatRupiahJS(calcRes.first_installment) + ' / bln';
                rtInstallmentSub.textContent = `per bulan tetap · Tenor ${tenor} Bulan (${tenorText})`;
            }

            // Summary table rows
            if (rtDpAmount) rtDpAmount.textContent = formatRupiahJS(dp) + ' (' + dpPct + '%)';
            if (rtPrincipalAmount) rtPrincipalAmount.textContent = formatRupiahJS(principal);
            if (rtRateAnnual) rtRateAnnual.textContent = rate.toFixed(2).replace('.', ',') + '% / thn';
            if (rtRateMonthly) rtRateMonthly.textContent = ratePerMonth + '% / bln';
            if (rtTenorText) rtTenorText.textContent = `${tenor} Bulan (${tenorText})`;
            if (rtTotalInterest) rtTotalInterest.textContent = formatRupiahJS(totalInterest);
            if (rtTotalPayment) rtTotalPayment.textContent = formatRupiahJS(totalPayment);

            // Proportion bar
            const pctInterest = totalPayment > 0 ? ((totalInterest / totalPayment) * 100) : 0;
            const pctPrincipal = 100 - pctInterest;
            if (rtPropRatioText) {
                rtPropRatioText.textContent = `Pokok ${Math.round(pctPrincipal)}% · Bunga ${Math.round(pctInterest)}%`;
            }
            if (rtPropPrincipal) rtPropPrincipal.style.width = pctPrincipal.toFixed(1) + '%';
            if (rtPropInterest) rtPropInterest.style.width = pctInterest.toFixed(1) + '%';

            // Generate Amortization Schedule
            if (typeof generateAmortizationScheduleJS === 'function' && calcAmortRows) {
                const amortSchedule = generateAmortizationScheduleJS(price, dp, tenor, rate, scheme);
                if (amortMonthCount) amortMonthCount.textContent = amortSchedule.length;
                let rowsHtml = '';
                amortSchedule.forEach(row => {
                    rowsHtml += '<tr>' +
                        '<td style="font-weight:700;">' + row.month + '</td>' +
                        '<td>' + formatRupiahJS(row.beginning_balance) + '</td>' +
                        '<td style="color:var(--secondary);font-weight:600;">' + formatRupiahJS(row.principal_portion) + '</td>' +
                        '<td style="color:var(--warning);">' + formatRupiahJS(row.interest_portion) + ' <small>(' + row.interest_percentage + '%)</small></td>' +
                        '<td style="color:var(--primary);font-weight:700;">' + formatRupiahJS(row.monthly_installment) + '</td>' +
                        '<td style="font-weight:600;">' + formatRupiahJS(row.ending_balance) + '</td>' +
                        '</tr>';
                });
                calcAmortRows.innerHTML = rowsHtml;
            }
        }
    }

    // Event Listeners for controls
    dpInput.addEventListener('input', calculate);

    dpShortcuts.forEach(btn => {
        btn.addEventListener('click', function() {
            const pct = parseFloat(this.getAttribute('data-pct'));
            dpInput.value = Math.round(price * pct);
            calculate();
        });
    });

    pkgSelect.addEventListener('change', function() {
        calculate();
    });

    tenorSelect.addEventListener('change', function() {
        // If package was preselected, switch to custom or keep
        if (pkgSelect.value && pkgSelect.value !== 'custom') {
            pkgSelect.value = 'custom';
        }
        calculate();
    });

    rateInput.addEventListener('input', function() {
        if (pkgSelect.value && pkgSelect.value !== 'custom') {
            pkgSelect.value = 'custom';
        }
        calculate();
    });

    radioSchemes.forEach(radio => {
        radio.addEventListener('change', function() {
            setActiveScheme(this.value);
            // Check if there is an exact package matching this tenor, rate, and scheme
            const targetScheme = this.value;
            const currentTenor = parseInt(tenorSelect.value) || 36;
            let matchedOption = false;

            for (let i = 0; i < pkgSelect.options.length; i++) {
                const opt = pkgSelect.options[i];
                if (opt.value && opt.value !== 'custom') {
                    const optTenor = parseInt(opt.getAttribute('data-tenor'));
                    const optScheme = opt.getAttribute('data-scheme');
                    if (optTenor === currentTenor && optScheme === targetScheme) {
                        pkgSelect.selectedIndex = i;
                        matchedOption = true;
                        break;
                    }
                }
            }
            if (!matchedOption && pkgSelect.value) {
                pkgSelect.value = 'custom';
            }
            calculate();
        });
    });

    if (termsCheckbox) {
        termsCheckbox.addEventListener('change', function() {
            if (termsError) {
                termsError.style.display = this.checked ? 'none' : 'block';
            }
        });
    }

    // Notes character counter
    if (notesTextarea && notesCount) {
        notesTextarea.addEventListener('input', function() {
            notesCount.textContent = this.value.length;
        });
        notesCount.textContent = notesTextarea.value.length;
    }

    // Submit handler with double-click prevention & loading state
    if (purchaseForm) {
        purchaseForm.addEventListener('submit', function(e) {
            const isValid = validateInline();
            if (!isValid) {
                e.preventDefault();
                if (termsCheckbox && !termsCheckbox.checked) {
                    if (termsError) termsError.style.display = 'block';
                    termsCheckbox.focus();
                } else if (dpInput && (parseFloat(dpInput.value) >= price || parseFloat(dpInput.value) < 0)) {
                    dpInput.focus();
                }
                return false;
            }

            // Disable submit button and show loading state
            if (btnSubmit) {
                btnSubmit.disabled = true;
                btnSubmit.style.opacity = '0.75';
                btnSubmit.style.cursor = 'not-allowed';
                const iconEl = document.getElementById('btnSubmitIcon');
                const textEl = document.getElementById('btnSubmitText');
                if (iconEl) {
                    iconEl.innerHTML = '<svg class="spin" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10" stroke-opacity="0.25"/><path d="M12 2a10 10 0 0 1 10 10"/></svg>';
                }
                if (textEl) {
                    textEl.textContent = 'Memproses Pengajuan...';
                }
            }
        });
    }

    // Initial scheme setup from URL parameter
    const initialScheme = "<?= e($initialJenisBunga) ?>";
    setActiveScheme(initialScheme);

    // Initial calculation run
    calculate();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
