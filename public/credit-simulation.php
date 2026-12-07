<?php
require_once __DIR__ . '/../bootstrap.php';

$isUserLoggedIn = is_logged_in() && current_user()['role'] === 'user';
$currentUserId = $isUserLoggedIn ? (int)current_user()['id'] : null;

// Handle send simulation to sales
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_to_sales') {
    if (!$isUserLoggedIn) {
        flash('error', 'Silakan masuk dengan akun pelanggan terlebih dahulu untuk mengirim simulasi ke sales.');
        redirect('/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    }

    verify_csrf();

    $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
    $dp = (float)($_POST['dp'] ?? 0);
    $tenor = (int)($_POST['tenor'] ?? 0);
    $rate = (float)($_POST['bunga'] ?? 0);
    $scheme = $_POST['jenis_bunga'] ?? 'flat';
    $creditPackageId = !empty($_POST['credit_package_id']) ? (int)$_POST['credit_package_id'] : null;
    $notes = mb_substr(trim($_POST['catatan'] ?? ''), 0, 1000);
    $salesChoice = trim($_POST['sales_id'] ?? 'auto');

    // 1. Validate vehicle in DB
    $vStmt = db()->prepare("SELECT v.*, b.name as brand_name FROM vehicles v JOIN brands b ON v.brand_id = b.id WHERE v.id = ? AND v.status = 'tersedia'");
    $vStmt->execute([$vehicleId]);
    $veh = $vStmt->fetch(PDO::FETCH_ASSOC);
    if (!$veh) {
        flash('error', 'Kendaraan tidak ditemukan atau sudah tidak tersedia.');
        redirect('/credit-simulation.php');
    }

    $price = (float)$veh['price'];

    // 2. Validate DP, tenor, rate, scheme
    if ($dp < 0 || $dp >= $price) {
        flash('error', 'Nilai Uang Muka (DP) tidak valid.');
        redirect("/credit-simulation.php?vehicle_id={$vehicleId}");
    }
    if ($tenor <= 0 || $tenor > 120) {
        flash('error', 'Jangka waktu tenor tidak valid.');
        redirect("/credit-simulation.php?vehicle_id={$vehicleId}");
    }
    if ($rate < 0 || $rate > 100) {
        flash('error', 'Suku bunga tidak valid.');
        redirect("/credit-simulation.php?vehicle_id={$vehicleId}");
    }
    if (!in_array($scheme, ['flat', 'anuitas', 'sliding'])) {
        $scheme = 'flat';
    }

    // 3. Recalculate on server - NEVER trust client calculation
    $calc = calculate_credit($price, $dp, $tenor, $rate, $scheme);
    if (!$calc['valid']) {
        flash('error', 'Gagal menghitung simulasi kredit. Silakan periksa parameter input Anda.');
        redirect("/credit-simulation.php?vehicle_id={$vehicleId}");
    }

    // 4. Validate sales_id
    $salesId = null;
    if ($salesChoice === 'auto' || empty($salesChoice)) {
        $salesId = get_round_robin_sales_id();
    } else {
        $checkSales = db()->prepare("SELECT id FROM users WHERE id = ? AND role = 'sales' AND status = 'active'");
        $checkSales->execute([(int)$salesChoice]);
        if ($checkSales->fetch()) {
            $salesId = (int)$salesChoice;
        } else {
            flash('error', 'Sales konsultan yang dipilih tidak valid atau sedang tidak aktif.');
            redirect("/credit-simulation.php?vehicle_id={$vehicleId}");
        }
    }

    // 5. Generate thread_code and insert row
    $threadCode = generate_simulation_thread_code();

    $insStmt = db()->prepare("
        INSERT INTO credit_simulations 
        (vehicle_id, user_id, sales_id, parent_id, thread_code, pengirim_role, jenis_bunga, credit_package_id, harga_otr, dp, plafon, tenor, bunga_per_tahun, cicilan_awal, cicilan_akhir, total_bunga, total_bayar, catatan, status, created_at, updated_at)
        VALUES (?, ?, ?, NULL, ?, 'user', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'terkirim', NOW(), NOW())
    ");

    $insStmt->execute([
        $vehicleId,
        $currentUserId,
        $salesId,
        $threadCode,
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
        $notes,
    ]);

    $simId = db()->lastInsertId();
    log_activity($currentUserId, 'create_simulation', 'credit_simulations', $simId, "User sent simulation thread {$threadCode} to sales " . ($salesId ?: 'unassigned'));

    flash('success', 'Simulasi kredit berhasil dikirimkan ke Sales Konsultan! Anda dapat memantau penawaran dan balasan di halaman ini.');
    redirect("/user/simulation-detail.php?thread={$threadCode}");
}

$activeSales = get_active_sales_with_load($currentUserId);

$pageTitle = 'Simulasi Kredit Kendaraan';
$metaDescription = 'Hitung simulasi kredit dan cicilan mobil baru atau bekas di GarasiGo dengan pilihan tenor fleksibel dan suku bunga kompetitif.';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';

// Fetch all available vehicles for simulation picker
$vehicles = db()->query("
    SELECT v.id, v.name, v.model, v.type, v.condition, v.price, v.year, v.image, b.name as brand_name, b.slug as brand_slug 
    FROM vehicles v 
    JOIN brands b ON v.brand_id = b.id 
    WHERE v.status = 'tersedia' 
    ORDER BY b.name ASC, v.price ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Check if vehicle_id is provided in URL
$selectedVehicleId = isset($_GET['vehicle_id']) ? (int)$_GET['vehicle_id'] : 0;
$selectedVehicle = null;

if ($selectedVehicleId > 0) {
    foreach ($vehicles as $v) {
        if ($v['id'] == $selectedVehicleId) {
            $selectedVehicle = $v;
            break;
        }
    }
}

// If not specified or not found, default to first available vehicle
if (!$selectedVehicle && !empty($vehicles)) {
    $selectedVehicle = $vehicles[0];
    $selectedVehicleId = $selectedVehicle['id'];
}

$vehicle_price = $selectedVehicle ? (float)$selectedVehicle['price'] : 0;
$vehicle_name = $selectedVehicle ? ($selectedVehicle['brand_name'] . ' ' . $selectedVehicle['name']) : '';

// Fetch active credit packages paired (flat, anuitas, sliding)
$stmt = db()->prepare("SELECT * FROM credit_packages WHERE status = 'active' ORDER BY tenor ASC, interest_rate ASC, name ASC, FIELD(jenis_bunga, 'flat', 'anuitas', 'sliding') ASC");
$stmt->execute();
$credit_packages = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container py-section">
    <!-- Breadcrumb -->
    <nav style="font-size:13px;color:var(--text-muted);margin-bottom:16px;display:flex;align-items:center;gap:6px;">
        <a href="/" style="color:var(--text-muted);text-decoration:none;">Beranda</a>
        <span>/</span>
        <a href="/vehicles.php" style="color:var(--text-muted);text-decoration:none;">Katalog</a>
        <span>/</span>
        <span style="color:var(--primary);font-weight:600;">Simulasi Kredit</span>
    </nav>

    <!-- Header Section -->
    <div class="simulation-header">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span class="badge badge-primary" style="display:inline-flex;align-items:center;gap:6px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M16 14h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M16 18h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/></svg>
                <span>Kalkulator Pembiayaan Resmi</span>
            </span>
            <span class="text-muted" style="font-size: 13px;">Estimasi Cepat &amp; Transparan</span>
        </div>
        <h1>Simulasi Kredit Kendaraan</h1>
        <p>Rencanakan kepemilikan mobil impian Anda dengan perhitungan Down Payment (DP), tenor fleksibel hingga 5 tahun, dan estimasi angsuran bulanan yang transparan bersama leasing rekanan GarasiGo.</p>
    </div>

    <div class="credit-simulation-grid">
        <!-- ==================== LEFT: INPUT FORM CARD ==================== -->
        <div class="card">
            <div class="card-header" style="padding: 20px 24px;">
                <div>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--secondary); margin-bottom: 2px;">Parameter Pembiayaan</h3>
                    <p style="font-size: 13px; color: var(--text-muted); margin: 0;">Pilih unit mobil yang diinginkan dan sesuaikan rencana anggaran Anda</p>
                </div>
            </div>

            <div class="card-body" style="padding: 24px;">
                <form id="creditForm" onsubmit="return false;">
                    <!-- 1. VEHICLE SELECTOR (PILIKAN MOBIL) -->
                    <div class="form-group" style="margin-bottom: 20px;">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label" for="selectVehicle" style="font-weight: 700; color: var(--secondary); margin: 0;">
                                Pilihan Mobil yang Ingin Disimulasikan
                            </label>
                            <a href="/vehicles.php" style="font-size: 12px; color: var(--primary); font-weight: 600; text-decoration: none;">
                                + Lihat Katalog Mobil
                            </a>
                        </div>
                        <select id="selectVehicle" class="form-select" style="font-size: 14px; font-weight: 600; padding: 10px 14px;">
                            <option value="">-- Pilih Mobil dari Daftar Stok --</option>
                            <?php 
                            $groupedByBrand = [];
                            foreach ($vehicles as $v) {
                                $groupedByBrand[$v['brand_name']][] = $v;
                            }
                            foreach ($groupedByBrand as $brandName => $brandVehicles): 
                            ?>
                                <optgroup label="<?= e($brandName) ?> (<?= count($brandVehicles) ?> Unit)">
                                    <?php foreach ($brandVehicles as $bv): ?>
                                        <option value="<?= $bv['id'] ?>" 
                                                data-price="<?= $bv['price'] ?>" 
                                                data-name="<?= e($bv['name']) ?>" 
                                                data-brand="<?= e($bv['brand_name']) ?>" 
                                                data-year="<?= e($bv['year']) ?>" 
                                                data-cond="<?= e($bv['condition']) ?>" 
                                                data-img="<?= e($bv['image'] ?? '') ?>" 
                                                <?= ($selectedVehicleId == $bv['id']) ? 'selected' : '' ?>>
                                            <?= e($bv['brand_name']) ?> <?= e($bv['name']) ?> (<?= e($bv['year']) ?>) · <?= format_rupiah($bv['price']) ?> [<?= ucfirst($bv['condition']) ?>]
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                            <option value="custom">-- Masukkan Nilai OTR Manual Lainnya --</option>
                        </select>
                    </div>

                    <!-- 2. SELECTED VEHICLE SUMMARY CARD -->
                    <div class="selected-car-banner" id="selectedCarBanner" style="<?= $selectedVehicle ? 'display:flex;' : 'display:none;' ?>">
                        <div class="selected-car-info">
                            <div class="selected-car-thumb" id="carThumbContainer">
                                <?php if ($selectedVehicle && !empty($selectedVehicle['image'])): ?>
                                    <img id="carThumbImg" src="/uploads/vehicles/<?= e($selectedVehicle['image']) ?>" alt="<?= e($selectedVehicle['name']) ?>">
                                <?php else: ?>
                                    <svg id="carThumbSvg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="1.8"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                <?php endif; ?>
                            </div>
                            <div class="selected-car-meta">
                                <div class="car-brand" id="carBrandText"><?= e($selectedVehicle['brand_name'] ?? '') ?></div>
                                <h4 class="car-title" id="carTitleText"><?= e($selectedVehicle['name'] ?? '') ?></h4>
                                <div class="car-badges">
                                    <span class="badge badge-sm badge-info" id="carYearBadge">Tahun <?= e($selectedVehicle['year'] ?? '-') ?></span>
                                    <span class="badge badge-sm <?= ($selectedVehicle['condition'] ?? '') === 'baru' ? 'badge-primary' : 'badge-warning' ?>" id="carCondBadge">
                                        <?= ($selectedVehicle['condition'] ?? '') === 'baru' ? 'Baru OTR' : 'Bekas Lulus Inspeksi' ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-size: 11px; text-transform: uppercase; color: var(--text-muted); font-weight: 700;">Harga OTR</div>
                            <div style="font-size: 18px; font-weight: 800; color: var(--primary);" id="carPriceText">
                                <?= format_rupiah($vehicle_price) ?>
                            </div>
                            <a href="/vehicle-detail.php?id=<?= $selectedVehicleId ?>" id="carDetailLink" target="_blank" style="font-size: 12px; color: var(--text-muted); text-decoration: underline; margin-top: 4px; display: block;">
                                Lihat Spesifikasi Unit ↗
                            </a>
                        </div>
                    </div>

                    <!-- 3. HARGA KENDARAAN (OTR) -->
                    <div class="form-group">
                        <label class="form-label" for="harga">Harga Kendaraan (OTR Rp)</label>
                        <input type="number" id="harga" class="form-control" value="<?= $vehicle_price > 0 ? $vehicle_price : '' ?>" required min="1" placeholder="Contoh: 350000000">
                    </div>

                    <!-- 4. DOWN PAYMENT (DP) -->
                    <div class="form-group">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label" for="dp" style="margin: 0;">Down Payment / Uang Muka (Rp)</label>
                            <span id="dpPercentLabel" class="badge badge-info" style="font-size: 11px;">20% OTR</span>
                        </div>
                        <input type="number" id="dp" class="form-control" required min="0" placeholder="Nominal uang muka">
                        <div class="quick-dp-container">
                            <button type="button" class="btn-dp-pill active" data-pct="20">DP 20%</button>
                            <button type="button" class="btn-dp-pill" data-pct="25">DP 25%</button>
                            <button type="button" class="btn-dp-pill" data-pct="30">DP 30%</button>
                            <button type="button" class="btn-dp-pill" data-pct="40">DP 40%</button>
                            <button type="button" class="btn-dp-pill" data-pct="50">DP 50%</button>
                        </div>
                    </div>

                    <!-- 5. LEASING PACKAGES (PAIRED FLAT & ANUITAS) -->
                    <div class="form-group" style="margin-bottom: 18px;">
                        <label class="form-label" for="paket" style="font-weight: 700; color: var(--secondary); margin-bottom: 6px;">
                            Pilih Paket Pembiayaan Leasing Rekanan
                        </label>
                        <select id="paket" class="form-select" style="font-size: 13.5px; font-weight: 600; padding: 10px 14px;">
                            <option value="">-- Pilih Paket Pembiayaan Leasing Rekanan --</option>
                            <?php foreach ($credit_packages as $pkg): 
                                $schemeLabel = $pkg['jenis_bunga'] === 'sliding' ? 'Efektif Menurun (Sliding)' : ($pkg['jenis_bunga'] === 'anuitas' ? 'Efektif (Anuitas)' : 'Flat (Bunga Tetap)');
                                $rateAnnual = number_format($pkg['interest_rate'], 1, ',', '.');
                                $rateMonthly = number_format($pkg['interest_rate'] / 12, 4, ',', '.');
                                $tenorYears = round($pkg['tenor'] / 12, 1);
                            ?>
                                <option value="<?= $pkg['id'] ?>" 
                                        data-tenor="<?= $pkg['tenor'] ?>" 
                                        data-rate="<?= $pkg['interest_rate'] ?>" 
                                        data-scheme="<?= $pkg['jenis_bunga'] ?>"
                                        <?= ($pkg['tenor'] == 36 && $pkg['jenis_bunga'] == 'flat') ? 'selected' : '' ?>>
                                    <?= e($pkg['name']) ?> · <?= $pkg['tenor'] ?> Bulan (<?= $tenorYears ?> Thn) · Bunga <?= $rateAnnual ?>%/thn (<?= $rateMonthly ?>%/bln) [<?= $schemeLabel ?>]
                                </option>
                            <?php endforeach; ?>
                            <option value="custom">Kustomisasi Manual (Input Tenor &amp; Bunga Sendiri)</option>
                        </select>
                    </div>

                    <!-- 6. KUSTOMISASI MANUAL: PILIHAN JENIS BUNGA (Muncul saat Kustomisasi Manual dipilih) -->
                    <div class="form-group" id="groupManualScheme" style="display: none; margin-bottom: 18px;">
                        <label class="form-label" style="font-weight: 700; color: var(--secondary); margin-bottom: 6px;">
                            Pilihan Jenis Bunga (Kustomisasi Manual)
                        </label>
                        <div class="scheme-toggle-group" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; background: var(--surface); padding: 4px; border-radius: var(--radius); border: 1px solid var(--border);">
                            <label class="scheme-option-btn active" id="btnManualFlat" style="text-align: center; padding: 10px 8px; border-radius: var(--radius-sm); cursor: pointer; font-weight: 700; font-size: 12px; transition: all 0.2s ease; display: flex; align-items: center; justify-content: center; gap: 6px; background: var(--primary); color: var(--white);">
                                <input type="radio" name="manual_jenis_bunga" value="flat" checked style="display: none;">
                                <span>Flat</span>
                            </label>
                            <label class="scheme-option-btn" id="btnManualAnuitas" style="text-align: center; padding: 10px 8px; border-radius: var(--radius-sm); cursor: pointer; font-weight: 700; font-size: 12px; transition: all 0.2s ease; display: flex; align-items: center; justify-content: center; gap: 6px; background: transparent; color: var(--secondary);">
                                <input type="radio" name="manual_jenis_bunga" value="anuitas" style="display: none;">
                                <span>Efektif (Anuitas)</span>
                            </label>
                            <label class="scheme-option-btn" id="btnManualSliding" style="text-align: center; padding: 10px 8px; border-radius: var(--radius-sm); cursor: pointer; font-weight: 700; font-size: 12px; transition: all 0.2s ease; display: flex; align-items: center; justify-content: center; gap: 6px; background: transparent; color: var(--secondary);">
                                <input type="radio" name="manual_jenis_bunga" value="sliding" style="display: none;">
                                <span>Efektif Menurun</span>
                            </label>
                        </div>
                    </div>

                    <!-- Keterangan Singkat Perbedaan Skema -->
                    <div id="schemeExplainer" style="font-size: 12px; color: var(--secondary); margin-bottom: 18px; padding: 10px 12px; background: var(--surface-blue); border-radius: var(--radius-sm); border-left: 3px solid var(--primary); line-height: 1.5;">
                        <span id="schemeExplainerText"><strong>Flat:</strong> Bunga dihitung merata dari pokok pinjaman awal. Cicilan dan porsi bunga selalu sama setiap bulannya.</span>
                    </div>

                    <!-- 7. TENOR & BUNGA -->
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                        <div class="form-group">
                            <label class="form-label" for="tenor">Tenor (Bulan)</label>
                            <input type="number" id="tenor" class="form-control" value="36" required min="1" placeholder="12, 24, 36, 48, 60">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="bunga">Suku Bunga / Tahun (%)</label>
                            <input type="number" id="bunga" step="0.01" class="form-control" value="4.2" required min="0" placeholder="Contoh: 6.5">
                        </div>
                    </div>

                    <button type="button" id="btnCalculate" class="btn btn-primary btn-lg w-100 mt-2" style="display:flex;align-items:center;justify-content:center;gap:8px;font-weight:700;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.5 2v6h-6M21.34 15.57a10 10 0 1 1-.57-8.38l5.67-5.67"/></svg>
                        <span>Hitung Ulang Angsuran</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- ==================== RIGHT: STICKY RESULT CARD (RAPI & ELEGAN) ==================== -->
        <div>
            <div class="sticky-result-card">
                <!-- 1. Hero Result Header -->
                <div class="result-hero-banner">
                    <span class="result-hero-badge">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        <span>Estimasi Angsuran Bulanan</span>
                    </span>
                    <div class="result-hero-amount" id="resCicilan">Rp 0</div>
                    <span class="result-hero-sub" id="resSubTenor">per bulan (Tenor 36 Bulan · Bunga Flat)</span>
                </div>

                <!-- 2. Vehicle Quotation Snippet -->
                <div class="result-car-snippet" id="rightCarSnippet">
                    <div>
                        <span id="rightCarBrand" style="font-size:11px;font-weight:800;color:var(--primary);text-transform:uppercase;letter-spacing:0.04em;display:block;">
                            <?= e($selectedVehicle['brand_name'] ?? 'Kendaraan') ?>
                        </span>
                        <h4 id="rightCarName" style="font-size:14px;font-weight:700;color:var(--secondary);margin:2px 0 0;">
                            <?= e($selectedVehicle['name'] ?? 'Pilihan Simulasi') ?>
                        </h4>
                    </div>
                    <div>
                        <span class="badge badge-sm badge-info" id="rightCarBadge">
                            <?= e($selectedVehicle['year'] ?? '2025') ?>
                        </span>
                    </div>
                </div>

                <!-- 3. Rincian Pembiayaan (Clean & Well-Aligned Breakdown) -->
                <div class="result-breakdown">
                    <div class="breakdown-row">
                        <span class="breakdown-label">Harga Kendaraan OTR</span>
                        <span class="breakdown-val" id="resHarga">Rp 0</span>
                    </div>

                    <div class="breakdown-row">
                        <span class="breakdown-label">Down Payment (Uang Muka)</span>
                        <span class="breakdown-val" id="resDP">Rp 0</span>
                    </div>

                    <!-- Plafond Pinjaman with Highlight -->
                    <div class="breakdown-row highlight-row">
                        <span class="breakdown-label" style="color:var(--secondary);font-weight:600;">Pokok Pinjaman (Plafond)</span>
                        <span class="breakdown-val primary" id="resPokok">Rp 0</span>
                    </div>

                    <div class="breakdown-row">
                        <span class="breakdown-label">Jenis Bunga</span>
                        <span class="breakdown-val" id="resSkemaBunga" style="font-weight:700;color:var(--primary);">Flat</span>
                    </div>

                    <!-- 3 Baris Rincian Suku Bunga & Tenor Transparan Sesuai Koreksi -->
                    <div style="background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-sm); padding: 12px 14px; margin: 10px 0;">
                        <div style="margin-bottom: 8px; font-size: 13px; line-height: 1.4;">
                            <span style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase; display: block;">Suku Bunga per Tahun:</span>
                            <strong id="resRateAnnual" style="color: var(--secondary); font-size: 14px;">4,2%</strong>
                            <span id="resRateAnnualNote" style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 2px;">(bunga flat per tahun dihitung dari pokok pinjaman awal)</span>
                        </div>
                        <div style="margin-bottom: 8px; font-size: 13px;">
                            <span style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase; display: block;">Suku Bunga per Bulan:</span>
                            <strong id="resRateMonthly" style="color: var(--primary); font-size: 14px;">0,3500%</strong>
                        </div>
                        <div style="font-size: 13px;">
                            <span style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase; display: block;">Tenor Pembiayaan:</span>
                            <strong id="resTenorYears" style="color: var(--secondary); font-size: 14px;">36 Bulan (3 Tahun)</strong>
                        </div>
                    </div>

                    <!-- Rentang Cicilan Khusus Skema Efektif Menurun -->
                    <div class="breakdown-row" id="rowCicilanRange" style="display: none; background: rgba(13,87,228,0.04); padding: 8px 12px; border-radius: var(--radius-sm);">
                        <span class="breakdown-label" style="font-weight:600; color:var(--primary);">Rentang Cicilan Bulanan</span>
                        <span class="breakdown-val" id="resCicilanRangeText" style="font-weight:800; color:var(--primary); font-size:12px; text-align:right;">-</span>
                    </div>

                    <div class="breakdown-row">
                        <span class="breakdown-label">Total Beban Bunga</span>
                        <span class="breakdown-val" id="resTotalBunga">Rp 0</span>
                    </div>

                    <div class="breakdown-row">
                        <span class="breakdown-label" style="font-weight:600;color:var(--secondary);">Total Pembayaran (Pokok + Bunga)</span>
                        <span class="breakdown-val" id="resTotalBayar" style="font-weight:800;font-size:15px;color:var(--secondary);">Rp 0</span>
                    </div>
                </div>

                <!-- 3b. Bar Proporsional & Persentase Pokok vs Bunga (Pure CSS) -->
                <div class="composition-summary-block" style="margin: 14px 0 0; padding: 12px 14px; background: var(--surface); border-radius: var(--radius-sm); border: 1px solid var(--border);">
                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 12px; font-weight: 700; margin-bottom: 6px;">
                        <span style="color: var(--secondary);">Proporsi Pembayaran:</span>
                        <span id="resCompositionPercent" style="color: var(--primary); font-size: 12px; font-weight: 800;">Pokok 82% · Bunga 18%</span>
                    </div>
                    
                    <!-- Proportional Bar with Pure CSS -->
                    <div style="height: 10px; width: 100%; border-radius: 6px; overflow: hidden; display: flex; background: #e2e8f0;">
                        <div id="barPokok" style="width: 82%; background: var(--primary); transition: width 0.3s ease;" title="Porsi Pokok"></div>
                        <div id="barBunga" style="width: 18%; background: var(--warning); transition: width 0.3s ease;" title="Porsi Bunga"></div>
                    </div>
                    
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 6px; font-size: 11px; color: var(--text-muted);">
                        <span style="display:flex;align-items:center;gap:5px;">
                            <span style="width:8px;height:8px;border-radius:2px;background:var(--primary);display:inline-block;"></span>
                            <span>Pokok: <strong id="resPctPokokText" style="color:var(--secondary);">82%</strong></span>
                        </span>
                        <span style="display:flex;align-items:center;gap:5px;">
                            <span style="width:8px;height:8px;border-radius:2px;background:var(--warning);display:inline-block;"></span>
                            <span>Bunga: <strong id="resPctBungaText" style="color:var(--warning);">18%</strong></span>
                        </span>
                    </div>
                </div>

                <!-- 4. Ringkasan & Komparasi Ketiga Skema Bunga (Flat vs Anuitas vs Efektif Menurun) -->
                <div class="comparison-summary-card" style="margin: 16px 0; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 14px;">
                    <div style="font-size: 11px; font-weight: 800; color: var(--secondary); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center;">
                        <span>Komparasi 3 Skema Pembiayaan</span>
                        <span class="badge badge-sm badge-info" id="cmpTenorBadge">36 Bulan (3 Tahun)</span>
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; font-size: 10.5px;">
                        <!-- Flat Box -->
                        <div style="background: var(--white); padding: 8px 6px; border-radius: var(--radius-sm); border: 1px solid var(--border);" id="cmpBoxFlat">
                            <div style="font-weight: 800; color: var(--secondary); margin-bottom: 3px; display: flex; justify-content: space-between; align-items: center;">
                                <span>Flat</span>
                                <span class="badge badge-sm badge-primary" id="cmpTagFlat" style="font-size:8.5px;padding:1px 4px;">Aktif</span>
                            </div>
                            <div style="color: var(--text-muted); font-size: 10px; margin-bottom: 4px; line-height: 1.3;">
                                <span id="cmpFlatRateAnnual">4,2%/thn</span><br>
                                <span id="cmpFlatRateMonthly">0,3500%/bln</span>
                            </div>
                            <div style="color: var(--text-muted); line-height: 1.2;">Cicilan:<br><strong id="cmpFlatCicilan" style="color: var(--primary); font-size: 11px; display:block; margin-top:1px;">Rp 0</strong></div>
                            <div style="color: var(--text-muted); margin-top: 3px; line-height: 1.2;">Bunga:<br><strong id="cmpFlatBunga">Rp 0</strong></div>
                            <div style="color: var(--text-muted); margin-top: 3px; line-height: 1.2;">Total:<br><strong id="cmpFlatTotal">Rp 0</strong></div>
                        </div>

                        <!-- Anuitas Box -->
                        <div style="background: var(--white); padding: 8px 6px; border-radius: var(--radius-sm); border: 1px solid var(--border);" id="cmpBoxAnuitas">
                            <div style="font-weight: 800; color: var(--secondary); margin-bottom: 3px; display: flex; justify-content: space-between; align-items: center;">
                                <span>Anuitas</span>
                                <span class="badge badge-sm badge-secondary" id="cmpTagAnuitas" style="font-size:8.5px;padding:1px 4px;">Pilihan</span>
                            </div>
                            <div style="color: var(--text-muted); font-size: 10px; margin-bottom: 4px; line-height: 1.3;">
                                <span id="cmpAnuitasRateAnnual">4,2%/thn</span><br>
                                <span id="cmpAnuitasRateMonthly">0,3500%/bln</span>
                            </div>
                            <div style="color: var(--text-muted); line-height: 1.2;">Cicilan:<br><strong id="cmpAnuitasCicilan" style="color: var(--primary); font-size: 11px; display:block; margin-top:1px;">Rp 0</strong></div>
                            <div style="color: var(--text-muted); margin-top: 3px; line-height: 1.2;">Bunga:<br><strong id="cmpAnuitasBunga">Rp 0</strong></div>
                            <div style="color: var(--text-muted); margin-top: 3px; line-height: 1.2;">Total:<br><strong id="cmpAnuitasTotal">Rp 0</strong></div>
                        </div>

                        <!-- Sliding Box -->
                        <div style="background: var(--white); padding: 8px 6px; border-radius: var(--radius-sm); border: 1px solid var(--border);" id="cmpBoxSliding">
                            <div style="font-weight: 800; color: var(--secondary); margin-bottom: 3px; display: flex; justify-content: space-between; align-items: center;">
                                <span>Sliding</span>
                                <span class="badge badge-sm badge-secondary" id="cmpTagSliding" style="font-size:8.5px;padding:1px 4px;">Pilihan</span>
                            </div>
                            <div style="color: var(--text-muted); font-size: 10px; margin-bottom: 4px; line-height: 1.3;">
                                <span id="cmpSlidingRateAnnual">4,2%/thn</span><br>
                                <span id="cmpSlidingRateMonthly">0,3500%/bln</span>
                            </div>
                            <div style="color: var(--text-muted); line-height: 1.2;">Cicilan:<br><strong id="cmpSlidingCicilan" style="color: var(--primary); font-size: 10px; display:block; margin-top:1px;">Rp 0</strong></div>
                            <div style="color: var(--text-muted); margin-top: 3px; line-height: 1.2;">Bunga:<br><strong id="cmpSlidingBunga">Rp 0</strong></div>
                            <div style="color: var(--text-muted); margin-top: 3px; line-height: 1.2;">Total:<br><strong id="cmpSlidingTotal">Rp 0</strong></div>
                        </div>
                    </div>

                    <div id="cmpSavingsBox" style="margin-top: 10px; padding: 8px 10px; background: rgba(22, 163, 74, 0.08); border-radius: var(--radius-sm); font-size: 11px; text-align: left; color: var(--success); font-weight: 700; line-height: 1.4;">
                        <span id="cmpSavingsText">💡 Komparasi penghematan bunga aktif.</span>
                    </div>
                </div>

                <!-- 5. Action Buttons -->
                <div class="result-actions" style="display:flex;flex-direction:column;gap:10px;">
                    <?php if ($isUserLoggedIn): ?>
                        <button type="button" class="btn btn-primary" id="btnOpenSendSalesModal" onclick="openSendSalesModal()" style="display:flex;align-items:center;justify-content:center;gap:8px;font-weight:700;padding:12px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                            <span>Kirim Simulasi ke Sales</span>
                        </button>
                    <?php else: ?>
                        <a href="/login.php?redirect=<?= urlencode('/credit-simulation.php' . ($selectedVehicleId ? "?vehicle_id={$selectedVehicleId}" : '')) ?>" class="btn btn-primary" style="display:flex;align-items:center;justify-content:center;gap:8px;font-weight:700;padding:12px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
                            <span>Masuk untuk Kirim Simulasi ke Sales</span>
                        </a>
                    <?php endif; ?>

                    <a href="<?= $selectedVehicle ? ('/user/purchase-create.php?vehicle_id=' . $selectedVehicle['id'] . '&jenis_bunga=flat') : '/vehicles.php' ?>" 
                       id="btnAjukanKredit" 
                       class="btn btn-secondary" 
                       style="display:flex;align-items:center;justify-content:center;gap:8px;font-weight:600;padding:10px;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        <span>Ajukan Pembelian Unit Langsung</span>
                    </a>

                    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm" style="display:flex;align-items:center;justify-content:center;gap:6px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect width="12" height="8" x="6" y="14"/></svg>
                        <span>Cetak Rincian Simulasi</span>
                    </button>
                </div>

                <!-- 6. Disclaimer -->
                <div class="simulation-disclaimer">
                    <div class="d-flex align-items-center gap-2 mb-1" style="font-weight:700;color:var(--secondary);">
                        <svg width="14" height="14" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>
                        <span>Transparansi Pembiayaan</span>
                    </div>
                    *Perhitungan di atas merupakan simulasi estimasi pembiayaan. Nilai aktual angsuran, biaya administrasi, provisi, dan asuransi kendaraan tunduk pada hasil evaluasi dan persetujuan resmi leasing rekanan GarasiGo.
                </div>
            </div>
        </div>
    </div>

    <!-- ==================== AMORTIZATION SCHEDULE SECTION (Collapsible) ==================== -->
    <div id="amortizationSection" style="display: none; margin-top: 32px;">
        <div class="card" style="border: 1px solid rgba(13, 87, 228, 0.25); box-shadow: var(--shadow-sm);">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-3" style="padding: 18px 24px; background: var(--surface);">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="badge badge-primary">Rincian Pembayaran Bulanan</span>
                        <span class="badge badge-info" id="amortizationTenorBadge">Tenor 36 Bulan</span>
                    </div>
                    <h3 style="font-size: 18px; font-weight: 800; color: var(--secondary); margin: 0;" id="amortizationTitle">
                        Tabel Amortisasi Angsuran Efektif (Anuitas)
                    </h3>
                    <p style="font-size: 13px; color: var(--text-muted); margin: 3px 0 0;" id="amortizationDesc">
                        Rincian sisa pokok pinjaman, porsi bunga, dan porsi cicilan pokok setiap bulan hingga lunas.
                    </p>
                </div>
                <button type="button" class="btn btn-sm btn-secondary" id="btnToggleAmortization" style="display:flex;align-items:center;gap:6px;font-weight:700;">
                    <span id="toggleAmortizationLabel">Tutup Rincian ▲</span>
                </button>
            </div>

            <div class="card-body" id="amortizationContent" style="padding: 0;">
                <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                    <table class="data-table" style="margin: 0; width: 100%; font-size: 13px;">
                        <thead style="position: sticky; top: 0; background: var(--surface); z-index: 2; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                            <tr>
                                <th style="width: 80px; text-align: center;">Bulan Ke</th>
                                <th>Sisa Pokok Awal</th>
                                <th>Porsi Bunga (% Cicilan)</th>
                                <th>Porsi Pokok</th>
                                <th>Cicilan Bulanan</th>
                                <th>Sisa Pokok Akhir</th>
                            </tr>
                        </thead>
                        <tbody id="amortizationRows">
                            <!-- Populated dynamically via Vanilla JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Kirim Simulasi ke Sales (Full-screen overlay outside clipped container) -->
<div id="modalSendSales" class="modal-overlay modal" onclick="if(event.target===this)closeSendSalesModal()" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;width:100vw;height:100vh;background:rgba(15,23,42,0.65);backdrop-filter:blur(4px);z-index:999999;align-items:center;justify-content:center;padding:16px;box-sizing:border-box;">
    <div class="modal-card modal-content" style="background:var(--white);border-radius:var(--radius-lg);box-shadow:var(--shadow-lg);width:100%;max-width:540px;overflow:hidden;border:1px solid var(--border);position:relative;z-index:1000000;">
        <div style="padding:18px 24px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;">
            <h3 style="margin:0;font-size:17px;font-weight:700;color:var(--secondary);display:flex;align-items:center;gap:8px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="2"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                <span>Kirim Simulasi ke Sales Konsultan</span>
            </h3>
            <button type="button" id="btnCloseSendSalesModal" onclick="closeSendSalesModal()" style="background:none;border:none;cursor:pointer;color:var(--text-muted);font-size:24px;line-height:1;padding:4px;" aria-label="Tutup">&times;</button>
        </div>
        <form method="POST" action="" style="padding:24px;margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="send_to_sales">
            <input type="hidden" name="vehicle_id" id="modalVehicleId" value="<?= $selectedVehicleId ?>">
            <input type="hidden" name="dp" id="modalDp" value="">
            <input type="hidden" name="tenor" id="modalTenor" value="">
            <input type="hidden" name="bunga" id="modalBunga" value="">
            <input type="hidden" name="jenis_bunga" id="modalJenisBunga" value="flat">
            <input type="hidden" name="credit_package_id" id="modalPackageId" value="">

            <!-- Parameter Preview Box -->
            <div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:14px;margin-bottom:18px;">
                <div style="font-weight:700;font-size:14px;color:var(--secondary);" id="modalSummaryVehicle"><?= e($vehicle_name) ?></div>
                <div style="font-size:12px;color:var(--text-muted);margin-top:4px;" id="modalSummaryDetails">
                    <!-- Populated dynamically via JS -->
                </div>
            </div>

            <!-- Sales Selector Dropdown -->
            <div class="form-group" style="margin-bottom:16px;">
                <label class="form-label" for="selectSalesConsultant" style="font-weight:700;display:block;margin-bottom:6px;">Pilih Sales Konsultan</label>
                <select name="sales_id" id="selectSalesConsultant" class="form-control form-select" required>
                    <option value="auto">Biarkan GarasiGo yang menentukan (Rekomendasi Otomatis)</option>
                    <?php foreach ($activeSales as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= !empty($s['is_prior']) ? 'selected' : '' ?>>
                            <?= e($s['name']) ?> (<?= $s['active_count'] ?> thread aktif) <?= !empty($s['is_prior']) ? '★ Sales Terakhir Anda' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <small class="form-helper" style="display:block;color:var(--text-muted);font-size:12px;margin-top:4px;">Anda dapat memilih konsultan sales tertentu atau sistem akan menugaskan sales terbaik secara otomatis.</small>
            </div>

            <!-- Notes -->
            <div class="form-group" style="margin-bottom:20px;">
                <label class="form-label" for="notesToSales" style="font-weight:700;display:block;margin-bottom:6px;">Catatan / Pertanyaan Tambahan (Opsional)</label>
                <textarea name="catatan" id="notesToSales" class="form-control" rows="3" maxlength="1000" placeholder="Contoh: Apakah ada diskon DP tambahan? Atau opsi asuransi kombinasi untuk unit ini?"></textarea>
                <div style="font-size:11px;color:var(--text-muted);text-align:right;margin-top:4px;">Maksimum 1000 karakter</div>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" class="btn btn-secondary" id="btnCancelSendSalesModal" onclick="closeSendSalesModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="font-weight:700;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                    <span>Kirimkan ke Sales</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function formatRupiah(number) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(number);
}

document.addEventListener('DOMContentLoaded', function() {
    const selectVehicle = document.getElementById('selectVehicle');
    const selectedCarBanner = document.getElementById('selectedCarBanner');
    const carThumbContainer = document.getElementById('carThumbContainer');
    const carBrandText = document.getElementById('carBrandText');
    const carTitleText = document.getElementById('carTitleText');
    const carYearBadge = document.getElementById('carYearBadge');
    const carCondBadge = document.getElementById('carCondBadge');
    const carPriceText = document.getElementById('carPriceText');
    const carDetailLink = document.getElementById('carDetailLink');

    const rightCarBrand = document.getElementById('rightCarBrand');
    const rightCarName = document.getElementById('rightCarName');
    const rightCarBadge = document.getElementById('rightCarBadge');
    const btnAjukanKredit = document.getElementById('btnAjukanKredit');

    const elHarga = document.getElementById('harga');
    const elDp = document.getElementById('dp');
    const elPaket = document.getElementById('paket');
    const elTenor = document.getElementById('tenor');
    const elBunga = document.getElementById('bunga');
    const btnCalculate = document.getElementById('btnCalculate');
    const dpPercentLabel = document.getElementById('dpPercentLabel');
    const dpPills = document.querySelectorAll('.btn-dp-pill');

    const groupManualScheme = document.getElementById('groupManualScheme');
    const btnManualFlat = document.getElementById('btnManualFlat');
    const btnManualAnuitas = document.getElementById('btnManualAnuitas');
    const btnManualSliding = document.getElementById('btnManualSliding');
    const schemeExplainerText = document.getElementById('schemeExplainerText');

    const resSkemaBunga = document.getElementById('resSkemaBunga');
    const resRateAnnual = document.getElementById('resRateAnnual');
    const resRateAnnualNote = document.getElementById('resRateAnnualNote');
    const resRateMonthly = document.getElementById('resRateMonthly');
    const resTenorYears = document.getElementById('resTenorYears');
    const rowCicilanRange = document.getElementById('rowCicilanRange');
    const resCicilanRangeText = document.getElementById('resCicilanRangeText');

    const resCompositionPercent = document.getElementById('resCompositionPercent');
    const barPokok = document.getElementById('barPokok');
    const barBunga = document.getElementById('barBunga');
    const resPctPokokText = document.getElementById('resPctPokokText');
    const resPctBungaText = document.getElementById('resPctBungaText');

    const cmpFlatCicilan = document.getElementById('cmpFlatCicilan');
    const cmpFlatBunga = document.getElementById('cmpFlatBunga');
    const cmpFlatTotal = document.getElementById('cmpFlatTotal');
    const cmpFlatRateAnnual = document.getElementById('cmpFlatRateAnnual');
    const cmpFlatRateMonthly = document.getElementById('cmpFlatRateMonthly');

    const cmpAnuitasCicilan = document.getElementById('cmpAnuitasCicilan');
    const cmpAnuitasBunga = document.getElementById('cmpAnuitasBunga');
    const cmpAnuitasTotal = document.getElementById('cmpAnuitasTotal');
    const cmpAnuitasRateAnnual = document.getElementById('cmpAnuitasRateAnnual');
    const cmpAnuitasRateMonthly = document.getElementById('cmpAnuitasRateMonthly');

    const cmpSlidingCicilan = document.getElementById('cmpSlidingCicilan');
    const cmpSlidingBunga = document.getElementById('cmpSlidingBunga');
    const cmpSlidingTotal = document.getElementById('cmpSlidingTotal');
    const cmpSlidingRateAnnual = document.getElementById('cmpSlidingRateAnnual');
    const cmpSlidingRateMonthly = document.getElementById('cmpSlidingRateMonthly');

    const cmpTagFlat = document.getElementById('cmpTagFlat');
    const cmpTagAnuitas = document.getElementById('cmpTagAnuitas');
    const cmpTagSliding = document.getElementById('cmpTagSliding');
    const cmpTenorBadge = document.getElementById('cmpTenorBadge');
    const cmpSavingsText = document.getElementById('cmpSavingsText');

    const amortizationSection = document.getElementById('amortizationSection');
    const amortizationTitle = document.getElementById('amortizationTitle');
    const amortizationDesc = document.getElementById('amortizationDesc');
    const amortizationRows = document.getElementById('amortizationRows');
    const amortizationTenorBadge = document.getElementById('amortizationTenorBadge');
    const btnToggleAmortization = document.getElementById('btnToggleAmortization');
    const toggleAmortizationLabel = document.getElementById('toggleAmortizationLabel');
    const amortizationContent = document.getElementById('amortizationContent');

    let currentScheme = 'flat';
    let selectedVehicleCurrentId = <?= $selectedVehicleId > 0 ? $selectedVehicleId : 'null' ?>;

    function setScheme(scheme) {
        currentScheme = scheme;
        if (schemeExplainerText) {
            if (scheme === 'anuitas') {
                schemeExplainerText.innerHTML = '<strong>Efektif (Anuitas):</strong> Suku bunga dihitung dari sisa saldo pokok pinjaman. Cicilan bulanan <em>tetap</em>; porsi bunga mengecil dan porsi pokok membesar setiap bulan.';
            } else if (scheme === 'sliding') {
                schemeExplainerText.innerHTML = '<strong>Efektif Menurun (Sliding):</strong> Angsuran pokok <em>tetap</em> setiap bulan (plafon / tenor), bunga dihitung dari sisa pokok. Cicilan bulanan <em>menurun</em> setiap bulan karena beban bunga mengecil.';
            } else {
                schemeExplainerText.innerHTML = '<strong>Flat:</strong> Bunga dihitung merata dari pokok pinjaman awal. Cicilan dan porsi bunga selalu bernilai <em>sama</em> setiap bulannya.';
            }
        }

        [btnManualFlat, btnManualAnuitas, btnManualSliding].forEach(b => {
            if (b) {
                b.style.background = 'transparent';
                b.style.color = 'var(--secondary)';
                const r = b.querySelector('input');
                if (r) r.checked = false;
            }
        });

        let targetBtn = btnManualFlat;
        if (scheme === 'anuitas') targetBtn = btnManualAnuitas;
        else if (scheme === 'sliding') targetBtn = btnManualSliding;

        if (targetBtn) {
            targetBtn.style.background = 'var(--primary)';
            targetBtn.style.color = 'var(--white)';
            const r = targetBtn.querySelector('input');
            if (r) r.checked = true;
        }
    }

    if (btnManualFlat) {
        btnManualFlat.addEventListener('click', function() {
            setScheme('flat');
            calculate();
        });
    }

    if (btnManualAnuitas) {
        btnManualAnuitas.addEventListener('click', function() {
            setScheme('anuitas');
            calculate();
        });
    }

    if (btnManualSliding) {
        btnManualSliding.addEventListener('click', function() {
            setScheme('sliding');
            calculate();
        });
    }

    // Toggle amortization collapsible
    if (btnToggleAmortization && amortizationContent) {
        btnToggleAmortization.addEventListener('click', function() {
            const isHidden = amortizationContent.style.display === 'none';
            amortizationContent.style.display = isHidden ? 'block' : 'none';
            if (toggleAmortizationLabel) {
                toggleAmortizationLabel.textContent = isHidden ? 'Tutup Rincian ▲' : 'Buka Rincian ▼';
            }
        });
    }

    function updateDpPercentBadge(dp, harga) {
        if (harga > 0 && dp > 0) {
            const pct = Math.round((dp / harga) * 100);
            if (dpPercentLabel) dpPercentLabel.textContent = pct + '% OTR';
        }
    }

    function calculate() {
        const harga = parseFloat(elHarga.value) || 0;
        const dp = parseFloat(elDp.value) || 0;
        const tenor = parseInt(elTenor.value) || 0;
        const bunga = parseFloat(elBunga.value) || 0;

        updateDpPercentBadge(dp, harga);

        if (harga <= 0) return;
        if (dp < 0 || dp >= harga) return;
        if (tenor <= 0) return;
        if (bunga < 0) return;

        const pokokPinjaman = harga - dp;
        const bungaBulanan = (bunga / 100) / 12;
        const tahunNum = (tenor / 12);
        const tahunText = (tahunNum % 1 === 0 ? tahunNum : tahunNum.toFixed(1)) + ' Tahun';
        const rateAnnualText = (bunga % 1 === 0 ? bunga.toFixed(0) : bunga.toFixed(2)).replace('.', ',') + '%';
        const rateMonthlyText = (bunga / 12).toFixed(4).replace('.', ',') + '%';

        // 1. Skema Flat
        const flatTotalBunga = pokokPinjaman * (bunga / 100) * (tenor / 12);
        const flatTotalBayar = pokokPinjaman + flatTotalBunga;
        const flatCicilan = flatTotalBayar / tenor;
        const flatPctBunga = flatTotalBayar > 0 ? ((flatTotalBunga / flatTotalBayar) * 100) : 0;
        const flatPctPokok = 100 - flatPctBunga;

        // 2. Skema Efektif (Anuitas)
        let anuitasCicilan = 0;
        let anuitasTotalBayar = 0;
        let anuitasTotalBunga = 0;

        if (bunga === 0) {
            anuitasCicilan = pokokPinjaman / tenor;
            anuitasTotalBayar = pokokPinjaman;
            anuitasTotalBunga = 0;
        } else {
            const factor = Math.pow(1 + bungaBulanan, tenor);
            anuitasCicilan = pokokPinjaman * bungaBulanan * factor / (factor - 1);
            anuitasTotalBayar = anuitasCicilan * tenor;
            anuitasTotalBunga = Math.max(0, anuitasTotalBayar - pokokPinjaman);
        }
        const anuitasPctBunga = anuitasTotalBayar > 0 ? ((anuitasTotalBunga / anuitasTotalBayar) * 100) : 0;
        const anuitasPctPokok = 100 - anuitasPctBunga;

        // 3. Skema Efektif Menurun (Sliding)
        const slidingAngsuranPokok = pokokPinjaman / tenor;
        let slidingTotalBunga = 0;
        let slidingCurrentBalance = pokokPinjaman;
        let slidingFirstCicilan = 0;
        let slidingLastCicilan = 0;
        for (let t = 1; t <= tenor; t++) {
            const bunga_t = bunga > 0 ? (slidingCurrentBalance * bungaBulanan) : 0;
            const cicilan_t = slidingAngsuranPokok + bunga_t;
            if (t === 1) slidingFirstCicilan = cicilan_t;
            if (t === tenor) slidingLastCicilan = cicilan_t;
            slidingTotalBunga += bunga_t;
            slidingCurrentBalance -= slidingAngsuranPokok;
        }
        const slidingTotalBayar = pokokPinjaman + slidingTotalBunga;
        const slidingPctBunga = slidingTotalBayar > 0 ? ((slidingTotalBunga / slidingTotalBayar) * 100) : 0;
        const slidingPctPokok = 100 - slidingPctBunga;

        // Active scheme selection
        let activeTotalBunga = flatTotalBunga;
        let activeTotalBayar = flatTotalBayar;
        let activePctPokok = flatPctPokok;
        let activePctBunga = flatPctBunga;

        if (currentScheme === 'sliding') {
            activeTotalBunga = slidingTotalBunga;
            activeTotalBayar = slidingTotalBayar;
            activePctPokok = slidingPctPokok;
            activePctBunga = slidingPctBunga;

            document.getElementById('resCicilan').textContent = formatRupiah(slidingFirstCicilan) + ' s/d ' + formatRupiah(slidingLastCicilan);
            document.getElementById('resSubTenor').textContent = 'Cicilan Menurun Tiap Bulan · Tenor ' + tenor + ' Bulan (' + tahunText + ')';

            if (rowCicilanRange && resCicilanRangeText) {
                rowCicilanRange.style.display = 'flex';
                resCicilanRangeText.textContent = formatRupiah(slidingFirstCicilan) + ' (bulan 1) turun hingga ' + formatRupiah(slidingLastCicilan) + ' (bulan ' + tenor + ')';
            }

            if (resRateAnnualNote) {
                resRateAnnualNote.textContent = '(dihitung ulang dari sisa pokok tiap tahun, bukan ' + rateAnnualText + ' untuk total ' + tenor + ' bulan)';
            }
            if (resSkemaBunga) {
                resSkemaBunga.textContent = 'Efektif Menurun (Sliding)';
            }
        } else if (currentScheme === 'anuitas') {
            activeTotalBunga = anuitasTotalBunga;
            activeTotalBayar = anuitasTotalBayar;
            activePctPokok = anuitasPctPokok;
            activePctBunga = anuitasPctBunga;

            document.getElementById('resCicilan').textContent = formatRupiah(anuitasCicilan);
            document.getElementById('resSubTenor').textContent = 'per bulan (Tenor ' + tenor + ' Bulan (' + tahunText + ') · Bunga Efektif/Anuitas)';

            if (rowCicilanRange) rowCicilanRange.style.display = 'none';

            if (resRateAnnualNote) {
                resRateAnnualNote.textContent = '(dihitung ulang dari sisa pokok tiap tahun, bukan ' + rateAnnualText + ' untuk total ' + tenor + ' bulan)';
            }
            if (resSkemaBunga) {
                resSkemaBunga.textContent = 'Efektif (Anuitas)';
            }
        } else {
            // Flat
            activeTotalBunga = flatTotalBunga;
            activeTotalBayar = flatTotalBayar;
            activePctPokok = flatPctPokok;
            activePctBunga = flatPctBunga;

            document.getElementById('resCicilan').textContent = formatRupiah(flatCicilan);
            document.getElementById('resSubTenor').textContent = 'per bulan (Tenor ' + tenor + ' Bulan (' + tahunText + ') · Bunga Flat)';

            if (rowCicilanRange) rowCicilanRange.style.display = 'none';

            if (resRateAnnualNote) {
                resRateAnnualNote.textContent = '(bunga flat per tahun dihitung tetap dari pokok pinjaman awal)';
            }
            if (resSkemaBunga) {
                resSkemaBunga.textContent = 'Flat (Bunga Tetap)';
            }
        }

        // Populate right card elements
        document.getElementById('resHarga').textContent = formatRupiah(harga);
        document.getElementById('resDP').textContent = formatRupiah(dp);
        document.getElementById('resPokok').textContent = formatRupiah(pokokPinjaman);
        document.getElementById('resTotalBunga').textContent = formatRupiah(activeTotalBunga);
        document.getElementById('resTotalBayar').textContent = formatRupiah(activeTotalBayar);

        // Unambiguous Rate & Tenor 3 Lines
        if (resRateAnnual) resRateAnnual.textContent = rateAnnualText;
        if (resRateMonthly) resRateMonthly.textContent = rateMonthlyText;
        if (resTenorYears) resTenorYears.textContent = tenor + ' Bulan (' + tahunText + ')';

        // Update Proportional Percentage Bar (Pure CSS)
        if (resCompositionPercent) {
            resCompositionPercent.textContent = 'Pokok ' + Math.round(activePctPokok) + '% · Bunga ' + Math.round(activePctBunga) + '%';
        }
        if (barPokok) barPokok.style.width = activePctPokok.toFixed(1) + '%';
        if (barBunga) barBunga.style.width = activePctBunga.toFixed(1) + '%';
        if (resPctPokokText) resPctPokokText.textContent = Math.round(activePctPokok) + '%';
        if (resPctBungaText) resPctBungaText.textContent = Math.round(activePctBunga) + '%';

        // Update 3-Way Comparison Matrix
        if (cmpTenorBadge) cmpTenorBadge.textContent = tenor + ' Bulan (' + tahunText + ')';

        // Box Flat
        if (cmpFlatRateAnnual) cmpFlatRateAnnual.textContent = rateAnnualText + '/thn';
        if (cmpFlatRateMonthly) cmpFlatRateMonthly.textContent = rateMonthlyText + '/bln';
        if (cmpFlatCicilan) cmpFlatCicilan.textContent = formatRupiah(flatCicilan);
        if (cmpFlatBunga) cmpFlatBunga.textContent = formatRupiah(flatTotalBunga) + ' (' + Math.round(flatPctBunga) + '%)';
        if (cmpFlatTotal) cmpFlatTotal.textContent = formatRupiah(flatTotalBayar);

        // Box Anuitas
        if (cmpAnuitasRateAnnual) cmpAnuitasRateAnnual.textContent = rateAnnualText + '/thn (efektif)';
        if (cmpAnuitasRateMonthly) cmpAnuitasRateMonthly.textContent = rateMonthlyText + '/bln';
        if (cmpAnuitasCicilan) cmpAnuitasCicilan.textContent = formatRupiah(anuitasCicilan);
        if (cmpAnuitasBunga) cmpAnuitasBunga.textContent = formatRupiah(anuitasTotalBunga) + ' (' + Math.round(anuitasPctBunga) + '%)';
        if (cmpAnuitasTotal) cmpAnuitasTotal.textContent = formatRupiah(anuitasTotalBayar);

        // Box Sliding
        if (cmpSlidingRateAnnual) cmpSlidingRateAnnual.textContent = rateAnnualText + '/thn (efektif)';
        if (cmpSlidingRateMonthly) cmpSlidingRateMonthly.textContent = rateMonthlyText + '/bln';
        if (cmpSlidingCicilan) cmpSlidingCicilan.textContent = formatRupiah(slidingFirstCicilan) + ' s/d ' + formatRupiah(slidingLastCicilan);
        if (cmpSlidingBunga) cmpSlidingBunga.textContent = formatRupiah(slidingTotalBunga) + ' (' + Math.round(slidingPctBunga) + '%)';
        if (cmpSlidingTotal) cmpSlidingTotal.textContent = formatRupiah(slidingTotalBayar);

        // Tags
        if (cmpTagFlat && cmpTagAnuitas && cmpTagSliding) {
            cmpTagFlat.className = 'badge badge-sm ' + (currentScheme === 'flat' ? 'badge-primary' : 'badge-secondary');
            cmpTagFlat.textContent = currentScheme === 'flat' ? 'Aktif' : 'Pilihan';

            cmpTagAnuitas.className = 'badge badge-sm ' + (currentScheme === 'anuitas' ? 'badge-primary' : 'badge-secondary');
            cmpTagAnuitas.textContent = currentScheme === 'anuitas' ? 'Aktif' : 'Pilihan';

            cmpTagSliding.className = 'badge badge-sm ' + (currentScheme === 'sliding' ? 'badge-primary' : 'badge-secondary');
            cmpTagSliding.textContent = currentScheme === 'sliding' ? 'Aktif' : 'Pilihan';
        }

        if (cmpSavingsText) {
            const diffAnuitas = flatTotalBayar - anuitasTotalBayar;
            const diffSliding = flatTotalBayar - slidingTotalBayar;
            cmpSavingsText.innerHTML = '💡 <strong>Efisiensi Suku Bunga Efektif vs Flat:</strong><br>' +
                '• Skema Anuitas: Lebih hemat <strong>' + formatRupiah(diffAnuitas) + '</strong> beban bunga.<br>' +
                '• Skema Efektif Menurun: Lebih hemat <strong>' + formatRupiah(diffSliding) + '</strong> beban bunga.';
        }

        // Update CTA link with selected scheme and package
        if (btnAjukanKredit) {
            const selectedPkgOpt = elPaket.options[elPaket.selectedIndex];
            let pkgParam = '';
            if (selectedPkgOpt && selectedPkgOpt.value && selectedPkgOpt.value !== 'custom') {
                pkgParam = '&credit_package_id=' + selectedPkgOpt.value;
            }
            if (selectedVehicleCurrentId) {
                btnAjukanKredit.href = '/user/purchase-create.php?vehicle_id=' + selectedVehicleCurrentId + pkgParam + '&jenis_bunga=' + currentScheme + '&dp=' + Math.round(dp) + '&tenor=' + tenor;
            } else {
                btnAjukanKredit.href = '/vehicles.php';
            }
        }

        // Amortization schedule handling (Anuitas & Sliding)
        if (amortizationSection) {
            if (currentScheme === 'sliding') {
                amortizationSection.style.display = 'block';
                if (amortizationTitle) amortizationTitle.textContent = 'Tabel Amortisasi Angsuran Efektif Menurun (Sliding)';
                if (amortizationDesc) amortizationDesc.textContent = 'Porsi pokok tetap sama setiap bulan (' + formatRupiah(slidingAngsuranPokok) + '), porsi bunga dan cicilan bulanan menurun seiring berkurangnya sisa saldo pokok pinjaman.';
                if (amortizationTenorBadge) amortizationTenorBadge.textContent = 'Tenor ' + tenor + ' Bulan (' + tahunText + ')';

                let currentBalance = pokokPinjaman;
                let rowsHtml = '';

                for (let m = 1; m <= tenor; m++) {
                    const begBalance = currentBalance;
                    const intPortion = bunga > 0 ? (begBalance * bungaBulanan) : 0;
                    const princPortion = slidingAngsuranPokok;
                    const installment = princPortion + intPortion;
                    const endBalance = m === tenor ? 0 : (begBalance - princPortion);
                    currentBalance = endBalance;
                    const pctRowInt = installment > 0 ? ((intPortion / installment) * 100).toFixed(1) : '0.0';

                    rowsHtml += '<tr>' +
                        '<td style="text-align:center;font-weight:700;">' + m + '</td>' +
                        '<td>' + formatRupiah(begBalance) + '</td>' +
                        '<td style="color:var(--danger);font-weight:600;">' + 
                            formatRupiah(intPortion) + 
                            ' <span style="font-size:11px;color:var(--text-muted);font-weight:600;">(' + pctRowInt + '%)</span>' +
                        '</td>' +
                        '<td style="color:var(--primary);font-weight:600;">' + formatRupiah(princPortion) + '</td>' +
                        '<td style="font-weight:700;">' + formatRupiah(installment) + '</td>' +
                        '<td>' + formatRupiah(Math.max(0, endBalance)) + '</td>' +
                        '</tr>';
                }

                if (amortizationRows) amortizationRows.innerHTML = rowsHtml;
            } else if (currentScheme === 'anuitas') {
                amortizationSection.style.display = 'block';
                if (amortizationTitle) amortizationTitle.textContent = 'Tabel Amortisasi Angsuran Efektif (Anuitas)';
                if (amortizationDesc) amortizationDesc.textContent = 'Porsi pokok membesar dan porsi bunga mengecil, dengan total cicilan bulanan tetap sama (' + formatRupiah(anuitasCicilan) + ') setiap bulan.';
                if (amortizationTenorBadge) amortizationTenorBadge.textContent = 'Tenor ' + tenor + ' Bulan (' + tahunText + ')';

                let currentBalance = pokokPinjaman;
                let rowsHtml = '';

                for (let m = 1; m <= tenor; m++) {
                    const begBalance = currentBalance;
                    const intPortion = bunga > 0 ? (begBalance * bungaBulanan) : 0;
                    let princPortion = anuitasCicilan - intPortion;
                    let installment = anuitasCicilan;
                    let endBalance = begBalance - princPortion;

                    if (m === tenor || princPortion > begBalance) {
                        princPortion = begBalance;
                        installment = princPortion + intPortion;
                        endBalance = 0;
                    }

                    currentBalance = endBalance;
                    const pctRowInt = installment > 0 ? ((intPortion / installment) * 100).toFixed(1) : '0.0';

                    rowsHtml += '<tr>' +
                        '<td style="text-align:center;font-weight:700;">' + m + '</td>' +
                        '<td>' + formatRupiah(begBalance) + '</td>' +
                        '<td style="color:var(--danger);font-weight:600;">' + 
                            formatRupiah(intPortion) + 
                            ' <span style="font-size:11px;color:var(--text-muted);font-weight:600;">(' + pctRowInt + '%)</span>' +
                        '</td>' +
                        '<td style="color:var(--primary);font-weight:600;">' + formatRupiah(princPortion) + '</td>' +
                        '<td style="font-weight:700;">' + formatRupiah(installment) + '</td>' +
                        '<td>' + formatRupiah(Math.max(0, endBalance)) + '</td>' +
                        '</tr>';
                }

                if (amortizationRows) amortizationRows.innerHTML = rowsHtml;
            } else {
                amortizationSection.style.display = 'none';
            }
        }
    }

    // Vehicle dropdown change handler
    if (selectVehicle) {
        selectVehicle.addEventListener('change', function() {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.value && opt.value !== 'custom') {
                const price = parseFloat(opt.getAttribute('data-price')) || 0;
                const name = opt.getAttribute('data-name') || '';
                const brand = opt.getAttribute('data-brand') || '';
                const year = opt.getAttribute('data-year') || '';
                const cond = opt.getAttribute('data-cond') || '';
                const img = opt.getAttribute('data-img') || '';
                const id = opt.value;
                selectedVehicleCurrentId = id;

                // Update input harga
                elHarga.value = price;

                // Update banner preview
                if (selectedCarBanner) selectedCarBanner.style.display = 'flex';
                if (carBrandText) carBrandText.textContent = brand;
                if (carTitleText) carTitleText.textContent = name;
                if (carYearBadge) carYearBadge.textContent = 'Tahun ' + year;
                if (carPriceText) carPriceText.textContent = formatRupiah(price);
                if (carDetailLink) {
                    carDetailLink.href = '/vehicle-detail.php?id=' + id;
                    carDetailLink.style.display = 'block';
                }

                if (carCondBadge) {
                    carCondBadge.textContent = cond === 'baru' ? 'Baru OTR' : 'Bekas Lulus Inspeksi';
                    carCondBadge.className = 'badge badge-sm ' + (cond === 'baru' ? 'badge-primary' : 'badge-warning');
                }

                if (carThumbContainer) {
                    if (img) {
                        carThumbContainer.innerHTML = '<img src="/uploads/vehicles/' + img + '" alt="' + name + '" style="width:100%;height:100%;object-fit:cover;">';
                    } else {
                        carThumbContainer.innerHTML = '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="var(--primary)" stroke-width="1.8"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>';
                    }
                }

                // Update right card quotation snippet
                if (rightCarBrand) rightCarBrand.textContent = brand;
                if (rightCarName) rightCarName.textContent = name;
                if (rightCarBadge) rightCarBadge.textContent = year + ' · ' + (cond === 'baru' ? 'Baru' : 'Bekas');

                // Recalculate DP (default 20%)
                const activePill = document.querySelector('.btn-dp-pill.active');
                const pct = activePill ? (parseFloat(activePill.getAttribute('data-pct')) / 100) : 0.2;
                elDp.value = Math.round(price * pct);

                calculate();
            } else if (opt && opt.value === 'custom') {
                selectedVehicleCurrentId = null;
                if (selectedCarBanner) selectedCarBanner.style.display = 'none';
                if (rightCarBrand) rightCarBrand.textContent = 'Kustomisasi';
                if (rightCarName) rightCarName.textContent = 'Simulasi Mandiri';
                if (rightCarBadge) rightCarBadge.textContent = 'OTR Manual';
                if (btnAjukanKredit) btnAjukanKredit.href = '/vehicles.php';
                elHarga.focus();
            }
        });
    }

    // Quick DP percentage pills
    dpPills.forEach(pill => {
        pill.addEventListener('click', function() {
            dpPills.forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            const pct = parseFloat(this.getAttribute('data-pct')) / 100;
            const harga = parseFloat(elHarga.value) || 0;
            if (harga > 0) {
                elDp.value = Math.round(harga * pct);
                calculate();
            }
        });
    });

    // Leasing package select handler
    if (elPaket) {
        elPaket.addEventListener('change', function() {
            const selected = this.options[this.selectedIndex];
            if (selected.value === 'custom') {
                if (groupManualScheme) groupManualScheme.style.display = 'block';
                const checked = document.querySelector('input[name="manual_jenis_bunga"]:checked');
                setScheme(checked ? checked.value : 'flat');
                calculate();
            } else if (selected.value) {
                if (groupManualScheme) groupManualScheme.style.display = 'none';
                elTenor.value = selected.getAttribute('data-tenor');
                elBunga.value = selected.getAttribute('data-rate');
                const scheme = selected.getAttribute('data-scheme') || 'flat';
                setScheme(scheme);
                calculate();
            }
        });
    }

    [elHarga, elDp, elTenor, elBunga].forEach(el => {
        if (el) el.addEventListener('input', calculate);
    });

    if (btnCalculate) {
        btnCalculate.addEventListener('click', calculate);
    }

    // Initial calculation
    if (elHarga.value) {
        if (!elDp.value) elDp.value = Math.round(elHarga.value * 0.2); // Default 20% DP
        if (elPaket && elPaket.selectedIndex > 0) {
            const ev = new Event('change');
            elPaket.dispatchEvent(ev);
        } else {
            calculate();
        }
    }

    // Attach event listeners to modal buttons if available
    const btnOpenSendSalesModal = document.getElementById('btnOpenSendSalesModal');
    if (btnOpenSendSalesModal) {
        btnOpenSendSalesModal.addEventListener('click', openSendSalesModal);
    }
});

// Global functions for Send Sales Modal
function openSendSalesModal() {
    const modal = document.getElementById('modalSendSales');
    if (!modal) return;

    try {
        const elDp = document.getElementById('dp');
        const elTenor = document.getElementById('tenor');
        const elBunga = document.getElementById('bunga');
        const elPaket = document.getElementById('paket');
        const selectVehicle = document.getElementById('selectVehicle');

        const vId = (typeof selectedVehicleCurrentId !== 'undefined' && selectedVehicleCurrentId) || (selectVehicle ? selectVehicle.value : '');
        let vName = 'Unit Pilihan';
        if (selectVehicle && selectVehicle.selectedIndex >= 0) {
            const opt = selectVehicle.options[selectVehicle.selectedIndex];
            if (opt && opt.value) vName = opt.getAttribute('data-name') ? (opt.getAttribute('data-brand') + ' ' + opt.getAttribute('data-name')) : opt.text;
        }

        const dpVal = elDp ? (parseFloat(elDp.value) || 0) : 0;
        const tenorVal = elTenor ? (parseInt(elTenor.value) || 0) : 0;
        const bungaVal = elBunga ? (parseFloat(elBunga.value) || 0) : 0;
        const packageVal = elPaket ? elPaket.value : '';
        const scheme = (typeof currentScheme !== 'undefined') ? currentScheme : 'flat';

        const mVehicle = document.getElementById('modalVehicleId');
        if (mVehicle) mVehicle.value = vId;
        const mDp = document.getElementById('modalDp');
        if (mDp) mDp.value = dpVal;
        const mTenor = document.getElementById('modalTenor');
        if (mTenor) mTenor.value = tenorVal;
        const mBunga = document.getElementById('modalBunga');
        if (mBunga) mBunga.value = bungaVal;
        const mScheme = document.getElementById('modalJenisBunga');
        if (mScheme) mScheme.value = scheme;
        const mPkg = document.getElementById('modalPackageId');
        if (mPkg) mPkg.value = (packageVal && packageVal !== 'custom') ? packageVal : '';

        const schemeLabel = (scheme === 'sliding') ? 'Efektif Menurun (Sliding)' : ((scheme === 'anuitas') ? 'Efektif (Anuitas)' : 'Flat');
        const summaryVehicleEl = document.getElementById('modalSummaryVehicle');
        if (summaryVehicleEl) summaryVehicleEl.textContent = vName;

        const summaryDetailsEl = document.getElementById('modalSummaryDetails');
        if (summaryDetailsEl) {
            summaryDetailsEl.innerHTML = 
                '<strong>DP:</strong> ' + (typeof formatRupiah === 'function' ? formatRupiah(dpVal) : 'Rp ' + dpVal.toLocaleString('id-ID')) + ' &bull; ' +
                '<strong>Tenor:</strong> ' + tenorVal + ' Bulan &bull; ' +
                '<strong>Bunga:</strong> ' + bungaVal + '% / thn &bull; ' +
                '<strong>Skema:</strong> ' + schemeLabel;
        }
    } catch (err) {
        console.error('Error preparing modal:', err);
    }

    modal.style.display = 'flex';
    modal.classList.add('show', 'active');
}

function closeSendSalesModal() {
    const modal = document.getElementById('modalSendSales');
    if (modal) {
        modal.style.display = 'none';
        modal.classList.remove('show', 'active');
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
