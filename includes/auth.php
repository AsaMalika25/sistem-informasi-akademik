<?php

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $remember = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
        && isset($_POST['remember']);
    $lifetime = $remember ? 60 * 60 * 24 * 30 : 0;

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!defined('AUTH_SKIP_SESSION')) {
    auth_start_session();
}

function role_home(string $role): string
{
    return match ($role) {
        'admin' => 'index.php',
        'dosen' => 'nilai.php',
        'mahasiswa' => 'krs.php',
        default => 'login.php',
    };
}

function role_label(string $role): string
{
    return match ($role) {
        'admin' => 'Superadmin',
        'dosen' => 'Dosen',
        'mahasiswa' => 'Mahasiswa',
        default => 'Pengguna',
    };
}

function role_can_access(string $role, string $page): bool
{
    $pages = [
        'admin' => ['index', 'fakultas', 'prodi', 'matakuliah', 'kelas', 'mahasiswa', 'dosen', 'krs', 'nilai', 'transkrip'],
        'dosen' => ['fakultas', 'prodi', 'matakuliah', 'kelas', 'mahasiswa', 'dosen', 'krs', 'nilai', 'transkrip'],
        'mahasiswa' => ['krs', 'transkrip'],
    ];

    return in_array($page, $pages[$role] ?? [], true);
}

function role_can_manage(string $role, string $resource): bool
{
    if ($role === 'admin') {
        return in_array($resource, ['fakultas', 'prodi', 'matakuliah', 'kelas', 'mahasiswa', 'dosen'], true);
    }

    return $role === 'dosen' && $resource === 'nilai';
}

function current_user(PDO $pdo): ?array
{
    static $loaded = false;
    static $user = null;

    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id_user, username, role, nim, nidn
         FROM users
         WHERE id_user = ? AND is_active = 1'
    );
    $stmt->execute([$id]);
    $user = $stmt->fetch() ?: null;

    if ($user === null) {
        unset($_SESSION['user_id']);
    }

    return $user;
}

function attempt_login(PDO $pdo, string $username, string $password, string $role): bool
{
    if (!in_array($role, ['admin', 'dosen', 'mahasiswa'], true)) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT id_user, password_hash
         FROM users
         WHERE username = ? AND role = ? AND is_active = 1
         LIMIT 1'
    );
    $stmt->execute([$username, $role]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id_user'];
    return true;
}

function require_login(PDO $pdo): array
{
    $user = current_user($pdo);
    if ($user !== null) {
        return $user;
    }

    header('Location: login.php');
    exit;
}

function require_page_access(PDO $pdo, string $page): array
{
    $user = require_login($pdo);
    if (role_can_access($user['role'], $page)) {
        return $user;
    }

    http_response_code(403);
    $home = role_home($user['role']);
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>Akses ditolak</title>';
    echo '<body><h1>Akses ditolak</h1><p>Akun Anda tidak memiliki izin membuka halaman ini.</p>';
    echo '<p><a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '">Kembali</a></p></body></html>';
    exit;
}

function require_manage(array $user, string $resource): void
{
    if (role_can_manage($user['role'], $resource)) {
        return;
    }

    http_response_code(403);
    exit('Akses ditolak. Akun Anda tidak memiliki izin mengubah data ini.');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_session_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
    }
    session_destroy();
}
