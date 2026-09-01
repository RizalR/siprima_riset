<?php
require_once '../../public/error_handler.php';
require_once __DIR__ . '/../config/service_hours.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$serviceHours = service_hours_status();
if (!$serviceHours['is_open']) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    $error = (($serviceHours['closed_reason'] ?? null) === 'holiday') ? 'service_closed_holiday' : 'service_hour_ended';
    header('Location: ../login.php?error=' . $error);
    exit;
}

$allowedRoles = ['user', 'petugas_desa'];
if (empty($_SESSION['id_user']) || !in_array($_SESSION['role'] ?? '', $allowedRoles, true)) {
    header('Location: ../login.php?error=session_expired');
    exit;
}

service_hours_register_auto_logout_reload();

