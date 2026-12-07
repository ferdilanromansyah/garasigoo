<?php
require_once '../../bootstrap.php';
require_role('admin');

$report_type = $_GET['report_type'] ?? 'sales';
$valid_types = ['sales', 'transactions', 'vehicles', 'trade_ins', 'services', 'activity_logs'];
if (!in_array($report_type, $valid_types)) {
    $report_type = 'sales';
}

$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$status = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

$pdo = db();

// Dynamic Query
$results = [];
$params = [$date_from, $date_to];
$whereStr = "DATE(created_at) BETWEEN ? AND ?";

if ($report_type === 'sales') {
    $sql = "SELECT u.name, 
            COUNT(pr.id) as handled, 
            SUM(CASE WHEN pr.status='completed' THEN 1 ELSE 0 END) as completed,
            (SELECT SUM(t.total_price) FROM transactions t JOIN purchase_requests pr2 ON t.purchase_request_id = pr2.id WHERE pr2.sales_id = u.id AND t.status='completed' AND DATE(t.created_at) BETWEEN ? AND ?) as omzet
            FROM users u
            LEFT JOIN purchase_requests pr ON pr.sales_id = u.id AND DATE(pr.created_at) BETWEEN ? AND ?
            WHERE u.role = 'sales'
            GROUP BY u.id
            ORDER BY completed DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$date_from, $date_to, $date_from, $date_to]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($report_type === 'transactions') {
    $whereStr = "DATE(t.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND t.status = ?"; $params[] = $status; }
    if ($search) { $whereStr .= " AND t.transaction_number LIKE ?"; $params[] = "%$search%"; }
    
    $sql = "SELECT t.transaction_number, t.created_at, u.name as customer, v.name as vehicle, s.name as sales, t.payment_method, t.total_price, t.status
            FROM transactions t
            LEFT JOIN users u ON t.user_id = u.id
            LEFT JOIN vehicles v ON t.vehicle_id = v.id
            LEFT JOIN users s ON t.sales_id = s.id
            WHERE $whereStr
            ORDER BY t.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($report_type === 'vehicles') {
    $whereStr = "DATE(v.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND v.status = ?"; $params[] = $status; }
    if ($search) { $whereStr .= " AND v.name LIKE ?"; $params[] = "%$search%"; }
    
    $sql = "SELECT b.name as brand, v.name, v.condition, v.year, v.price, v.stock, v.status
            FROM vehicles v
            LEFT JOIN brands b ON v.brand_id = b.id
            WHERE $whereStr
            ORDER BY v.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($report_type === 'trade_ins') {
    $whereStr = "DATE(ti.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND ti.status = ?"; $params[] = $status; }
    
    $sql = "SELECT ti.created_at, u.name as customer, ti.brand, ti.vehicle_name, ti.estimated_price, s.name as sales, ti.status
            FROM trade_ins ti
            LEFT JOIN users u ON ti.user_id = u.id
            LEFT JOIN users s ON ti.sales_id = s.id
            WHERE $whereStr
            ORDER BY ti.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($report_type === 'services') {
    $whereStr = "DATE(sb.created_at) BETWEEN ? AND ?";
    if ($status) { $whereStr .= " AND sb.status = ?"; $params[] = $status; }
    
    $sql = "SELECT sb.created_at, u.name as customer, CONCAT(COALESCE(sb.vehicle_brand,''), ' ', COALESCE(sb.vehicle_model,'')) as vehicle, sb.service_type, sb.service_date, sb.status
            FROM service_bookings sb
            LEFT JOIN users u ON sb.user_id = u.id
            WHERE $whereStr
            ORDER BY sb.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($report_type === 'activity_logs') {
    $whereStr = "DATE(al.created_at) BETWEEN ? AND ?";
    if ($search) { $whereStr .= " AND al.action LIKE ?"; $params[] = "%$search%"; }
    
    $sql = "SELECT al.created_at, u.name as user_name, al.action, al.table_name, al.record_id, al.description, al.ip_address
            FROM activity_logs al
            LEFT JOIN users u ON al.user_id = u.id
            WHERE $whereStr
            ORDER BY al.created_at DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="laporan-garasigo-' . $report_type . '-' . date('Ymd') . '.csv"');

$output = fopen('php://output', 'w');
// Output UTF-8 BOM
fputs($output, "\xEF\xBB\xBF");

if ($report_type === 'sales') {
    fputcsv($output, ['Nama Sales', 'Total Pengajuan Ditangani', 'Total Transaksi Selesai', 'Total Nilai Penjualan (Omzet)']);
} elseif ($report_type === 'transactions') {
    fputcsv($output, ['No TRX', 'Tanggal', 'Customer', 'Kendaraan', 'Sales', 'Metode Bayar', 'Total Harga', 'Status']);
} elseif ($report_type === 'vehicles') {
    fputcsv($output, ['Merek', 'Nama/Model', 'Kondisi', 'Tahun', 'Harga', 'Stok', 'Status']);
} elseif ($report_type === 'trade_ins') {
    fputcsv($output, ['Tanggal', 'Customer', 'Merek', 'Model', 'Estimasi Harga', 'Sales', 'Status']);
} elseif ($report_type === 'services') {
    fputcsv($output, ['Tanggal Booking', 'Customer', 'Kendaraan', 'Tipe Servis', 'Tanggal Servis', 'Waktu Servis', 'Status']);
} elseif ($report_type === 'activity_logs') {
    fputcsv($output, ['Tanggal', 'User', 'Aksi', 'Tabel', 'ID Rekord', 'Deskripsi', 'IP Address']);
}

foreach ($results as $row) {
    fputcsv($output, $row);
}

fclose($output);
exit;
