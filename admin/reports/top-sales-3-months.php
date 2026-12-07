<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pdo = db();
$defaultFrom = date('Y-m-d', strtotime('-3 months'));
$defaultTo = date('Y-m-d');
[$dateFrom, $dateTo] = validate_date_range($_GET['date_from'] ?? $defaultFrom, $_GET['date_to'] ?? $defaultTo, $defaultFrom, $defaultTo);

$saleDateExpr = sale_date_sql('pr');

// Unit/Model ranking query
$stmt = $pdo->prepare("
    SELECT
        v.id AS vehicle_id,
        v.name AS vehicle_name,
        v.model AS vehicle_model,
        v.`condition` AS vehicle_condition,
        b.name AS brand_name,
        COUNT(*) AS jumlah_terjual,
        COALESCE(SUM(v.price), 0) AS total_nilai
    FROM purchase_requests pr
    JOIN vehicles v ON pr.vehicle_id = v.id
    JOIN brands b ON v.brand_id = b.id
    WHERE pr.status = 'completed'
      AND DATE({$saleDateExpr}) BETWEEN ? AND ?
    GROUP BY v.id, v.name, v.model, v.`condition`, b.name
    ORDER BY jumlah_terjual DESC, total_nilai DESC, v.name ASC
");
$stmt->execute([$dateFrom, $dateTo]);
$units = $stmt->fetchAll();

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    $csvRows = [];
    $rank = 1;
    foreach ($units as $u) {
        $csvRows[] = [
            $rank++,
            $u['vehicle_name'],
            $u['vehicle_model'],
            $u['brand_name'],
            ucfirst($u['vehicle_condition']),
            (int)$u['jumlah_terjual'],
            number_format((float)$u['total_nilai'], 0, '', ''),
        ];
    }
    send_csv_download(
        'top-unit-terjual-' . date('Ymd') . '.csv',
        ['Peringkat', 'Nama Unit', 'Model', 'Merek', 'Kondisi', 'Jumlah Terjual', 'Total Nilai (Rp)'],
        $csvRows
    );
}

// Summary KPIs
$totalUnits = 0;
$totalValue = 0.0;
foreach ($units as $u) {
    $totalUnits += (int)$u['jumlah_terjual'];
    $totalValue += (float)$u['total_nilai'];
}

$d1 = new DateTime($dateFrom);
$d2 = new DateTime($dateTo);
$diffDays = max(1, (int)$d1->diff($d2)->days + 1);
$monthsCount = max(1.0, round($diffDays / 30.0, 2));
$avgUnitsPerMonth = round($totalUnits / $monthsCount, 1);
$avgValuePerMonth = $totalValue / $monthsCount;

// Monthly trend
$trendStmt = $pdo->prepare("
    SELECT
        DATE_FORMAT({$saleDateExpr}, '%Y-%m') AS ym,
        COUNT(*) AS jumlah_unit,
        COALESCE(SUM(v.price), 0) AS total_nilai
    FROM purchase_requests pr
    JOIN vehicles v ON pr.vehicle_id = v.id
    WHERE pr.status = 'completed'
      AND DATE({$saleDateExpr}) BETWEEN ? AND ?
    GROUP BY ym
    ORDER BY ym ASC
");
$trendStmt->execute([$dateFrom, $dateTo]);
$rawTrend = $trendStmt->fetchAll();
$trendMap = [];
foreach ($rawTrend as $rt) {
    $trendMap[$rt['ym']] = ['units' => (int)$rt['jumlah_unit'], 'nilai' => (float)$rt['total_nilai']];
}

$trendMonths = [];
$startMonth = new DateTime(date('Y-m-01', strtotime($dateFrom)));
$endMonth = new DateTime(date('Y-m-01', strtotime($dateTo)));
$endMonth->modify('+1 month');
foreach (new DatePeriod($startMonth, new DateInterval('P1M'), $endMonth) as $dt) {
    $ym = $dt->format('Y-m');
    $trendMonths[] = [
        'ym' => $ym,
        'label' => $dt->format('M Y'),
        'units' => $trendMap[$ym]['units'] ?? 0,
        'nilai' => $trendMap[$ym]['nilai'] ?? 0.0,
    ];
}

$top10 = array_slice($units, 0, 10);
$maxTop10Units = !empty($top10) ? max(array_column($top10, 'jumlah_terjual')) : 1;
$maxTrendUnits = !empty($trendMonths) ? max(1, max(array_column($trendMonths, 'units'))) : 1;

$pageTitle = 'Top Unit Terjual (3 Bulan)';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => '/admin/dashboard.php'],
    ['label' => 'Laporan', 'url' => '/admin/reports/index.php'],
    ['label' => 'Top Unit 3 Bulan', 'url' => ''],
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
                <h2>GarasiGo - Laporan Unit Kendaraan Terlaris</h2>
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
                        <a href="/admin/reports/top-sales-3-months.php" class="btn btn-secondary">Reset (3 Bulan)</a>
                    </div>
                </form>
            </div>

            <div class="stats-grid mb-4">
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
                        <div class="stat-label">Rata-rata / Bulan (Unit)</div>
                        <div class="stat-number"><?= number_format($avgUnitsPerMonth, 1) ?> Unit</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-info">
                        <div class="stat-label">Rata-rata / Bulan (Nilai)</div>
                        <div class="stat-number"><?= format_rupiah($avgValuePerMonth) ?></div>
                    </div>
                </div>
            </div>

            <?php if (empty($units)): ?>
                <div class="empty-state-box">
                    <h4>Tidak ada penjualan selesai pada periode ini</h4>
                    <p>Ubah rentang tanggal filter untuk melihat data penjualan unit kendaraan.</p>
                </div>
            <?php else: ?>
                <div class="report-grid-2">
                    <div class="chart-card">
                        <div class="chart-card-header">
                            <h3 class="chart-card-title">Grafik Batang Top 10 Unit Terjual</h3>
                            <span class="chart-card-subtitle">Berdasarkan jumlah unit</span>
                        </div>
                        <div class="bar-chart-list">
                            <?php foreach ($top10 as $idx => $item): ?>
                                <?php $pct = $maxTop10Units > 0 ? round(((int)$item['jumlah_terjual'] / $maxTop10Units) * 100, 1) : 0; ?>
                                <div class="bar-chart-row">
                                    <div class="bar-chart-meta">
                                        <span class="bar-chart-label">#<?= $idx + 1 ?> <?= e($item['vehicle_name']) ?> (<?= e($item['brand_name']) ?>)</span>
                                        <span class="bar-chart-value"><?= (int)$item['jumlah_terjual'] ?> unit</span>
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
                            <h3 class="chart-card-title">Tren Penjualan per Bulan</h3>
                            <span class="chart-card-subtitle">Unit terjual per bulan</span>
                        </div>
                        <div class="svg-chart-wrap">
                            <?php
                                $colCount = max(1, count($trendMonths));
                                $svgW = max(360, $colCount * 80);
                                $svgH = 220;
                                $padL = 36;
                                $padB = 34;
                                $padT = 20;
                                $plotH = $svgH - $padT - $padB;
                                $slotW = ($svgW - $padL - 16) / $colCount;
                                $barW = min(38, max(16, $slotW * 0.55));
                            ?>
                            <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" width="100%" height="220" role="img" aria-label="Tren Penjualan Bulanan">
                                <line x1="<?= $padL ?>" y1="<?= $padT + $plotH ?>" x2="<?= $svgW - 10 ?>" y2="<?= $padT + $plotH ?>" stroke="var(--border-strong)" stroke-width="1"/>
                                <?php foreach ($trendMonths as $i => $tm): ?>
                                    <?php
                                        $bh = $maxTrendUnits > 0 ? ($tm['units'] / $maxTrendUnits) * $plotH : 0;
                                        $x = $padL + ($i * $slotW) + (($slotW - $barW) / 2);
                                        $y = $padT + $plotH - $bh;
                                    ?>
                                    <rect x="<?= round($x, 1) ?>" y="<?= round($y, 1) ?>" width="<?= round($barW, 1) ?>" height="<?= round(max(2, $bh), 1) ?>" rx="4" fill="var(--primary)"/>
                                    <text x="<?= round($x + $barW / 2, 1) ?>" y="<?= round($y - 6, 1) ?>" text-anchor="middle" font-size="11" font-weight="700" fill="var(--secondary)"><?= (int)$tm['units'] ?></text>
                                    <text x="<?= round($x + $barW / 2, 1) ?>" y="<?= $svgH - 12 ?>" text-anchor="middle" font-size="11" fill="var(--text-muted)"><?= e($tm['label']) ?></text>
                                <?php endforeach; ?>
                            </svg>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Peringkat Unit / Model Kendaraan Terjual</h3>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Peringkat</th>
                                        <th>Nama Unit</th>
                                        <th>Model</th>
                                        <th>Merek</th>
                                        <th>Kondisi</th>
                                        <th>Jumlah Terjual</th>
                                        <th>Total Nilai</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($units as $idx => $u): ?>
                                        <tr>
                                            <td><span class="rank-badge <?= $idx < 3 ? 'rank-' . ($idx + 1) : '' ?>">#<?= $idx + 1 ?></span></td>
                                            <td><strong><?= e($u['vehicle_name']) ?></strong></td>
                                            <td><?= e($u['vehicle_model']) ?></td>
                                            <td><?= e($u['brand_name']) ?></td>
                                            <td><span class="badge <?= $u['vehicle_condition'] === 'baru' ? 'badge-primary' : 'badge-warning' ?>"><?= e(ucfirst($u['vehicle_condition'])) ?></span></td>
                                            <td><strong><?= number_format((int)$u['jumlah_terjual']) ?></strong></td>
                                            <td><?= format_rupiah($u['total_nilai']) ?></td>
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
