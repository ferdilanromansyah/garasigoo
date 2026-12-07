<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pageTitle = 'Tambah Merek';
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
    if (!verify_csrf()) {
        $errors[] = 'Invalid CSRF token.';
    } else {
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $country = trim($_POST['country'] ?? '');
        $status = $_POST['status'] ?? 'active';

        if (empty($name)) $errors['name'] = 'Nama merek harus diisi.';
        if (empty($slug)) $errors['slug'] = 'Slug harus diisi.';

        // Check duplicate slug
        $stmt = db()->prepare("SELECT COUNT(*) FROM brands WHERE slug = :slug");
        $stmt->execute(['slug' => $slug]);
        if ($stmt->fetchColumn() > 0) {
            $errors['slug'] = 'Slug sudah digunakan.';
        }

        $filename = null;
        if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['logo']['tmp_name'];
            $size = $_FILES['logo']['size'];
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'webp', 'svg'];
            $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'];
            
            if (!in_array($ext, $allowed)) {
                $errors['logo'] = 'Format logo tidak diizinkan. Gunakan JPG, PNG, WEBP, atau SVG.';
            } elseif ($size > 2 * 1024 * 1024) {
                $errors['logo'] = 'Ukuran logo maksimal 2MB.';
            } else {
                $mime = mime_content_type($tmp);
                if (!in_array($mime, $allowedMimes) && $mime !== 'text/plain' && $mime !== 'image/svg+xml') {
                    $errors['logo'] = 'File harus berupa gambar JPG, PNG, WEBP, atau SVG valid.';
                } else {
                    $uploadDir = __DIR__ . '/../../uploads/brands/';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    $filename = uniqid('brand_') . '.' . $ext;
                    if (!move_uploaded_file($tmp, $uploadDir . $filename)) {
                        $errors['logo'] = 'Gagal mengupload logo.';
                    }
                }
            }
        }

        if (empty($errors)) {
            $sql = "INSERT INTO brands (name, slug, logo, country, status, created_at) VALUES (:name, :slug, :logo, :country, :status, NOW())";
            $stmt = db()->prepare($sql);
            $stmt->execute([
                'name' => $name,
                'slug' => $slug,
                'logo' => $filename,
                'country' => $country,
                'status' => $status
            ]);
            $brandId = db()->lastInsertId();
            
            log_activity(current_user()['id'], 'create', 'brands', $brandId, "Membuat merek: $name");
            
            flash('success', 'Merek berhasil ditambahkan.');
            redirect('/admin/brands/index.php');
        } else {
            $_SESSION['old'] = $_POST;
            $errorMsg = is_array($errors) ? implode('<br>', $errors) : 'Terdapat kesalahan pada form.';
            flash('error', $errorMsg);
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
            <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
            
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="h3 m-0">Tambah Merek</h1>
                <a href="/admin/brands/index.php" class="btn btn-secondary">
                    <i class="icon-arrow-left"></i> Kembali
                </a>
            </div>

            <div class="card" style="max-width: 600px;">
                <div class="card-body">
                    <form method="POST" action="" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        
                        <div class="mb-3">
                            <label class="form-label">Nama Merek *</label>
                            <input type="text" name="name" id="name" class="form-control" value="<?= e(old('name')) ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Slug *</label>
                            <input type="text" name="slug" id="slug" class="form-control" value="<?= e(old('slug')) ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Negara</label>
                            <input type="text" name="country" class="form-control" value="<?= e(old('country')) ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control">
                                <option value="active" <?= old('status') == 'active' ? 'selected' : '' ?>>Active</option>
                                <option value="inactive" <?= old('status') == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Logo</label>
                            <input type="file" name="logo" class="form-control" accept="image/*">
                            <small class="text-muted">Maks 2MB. Format: JPG, PNG, WEBP, SVG.</small>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary">Simpan Merek</button>
                            <a href="/admin/brands/index.php" class="btn btn-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('name').addEventListener('input', function() {
    let slug = this.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '');
    document.getElementById('slug').value = slug;
});
</script>
<?php 
unset($_SESSION['old']);
require_once __DIR__ . '/../../includes/footer.php'; 
?>
