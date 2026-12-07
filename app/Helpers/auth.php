<?php

if (!function_exists('is_logged_in')) {
    function is_logged_in() {
        return isset($_SESSION['user_id']);
    }
}

if (!function_exists('current_user')) {
    function current_user() {
        return $_SESSION['user'] ?? null;
    }
}

if (!function_exists('require_login')) {
    function require_login() {
        if (!is_logged_in()) {
            redirect('/login.php');
        }
    }
}

if (!function_exists('is_role')) {
    function is_role($role) {
        $user = current_user();
        return $user && isset($user['role']) && $user['role'] === $role;
    }
}

if (!function_exists('require_role')) {
    function require_role($role) {
        require_login();
        if (!is_role($role)) {
            http_response_code(403);
            die('403 Forbidden');
        }
    }
}

if (!function_exists('require_any_role')) {
    function require_any_role($roles) {
        require_login();
        $user = current_user();
        if (!$user || !isset($user['role']) || !in_array($user['role'], $roles)) {
            http_response_code(403);
            die('403 Forbidden');
        }
    }
}

if (!function_exists('login_user')) {
    function login_user($user) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user'] = $user;
    }
}

if (!function_exists('logout_user')) {
    function logout_user() {
        $_SESSION = [];
        session_destroy();
    }
}
