<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pageTitle = 'Manajemen Pengguna';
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

$search = $_GET['search'] ?? '';
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$page = (int)($_GET['page'] ?? 1);
if ($page < 1) $page = 1;
$perPage = 15;
$offset = ($page - 1) * $perPage;

$query = "SELECT * FROM users WHERE role IN ('user', 'admin', 'hrd')";
$params = [];

if ($search !== '') {
    $query .= " AND (name LIKE ? OR email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($roleFilter !== '') {
    $query .= " AND role = ?";
    $params[] = $roleFilter;
}
if ($statusFilter !== '') {
    $query .= " AND status = ?";
    $params[] = $statusFilter;
}

$countQuery = str_replace("SELECT *", "SELECT COUNT(*)", $query);
$stmt = db()->prepare($countQuery);
$stmt->execute($params);
$totalRows = $stmt->fetchColumn();
$totalPages = ceil($totalRows / $perPage);

$query .= " ORDER BY created_at DESC LIMIT $perPage OFFSET $offset";
$stmt = db()->prepare($query);
$stmt->execute($params);
$users = $stmt->fetchAll();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><?= e($pageTitle) ?></h2>
                <a href="/admin/users/create.php" class="btn btn-primary">Tambah Pengguna</a>
            </div>

            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>

            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" action="index.php" class="d-flex gap-2">
                        <input type="text" name="search" class="form-control" placeholder="Cari nama atau email..." value="<?= e($search) ?>">
                        <select name="role" class="form-control">
                            <option value="">Semua Role</option>
                            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="hrd" <?= $roleFilter === 'hrd' ? 'selected' : '' ?>>HRD</option>
                            <option value="user" <?= $roleFilter === 'user' ? 'selected' : '' ?>>User</option>
                        </select>
                        <select name="status" class="form-control">
                            <option value="">Semua Status</option>
                            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                        <button type="submit" class="btn btn-secondary">Filter</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Phone</th>
                                    <th>Status</th>
                                    <th>Tanggal Daftar</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($users) > 0): ?>
                                    <?php foreach ($users as $u): ?>
                                        <tr>
                                            <td><?= e($u['id']) ?></td>
                                            <td><?= e($u['name']) ?></td>
                                            <td><?= e($u['email']) ?></td>
                                            <td><?= ucfirst(e($u['role'])) ?></td>
                                            <td><?= e($u['phone']) ?></td>
                                            <td>
                                                <?php if ($u['status'] === 'active'): ?>
                                                    <span class="badge badge-success">Active</span>
                                                <?php else: ?>
                                                    <span class="badge badge-danger">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
                                            <td>
                                                <a href="/admin/users/edit.php?id=<?= $u['id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
                                                <?php if ($u['id'] != current_user()['id']): ?>
                                                <form action="/admin/users/delete.php" method="POST" class="d-inline" data-confirm="Apakah Anda yakin ingin menghapus pengguna ini?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                                </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="text-center">Tidak ada pengguna ditemukan.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ($totalPages > 1): ?>
                        <?php
                            $currentPage = $page;
                            require __DIR__ . '/../../includes/pagination.php';
                        ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
