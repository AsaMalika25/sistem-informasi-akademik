<?php
/**
 * File koneksi database untuk Sistem Informasi Akademik (siakad_uhamka).
 * Menggunakan PDO (PHP Data Objects) untuk database hosting.
 */

$host     = 'localhost';
$dbname   = 'bd3f_kelompok1_praktikum_siakademik';
$username = 'root';
$password = '';
$charset  = 'utf8mb4';

require_once __DIR__ . '/../includes/error_handler.php';

$dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";

$options = [
    // Tangani kegagalan query sebagai exception.
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    // Hasil query dikembalikan sebagai array asosiatif (nama kolom sebagai key)
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    // Gunakan prepared statements asli dari MySQL untuk keamanan lebih baik
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    http_response_code(500);
    error_log('[SIAKAD koneksi] ' . $e->getMessage());
    exit('Koneksi database gagal. Periksa host, nama database lengkap, username, '
        . 'dan password pada config/koneksi.php sesuai koneksi xammpp/local anda.');
}

/**
 * Fungsi bantuan untuk mengamankan teks sebelum ditampilkan ke HTML (mencegah XSS).
 * Selalu gunakan fungsi ini saat menampilkan data dari database atau input pengguna.
 */
function e($nilai): string
{
    return htmlspecialchars((string) ($nilai ?? ''), ENT_QUOTES, 'UTF-8');
}
