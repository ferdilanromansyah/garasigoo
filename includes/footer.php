<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$isDashboard = isset($sidebarMenu) || 
               isset($sidebarTitle) || 
               str_contains($currentPath, '/admin/') || 
               str_contains($currentPath, '/sales/') || 
               str_contains($currentPath, '/hrd/') || 
               str_contains($currentPath, '/user/');
?>

<?php if ($isDashboard): ?>
<footer class="dashboard-footer">
    <div class="dashboard-footer-inner">
        <div class="dashboard-footer-left">
            <span>&copy; <?= date('Y') ?> <strong>GarasiGo</strong> Automotive Group &bull; Sistem Penjualan &amp; Layanan Dealer Terpadu</span>
        </div>
        <div class="dashboard-footer-right">
            <a href="/" target="_blank">Lihat Website</a>
            <span class="sep">&bull;</span>
            <a href="/vehicles.php" target="_blank">Katalog Publik</a>
            <span class="sep">&bull;</span>
            <span class="dashboard-version">v1.0.0</span>
        </div>
    </div>
</footer>
<?php else: ?>
<footer class="footer-careda">
    <div class="container">
        <div class="footer-careda-grid">
            <!-- Brand Column -->
            <div class="footer-brand-col">
                <a href="/" class="footer-logo-row">
                    <img src="/assets/images/garasigo-logo.png" alt="GarasiGo Logo" class="brand-logo-img footer-logo-img">
                    <span class="footer-brand-title">Garasi<span style="color:var(--primary);">Go</span></span>
                </a>
                <p class="footer-brand-desc">
                    Partner tepercaya dalam menemukan mobil impian baru dan bekas berkualitas. Transparansi harga, inspeksi teruji, dan simulasi pembiayaan instan.
                </p>
                <div class="footer-social-row">
                    <a href="#" class="social-icon-btn" aria-label="Website" title="Website GarasiGo">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="2" x2="22" y1="12" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    </a>
                    <a href="#" class="social-icon-btn" aria-label="Instagram" title="Instagram">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/></svg>
                    </a>
                    <a href="https://wa.me/6281234567890" class="social-icon-btn" aria-label="WhatsApp" title="WhatsApp">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                    </a>
                    <a href="tel:+622180927000" class="social-icon-btn" aria-label="Telepon" title="Telepon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    </a>
                </div>
            </div>

            <!-- Col 2: Beli Mobil -->
            <div class="footer-nav-col">
                <h5>Beli Kendaraan</h5>
                <ul class="footer-nav-list">
                    <li><a href="/vehicles.php">Semua Katalog</a></li>
                    <li><a href="/vehicles.php?condition=baru">Mobil Baru OTR</a></li>
                    <li><a href="/vehicles.php?condition=bekas">Mobil Bekas Terverifikasi</a></li>
                    <li><a href="/compare.php">Komparasi Mobil</a></li>
                    <li><a href="/vehicles.php?sort=price_asc">Mobil Paling Terjangkau</a></li>
                </ul>
            </div>

            <!-- Col 3: Layanan & Pembiayaan -->
            <div class="footer-nav-col">
                <h5>Layanan & Finansial</h5>
                <ul class="footer-nav-list">
                    <li><a href="/credit-simulation.php">Simulasi Kredit Mobil</a></li>
                    <li><a href="/insurance-simulation.php">Simulasi Asuransi Kendaraan</a></li>
                    <li><a href="/user/trade-in-create.php">Tukar Tambah (Trade-In)</a></li>
                    <li><a href="/user/service-booking-create.php">Booking Jadwal Servis</a></li>
                    <li><a href="/login.php">Masuk Akun GarasiGo</a></li>
                </ul>
            </div>

            <!-- Col 4: Perusahaan & Kontak -->
            <div class="footer-nav-col">
                <h5>Kontak & Showroom</h5>
                <ul class="footer-nav-list">
                    <li><span style="color:var(--secondary);font-weight:600;">Jl. Raya Mobil No. 123, Jakarta</span></li>
                    <li><a href="tel:+622180927000">+62 21 8092 7000</a></li>
                    <li><a href="mailto:info@garasigo.com">info@garasigo.com</a></li>
                    <li><span style="font-size:13px;">Senin - Sabtu: 08:00 - 17:00</span></li>
                    <li><span style="font-size:13px;">Minggu: Perjanjian Khusus</span></li>
                </ul>
            </div>
        </div>

        <!-- Bottom Row -->
        <div class="footer-bottom-row">
            <p>&copy; <?= date('Y') ?> GarasiGo Automotive Group. Hak Cipta Dilindungi.</p>
            <div class="footer-bottom-links">
                <a href="/vehicles.php">Katalog</a>
                <a href="/credit-simulation.php">Kredit</a>
                <a href="/insurance-simulation.php">Asuransi</a>
                <a href="/compare.php">Komparasi</a>
            </div>
        </div>
    </div>
</footer>
<?php endif; ?>

<script src="/assets/js/app.js?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>
