<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
$user_id = current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        
        if (empty($name)) {
            flash('error', 'Nama harus diisi.');
        } else {
            $stmt = $pdo->prepare("UPDATE users SET name = ?, phone = ?, address = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$name, $phone, $address, $user_id]);
            
            // Update session
            $_SESSION['user']['name'] = $name;
            flash('success', 'Profil berhasil diperbarui.');
            log_activity($user_id, 'update_profile', 'users', $user_id, 'User updated profile info');
        }
    } elseif ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $hash = $stmt->fetchColumn();
        
        if (!password_verify($current_password, $hash)) {
            flash('error', 'Password saat ini tidak cocok.');
        } elseif (strlen($new_password) < 6) {
            flash('error', 'Password baru minimal 6 karakter.');
        } elseif ($new_password !== $confirm_password) {
            flash('error', 'Konfirmasi password tidak cocok.');
        } else {
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$new_hash, $user_id]);
            
            flash('success', 'Password berhasil diubah.');
            log_activity($user_id, 'change_password', 'users', $user_id, 'User changed password');
        }
    }
    
    redirect('/user/profile.php');
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$u = $stmt->fetch();

$sidebarTitle = 'User Panel';
$sidebarMenu = [
    ['url' => '/user/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/user/simulations.php', 'label' => 'Simulasi Saya', 'icon' => 'percent'],
    ['url' => '/user/purchases.php', 'label' => 'Pengajuan Pembelian', 'icon' => 'cart'],
    ['url' => '/user/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/user/service-bookings.php', 'label' => 'Booking Servis', 'icon' => 'wrench'],
    ['url' => '/user/profile.php', 'label' => 'Profil', 'icon' => 'user'],
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
        <h1 class="h3 mb-4">Profil Saya</h1>
        
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="row">
            <div class="col-md-7 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Informasi Pribadi</h5>
                    </div>
                    <div class="card-body">
                        <form action="" method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_profile">
                            
                            <div class="form-group mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control bg-light" value="<?= e($u['email']) ?>" readonly>
                                <small class="text-muted">Email tidak dapat diubah.</small>
                            </div>
                            
                            <div class="form-group mb-3">
                                <label class="form-label" for="name">Nama Lengkap</label>
                                <input type="text" name="name" id="name" class="form-control" value="<?= e($u['name']) ?>" required>
                            </div>
                            
                            <div class="form-group mb-3">
                                <label class="form-label" for="phone">Nomor HP / WhatsApp</label>
                                <input type="text" name="phone" id="phone" class="form-control" value="<?= e($u['phone']) ?>">
                            </div>
                            
                            <div class="form-group mb-4">
                                <label class="form-label" for="address">Alamat Lengkap</label>
                                <textarea name="address" id="address" class="form-control" rows="3"><?= e($u['address']) ?></textarea>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-5 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Ubah Password</h5>
                    </div>
                    <div class="card-body">
                        <form action="" method="POST">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="change_password">
                            
                            <div class="form-group mb-3">
                                <label class="form-label" for="current_password">Password Saat Ini</label>
                                <input type="password" name="current_password" id="current_password" class="form-control" required>
                            </div>
                            
                            <div class="form-group mb-3">
                                <label class="form-label" for="new_password">Password Baru</label>
                                <input type="password" name="new_password" id="new_password" class="form-control" required minlength="6">
                            </div>
                            
                            <div class="form-group mb-4">
                                <label class="form-label" for="confirm_password">Konfirmasi Password Baru</label>
                                <input type="password" name="confirm_password" id="confirm_password" class="form-control" required minlength="6">
                            </div>
                            
                            <button type="submit" class="btn btn-outline-primary">Ubah Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
