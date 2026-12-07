<?php
require_once __DIR__ . '/bootstrap.php';

if (is_logged_in()) {
    $user = current_user();
    log_activity($user['id'], 'logout', 'users', $user['id'], 'User logged out');
}

logout_user();

redirect(base_url('/'));
