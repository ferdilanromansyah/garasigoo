<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('sales');

$pr_id = $_GET['id'] ?? 0;
$sales_id = current_user()['id'];

$stmt = db()->prepare("SELECT pr.*, u.name as customer_name, u.email, u.phone, u.address as customer_address, b.name as brand_name, v.name as vehicle_name, v.model, v.price, v.year 
                       FROM purchase_requests pr 
                       JOIN users u ON pr.user_id = u.id 
                       JOIN vehicles v ON pr.vehicle_id = v.id 
                       JOIN brands b ON v.brand_id = b.id
                       WHERE pr.id = ? AND pr.sales_id = ?");
$stmt->execute([$pr_id, $sales_id]);
$pr = $stmt->fetch();

if (!$pr) {
    flash('error', 'Pengajuan tidak ditemukan atau tidak memiliki akses.');
    redirect('/sales/purchases.php');
}

cleanup_expired_rejected_credit_applications(db());

// Fetch linked credit application if present
$creditApp = null;
$creditAppDocs = [];
if (!empty($pr['credit_application_id'])) {
    $caStmt = db()->prepare("SELECT * FROM credit_applications WHERE id = ? LIMIT 1");
    $caStmt->execute([(int)$pr['credit_application_id']]);
    $creditApp = $caStmt->fetch(PDO::FETCH_ASSOC);
    if ($creditApp) {
        $creditApp['nik_plain'] = ca_decrypt($creditApp['nik']);
        $creditApp['nama_ibu_plain'] = ca_decrypt($creditApp['nama_ibu_kandung']);
        $creditAppDocs = ca_get_application_documents(db(), (int)$creditApp['id']);
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            log_activity($sales_id, 'view_credit_application', 'credit_applications', (int)$creditApp['id'], "Sales membuka Data Aplikasi Kredit #{$creditApp['id']} pada pengajuan #{$pr_id}");
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action_type'] ?? '') === 'review_credit_doc') {
    verify_csrf();
    $docId = (int)($_POST['doc_id'] ?? 0);
    $docStatus = $_POST['doc_status'] ?? '';
    $catatanSales = mb_substr(trim((string)($_POST['catatan_sales'] ?? '')), 0, 500);

    if (!$creditApp || !in_array($docStatus, ['diterima', 'perlu_perbaikan'], true)) {
        flash('error', 'Tindakan verifikasi dokumen tidak valid.');
    } elseif ($docStatus === 'perlu_perbaikan' && $catatanSales === '') {
        flash('error', 'Catatan wajib diisi apabila dokumen ditandai Perlu Perbaikan.');
    } else {
        $chkDoc = db()->prepare("SELECT id, jenis FROM credit_application_documents WHERE id = ? AND application_id = ?");
        $chkDoc->execute([$docId, (int)$creditApp['id']]);
        $targetDoc = $chkDoc->fetch(PDO::FETCH_ASSOC);
        if (!$targetDoc) {
            flash('error', 'Dokumen tidak ditemukan pada pengajuan ini.');
        } else {
            $updDoc = db()->prepare("UPDATE credit_application_documents SET status = ?, catatan_sales = ? WHERE id = ?");
            $updDoc->execute([$docStatus, $catatanSales ?: null, $docId]);
            log_activity($sales_id, 'review_credit_document', 'credit_application_documents', $docId, "Sales menandai dokumen {$targetDoc['jenis']} (#{$docId}) menjadi {$docStatus}");
            flash('success', 'Status dokumen berhasil diperbarui.');
        }
    }
    redirect("/sales/purchase-detail.php?id={$pr_id}#kartu-aplikasi-kredit");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $new_status = $_POST['status'] ?? '';
    $notes = $_POST['notes'] ?? '';

    $allowed = false;
    $current = $pr['status'];
    if ($current == 'submitted' && in_array($new_status, ['processing', 'rejected'])) $allowed = true;
    if ($current == 'processing' && in_array($new_status, ['follow_up', 'waiting_payment', 'rejected'])) $allowed = true;
    if ($current == 'follow_up' && in_array($new_status, ['waiting_payment', 'rejected'])) $allowed = true;
    if ($current == 'waiting_payment' && in_array($new_status, ['completed', 'rejected'])) $allowed = true;

    if ($allowed) {
        if ($new_status === 'completed') {
            redirect("/sales/transaction-create.php?pr_id={$pr_id}");
        } else {
            $stmt = db()->prepare("UPDATE purchase_requests SET status = ?, notes = ? WHERE id = ?");
            $stmt->execute([$new_status, $notes, $pr_id]);
            log_activity($sales_id, 'update_status', 'purchase_requests', $pr_id, "Status changed from {$current} to {$new_status}");
            flash('success', 'Status berhasil diupdate.');
            redirect("/sales/purchase-detail.php?id={$pr_id}");
        }
    } else {
        flash('error', 'Transisi status tidak diizinkan.');
    }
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
$pageTitle = 'Detail Pengajuan #' . $pr['id'];

// Status mappings & visual states
$statusBadges = [
    'submitted'       => ['label' => 'Diajukan',             'class' => 'badge-warning', 'step' => 1],
    'processing'      => ['label' => 'Diproses',             'class' => 'badge-info',    'step' => 2],
    'follow_up'       => ['label' => 'Follow-Up',            'class' => 'badge-primary', 'step' => 3],
    'waiting_payment' => ['label' => 'Menunggu Pembayaran',  'class' => 'badge-warning', 'step' => 4],
    'completed'       => ['label' => 'Selesai',              'class' => 'badge-success', 'step' => 5],
    'rejected'        => ['label' => 'Ditolak',              'class' => 'badge-danger',  'step' => 5],
];

$currentStatus = $pr['status'] ?? 'submitted';
$statusMeta = $statusBadges[$currentStatus] ?? ['label' => ucfirst($currentStatus), 'class' => 'badge-secondary', 'step' => 1];
$isRejected = ($currentStatus === 'rejected');
$isCompleted = ($currentStatus === 'completed');
$isFinished = in_array($currentStatus, ['completed', 'rejected']);
$currentStep = $statusMeta['step'];

// Credit and finance calculations
$isCredit = (!empty($pr['credit_package_id']) || !empty($pr['tenor']));
$scheme = $pr['jenis_bunga'] ?? 'flat';
$creditCalc = null;
$amortSchedule = [];

if ($isCredit && (float)$pr['price'] > 0 && (int)$pr['tenor'] > 0) {
    $creditCalc = calculate_credit((float)$pr['price'], (float)$pr['dp'], (int)$pr['tenor'], (float)$pr['interest_rate'], $scheme);
    
    if (in_array(strtolower($scheme), ['anuitas', 'sliding', 'efektif', 'menurun'])) {
        $amortSchedule = generate_amortization_schedule((float)$pr['price'], (float)$pr['dp'], (int)$pr['tenor'], (float)$pr['interest_rate'], $scheme);
    } else {
        // Flat credit amortization schedule
        $principal = $creditCalc['principal'];
        $tenor = (int)$pr['tenor'];
        $fixedPrincipal = $tenor > 0 ? $principal / $tenor : 0;
        $fixedInterest = $tenor > 0 ? $creditCalc['total_interest'] / $tenor : 0;
        $fixedInstallment = $fixedPrincipal + $fixedInterest;
        $rowInterestPct = $fixedInstallment > 0 ? round(($fixedInterest / $fixedInstallment) * 100, 1) : 0;
        $curBal = $principal;
        for ($m = 1; $m <= $tenor; $m++) {
            $beg = $curBal;
            $end = ($m === $tenor) ? 0 : max(0, $beg - $fixedPrincipal);
            $amortSchedule[] = [
                'month' => $m,
                'beginning_balance' => round($beg, 2),
                'interest_portion' => round($fixedInterest, 2),
                'principal_portion' => round($fixedPrincipal, 2),
                'monthly_installment' => round($fixedInstallment, 2),
                'ending_balance' => round($end, 2),
                'interest_percentage' => $rowInterestPct,
            ];
            $curBal = $end;
        }
    }
}

// Clean phone number for WhatsApp quick link
$cleanPhone = !empty($pr['phone']) ? preg_replace('/[^0-9]/', '', $pr['phone']) : '';
if (str_starts_with($cleanPhone, '0')) {
    $cleanPhone = '62' . substr($cleanPhone, 1);
}

// Vehicle image check
$vehicleImage = $pr['image'] ?? ($pr['vehicle_image'] ?? null);
$hasVehicleImage = !empty($vehicleImage) && file_exists(__DIR__ . '/../uploads/vehicles/' . $vehicleImage);

// Check for linked simulation thread
$simStmt = db()->prepare("
    SELECT cs.thread_code, cs.status, cs.pengirim_role, cs.created_at, cs.cicilan_awal, cs.tenor, cs.jenis_bunga
    FROM credit_simulations cs
    WHERE cs.purchase_request_id = ? OR (cs.user_id = ? AND cs.vehicle_id = ?)
    ORDER BY cs.id DESC LIMIT 1
");
$simStmt->execute([$pr['id'], $pr['user_id'], $pr['vehicle_id']]);
$linkedSimulation = $simStmt->fetch(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>

<style>
/* Sales Purchase Detail - Precision Velocity Design System */
.sales-detail-page {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

/* Header Action Bar */
.spd-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 24px;
}
.spd-header-left {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.spd-title-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
.spd-title {
    margin: 0;
    font-size: 24px;
    font-weight: 700;
    color: var(--secondary);
    letter-spacing: -0.01em;
}
.spd-meta {
    display: flex;
    align-items: center;
    gap: 16px;
    font-size: 13px;
    color: var(--text-muted);
}
.spd-meta-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

/* Status Timeline (Stepper) */
.spd-stepper-box {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 24px 28px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-sm);
}
.spd-stepper {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    position: relative;
    gap: 8px;
}
.spd-stepper::before {
    content: '';
    position: absolute;
    top: 18px;
    left: 10%;
    right: 10%;
    height: 3px;
    background: var(--surface-low);
    z-index: 1;
}
.spd-step {
    position: relative;
    z-index: 2;
    text-align: center;
}
.spd-step-circle {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: var(--white);
    border: 2px solid var(--border-strong);
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 10px;
    transition: all 0.2s ease;
}
.spd-step.completed .spd-step-circle {
    background: var(--primary);
    border-color: var(--primary);
    color: var(--white);
}
.spd-step.active .spd-step-circle {
    background: var(--white);
    border-color: var(--primary);
    color: var(--primary);
    box-shadow: 0 0 0 4px rgba(13, 87, 228, 0.15);
}
.spd-step.rejected .spd-step-circle {
    background: var(--danger);
    border-color: var(--danger);
    color: var(--white);
}
.spd-step-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--text-muted);
    line-height: 1.3;
}
.spd-step.completed .spd-step-label,
.spd-step.active .spd-step-label {
    color: var(--secondary);
}
.spd-step.rejected .spd-step-label {
    color: var(--danger);
}

.spd-rejection-banner {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 18px;
    background: rgba(220, 38, 38, 0.08);
    border: 1px solid rgba(220, 38, 38, 0.25);
    border-radius: var(--radius);
    color: var(--danger);
    margin-top: 16px;
    font-size: 14px;
}
.spd-rejection-banner strong {
    font-weight: 700;
}

/* Two-Column Layout Grid */
.spd-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 24px;
    align-items: start;
    margin-bottom: 24px;
}

/* Card Styling */
.spd-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    margin-bottom: 24px;
    transition: box-shadow 0.2s ease;
}
.spd-card:last-child {
    margin-bottom: 0;
}
.spd-card:hover {
    box-shadow: var(--shadow-md);
}
.spd-card-header {
    padding: 18px 22px;
    border-bottom: 1px solid var(--border);
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: var(--white);
}
.spd-card-title {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--secondary);
    display: flex;
    align-items: center;
    gap: 8px;
}
.spd-card-body {
    padding: 22px;
}

/* Unit Kendaraan */
.veh-hero-box {
    width: 100%;
    height: 180px;
    border-radius: var(--radius-md);
    overflow: hidden;
    background: var(--surface-low);
    margin-bottom: 18px;
    border: 1px solid var(--border);
    display: flex;
    align-items: center;
    justify-content: center;
}
.veh-hero-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.veh-hero-placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 500;
}
.veh-hero-placeholder svg {
    color: var(--border-strong);
}
.veh-brand-tag {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--primary);
    margin-bottom: 4px;
}
.veh-name-heading {
    font-size: 19px;
    font-weight: 700;
    color: var(--secondary);
    margin: 0 0 10px;
}
.veh-pill-row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 16px;
}
.veh-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    font-weight: 600;
    color: var(--text-muted);
    background: var(--surface);
    border: 1px solid var(--border);
    padding: 4px 10px;
    border-radius: var(--radius-pill);
}
.veh-price-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 16px;
    margin-bottom: 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.veh-price-title {
    font-size: 13px;
    font-weight: 600;
    color: var(--text-muted);
}
.veh-price-amount {
    font-size: 20px;
    font-weight: 800;
    color: var(--primary);
}

/* Customer Card */
.cust-header-box {
    display: flex;
    align-items: center;
    gap: 14px;
    padding-bottom: 18px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 18px;
}
.cust-avatar-circle {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: var(--surface-blue);
    color: var(--primary);
    border: 2px solid rgba(13, 87, 228, 0.2);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    font-weight: 700;
    flex-shrink: 0;
}
.cust-header-text h4 {
    margin: 0 0 2px;
    font-size: 16px;
    font-weight: 700;
    color: var(--secondary);
}
.cust-header-text p {
    margin: 0;
    font-size: 12px;
    color: var(--text-muted);
}
.data-detail-list {
    list-style: none;
    padding: 0;
    margin: 0 0 18px;
}
.data-detail-item {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    padding: 10px 0;
    border-bottom: 1px solid var(--border);
    font-size: 13px;
    gap: 12px;
}
.data-detail-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}
.data-label {
    color: var(--text-muted);
    font-weight: 500;
    flex-shrink: 0;
}
.data-value {
    color: var(--secondary);
    font-weight: 600;
    text-align: right;
    word-break: break-word;
}
.data-value.empty {
    color: var(--text-muted);
    font-weight: 400;
    font-style: italic;
}

/* Catatan Card */
.notes-display-box {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 16px;
    font-size: 14px;
    line-height: 1.6;
    color: var(--text);
    min-height: 80px;
    white-space: pre-wrap;
    word-break: break-word;
}
.empty-notes-box {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px;
    background: var(--surface);
    border: 1px dashed var(--border-strong);
    border-radius: var(--radius);
    color: var(--text-muted);
    font-size: 13px;
}

/* Skema Kredit Card */
.finance-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 18px;
}
.finance-table tr {
    border-bottom: 1px solid var(--border);
}
.finance-table tr:last-child {
    border-bottom: none;
}
.finance-table td {
    padding: 10px 0;
    font-size: 13px;
}
.finance-table td:first-child {
    color: var(--text-muted);
    font-weight: 500;
}
.finance-table td:last-child {
    text-align: right;
    font-weight: 600;
    color: var(--secondary);
}

.installment-banner {
    background: var(--surface-blue);
    border: 1px solid rgba(13, 87, 228, 0.2);
    border-radius: var(--radius);
    padding: 16px;
    margin-bottom: 18px;
}
.installment-banner-label {
    font-size: 12px;
    font-weight: 700;
    color: var(--primary);
    text-transform: uppercase;
    letter-spacing: 0.04em;
    margin-bottom: 4px;
}
.installment-banner-val {
    font-size: 20px;
    font-weight: 800;
    color: var(--secondary);
}
.installment-banner-sub {
    font-size: 12px;
    font-weight: 500;
    color: var(--text-muted);
    margin-top: 2px;
}

/* Proportion Bar */
.prop-wrapper {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 14px 16px;
}
.prop-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 8px;
}
.prop-header-title {
    color: var(--secondary);
}
.prop-header-stats {
    color: var(--text-muted);
}
.prop-bar-track {
    height: 10px;
    width: 100%;
    border-radius: var(--radius-pill);
    overflow: hidden;
    display: flex;
    background: var(--surface-low);
    margin-bottom: 10px;
}
.prop-bar-principal {
    background: var(--primary);
    transition: width 0.3s ease;
}
.prop-bar-interest {
    background: var(--warning);
    transition: width 0.3s ease;
}
.prop-legend-row {
    display: flex;
    gap: 16px;
    font-size: 11px;
    font-weight: 600;
    color: var(--text-muted);
}
.prop-legend-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.prop-legend-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
}
.prop-legend-dot.principal {
    background: var(--primary);
}
.prop-legend-dot.interest {
    background: var(--warning);
}

/* Sales Action Card */
.locked-status-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 24px 16px;
    border-radius: var(--radius);
    border: 1px solid var(--border);
    background: var(--surface);
}
.locked-icon-badge {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: 800;
    margin-bottom: 12px;
}
.locked-status-card.completed .locked-icon-badge {
    background: rgba(22, 163, 74, 0.15);
    color: var(--success);
}
.locked-status-card.rejected .locked-icon-badge {
    background: rgba(220, 38, 38, 0.15);
    color: var(--danger);
}
.locked-status-card h4 {
    margin: 0 0 6px;
    font-size: 15px;
    font-weight: 700;
    color: var(--secondary);
}
.locked-status-card p {
    margin: 0;
    font-size: 13px;
    color: var(--text-muted);
    line-height: 1.5;
}

.reject-warning-alert {
    display: none;
    background: rgba(220, 38, 38, 0.08);
    border: 1px solid rgba(220, 38, 38, 0.25);
    border-radius: var(--radius);
    padding: 12px 14px;
    margin-bottom: 18px;
    color: var(--danger);
    font-size: 13px;
    line-height: 1.4;
}

/* Collapsible Amortization Table */
.spd-amort-details {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-sm);
    overflow: hidden;
    margin-bottom: 24px;
}
.spd-amort-summary {
    padding: 18px 22px;
    background: var(--white);
    cursor: pointer;
    font-weight: 700;
    font-size: 15px;
    color: var(--secondary);
    display: flex;
    justify-content: space-between;
    align-items: center;
    user-select: none;
    list-style: none;
    transition: background 0.2s ease;
}
.spd-amort-summary::-webkit-details-marker {
    display: none;
}
.spd-amort-summary:hover {
    background: var(--surface);
}
.spd-amort-summary:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(13, 87, 228, 0.25);
}
.spd-amort-title-group {
    display: flex;
    align-items: center;
    gap: 12px;
}
.spd-amort-badge {
    font-size: 11px;
    font-weight: 600;
    padding: 3px 8px;
    border-radius: var(--radius-pill);
    background: var(--surface-low);
    color: var(--text-muted);
    border: 1px solid var(--border);
}
.spd-amort-toggle-text {
    font-size: 12px;
    font-weight: 600;
    color: var(--text-muted);
    display: flex;
    align-items: center;
    gap: 6px;
}
.spd-amort-chevron {
    transition: transform 0.2s ease;
}
.spd-amort-details[open] .spd-amort-chevron {
    transform: rotate(180deg);
}

.spd-amort-content {
    padding: 0 22px 22px;
    border-top: 1px solid var(--border);
    background: var(--white);
}
.spd-amort-scroll {
    max-width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    max-height: 480px;
    overflow-y: auto;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    margin-top: 18px;
}
.spd-amort-table {
    width: 100%;
    min-width: 640px;
    border-collapse: collapse;
    font-size: 12px;
}
.spd-amort-table thead th {
    position: sticky;
    top: 0;
    z-index: 5;
    background: var(--surface-low);
    padding: 12px 14px;
    text-align: right;
    font-weight: 700;
    color: var(--secondary);
    border-bottom: 2px solid var(--border);
    white-space: nowrap;
}
.spd-amort-table thead th:first-child {
    text-align: center;
}
.spd-amort-table thead th:nth-child(2) {
    text-align: left;
}
.spd-amort-table tbody td {
    padding: 10px 14px;
    border-bottom: 1px solid var(--border);
    text-align: right;
    color: var(--text);
    white-space: nowrap;
}
.spd-amort-table tbody td:first-child {
    text-align: center;
    font-weight: 700;
    color: var(--secondary);
}
.spd-amort-table tbody td:nth-child(2) {
    text-align: left;
}
.spd-amort-table tbody tr:hover {
    background: var(--surface);
}

/* Focus States for All Interactive Elements */
a:focus-visible,
button:focus-visible,
select:focus-visible,
textarea:focus-visible,
input:focus-visible {
    outline: none !important;
    box-shadow: 0 0 0 3px rgba(13, 87, 228, 0.25) !important;
    border-color: var(--primary) !important;
}

.btn-danger:focus-visible {
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.3) !important;
    border-color: var(--danger) !important;
}

.btn-whatsapp {
    background: var(--success);
    color: var(--white) !important;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: var(--radius);
    padding: 10px 16px;
    text-decoration: none;
    transition: opacity 0.2s ease, transform 0.1s ease;
    border: none;
    cursor: pointer;
}
.btn-whatsapp:hover {
    opacity: 0.92;
}

/* Responsive Media Queries */
@media (max-width: 991px) {
    .spd-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }
    .spd-stepper {
        grid-template-columns: repeat(3, 1fr);
        gap: 16px;
    }
    .spd-stepper::before {
        display: none;
    }
}

@media (max-width: 640px) {
    .spd-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 14px;
    }
    .spd-header .btn {
        width: 100%;
        justify-content: center;
    }
    .spd-stepper {
        grid-template-columns: repeat(2, 1fr);
        gap: 14px;
    }
    .spd-step-label {
        font-size: 12px;
    }
    .spd-card-header {
        padding: 14px 16px;
    }
    .spd-card-body {
        padding: 16px;
    }
    .spd-amort-summary {
        padding: 14px 16px;
        flex-direction: column;
        align-items: flex-start;
        gap: 8px;
    }
    .spd-amort-content {
        padding: 0 16px 16px;
    }
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content sales-detail-page">
            <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

            <!-- 1. Header Bar -->
            <div class="spd-header">
                <div class="spd-header-left">
                    <div class="spd-title-row">
                        <h2 class="spd-title">Pengajuan Pembelian #<?= e($pr['id']) ?></h2>
                        <span class="badge <?= $statusMeta['class'] ?>"><?= e($statusMeta['label']) ?></span>
                    </div>
                    <div class="spd-meta">
                        <span class="spd-meta-item">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            <span>Diajukan: <?= date('d M Y, H:i', strtotime($pr['created_at'])) ?> WIB</span>
                        </span>
                        <?php if (!empty($pr['updated_at']) && $pr['updated_at'] !== $pr['created_at']): ?>
                        <span class="spd-meta-item">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <span>Diperbarui: <?= date('d M Y, H:i', strtotime($pr['updated_at'])) ?> WIB</span>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="spd-header-right">
                    <a href="/sales/purchases.php" class="btn btn-secondary btn-sm">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m15 18-6-6 6-6"/></svg>
                        <span>Kembali ke Daftar</span>
                    </a>
                </div>
            </div>

            <!-- 2. Status Stepper Timeline -->
            <div class="spd-stepper-box">
                <div class="spd-stepper">
                    <!-- Step 1: Diajukan -->
                    <div class="spd-step <?= $currentStep > 1 ? 'completed' : ($currentStep === 1 ? 'active' : '') ?>">
                        <div class="spd-step-circle">
                            <?= $currentStep > 1 ? '✓' : '1' ?>
                        </div>
                        <div class="spd-step-label">Diajukan</div>
                    </div>

                    <!-- Step 2: Diproses -->
                    <div class="spd-step <?= $currentStep > 2 ? 'completed' : ($currentStep === 2 ? 'active' : '') ?>">
                        <div class="spd-step-circle">
                            <?= $currentStep > 2 ? '✓' : '2' ?>
                        </div>
                        <div class="spd-step-label">Diproses</div>
                    </div>

                    <!-- Step 3: Follow-Up -->
                    <div class="spd-step <?= $currentStep > 3 ? 'completed' : ($currentStep === 3 ? 'active' : '') ?>">
                        <div class="spd-step-circle">
                            <?= $currentStep > 3 ? '✓' : '3' ?>
                        </div>
                        <div class="spd-step-label">Follow-Up</div>
                    </div>

                    <!-- Step 4: Menunggu Pembayaran -->
                    <div class="spd-step <?= $currentStep > 4 ? 'completed' : ($currentStep === 4 ? 'active' : '') ?>">
                        <div class="spd-step-circle">
                            <?= $currentStep > 4 ? '✓' : '4' ?>
                        </div>
                        <div class="spd-step-label">Menunggu Pembayaran</div>
                    </div>

                    <!-- Step 5: Selesai atau Ditolak -->
                    <?php if ($isRejected): ?>
                    <div class="spd-step rejected">
                        <div class="spd-step-circle">✕</div>
                        <div class="spd-step-label">Ditolak</div>
                    </div>
                    <?php else: ?>
                    <div class="spd-step <?= $currentStep >= 5 ? 'completed' : '' ?>">
                        <div class="spd-step-circle">
                            <?= $currentStep >= 5 ? '✓' : '5' ?>
                        </div>
                        <div class="spd-step-label">Selesai</div>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($isRejected): ?>
                <div class="spd-rejection-banner">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
                    <div>
                        <strong>Pengajuan Ditolak:</strong> Berkas pengajuan ini telah ditandai ditolak. Seluruh proses tindak lanjut dihentikan dan berkas diarsipkan.
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Two-Column Main Content Grid -->
            <div class="spd-grid">
                <!-- ================= KOLOM KIRI ================= -->
                <div>
                    <!-- Kartu 1: Unit Kendaraan -->
                    <div class="spd-card">
                        <div class="spd-card-header">
                            <h3 class="spd-card-title">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                <span>Unit Kendaraan</span>
                            </h3>
                            <span class="badge <?= !empty($pr['condition']) && $pr['condition'] === 'bekas' ? 'badge-warning' : 'badge-primary' ?>">
                                <?= !empty($pr['condition']) ? ucfirst(e($pr['condition'])) : 'Unit Terdaftar' ?>
                            </span>
                        </div>
                        <div class="spd-card-body">
                            <div class="veh-hero-box">
                                <?php if ($hasVehicleImage): ?>
                                    <img src="/uploads/vehicles/<?= e($vehicleImage) ?>" alt="<?= e($pr['vehicle_name']) ?>" class="veh-hero-img">
                                <?php else: ?>
                                    <div class="veh-hero-placeholder">
                                        <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                            <path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.5 2.8C2.1 10.7 2 10.9 2 11v5c0 .6.4 1 1 1h2"/>
                                            <circle cx="7" cy="17" r="2"/>
                                            <path d="M9 17h6"/>
                                            <circle cx="17" cy="17" r="2"/>
                                        </svg>
                                        <span>Foto unit tidak tersedia</span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="veh-brand-tag"><?= e($pr['brand_name']) ?></div>
                            <h4 class="veh-name-heading"><?= e($pr['vehicle_name']) ?></h4>

                            <div class="veh-pill-row">
                                <span class="veh-pill">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/></svg>
                                    <span>Tahun <?= e($pr['year']) ?></span>
                                </span>
                                <?php if (!empty($pr['model'])): ?>
                                <span class="veh-pill">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 7h-7L10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z"/></svg>
                                    <span>Model: <?= e($pr['model']) ?></span>
                                </span>
                                <?php endif; ?>
                                <span class="veh-pill">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                    <span>Kondisi: <?= !empty($pr['condition']) ? ucfirst(e($pr['condition'])) : 'Standar GarasiGo' ?></span>
                                </span>
                            </div>

                            <div class="veh-price-card">
                                <span class="veh-price-title">Harga On The Road (OTR)</span>
                                <span class="veh-price-val"><?= format_rupiah($pr['price']) ?></span>
                            </div>

                            <a href="/vehicle-detail.php?id=<?= e($pr['vehicle_id']) ?>" target="_blank" class="btn btn-secondary btn-sm w-100">
                                <span>Buka Lembar Spesifikasi Mobil</span>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                            </a>
                        </div>
                    </div>

                    <!-- Kartu 2: Data Pelanggan -->
                    <div class="spd-card">
                        <div class="spd-card-header">
                            <h3 class="spd-card-title">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                <span>Data Pelanggan</span>
                            </h3>
                        </div>
                        <div class="spd-card-body">
                            <div class="cust-header-box">
                                <div class="cust-avatar-circle">
                                    <?= e(strtoupper(mb_substr($pr['customer_name'] ?? 'U', 0, 1))) ?>
                                </div>
                                <div class="cust-header-text">
                                    <h4><?= e($pr['customer_name']) ?></h4>
                                    <p>Customer ID: #USR-<?= e($pr['user_id']) ?></p>
                                </div>
                            </div>

                            <ul class="data-detail-list">
                                <li class="data-detail-item">
                                    <span class="data-label">Email</span>
                                    <span class="data-value <?= empty($pr['email']) ? 'empty' : '' ?>">
                                        <?= !empty($pr['email']) ? e($pr['email']) : 'Belum dicantumkan' ?>
                                    </span>
                                </li>
                                <li class="data-detail-item">
                                    <span class="data-label">No. Telepon / HP</span>
                                    <span class="data-value <?= empty($pr['phone']) ? 'empty' : '' ?>">
                                        <?= !empty($pr['phone']) ? e($pr['phone']) : 'Belum dicantumkan' ?>
                                    </span>
                                </li>
                                <li class="data-detail-item">
                                    <span class="data-label">Alamat Domisili</span>
                                    <span class="data-value <?= empty($pr['customer_address']) ? 'empty' : '' ?>">
                                        <?= !empty($pr['customer_address']) ? nl2br(e($pr['customer_address'])) : 'Belum mengisi alamat' ?>
                                    </span>
                                </li>
                            </ul>

                            <?php if (!empty($cleanPhone)): ?>
                                <?php $waMsg = urlencode("Halo Bpk/Ibu {$pr['customer_name']}, saya dari tim Sales GarasiGo ingin menindaklanjuti Pengajuan Pembelian #{$pr['id']} untuk unit {$pr['brand_name']} {$pr['vehicle_name']}."); ?>
                                <a href="https://wa.me/<?= e($cleanPhone) ?>?text=<?= $waMsg ?>" target="_blank" class="btn-whatsapp w-100">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                    <span>Hubungi Pelanggan via WhatsApp</span>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Kartu 3: Catatan / Follow-Up -->
                    <div class="spd-card">
                        <div class="spd-card-header">
                            <h3 class="spd-card-title">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                                <span>Catatan &amp; Log Follow-Up</span>
                            </h3>
                        </div>
                        <div class="spd-card-body">
                            <?php if (!empty($pr['notes'])): ?>
                                <div class="notes-display-box"><?= nl2br(e($pr['notes'])) ?></div>
                            <?php else: ?>
                                <div class="empty-notes-box">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                    <span>Belum ada catatan tindak lanjut untuk pengajuan ini. Gunakan formulir Aksi Sales di sebelah kanan untuk menambahkan catatan baru.</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Kartu Ringkas: Thread Simulasi Terkait (Jika Ada) -->
                    <?php if (!empty($linkedSimulation)): ?>
                        <div class="spd-card" style="border-left: 4px solid var(--primary); margin-top: 16px;">
                            <div class="spd-card-header">
                                <h3 class="spd-card-title">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>
                                    <span>Thread Simulasi Terkait</span>
                                </h3>
                                <span class="badge badge-info">#<?= e($linkedSimulation['thread_code']) ?></span>
                            </div>
                            <div class="spd-card-body">
                                <p style="font-size:13px;color:var(--text-muted);margin:0 0 12px;line-height:1.5;">
                                    Pengajuan ini terhubung dengan simulasi dua arah <strong>#<?= e($linkedSimulation['thread_code']) ?></strong> (Status: <em><?= e(ucfirst($linkedSimulation['status'])) ?></em>).
                                </p>
                                <a href="/sales/simulation-detail.php?thread=<?= urlencode($linkedSimulation['thread_code']) ?>" class="btn btn-sm btn-primary" style="display:inline-flex;align-items:center;gap:6px;">
                                    <span>Buka Timeline &amp; Kirim Balasan &rarr;</span>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- ================= KOLOM KANAN ================= -->
                <div>
                    <!-- Kartu 4: Skema Kredit -->
                    <div class="spd-card">
                        <div class="spd-card-header">
                            <h3 class="spd-card-title">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                                <span>Skema Pembiayaan</span>
                            </h3>
                            <span class="badge <?= $isCredit ? 'badge-primary' : 'badge-success' ?>">
                                <?= $isCredit ? 'Kredit Leasing' : 'Cash Keras (Tunai)' ?>
                            </span>
                        </div>
                        <div class="spd-card-body">
                            <?php if ($isCredit): ?>
                                <?php
                                $plafon = $creditCalc ? $creditCalc['principal'] : max(0, $pr['price'] - $pr['dp']);
                                $dpPct = ($pr['price'] > 0) ? round(($pr['dp'] / $pr['price']) * 100, 1) : 0;
                                $annualInterestRate = (float)$pr['interest_rate'];
                                $monthlyInterestRate = round($annualInterestRate / 12, 2);
                                $totalInterest = $pr['total_interest'] ?: ($creditCalc['total_interest'] ?? 0);
                                $totalPayment = $pr['total_payment'] ?: ($creditCalc['total_payment'] ?? 0);
                                $principalPct = $pr['principal_percentage'] ?: ($creditCalc['principal_percentage'] ?? 0);
                                $interestPct = $pr['interest_percentage'] ?: ($creditCalc['interest_percentage'] ?? 0);
                                ?>
                                <table class="finance-table">
                                    <tr>
                                        <td>Skema Bunga</td>
                                        <td>
                                            <?php if ($scheme === 'sliding'): ?>
                                                <span class="badge badge-warning">Efektif Menurun (Sliding)</span>
                                            <?php elseif ($scheme === 'anuitas'): ?>
                                                <span class="badge badge-primary">Efektif (Anuitas)</span>
                                            <?php else: ?>
                                                <span class="badge" style="background:var(--surface-low);color:var(--secondary);border:1px solid var(--border);">Flat</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td>Uang Muka (DP)</td>
                                        <td style="color:var(--primary);"><?= format_rupiah($pr['dp']) ?> (<?= $dpPct ?>%)</td>
                                    </tr>
                                    <tr>
                                        <td>Plafon Pembiayaan (Pokok)</td>
                                        <td><?= format_rupiah($plafon) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Masa Angsuran (Tenor)</td>
                                        <td><?= e($pr['tenor']) ?> Bulan (<?= round($pr['tenor'] / 12, 1) ?> Tahun)</td>
                                    </tr>
                                    <tr>
                                        <td>Suku Bunga per Tahun</td>
                                        <td><?= $annualInterestRate ?>% / tahun</td>
                                    </tr>
                                    <tr>
                                        <td>Suku Bunga per Bulan</td>
                                        <td><?= $monthlyInterestRate ?>% / bulan</td>
                                    </tr>
                                    <tr>
                                        <td>Total Beban Bunga</td>
                                        <td style="color:var(--warning);"><?= format_rupiah($totalInterest) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Total Pembayaran</td>
                                        <td style="font-weight:700;color:var(--secondary);"><?= format_rupiah($totalPayment) ?></td>
                                    </tr>
                                </table>

                                <!-- Highlight Cicilan -->
                                <div class="installment-banner">
                                    <div class="installment-banner-label">Estimasi Cicilan per Bulan</div>
                                    <div class="installment-banner-val">
                                        <?php if ($scheme === 'sliding'): ?>
                                            <?= format_rupiah($creditCalc['first_installment']) ?>
                                            <div class="installment-banner-sub">Bulan ke-1, menurun hingga <?= format_rupiah($creditCalc['last_installment']) ?> (Bulan ke-<?= e($pr['tenor']) ?>)</div>
                                        <?php else: ?>
                                            <?= format_rupiah($pr['monthly_installment'] ?: $creditCalc['monthly_installment']) ?>
                                            <span style="font-size:13px;font-weight:500;color:var(--text-muted);">/ bulan</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Bar Proporsi Pokok vs Bunga -->
                                <?php if ($principalPct > 0 || $interestPct > 0): ?>
                                <div class="prop-wrapper">
                                    <div class="prop-header">
                                        <span class="prop-header-title">Proporsi Pembayaran</span>
                                        <span class="prop-header-stats">Pokok <?= round($principalPct) ?>% &bull; Bunga <?= round($interestPct) ?>%</span>
                                    </div>
                                    <div class="prop-bar-track">
                                        <div class="prop-bar-principal" style="width: <?= $principalPct ?>%;" title="Porsi Pokok: <?= round($principalPct) ?>%"></div>
                                        <div class="prop-bar-interest" style="width: <?= $interestPct ?>%;" title="Porsi Bunga: <?= round($interestPct) ?>%"></div>
                                    </div>
                                    <div class="prop-legend-row">
                                        <span class="prop-legend-item">
                                            <span class="prop-legend-dot principal"></span> Pokok Pinjaman
                                        </span>
                                        <span class="prop-legend-item">
                                            <span class="prop-legend-dot interest"></span> Beban Bunga
                                        </span>
                                    </div>
                                </div>
                                <?php endif; ?>

                            <?php else: ?>
                                <table class="finance-table">
                                    <tr>
                                        <td>Metode Pembayaran</td>
                                        <td>Tunai Keras (Cash)</td>
                                    </tr>
                                    <tr>
                                        <td>Harga On The Road (OTR)</td>
                                        <td><?= format_rupiah($pr['price']) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Uang Muka / Tanda Jadi</td>
                                        <td style="color:var(--primary);"><?= format_rupiah($pr['dp']) ?></td>
                                    </tr>
                                    <tr>
                                        <td>Sisa Pelunasan Tunai</td>
                                        <td style="font-weight:700;color:var(--success);font-size:16px;">
                                            <?= format_rupiah(max(0, $pr['price'] - $pr['dp'])) ?>
                                        </td>
                                    </tr>
                                </table>
                                <div class="empty-notes-box">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                                    <span>Pengajuan ini menggunakan metode pembayaran tunai langsung tanpa bunga pinjaman atau biaya angsuran per bulan.</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Kartu 5: Aksi Sales -->
                    <div class="spd-card">
                        <div class="spd-card-header">
                            <h3 class="spd-card-title">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                                <span>Aksi &amp; Status Sales</span>
                            </h3>
                            <span class="badge <?= $statusMeta['class'] ?>"><?= e($statusMeta['label']) ?></span>
                        </div>
                        <div class="spd-card-body">
                            <?php if ($isFinished): ?>
                                <div class="locked-status-card <?= $isCompleted ? 'completed' : 'rejected' ?>">
                                    <div class="locked-icon-badge">
                                        <?= $isCompleted ? '✓' : '✕' ?>
                                    </div>
                                    <h4>Status Berkas: <?= e($statusMeta['label']) ?></h4>
                                    <p>
                                        <?php if ($isCompleted): ?>
                                            Pengajuan ini telah selesai diproses. Berkas penjualan telah dialihkan menjadi transaksi aktif GarasiGo.
                                        <?php else: ?>
                                            Pengajuan ini telah ditolak dan ditutup secara permanen. Tidak ada perubahan status lanjutan yang diizinkan.
                                        <?php endif; ?>
                                    </p>
                                    <?php if ($isCompleted): ?>
                                        <a href="/sales/transactions.php" class="btn btn-secondary btn-sm" style="margin-top:14px;">
                                            <span>Buka Riwayat Transaksi</span>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <form action="" method="POST" id="statusActionForm" onsubmit="return validateStatusForm(event)">
                                    <?= csrf_field() ?>
                                    
                                    <div class="form-group">
                                        <label class="form-label" for="statusSelect">Ubah Status Pengajuan <span style="color:var(--danger);">*</span></label>
                                        <select name="status" id="statusSelect" class="form-control form-select" required onchange="handleStatusChange(this)">
                                            <option value="">-- Pilih Status Berikutnya --</option>
                                            <?php if ($pr['status'] == 'submitted'): ?>
                                                <option value="processing">Diproses (Processing)</option>
                                                <option value="rejected" style="color:var(--danger);font-weight:600;">✕ Tolak Pengajuan (Rejected)</option>
                                            <?php elseif ($pr['status'] == 'processing'): ?>
                                                <option value="follow_up">Tindak Lanjut (Follow Up)</option>
                                                <option value="waiting_payment">Menunggu Pembayaran (Waiting Payment)</option>
                                                <option value="rejected" style="color:var(--danger);font-weight:600;">✕ Tolak Pengajuan (Rejected)</option>
                                            <?php elseif ($pr['status'] == 'follow_up'): ?>
                                                <option value="waiting_payment">Menunggu Pembayaran (Waiting Payment)</option>
                                                <option value="rejected" style="color:var(--danger);font-weight:600;">✕ Tolak Pengajuan (Rejected)</option>
                                            <?php elseif ($pr['status'] == 'waiting_payment'): ?>
                                                <option value="completed">Selesai &amp; Buat Transaksi Penjualan</option>
                                                <option value="rejected" style="color:var(--danger);font-weight:600;">✕ Tolak Pengajuan (Rejected)</option>
                                            <?php endif; ?>
                                        </select>
                                        <div class="form-helper">Hanya menampilkan opsi transisi status yang valid dari tahap <?= e($statusMeta['label']) ?>.</div>
                                    </div>

                                    <!-- Warning Box Khusus Status Rejected -->
                                    <div id="rejectWarningBox" class="reject-warning-alert">
                                        <div style="display:flex;align-items:flex-start;gap:10px;">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;margin-top:2px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                            <div>
                                                <strong>Konfirmasi Penolakan:</strong>
                                                <div>Aksi ini akan membatalkan berkas pengajuan secara permanen. Pastikan Anda mencantumkan alasan penolakan pada kolom catatan di bawah.</div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label class="form-label" for="notesField">Catatan Tambahan / Log Aktivitas Sales</label>
                                        <textarea name="notes" id="notesField" class="form-control" rows="3" placeholder="Tuliskan catatan progres konsultasi, hasil survei leasing, atau alasan penolakan..."><?= e($pr['notes']) ?></textarea>
                                    </div>

                                    <button type="submit" id="submitStatusBtn" class="btn btn-primary w-100">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                        <span id="submitStatusBtnText">Simpan Perubahan Status</span>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Collapsible Amortization Table di Bawah -->
            <details class="spd-amort-details" <?= ($isCredit ? 'open' : '') ?>>
                <summary class="spd-amort-summary">
                    <div class="spd-amort-title-group">
                        <span style="font-size:18px;">📊</span>
                        <div>
                            <span style="color:var(--secondary);font-size:15px;font-weight:700;">Tabel Amortisasi &amp; Jadwal Angsuran</span>
                            <span class="spd-amort-badge">
                                <?php if ($isCredit): ?>
                                    <?= ($scheme === 'sliding' ? 'Efektif Menurun' : ($scheme === 'anuitas' ? 'Efektif Anuitas' : 'Flat')) ?> &bull; <?= count($amortSchedule) ?> Bulan
                                <?php else: ?>
                                    Cash Keras
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                    <div class="spd-amort-toggle-text">
                        <span>Buka / Tutup</span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="spd-amort-chevron"><polyline points="6 9 12 15 18 9"/></svg>
                    </div>
                </summary>

                <div class="spd-amort-content">
                    <?php if ($isCredit && !empty($amortSchedule)): ?>
                        <div class="spd-amort-scroll">
                            <table class="spd-amort-table">
                                <thead>
                                    <tr>
                                        <th style="width:60px;text-align:center;">Bulan</th>
                                        <th style="text-align:left;">Sisa Pokok Awal</th>
                                        <th>Porsi Bunga (% Cicilan)</th>
                                        <th>Porsi Pokok</th>
                                        <th>Total Cicilan</th>
                                        <th>Sisa Pokok Akhir</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($amortSchedule as $row): ?>
                                        <tr>
                                            <td style="text-align:center;font-weight:700;color:var(--secondary);"><?= $row['month'] ?></td>
                                            <td style="text-align:left;"><?= format_rupiah($row['beginning_balance']) ?></td>
                                            <td style="color:var(--warning);font-weight:600;">
                                                <?= format_rupiah($row['interest_portion']) ?>
                                                <small style="color:var(--text-muted);font-weight:normal;">(<?= $row['interest_percentage'] ?>%)</small>
                                            </td>
                                            <td style="color:var(--primary);font-weight:600;"><?= format_rupiah($row['principal_portion']) ?></td>
                                            <td style="font-weight:700;color:var(--secondary);"><?= format_rupiah($row['monthly_installment']) ?></td>
                                            <td><?= format_rupiah($row['ending_balance']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-notes-box" style="margin-top:18px;">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                            <div>
                                <strong>Tidak Ada Jadwal Amortisasi</strong>
                                <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">Pengajuan ini diselesaikan dengan skema tunai (Cash). Tidak ada angsuran pokok atau bunga pinjaman bulanan.</div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </details>

            <!-- Kartu Data Aplikasi Kredit (Accordion 5 Bagian + Dokumen + Rasio Cicilan) -->
            <?php if ($creditApp): ?>
            <?php
                $caLabels = ca_labels();
                $cicilanBaru = $creditCalc ? (float)($creditCalc['first_installment'] ?? $creditCalc['monthly_installment'] ?? 0) : (float)($pr['monthly_installment'] ?? 0);
                $cicilanLain = (float)$creditApp['cicilan_bulanan_lain'];
                $totalPenghasilan = (float)$creditApp['penghasilan_bulanan'] + (float)$creditApp['penghasilan_lain'];
                $rasioCicilan = $totalPenghasilan > 0 ? round((($cicilanBaru + $cicilanLain) / $totalPenghasilan) * 100, 1) : 0.0;
            ?>
            <div class="spd-card" id="kartu-aplikasi-kredit" style="margin-top:24px;">
                <div class="spd-card-header">
                    <h3 class="spd-card-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <span>Data Aplikasi Kredit Pemohon (#<?= (int)$creditApp['id'] ?>)</span>
                    </h3>
                    <span class="badge badge-primary"><?= e(ucfirst($creditApp['status'])) ?></span>
                </div>
                <div class="spd-card-body">
                    <!-- Indikator Informasi Rasio Cicilan (Non-Blocking) -->
                    <div style="border:1px solid var(--border);border-left:4px solid var(--primary);background:var(--surface);border-radius:var(--radius);padding:14px 16px;margin-bottom:18px;">
                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                            <div>
                                <div style="font-size:12px;font-weight:700;text-transform:uppercase;color:var(--text-muted);">Indikator Rasio Cicilan terhadap Penghasilan (DSR)</div>
                                <div style="font-size:13px;color:var(--text);margin-top:4px;">
                                    (Cicilan Baru <?= format_rupiah($cicilanBaru) ?> + Cicilan Lain <?= format_rupiah($cicilanLain) ?>) / Total Penghasilan <?= format_rupiah($totalPenghasilan) ?>
                                </div>
                            </div>
                            <div style="font-size:22px;font-weight:800;color:var(--primary);"><?= number_format($rasioCicilan, 1) ?>%</div>
                        </div>
                        <div style="font-size:12px;color:var(--text-muted);margin-top:6px;">
                            *Hanya indikator informasi untuk membantu analisis awal. Batas wajar rasio cicilan dan persetujuan akhir ditentukan oleh pihak leasing rekanan.
                        </div>
                    </div>

                    <!-- 5 Accordion Sections -->
                    <details open style="border:1px solid var(--border);border-radius:var(--radius);margin-bottom:10px;background:var(--white);">
                        <summary style="padding:12px 16px;background:var(--surface);cursor:pointer;font-weight:700;font-size:14px;color:var(--secondary);">1. Data Pribadi Pemohon</summary>
                        <div style="padding:14px 16px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;font-size:13px;">
                            <div>Nama Lengkap (KTP): <strong><?= e($creditApp['nama_lengkap']) ?></strong></div>
                            <div>NIK: <strong><?= e($creditApp['nik_plain']) ?></strong></div>
                            <div>Tempat / Tanggal Lahir: <strong><?= e($creditApp['tempat_lahir'] . ', ' . $creditApp['tanggal_lahir']) ?></strong></div>
                            <div>Jenis Kelamin: <strong><?= $creditApp['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan' ?></strong></div>
                            <div>Status Pernikahan: <strong><?= e($caLabels['status_pernikahan'][$creditApp['status_pernikahan'] ?? ''] ?? '-') ?></strong></div>
                            <div>Pendidikan: <strong><?= e($caLabels['pendidikan'][$creditApp['pendidikan'] ?? ''] ?? '-') ?></strong></div>
                            <div>Agama: <strong><?= e($creditApp['agama'] ?: '-') ?></strong></div>
                            <div>Nama Ibu Kandung: <strong><?= e($creditApp['nama_ibu_plain']) ?></strong></div>
                        </div>
                    </details>

                    <details style="border:1px solid var(--border);border-radius:var(--radius);margin-bottom:10px;background:var(--white);">
                        <summary style="padding:12px 16px;background:var(--surface);cursor:pointer;font-weight:700;font-size:14px;color:var(--secondary);">2. Status Tempat Tinggal</summary>
                        <div style="padding:14px 16px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;font-size:13px;">
                            <div style="grid-column:span 2;">Alamat Lengkap: <strong><?= e($creditApp['alamat_lengkap']) ?></strong></div>
                            <div>Kelurahan / Kecamatan: <strong><?= e($creditApp['kelurahan'] . ' / ' . $creditApp['kecamatan']) ?></strong></div>
                            <div>Kota / Provinsi: <strong><?= e($creditApp['kota'] . ', ' . $creditApp['provinsi'] . ' ' . $creditApp['kode_pos']) ?></strong></div>
                            <div>Status Hunian: <strong><?= e($caLabels['status_tempat_tinggal'][$creditApp['status_tempat_tinggal'] ?? ''] ?? '-') ?></strong></div>
                            <div>Lama Tinggal: <strong><?= (int)$creditApp['lama_tinggal_tahun'] ?> tahun</strong></div>
                        </div>
                    </details>

                    <details style="border:1px solid var(--border);border-radius:var(--radius);margin-bottom:10px;background:var(--white);">
                        <summary style="padding:12px 16px;background:var(--surface);cursor:pointer;font-weight:700;font-size:14px;color:var(--secondary);">3. Riwayat Keuangan &amp; Kolektibilitas</summary>
                        <div style="padding:14px 16px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;font-size:13px;">
                            <?php if (!empty($creditApp['tidak_ada_cicilan_lain'])): ?>
                                <div style="grid-column:span 2;"><strong>Pemohon menyatakan tidak memiliki cicilan aktif lain.</strong></div>
                            <?php else: ?>
                                <div>Total Plafon Cicilan Lain: <strong><?= format_rupiah($creditApp['total_plafon_cicilan_lain']) ?></strong></div>
                                <div>Cicilan Bulanan Lain: <strong><?= format_rupiah($creditApp['cicilan_bulanan_lain']) ?></strong></div>
                                <div>Saldo Outstanding: <strong><?= format_rupiah($creditApp['saldo_outstanding']) ?></strong></div>
                                <div>Kolektibilitas (Pernyataan): <strong><?= e($caLabels['kolektibilitas'][$creditApp['kolektibilitas'] ?? ''] ?? '-') ?></strong></div>
                            <?php endif; ?>
                        </div>
                    </details>

                    <details style="border:1px solid var(--border);border-radius:var(--radius);margin-bottom:10px;background:var(--white);">
                        <summary style="padding:12px 16px;background:var(--surface);cursor:pointer;font-weight:700;font-size:14px;color:var(--secondary);">4. Pekerjaan &amp; Penghasilan</summary>
                        <div style="padding:14px 16px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;font-size:13px;">
                            <div>Jenis Pekerjaan: <strong><?= e($caLabels['jenis_pekerjaan'][$creditApp['jenis_pekerjaan'] ?? ''] ?? '-') ?></strong></div>
                            <div>Perusahaan / Usaha: <strong><?= e($creditApp['nama_perusahaan']) ?></strong></div>
                            <div>Sektor Usaha: <strong><?= e($creditApp['sektor_usaha']) ?></strong></div>
                            <div>Lama Bekerja: <strong><?= (int)$creditApp['lama_bekerja_tahun'] ?> thn <?= (int)$creditApp['lama_bekerja_bulan'] ?> bln</strong></div>
                            <div>Penghasilan Bulanan: <strong><?= format_rupiah($creditApp['penghasilan_bulanan']) ?></strong></div>
                            <div>Penghasilan Lain: <strong><?= format_rupiah($creditApp['penghasilan_lain']) ?></strong></div>
                            <div>Jumlah Tanggungan: <strong><?= (int)$creditApp['jumlah_tanggungan'] ?> orang</strong></div>
                        </div>
                    </details>

                    <details open style="border:1px solid var(--border);border-radius:var(--radius);background:var(--white);">
                        <summary style="padding:12px 16px;background:var(--surface);cursor:pointer;font-weight:700;font-size:14px;color:var(--secondary);">5. Dokumen Pendukung &amp; Verifikasi Berkas</summary>
                        <div style="padding:14px 16px;">
                            <?php if (empty($creditAppDocs)): ?>
                                <div style="font-size:13px;color:var(--text-muted);">Belum ada dokumen terunggah.</div>
                            <?php else: ?>
                                <?php foreach ($creditAppDocs as $dKey => $dRow): ?>
                                    <?php
                                        $dMeta = $caLabels['dokumen'][$dKey] ?? ['label' => $dKey];
                                        $dBadge = $dRow['status'] === 'diterima' ? 'badge-success' : ($dRow['status'] === 'perlu_perbaikan' ? 'badge-danger' : 'badge-warning');
                                        $dText = $dRow['status'] === 'diterima' ? 'Diterima' : ($dRow['status'] === 'perlu_perbaikan' ? 'Perlu Perbaikan' : 'Menunggu');
                                    ?>
                                    <div style="border:1px solid var(--border);border-radius:var(--radius);padding:12px;margin-bottom:10px;background:var(--surface);">
                                        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
                                            <div>
                                                <strong><?= e($dMeta['label']) ?></strong>
                                                <span class="badge <?= $dBadge ?>" style="margin-left:6px;"><?= e($dText) ?></span>
                                                <div style="font-size:12px;color:var(--text-muted);"><?= e($dRow['nama_asli']) ?> (<?= round((int)$dRow['ukuran'] / 1024) ?> KB)</div>
                                            </div>
                                            <a href="/credit-doc-view.php?id=<?= (int)$dRow['id'] ?>" target="_blank" class="btn btn-sm btn-secondary">Pratinjau Dokumen</a>
                                        </div>

                                        <?php if (!empty($dRow['catatan_sales'])): ?>
                                            <div style="font-size:12px;color:var(--danger);margin-bottom:8px;">Catatan terakhir: <?= e($dRow['catatan_sales']) ?></div>
                                        <?php endif; ?>

                                        <form method="POST" action="" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action_type" value="review_credit_doc">
                                            <input type="hidden" name="doc_id" value="<?= (int)$dRow['id'] ?>">
                                            <input type="text" name="catatan_sales" class="form-control" placeholder="Catatan (wajib jika Perlu Perbaikan)" maxlength="500" style="flex:1;min-width:200px;">
                                            <button type="submit" name="doc_status" value="diterima" class="btn btn-sm btn-primary">Terima</button>
                                            <button type="submit" name="doc_status" value="perlu_perbaikan" class="btn btn-sm btn-danger">Perlu Perbaikan</button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </details>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function handleStatusChange(selectEl) {
    var warningBox = document.getElementById('rejectWarningBox');
    var submitBtn = document.getElementById('submitStatusBtn');
    var btnText = document.getElementById('submitStatusBtnText');
    
    if (!submitBtn || !btnText) return;

    if (selectEl.value === 'rejected') {
        if (warningBox) warningBox.style.display = 'block';
        submitBtn.className = 'btn btn-danger w-100';
        btnText.textContent = 'Konfirmasi Tolak Pengajuan';
    } else {
        if (warningBox) warningBox.style.display = 'none';
        submitBtn.className = 'btn btn-primary w-100';
        if (selectEl.value === 'completed') {
            btnText.textContent = 'Selesai & Buat Transaksi Penjualan';
        } else {
            btnText.textContent = 'Simpan Perubahan Status';
        }
    }
}

function validateStatusForm(e) {
    var selectEl = document.getElementById('statusSelect');
    if (!selectEl || !selectEl.value) {
        alert('Silakan pilih status baru terlebih dahulu.');
        e.preventDefault();
        return false;
    }

    if (selectEl.value === 'rejected') {
        var confirmed = confirm('PERINGATAN: Apakah Anda yakin ingin MENOLAK pengajuan pembelian ini?\n\nPengajuan yang ditolak akan ditutup secara permanen dan tidak dapat diaktifkan kembali.');
        if (!confirmed) {
            e.preventDefault();
            return false;
        }
    }
    return true;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
