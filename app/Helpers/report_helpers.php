<?php

if (!function_exists('hrd_sidebar_menu')) {
    function hrd_sidebar_menu() {
        return [
            ['url' => '/hrd/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
            ['url' => '/hrd/sales-performance.php', 'label' => 'Performa Sales', 'icon' => 'trending'],
            ['url' => '/hrd/attendance.php', 'label' => 'Presensi', 'icon' => 'clock'],
            ['url' => '/hrd/reports/sales-reward.php', 'label' => 'Laporan Reward', 'icon' => 'award'],
            ['url' => '/hrd/reward-settings.php', 'label' => 'Pengaturan Reward', 'icon' => 'sliders'],
        ];
    }
}

if (!function_exists('sale_date_sql')) {
    /**
     * Consistent SQL expression for the date a purchase_request became completed.
     * Uses the earliest activity_logs 'completed' timestamp, falling back to updated_at.
     */
    function sale_date_sql($alias = 'pr') {
        return "COALESCE((SELECT MIN(al.created_at) FROM activity_logs al WHERE al.table_name = 'purchase_requests' AND al.record_id = {$alias}.id AND al.action = 'update_status' AND al.description LIKE '%completed%'), {$alias}.updated_at)";
    }
}

if (!function_exists('validate_date_range')) {
    function validate_date_range($from, $to, $defaultFrom, $defaultTo) {
        $validFrom = validate_date($from) ? $from : $defaultFrom;
        $validTo = validate_date($to) ? $to : $defaultTo;
        if ($validFrom > $validTo) {
            [$validFrom, $validTo] = [$validTo, $validFrom];
        }
        return [$validFrom, $validTo];
    }
}

if (!function_exists('send_csv_download')) {
    function send_csv_download($filename, $headers, $rows) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }
}

if (!function_exists('get_sales_performance_data')) {
    /**
     * Shared query for Feature 3: Top Sales People (Admin & HRD).
     */
    function get_sales_performance_data($pdo, $dateFrom, $dateTo) {
        $saleDateExpr = sale_date_sql('pr');

        $sql = "
            SELECT
                u.id AS sales_id,
                u.name AS sales_name,
                u.email AS sales_email,
                u.status AS sales_status,
                COUNT(CASE WHEN pr.status = 'completed' AND DATE({$saleDateExpr}) BETWEEN ? AND ? THEN 1 END) AS unit_terjual,
                COALESCE(SUM(CASE WHEN pr.status = 'completed' AND DATE({$saleDateExpr}) BETWEEN ? AND ? THEN v.price ELSE 0 END), 0) AS total_nilai,
                COUNT(CASE WHEN DATE(pr.created_at) BETWEEN ? AND ? THEN 1 END) AS total_ditangani
            FROM users u
            LEFT JOIN purchase_requests pr ON pr.sales_id = u.id
            LEFT JOIN vehicles v ON pr.vehicle_id = v.id
            WHERE u.role = 'sales'
            GROUP BY u.id, u.name, u.email, u.status
            ORDER BY unit_terjual DESC, total_nilai DESC, u.name ASC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$dateFrom, $dateTo, $dateFrom, $dateTo, $dateFrom, $dateTo]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['unit_terjual'] = (int)$r['unit_terjual'];
            $r['total_nilai'] = (float)$r['total_nilai'];
            $r['total_ditangani'] = (int)$r['total_ditangani'];
            $r['conversion_rate'] = $r['total_ditangani'] > 0
                ? round(($r['unit_terjual'] / $r['total_ditangani']) * 100, 1)
                : 0.0;
        }
        unset($r);

        // Monthly trend for Top 3 sales
        $top3 = array_slice($rows, 0, 3);
        $top3Ids = array_column($top3, 'sales_id');
        $trendMonths = [];
        $trendSeries = [];

        if (!empty($top3Ids)) {
            $startMonth = new DateTime(date('Y-m-01', strtotime($dateFrom)));
            $endMonth = new DateTime(date('Y-m-01', strtotime($dateTo)));
            $endMonth->modify('+1 month');
            $interval = new DateInterval('P1M');
            foreach (new DatePeriod($startMonth, $interval, $endMonth) as $dt) {
                $trendMonths[] = $dt->format('Y-m');
            }

            $placeholders = implode(',', array_fill(0, count($top3Ids), '?'));
            $trendSql = "
                SELECT
                    pr.sales_id,
                    DATE_FORMAT({$saleDateExpr}, '%Y-%m') AS ym,
                    COUNT(*) AS units,
                    COALESCE(SUM(v.price), 0) AS nilai
                FROM purchase_requests pr
                JOIN vehicles v ON pr.vehicle_id = v.id
                WHERE pr.status = 'completed'
                  AND pr.sales_id IN ({$placeholders})
                  AND DATE({$saleDateExpr}) BETWEEN ? AND ?
                GROUP BY pr.sales_id, ym
                ORDER BY ym ASC
            ";
            $tStmt = $pdo->prepare($trendSql);
            $tStmt->execute(array_merge($top3Ids, [$dateFrom, $dateTo]));
            $rawTrend = $tStmt->fetchAll();

            $map = [];
            foreach ($rawTrend as $rt) {
                $map[(int)$rt['sales_id']][$rt['ym']] = [
                    'units' => (int)$rt['units'],
                    'nilai' => (float)$rt['nilai'],
                ];
            }

            foreach ($top3 as $t) {
                $sid = (int)$t['sales_id'];
                $seriesData = [];
                foreach ($trendMonths as $ym) {
                    $seriesData[$ym] = $map[$sid][$ym] ?? ['units' => 0, 'nilai' => 0.0];
                }
                $trendSeries[] = [
                    'sales_id' => $sid,
                    'sales_name' => $t['sales_name'],
                    'data' => $seriesData,
                ];
            }
        }

        return [
            'rows' => $rows,
            'trend_months' => $trendMonths,
            'trend_series' => $trendSeries,
        ];
    }
}

if (!function_exists('get_reward_settings')) {
    function get_reward_settings($pdo) {
        $row = $pdo->query("SELECT * FROM reward_settings ORDER BY id ASC LIMIT 1")->fetch();
        if (!$row) {
            return [
                'id' => 1,
                'bobot_presensi' => 30,
                'bobot_penjualan' => 40,
                'bobot_review' => 30,
                'jam_batas_masuk' => '09:00:00',
                'min_review' => 3,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
        }
        return $row;
    }
}

if (!function_exists('count_weekdays')) {
    function count_weekdays($startDate, $endDate) {
        $start = new DateTime($startDate);
        $end = new DateTime($endDate);
        if ($start > $end) {
            return 0;
        }
        $endInclusive = clone $end;
        $endInclusive->modify('+1 day');
        $count = 0;
        foreach (new DatePeriod($start, new DateInterval('P1D'), $endInclusive) as $day) {
            if ((int)$day->format('N') <= 5) {
                $count++;
            }
        }
        return $count;
    }
}

if (!function_exists('calculate_sales_reward_scores')) {
    /**
     * Compute Feature 4D reward scores for all active sales in [periodeAwal, periodeAkhir].
     */
    function calculate_sales_reward_scores($pdo, $periodeAwal, $periodeAkhir) {
        $settings = get_reward_settings($pdo);
        $bobotPresensi = (int)$settings['bobot_presensi'];
        $bobotPenjualan = (int)$settings['bobot_penjualan'];
        $bobotReview = (int)$settings['bobot_review'];
        $minReview = (int)$settings['min_review'];
        $totalWeekdays = count_weekdays($periodeAwal, $periodeAkhir);

        $salesList = $pdo->query("SELECT id, name, email, status FROM users WHERE role = 'sales' ORDER BY name ASC")->fetchAll();
        if (empty($salesList)) {
            return ['settings' => $settings, 'total_weekdays' => $totalWeekdays, 'rows' => []];
        }

        // Attendance aggregation per sales
        $attStmt = $pdo->prepare("
            SELECT
                sales_id,
                SUM(CASE WHEN status = 'hadir' THEN 1 ELSE 0 END) AS hari_hadir,
                SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) AS hari_terlambat,
                SUM(CASE WHEN status = 'izin' THEN 1 ELSE 0 END) AS hari_izin,
                SUM(CASE WHEN status = 'sakit' THEN 1 ELSE 0 END) AS hari_sakit,
                SUM(CASE WHEN status = 'alpha' THEN 1 ELSE 0 END) AS hari_alpha
            FROM sales_attendance
            WHERE tanggal BETWEEN ? AND ?
            GROUP BY sales_id
        ");
        $attStmt->execute([$periodeAwal, $periodeAkhir]);
        $attMap = [];
        foreach ($attStmt->fetchAll() as $a) {
            $attMap[(int)$a['sales_id']] = $a;
        }

        // Sales aggregation per sales
        $saleDateExpr = sale_date_sql('pr');
        $salesStmt = $pdo->prepare("
            SELECT
                pr.sales_id,
                COUNT(*) AS unit_terjual,
                COALESCE(SUM(v.price), 0) AS nilai_penjualan
            FROM purchase_requests pr
            JOIN vehicles v ON pr.vehicle_id = v.id
            WHERE pr.status = 'completed'
              AND pr.sales_id IS NOT NULL
              AND DATE({$saleDateExpr}) BETWEEN ? AND ?
            GROUP BY pr.sales_id
        ");
        $salesStmt->execute([$periodeAwal, $periodeAkhir]);
        $salesMap = [];
        $maxNilai = 0.0;
        foreach ($salesStmt->fetchAll() as $s) {
            $val = (float)$s['nilai_penjualan'];
            if ($val > $maxNilai) {
                $maxNilai = $val;
            }
            $salesMap[(int)$s['sales_id']] = [
                'unit_terjual' => (int)$s['unit_terjual'],
                'nilai_penjualan' => $val,
            ];
        }

        // Reviews aggregation per sales (only 'tampil')
        $revStmt = $pdo->prepare("
            SELECT
                sales_id,
                COUNT(*) AS jumlah_review,
                AVG(rating) AS rata_rating
            FROM sales_reviews
            WHERE status = 'tampil'
              AND DATE(created_at) BETWEEN ? AND ?
            GROUP BY sales_id
        ");
        $revStmt->execute([$periodeAwal, $periodeAkhir]);
        $revMap = [];
        foreach ($revStmt->fetchAll() as $rv) {
            $revMap[(int)$rv['sales_id']] = [
                'jumlah_review' => (int)$rv['jumlah_review'],
                'rata_rating' => (float)$rv['rata_rating'],
            ];
        }

        $rows = [];
        foreach ($salesList as $u) {
            $sid = (int)$u['id'];
            $att = $attMap[$sid] ?? ['hari_hadir' => 0, 'hari_terlambat' => 0, 'hari_izin' => 0, 'hari_sakit' => 0, 'hari_alpha' => 0];
            $hariHadir = (int)$att['hari_hadir'];
            $hariTerlambat = (int)$att['hari_terlambat'];
            $hariIzin = (int)$att['hari_izin'];
            $hariSakit = (int)$att['hari_sakit'];
            $hariAlpha = (int)$att['hari_alpha'];

            $hariKerjaEfektif = max(0, $totalWeekdays - $hariIzin - $hariSakit);
            $skorPresensi = $hariKerjaEfektif > 0
                ? (($hariHadir + 0.5 * $hariTerlambat) / $hariKerjaEfektif) * 100
                : 0.0;
            $skorPresensi = min(100.0, round($skorPresensi, 2));

            $sl = $salesMap[$sid] ?? ['unit_terjual' => 0, 'nilai_penjualan' => 0.0];
            $skorPenjualan = $maxNilai > 0
                ? round(($sl['nilai_penjualan'] / $maxNilai) * 100, 2)
                : 0.0;

            $rv = $revMap[$sid] ?? ['jumlah_review' => 0, 'rata_rating' => 0.0];
            $reviewCukup = $rv['jumlah_review'] >= $minReview && $rv['jumlah_review'] > 0;
            $skorReview = $reviewCukup
                ? round(($rv['rata_rating'] / 5.0) * 100, 2)
                : 0.0;

            $skorAkhir = round(
                ($skorPresensi * $bobotPresensi + $skorPenjualan * $bobotPenjualan + $skorReview * $bobotReview) / 100,
                2
            );

            $rows[] = [
                'sales_id' => $sid,
                'sales_name' => $u['name'],
                'sales_email' => $u['email'],
                'hari_hadir' => $hariHadir,
                'hari_terlambat' => $hariTerlambat,
                'hari_izin' => $hariIzin,
                'hari_sakit' => $hariSakit,
                'hari_alpha' => $hariAlpha,
                'hari_kerja_efektif' => $hariKerjaEfektif,
                'skor_presensi' => $skorPresensi,
                'unit_terjual' => $sl['unit_terjual'],
                'nilai_penjualan' => $sl['nilai_penjualan'],
                'skor_penjualan' => $skorPenjualan,
                'jumlah_review' => $rv['jumlah_review'],
                'rata_rating' => round($rv['rata_rating'], 2),
                'review_cukup' => $reviewCukup,
                'skor_review' => $skorReview,
                'skor_akhir' => $skorAkhir,
            ];
        }

        usort($rows, function ($a, $b) {
            if ($b['skor_akhir'] != $a['skor_akhir']) {
                return $b['skor_akhir'] <=> $a['skor_akhir'];
            }
            if ($b['nilai_penjualan'] != $a['nilai_penjualan']) {
                return $b['nilai_penjualan'] <=> $a['nilai_penjualan'];
            }
            if ($b['unit_terjual'] != $a['unit_terjual']) {
                return $b['unit_terjual'] <=> $a['unit_terjual'];
            }
            return $b['skor_presensi'] <=> $a['skor_presensi'];
        });

        $rank = 1;
        foreach ($rows as &$r) {
            $r['peringkat'] = $rank++;
        }
        unset($r);

        return [
            'settings' => $settings,
            'total_weekdays' => $totalWeekdays,
            'max_nilai' => $maxNilai,
            'rows' => $rows,
        ];
    }
}
