<?php
// Expects: $pdo, $dateFrom, $dateTo, $perfData, $resetUrl, $isHrd (bool)
$rows = $perfData['rows'] ?? [];
$trendMonths = $perfData['trend_months'] ?? [];
$trendSeries = $perfData['trend_series'] ?? [];

$totalUnits = 0;
$totalValue = 0.0;
$totalHandled = 0;
foreach ($rows as $r) {
    $totalUnits += $r['unit_terjual'];
    $totalValue += $r['total_nilai'];
    $totalHandled += $r['total_ditangani'];
}
$overallConv = $totalHandled > 0 ? round(($totalUnits / $totalHandled) * 100, 1) : 0.0;
$maxUnits = !empty($rows) ? max(1, max(array_column($rows, 'unit_terjual'))) : 1;

$maxTrendVal = 1;
foreach ($trendSeries as $ts) {
    foreach ($ts['data'] as $pt) {
        if ($pt['units'] > $maxTrendVal) {
            $maxTrendVal = $pt['units'];
        }
    }
}
?>
<div class="print-only-header">
    <h2>GarasiGo - Laporan Peringkat &amp; Performa Sales</h2>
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
            <a href="<?= e($resetUrl) ?>" class="btn btn-secondary">Reset (1 Tahun)</a>
        </div>
    </form>
</div>

<div class="stats-grid mb-4">
    <div class="stat-card">
        <div class="stat-info">
            <div class="stat-label">Top Sales</div>
            <div class="stat-number" style="font-size:18px;"><?= !empty($rows) && $rows[0]['unit_terjual'] > 0 ? e($rows[0]['sales_name']) : '-' ?></div>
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
            <div class="stat-label">Conversion Rate Keseluruhan</div>
            <div class="stat-number"><?= number_format($overallConv, 1) ?>%</div>
        </div>
    </div>
</div>

<?php if (empty($rows) || ($totalUnits === 0 && $totalHandled === 0)): ?>
    <div class="empty-state-box">
        <h4>Belum ada data performa sales pada periode ini</h4>
        <p>Ubah rentang tanggal filter untuk melihat peringkat dan tren penjualan sales.</p>
    </div>
<?php else: ?>
    <div class="report-grid-2">
        <div class="chart-card">
            <div class="chart-card-header">
                <h3 class="chart-card-title">Grafik Peringkat Sales</h3>
                <span class="chart-card-subtitle">Unit terjual (tie-break nilai penjualan)</span>
            </div>
            <div class="bar-chart-list">
                <?php foreach ($rows as $idx => $r): ?>
                    <?php $pct = $maxUnits > 0 ? round(($r['unit_terjual'] / $maxUnits) * 100, 1) : 0; ?>
                    <div class="bar-chart-row">
                        <div class="bar-chart-meta">
                            <span class="bar-chart-label">#<?= $idx + 1 ?> <?= e($r['sales_name']) ?></span>
                            <span class="bar-chart-value"><?= $r['unit_terjual'] ?> unit &bull; <?= format_rupiah($r['total_nilai']) ?></span>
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
                <h3 class="chart-card-title">Tren Bulanan Top 3 Sales</h3>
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
                <svg viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" width="100%" height="220" role="img" aria-label="Tren Bulanan Top 3 Sales">
                    <line x1="<?= $padL ?>" y1="<?= $padT + $plotH ?>" x2="<?= $svgW - $padR ?>" y2="<?= $padT + $plotH ?>" stroke="var(--border-strong)" stroke-width="1"/>
                    <?php foreach ($trendMonths as $mi => $ym): ?>
                        <?php $lx = $padL + ($mi * $stepX); ?>
                        <text x="<?= round($lx, 1) ?>" y="<?= $svgH - 12 ?>" text-anchor="middle" font-size="10" fill="var(--text-muted)"><?= e(date('M y', strtotime($ym . '-01'))) ?></text>
                    <?php endforeach; ?>
                    <?php foreach ($trendSeries as $si => $series): ?>
                        <?php
                            $ptsStr = [];
                            $pi = 0;
                            foreach ($trendMonths as $ym) {
                                $val = $series['data'][$ym]['units'] ?? 0;
                                $px = $padL + ($pi * $stepX);
                                $py = $padT + $plotH - ($maxTrendVal > 0 ? ($val / $maxTrendVal) * $plotH : 0);
                                $ptsStr[] = round($px, 1) . ',' . round($py, 1);
                                $pi++;
                            }
                            $col = $colors[$si % 3];
                        ?>
                        <polyline fill="none" stroke="<?= $col ?>" stroke-width="2.5" points="<?= implode(' ', $ptsStr) ?>"/>
                        <?php $pi = 0; foreach ($trendMonths as $ym): ?>
                            <?php
                                $val = $series['data'][$ym]['units'] ?? 0;
                                $px = $padL + ($pi * $stepX);
                                $py = $padT + $plotH - ($maxTrendVal > 0 ? ($val / $maxTrendVal) * $plotH : 0);
                                $pi++;
                            ?>
                            <circle cx="<?= round($px, 1) ?>" cy="<?= round($py, 1) ?>" r="3.5" fill="<?= $col ?>"/>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </svg>
            </div>
            <div class="svg-chart-legend">
                <?php foreach ($trendSeries as $si => $series): ?>
                    <span class="legend-item"><span class="legend-dot c<?= $si + 1 ?>"></span><?= e($series['sales_name']) ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 style="margin:0;font-size:16px;font-weight:700;color:var(--secondary);">Peringkat Sales (1 Tahun / Periode Terpilih)</h3>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Peringkat</th>
                            <th>Nama Sales</th>
                            <th>Unit Terjual</th>
                            <th>Total Nilai Penjualan</th>
                            <th>Pengajuan Ditangani</th>
                            <th>Conversion Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $idx => $r): ?>
                            <tr>
                                <td><span class="rank-badge <?= $idx < 3 ? 'rank-' . ($idx + 1) : '' ?>">#<?= $idx + 1 ?></span></td>
                                <td>
                                    <strong><?= e($r['sales_name']) ?></strong>
                                    <div style="font-size:12px;color:var(--text-muted);"><?= e($r['sales_email']) ?></div>
                                </td>
                                <td><strong><?= number_format($r['unit_terjual']) ?></strong></td>
                                <td><?= format_rupiah($r['total_nilai']) ?></td>
                                <td><?= number_format($r['total_ditangani']) ?></td>
                                <td><span class="badge <?= $r['conversion_rate'] >= 50 ? 'badge-success' : 'badge-primary' ?>"><?= number_format($r['conversion_rate'], 1) ?>%</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
