<?php
require_once __DIR__ . '/../bootstrap.php';

// Pagination setup
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = $page > 0 ? $page : 1;
$perPage = 12;
$offset = ($page - 1) * $perPage;

// Base query
$select = "SELECT v.*, b.name as brand_name, b.slug as brand_slug, b.logo as brand_logo 
           FROM vehicles v 
           JOIN brands b ON v.brand_id = b.id";
$countSql = "SELECT COUNT(*) FROM vehicles v JOIN brands b ON v.brand_id = b.id";

// Where clauses
$wheres = ["v.status = 'tersedia'"];
$params = [];

// Filters
$search = $_GET['search'] ?? '';
if (!empty($search)) {
    $wheres[] = "(v.name LIKE ? OR v.model LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$brand_slug = $_GET['brand'] ?? '';
if (!empty($brand_slug)) {
    $wheres[] = "b.slug = ?";
    $params[] = $brand_slug;
}

$condition = $_GET['condition'] ?? '';
if (!empty($condition) && in_array($condition, ['baru', 'bekas'])) {
    $wheres[] = "v.condition = ?";
    $params[] = $condition;
}

$type = $_GET['type'] ?? '';
if (!empty($type)) {
    $wheres[] = "v.type = ?";
    $params[] = $type;
}

$transmission = $_GET['transmission'] ?? '';
if (!empty($transmission)) {
    $wheres[] = "v.transmission = ?";
    $params[] = $transmission;
}

$fuel_type = $_GET['fuel_type'] ?? '';
if (!empty($fuel_type)) {
    $wheres[] = "v.fuel_type = ?";
    $params[] = $fuel_type;
}

$year_min = $_GET['year_min'] ?? '';
if (!empty($year_min)) {
    $wheres[] = "v.year >= ?";
    $params[] = $year_min;
}

$year_max = $_GET['year_max'] ?? '';
if (!empty($year_max)) {
    $wheres[] = "v.year <= ?";
    $params[] = $year_max;
}

$price_min = $_GET['price_min'] ?? '';
if (!empty($price_min)) {
    $wheres[] = "v.price >= ?";
    $params[] = $price_min;
}

$price_max = $_GET['price_max'] ?? '';
if (!empty($price_max)) {
    $wheres[] = "v.price <= ?";
    $params[] = $price_max;
}

// Construct WHERE string
$whereSql = '';
if (count($wheres) > 0) {
    $whereSql = " WHERE " . implode(" AND ", $wheres);
}

// Order by
$sort = $_GET['sort'] ?? 'newest';
$orderSql = " ORDER BY v.created_at DESC";
if ($sort === 'price_asc') {
    $orderSql = " ORDER BY v.price ASC";
} elseif ($sort === 'price_desc') {
    $orderSql = " ORDER BY v.price DESC";
} elseif ($sort === 'year_desc') {
    $orderSql = " ORDER BY v.year DESC";
}

$pdo = db();

// Total count
$stmtCount = $pdo->prepare($countSql . $whereSql);
$stmtCount->execute($params);
$total = $stmtCount->fetchColumn();
$totalPages = ceil($total / $perPage);

// Fetch data
$sql = $select . $whereSql . $orderSql . " LIMIT $perPage OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch active brands
$stmtBrands = $pdo->query("SELECT * FROM brands WHERE status = 'active' ORDER BY name ASC");
$activeBrands = $stmtBrands->fetchAll(PDO::FETCH_ASSOC);

// Define query string without page for pagination
$qs = $_GET;
unset($qs['page']);
$paginationUrl = 'vehicles.php' . (!empty($qs) ? '?' . http_build_query($qs) : '');

$pageTitle = 'Katalog Kendaraan';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';
?>

<style>
.filter-dock {
    background-color: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 32px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
}
.filter-grid {
    display: grid;
    grid-template-columns: repeat(1, 1fr);
    gap: 16px;
}
@media (min-width: 768px) {
    .filter-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}
@media (min-width: 1024px) {
    .filter-grid {
        grid-template-columns: repeat(4, 1fr);
    }
}
.brand-circles {
    display: flex;
    gap: 16px;
    margin-bottom: 24px;
    overflow-x: auto;
    padding-bottom: 8px;
}
.brand-circle {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-decoration: none;
    color: var(--secondary);
    min-width: 70px;
}
.brand-circle-icon {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    background-color: #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 8px;
    border: 2px solid transparent;
    transition: all 0.2s;
}
.brand-circle-icon img {
    max-width: 32px;
    max-height: 32px;
    object-fit: contain;
}
.brand-circle.active .brand-circle-icon, .brand-circle:hover .brand-circle-icon {
    border-color: var(--primary);
    background-color: #eff6ff;
}
.brand-circle span {
    font-size: 0.75rem;
    font-weight: 500;
}

.vehicle-grid {
    display: grid;
    grid-template-columns: repeat(1, 1fr);
    gap: 24px;
}
@media (min-width: 768px) {
    .vehicle-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}
@media (min-width: 1024px) {
    .vehicle-grid {
        grid-template-columns: repeat(4, 1fr);
    }
}
.vehicle-card {
    background: #fff;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    position: relative;
    transition: transform 0.2s, box-shadow 0.2s;
}
.vehicle-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
}
.vehicle-card-image-wrap {
    position: relative;
    width: 100%;
    aspect-ratio: 16 / 10;
    overflow: hidden;
    background-color: #0f172a;
    display: block;
}
.vehicle-card-image-wrap img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.25s ease;
}
.vehicle-card:hover .vehicle-card-image-wrap img {
    transform: scale(1.04);
}
.vehicle-badge {
    position: absolute;
    top: 12px;
    left: 12px;
    z-index: 10;
}
.vehicle-card-body {
    padding: 16px;
    flex: 1;
    display: flex;
    flex-direction: column;
}
.vehicle-card-brand {
    font-size: 0.75rem;
    text-transform: uppercase;
    color: #64748b;
    font-weight: 600;
    margin-bottom: 4px;
}
.vehicle-card-title {
    font-size: 1.125rem;
    font-weight: 700;
    color: #0f172a;
    margin: 0 0 8px 0;
    line-height: 1.3;
}
.vehicle-card-year {
    font-size: 0.875rem;
    color: #475569;
    margin-bottom: 12px;
}
.vehicle-card-price {
    font-size: 1.25rem;
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 16px;
}
.vehicle-card-specs {
    display: flex;
    gap: 8px;
    font-size: 0.75rem;
    color: #475569;
    margin-bottom: 16px;
    flex-wrap: wrap;
}
.vehicle-card-specs span {
    background: #f1f5f9;
    padding: 4px 8px;
    border-radius: 4px;
}
.vehicle-card-location {
    font-size: 0.75rem;
    color: #64748b;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 4px;
}
.verification-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: #059669;
    font-size: 0.75rem;
    font-weight: 600;
    background: #d1fae5;
    padding: 2px 8px;
    border-radius: 9999px;
    margin-bottom: 12px;
    align-self: flex-start;
}
.vehicle-card-actions {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 8px;
    margin-top: auto;
}
</style>

<div class="container" style="padding-top: 40px; padding-bottom: 60px;">
    <h1 style="margin-bottom: 24px;">Katalog Kendaraan</h1>

    <div class="filter-dock">
        <?php if (!empty($activeBrands)): ?>
        <div class="brand-circles">
            <a href="vehicles.php" class="brand-circle <?= empty($brand_slug) ? 'active' : '' ?>">
                <div class="brand-circle-icon">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9h16"/><path d="M4 15h16"/><path d="M10 3L8 21"/><path d="M16 3l-2 18"/></svg>
                </div>
                <span>Semua Merek</span>
            </a>
            <?php foreach ($activeBrands as $brand): ?>
            <a href="vehicles.php?brand=<?= e($brand['slug']) ?>" class="brand-circle <?= $brand_slug === $brand['slug'] ? 'active' : '' ?>">
                <div class="brand-circle-icon">
                    <?php if (!empty($brand['logo']) && file_exists(__DIR__ . '/../uploads/brands/' . $brand['logo'])): ?>
                    <img src="/uploads/brands/<?= e($brand['logo']) ?>" alt="<?= e($brand['name']) ?>" loading="lazy">
                    <?php else: ?>
                    <span style="font-size:14px;font-weight:700;color:var(--text-muted);"><?= e(substr($brand['name'], 0, 2)) ?></span>
                    <?php endif; ?>
                </div>
                <span><?= e($brand['name']) ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="GET" action="vehicles.php">
            <div class="filter-grid">
                <div class="form-group">
                    <label class="form-label">Cari Mobil</label>
                    <input type="text" name="search" class="form-control" placeholder="Nama, Model..." value="<?= e($search) ?>">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Merek</label>
                    <select name="brand" class="form-control">
                        <option value="">Semua Merek</option>
                        <?php foreach ($activeBrands as $brand): ?>
                        <option value="<?= e($brand['slug']) ?>" <?= $brand_slug === $brand['slug'] ? 'selected' : '' ?>><?= e($brand['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Kondisi</label>
                    <select name="condition" class="form-control">
                        <option value="">Semua Kondisi</option>
                        <option value="baru" <?= $condition === 'baru' ? 'selected' : '' ?>>Baru</option>
                        <option value="bekas" <?= $condition === 'bekas' ? 'selected' : '' ?>>Bekas</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Tipe Body</label>
                    <select name="type" class="form-control">
                        <option value="">Semua Tipe</option>
                        <option value="SUV" <?= $type === 'SUV' ? 'selected' : '' ?>>SUV</option>
                        <option value="MPV" <?= $type === 'MPV' ? 'selected' : '' ?>>MPV</option>
                        <option value="Sedan" <?= $type === 'Sedan' ? 'selected' : '' ?>>Sedan</option>
                        <option value="Hatchback" <?= $type === 'Hatchback' ? 'selected' : '' ?>>Hatchback</option>
                        <option value="Pickup" <?= $type === 'Pickup' ? 'selected' : '' ?>>Pickup</option>
                        <option value="Coupe" <?= $type === 'Coupe' ? 'selected' : '' ?>>Coupe</option>
                        <option value="Wagon" <?= $type === 'Wagon' ? 'selected' : '' ?>>Wagon</option>
                        <option value="Van" <?= $type === 'Van' ? 'selected' : '' ?>>Van</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Transmisi</label>
                    <select name="transmission" class="form-control">
                        <option value="">Semua Transmisi</option>
                        <option value="manual" <?= $transmission === 'manual' ? 'selected' : '' ?>>Manual</option>
                        <option value="automatic" <?= $transmission === 'automatic' ? 'selected' : '' ?>>Automatic</option>
                        <option value="cvt" <?= $transmission === 'cvt' ? 'selected' : '' ?>>CVT</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Bahan Bakar</label>
                    <select name="fuel_type" class="form-control">
                        <option value="">Semua Bahan Bakar</option>
                        <option value="bensin" <?= $fuel_type === 'bensin' ? 'selected' : '' ?>>Bensin</option>
                        <option value="diesel" <?= $fuel_type === 'diesel' ? 'selected' : '' ?>>Diesel</option>
                        <option value="hybrid" <?= $fuel_type === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                        <option value="listrik" <?= $fuel_type === 'listrik' ? 'selected' : '' ?>>Listrik</option>
                    </select>
                </div>

                <div class="form-group" style="display: flex; gap: 8px;">
                    <div style="flex: 1;">
                        <label class="form-label">Harga Min</label>
                        <input type="number" name="price_min" class="form-control" placeholder="Rp" value="<?= e($price_min) ?>">
                    </div>
                    <div style="flex: 1;">
                        <label class="form-label">Harga Max</label>
                        <input type="number" name="price_max" class="form-control" placeholder="Rp" value="<?= e($price_max) ?>">
                    </div>
                </div>
                
                <div class="form-group" style="display: flex; gap: 8px;">
                    <div style="flex: 1;">
                        <label class="form-label">Tahun Min</label>
                        <select name="year_min" class="form-control">
                            <option value="">Dari</option>
                            <?php for($y = date('Y'); $y >= 1990; $y--): ?>
                            <option value="<?= $y ?>" <?= $year_min == $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div style="flex: 1;">
                        <label class="form-label">Tahun Max</label>
                        <select name="year_max" class="form-control">
                            <option value="">Sampai</option>
                            <?php for($y = date('Y'); $y >= 1990; $y--): ?>
                            <option value="<?= $y ?>" <?= $year_max == $y ? 'selected' : '' ?>><?= $y ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Urutkan Berdasarkan</label>
                    <select name="sort" class="form-control">
                        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Terbaru</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Harga Termurah</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Harga Termahal</option>
                        <option value="year_desc" <?= $sort === 'year_desc' ? 'selected' : '' ?>>Tahun Termuda</option>
                    </select>
                </div>

                <div class="form-group" style="display: flex; align-items: flex-end; gap: 8px;">
                    <button type="submit" class="btn btn-primary" style="flex: 2;">Terapkan Filter</button>
                    <a href="vehicles.php" class="btn btn-secondary" style="flex: 1; text-align: center;">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <p style="margin-bottom: 24px; color: #64748b; font-weight: 500;">
        Menampilkan <?= count($vehicles) ?> dari total <?= $total ?> kendaraan
    </p>

    <?php if (empty($vehicles)): ?>
        <div class="empty-state">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: #94a3b8; margin-bottom: 16px;"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <h3 style="margin-bottom: 8px; font-size: 1.25rem; font-weight: 600;">Tidak ada kendaraan ditemukan</h3>
            <p style="color: #64748b;">Coba ubah kriteria pencarian atau filter Anda.</p>
        </div>
    <?php else: ?>
        <div class="vehicle-grid">
            <?php foreach ($vehicles as $vehicle): ?>
            <div class="vehicle-card">
                <?php if ($vehicle['condition'] === 'baru'): ?>
                    <span class="vehicle-badge badge badge-primary">Baru</span>
                <?php else: ?>
                    <span class="vehicle-badge badge badge-warning">Bekas</span>
                <?php endif; ?>
                
                <?php
                // Fetch valid vehicle image
                $cardImg = $vehicle['image'] ?? null;
                $cardImgValid = !empty($cardImg) && file_exists(__DIR__ . '/../uploads/vehicles/' . $cardImg);
                
                if (!$cardImgValid) {
                    $stmtImg = $pdo->prepare("SELECT image FROM vehicle_images WHERE vehicle_id = ? ORDER BY sort_order ASC, id ASC");
                    $stmtImg->execute([$vehicle['id']]);
                    $allImgs = $stmtImg->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($allImgs as $cand) {
                        if (!empty($cand) && file_exists(__DIR__ . '/../uploads/vehicles/' . $cand)) {
                            $cardImg = $cand;
                            $cardImgValid = true;
                            break;
                        }
                    }
                }
                ?>
                <a href="/vehicle-detail.php?id=<?= e($vehicle['id']) ?>" class="vehicle-card-image-wrap" title="Lihat Detail <?= e($vehicle['brand_name']) ?> <?= e($vehicle['name']) ?>">
                    <?php if ($cardImgValid): ?>
                        <img src="/uploads/vehicles/<?= e($cardImg) ?>" alt="<?= e($vehicle['name']) ?>" loading="lazy">
                    <?php else: ?>
                        <div style="width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#94a3b8;gap:8px;background:var(--surface-low);">
                            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                            <span style="font-size:12px;font-weight:600;color:var(--text-muted);"><?= e($vehicle['brand_name']) ?></span>
                        </div>
                    <?php endif; ?>
                </a>
                
                <div class="vehicle-card-body">
                    <div class="vehicle-card-brand" style="display:inline-flex;align-items:center;gap:6px;">
                        <?php if (!empty($vehicle['brand_logo']) && file_exists(__DIR__ . '/../uploads/brands/' . $vehicle['brand_logo'])): ?>
                            <img src="/uploads/brands/<?= e($vehicle['brand_logo']) ?>" alt="<?= e($vehicle['brand_name']) ?>" style="width:16px;height:16px;object-fit:contain;vertical-align:middle;">
                        <?php endif; ?>
                        <span><?= e($vehicle['brand_name']) ?></span>
                    </div>
                    <h3 class="vehicle-card-title"><?= e($vehicle['name']) ?></h3>
                    <div class="vehicle-card-year">Tahun <?= e($vehicle['year']) ?></div>
                    <div class="vehicle-card-price"><?= format_rupiah($vehicle['price']) ?></div>
                    
                    <div class="vehicle-card-specs">
                        <span><?= number_format($vehicle['mileage'], 0, ',', '.') ?> km</span>
                        <span><?= ucfirst(e($vehicle['transmission'])) ?></span>
                        <span><?= ucfirst(e($vehicle['fuel_type'])) ?></span>
                    </div>
                    
                    <div class="vehicle-card-location">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                        <?= e($vehicle['location'] ?? '-') ?>
                    </div>
                    
                    <?php if ($vehicle['condition'] === 'bekas'): ?>
                    <div class="verification-badge">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="M22 4 12 14.01l-3-3"/></svg>
                        Terverifikasi
                    </div>
                    <?php endif; ?>
                    
                    <div class="vehicle-card-actions">
                        <a href="/vehicle-detail.php?id=<?= e($vehicle['id']) ?>" class="btn btn-primary btn-sm">Lihat Detail</a>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="addToCompare(<?= $vehicle['id'] ?>)" title="Bandingkan">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin:0;"><path d="M16 3h5v5"/><path d="M21 3 9 15"/><path d="M9 3H4v5"/><path d="M4 3l12 12"/><path d="M3 21h5v-5"/><path d="M3 21l12-12"/><path d="M21 21h-5v-5"/><path d="M21 21 9 9"/></svg>
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($totalPages > 1): ?>
        <div style="margin-top: 40px; display: flex; justify-content: center;">
            <?php
            $currentPage = $page;
            $baseUrl = $paginationUrl;
            require __DIR__ . '/../includes/pagination.php';
            ?>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function addToCompare(vehicleId) {
    let compareList = JSON.parse(localStorage.getItem('garasigo_compare')) || [];
    if (!compareList.includes(vehicleId)) {
        if (compareList.length >= 4) {
            showCustomAlert({
                title: 'Batas Komparasi',
                message: 'Maksimal 4 kendaraan untuk dibandingkan secara bersamaan.',
                type: 'warning'
            });
            return;
        }
        compareList.push(vehicleId);
        localStorage.setItem('garasigo_compare', JSON.stringify(compareList));
        showCustomConfirm({
            title: 'Mobil Ditambahkan',
            message: 'Kendaraan berhasil ditambahkan ke komparasi. Ingin membuka halaman perbandingan sekarang?',
            confirmText: 'Buka Komparasi',
            cancelText: 'Lanjut Pilih Mobil',
            type: 'primary',
            onConfirm: function() {
                window.location.href = '/compare.php?ids=' + compareList.join(',');
            }
        });
    } else {
        showCustomAlert({
            title: 'Sudah Ada',
            message: 'Kendaraan ini sudah ada dalam daftar perbandingan Anda.',
            type: 'info'
        });
    }
}
</script>

<?php
require_once __DIR__ . '/../includes/footer.php';
