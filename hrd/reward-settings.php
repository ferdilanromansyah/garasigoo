<?php
require_once __DIR__ . '/../bootstrap.php';
require_role('hrd');

$pdo = db();
$hrdId = (int)current_user()['id'];
$settings = get_reward_settings($pdo);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $bobotPresensi = (int)($_POST['bobot_presensi'] ?? 0);
    $bobotPenjualan = (int)($_POST['bobot_penjualan'] ?? 0);
    $bobotReview = (int)($_POST['bobot_review'] ?? 0);
    $jamBatas = trim($_POST['jam_batas_masuk'] ?? '09:00');
    $minReview = (int)($_POST['min_review'] ?? 3);

    if ($bobotPresensi < 0 || $bobotPenjualan < 0 || $bobotReview < 0) {
        $errors[] = 'Bobot tidak boleh bernilai negatif.';
    }
    if (($bobotPresensi + $bobotPenjualan + $bobotReview) !== 100) {
        $errors[] = 'Total bobot (Presensi + Penjualan + Review) wajib tepat 100%.';
    }
    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $jamBatas)) {
        $errors[] = 'Format jam batas masuk tidak valid (HH:MM).';
    }
    if ($minReview < 1 || $minReview > 50) {
        $errors[] = 'Minimal review harus antara 1 sampai 50.';
    }

    if (empty($errors)) {
        if (strlen($jamBatas) === 5) {
            $jamBatas .= ':00';
        }
        $exists = $pdo->query("SELECT id FROM reward_settings ORDER BY id ASC LIMIT 1")->fetchColumn();
        if ($exists) {
            $stmt = $pdo->prepare("UPDATE reward_settings SET bobot_presensi = ?, bobot_penjualan = ?, bobot_review = ?, jam_batas_masuk = ?, min_review = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$bobotPresensi, $bobotPenjualan, $bobotReview, $jamBatas, $minReview, $exists]);
            $recId = $exists;
        } else {
            $stmt = $pdo->prepare("INSERT INTO reward_settings (bobot_presensi, bobot_penjualan, bobot_review, jam_batas_masuk, min_review, updated_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$bobotPresensi, $bobotPenjualan, $bobotReview, $jamBatas, $minReview]);
            $recId = $pdo->lastInsertId();
        }
        log_activity($hrdId, 'update', 'reward_settings', $recId, "Update pengaturan reward: bobot {$bobotPresensi}/{$bobotPenjualan}/{$bobotReview}, jam batas {$jamBatas}, min review {$minReview}");
        flash('success', 'Pengaturan reward berhasil disimpan.');
        redirect('/hrd/reward-settings.php');
    }
}

$pageTitle = 'Pengaturan Reward Sales';
$breadcrumbs = [
    ['label' => 'Dashboard HRD', 'url' => '/hrd/dashboard.php'],
    ['label' => 'Pengaturan Reward', 'url' => ''],
];
$sidebarTitle = 'HRD Panel';
$sidebarMenu = hrd_sidebar_menu();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

        <div class="dashboard-content">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <ul style="margin:0;padding-left:18px;">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Konfigurasi Bobot &amp; Parameter Penilaian</h3>
                    <span class="report-period-pill" id="totalBobotBadge">Total Bobot: <strong id="totalBobotVal"><?= (int)$settings['bobot_presensi'] + (int)$settings['bobot_penjualan'] + (int)$settings['bobot_review'] ?></strong>%</span>
                </div>
                <div class="card-body">
                    <form method="POST" action="" id="rewardSettingsForm">
                        <?= csrf_field() ?>
                        <div class="report-grid-2" style="margin-bottom:16px;">
                            <div class="form-group">
                                <label class="form-label" for="bobot_presensi">Bobot Presensi (%)</label>
                                <input type="number" id="bobot_presensi" name="bobot_presensi" class="form-control bobot-input" min="0" max="100" value="<?= e($_POST['bobot_presensi'] ?? $settings['bobot_presensi']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="bobot_penjualan">Bobot Penjualan (%)</label>
                                <input type="number" id="bobot_penjualan" name="bobot_penjualan" class="form-control bobot-input" min="0" max="100" value="<?= e($_POST['bobot_penjualan'] ?? $settings['bobot_penjualan']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="bobot_review">Bobot Review Customer (%)</label>
                                <input type="number" id="bobot_review" name="bobot_review" class="form-control bobot-input" min="0" max="100" value="<?= e($_POST['bobot_review'] ?? $settings['bobot_review']) ?>" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="jam_batas_masuk">Jam Batas Masuk (WIB)</label>
                                <input type="time" id="jam_batas_masuk" name="jam_batas_masuk" class="form-control" value="<?= e(substr((string)($_POST['jam_batas_masuk'] ?? $settings['jam_batas_masuk']), 0, 5)) ?>" required>
                                <small style="color:var(--text-muted);">Lewat dari jam ini otomatis berstatus Terlambat. Hari kerja: Senin&ndash;Jumat.</small>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="min_review">Minimal Jumlah Review</label>
                                <input type="number" id="min_review" name="min_review" class="form-control" min="1" max="50" value="<?= e($_POST['min_review'] ?? $settings['min_review']) ?>" required>
                                <small style="color:var(--text-muted);">Sales dengan review di bawah batas ini mendapat skor review 0.</small>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary" id="saveSettingsBtn">Simpan Pengaturan</button>
                            <a href="/hrd/reports/sales-reward.php" class="btn btn-secondary">Lihat Laporan Reward</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var inputs = document.querySelectorAll('.bobot-input');
    var totalEl = document.getElementById('totalBobotVal');
    var badgeEl = document.getElementById('totalBobotBadge');
    var form = document.getElementById('rewardSettingsForm');

    function updateSum() {
        var sum = 0;
        inputs.forEach(function(inp) {
            sum += parseInt(inp.value || '0', 10);
        });
        totalEl.textContent = sum;
        if (sum === 100) {
            badgeEl.style.background = 'var(--surface-blue)';
            badgeEl.style.color = 'var(--primary)';
        } else {
            badgeEl.style.background = 'var(--surface-low)';
            badgeEl.style.color = 'var(--danger)';
        }
        return sum;
    }

    inputs.forEach(function(inp) {
        inp.addEventListener('input', updateSum);
    });

    form.addEventListener('submit', function(e) {
        if (updateSum() !== 100) {
            e.preventDefault();
            alert('Total bobot Presensi + Penjualan + Review harus tepat 100%.');
        }
    });
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
