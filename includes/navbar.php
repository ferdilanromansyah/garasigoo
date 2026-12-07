<?php
$isLoggedIn = is_logged_in();
$currentUser = current_user();

$dashboardUrl = '/user/dashboard.php';
if ($currentUser) {
    switch ($currentUser['role']) {
        case 'admin': $dashboardUrl = '/admin/dashboard.php'; break;
        case 'sales': $dashboardUrl = '/sales/dashboard.php'; break;
    }
}

$currentUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$isSimulasiActive = in_array($currentUri, [
    '/credit-simulation.php', 
    '/public/credit-simulation.php', 
    '/insurance-simulation.php', 
    '/public/insurance-simulation.php'
]);
?>
<header class="navbar sticky top-0 z-50">
    <div class="navbar-container">
        <!-- Brand Logo -->
        <a href="/" class="navbar-brand" style="display:flex;align-items:center;gap:10px;">
            <img src="/assets/images/garasigo-logo.png" alt="GarasiGo Logo" class="brand-logo-img">
            <span class="brand-text">Garasi<span class="brand-accent">Go</span></span>
        </a>

        <!-- Main Nav Links -->
        <div class="navbar-menu" id="navbarMenu">
            <!-- 1. Beranda -->
            <a href="/" class="nav-link <?= in_array($currentUri, ['/', '/index.php']) ? 'active' : '' ?>">Beranda</a>

            <!-- 2. Katalog -->
            <a href="/vehicles.php" class="nav-link <?= in_array($currentUri, ['/vehicles.php', '/public/vehicles.php']) ? 'active' : '' ?>">Katalog</a>

            <!-- 3. Simulasi Dropdown -->
            <div class="nav-dropdown" id="simulasiNavDropdown">
                <button type="button" class="nav-dropdown-btn <?= $isSimulasiActive ? 'active' : '' ?>" id="simulasiDropdownToggle">
                    <span>Simulasi</span>
                    <svg class="chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="nav-dropdown-menu" id="simulasiDropdownMenu">
                    <a href="/credit-simulation.php" class="nav-dropdown-item <?= in_array($currentUri, ['/credit-simulation.php', '/public/credit-simulation.php']) ? 'active' : '' ?>">
                        <div class="nav-dropdown-item-icon" style="color:var(--primary);">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/></svg>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:13px;">Simulasi Kredit</div>
                            <div class="nav-dropdown-item-desc">Hitung angsuran, DP, dan tenor</div>
                        </div>
                    </a>
                    <a href="/insurance-simulation.php" class="nav-dropdown-item <?= in_array($currentUri, ['/insurance-simulation.php', '/public/insurance-simulation.php']) ? 'active' : '' ?>">
                        <div class="nav-dropdown-item-icon" style="color:var(--tertiary);">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:13px;">Simulasi Asuransi</div>
                            <div class="nav-dropdown-item-desc">Estimasi premi All Risk & TLO</div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- 4. Komparasi -->
            <a href="/compare.php" class="nav-link <?= in_array($currentUri, ['/compare.php', '/public/compare.php']) ? 'active' : '' ?>">Komparasi</a>


            
            <!-- Mobile Actions -->
            <div class="navbar-actions-mobile">
                <?php if ($isLoggedIn): ?>
                    <a href="<?= e($dashboardUrl) ?>" class="btn btn-primary" style="width:100%;">Dashboard (<?= e($currentUser['name']) ?>)</a>
                    <a href="/logout.php" class="btn btn-secondary" style="width:100%;margin-top:8px;">Keluar</a>
                <?php else: ?>
                    <a href="/login.php" class="btn btn-secondary" style="width:100%;">Masuk</a>
                    <a href="/register.php" class="btn btn-primary" style="width:100%;margin-top:8px;">Daftar Akun</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Trailing Actions Cluster -->
        <div class="navbar-actions">
            <?php if ($isLoggedIn): ?>
                <div class="dropdown">
                    <button class="dropdown-toggle" id="userMenuBtn" type="button">
                        <span class="user-name"><?= e($currentUser['name']) ?></span>
                        <span class="badge badge-sm badge-primary"><?= e(ucfirst($currentUser['role'])) ?></span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div class="dropdown-menu" id="userMenuDropdown">
                        <a href="<?= e($dashboardUrl) ?>" class="dropdown-item">Dashboard</a>
                        <a href="/user/profile.php" class="dropdown-item">Profil Saya</a>
                        <?php if ($currentUser['role'] === 'user'): ?>
                            <a href="/user/simulations.php" class="dropdown-item">Simulasi Saya</a>
                            <a href="/user/purchases.php" class="dropdown-item">Pesanan Saya</a>
                            <a href="/user/trade-ins.php" class="dropdown-item">Tukar Tambah</a>
                            <a href="/user/service-bookings.php" class="dropdown-item">Booking Servis</a>
                        <?php endif; ?>
                        <div class="dropdown-divider"></div>
                        <a href="/logout.php" class="dropdown-item text-danger">Keluar</a>
                    </div>
                </div>
            <?php else: ?>
                <a href="/login.php" class="btn btn-secondary btn-sm" style="font-weight:600;">Masuk</a>
                <a href="/register.php" class="btn btn-primary btn-sm" style="font-weight:600;">Daftar</a>
            <?php endif; ?>
        </div>

        <!-- Mobile Toggler -->
        <button class="navbar-toggler" id="navbarToggler" type="button" aria-label="Toggle navigation">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-menu"><line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/></svg>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="icon-close" style="display:none;"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
        </button>
    </div>
</header>
