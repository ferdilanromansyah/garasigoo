<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$id = $_GET['id'] ?? null;
if (!$id) {
    flash('error', 'ID pengguna tidak valid.');
    redirect('/admin/users/index.php');
}

$stmt = db()->prepare("SELECT * FROM users WHERE id = ? AND role IN ('user', 'admin', 'hrd')");
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    flash('error', 'Pengguna tidak ditemukan.');
    redirect('/admin/users/index.php');
}

$pageTitle = 'Edit Pengguna: ' . $user['name'];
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

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'user';
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $status = $_POST['status'] ?? 'active';

    if (!$name) $errors[] = 'Nama wajib diisi.';
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email tidak valid.';
    if (!in_array($role, ['user', 'admin', 'hrd'])) $errors[] = 'Role tidak valid.';
    if (!in_array($status, ['active', 'inactive'])) $errors[] = 'Status tidak valid.';

    if (empty($errors)) {
        $stmtCheck = db()->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmtCheck->execute([$email, $id]);
        if ($stmtCheck->fetch()) {
            $errors[] = 'Email sudah digunakan oleh pengguna lain.';
        }
    }

    if (empty($errors)) {
        if (!empty($password)) {
            if (strlen($password) < 6) {
                $errors[] = 'Password minimal 6 karakter.';
            } else {
                $hashed = password_hash($password, PASSWORD_BCRYPT);
                $stmtUpdate = db()->prepare("UPDATE users SET name=?, email=?, password=?, role=?, phone=?, address=?, status=?, updated_at=NOW() WHERE id=?");
                $success = $stmtUpdate->execute([$name, $email, $hashed, $role, $phone, $address, $status, $id]);
            }
        } else {
            $stmtUpdate = db()->prepare("UPDATE users SET name=?, email=?, role=?, phone=?, address=?, status=?, updated_at=NOW() WHERE id=?");
            $success = $stmtUpdate->execute([$name, $email, $role, $phone, $address, $status, $id]);
        }

        if (empty($errors) && $success) {
            log_activity(current_user()['id'], 'update', 'users', $id, "Mengubah pengguna: $email");
            flash('success', 'Data pengguna berhasil diperbarui.');
            redirect('/admin/users/index.php');
        } elseif (empty($errors)) {
            $errors[] = 'Gagal menyimpan perubahan.';
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><?= e($pageTitle) ?></h2>
                <a href="/admin/users/index.php" class="btn btn-secondary">Kembali</a>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul>
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-body">
                    <form method="POST" action="">
                        <?= csrf_field() ?>
                        
                        <div class="form-group">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="name" class="form-control" value="<?= e($_POST['name'] ?? $user['name']) ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? $user['email']) ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control">
                            <small class="text-muted">Kosongkan jika tidak ingin mengubah password. Minimal 6 karakter.</small>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Role</label>
                            <select name="role" class="form-control" required>
                                <?php $selectedRole = $_POST['role'] ?? $user['role']; ?>
                                <option value="user" <?= $selectedRole === 'user' ? 'selected' : '' ?>>User</option>
                                <option value="hrd" <?= $selectedRole === 'hrd' ? 'selected' : '' ?>>HRD</option>
                                <option value="admin" <?= $selectedRole === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">No. Telepon</label>
                            <input type="text" name="phone" class="form-control" value="<?= e($_POST['phone'] ?? $user['phone']) ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Alamat</label>
                            <textarea name="address" class="form-control" rows="3"><?= e($_POST['address'] ?? $user['address']) ?></textarea>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control" required>
                                <?php $selectedStatus = $_POST['status'] ?? $user['status']; ?>
                                <option value="active" <?= $selectedStatus === 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= $selectedStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <div class="form-group mt-4">
                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
