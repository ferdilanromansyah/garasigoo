<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('hrd');

$pdo = db();
$hrdId = (int)current_user()['id'];
$defaultFrom = date('Y-m-01');
$defaultTo = date('Y-m-d');
[$periodeAwal, $periodeAkhir] = validate_date_range(
    $_GET['periode_awal'] ?? $defaultFrom,
    $_GET['periode_akhir'] ?? $defaultTo,
    $defaultFrom,
    $defaultTo
);

$rewardData = calculate_sales_reward_scores($pdo, $periodeAwal, $periodeAkhir);
$settings = $rewardData['settings'];
$rows = $rewardData['rows'];

// Check if winners already finalized for this exact period
$winCheckStmt = $pdo->prepare("SELECT rw.*, u.name AS sales_name FROM reward_winners rw JOIN users u ON rw.sales_id = u.id WHERE rw.periode_awal = ? AND rw.periode_akhir = ? ORDER BY rw.peringkat ASC");
$winCheckStmt->execute([$periodeAwal, $periodeAkhir]);
$existingWinners = $winCheckStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postAction = $_POST['action'] ?? '';

    if ($postAction === 'finalize_winners') {
        $pAwal = $_POST['periode_awal'] ?? $periodeAwal;
        $pAkhir = $_POST['periode_akhir'] ?? $periodeAkhir;
        $catatan = mb_substr(trim($_POST['catatan'] ?? ''), 0, 255);

        [$pAwal, $pAkhir] = validate_date_range($pAwal, $pAkhir, $defaultFrom, $defaultTo);
        $chkDup = $pdo->prepare("SELECT COUNT(*) FROM reward_winners WHERE periode_awal = ? AND periode_akhir = ?");
        $chkDup->execute([$pAwal, $pAkhir]);

        if ((int)$chkDup->fetchColumn() > 0) {
            flash('error', 'Pemenang untuk periode ini sudah pernah ditetapkan dan tidak dapat ditetapkan dua kali.');
        } else {
            $calc = calculate_sales_reward_scores($pdo, $pAwal, $pAkhir);
            $top3 = array_slice($calc['rows'], 0, 3);
            if (empty($top3)) {
                flash('error', 'Tidak ada data sales untuk ditetapkan sebagai pemenang.');
            } else {
                $pdo->beginTransaction();
                try {
                    $ins = $pdo->prepare("INSERT INTO reward_winners (periode_awal, periode_akhir, sales_id, skor_akhir, peringkat, catatan, ditetapkan_oleh, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                    foreach ($top3 as $w) {
                        $ins->execute([
                            $pAwal,
                            $pAkhir,
                            $w['sales_id'],
                            $w['skor_akhir'],
                            $w['peringkat'],
                            $catatan,
                            $hrdId,
                        ]);
                    }
                    $pdo->commit();
                    log_activity($hrdId, 'finalize_reward', 'reward_winners', null, "Menetapkan pemenang reward periode {$pAwal} s/d {$pAkhir} (Juara 1: {$top3[0]['sales_name']}, skor {$top3[0]['skor_akhir']})");
                    flash('success', 'Pemenang reward periode ' . $pAwal . ' s/d ' . $pAkhir . ' berhasil ditetapkan!');
                } catch (Exception $e) {
                    $pdo->rollBack();
                    flash('error', 'Gagal menetapkan pemenang: ' . $e->getMessage());
                }
            }
        }
        redirect('/hrd/reports/sales-reward.php?periode_awal=' . urlencode($pAwal) . '&periode_akhir=' . urlencode($pAkhir));
    } elseif ($postAction === 'moderate_review') {
        $revId = (int)($_POST['review_id'] ?? 0);
        $newStatus = $_POST['review_status'] ?? '';
        if ($revId > 0 && in_array($newStatus, ['tampil', 'disembunyikan'], true)) {
            $upd = $pdo->prepare("UPDATE sales_reviews SET status = ? WHERE id = ?");
            $upd->execute([$newStatus, $revId]);
            log_activity($hrdId, 'moderate_review', 'sales_reviews', $revId, "Mengubah status review #{$revId} menjadi {$newStatus}");
            flash('success', 'Status review berhasil diperbarui.');
        } else {
            flash('error', 'Data moderasi review tidak valid.');
        }
        redirect('/hrd/reports/sales-reward.php?periode_awal=' . urlencode($periodeAwal) . '&periode_akhir=' . urlencode($periodeAkhir) . '#moderasi-review');
    }
}

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    $csvRows = [];
    foreach ($rows as $r) {
        $csvRows[] = [
            $r['peringkat'],
            $r['sales_name'],
            $r['hari_hadir'],
            $r['hari_terlambat'],
            $r['hari_izin'],
            $r['hari_sakit'],
            $r['hari_alpha'],
            $r['skor_presensi'] . '%',
            $r['unit_terjual'],
            number_format($r['nilai_penjualan'], 0, '', ''),
            $r['skor_penjualan'],
            $r['rata_rating'],
            $r['jumlah_review'],
            $r['review_cukup'] ? $r['skor_review'] : '0 (review belum cukup)',
            $r['skor_akhir'],
        ];
    }
    send_csv_download(
        'laporan-reward-sales-' . date('Ymd') . '.csv',
        ['Peringkat', 'Nama Sales', 'Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha', 'Skor Presensi', 'Unit Terjual', 'Nilai Penjualan (Rp)', 'Skor Penjualan', 'Rata-rata Rating', 'Jumlah Review', 'Skor Review', 'Skor Akhir'],
        $csvRows
    );
}

// Fetch reviews in period for HRD moderation
$revListStmt = $pdo->prepare("
    SELECT sr.*, u.name AS customer_name, s.name AS sales_name
    FROM sales_reviews sr
    JOIN users u ON sr.user_id = u.id
    JOIN users s ON sr.sales_id = s.id
    WHERE DATE(sr.created_at) BETWEEN ? AND ?
    ORDER BY sr.created_at DESC
");
$revListStmt->execute([$periodeAwal, $periodeAkhir]);
$reviewsList = $revListStmt->fetchAll();

$top3Chart = array_slice($rows, 0, 3);

$pageTitle = 'Laporan Reward Marketing Terbaik';
$breadcrumbs = [
    ['label' => 'Dashboard HRD', 'url' => '/hrd/dashboard.php'],
    ['label' => 'Laporan Reward', 'url' => ''],
];
$sidebarTitle = 'HRD Panel';
$sidebarMenu = hrd_sidebar_menu();

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>

        <div class="dashboard-content">
            <div class="print-only-header">
                <h2>GarasiGo - Laporan Reward Marketing Terbaik</h2>
                <p>Periode: <?= e(date('d M Y', strtotime($periodeAwal))) ?> s/d <?= e(date('d M Y', strtotime($periodeAkhir))) ?></p>
            </div>

            <div class="report-toolbar no-print">
                <div class="report-period-pill">
                    Periode: <?= e(date('d M Y', strtotime($periodeAwal))) ?> &ndash; <?= e(date('d M Y', strtotime($periodeAkhir))) ?>
                    (<?= (int)$rewardData['total_weekdays'] ?> hari kerja Sen&ndash;Jum)
                </div>
                <div class="report-actions">
                    <a href="/hrd/reward-settings.php" class="btn btn-secondary btn-sm">Atur Bobot</a>
                    <a href="?periode_awal=<?= e($periodeAwal) ?>&periode_akhir=<?= e($periodeAkhir) ?>&export=csv" class="btn btn-secondary btn-sm">Ekspor CSV</a>
                    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">Cetak</button>
                </div>
            </div>

            <div class="report-filter-card no-print">
                <form method="GET" class="report-filter-form">
                    <div class="form-group">
                        <label class="form-label" for="periode_awal">Periode Awal</label>
                        <input type="date" id="periode_awal" name="periode_awal" class="form-control" value="<?= e($periodeAwal) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="periode_akhir">Periode Akhir</label>
                        <input type="date" id="periode_akhir" name="periode_akhir" class="form-control" value="<?= e($periodeAkhir) ?>">
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Hitung Skor</button>
                        <a href="/hrd/reports/sales-reward.php" class="btn btn-secondary">Bulan Berjalan</a>
                    </div>
                </form>
            </div>

            <div class="formula-box">
                <strong>Rumus &amp; Bobot Aktif:</strong>
                Presensi <strong><?= (int)$settings['bobot_presensi'] ?>%</strong> &bull;
                Penjualan <strong><?= (int)$settings['bobot_penjualan'] ?>%</strong> &bull;
                Review Customer <strong><?= (int)$settings['bobot_review'] ?>%</strong>
                (Jam batas: <?= e(substr($settings['jam_batas_masuk'], 0, 5)) ?> WIB, Min. review: <?= (int)$settings['min_review'] ?>)
                <div style="margin-top:6px;line-height:1.6;">
                    <code>skor_presensi = (hadir + 0.5 &times; terlambat) / hari_kerja_efektif &times; 100</code>
                    &nbsp;|&nbsp;
                    <code>skor_penjualan = nilai_sales / nilai_tertinggi &times; 100</code>
                    &nbsp;|&nbsp;
                    <code>skor_review = rata_rating / 5 &times; 100</code>
                    &nbsp;|&nbsp;
                    <code>skor_akhir = (<?= (int)$settings['bobot_presensi'] ?>&times;P + <?= (int)$settings['bobot_penjualan'] ?>&times;J + <?= (int)$settings['bobot_review'] ?>&times;R) / 100</code>
                </div>
            </div>

            <?php if (!empty($existingWinners)): ?>
                <div class="alert alert-success">
                    <strong>Pemenang Periode Ini Telah Ditetapkan:</strong>
                    <?php foreach ($existingWinners as $ew): ?>
                        &nbsp; Juara <?= (int)$ew['peringkat'] ?>: <strong><?= e($ew['sales_name']) ?></strong> (<?= number_format((float)$ew['skor_akhir'], 2) ?>)<?= $ew['peringkat'] < count($existingWinners) ? ' |' : '' ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (empty($rows)): ?>
                <div class="empty-state-box">
                    <h4>Belum ada data sales</h4>
                    <p>Tambahkan akun sales terlebih dahulu untuk menghitung skor reward.</p>
                </div>
            <?php else: ?>
                <div class="chart-card mb-4">
                    <div class="chart-card-header">
                        <h3 class="chart-card-title">Perbandingan Skor Komponen Top 3 Sales</h3>
                        <span class="chart-card-subtitle">Skor Presensi, Penjualan, Review &amp; Skor Akhir (skala 0&ndash;100)</span>
                    </div>
                    <div class="bar-chart-list">
                        <?php foreach ($top3Chart as $t): ?>
                            <div style="padding:12px;border:1px solid var(--border);border-radius:var(--radius);background:var(--surface);">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div>
                                        <span class="rank-badge rank-<?= (int)$t['peringkat'] ?>">Juara <?= (int)$t['peringkat'] ?></span>
                                        <strong style="margin-left:8px;color:var(--secondary);"><?= e($t['sales_name']) ?></strong>
                                    </div>
                                    <strong style="color:var(--primary);font-size:15px;">Skor Akhir: <?= number_format($t['skor_akhir'], 2) ?></strong>
                                </div>
                                <div class="bar-chart-row" style="margin-bottom:6px;">
                                    <div class="bar-chart-meta"><span class="bar-chart-label">Presensi</span><span class="bar-chart-value"><?= number_format($t['skor_presensi'], 1) ?></span></div>
                                    <div class="bar-chart-track"><div class="bar-chart-fill" style="width: <?= min(100, $t['skor_presensi']) ?>%;"></div></div>
                                </div>
                                <div class="bar-chart-row" style="margin-bottom:6px;">
                                    <div class="bar-chart-meta"><span class="bar-chart-label">Penjualan</span><span class="bar-chart-value"><?= number_format($t['skor_penjualan'], 1) ?></span></div>
                                    <div class="bar-chart-track"><div class="bar-chart-fill is-success" style="width: <?= min(100, $t['skor_penjualan']) ?>%;"></div></div>
                                </div>
                                <div class="bar-chart-row">
                                    <div class="bar-chart-meta"><span class="bar-chart-label">Review</span><span class="bar-chart-value"><?= number_format($t['skor_review'], 1) ?><?= !$t['review_cukup'] ? ' (review belum cukup)' : '' ?></span></div>
                                    <div class="bar-chart-track"><div class="bar-chart-fill is-warning" style="width: <?= min(100, $t['skor_review']) ?>%;"></div></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Tabel Peringkat Reward Sales</h3>
                        <?php if (empty($existingWinners)): ?>
                            <form method="POST" action="" class="d-flex gap-2 align-items-center no-print">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="finalize_winners">
                                <input type="hidden" name="periode_awal" value="<?= e($periodeAwal) ?>">
                                <input type="hidden" name="periode_akhir" value="<?= e($periodeAkhir) ?>">
                                <input type="text" name="catatan" class="form-control" placeholder="Catatan penetapan (opsional)" maxlength="255" style="width:220px;">
                                <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Tetapkan pemenang reward untuk periode ini? Data tidak dapat diubah setelah ditetapkan.')">Tetapkan Pemenang</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table data-table-compact">
                                <thead>
                                    <tr>
                                        <th>Peringkat</th>
                                        <th>Nama Sales</th>
                                        <th>Hadir / Terlambat</th>
                                        <th>Skor Presensi</th>
                                        <th>Unit &amp; Nilai Penjualan</th>
                                        <th>Skor Penjualan</th>
                                        <th>Rating &amp; Review</th>
                                        <th>Skor Review</th>
                                        <th>Skor Akhir</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rows as $r): ?>
                                        <tr>
                                            <td>
                                                <?php if ($r['peringkat'] <= 3): ?>
                                                    <span class="rank-badge rank-<?= (int)$r['peringkat'] ?>">Juara <?= (int)$r['peringkat'] ?></span>
                                                <?php else: ?>
                                                    #<?= (int)$r['peringkat'] ?>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?= e($r['sales_name']) ?></strong></td>
                                            <td>
                                                <?= (int)$r['hari_hadir'] ?>H / <?= (int)$r['hari_terlambat'] ?>T
                                                <div style="font-size:11px;color:var(--text-muted);">Efektif: <?= (int)$r['hari_kerja_efektif'] ?> hr (A:<?= (int)$r['hari_alpha'] ?>)</div>
                                            </td>
                                            <td><strong><?= number_format($r['skor_presensi'], 2) ?>%</strong></td>
                                            <td>
                                                <?= (int)$r['unit_terjual'] ?> unit
                                                <div style="font-size:11px;color:var(--text-muted);"><?= format_rupiah($r['nilai_penjualan']) ?></div>
                                            </td>
                                            <td><strong><?= number_format($r['skor_penjualan'], 2) ?></strong></td>
                                            <td>
                                                <?= number_format($r['rata_rating'], 2) ?> / 5 (<?= (int)$r['jumlah_review'] ?>)
                                                <?php if (!$r['review_cukup']): ?>
                                                    <div><span class="badge badge-warning">review belum cukup</span></div>
                                                <?php endif; ?>
                                            </td>
                                            <td><strong><?= number_format($r['skor_review'], 2) ?></strong></td>
                                            <td><strong style="color:var(--primary);font-size:15px;"><?= number_format($r['skor_akhir'], 2) ?></strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Moderasi Review Customer -->
                <div class="card no-print" id="moderasi-review">
                    <div class="card-header">
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Moderasi Review Customer (Periode Terpilih)</h3>
                    </div>
                    <div class="card-body">
                        <?php if (empty($reviewsList)): ?>
                            <div class="empty-state-box">
                                <h4>Belum ada review customer pada periode ini</h4>
                                <p>Review yang diberikan customer pada transaksi selesai akan muncul di sini.</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table data-table-compact">
                                    <thead>
                                        <tr>
                                            <th>Tanggal</th>
                                            <th>Customer</th>
                                            <th>Sales</th>
                                            <th>Rating</th>
                                            <th>Komentar</th>
                                            <th>Status</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reviewsList as $rv): ?>
                                            <tr>
                                                <td><?= e(date('d/m/Y', strtotime($rv['created_at']))) ?></td>
                                                <td><?= e($rv['customer_name']) ?></td>
                                                <td><?= e($rv['sales_name']) ?></td>
                                                <td><strong><?= (int)$rv['rating'] ?>/5</strong></td>
                                                <td><?= e($rv['komentar'] ?: '-') ?></td>
                                                <td>
                                                    <span class="badge <?= $rv['status'] === 'tampil' ? 'badge-success' : 'badge-danger' ?>">
                                                        <?= $rv['status'] === 'tampil' ? 'Tampil' : 'Disembunyikan' ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <form method="POST" action="" style="display:inline;">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="moderate_review">
                                                        <input type="hidden" name="review_id" value="<?= (int)$rv['id'] ?>">
                                                        <?php if ($rv['status'] === 'tampil'): ?>
                                                            <input type="hidden" name="review_status" value="disembunyikan">
                                                            <button type="submit" class="btn btn-sm btn-danger">Sembunyikan</button>
                                                        <?php else: ?>
                                                            <input type="hidden" name="review_status" value="tampil">
                                                            <button type="submit" class="btn btn-sm btn-secondary">Tampilkan</button>
                                                        <?php endif; ?>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
