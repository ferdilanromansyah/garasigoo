<?php
require_once __DIR__ . '/bootstrap.php';

// Redirect if already logged in
if (is_logged_in()) {
    $user = current_user();
    switch ($user['role']) {
        case 'admin': redirect('/admin/dashboard.php'); break;
        case 'sales': redirect('/sales/dashboard.php'); break;
        case 'hrd': redirect('/hrd/dashboard.php'); break;
        default: redirect('/'); break;
    }
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    // Validate
    if (empty($email)) {
        $errors['email'] = 'Email wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Format email tidak valid.';
    }
    
    if (empty($password)) {
        $errors['password'] = 'Password wajib diisi.';
    }
    
    if (empty($errors)) {
        $stmt = db()->prepare("SELECT * FROM users WHERE email = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            // Reset failed login counter on success
            unset($_SESSION['login_failed_attempts']);

            // Remove password from session data
            unset($user['password']);
            login_user($user);
            
            // Log activity
            log_activity($user['id'], 'login', 'users', $user['id'], 'User logged in');
            
            // Redirect based on role
            switch ($user['role']) {
                case 'admin': redirect('/admin/dashboard.php'); break;
                case 'sales': redirect('/sales/dashboard.php'); break;
                case 'hrd': redirect('/hrd/dashboard.php'); break;
                default: redirect('/'); break;
            }
        } else {
            $errors['login'] = 'Email atau password salah.';
        }
    }

    // Handle failed login attempt tracking
    if (!empty($errors)) {
        $_SESSION['login_failed_attempts'] = (int)($_SESSION['login_failed_attempts'] ?? 0) + 1;
        $attempts = $_SESSION['login_failed_attempts'];

        if ($attempts >= 3) {
            $_SESSION['login_failed_attempts'] = 0;
            flash('error', 'Anda telah salah memasukkan email atau password sebanyak 3 kali. Anda dialihkan ke halaman utama.');
            redirect(base_url('/'));
        } else {
            $remaining = 3 - $attempts;
            if (!empty($errors['login'])) {
                $errors['login'] .= " (Sisa percobaan: {$remaining})";
            }
        }
    }
}

$pageTitle = 'Login';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Login ke GarasiGo - Dealer Mobil Campuran Multi-Merek">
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
        .alert-error {
            background: #FEF2F2;
            border: 1px solid #FECACA;
            border-left: 4px solid var(--danger);
            color: #991B1B;
            padding: 12px 16px;
            border-radius: var(--radius);
            margin-bottom: 20px;
            font-size: 14px;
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
                <h2 class="auth-title">Masuk</h2>
                <p class="auth-subtitle">Masuk ke akun GarasiGo Anda</p>
                
                <?php if ($flashSuccess = flash('success')): ?>
                    <div class="alert alert-success" style="margin-bottom:20px;padding:12px 16px;font-size:14px;"><?= e($flashSuccess) ?></div>
                <?php endif; ?>
                <?php if ($flashError = flash('error')): ?>
                    <div class="alert-error"><?= e($flashError) ?></div>
                <?php endif; ?>
                <?php if (!empty($errors['login'])): ?>
                    <div class="alert-error"><?= e($errors['login']) ?></div>
                <?php endif; ?>
                
                <form method="POST" action="/login.php">
                    <?= csrf_field() ?>
                    
                    <div class="form-group">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" id="email" name="email" class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" 
                               value="<?= e($email) ?>" placeholder="nama@email.com" required>
                        <?php if (isset($errors['email'])): ?>
                            <div class="form-error"><?= e($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <input type="password" id="password" name="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>" 
                               placeholder="Masukkan password" required>
                        <?php if (isset($errors['password'])): ?>
                            <div class="form-error"><?= e($errors['password']) ?></div>
                        <?php endif; ?>
                    </div>
                    
                    <button type="submit" class="btn btn-primary" style="width:100%; margin-top:8px;">Masuk</button>
                </form>
                
                <div class="auth-footer">
                    Belum punya akun? <a href="/register.php">Daftar sekarang</a>
                </div>
            </div>
        </div>
    </div>
    <script src="/assets/js/app.js"></script>
</body>
</html>
