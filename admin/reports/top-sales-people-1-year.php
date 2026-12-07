<?php
require_once __DIR__ . '/../../bootstrap.php';
require_role('admin');

$pdo = db();
$defaultFrom = date('Y-m-d', strtotime('-1 year'));
$defaultTo = date('Y-m-d');
[$dateFrom, $dateTo] = validate_date_range($_GET['date_from'] ?? $defaultFrom, $_GET['date_to'] ?? $defaultTo, $defaultFrom, $defaultTo);

$perfData = get_sales_performance_data($pdo, $dateFrom, $dateTo);

if (($_GET['export'] ?? '') === 'csv') {
    $csvRows = [];
    $rank = 1;
    foreach ($perfData['rows'] as $r) {
        $csvRows[] = [
            $rank++,
            $r['sales_name'],
            $r['sales_email'],
            $r['unit_terjual'],
            number_format($r['total_nilai'], 0, '', ''),
            $r['total_ditangani'],
            $r['conversion_rate'] . '%',
        ];
    }
    send_csv_download(
        'top-sales-1-tahun-' . date('Ymd') . '.csv',
        ['Peringkat', 'Nama Sales', 'Email', 'Unit Terjual', 'Total Nilai (Rp)', 'Pengajuan Ditangani', 'Conversion Rate'],
        $csvRows
    );
}

$pageTitle = 'Top Sales People (1 Tahun)';
$breadcrumbs = [
    ['label' => 'Dashboard', 'url' => '/admin/dashboard.php'],
    ['label' => 'Laporan', 'url' => '/admin/reports/index.php'],
    ['label' => 'Top Sales 1 Tahun', 'url' => ''],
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
$resetUrl = '/admin/reports/top-sales-people-1-year.php';
$isHrd = false;

require_once __DIR__ . '/../../includes/header.php';
?>
<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../../includes/dashboard_header.php'; ?>
        <?php require_once __DIR__ . '/../../includes/alerts.php'; ?>
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../../includes/reports/sales_performance_view.php'; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
