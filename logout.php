<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';

require_login($pdo);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !verify_session_csrf()) {
    http_response_code(405);
    exit('Permintaan logout tidak valid.');
}

logout_user();
header('Location: login.php');
exit;
