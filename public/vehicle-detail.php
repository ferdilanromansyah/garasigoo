<?php
require_once __DIR__ . '/../bootstrap.php';

$id = $_GET['id'] ?? null;
if (!$id || !is_numeric($id)) {
    http_response_code(404);
    die("Vehicle ID not provided.");
}

$db = db();

// Fetch vehicle with brand join
$stmt = $db->prepare("
    SELECT v.*, b.name AS brand_name, b.logo AS brand_logo 
    FROM vehicles v 
    JOIN brands b ON v.brand_id = b.id 
    WHERE v.id = ?
");
$stmt->execute([$id]);
$vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vehicle) {
    http_response_code(404);
    die("Vehicle not found.");
}

// Fetch vehicle images from vehicle_images table
$stmt = $db->prepare("SELECT image FROM vehicle_images WHERE vehicle_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->execute([$id]);
$gallery_images = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Build array of valid image URLs
$images = [];

// Primary image from vehicles table
if (!empty($vehicle['image']) && file_exists(__DIR__ . '/../uploads/vehicles/' . $vehicle['image'])) {
    $images[] = '/uploads/vehicles/' . $vehicle['image'];
}

// Additional gallery images from vehicle_images table
foreach ($gallery_images as $gImg) {
    if (!empty($gImg) && file_exists(__DIR__ . '/../uploads/vehicles/' . $gImg)) {
        $gUrl = '/uploads/vehicles/' . $gImg;
        if (!in_array($gUrl, $images)) {
            $images[] = $gUrl;
        }
    }
}

$hasImages = !empty($images);

// Fetch active promos for this vehicle
$stmt = $db->prepare("
    SELECT * FROM promos 
    WHERE vehicle_id = ? 
      AND status = 'active' 
      AND (start_date <= CURDATE() OR start_date IS NULL) 
      AND (end_date >= CURDATE() OR end_date IS NULL)
    ORDER BY discount DESC
");
$stmt->execute([$id]);
$promos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hasPromo = !empty($promos);
$activePromo = $hasPromo ? $promos[0] : null;
$discountAmount = $hasPromo ? $activePromo['discount'] : 0;
$finalPrice = $vehicle['price'] - $discountAmount;

// Estimated monthly installment (5 years, 20% DP, 5% p.a.)
$estLoan = $finalPrice * 0.8;
$estMonthly = ($estLoan * (1 + 0.05 * 5)) / 60;

// Fetch related vehicles (same brand or type, limit 4)
$stmt = $db->prepare("
    SELECT v.*, b.name AS brand_name, b.logo AS brand_logo
    FROM vehicles v
    JOIN brands b ON v.brand_id = b.id
    WHERE v.id != ? AND (v.brand_id = ? OR v.type = ?)
    ORDER BY (v.brand_id = ?) DESC, v.created_at DESC
    LIMIT 4
");
$stmt->execute([$id, $vehicle['brand_id'], $vehicle['type'], $vehicle['brand_id']]);
$related_vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Parse features
$featureList = [];
if (!empty($vehicle['features'])) {
    $rawFeatures = preg_split('/[,;\n]+/', $vehicle['features']);
    foreach ($rawFeatures as $f) {
        $trimmed = trim($f);
        if (!empty($trimmed)) {
            $featureList[] = $trimmed;
        }
    }
}

// WhatsApp prefilled message
$waText = "Halo GarasiGo, saya tertarik dengan unit " . $vehicle['brand_name'] . " " . $vehicle['name'] . " (" . $vehicle['year'] . ") seharga " . format_rupiah($finalPrice) . ". Apakah unit masih tersedia?";
$waUrl = "https://wa.me/6281234567890?text=" . rawurlencode($waText);

$page_title = $vehicle['brand_name'] . ' ' . $vehicle['name'] . ' - Detail Kendaraan';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/navbar.php';
?>

<style>
/* Vehicle Detail Page Scoped Styling */
.vd-container {
    max-width: 1140px;
    margin: 0 auto;
    padding: 24px 20px 64px 20px;
}

.vd-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: var(--text-muted);
    margin-bottom: 20px;
    flex-wrap: wrap;
}
.vd-breadcrumb a {
    color: var(--primary);
    text-decoration: none;
    transition: color 0.15s;
}
.vd-breadcrumb a:hover {
    text-decoration: underline;
}
.vd-breadcrumb span.divider {
    color: var(--border-strong);
}

/* Two-Column Responsive Layout */
.vd-layout-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.32fr) minmax(340px, 0.95fr);
    gap: 28px;
    align-items: start;
}

/* Left Column: Showcase & Details */
.vd-left-col {
    display: flex;
    flex-direction: column;
    gap: 24px;
    min-width: 0;
}

/* Carousel Styles */
.vd-carousel-card {
    background: #ffffff;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 12px;
    box-shadow: var(--shadow-sm);
}

.vd-carousel-viewport {
    position: relative;
    width: 100%;
    aspect-ratio: 16 / 10;
    border-radius: 12px;
    overflow: hidden;
    background: #0f172a;
    touch-action: pan-y pinch-zoom;
    user-select: none;
}

.vd-carousel-track {
    display: flex;
    width: 100%;
    height: 100%;
    transition: transform 0.35s cubic-bezier(0.22, 1, 0.36, 1);
}

.vd-carousel-slide {
    flex: 0 0 100%;
    width: 100%;
    height: 100%;
    position: relative;
}

.vd-carousel-slide img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.vd-carousel-empty {
    width: 100%;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    background: var(--surface-low);
    color: var(--text-muted);
    gap: 12px;
}

/* Floating Navigation Buttons */
.vd-carousel-nav {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background: rgba(15, 23, 42, 0.7);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.25);
    color: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.2s ease;
    z-index: 10;
    padding: 0;
}
.vd-carousel-nav:hover {
    background: var(--primary);
    border-color: var(--primary);
    transform: translateY(-50%) scale(1.08);
    box-shadow: 0 6px 16px rgba(13, 87, 228, 0.35);
}
.vd-carousel-prev { left: 14px; }
.vd-carousel-next { right: 14px; }

/* Counter Badge & Dots */
.vd-carousel-counter {
    position: absolute;
    top: 14px;
    right: 14px;
    background: rgba(15, 23, 42, 0.75);
    backdrop-filter: blur(6px);
    color: #ffffff;
    padding: 5px 12px;
    border-radius: 9999px;
    font-size: 12px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    z-index: 10;
    border: 1px solid rgba(255, 255, 255, 0.15);
}

.vd-carousel-dots {
    position: absolute;
    bottom: 14px;
    left: 50%;
    transform: translateX(-50%);
    display: flex;
    align-items: center;
    gap: 6px;
    z-index: 10;
    background: rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(4px);
    padding: 4px 10px;
    border-radius: 9999px;
}

.vd-carousel-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.5);
    border: none;
    cursor: pointer;
    transition: all 0.25s ease;
    padding: 0;
}
.vd-carousel-dot.active {
    width: 22px;
    border-radius: 9999px;
    background: var(--primary);
}

/* Thumbnail Strip */
.vd-thumbnails-strip {
    display: flex;
    gap: 10px;
    margin-top: 12px;
    overflow-x: auto;
    padding-bottom: 4px;
    scrollbar-width: thin;
}
.vd-thumbnail-btn {
    flex: 0 0 84px;
    height: 56px;
    border-radius: 8px;
    overflow: hidden;
    border: 2px solid transparent;
    opacity: 0.6;
    cursor: pointer;
    transition: all 0.2s ease;
    padding: 0;
    background: #0f172a;
}
.vd-thumbnail-btn:hover {
    opacity: 0.9;
    border-color: var(--border-strong);
}
.vd-thumbnail-btn.active {
    opacity: 1;
    border-color: var(--primary);
    box-shadow: 0 3px 8px rgba(13, 87, 228, 0.25);
}
.vd-thumbnail-btn img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

/* Detail Section Cards */
.vd-section-card {
    background: #ffffff;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 24px 28px;
    box-shadow: var(--shadow-sm);
}
.vd-section-card h2 {
    font-size: 18px;
    font-weight: 700;
    color: var(--text);
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.vd-section-card h2 svg {
    color: var(--primary);
}

.vd-desc-content {
    font-size: 14px;
    line-height: 1.7;
    color: #334155;
    white-space: pre-wrap;
}

/* Specifications Grid */
.vd-spec-table-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px 24px;
}
.vd-spec-cell {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 14px;
    background: var(--surface);
    border-radius: 8px;
    border: 1px solid #edf2f7;
}
.vd-spec-cell-label {
    font-size: 13px;
    color: var(--text-muted);
}
.vd-spec-cell-value {
    font-size: 13px;
    font-weight: 600;
    color: var(--text);
    text-align: right;
}

/* Features Pill Grid */
.vd-features-wrap {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.vd-feature-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
    border-radius: 9999px;
    font-size: 13px;
    font-weight: 600;
}
.vd-feature-pill svg {
    flex-shrink: 0;
    color: #15803d;
}

/* Right Column: Sticky Summary & Purchase Card */
.vd-right-col {
    position: sticky;
    top: 90px;
}

.vd-summary-card {
    background: #ffffff;
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.06);
}

.vd-summary-header {
    border-bottom: 1px solid var(--border);
    padding-bottom: 18px;
    margin-bottom: 18px;
}

.vd-brand-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 600;
    color: var(--text-muted);
    margin-bottom: 8px;
}
.vd-brand-badge img {
    height: 18px;
    max-width: 28px;
    object-fit: contain;
}

.vd-vehicle-title {
    font-size: 24px;
    font-weight: 800;
    color: var(--text);
    line-height: 1.25;
    margin: 4px 0 10px 0;
}

.vd-tags-row {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

/* Price Section */
.vd-price-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 20px;
}
.vd-price-original {
    font-size: 14px;
    color: var(--text-muted);
    text-decoration: line-through;
    margin-bottom: 2px;
}
.vd-price-final {
    font-size: 28px;
    font-weight: 800;
    color: var(--primary);
    line-height: 1.15;
}
.vd-installment-est {
    font-size: 12px;
    color: #475569;
    margin-top: 6px;
    display: flex;
    align-items: center;
    gap: 4px;
    font-weight: 500;
}

/* Key Highlights 2x3 Grid */
.vd-highlights-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
    margin-bottom: 22px;
}
.vd-highlight-item {
    background: #ffffff;
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 10px 12px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.vd-hl-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
}
.vd-hl-val {
    font-size: 13px;
    font-weight: 700;
    color: var(--text);
}

/* Action CTA Buttons */
.vd-actions-group {
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-bottom: 20px;
}
.btn-block {
    width: 100%;
    text-align: center;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}
.vd-btn-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}
.btn-whatsapp {
    background: #25d366;
    color: #ffffff;
    border: 1px solid #22c55e;
    font-weight: 600;
}
.btn-whatsapp:hover {
    background: #1eb855;
    color: #ffffff;
}

/* Trust Guarantee Box */
.vd-guarantee-box {
    background: #f8fafc;
    border-radius: 12px;
    padding: 14px 16px;
    border: 1px dashed var(--border-strong);
}
.vd-guarantee-title {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--secondary);
    margin-bottom: 8px;
}
.vd-guarantee-list {
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 12px;
    color: #475569;
}
.vd-guarantee-item {
    display: flex;
    align-items: center;
    gap: 6px;
}
.vd-guarantee-item svg {
    color: #059669;
    flex-shrink: 0;
}

/* Related Vehicles Section */
.vd-related-wrap {
    margin-top: 56px;
    border-top: 1px solid var(--border);
    padding-top: 36px;
}
.vd-related-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 24px;
}
.vd-related-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text);
    margin: 0;
}

/* Responsive Media Queries */
@media (max-width: 992px) {
    .vd-layout-grid {
        grid-template-columns: 1fr;
        gap: 32px;
    }
    .vd-right-col {
        position: static;
    }
}
@media (max-width: 640px) {
    .vd-container {
        padding: 16px 14px 48px 14px;
    }
    .vd-spec-table-grid {
        grid-template-columns: 1fr;
    }
    .vd-btn-row {
        grid-template-columns: 1fr;
    }
    .vd-highlights-grid {
        grid-template-columns: 1fr 1fr;
    }
}
</style>

<div class="vd-container">
    <!-- Breadcrumb Navigation -->
    <nav class="vd-breadcrumb" aria-label="Breadcrumb">
        <a href="/">Beranda</a>
        <span class="divider">&gt;</span>
        <a href="/vehicles.php">Katalog</a>
        <span class="divider">&gt;</span>
        <a href="/vehicles.php?brand=<?= e($vehicle['brand_id']) ?>"><?= e($vehicle['brand_name']) ?></a>
        <span class="divider">&gt;</span>
        <span style="color: var(--text); font-weight: 600;"><?= e($vehicle['name']) ?></span>
    </nav>

    <!-- Main Two-Column Layout -->
    <div class="vd-layout-grid">
        
        <!-- Left Column: Visual Showcase, Description, Specs & Features -->
        <div class="vd-left-col">
            
            <!-- Carousel Card -->
            <div class="vd-carousel-card">
                <div class="vd-carousel-viewport" id="carouselViewport">
                    <?php if ($hasImages): ?>
                        <div class="vd-carousel-track" id="carouselTrack">
                            <?php foreach ($images as $index => $imgUrl): ?>
                            <div class="vd-carousel-slide" data-index="<?= $index ?>">
                                <img src="<?= e($imgUrl) ?>" alt="<?= e($vehicle['name']) ?> - Tampilan <?= $index + 1 ?>">
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <?php if (count($images) > 1): ?>
                            <!-- Navigation Arrows -->
                            <button type="button" class="vd-carousel-nav vd-carousel-prev" id="carouselPrev" aria-label="Foto Sebelumnya" title="Foto Sebelumnya">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                            </button>
                            <button type="button" class="vd-carousel-nav vd-carousel-next" id="carouselNext" aria-label="Foto Selanjutnya" title="Foto Selanjutnya">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                            </button>

                            <!-- Counter Badge -->
                            <div class="vd-carousel-counter" id="carouselCounter">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                                <span id="counterText">1 / <?= count($images) ?> Foto</span>
                            </div>

                            <!-- Dots Indicator -->
                            <div class="vd-carousel-dots" id="carouselDots">
                                <?php foreach ($images as $index => $imgUrl): ?>
                                <button type="button" class="vd-carousel-dot <?= $index === 0 ? 'active' : '' ?>" data-index="<?= $index ?>" aria-label="Slide <?= $index + 1 ?>"></button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                    <?php else: ?>
                        <!-- Empty Fallback -->
                        <div class="vd-carousel-empty">
                            <svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                            <span style="font-size:14px;font-weight:600;">Foto Belum Tersedia</span>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Thumbnail Strip -->
                <?php if (count($images) > 1): ?>
                <div class="vd-thumbnails-strip" id="thumbnailsStrip">
                    <?php foreach ($images as $index => $imgUrl): ?>
                    <button type="button" class="vd-thumbnail-btn <?= $index === 0 ? 'active' : '' ?>" data-index="<?= $index ?>" aria-label="Pilih Foto <?= $index + 1 ?>">
                        <img src="<?= e($imgUrl) ?>" alt="Thumbnail <?= $index + 1 ?>" loading="lazy">
                    </button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Vehicle Description Card -->
            <?php if (!empty($vehicle['description'])): ?>
            <div class="vd-section-card">
                <h2>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                    Deskripsi Kendaraan
                </h2>
                <div class="vd-desc-content"><?= e($vehicle['description']) ?></div>
            </div>
            <?php endif; ?>

            <!-- Specifications Card -->
            <div class="vd-section-card">
                <h2>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    Spesifikasi Teknis
                </h2>
                <?php if (!empty($vehicle['specification'])): ?>
                    <div class="vd-desc-content" style="margin-bottom: 18px;"><?= e($vehicle['specification']) ?></div>
                <?php endif; ?>
                <div class="vd-spec-table-grid">
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Merek</span>
                        <span class="vd-spec-cell-value"><?= e($vehicle['brand_name']) ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Model</span>
                        <span class="vd-spec-cell-value"><?= e($vehicle['model']) ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Tipe Bodi</span>
                        <span class="vd-spec-cell-value"><?= strtoupper(e($vehicle['type'])) ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Tahun Pembuatan</span>
                        <span class="vd-spec-cell-value"><?= e($vehicle['year']) ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Transmisi</span>
                        <span class="vd-spec-cell-value"><?= ucfirst(e($vehicle['transmission'])) ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Bahan Bakar</span>
                        <span class="vd-spec-cell-value"><?= ucfirst(e($vehicle['fuel_type'])) ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Kapasitas Mesin</span>
                        <span class="vd-spec-cell-value"><?= $vehicle['engine_capacity'] ? number_format($vehicle['engine_capacity'], 0, ',', '.') . ' cc' : '-' ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Jarak Tempuh (KM)</span>
                        <span class="vd-spec-cell-value"><?= number_format($vehicle['mileage'], 0, ',', '.') ?> km</span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Warna Eksterior</span>
                        <span class="vd-spec-cell-value"><?= e($vehicle['color']) ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Lokasi Showroom</span>
                        <span class="vd-spec-cell-value"><?= e($vehicle['location'] ?? 'Jakarta Showroom') ?></span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Ketersediaan Unit</span>
                        <span class="vd-spec-cell-value"><?= e($vehicle['stock']) ?> unit</span>
                    </div>
                    <div class="vd-spec-cell">
                        <span class="vd-spec-cell-label">Kondisi Fisik</span>
                        <span class="vd-spec-cell-value"><?= ucfirst(e($vehicle['condition'])) ?></span>
                    </div>
                </div>
            </div>

            <!-- Key Features Card -->
            <?php if (!empty($featureList)): ?>
            <div class="vd-section-card">
                <h2>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                    Fitur &amp; Perlengkapan Unggulan
                </h2>
                <div class="vd-features-wrap">
                    <?php foreach ($featureList as $ft): ?>
                    <span class="vd-feature-pill">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                        <?= e($ft) ?>
                    </span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>

        <!-- Right Column: Sticky Pricing & Action Dock -->
        <div class="vd-right-col">
            <div class="vd-summary-card">
                
                <!-- Header: Brand & Title -->
                <div class="vd-summary-header">
                    <div class="vd-brand-badge">
                        <?php if (!empty($vehicle['brand_logo']) && file_exists(__DIR__ . '/../uploads/brands/' . $vehicle['brand_logo'])): ?>
                            <img src="/uploads/brands/<?= e($vehicle['brand_logo']) ?>" alt="<?= e($vehicle['brand_name']) ?>">
                        <?php endif; ?>
                        <span><?= e($vehicle['brand_name']) ?></span>
                        <span>•</span>
                        <span>Tahun <?= e($vehicle['year']) ?></span>
                    </div>

                    <h1 class="vd-vehicle-title"><?= e($vehicle['name']) ?></h1>

                    <div class="vd-tags-row">
                        <span class="badge <?= $vehicle['condition'] === 'baru' ? 'badge-primary' : 'badge-warning' ?>">
                            Mobil <?= ucfirst($vehicle['condition']) ?>
                        </span>
                        <span class="badge <?= $vehicle['status'] === 'tersedia' ? 'badge-success' : 'badge-secondary' ?>">
                            <?= ucfirst(str_replace('_', ' ', $vehicle['status'])) ?>
                        </span>
                        <?php if ($vehicle['condition'] === 'bekas'): ?>
                        <span class="badge badge-info">
                            ✓ Lolos 175-Titik Inspeksi
                        </span>
                        <?php endif; ?>
                        <?php if ($hasPromo): ?>
                        <span class="badge badge-danger">
                            Promo: <?= e($activePromo['name']) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Price Box -->
                <div class="vd-price-box">
                    <?php if ($hasPromo): ?>
                    <div class="vd-price-original"><?= format_rupiah($vehicle['price']) ?></div>
                    <?php endif; ?>
                    <div class="vd-price-final"><?= format_rupiah($finalPrice) ?></div>
                    <div class="vd-installment-est">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10"/></svg>
                        <span>Estimasi cicilan: mulai <strong><?= format_rupiah($estMonthly) ?></strong> / bulan</span>
                    </div>
                </div>

                <!-- Highlights 2x3 Grid -->
                <div class="vd-highlights-grid">
                    <div class="vd-highlight-item">
                        <span class="vd-hl-label">Odometer</span>
                        <span class="vd-hl-val"><?= number_format($vehicle['mileage'], 0, ',', '.') ?> km</span>
                    </div>
                    <div class="vd-highlight-item">
                        <span class="vd-hl-label">Transmisi</span>
                        <span class="vd-hl-val"><?= ucfirst(e($vehicle['transmission'])) ?></span>
                    </div>
                    <div class="vd-highlight-item">
                        <span class="vd-hl-label">Bahan Bakar</span>
                        <span class="vd-hl-val"><?= ucfirst(e($vehicle['fuel_type'])) ?></span>
                    </div>
                    <div class="vd-highlight-item">
                        <span class="vd-hl-label">Kapasitas</span>
                        <span class="vd-hl-val"><?= $vehicle['engine_capacity'] ? number_format($vehicle['engine_capacity'], 0, ',', '.') . ' cc' : '-' ?></span>
                    </div>
                    <div class="vd-highlight-item">
                        <span class="vd-hl-label">Warna</span>
                        <span class="vd-hl-val"><?= e($vehicle['color']) ?></span>
                    </div>
                    <div class="vd-highlight-item">
                        <span class="vd-hl-label">Lokasi</span>
                        <span class="vd-hl-val"><?= e($vehicle['location'] ?? 'Showroom') ?></span>
                    </div>
                </div>

                <!-- CTAs -->
                <div class="vd-actions-group">
                    <?php if ($vehicle['status'] === 'tersedia'): ?>
                        <a href="/user/purchase-create.php?vehicle_id=<?= $vehicle['id'] ?>&jenis_bunga=flat" class="btn btn-primary btn-block btn-lg">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                            Ajukan Pembelian Kredit
                        </a>
                        <a href="/user/purchase-create.php?vehicle_id=<?= $vehicle['id'] ?>&payment=cash" class="btn btn-secondary btn-block">
                            Beli Tunai (Cash)
                        </a>
                    <?php else: ?>
                        <button class="btn btn-secondary btn-block btn-lg" disabled>Unit Tidak Tersedia</button>
                    <?php endif; ?>

                    <div class="vd-btn-row">
                        <a href="/credit-simulation.php?vehicle_id=<?= $vehicle['id'] ?>" class="btn btn-secondary btn-block">
                            Simulasi Kredit
                        </a>
                        <a href="/insurance-simulation.php?vehicle_id=<?= $vehicle['id'] ?>" class="btn btn-secondary btn-block">
                            Simulasi Asuransi
                        </a>
                    </div>

                    <a href="<?= $waUrl ?>" target="_blank" rel="noopener noreferrer" class="btn btn-whatsapp btn-block">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                        Tanya Sales via WhatsApp
                    </a>

                    <button type="button" class="btn btn-secondary btn-block" onclick="addToCompare(<?= $vehicle['id'] ?>)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 3h5v5"/><path d="M21 3 9 15"/><path d="M9 3H4v5"/><path d="M4 3l12 12"/><path d="M3 21h5v-5"/><path d="M3 21l12-12"/><path d="M21 21h-5v-5"/><path d="M21 21 9 9"/></svg>
                        Bandingkan Kendaraan
                    </button>
                </div>

                <!-- Trust Guarantee Box -->
                <div class="vd-guarantee-box">
                    <div class="vd-guarantee-title">Jaminan Resmi GarasiGo</div>
                    <div class="vd-guarantee-list">
                        <div class="vd-guarantee-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                            <span>Garansi Mesin &amp; Transmisi 1 Tahun</span>
                        </div>
                        <div class="vd-guarantee-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            <span>100% Bebas Bekas Tabrakan Besar &amp; Banjir</span>
                        </div>
                        <div class="vd-guarantee-item">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                            <span>Kelengkapan Dokumen (BPKB &amp; STNK) Terjamin Sah</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- Related Vehicles Section -->
    <?php if (!empty($related_vehicles)): ?>
    <div class="vd-related-wrap">
        <div class="vd-related-header">
            <div>
                <h2 class="vd-related-title">Kendaraan Terkait</h2>
                <p style="color: var(--text-muted); font-size: 14px; margin-top: 4px;">Pilihan alternatif dari kategori atau merek yang sama</p>
            </div>
            <a href="/vehicles.php?brand=<?= e($vehicle['brand_id']) ?>" class="btn btn-secondary btn-sm">Lihat Semua <?= e($vehicle['brand_name']) ?> &rarr;</a>
        </div>

        <div class="vehicle-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 20px;">
            <?php foreach ($related_vehicles as $rv): ?>
            <?php
            $rImg = $rv['image'] ?? null;
            $rImgValid = !empty($rImg) && file_exists(__DIR__ . '/../uploads/vehicles/' . $rImg);
            ?>
            <a href="/vehicle-detail.php?id=<?= $rv['id'] ?>" class="vehicle-card" style="text-decoration: none; color: inherit; display: flex; flex-direction: column; background: white; border-radius: 12px; overflow: hidden; border: 1px solid var(--border); transition: transform 0.2s, box-shadow 0.2s;">
                <div style="aspect-ratio: 16/10; overflow: hidden; background: #0f172a; position: relative;">
                    <?php if ($rImgValid): ?>
                        <img src="/uploads/vehicles/<?= e($rImg) ?>" alt="<?= e($rv['name']) ?>" style="width: 100%; height: 100%; object-fit: cover;" loading="lazy">
                    <?php else: ?>
                        <div style="width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;background:var(--surface-low);color:var(--text-muted);gap:6px;">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                            <span style="font-size:11px;font-weight:600;"><?= e($rv['brand_name']) ?></span>
                        </div>
                    <?php endif; ?>
                    <span class="badge <?= $rv['condition'] === 'baru' ? 'badge-primary' : 'badge-warning' ?>" style="position: absolute; top: 10px; left: 10px; font-size: 11px;">
                        <?= ucfirst($rv['condition']) ?>
                    </span>
                </div>
                <div style="padding: 16px; display: flex; flex-direction: column; flex: 1;">
                    <div style="font-size: 12px; color: var(--text-muted); margin-bottom: 4px; display: flex; align-items: center; gap: 6px;">
                        <?php if (!empty($rv['brand_logo']) && file_exists(__DIR__ . '/../uploads/brands/' . $rv['brand_logo'])): ?>
                            <img src="/uploads/brands/<?= e($rv['brand_logo']) ?>" alt="<?= e($rv['brand_name']) ?>" style="width: 14px; height: 14px; object-fit: contain;">
                        <?php endif; ?>
                        <span><?= e($rv['brand_name']) ?> • <?= e($rv['year']) ?></span>
                    </div>
                    <div style="font-weight: 700; font-size: 15px; margin-bottom: 6px; color: var(--text);"><?= e($rv['name']) ?></div>
                    <div style="color: var(--primary); font-weight: 800; font-size: 16px; margin-top: auto;"><?= format_rupiah($rv['price']) ?></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- Vanilla JS Carousel Controller -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const track = document.getElementById('carouselTrack');
    const viewport = document.getElementById('carouselViewport');
    const prevBtn = document.getElementById('carouselPrev');
    const nextBtn = document.getElementById('carouselNext');
    const counterText = document.getElementById('counterText');
    const dots = document.querySelectorAll('.vd-carousel-dot');
    const thumbnails = document.querySelectorAll('.vd-thumbnail-btn');
    
    if (!track) return;
    
    const slides = track.querySelectorAll('.vd-carousel-slide');
    const totalSlides = slides.length;
    if (totalSlides <= 1) return;
    
    let currentIndex = 0;
    
    function updateCarousel(newIndex) {
        if (newIndex < 0) {
            currentIndex = totalSlides - 1;
        } else if (newIndex >= totalSlides) {
            currentIndex = 0;
        } else {
            currentIndex = newIndex;
        }
        
        // Translate track
        track.style.transform = `translateX(-${currentIndex * 100}%)`;
        
        // Update Counter
        if (counterText) {
            counterText.textContent = `${currentIndex + 1} / ${totalSlides} Foto`;
        }
        
        // Update Dots
        dots.forEach((dot, idx) => {
            if (idx === currentIndex) {
                dot.classList.add('active');
            } else {
                dot.classList.remove('active');
            }
        });
        
        // Update Thumbnails
        thumbnails.forEach((thumb, idx) => {
            if (idx === currentIndex) {
                thumb.classList.add('active');
                // Scroll thumbnail into view smoothly if in scrollable strip
                thumb.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            } else {
                thumb.classList.remove('active');
            }
        });
    }
    
    // Global function for onclick on thumbnails or external buttons
    window.goToSlide = function(index) {
        updateCarousel(index);
    };
    
    // Attach buttons
    if (prevBtn) {
        prevBtn.addEventListener('click', function(e) {
            e.preventDefault();
            updateCarousel(currentIndex - 1);
        });
    }
    
    if (nextBtn) {
        nextBtn.addEventListener('click', function(e) {
            e.preventDefault();
            updateCarousel(currentIndex + 1);
        });
    }
    
    // Attach dots
    dots.forEach((dot) => {
        dot.addEventListener('click', function(e) {
            e.preventDefault();
            const idx = parseInt(this.getAttribute('data-index'), 10);
            updateCarousel(idx);
        });
    });
    
    // Attach thumbnails
    thumbnails.forEach((thumb) => {
        thumb.addEventListener('click', function(e) {
            e.preventDefault();
            const idx = parseInt(this.getAttribute('data-index'), 10);
            updateCarousel(idx);
        });
    });
    
    // Keyboard navigation (ArrowLeft & ArrowRight)
    document.addEventListener('keydown', function(e) {
        // Ignore if user is currently typing in an input or textarea
        if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) return;
        
        if (e.key === 'ArrowLeft') {
            updateCarousel(currentIndex - 1);
        } else if (e.key === 'ArrowRight') {
            updateCarousel(currentIndex + 1);
        }
    });
    
    // Touch swipe support
    let startX = 0;
    let currentX = 0;
    let isSwiping = false;
    
    viewport.addEventListener('touchstart', function(e) {
        if (e.touches.length === 1) {
            startX = e.touches[0].clientX;
            isSwiping = true;
        }
    }, { passive: true });
    
    viewport.addEventListener('touchmove', function(e) {
        if (!isSwiping) return;
        currentX = e.touches[0].clientX;
    }, { passive: true });
    
    viewport.addEventListener('touchend', function(e) {
        if (!isSwiping) return;
        isSwiping = false;
        const diffX = startX - currentX;
        if (Math.abs(diffX) > 40) {
            if (diffX > 0) {
                // Swiped left -> next slide
                updateCarousel(currentIndex + 1);
            } else {
                // Swiped right -> prev slide
                updateCarousel(currentIndex - 1);
            }
        }
    });
});

// Compare helper
function addToCompare(vehicleId) {
    let compareList = JSON.parse(localStorage.getItem('garasigo_compare')) || [];
    if (!compareList.includes(vehicleId)) {
        if (compareList.length >= 4) {
            alert('Maksimal 4 kendaraan untuk dibandingkan secara bersamaan.');
            return;
        }
        compareList.push(vehicleId);
        localStorage.setItem('garasigo_compare', JSON.stringify(compareList));
        if (confirm('Kendaraan berhasil ditambahkan ke komparasi. Ingin membuka halaman komparasi sekarang?')) {
            window.location.href = '/compare.php?ids=' + compareList.join(',');
        }
    } else {
        alert('Kendaraan ini sudah ada dalam daftar perbandingan Anda.');
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
