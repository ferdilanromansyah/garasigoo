<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pageTitle = 'Kelola Kendaraan';
$sidebarTitle = 'Admin Panel';

$sidebarMenu = [
    ['url' => '/admin/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/admin/vehicles/index.php', 'label' => 'Kendaraan', 'icon' => 'car'],
    ['url' => '/admin/brands/index.php', 'label' => 'Merek', 'icon' => 'tag'],
    ['url' => '/admin/users/index.php', 'label' => 'Users', 'icon' => 'users'],
    ['url' => '/admin/sales/index.php', 'label' => 'Sales', 'icon' => 'briefcase'],
    ['url' => '/admin/promos/index.php', 'label' => 'Promo', 'icon' => 'percent'],
    ['url' => '/admin/credits/index.php', 'label' => 'Kredit', 'icon' => 'credit'],
    ['url' => '/admin/insurance/index.php', 'label' => 'Asuransi', 'icon' => 'shield'],
    ['url' => '/admin/reports/index.php', 'label' => 'Laporan', 'icon' => 'chart'],
];

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$perPage = 15;
$offset = ($page - 1) * $perPage;

$search = isset($_GET['search']) ? $_GET['search'] : '';
$brand_id = isset($_GET['brand_id']) ? $_GET['brand_id'] : '';
$condition = isset($_GET['condition']) ? $_GET['condition'] : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(v.name LIKE :search_name OR v.model LIKE :search_model)";
    $params['search_name'] = "%$search%";
    $params['search_model'] = "%$search%";
}
if ($brand_id !== '') {
    $where[] = "v.brand_id = :brand_id";
    $params['brand_id'] = $brand_id;
}
if ($condition !== '') {
    $where[] = "v.condition = :condition";
    $params['condition'] = $condition;
}
if ($status !== '') {
    $where[] = "v.status = :status";
    $params['status'] = $status;
}

$whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// Count total
$countSql = "SELECT COUNT(*) FROM vehicles v $whereClause";
$stmt = db()->prepare($countSql);
$stmt->execute($params);
$total = $stmt->fetchColumn();
$totalPages = ceil($total / $perPage);

// Fetch data
$sql = "SELECT v.*, b.name as brand_name 
        FROM vehicles v 
        LEFT JOIN brands b ON v.brand_id = b.id 
        $whereClause 
        ORDER BY v.id DESC 
        LIMIT $perPage OFFSET $offset";
$stmt = db()->prepare($sql);
$stmt->execute($params);
$vehicles = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch brands for filter
$brands = db()->query("SELECT id, name FROM brands ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

$selectedBrandName = '';
if ($brand_id !== '') {
    foreach ($brands as $b) {
        if ($b['id'] == $brand_id) {
            $selectedBrandName = $b['name'];
            break;
        }
    }
}
$hasActiveFilters = ($search !== '' || $brand_id !== '' || $condition !== '' || $status !== '');

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.admin-filter-card {
    background: var(--white);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
    padding: 20px 24px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-sm);
}
.admin-filter-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--surface-low);
}
.admin-filter-title {
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--secondary);
    display: flex;
    align-items: center;
    gap: 8px;
}
.admin-filter-counter {
    font-size: 13px;
    color: var(--text-muted);
}
.admin-filter-counter strong {
    color: var(--primary);
}
.admin-filter-grid {
    display: grid;
    grid-template-columns: minmax(220px, 2.2fr) minmax(140px, 1.3fr) minmax(120px, 1.1fr) minmax(120px, 1.1fr) auto;
    gap: 16px;
    align-items: flex-end;
}
.filter-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.filter-label {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--neutral);
    display: flex;
    align-items: center;
    gap: 6px;
}
.search-box-wrapper {
    position: relative;
    width: 100%;
}
.search-box-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--neutral);
    pointer-events: none;
    display: flex;
    align-items: center;
    justify-content: center;
}
.search-box-wrapper .form-control {
    padding-left: 42px;
    height: 42px;
}
.admin-filter-grid .form-select {
    height: 42px;
}
.admin-filter-actions {
    display: flex;
    gap: 8px;
    align-items: center;
}
.admin-filter-actions .btn {
    height: 42px;
    padding: 0 16px;
    white-space: nowrap;
}
.filter-active-chips {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px dashed var(--border);
}
.filter-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    background: var(--surface-blue);
    color: var(--primary-dark);
    border-radius: var(--radius-pill);
    font-size: 12px;
    font-weight: 600;
}
.filter-chip-remove {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--primary);
    text-decoration: none;
    cursor: pointer;
    font-size: 14px;
    line-height: 1;
    margin-left: 2px;
}
.filter-chip-remove:hover {
    color: var(--danger);
}

@media (max-width: 1100px) {
    .admin-filter-grid {
        grid-template-columns: 1fr 1fr;
    }
    .admin-filter-actions {
        grid-column: span 2;
        justify-content: flex-end;
    }
}
@media (max-width: 640px) {
    .admin-filter-grid {
        grid-template-columns: 1fr;
    }
    .admin-filter-actions {
        grid-column: span 1;
        flex-direction: column;
    }
    .admin-filter-actions .btn {
        width: 100%;
    }
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
                <div>
                    <h1 class="h3 m-0">Kelola Kendaraan</h1>
                    <p class="text-muted" style="margin: 4px 0 0 0; font-size: 14px;">Manajemen inventaris unit, stok, harga, dan ketersediaan kendaraan</p>
                </div>
                <a href="/admin/vehicles/create.php" class="btn btn-primary">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
                    <span>Tambah Kendaraan</span>
                </a>
            </div>

            <div class="admin-filter-card">
                <div class="admin-filter-header">
                    <div class="admin-filter-title">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                        <span>Filter & Pencarian Kendaraan</span>
                    </div>
                    <div class="admin-filter-counter">
                        Total: <strong><?= number_format($total) ?></strong> unit ditemukan
                    </div>
                </div>

                <form method="GET" action="/admin/vehicles/index.php">
                    <div class="admin-filter-grid">
                        <div class="filter-group">
                            <label class="filter-label" for="filterSearch">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                <span>Pencarian</span>
                            </label>
                            <div class="search-box-wrapper">
                                <span class="search-box-icon">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                </span>
                                <input type="text" id="filterSearch" name="search" class="form-control" placeholder="Cari nama atau model..." value="<?= e($search) ?>">
                            </div>
                        </div>

                        <div class="filter-group">
                            <label class="filter-label" for="filterBrand">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                <span>Merek</span>
                            </label>
                            <select id="filterBrand" name="brand_id" class="form-select">
                                <option value="">Semua Merek</option>
                                <?php foreach ($brands as $b): ?>
                                    <option value="<?= $b['id'] ?>" <?= $brand_id == $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="filter-group">
                            <label class="filter-label" for="filterCondition">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <span>Kondisi</span>
                            </label>
                            <select id="filterCondition" name="condition" class="form-select">
                                <option value="">Semua Kondisi</option>
                                <option value="baru" <?= $condition == 'baru' ? 'selected' : '' ?>>Baru</option>
                                <option value="bekas" <?= $condition == 'bekas' ? 'selected' : '' ?>>Bekas</option>
                            </select>
                        </div>

                        <div class="filter-group">
                            <label class="filter-label" for="filterStatus">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                <span>Status</span>
                            </label>
                            <select id="filterStatus" name="status" class="form-select">
                                <option value="">Semua Status</option>
                                <option value="tersedia" <?= $status == 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                                <option value="terjual" <?= $status == 'terjual' ? 'selected' : '' ?>>Terjual</option>
                                <option value="dipesan" <?= $status == 'dipesan' ? 'selected' : '' ?>>Dipesan</option>
                            </select>
                        </div>

                        <div class="admin-filter-actions">
                            <button type="submit" class="btn btn-primary" title="Terapkan Filter">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                                <span>Filter</span>
                            </button>
                            <a href="/admin/vehicles/index.php" class="btn btn-secondary" title="Reset Semua Filter">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                                <span>Reset</span>
                            </a>
                        </div>
                    </div>

                    <?php if ($hasActiveFilters): ?>
                        <div class="filter-active-chips">
                            <span style="font-size: 12px; font-weight: 600; color: var(--text-muted); margin-right: 4px;">Filter Aktif:</span>
                            <?php if ($search !== ''): ?>
                                <span class="filter-chip">
                                    Cari: "<?= e($search) ?>"
                                    <a href="?<?= http_build_query(array_merge($_GET, ['search' => ''])) ?>" class="filter-chip-remove" title="Hapus pencarian">&times;</a>
                                </span>
                            <?php endif; ?>
                            <?php if ($selectedBrandName !== ''): ?>
                                <span class="filter-chip">
                                    Merek: <?= e($selectedBrandName) ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, ['brand_id' => ''])) ?>" class="filter-chip-remove" title="Hapus filter merek">&times;</a>
                                </span>
                            <?php endif; ?>
                            <?php if ($condition !== ''): ?>
                                <span class="filter-chip">
                                    Kondisi: <?= e(ucfirst($condition)) ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, ['condition' => ''])) ?>" class="filter-chip-remove" title="Hapus filter kondisi">&times;</a>
                                </span>
                            <?php endif; ?>
                            <?php if ($status !== ''): ?>
                                <span class="filter-chip">
                                    Status: <?= e(ucfirst($status)) ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, ['status' => ''])) ?>" class="filter-chip-remove" title="Hapus filter status">&times;</a>
                                </span>
                            <?php endif; ?>
                            <a href="/admin/vehicles/index.php" style="font-size: 12px; color: var(--danger); font-weight: 600; text-decoration: none; margin-left: 6px;">Reset Semua</a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="data-table w-100">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Gambar</th>
                                    <th>Merek</th>
                                    <th>Nama</th>
                                    <th>Kondisi</th>
                                    <th>Tahun</th>
                                    <th>Harga</th>
                                    <th>Stok</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($vehicles)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center empty-state">Tidak ada kendaraan ditemukan.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($vehicles as $v): ?>
                                        <tr>
                                            <td><?= $v['id'] ?></td>
                                            <td>
                                                <?php if ($v['image']): ?>
                                                    <img src="/uploads/vehicles/<?= e($v['image']) ?>" alt="<?= e($v['name']) ?>" style="width:54px;height:38px;object-fit:cover;border-radius:6px;border:1px solid var(--border);">
                                                <?php else: ?>
                                                    <div style="width:54px;height:38px;border-radius:6px;background:var(--surface-low);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;color:var(--neutral);font-size:10px;font-weight:600;">NO PIC</div>
                                                <?php endif; ?>
                                            </td>
                                            <td style="font-weight:600;"><?= e($v['brand_name']) ?></td>
                                            <td>
                                                <div style="font-weight:600;color:var(--secondary);"><?= e($v['name']) ?></div>
                                                <small class="text-muted"><?= e($v['model']) ?></small>
                                            </td>
                                            <td>
                                                <span class="badge badge-<?= $v['condition'] == 'baru' ? 'primary' : 'info' ?>">
                                                    <?= e(ucfirst($v['condition'])) ?>
                                                </span>
                                            </td>
                                            <td><?= e($v['year']) ?></td>
                                            <td style="font-weight:600;color:var(--primary);"><?= format_rupiah($v['price']) ?></td>
                                            <td><span style="font-weight:600;"><?= e($v['stock']) ?></span></td>
                                            <td>
                                                <?php
                                                    $bclass = 'info';
                                                    if ($v['status'] == 'tersedia') $bclass = 'success';
                                                    if ($v['status'] == 'terjual') $bclass = 'danger';
                                                    if ($v['status'] == 'dipesan') $bclass = 'warning';
                                                ?>
                                                <span class="badge badge-<?= $bclass ?>"><?= e(ucfirst($v['status'])) ?></span>
                                            </td>
                                            <td>
                                                <div class="d-flex gap-2 align-items-center">
                                                    <a href="/admin/vehicles/edit.php?id=<?= $v['id'] ?>" class="btn btn-sm btn-primary" style="padding:6px 12px;font-size:12px;border-radius:6px;">
                                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
                                                        <span>Edit</span>
                                                    </a>
                                                    <form method="POST" action="/admin/vehicles/delete.php" data-confirm="Yakin ingin menghapus kendaraan ini? Data unit dan gambar terkait akan dihapus secara permanen." style="margin:0;">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= $v['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger" style="padding:6px 12px;font-size:12px;border-radius:6px;">
                                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                                            <span>Hapus</span>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer">
                    <?php 
                    $currentPage = $page;
                    require __DIR__ . '/../../includes/pagination.php'; 
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>

