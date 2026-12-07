<?php
require_once __DIR__ . '/bootstrap.php';

$pageTitle = 'Beranda | Dealer Mobil Multi-Merek Terpercaya';
$metaDescription = 'GarasiGo - Temukan mobil impianmu, langsung go. Dealer mobil campuran multi-merek baru dan bekas bergaransi dengan inspeksi ketat dan simulasi kredit instan.';

// Fetch active brands
$brands = db()->query("SELECT * FROM brands WHERE status = 'active' ORDER BY name ASC")->fetchAll();

// Fetch 3 featured vehicles (latest available)
$featuredVehicles = db()->query("
    SELECT v.*, b.name AS brand_name, b.slug AS brand_slug 
    FROM vehicles v 
    JOIN brands b ON v.brand_id = b.id 
    WHERE v.status = 'tersedia' 
    ORDER BY v.created_at DESC 
    LIMIT 3
")->fetchAll();

// Hero showcase car (first featured car)
$heroCar = !empty($featuredVehicles) ? $featuredVehicles[0] : null;

// Dynamic stats for hero
$totalVehicles = (int)db()->query("SELECT COUNT(*) FROM vehicles WHERE status = 'tersedia'")->fetchColumn();
$totalBrands = (int)db()->query("SELECT COUNT(*) FROM brands WHERE status = 'active'")->fetchColumn();

// Fetch distinct models for search filter dock
$models = db()->query("
    SELECT DISTINCT model 
    FROM vehicles 
    WHERE status = 'tersedia' AND model IS NOT NULL AND model != '' 
    ORDER BY model ASC
")->fetchAll(PDO::FETCH_COLUMN);

// Fetch distinct years for search filter dock
$years = db()->query("
    SELECT DISTINCT year 
    FROM vehicles 
    WHERE status = 'tersedia' 
    ORDER BY year DESC
")->fetchAll(PDO::FETCH_COLUMN);

// Fetch active promos
$promos = db()->query("
    SELECT p.*, v.name AS vehicle_name, b.name AS brand_name 
    FROM promos p 
    LEFT JOIN vehicles v ON p.vehicle_id = v.id 
    LEFT JOIN brands b ON v.brand_id = b.id 
    WHERE p.status = 'active' AND p.start_date <= CURDATE() AND p.end_date >= CURDATE() 
    ORDER BY p.created_at DESC 
    LIMIT 3
")->fetchAll();

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
require_once __DIR__ . '/includes/alerts.php';
?>

<main>
    <!-- ==================== HERO SECTION (Careda Layout Adaptation) ==================== -->
    <section class="hero-careda">
        <div class="container">
            <div class="hero-careda-grid">
                <!-- Left Column -->
                <div class="hero-careda-left">
                    <div class="hero-careda-badge">
                        <span class="hero-badge-pulse"></span>
                        <span>Dealer Mobil Multi-Merek Resmi &amp; Terpercaya</span>
                    </div>

                    <h1 class="hero-careda-title">
                        Temukan Mobil Impianmu,<br>
                        <span class="gradient-text">Langsung Go.</span>
                    </h1>

                    <p class="hero-careda-subtitle">
                        GarasiGo menghadirkan kurasi mobil baru dan bekas berstandar inspeksi 150+ titik. Transparansi harga tanpa biaya tersembunyi, simulasi pembiayaan instan, dan proses tukar tambah praktis.
                    </p>

                    <!-- Dual CTA Buttons -->
                    <div class="hero-careda-actions">
                        <a href="/vehicles.php" class="btn btn-primary btn-lg" style="display:inline-flex;align-items:center;gap:8px;">
                            <span>Jelajahi Katalog</span>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </a>
                        <a href="/user/trade-in-create.php" class="btn btn-outline-white btn-lg" style="display:inline-flex;align-items:center;gap:8px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>
                            <span>Jual / Tukar Tambah</span>
                        </a>
                    </div>

                    <!-- Key Trust Metrics -->
                    <div class="hero-careda-stats">
                        <div class="hero-stat-card">
                            <div class="hero-stat-icon">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                            </div>
                            <div class="hero-stat-info">
                                <span class="stat-value"><?= $totalVehicles ?>+ Unit</span>
                                <span class="stat-label">Siap Dipilih</span>
                            </div>
                        </div>

                        <div class="hero-stat-card">
                            <div class="hero-stat-icon">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                            </div>
                            <div class="hero-stat-info">
                                <span class="stat-value"><?= $totalBrands ?> Merek</span>
                                <span class="stat-label">Resmi &amp; Terlengkap</span>
                            </div>
                        </div>

                        <div class="hero-stat-card">
                            <div class="hero-stat-icon">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                            </div>
                            <div class="hero-stat-info">
                                <span class="stat-value">100% Lulus</span>
                                <span class="stat-label">Inspeksi &amp; Bergaransi</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Vehicle Showcase Spotlight -->
                <div class="hero-careda-right">
                    <?php if ($heroCar): ?>
                    <a href="/vehicle-detail.php?id=<?= $heroCar['id'] ?>" class="hero-showcase-box" title="Lihat Detail <?= e($heroCar['brand_name']) ?> <?= e($heroCar['name']) ?>">
                        <?php if (!empty($heroCar['image'])): ?>
                            <img src="/uploads/vehicles/<?= e($heroCar['image']) ?>" alt="<?= e($heroCar['name']) ?>" class="hero-showcase-img">
                        <?php else: ?>
                            <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;background:radial-gradient(circle at center, #1e293b 0%, #0f172a 100%);color:rgba(255,255,255,0.4);gap:12px;">
                                <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                                <span style="font-size:13px;letter-spacing:0.04em;text-transform:uppercase;">Preview Kendaraan Unggulan</span>
                            </div>
                        <?php endif; ?>

                        <div class="hero-showcase-overlay"></div>

                        <!-- Top Badges -->
                        <div class="hero-showcase-top">
                            <span class="hero-tag-light">
                                <span style="width:6px;height:6px;border-radius:50%;background:#10b981;"></span>
                                <?= $totalVehicles ?> Unit Tersedia
                            </span>
                            <span class="hero-tag-primary">
                                <?= $heroCar['condition'] === 'baru' ? 'Unit Baru OTR' : 'Bekas Terverifikasi' ?>
                            </span>
                        </div>

                        <!-- Bottom Spotlight Card -->
                        <div class="hero-showcase-bottom">
                            <div class="showcase-info-left">
                                <span class="showcase-eyebrow">Pilihan Utama GarasiGo</span>
                                <h3 class="showcase-title"><?= e($heroCar['brand_name']) ?> <?= e($heroCar['name']) ?></h3>
                            </div>
                            <div class="showcase-info-right" style="display: flex; align-items: center; gap: 12px;">
                                <div>
                                    <span class="showcase-badge"><?= ucfirst(e($heroCar['transmission'] ?? 'Otomatis')) ?> · <?= e($heroCar['year']) ?></span>
                                    <div class="showcase-price"><?= format_rupiah($heroCar['price']) ?></div>
                                </div>
                                <div class="showcase-action-btn" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </div>
                            </div>
                        </div>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================== FLOATING SEARCH & FILTER DOCK ==================== -->
    <div class="container dock-wrapper">
        <div class="filter-dock-container">
            <!-- Filter Tabs -->
            <div class="filter-dock-tabs">
                <button type="button" class="dock-tab active" data-condition="">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <span>Semua Kendaraan</span>
                </button>
                <button type="button" class="dock-tab" data-condition="baru">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                    <span>Mobil Baru</span>
                </button>
                <button type="button" class="dock-tab" data-condition="bekas">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    <span>Mobil Bekas</span>
                </button>
            </div>

            <!-- Form Submitting GET to /vehicles.php -->
            <form method="GET" action="/vehicles.php" id="dockSearchForm">
                <div class="filter-dock-row">
                    <!-- 1. Merek -->
                    <div class="dock-input-group">
                        <label for="dockBrand">Merek</label>
                        <select name="brand" id="dockBrand" class="dock-select">
                            <option value="">Semua Merek</option>
                            <?php foreach ($brands as $brand): ?>
                                <option value="<?= e($brand['slug']) ?>"><?= e($brand['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- 2. Model -->
                    <div class="dock-input-group">
                        <label for="dockModel">Model</label>
                        <select name="search" id="dockModel" class="dock-select">
                            <option value="">Semua Model</option>
                            <?php foreach ($models as $m): ?>
                                <option value="<?= e($m) ?>"><?= e($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- 3. Kondisi -->
                    <div class="dock-input-group">
                        <label for="dockCondition">Kondisi</label>
                        <select name="condition" id="dockCondition" class="dock-select">
                            <option value="">Semua Kondisi</option>
                            <option value="baru">Baru</option>
                            <option value="bekas">Bekas</option>
                        </select>
                    </div>

                    <!-- 4. Harga Min -->
                    <div class="dock-input-group">
                        <label for="dockPriceMin">Harga Min</label>
                        <select name="price_min" id="dockPriceMin" class="dock-select">
                            <option value="">Tanpa Min</option>
                            <option value="120000000">Rp 120 Juta</option>
                            <option value="140000000">Rp 140 Juta</option>
                            <option value="160000000">Rp 160 Juta</option>
                            <option value="180000000">Rp 180 Juta</option>
                        </select>
                    </div>

                    <!-- 5. Harga Maks -->
                    <div class="dock-input-group">
                        <label for="dockPriceMax">Harga Maks</label>
                        <select name="price_max" id="dockPriceMax" class="dock-select">
                            <option value="">Tanpa Maks</option>
                            <option value="150000000">Rp 150 Juta</option>
                            <option value="170000000">Rp 170 Juta</option>
                            <option value="190000000">Rp 190 Juta</option>
                            <option value="200000000">Rp 200 Juta</option>
                        </select>
                    </div>

                    <!-- 6. Tahun -->
                    <div class="dock-input-group">
                        <label for="dockYear">Tahun</label>
                        <select name="year_min" id="dockYear" class="dock-select">
                            <option value="">Semua Tahun</option>
                            <?php foreach ($years as $y): ?>
                                <option value="<?= e($y) ?>">Dari <?= e($y) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- 7. Submit Button -->
                    <div>
                        <button type="submit" class="dock-submit-btn">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                            <span>Cari Mobil</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- ==================== FEATURED CURATED LISTINGS (3 CARDS) ==================== -->
    <section class="section" id="katalog" style="padding-top:0;">
        <div class="container">
            <div class="section-header">
                <div>
                    <h2 class="headline-lg" style="margin:0 0 4px;">Kendaraan Pilihan Unggulan</h2>
                    <p class="body-md text-muted" style="margin:0;">Inspeksi ketat, legalitas lengkap, dan siap serah terima</p>
                </div>
                <a href="/vehicles.php" class="btn btn-secondary btn-sm" style="display:inline-flex;align-items:center;gap:6px;font-weight:600;">
                    <span>Lihat Semua Kendaraan</span>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>
            </div>

            <?php if (empty($featuredVehicles)): ?>
                <div class="card p-5 text-center" style="padding:48px 24px;">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="var(--text-muted)" stroke-width="1.5" style="margin:0 auto 16px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <h3 class="headline-sm">Belum Ada Kendaraan Tersedia</h3>
                    <p class="text-muted">Koleksi mobil sedang dalam proses update. Silakan periksa kembali nanti.</p>
                </div>
            <?php else: ?>
                <div class="careda-grid-3">
                    <?php foreach ($featuredVehicles as $car): ?>
                        <article class="careda-car-card">
                            <!-- Image Wrap (16:10) -->
                            <div class="careda-car-thumb">
                                <?php if (!empty($car['image'])): ?>
                                    <img src="/uploads/vehicles/<?= e($car['image']) ?>" alt="<?= e($car['name']) ?>">
                                <?php else: ?>
                                    <div style="width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;background:var(--surface-low);color:var(--text-muted);gap:8px;">
                                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                        <span style="font-size:12px;font-weight:600;"><?= e($car['brand_name']) ?></span>
                                    </div>
                                <?php endif; ?>

                                <!-- Status Badge -->
                                <span class="careda-card-badge-status <?= $car['condition'] === 'baru' ? 'is-new' : 'is-used' ?>">
                                    <span class="status-dot"></span>
                                    <?= $car['condition'] === 'baru' ? 'Baru OTR' : 'Bekas Lulus Inspeksi' ?>
                                </span>

                                <!-- Action Compare -->
                                <a href="/compare.php?add=<?= $car['id'] ?>" class="careda-card-action-fav" title="Bandingkan Mobil Ini">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m16 3 4 4-4 4"/><path d="M20 7H4"/><path d="m8 21-4-4 4-4"/><path d="M4 17h16"/></svg>
                                </a>
                            </div>

                            <!-- Body -->
                            <div class="careda-card-body">
                                <div>
                                    <div class="careda-card-info-top">
                                        <span class="careda-brand-tag"><?= e($car['brand_name']) ?></span>
                                        <?php if (!empty($car['location'])): ?>
                                            <span class="careda-card-location">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                                <?= e($car['location']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <h3 class="careda-car-name"><?= e($car['name']) ?></h3>
                                    <div class="careda-car-price"><?= format_rupiah($car['price']) ?></div>
                                </div>

                                <!-- Specs Grid (4 Items) -->
                                <div class="careda-specs-grid">
                                    <div class="careda-spec-cell">
                                        <span class="careda-spec-label">Transmisi</span>
                                        <span class="careda-spec-val"><?= ucfirst(e($car['transmission'] ?? 'Otomatis')) ?></span>
                                    </div>
                                    <div class="careda-spec-cell">
                                        <span class="careda-spec-label">Bahan Bakar</span>
                                        <span class="careda-spec-val"><?= ucfirst(e($car['fuel_type'] ?? 'Bensin')) ?></span>
                                    </div>
                                    <div class="careda-spec-cell">
                                        <span class="careda-spec-label">Tahun</span>
                                        <span class="careda-spec-val"><?= e($car['year']) ?></span>
                                    </div>
                                    <div class="careda-spec-cell">
                                        <span class="careda-spec-label">Jarak</span>
                                        <span class="careda-spec-val"><?= !empty($car['mileage']) ? number_format($car['mileage'], 0, ',', '.') . ' km' : '0 km' ?></span>
                                    </div>
                                </div>

                                <!-- Action Buttons -->
                                <div class="careda-card-buttons">
                                    <a href="/vehicle-detail.php?id=<?= $car['id'] ?>" class="btn btn-secondary btn-sm" style="text-align:center;">
                                        Lihat Detail
                                    </a>
                                    <a href="/credit-simulation.php?vehicle_id=<?= $car['id'] ?>" class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;justify-content:center;gap:6px;">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/></svg>
                                        <span>Hitung Kredit</span>
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ==================== SPLIT SECTION: BROWSE BY BRAND & CATEGORY ==================== -->
    <section class="section" style="padding-top:20px;">
        <div class="container">
            <div class="browse-split-grid">
                <!-- Left: Browse by Brand (White Box) -->
                <div class="browse-brands-box">
                    <div>
                        <div class="browse-brands-header">
                            <h3>Pilih Berdasarkan Merek</h3>
                            <p>Temukan kendaraan dari jajaran produsen otomotif terpercaya</p>
                        </div>

                        <div class="brands-quick-grid">
                            <?php 
                            $popularBrands = array_slice($brands, 0, 8);
                            foreach ($popularBrands as $b): 
                            ?>
                                <a href="/vehicles.php?brand=<?= e($b['slug']) ?>" class="brand-quick-chip">
                                    <div class="brand-quick-icon">
                                        <?php if (!empty($b['logo']) && file_exists(__DIR__ . '/uploads/brands/' . $b['logo'])): ?>
                                            <img src="/uploads/brands/<?= e($b['logo']) ?>" alt="<?= e($b['name']) ?>" style="max-width:28px;max-height:28px;object-fit:contain;">
                                        <?php else: ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 6v12"/><path d="M6 12h12"/></svg>
                                        <?php endif; ?>
                                    </div>
                                    <span class="brand-quick-name"><?= e($b['name']) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Right: Browse by Category (Vibrant Blue Box) -->
                <div class="browse-category-box">
                    <div>
                        <div class="browse-category-header">
                            <h3>Pilih Berdasarkan Kategori</h3>
                            <p>Sesuaikan kendaraan dengan kebutuhan dan gaya hidup Anda</p>
                        </div>

                        <div class="category-quick-grid">
                            <!-- 1. SUV -->
                            <a href="/vehicles.php?type=SUV" class="category-quick-chip">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><path d="M9 17h6"/><circle cx="17" cy="17" r="2"/></svg>
                                <span class="category-quick-title">SUV</span>
                            </a>

                            <!-- 2. Sedan -->
                            <a href="/vehicles.php?type=Sedan" class="category-quick-chip">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 13h18l-2-5H5l-2 5z"/><circle cx="6" cy="17" r="2"/><circle cx="18" cy="17" r="2"/><path d="M8 17h8"/></svg>
                                <span class="category-quick-title">Sedan</span>
                            </a>

                            <!-- 3. MPV -->
                            <a href="/vehicles.php?type=MPV" class="category-quick-chip">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="7" width="18" height="10" rx="3"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/><line x1="3" x2="21" y1="12" y2="12"/></svg>
                                <span class="category-quick-title">MPV</span>
                            </a>

                            <!-- 4. Hatchback -->
                            <a href="/vehicles.php?type=Hatchback" class="category-quick-chip">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 14l3-6h8l3 6H4z"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/><path d="M9 18h6"/></svg>
                                <span class="category-quick-title">Hatchback</span>
                            </a>

                            <!-- 5. Pickup -->
                            <a href="/vehicles.php?type=Pickup" class="category-quick-chip">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 14h12V7H8L3 14z"/><rect x="15" y="10" width="6" height="4"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/><path d="M9 18h6"/></svg>
                                <span class="category-quick-title">Pickup</span>
                            </a>

                            <!-- 6. Crossover -->
                            <a href="/vehicles.php?type=Crossover" class="category-quick-chip">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 12l2-4h14l2 4v4H3v-4z"/><circle cx="6.5" cy="16.5" r="2"/><circle cx="17.5" cy="16.5" r="2"/><path d="M8.5 16.5h7"/></svg>
                                <span class="category-quick-title">Crossover</span>
                            </a>
                        </div>
                    </div>

                    <div>
                        <a href="/vehicles.php" class="btn-category-all">
                            Lihat Semua Kategori Kendaraan
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================== VALUE PROPOSITION / MENGAPA GARASIGO ==================== -->
    <section class="section" style="padding-top:30px;">
        <div class="container">
            <div class="text-center" style="max-width:680px;margin:0 auto 36px;">
                <h2 class="headline-lg" style="margin-bottom:8px;">Mengapa Memilih GarasiGo?</h2>
                <p class="body-md text-muted">Standar pelayanan otomotif terpercaya dengan komitmen kepuasan dan rasa aman penuh.</p>
            </div>

            <div class="why-garasigo-grid">
                <!-- 1 -->
                <div class="why-card">
                    <div class="why-icon-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                    </div>
                    <h4>Unit Terverifikasi</h4>
                    <p>Semua mobil bekas melewati inspeksi menyeluruh 150+ titik untuk menjamin kondisi mesin dan rangka bebas banjir.</p>
                </div>

                <!-- 2 -->
                <div class="why-card">
                    <div class="why-icon-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" x2="12" y1="2" y2="22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                    </div>
                    <h4>Transparansi Harga</h4>
                    <p>Harga jujur dan kompetitif tanpa markup tersembunyi. Informasi harga OTR serta rincian cicilan tersaji terbuka.</p>
                </div>

                <!-- 3 -->
                <div class="why-card">
                    <div class="why-icon-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    </div>
                    <h4>Transaksi Legal &amp; Aman</h4>
                    <p>Keaslian dokumen BPKB, STNK, dan faktur terjamin lengkap dengan pendampingan proses administrasi resmi.</p>
                </div>

                <!-- 4 -->
                <div class="why-card">
                    <div class="why-icon-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M16 14h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M16 18h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/></svg>
                    </div>
                    <h4>Kredit &amp; Asuransi Cepat</h4>
                    <p>Simulasi pembiayaan instan bekerja sama dengan leasing terpercaya, bunga kompetitif, dan tenor hingga 5 tahun.</p>
                </div>

                <!-- 5 -->
                <div class="why-card">
                    <div class="why-icon-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                    </div>
                    <h4>Trade-In &amp; Servis</h4>
                    <p>Tukar tambah mobil lama Anda dengan valuasi transparan serta kemudahan booking jadwal servis berkala di website.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================== FINANCING PROMO BANNER ==================== -->
    <section class="container">
        <div class="finance-promo-box">
            <div class="finance-promo-grid">
                <!-- Content -->
                <div class="finance-promo-content">
                    <span class="finance-promo-eyebrow">Pembiayaan Fleksibel &amp; Transparan</span>
                    <h2 class="finance-promo-title">Wujudkan Mobil Impian dengan Skema Kredit Terbaik</h2>
                    <p class="finance-promo-desc">
                        Pilih skema pembiayaan dengan uang muka (DP) ringan dan pilihan tenor 1 hingga 5 tahun. Gunakan kalkulator kami untuk menghitung estimasi angsuran bulanan secara langsung.
                    </p>
                    <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                        <a href="/credit-simulation.php" class="btn btn-primary" style="background:var(--white);color:var(--primary);font-weight:700;box-shadow:var(--shadow-md);">
                            <span>Simulasi Kredit Sekarang</span>
                        </a>
                        <a href="/user/trade-in-create.php" class="btn btn-outline-white" style="font-weight:600;">
                            <span>Ajukan Tukar Tambah</span>
                        </a>
                    </div>
                </div>

                <!-- Right Artwork Box -->
                <div class="finance-promo-art">
                    <div class="finance-art-box">
                        <div class="finance-art-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" x2="12" y1="1" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
                        </div>
                        <div class="finance-art-title">Simulasi Instan 100% Bebas Biaya</div>
                        <div class="finance-art-sub">Estimasi angsuran, total DP, dan perbandingan tenor langsung di layar tanpa syarat tersembunyi.</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================== PROMO SECTION (IF ACTIVE) ==================== -->
    <?php if (!empty($promos)): ?>
    <section class="section" style="padding-top:0;">
        <div class="container">
            <div class="section-header">
                <div>
                    <h2 class="headline-lg" style="margin:0 0 4px;">Promo Terkini</h2>
                    <p class="body-md text-muted" style="margin:0;">Penawaran spesial diskon unit dan subsidi pembiayaan</p>
                </div>
            </div>
            <div class="promo-grid">
                <?php foreach ($promos as $promo): ?>
                <div class="promo-card">
                    <div class="promo-card-header">
                        <span class="promo-badge">Promo Spesial</span>
                        <h3><?= e($promo['name']) ?></h3>
                    </div>
                    <div class="promo-card-body">
                        <p><?= e($promo['description'] ?? '') ?></p>
                        <?php if ($promo['vehicle_name']): ?>
                            <div class="promo-vehicle" style="font-weight:600;color:var(--primary);margin-bottom:8px;">
                                <?= e($promo['brand_name'] . ' ' . $promo['vehicle_name']) ?>
                            </div>
                        <?php endif; ?>
                        <div class="promo-discount" style="font-size:20px;font-weight:800;color:var(--success);margin-bottom:8px;">
                            Hemat <?= format_rupiah($promo['discount']) ?>
                        </div>
                        <div class="promo-period" style="font-size:12px;color:var(--text-muted);">
                            Berlaku s/d <?= date('d M Y', strtotime($promo['end_date'])) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- ==================== READY TO GET STARTED / CONTACT BAR ==================== -->
    <section class="container">
        <div class="contact-bar-box">
            <div class="contact-bar-header">
                <h4>Siap Menemukan Mobil Baru Anda?</h4>
                <p>Konsultan sales kami siap membantu Anda memilih unit terbaik dan skema pembiayaan tepat.</p>
            </div>

            <div class="contact-bar-items">
                <!-- Phone -->
                <div class="contact-bar-item">
                    <div class="contact-bar-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    </div>
                    <div class="contact-bar-detail">
                        <span class="contact-lbl">Telepon</span>
                        <a href="tel:+622180927000" class="contact-val" style="text-decoration:none;color:inherit;">+62 21 8092 7000</a>
                    </div>
                </div>

                <!-- Email -->
                <div class="contact-bar-item">
                    <div class="contact-bar-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                    </div>
                    <div class="contact-bar-detail">
                        <span class="contact-lbl">Email Resmi</span>
                        <a href="mailto:info@garasigo.com" class="contact-val" style="text-decoration:none;color:inherit;">info@garasigo.com</a>
                    </div>
                </div>

                <!-- Location -->
                <div class="contact-bar-item">
                    <div class="contact-bar-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                    </div>
                    <div class="contact-bar-detail">
                        <span class="contact-lbl">Showroom Utama</span>
                        <span class="contact-val">Jl. Raya Mobil No. 123, Jakarta</span>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- Dock Tabs Interactivity Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const tabs = document.querySelectorAll('.filter-dock-tabs .dock-tab');
    const conditionSelect = document.getElementById('dockCondition');

    tabs.forEach(tab => {
        tab.addEventListener('click', function() {
            tabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            
            const cond = this.getAttribute('data-condition');
            if (conditionSelect) {
                conditionSelect.value = cond;
            }
        });
    });

    if (conditionSelect) {
        conditionSelect.addEventListener('change', function() {
            const val = this.value;
            tabs.forEach(t => {
                if (t.getAttribute('data-condition') === val) {
                    t.classList.add('active');
                } else {
                    t.classList.remove('active');
                }
            });
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
