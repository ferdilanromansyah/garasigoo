<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pdo = db();
$defaultFrom = date('Y-m-d', strtotime('-1 year'));
$defaultTo = date('Y-m-d');
[$dateFrom, $dateTo] = validate_date_range($_GET['date_from'] ?? $defaultFrom, $_GET['date_to'] ?? $defaultTo, $defaultFrom, $defaultTo);

$saleDateExpr = sale_date_sql('pr');

$stmt = $pdo->prepare("
    SELECT
        b.id AS brand_id,
        b.name AS brand_name,
        COUNT(*) AS jumlah_terjual,
        COALESCE(SUM(v.price), 0) AS total_nilai,
        SUM(CASE WHEN v.`condition` = 'baru' THEN 1 ELSE 0 END) AS unit_baru,
        SUM(CASE WHEN v.`condition` = 'bekas' THEN 1 ELSE 0 END) AS unit_bekas
    FROM purchase_requests pr
    JOIN vehicles v ON pr.vehicle_id = v.id
    JOIN brands b ON v.brand_id = b.id
    WHERE pr.status = 'completed'
      AND DATE({$saleDateExpr}) BETWEEN ? AND ?
    GROUP BY b.id, b.name
    ORDER BY jumlah_terjual DESC, total_nilai DESC, b.name ASC
");
$stmt->execute([$dateFrom, $dateTo]);
$brands = $stmt->fetchAll();

$totalUnits = 0;
$totalValue = 0.0;
foreach ($brands as $b) {
    $totalUnits += (int)$b['jumlah_terjual'];
    $totalValue += (float)$b['total_nilai'];
}

foreach ($brands as &$b) {
    $b['jumlah_terjual'] = (int)$b['jumlah_terjual'];
    $b['total_nilai'] = (float)$b['total_nilai'];
    $b['unit_baru'] = (int)$b['unit_baru'];
    $b['unit_bekas'] = (int)$b['unit_bekas'];
    $b['kontribusi_unit'] = $totalUnits > 0 ? round(($b['jumlah_terjual'] / $totalUnits) * 100, 1) : 0.0;
    $b['kontribusi_nilai'] = $totalValue > 0 ? round(($b['total_nilai'] / $totalValue) * 100, 1) : 0.0;
}
unset($b);

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    $csvRows = [];
    $rank = 1;
    foreach ($brands as $b) {
        $csvRows[] = [
            $rank++,
            $b['brand_name'],
            $b['jumlah_terjual'],
            number_format($b['total_nilai'], 0, '', ''),
            $b['kontribusi_unit'] . '%',
            $b['kontribusi_nilai'] . '%',
            $b['unit_baru'],
            $b['unit_bekas'],
        ];
    }
    send_csv_download(
        'top-merek-1-tahun-' . date('Ymd') . '.csv',
        ['Peringkat', 'Merek', 'Jumlah Terjual', 'Total Nilai (Rp)', 'Kontribusi Unit (%)', 'Kontribusi Nilai (%)', 'Unit Baru', 'Unit Bekas'],
        $csvRows
    );
}

// 12-month trend for Top 3 brands
$top3Brands = array_slice($brands, 0, 3);
$top3Ids = array_column($top3Brands, 'brand_id');
$trendMonths = [];
$startM = new DateTime(date('Y-m-01', strtotime($dateFrom)));
$endM = new DateTime(date('Y-m-01', strtotime($dateTo)));
$endM->modify('+1 month');
foreach (new DatePeriod($startM, new DateInterval('P1M'), $endM) as $dt) {
    $trendMonths[] = ['ym' => $dt->format('Y-m'), 'label' => $dt->format('M y')];
}

$brandTrendSeries = [];
$maxTrendVal = 1;
if (!empty($top3Ids)) {
    $ph = implode(',', array_fill(0, count($top3Ids), '?'));
    $tStmt = $pdo->prepare("
        SELECT
            v.brand_id,
            DATE_FORMAT({$saleDateExpr}, '%Y-%m') AS ym,
            COUNT(*) AS units
        FROM purchase_requests pr
        JOIN vehicles v ON pr.vehicle_id = v.id
        WHERE pr.status = 'completed'
          AND v.brand_id IN ({$ph})
          AND DATE({$saleDateExpr}) BETWEEN ? AND ?
        GROUP BY v.brand_id, ym
        ORDER BY ym ASC
    ");
    $tStmt->execute(array_merge($top3Ids, [$dateFrom, $dateTo]));
    $tMap = [];
    foreach ($tStmt->fetchAll() as $r) {
        $cnt = (int)$r['units'];
        $tMap[(int)$r['brand_id']][$r['ym']] = $cnt;
        if ($cnt > $maxTrendVal) {
            $maxTrendVal = $cnt;
        }
    }

    foreach ($top3Brands as $tb) {
        $bid = (int)$tb['brand_id'];
        $pts = [];
        foreach ($trendMonths as $tm) {
            $pts[] = $tMap[$bid][$tm['ym']] ?? 0;
        }
        $brandTrendSeries[] = [
            'name' => $tb['brand_name'],
            'points' => $pts,
        ];
    }
}

$maxBrandUnits = !empty($brands) ? max(1, max(array_column($brands, 'jumlah_terjual'))) : 1;

$pageTitle = 'Top Merek Terlaris (1 Tahun)';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => '/admin/dashboard.php'],
    ['label' => 'Laporan', 'url' => '/admin/reports/index.php'],
    ['label' => 'Top Merek 1 Tahun', 'url' => ''],
];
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

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>

        <div class="dashboard-content">
            <div class="print-only-header">
                <h2>GarasiGo - Laporan Merek Terlaris</h2>
                <p>Periode: <?= e(date('d M Y', strtotime($dateFrom))) ?> s/d <?= e(date('d M Y', strtotime($dateTo))) ?></p>
            </div>

            <div class="report-toolbar no-print">
                <div class="report-period-pill">
                    Periode: <?= e(date('d M Y', strtotime($dateFrom))) ?> &ndash; <?= e(date('d M Y', strtotime($dateTo))) ?>
                </div>
                <div class="report-actions">
                    <a href="?date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>&export=csv" class="btn btn-secondary btn-sm">Ekspor CSV</a>
                    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">Cetak</button>
                </div>
            </div>

            <div class="report-filter-card no-print">
                <form method="GET" class="report-filter-form">
                    <div class="form-group">
                        <label class="form-label" for="date_from">Tanggal Awal</label>
                        <input type="date" id="date_from" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="date_to">Tanggal Akhir</label>
                        <input type="date" id="date_to" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">Terapkan Filter</button>
                        <a href="/admin/reports/top-brands-1-year.php" class="btn btn-secondary">Reset (1 Tahun)</a>
                    </div>
                </form>
            </div>

            <div class="stats-grid mb-4">
                <div class="stat-card">
                    <div class="stat-info">
                        <div class="stat-label">Merek #1 Terlaris</div>
                        <div class="stat-number" style="font-size:20px;"><?= !empty($brands) ? e($brands[0]['brand_name']) : '-' ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <div class="stat-label">Total Unit Terjual</div>
                        <div class="stat-number"><?= number_format($totalUnits) ?> Unit</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <div class="stat-label">Total Nilai Penjualan</div>
                        <div class="stat-number"><?= format_rupiah($totalValue) ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <div class="stat-label">Merek Aktif Terjual</div>
                        <div class="stat-number"><?= count($brands) ?> Merek</div>
                    </div>
                </div>
            </div>

            <?php if (empty($brands)): ?>
                <div class="empty-state-box">
                    <h4>Tidak ada penjualan merek pada periode ini</h4>
                    <p>Ubah rentang tanggal filter untuk melihat data penjualan per merek.</p>
                </div>
            <?php else: ?>
                <div class="report-grid-2">
                    <div class="chart-card">
                        <div class="chart-card-header">
                            <h3 class="chart-card-title">Grafik Peringkat Merek</h3>
                            <span class="chart-card-subtitle">Unit terjual &amp; kontribusi</span>
                        </div>
                        <div class="bar-chart-list">
                            <?php foreach ($brands as $idx => $b): ?>
                                <?php $pct = round(($b['jumlah_terjual'] / $maxBrandUnits) * 100, 1); ?>
                                <div class="bar-chart-row">
                                    <div class="bar-chart-meta">
                                        <span class="bar-chart-label">#<?= $idx + 1 ?> <?= e($b['brand_name']) ?></span>
                                        <span class="bar-chart-value"><?= $b['jumlah_terjual'] ?> unit (<?= $b['kontribusi_unit'] ?>%)</span>
                                    </div>
                                    <div class="bar-chart-track">
                                        <div class="bar-chart-fill" style="width: <?= $pct ?>%;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="chart-card">
                        <div class="chart-card-header">
                            <h3 class="chart-card-title">Tren 12 Bulan (Top 3 Merek)</h3>
                            <span class="chart-card-subtitle">Unit terjual per bulan</span>
                        </div>
                        <div class="svg-chart-wrap">
                            <?php
                                $mCount = max(1, count($trendMonths));
                                $svgW = max(460, $mCount * 46);
                                $svgH = 220;
                                $padL = 32;
                                $padR = 16;
                                $padT = 18;
                                $padB = 34;
                                $plotW = $svgW - $padL - $padR;
                                $plotH = $svgH - $padT - $padB;
                                $stepX = $mCount > 1 ? $plotW / ($mCount - 1) : $plotW;
                                $colors = ['var(--primary)', 'var(--tertiary)', 'var(--success)'];
                            ?>
                            <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" width="100%" height="220" role="img" aria-label="Tren 12 Bulan Top 3 Merek">
                                <line x1="<?= $padL ?>" y1="<?= $padT + $plotH ?>" x2="<?= $svgW - $padR ?>" y2="<?= $padT + $plotH ?>" stroke="var(--border-strong)" stroke-width="1"/>
                                <?php foreach ($trendMonths as $mi => $tm): ?>
                                    <?php $lx = $padL + ($mi * $stepX); ?>
                                    <text x="<?= round($lx, 1) ?>" y="<?= $svgH - 12 ?>" text-anchor="middle" font-size="10" fill="var(--text-muted)"><?= e($tm['label']) ?></text>
                                <?php endforeach; ?>
                                <?php foreach ($brandTrendSeries as $si => $series): ?>
                                    <?php
                                        $ptsStr = [];
                                        foreach ($series['points'] as $pi => $val) {
                                            $px = $padL + ($pi * $stepX);
                                            $py = $padT + $plotH - ($maxTrendVal > 0 ? ($val / $maxTrendVal) * $plotH : 0);
                                            $ptsStr[] = round($px, 1) . ',' . round($py, 1);
                                        }
                                        $col = $colors[$si % 3];
                                    ?>
                                    <polyline fill="none" stroke="<?= $col ?>" stroke-width="2.5" points="<?= implode(' ', $ptsStr) ?>"/>
                                    <?php foreach ($series['points'] as $pi => $val): ?>
                                        <?php
                                            $px = $padL + ($pi * $stepX);
                                            $py = $padT + $plotH - ($maxTrendVal > 0 ? ($val / $maxTrendVal) * $plotH : 0);
                                        ?>
                                        <circle cx="<?= round($px, 1) ?>" cy="<?= round($py, 1) ?>" r="3.5" fill="<?= $col ?>"/>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </svg>
                        </div>
                        <div class="svg-chart-legend">
                            <?php foreach ($brandTrendSeries as $si => $series): ?>
                                <span class="legend-item"><span class="legend-dot c<?= $si + 1 ?>"></span><?= e($series['name']) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Peringkat Merek Kendaraan</h3>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Peringkat</th>
                                        <th>Merek</th>
                                        <th>Jumlah Terjual</th>
                                        <th>Total Nilai</th>
                                        <th>Kontribusi (Unit / Nilai)</th>
                                        <th>Unit Baru</th>
                                        <th>Unit Bekas</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($brands as $idx => $b): ?>
                                        <tr>
                                            <td><span class="rank-badge <?= $idx < 3 ? 'rank-' . ($idx + 1) : '' ?>">#<?= $idx + 1 ?></span></td>
                                            <td><strong><?= e($b['brand_name']) ?></strong></td>
                                            <td><strong><?= number_format($b['jumlah_terjual']) ?></strong></td>
                                            <td><?= format_rupiah($b['total_nilai']) ?></td>
                                            <td><?= $b['kontribusi_unit'] ?>% unit &bull; <?= $b['kontribusi_nilai'] ?>% nilai</td>
                                            <td><span class="badge badge-primary"><?= number_format($b['unit_baru']) ?></span></td>
                                            <td><span class="badge badge-warning"><?= number_format($b['unit_bekas']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
