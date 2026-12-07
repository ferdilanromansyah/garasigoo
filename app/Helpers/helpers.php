<?php

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('redirect')) {
    function redirect($url) {
        header("Location: $url");
        exit;
    }
}

if (!function_exists('flash')) {
    function flash($key, $value = null) {
        if ($value !== null) {
            $_SESSION['flash'][$key] = $value;
        } else {
            $val = $_SESSION['flash'][$key] ?? null;
            unset($_SESSION['flash'][$key]);
            return $val;
        }
    }
}

if (!function_exists('old')) {
    function old($key, $default = '') {
        return $_SESSION['old'][$key] ?? $default;
    }
}

if (!function_exists('format_rupiah')) {
    function format_rupiah($number) {
        return 'Rp ' . number_format((float)$number, 0, ',', '.');
    }
}

if (!function_exists('asset')) {
    function asset($path) {
        return rtrim(env('APP_URL', ''), '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('base_url')) {
    function base_url($path = '') {
        return asset($path);
    }
}

if (!function_exists('is_active')) {
    function is_active($path) {
        $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        return $currentPath === $path;
    }
}

if (!function_exists('generate_filename')) {
    function generate_filename($extension) {
        return bin2hex(random_bytes(16)) . '.' . ltrim($extension, '.');
    }
}

if (!function_exists('time_ago')) {
    function time_ago($datetime) {
        $time = strtotime($datetime);
        $diff = time() - $time;
        
        if ($diff < 60) {
            return $diff . ' seconds ago';
        } elseif ($diff < 3600) {
            return floor($diff / 60) . ' minutes ago';
        } elseif ($diff < 86400) {
            return floor($diff / 3600) . ' hours ago';
        } elseif ($diff < 2592000) {
            return floor($diff / 86400) . ' days ago';
        } else {
            return date('Y-m-d', $time);
        }
    }
}

if (!function_exists('calculate_credit')) {
    /**
     * Calculate credit simulation for flat, annuity, and sliding schemes
     *
     * @param float $price OTR Vehicle price
     * @param float $dp Down Payment
     * @param int $tenor Tenor in months
     * @param float $annualRate Annual interest rate in percent (e.g. 5.5 for 5.5%)
     * @param string $scheme 'flat', 'anuitas', or 'sliding'
     * @return array
     */
    function calculate_credit($price, $dp, $tenor, $annualRate, $scheme = 'flat') {
        $price = (float)$price;
        $dp = (float)$dp;
        $tenor = (int)$tenor;
        $annualRate = (float)$annualRate;

        $normScheme = strtolower($scheme);
        if (in_array($normScheme, ['anuitas', 'efektif'])) {
            $scheme = 'anuitas';
        } elseif (in_array($normScheme, ['sliding', 'menurun', 'efektif_menurun'])) {
            $scheme = 'sliding';
        } else {
            $scheme = 'flat';
        }

        if ($price <= 0 || $tenor <= 0 || $dp < 0 || $dp >= $price || $annualRate < 0) {
            return [
                'scheme' => $scheme,
                'principal' => 0,
                'monthly_installment' => 0,
                'first_installment' => 0,
                'last_installment' => 0,
                'total_interest' => 0,
                'total_payment' => 0,
                'interest_percentage' => 0,
                'principal_percentage' => 0,
                'valid' => false
            ];
        }

        $principal = $price - $dp;
        $monthlyRate = ($annualRate / 100) / 12;

        if ($scheme === 'anuitas') {
            if ($annualRate == 0) {
                $monthlyInstallment = $principal / $tenor;
                $totalPayment = $principal;
                $totalInterest = 0;
            } else {
                $factor = pow(1 + $monthlyRate, $tenor);
                $monthlyInstallment = $principal * $monthlyRate * $factor / ($factor - 1);
                $totalPayment = $monthlyInstallment * $tenor;
                $totalInterest = $totalPayment - $principal;
            }
            $firstInstallment = $monthlyInstallment;
            $lastInstallment = $monthlyInstallment;
        } elseif ($scheme === 'sliding') {
            $fixedPrincipal = $principal / $tenor;
            $totalInterest = 0;
            $firstInstallment = 0;
            $lastInstallment = 0;
            $currentBalance = $principal;

            for ($t = 1; $t <= $tenor; $t++) {
                $interest_t = $annualRate > 0 ? ($currentBalance * $monthlyRate) : 0;
                $cicilan_t = $fixedPrincipal + $interest_t;
                if ($t === 1) {
                    $firstInstallment = $cicilan_t;
                }
                if ($t === $tenor) {
                    $lastInstallment = $cicilan_t;
                }
                $totalInterest += $interest_t;
                $currentBalance -= $fixedPrincipal;
            }

            $totalPayment = $principal + $totalInterest;
            $monthlyInstallment = $firstInstallment; // primary reference
        } else {
            // Flat scheme
            $totalInterest = $principal * ($annualRate / 100) * ($tenor / 12);
            $totalPayment = $principal + $totalInterest;
            $monthlyInstallment = $totalPayment / $tenor;
            $firstInstallment = $monthlyInstallment;
            $lastInstallment = $monthlyInstallment;
        }

        $interestPct = $totalPayment > 0 ? round(($totalInterest / $totalPayment) * 100, 2) : 0;
        $principalPct = $totalPayment > 0 ? round(($principal / $totalPayment) * 100, 2) : 0;

        return [
            'scheme' => $scheme,
            'principal' => round($principal, 2),
            'monthly_installment' => round($monthlyInstallment, 2),
            'first_installment' => round($firstInstallment, 2),
            'last_installment' => round($lastInstallment, 2),
            'total_interest' => round($totalInterest, 2),
            'total_payment' => round($totalPayment, 2),
            'interest_percentage' => $interestPct,
            'principal_percentage' => $principalPct,
            'valid' => true
        ];
    }
}

if (!function_exists('generate_amortization_schedule')) {
    /**
     * Generate detailed monthly amortization schedule for annuity or sliding schemes
     *
     * @param float $price
     * @param float $dp
     * @param int $tenor
     * @param float $annualRate
     * @param string $scheme 'anuitas' or 'sliding'
     * @return array
     */
    function generate_amortization_schedule($price, $dp, $tenor, $annualRate, $scheme = 'anuitas') {
        $norm = strtolower($scheme);
        if (in_array($norm, ['sliding', 'menurun', 'efektif_menurun'])) {
            $scheme = 'sliding';
        } elseif (in_array($norm, ['flat'])) {
            $scheme = 'flat';
        } else {
            $scheme = 'anuitas';
        }

        $calc = calculate_credit($price, $dp, $tenor, $annualRate, $scheme);
        if (!$calc['valid']) {
            return [];
        }

        $principal = $calc['principal'];
        $monthlyRate = ($annualRate / 100) / 12;
        $schedule = [];

        if ($scheme === 'sliding') {
            $fixedPrincipal = $principal / $tenor;
            $currentBalance = $principal;

            for ($month = 1; $month <= $tenor; $month++) {
                $beginningBalance = $currentBalance;
                $interestPortion = $annualRate > 0 ? ($beginningBalance * $monthlyRate) : 0;
                $principalPortion = $fixedPrincipal;
                $installment = $principalPortion + $interestPortion;

                if ($month === $tenor) {
                    $principalPortion = $beginningBalance;
                    $endingBalance = 0;
                } else {
                    $endingBalance = $beginningBalance - $principalPortion;
                }

                $rowInterestPct = $installment > 0 ? round(($interestPortion / $installment) * 100, 1) : 0;

                $schedule[] = [
                    'month' => $month,
                    'beginning_balance' => round($beginningBalance, 2),
                    'interest_portion' => round($interestPortion, 2),
                    'principal_portion' => round($principalPortion, 2),
                    'monthly_installment' => round($installment, 2),
                    'ending_balance' => max(0, round($endingBalance, 2)),
                    'interest_percentage' => $rowInterestPct
                ];

                $currentBalance = $endingBalance;
            }
        } elseif ($scheme === 'flat') {
            $fixedPrincipal = $principal / $tenor;
            $fixedInterest = $calc['total_interest'] / $tenor;
            $installment = $fixedPrincipal + $fixedInterest;
            $currentBalance = $principal;

            for ($month = 1; $month <= $tenor; $month++) {
                $beginningBalance = $currentBalance;
                $interestPortion = $fixedInterest;

                if ($month === $tenor) {
                    $principalPortion = $beginningBalance;
                    $endingBalance = 0;
                } else {
                    $principalPortion = $fixedPrincipal;
                    $endingBalance = $beginningBalance - $principalPortion;
                }

                $rowInterestPct = $installment > 0 ? round(($interestPortion / $installment) * 100, 1) : 0;

                $schedule[] = [
                    'month' => $month,
                    'beginning_balance' => round($beginningBalance, 2),
                    'interest_portion' => round($interestPortion, 2),
                    'principal_portion' => round($principalPortion, 2),
                    'monthly_installment' => round($installment, 2),
                    'ending_balance' => max(0, round($endingBalance, 2)),
                    'interest_percentage' => $rowInterestPct
                ];

                $currentBalance = $endingBalance;
            }
        } else {
            // Anuitas
            $monthlyInstallment = $calc['monthly_installment'];
            $currentBalance = $principal;

            for ($month = 1; $month <= $tenor; $month++) {
                $beginningBalance = $currentBalance;
                $interestPortion = $annualRate > 0 ? ($beginningBalance * $monthlyRate) : 0;
                $principalPortion = $monthlyInstallment - $interestPortion;

                if ($month === $tenor || $principalPortion > $beginningBalance) {
                    $principalPortion = $beginningBalance;
                    $installment = $principalPortion + $interestPortion;
                    $endingBalance = 0;
                } else {
                    $installment = $monthlyInstallment;
                    $endingBalance = $beginningBalance - $principalPortion;
                }

                $rowInterestPct = $installment > 0 ? round(($interestPortion / $installment) * 100, 1) : 0;

                $schedule[] = [
                    'month' => $month,
                    'beginning_balance' => round($beginningBalance, 2),
                    'interest_portion' => round($interestPortion, 2),
                    'principal_portion' => round($principalPortion, 2),
                    'monthly_installment' => round($installment, 2),
                    'ending_balance' => max(0, round($endingBalance, 2)),
                    'interest_percentage' => $rowInterestPct
                ];

                $currentBalance = $endingBalance;
            }
        }

        return $schedule;
    }
}

if (!function_exists('expire_old_simulations')) {
    /**
     * Mark expired simulation threads that passed validity days (default 7 days)
     */
    function expire_old_simulations($days = null) {
        $days = (int)($days ?? env('SIMULATION_EXPIRY_DAYS', 7));
        if ($days <= 0) $days = 7;
        try {
            $stmt = db()->prepare("
                UPDATE credit_simulations 
                SET status = 'kedaluwarsa' 
                WHERE status IN ('terkirim', 'dilihat') 
                AND created_at < NOW() - INTERVAL ? DAY
            ");
            $stmt->execute([$days]);
        } catch (Throwable $e) {
            // Silently log or ignore if table not ready
            error_log("expire_old_simulations error: " . $e->getMessage());
        }
    }
}

if (!function_exists('get_active_sales_with_load')) {
    /**
     * Get active sales list with current active thread counts and prior-thread detection for user
     */
    function get_active_sales_with_load($userId = null) {
        $db = db();
        $salesList = $db->query("
            SELECT u.id, u.name, u.email, u.phone 
            FROM users u 
            WHERE u.role = 'sales' AND u.status = 'active'
            ORDER BY u.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        if (empty($salesList)) {
            return [];
        }

        // Count active threads per sales
        $countsStmt = $db->query("
            SELECT sales_id, COUNT(DISTINCT thread_code) as active_count
            FROM credit_simulations
            WHERE sales_id IS NOT NULL AND status IN ('terkirim', 'dilihat')
            GROUP BY sales_id
        ");
        $activeCounts = [];
        while ($row = $countsStmt->fetch(PDO::FETCH_ASSOC)) {
            $activeCounts[$row['sales_id']] = (int)$row['active_count'];
        }

        // Detect prior sales for user
        $priorSalesId = null;
        if ($userId) {
            $priorStmt = $db->prepare("
                SELECT sales_id 
                FROM credit_simulations 
                WHERE user_id = ? AND sales_id IS NOT NULL 
                ORDER BY created_at DESC LIMIT 1
            ");
            $priorStmt->execute([$userId]);
            $priorSalesId = $priorStmt->fetchColumn() ?: null;
        }

        foreach ($salesList as &$s) {
            $s['active_count'] = $activeCounts[$s['id']] ?? 0;
            $s['is_prior'] = ($priorSalesId && (int)$s['id'] === (int)$priorSalesId);
        }
        unset($s);

        return $salesList;
    }
}

if (!function_exists('get_round_robin_sales_id')) {
    /**
     * Pick active sales via least-loaded (round robin among active sales)
     */
    function get_round_robin_sales_id() {
        $salesList = get_active_sales_with_load();
        if (empty($salesList)) {
            return null;
        }
        usort($salesList, function($a, $b) {
            if ($a['active_count'] === $b['active_count']) {
                return $a['id'] <=> $b['id'];
            }
            return $a['active_count'] <=> $b['active_count'];
        });
        return (int)$salesList[0]['id'];
    }
}

if (!function_exists('generate_simulation_thread_code')) {
    /**
     * Generate unique simulation thread code
     */
    function generate_simulation_thread_code() {
        return 'SIM-' . date('Ym') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

}
