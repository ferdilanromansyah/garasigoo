<?php
require_once __DIR__ . '/../bootstrap.php';

$pageTitle = 'Simulasi Asuransi';
$metaDescription = 'Pilihan produk asuransi All Risk dan Total Loss Only (TLO) untuk perlindungan maksimal kendaraan Anda di GarasiGo.';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/navbar.php';

$vehicle_name = '';
$vehicle_price = 0;
if (isset($_GET['vehicle_id'])) {
    $stmt = db()->prepare("SELECT v.*, b.name as brand_name FROM vehicles v LEFT JOIN brands b ON v.brand_id = b.id WHERE v.id = ?");
    $stmt->execute([$_GET['vehicle_id']]);
    $vehicle = $stmt->fetch();
    if ($vehicle) {
        $vehicle_price = (float)$vehicle['price'];
        $vehicle_name = $vehicle['brand_name'] . ' ' . $vehicle['name'] . ' (' . $vehicle['year'] . ')';
    }
}

$stmt = db()->prepare("SELECT * FROM insurance_products WHERE status = 'active' ORDER BY type ASC, price ASC");
$stmt->execute();
$insurance_products = $stmt->fetchAll();
?>

<div class="container py-section">
    <div class="simulation-header">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span class="badge badge-primary">Proteksi Kendaraan</span>
            <span class="text-muted" style="font-size: 13px;">Mitra Asuransi Terpercaya</span>
        </div>
        <h1>Simulasi & Pilihan Produk Asuransi</h1>
        <p>Beri perlindungan optimal bagi mobil impian Anda. Pilih skema asuransi Comprehensive (All Risk) atau Total Loss Only (TLO) dengan proses klaim cepat dan terpercaya.</p>
    </div>

    <?php if ($vehicle_name): ?>
        <div class="card mb-4" style="background: var(--surface-blue); border-color: rgba(13,87,228,0.25);">
            <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3" style="padding: 16px 24px;">
                <div>
                    <span style="font-size: 12px; color: var(--primary); font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em;">Kendaraan yang Diasuransikan</span>
                    <h3 style="font-size: 18px; margin: 2px 0 0; color: var(--secondary); font-weight: 700;"><?= e($vehicle_name) ?></h3>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <?php if ($vehicle_price > 0): ?>
                        <span style="font-size: 22px; font-weight: 800; color: var(--primary);"><?= format_rupiah($vehicle_price) ?></span>
                    <?php endif; ?>
                    <a href="/insurance-simulation.php" class="btn btn-sm btn-secondary">Ubah Kendaraan</a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="insurance-layout-grid">
        <!-- Products Column -->
        <div>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h3 style="font-size: 20px; font-weight: 700; color: var(--secondary); margin: 0;">Paket Asuransi Tersedia</h3>
                <span class="text-muted" style="font-size: 13px;"><?= count($insurance_products) ?> Pilihan Produk</span>
            </div>

            <?php if (empty($insurance_products)): ?>
                <div class="card text-center p-4">
                    <p class="text-muted mb-0">Belum ada produk asuransi aktif yang tersedia saat ini.</p>
                </div>
            <?php else: ?>
                <div class="insurance-products-grid">
                    <?php foreach ($insurance_products as $prod): ?>
                        <div class="insurance-product-card insurance-card" 
                             data-id="<?= $prod['id'] ?>" 
                             data-name="<?= e($prod['name']) ?>" 
                             data-type="<?= e($prod['type']) ?>" 
                             data-price="<?= $prod['price'] ?>">
                            <div>
                                <div class="insurance-card-header">
                                    <h4 class="insurance-card-name"><?= e($prod['name']) ?></h4>
                                    <span class="badge <?= $prod['type'] == 'all_risk' ? 'badge-primary' : 'badge-info' ?>">
                                        <?= $prod['type'] == 'all_risk' ? 'All Risk' : 'TLO' ?>
                                    </span>
                                </div>
                                <div class="insurance-card-price">
                                    <?= format_rupiah($prod['price']) ?> <span>/ tahun</span>
                                </div>
                                <div class="insurance-card-desc">
                                    <?= e($prod['description']) ?>
                                </div>
                            </div>
                            <div class="insurance-card-action">
                                <button type="button" class="btn btn-outline-primary btn-select-insurance">Pilih Produk Ini</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sticky Summary Column -->
        <div>
            <div class="insurance-summary-card">
                <div class="result-hero-banner">
                    <span class="result-hero-label">Ringkasan Proteksi Polis</span>
                    <div style="font-size: 18px; font-weight: 700; color: var(--white);">Estimasi Premi Tahunan</div>
                </div>
                <div class="card-body" id="summaryContainer" style="padding: 24px;">
                    <!-- Empty State -->
                    <div class="text-center p-3" id="emptySummary">
                        <div style="font-size: 42px; margin-bottom: 12px;">🛡️</div>
                        <h4 style="font-size: 16px; font-weight: 700; color: var(--secondary); margin-bottom: 6px;">Pilih Paket Asuransi</h4>
                        <p class="text-muted" style="font-size: 13px; line-height: 1.5; margin: 0;">
                            Klik salah satu kartu produk asuransi di sebelah kiri untuk melihat rincian cakupan dan estimasi premi proteksi.
                        </p>
                    </div>

                    <!-- Filled State -->
                    <div id="filledSummary" style="display: none;">
                        <div class="d-flex justify-content-between align-items-start mb-3 pb-3" style="border-bottom: 1px solid var(--border);">
                            <div>
                                <span class="text-muted" style="font-size: 12px; text-transform: uppercase; font-weight: 600;">Paket Terpilih</span>
                                <h4 id="sumName" style="font-size: 18px; font-weight: 700; color: var(--secondary); margin: 2px 0 0;">Nama Produk</h4>
                            </div>
                            <span id="sumType" class="badge badge-primary">Tipe</span>
                        </div>

                        <div class="result-breakdown" style="padding: 0 0 16px;">
                            <div class="breakdown-row">
                                <span class="breakdown-label">Masa Pertanggungan</span>
                                <span class="breakdown-val">12 Bulan (1 Tahun)</span>
                            </div>
                            <div class="breakdown-row">
                                <span class="breakdown-label">Jaringan Rekanan</span>
                                <span class="breakdown-val">Bengkel Resmi GarasiGo</span>
                            </div>
                            <div class="breakdown-row">
                                <span class="breakdown-label">Layanan Derek & Emergency</span>
                                <span class="breakdown-val" style="color: var(--success);">Tercakup 24/7</span>
                            </div>
                            <div class="breakdown-row" style="padding-top: 14px; border-bottom: none;">
                                <span class="breakdown-label" style="font-weight: 600; font-size: 15px;">Premi per Tahun</span>
                                <span class="breakdown-val primary" id="sumPrice" style="font-size: 20px;">Rp 0</span>
                            </div>
                        </div>

                        <button type="button" class="btn btn-primary btn-lg w-100" onclick="showCustomAlert({
                            title: 'Pengajuan Asuransi Tercatat',
                            message: 'Terima kasih! Pengajuan proteksi asuransi Anda telah tersimpan dan tim konsultan GarasiGo akan segera menghubungi Anda untuk aktivasi polis resmi.',
                            type: 'success'
                        })">
                            Ajukan Asuransi Ini
                        </button>
                    </div>
                </div>
                <div class="simulation-disclaimer">
                    *Premi asuransi resmi rekanan GarasiGo. Perlindungan mencakup perbaikan bengkel resmi dengan suku cadang orisinil dan garansi pengerjaan.
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function formatRupiah(number) {
    return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(number);
}

document.addEventListener('DOMContentLoaded', function() {
    const cards = document.querySelectorAll('.insurance-card');
    const emptySummary = document.getElementById('emptySummary');
    const filledSummary = document.getElementById('filledSummary');
    
    cards.forEach(card => {
        card.addEventListener('click', function() {
            // Remove active class from all
            cards.forEach(c => {
                c.classList.remove('selected');
                const btn = c.querySelector('.btn-select-insurance');
                if (btn) {
                    btn.classList.remove('btn-primary');
                    btn.classList.add('btn-outline-primary');
                    btn.textContent = 'Pilih Produk Ini';
                }
            });
            
            // Add active class to selected
            this.classList.add('selected');
            const currentBtn = this.querySelector('.btn-select-insurance');
            if (currentBtn) {
                currentBtn.classList.remove('btn-outline-primary');
                currentBtn.classList.add('btn-primary');
                currentBtn.textContent = 'Produk Terpilih ✓';
            }
            
            // Update summary
            const name = this.getAttribute('data-name');
            const type = this.getAttribute('data-type');
            const price = parseFloat(this.getAttribute('data-price'));
            
            document.getElementById('sumName').textContent = name;
            const sumTypeEl = document.getElementById('sumType');
            sumTypeEl.textContent = type === 'all_risk' ? 'All Risk' : 'TLO';
            sumTypeEl.className = 'badge ' + (type === 'all_risk' ? 'badge-primary' : 'badge-info');
            document.getElementById('sumPrice').textContent = formatRupiah(price);
            
            emptySummary.style.display = 'none';
            filledSummary.style.display = 'block';
        });
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
