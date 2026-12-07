<?php
require_once __DIR__ . '/bootstrap.php';

// Redirect if already logged in
if (is_logged_in()) {
    $user = current_user();
    switch ($user['role']) {
        case 'admin': redirect('/admin/dashboard.php'); break;
        case 'sales': redirect('/sales/dashboard.php'); break;
        default: redirect('/user/dashboard.php'); break;
    }
}

$errors = [];
$name = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    
    // Validate
    if (empty($name)) {
        $errors['name'] = 'Nama wajib diisi.';
    } elseif (strlen($name) < 3) {
        $errors['name'] = 'Nama minimal 3 karakter.';
    }
    
    if (empty($email)) {
        $errors['email'] = 'Email wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Format email tidak valid.';
    } else {
        // Check duplicate
        $stmt = db()->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors['email'] = 'Email sudah terdaftar.';
        }
    }
    
    if (empty($password)) {
        $errors['password'] = 'Password wajib diisi.';
    } elseif (strlen($password) < 6) {
        $errors['password'] = 'Password minimal 6 karakter.';
    }
    
    if ($password !== $password_confirm) {
        $errors['password_confirm'] = 'Konfirmasi password tidak cocok.';
    }
    
    if (empty($errors)) {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = db()->prepare("INSERT INTO users (name, email, password, phone, role, status) VALUES (?, ?, ?, ?, 'user', 'active')");
        $stmt->execute([$name, $email, $hashedPassword, $phone ?: null]);
        
        $userId = db()->lastInsertId();
        
        // Log activity
        log_activity($userId, 'register', 'users', $userId, 'New user registered');
        
        // Auto login
        $stmt = db()->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        unset($user['password']);
        login_user($user);
        
        flash('success', 'Registrasi berhasil! Selamat datang di GarasiGo.');
        redirect('/user/dashboard.php');
    }
}

$pageTitle = 'Daftar';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Daftar akun GarasiGo - Dealer Mobil Campuran Multi-Merek">
    <title><?= e($pageTitle) ?> | GarasiGo</title>
    <link rel="icon" type="image/png" href="/assets/images/garasigo-logo.png">
    <link rel="apple-touch-icon" href="/assets/images/garasigo-logo.png">
    <link rel="stylesheet" href="/assets/css/app.css">
    <style>
        .auth-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--surface);
            padding: 24px;
        }
        .auth-container {
            width: 100%;
            max-width: 440px;
        }
        .auth-card {
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 40px;
            box-shadow: var(--shadow-sm);
        }
        .auth-brand {
            text-align: center;
            margin-bottom: 32px;
        }
        .auth-brand h1 {
            font-size: 28px;
            font-weight: 800;
            color: var(--secondary);
            letter-spacing: -0.025em;
        }
        .auth-brand h1 span {
            color: var(--primary);
        }
        .auth-brand p {
            color: var(--text-muted);
            font-size: 14px;
            margin-top: 8px;
        }
        .auth-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 8px;
            color: var(--text);
        }
        .auth-subtitle {
            color: var(--text-muted);
            font-size: 15px;
            margin-bottom: 28px;
        }
        .auth-footer {
            text-align: center;
            margin-top: 24px;
            font-size: 14px;
            color: var(--text-muted);
        }
        .auth-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 600;
        }
        .auth-footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="auth-page">
        <div class="auth-container">
            <div class="auth-brand">
                <a href="/" style="display:inline-block;text-decoration:none;">
                    <img src="/assets/images/garasigo-logo.png" alt="GarasiGo Logo" class="auth-logo-img">
                    <h1>Garasi<span>Go</span></h1>
                </a>
                <p>Temukan mobil impianmu, langsung go.</p>
            </div>
            
            <div class="auth-card">
                <h2 class="auth-title">Daftar</h2>
                <p class="auth-subtitle">Buat akun GarasiGo baru</p>
                
                <form method="POST" action="/register.php">
                    <?= csrf_field() ?>
                    
                    <div class="form-group">
                        <label class="form-label" for="name">Nama Lengkap</label>
                        <input type="text" id="name" name="name" class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>" 
                               value="<?= e($name) ?>" placeholder="Masukkan nama lengkap" required>
                        <?php if (isset($errors['name'])): ?>
                            <div class="form-error"><?= e($errors['name']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" id="email" name="email" class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" 
                               value="<?= e($email) ?>" placeholder="nama@email.com" required>
                        <?php if (isset($errors['email'])): ?>
                            <div class="form-error"><?= e($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="phone">Nomor Telepon <span style="color:var(--text-muted);font-weight:400;">(opsional)</span></label>
                        <input type="tel" id="phone" name="phone" class="form-control" 
                               value="<?= e($phone) ?>" placeholder="08xxxxxxxxxx">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <input type="password" id="password" name="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" 
                               placeholder="Minimal 6 karakter" required>
                        <?php if (isset($errors['password'])): ?>
                            <div class="form-error"><?= e($errors['password']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="password_confirm">Konfirmasi Password</label>
                        <input type="password" id="password_confirm" name="password_confirm" class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>" 
                               placeholder="Ulangi password" required>
                        <?php if (isset($errors['password_confirm'])): ?>
                            <div class="form-error"><?= e($errors['password_confirm']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <button type="submit" class="btn btn-primary" style="width:100%; margin-top:8px;">Daftar</button>
                </form>
                
                <div class="auth-footer">
                    Sudah punya akun? <a href="/login.php">Masuk</a>
                </div>
            </div>
        </div>
    </div>
    <script src="/assets/js/app.js"></script>
</body>
</html>
