<?php
require_once __DIR__ . '/../bootstrap.php';

$pageTitle = 'Bandingkan Kendaraan';
$metaDescription = 'Komparasi mobil multi-merek berdampingan di GarasiGo. Analisis perbandingan harga, mesin, transmisi, dan spesifikasi secara objektif.';

// Parse IDs from query string
$ids = isset($_GET['ids']) ? explode(',', $_GET['ids']) : [];
$ids = array_filter(array_map('intval', $ids));

// Support adding via ?add=ID
if (isset($_GET['add'])) {
    $addId = (int)$_GET['add'];
    if ($addId > 0 && !in_array($addId, $ids) && count($ids) < 4) {
        $ids[] = $addId;
    }
}

// Limit to max 4 vehicles
$ids = array_slice(array_unique($ids), 0, 4);

$vehicles = [];
if (!empty($ids)) {
    $placeholders = str_repeat('?,', count($ids) - 1) . '?';
    $stmt = db()->prepare("
        SELECT v.*, b.name as brand_name, b.slug as brand_slug 
        FROM vehicles v 
        LEFT JOIN brands b ON v.brand_id = b.id 
        WHERE v.id IN ($placeholders)
    ");
    $stmt->execute($ids);
    $fetchedVehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Maintain exact requested order
    foreach ($ids as $id) {
        foreach ($fetchedVehicles as $fv) {
            if ($fv['id'] == $id) {
                $vehicles[] = $fv;
                break;
            }
        }
    }
}

// Fetch all available vehicles for the Quick-Add Modal
$allAvailableVehicles = db()->query("
    SELECT v.id, v.name, v.model, v.type, v.condition, v.price, v.year, v.image, b.name as brand_name 
    FROM vehicles v 
    JOIN brands b ON v.brand_id = b.id 
    WHERE v.status = 'tersedia' 
    ORDER BY b.name ASC, v.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Popular presets for empty state
$presetPairs = [];
if (count($allAvailableVehicles) >= 2) {
    $presetPairs[] = [
        'title' => $allAvailableVehicles[0]['name'] . ' vs ' . $allAvailableVehicles[1]['name'],
        'ids' => $allAvailableVehicles[0]['id'] . ',' . $allAvailableVehicles[1]['id'],
        'v1' => $allAvailableVehicles[0],
        'v2' => $allAvailableVehicles[1]
    ];
}
if (count($allAvailableVehicles) >= 4) {
    $presetPairs[] = [
        'title' => $allAvailableVehicles[2]['name'] . ' vs ' . $allAvailableVehicles[3]['name'],
        'ids' => $allAvailableVehicles[2]['id'] . ',' . $allAvailableVehicles[3]['id'],
        'v1' => $allAvailableVehicles[2],
        'v2' => $allAvailableVehicles[3]
    ];
}

// Helper to check if values in a spec row differ across vehicles
function valuesDiffer($vehicles, $key) {
    if (count($vehicles) <= 1) return false;
    $first = trim(strtolower((string)($vehicles[0][$key] ?? '')));
    for ($i = 1; $i < count($vehicles); $i++) {
        $curr = trim(strtolower((string)($vehicles[$i][$key] ?? '')));
        if ($curr !== $first) return true;
    }
    return false;
}

require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<div class="container py-section">
    <!-- Breadcrumb -->
    <nav style="font-size:13px;color:var(--text-muted);margin-bottom:16px;display:flex;align-items:center;gap:6px;">
        <a href="/" style="color:var(--text-muted);text-decoration:none;">Beranda</a>
        <span>/</span>
        <a href="/vehicles.php" style="color:var(--text-muted);text-decoration:none;">Katalog</a>
        <span>/</span>
        <span style="color:var(--primary);font-weight:600;">Komparasi Mobil</span>
    </nav>

    <!-- Header Hero Bar -->
    <div class="compare-hero-box">
        <div class="compare-header-bar">
            <div class="compare-header-left">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge badge-primary" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>
                        <span>Komparasi Cerdas Multi-Merek</span>
                    </span>
                    <span class="text-muted" style="font-size:13px;">Hingga 4 Kendaraan Berdampingan</span>
                </div>
                <h1 class="compare-header-title">Bandingkan Spesifikasi Mobil</h1>
                <p class="compare-header-desc">
                    Analisis perbandingan harga OTR, performa mesin, efisiensi bahan bakar, dan fitur secara berdampingan untuk menentukan pilihan terbaik.
                </p>
            </div>

            <div class="compare-toolbar">
                <span class="compare-badge-counter">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                    <span><?= count($vehicles) ?> / 4 Mobil Terpilih</span>
                </span>

                <?php if (count($vehicles) < 4): ?>
                    <button type="button" onclick="openQuickModal()" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        <span>Tambah Mobil</span>
                    </button>
                <?php endif; ?>

                <?php if (!empty($vehicles)): ?>
                    <button type="button" id="toggleDiffBtn" onclick="toggleDiffHighlight()" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:6px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        <span id="diffBtnText">Sorot Perbedaan</span>
                    </button>

                    <button type="button" onclick="clearCompare()" class="btn btn-outline-danger btn-sm" style="border:1px solid var(--border);color:var(--danger);background:transparent;">
                        Hapus Semua
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (empty($vehicles)): ?>
        <!-- ==================== EMPTY STATE ==================== -->
        <div class="compare-empty-wrapper">
            <div class="compare-empty-graphic">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/>
                </svg>
            </div>
            <h2 style="font-size:24px;font-weight:800;color:var(--secondary);margin-bottom:8px;">Belum Ada Mobil untuk Dibandingkan</h2>
            <p class="text-muted" style="font-size:15px;line-height:1.6;max-width:480px;margin:0 auto 24px;">
                Pilih hingga 4 unit kendaraan dari katalog GarasiGo untuk melihat perbandingan mendalam spesifikasi mesin, dimensi, fitur, dan harga secara berdampingan.
            </p>
            <div style="display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;">
                <button type="button" onclick="openQuickModal()" class="btn btn-primary btn-lg" style="display:inline-flex;align-items:center;gap:8px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    <span>Pilih Mobil Sekarang</span>
                </button>
                <a href="/vehicles.php" class="btn btn-secondary btn-lg">Buka Katalog Lengkap</a>
            </div>

            <?php if (!empty($presetPairs)): ?>
                <div class="compare-presets-box">
                    <div style="font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.05em;color:var(--text-muted);margin-bottom:6px;">
                        Rekomendasi Komparasi Populer
                    </div>
                    <p class="text-muted" style="font-size:13px;margin:0 0 16px;">Klik pasangan kendaraan di bawah untuk mencoba perbandingan langsung:</p>
                    <div class="compare-presets-grid">
                        <?php foreach ($presetPairs as $pair): ?>
                            <a href="/compare.php?ids=<?= $pair['ids'] ?>" class="compare-preset-card">
                                <div>
                                    <div style="font-size:14px;font-weight:700;color:var(--secondary);margin-bottom:4px;">
                                        <?= e($pair['title']) ?>
                                    </div>
                                    <div style="font-size:12px;color:var(--primary);font-weight:600;">
                                        <?= format_rupiah($pair['v1']['price']) ?> vs <?= format_rupiah($pair['v2']['price']) ?>
                                    </div>
                                </div>
                                <span class="btn btn-sm btn-secondary" style="font-size:12px;pointer-events:none;">Bandingkan</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <!-- ==================== 4-SLOT COMPARISON DECK ==================== -->
        <div class="compare-slots-grid">
            <?php 
            $totalSlots = 4;
            $filledCount = count($vehicles);
            
            // Render filled slots
            foreach ($vehicles as $v): 
            ?>
                <div class="compare-slot-card">
                    <div class="compare-slot-thumb">
                        <?php if (!empty($v['image'])): ?>
                            <img src="/uploads/vehicles/<?= e($v['image']) ?>" alt="<?= e($v['name']) ?>">
                        <?php else: ?>
                            <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--text-muted);font-size:13px;background:var(--surface-low);">
                                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                            </div>
                        <?php endif; ?>

                        <span class="compare-slot-badge-cond <?= ($v['condition'] ?? '') === 'baru' ? 'is-new' : 'is-used' ?>">
                            <?= ($v['condition'] ?? '') === 'baru' ? 'Baru OTR' : 'Bekas Lulus Inspeksi' ?>
                        </span>

                        <button type="button" onclick="removeFromCompare(<?= $v['id'] ?>)" class="compare-btn-remove" title="Hapus dari perbandingan">
                            ✕
                        </button>
                    </div>

                    <div class="compare-slot-body">
                        <div>
                            <span class="compare-slot-brand"><?= e($v['brand_name'] ?? '') ?></span>
                            <h3 class="compare-slot-title"><?= e($v['name'] ?? '') ?></h3>
                            <div class="compare-slot-price"><?= format_rupiah($v['price'] ?? 0) ?></div>
                        </div>

                        <div class="compare-slot-actions">
                            <a href="/vehicle-detail.php?id=<?= $v['id'] ?>" class="btn btn-sm btn-secondary" style="text-align:center;">
                                Detail Unit
                            </a>
                            <a href="/credit-simulation.php?vehicle_id=<?= $v['id'] ?>" class="btn btn-sm btn-primary" style="text-align:center;">
                                Simulasi
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Render empty slots if less than 4 -->
            <?php for ($i = $filledCount; $i < $totalSlots; $i++): ?>
                <div class="compare-slot-empty">
                    <div class="compare-empty-icon-box">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    </div>
                    <div class="compare-slot-empty-title">Slot Kosong <?= $i + 1 ?></div>
                    <div class="compare-slot-empty-sub">Pilih mobil lain untuk membandingkan spesifikasi</div>
                    <button type="button" onclick="openQuickModal()" class="btn btn-sm btn-primary">
                        + Pilih Mobil
                    </button>
                </div>
            <?php endfor; ?>
        </div>

        <!-- ==================== MATRIX COMPARISON TABLE ==================== -->
        <div class="compare-matrix-scroll" id="compareMatrixContainer">
            <table class="compare-matrix-table">
                <thead>
                    <tr>
                        <th class="compare-spec-col">
                            <div style="font-size:11px;text-transform:uppercase;color:var(--text-muted);font-weight:700;letter-spacing:0.05em;">Parameter Komparasi</div>
                            <div style="font-size:15px;color:var(--secondary);font-weight:800;margin-top:2px;">Kategori Spesifikasi</div>
                        </th>
                        <?php foreach ($vehicles as $v): ?>
                            <th>
                                <div style="font-size:11px;font-weight:800;color:var(--primary);text-transform:uppercase;"><?= e($v['brand_name'] ?? '') ?></div>
                                <div style="font-size:15px;font-weight:800;color:var(--secondary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:240px;"><?= e($v['name'] ?? '') ?></div>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <!-- CATEGORY 1 -->
                    <tr class="compare-category-row">
                        <td colspan="<?= count($vehicles) + 1 ?>">
                            <div class="compare-category-cell">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                                <span>1. Informasi Umum &amp; Ketersediaan</span>
                            </div>
                        </td>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'year') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <span>Tahun Pembuatan</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col" style="font-weight:700;font-size:15px;color:var(--secondary);">
                                <?= e($v['year'] ?? '-') ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'condition') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                <span>Kondisi Fisik</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col">
                                <span class="badge <?= ($v['condition'] ?? '') === 'baru' ? 'badge-primary' : 'badge-warning' ?>" style="font-weight:700;">
                                    <?= ($v['condition'] ?? '') === 'baru' ? 'Baru (Brand New OTR)' : 'Bekas (Lulus Inspeksi)' ?>
                                </span>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'status') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                                <span>Status Unit</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col">
                                <?php if (($v['status'] ?? '') === 'tersedia'): ?>
                                    <span class="badge badge-success">Unit Tersedia</span>
                                <?php elseif (($v['status'] ?? '') === 'terjual'): ?>
                                    <span class="badge badge-danger">Unit Terjual</span>
                                <?php else: ?>
                                    <span class="badge badge-warning"><?= ucfirst(e($v['status'] ?? '-')) ?></span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'location') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                <span>Lokasi Showroom</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col"><?= e($v['location'] ?? 'Jakarta') ?></td>
                        <?php endforeach; ?>
                    </tr>

                    <!-- CATEGORY 2 -->
                    <tr class="compare-category-row">
                        <td colspan="<?= count($vehicles) + 1 ?>">
                            <div class="compare-category-cell">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                                <span>2. Performa, Mesin &amp; Efisiensi</span>
                            </div>
                        </td>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'engine_capacity') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="8"/><line x1="12" y1="12" x2="16" y2="8"/></svg>
                                <span>Kapasitas Mesin</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col" style="font-weight:700;color:var(--secondary);">
                                <?= !empty($v['engine_capacity']) ? number_format($v['engine_capacity'], 0, ',', '.') . ' cc' : '-' ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'fuel_type') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 22V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v17"/><path d="M15 11h2a2 2 0 0 1 2 2v4a2 2 0 0 0 2 2v0a2 2 0 0 0 2-2V9.83a2 2 0 0 0-.59-1.42L20.5 6.5"/><rect x="6" y="6" width="6" height="5"/><path d="M3 22h12"/></svg>
                                <span>Bahan Bakar</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col"><?= ucfirst(e($v['fuel_type'] ?? '-')) ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'transmission') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="5" cy="6" r="3"/><circle cx="12" cy="18" r="3"/><circle cx="19" cy="6" r="3"/><path d="M5 9v3a3 3 0 0 0 3 3h8a3 3 0 0 0 3-3V9"/></svg>
                                <span>Sistem Transmisi</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col" style="font-weight:600;"><?= ucfirst(e($v['transmission'] ?? '-')) ?></td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'mileage') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/></svg>
                                <span>Odometer / Jarak Tempuh</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col">
                                <?= !empty($v['mileage']) ? number_format($v['mileage'], 0, ',', '.') . ' km' : (($v['condition'] ?? '') === 'baru' ? '0 km (Baru)' : '-') ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>

                    <!-- CATEGORY 3 -->
                    <tr class="compare-category-row">
                        <td colspan="<?= count($vehicles) + 1 ?>">
                            <div class="compare-category-cell">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 21V9"/></svg>
                                <span>3. Tipe Bodi &amp; Estetika</span>
                            </div>
                        </td>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'type') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                                <span>Model Bodi</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col" style="font-weight:700;color:var(--secondary);">
                                <?= ucfirst(e($v['type'] ?? '-')) ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'color') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="13.5" cy="6.5" r=".5"/><circle cx="17.5" cy="10.5" r=".5"/><circle cx="8.5" cy="7.5" r=".5"/><circle cx="6.5" cy="12.5" r=".5"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
                                <span>Warna Eksterior</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): ?>
                            <td class="compare-data-col"><?= e($v['color'] ?? '-') ?></td>
                        <?php endforeach; ?>
                    </tr>

                    <!-- CATEGORY 4 -->
                    <tr class="compare-category-row">
                        <td colspan="<?= count($vehicles) + 1 ?>">
                            <div class="compare-category-cell">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                                <span>4. Spesifikasi &amp; Fitur Unggulan</span>
                            </div>
                        </td>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'features') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                <span>Fitur &amp; Kelengkapan</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): 
                            $featText = $v['features'] ?? '-';
                        ?>
                            <td class="compare-data-col" style="text-align:left;font-size:13px;line-height:1.6;">
                                <?= !empty($featText) ? nl2br(e($featText)) : '<span class="text-muted">-</span>' ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="<?= valuesDiffer($vehicles, 'specification') ? 'row-different' : '' ?>">
                        <td class="compare-spec-col">
                            <div class="compare-spec-title">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                <span>Spesifikasi Lengkap</span>
                            </div>
                        </td>
                        <?php foreach ($vehicles as $v): 
                            $specText = $v['specification'] ?? $v['specifications'] ?? '-';
                        ?>
                            <td class="compare-data-col" style="text-align:left;font-size:13px;line-height:1.6;">
                                <?= !empty($specText) ? nl2br(e($specText)) : '<span class="text-muted">-</span>' ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ==================== QUICK ADD VEHICLE MODAL ==================== -->
<div class="quick-modal-overlay" id="quickAddModal">
    <div class="quick-modal-card">
        <div class="quick-modal-header">
            <div>
                <h3 style="font-size:18px;font-weight:800;color:var(--secondary);margin:0 0 2px;">Tambah Mobil ke Komparasi</h3>
                <p class="text-muted" style="font-size:13px;margin:0;">Pilih mobil dari daftar stok yang tersedia</p>
            </div>
            <button type="button" onclick="closeQuickModal()" style="border:none;background:var(--surface-low);border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;cursor:pointer;">
                ✕
            </button>
        </div>

        <div class="quick-modal-body">
            <div class="quick-modal-search">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="modalSearchInput" placeholder="Cari nama merek atau model mobil...">
            </div>

            <div class="quick-modal-list" id="modalVehicleList">
                <?php foreach ($allAvailableVehicles as $av): 
                    $isAlreadyAdded = in_array($av['id'], $ids);
                ?>
                    <div class="quick-modal-item" data-search="<?= strtolower(e($av['brand_name'] . ' ' . $av['name'] . ' ' . $av['model'])) ?>">
                        <div class="quick-modal-item-info">
                            <div class="quick-modal-item-thumb">
                                <?php if (!empty($av['image'])): ?>
                                    <img src="/uploads/vehicles/<?= e($av['image']) ?>" alt="<?= e($av['name']) ?>">
                                <?php else: ?>
                                    <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--text-muted);font-size:10px;">No Pic</div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <div style="font-size:11px;font-weight:700;color:var(--primary);text-transform:uppercase;"><?= e($av['brand_name']) ?></div>
                                <div style="font-size:14px;font-weight:700;color:var(--secondary);"><?= e($av['name']) ?> (<?= e($av['year']) ?>)</div>
                                <div style="font-size:13px;font-weight:800;color:var(--secondary);margin-top:2px;"><?= format_rupiah($av['price']) ?></div>
                            </div>
                        </div>

                        <div>
                            <?php if ($isAlreadyAdded): ?>
                                <button type="button" class="btn btn-sm btn-secondary" disabled style="opacity:0.6;font-size:12px;">Sudah Dipilih</button>
                            <?php elseif (count($ids) >= 4): ?>
                                <button type="button" class="btn btn-sm btn-secondary" disabled style="opacity:0.6;font-size:12px;">Slot Penuh (4/4)</button>
                            <?php else: ?>
                                <button type="button" onclick="selectVehicle(<?= $av['id'] ?>)" class="btn btn-sm btn-primary" style="font-size:12px;">
                                    + Pilih Mobil
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
const COMPARE_KEY = 'garasigo_compare';

function getCompareIds() {
    try {
        const data = localStorage.getItem(COMPARE_KEY);
        return data ? JSON.parse(data) : [];
    } catch (e) {
        return [];
    }
}

function setCompareIds(ids) {
    localStorage.setItem(COMPARE_KEY, JSON.stringify(ids));
}

function loadCompare() {
    const params = new URLSearchParams(window.location.search);
    const urlIds = params.get('ids');
    const storageIds = getCompareIds();

    if (!urlIds && storageIds.length > 0) {
        window.location.href = '?ids=' + storageIds.join(',');
    } else if (urlIds) {
        const urlIdArray = urlIds.split(',').map(id => parseInt(id, 10)).filter(id => !isNaN(id));
        setCompareIds(urlIdArray);
    }
}

function selectVehicle(id) {
    let ids = getCompareIds();
    if (!ids.includes(id)) {
        if (ids.length >= 4) {
            showCustomAlert({
                title: 'Batas Komparasi',
                message: 'Maksimal 4 kendaraan untuk dibandingkan sekaligus.',
                type: 'warning'
            });
            return;
        }
        ids.push(id);
        setCompareIds(ids);
        window.location.href = '?ids=' + ids.join(',');
    }
}

function removeFromCompare(id) {
    let ids = getCompareIds();
    ids = ids.filter(item => item !== id);
    setCompareIds(ids);
    
    if (ids.length > 0) {
        window.location.href = '?ids=' + ids.join(',');
    } else {
        window.location.href = '?';
    }
}

function clearCompare() {
    showCustomConfirm({
        title: 'Kosongkan Komparasi',
        message: 'Apakah Anda yakin ingin mengosongkan seluruh perbandingan mobil?',
        confirmText: 'Ya, Kosongkan',
        cancelText: 'Batal',
        type: 'danger',
        onConfirm: function() {
            setCompareIds([]);
            window.location.href = '?';
        }
    });
}

function openQuickModal() {
    const modal = document.getElementById('quickAddModal');
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        const input = document.getElementById('modalSearchInput');
        if (input) input.focus();
    }
}

function closeQuickModal() {
    const modal = document.getElementById('quickAddModal');
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

// Modal filter input live search
document.addEventListener('DOMContentLoaded', function() {
    loadCompare();

    const searchInput = document.getElementById('modalSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const query = this.value.toLowerCase().trim();
            const items = document.querySelectorAll('.quick-modal-item');
            items.forEach(item => {
                const text = item.getAttribute('data-search') || '';
                if (text.includes(query)) {
                    item.style.display = 'flex';
                } else {
                    item.style.display = 'none';
                }
            });
        });
    }

    // Close modal on click outside card
    const modal = document.getElementById('quickAddModal');
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeQuickModal();
            }
        });
    }
});

// Difference toggle
let showOnlyDiffs = false;
function toggleDiffHighlight() {
    const container = document.getElementById('compareMatrixContainer');
    const btnText = document.getElementById('diffBtnText');
    showOnlyDiffs = !showOnlyDiffs;

    if (container) {
        if (showOnlyDiffs) {
            container.classList.add('highlight-diffs');
            if (btnText) btnText.textContent = 'Normalkan Tampilan';
        } else {
            container.classList.remove('highlight-diffs');
            if (btnText) btnText.textContent = 'Sorot Perbedaan';
        }
    }
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
