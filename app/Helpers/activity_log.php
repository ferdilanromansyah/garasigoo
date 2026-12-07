<?php

if (!function_exists('log_activity')) {
    function log_activity($userId, $action, $tableName = null, $recordId = null, $description = null) {
        try {
            $pdo = db();
            $stmt = $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, table_name, record_id, description, ip_address, user_agent, created_at) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
            );
            $stmt->execute([
                $userId,
                $action,
                $tableName,
                $recordId,
                $description,
                $_SERVER['REMOTE_ADDR'] ?? null,
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)
            ]);
        } catch (\Exception $e) {
            // Silently fail - logging should not break the app
            if (env('APP_ENV') === 'development') {
                error_log('Activity log error: ' . $e->getMessage());
            }
        }
    }
}
