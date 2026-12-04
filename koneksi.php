<?php
/**
 * File koneksi database untuk Sistem Informasi Akademik (siakad_uhamka).
 * Menggunakan PDO (PHP Data Objects) yang sudah aktif secara bawaan di XAMPP.
 */

$host     = 'localhost';
$dbname   = 'siakad_uhamka';
$username = 'root';      // Default username MySQL di XAMPP
$password = '';          // Default password MySQL di XAMPP adalah kosong
$charset  = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";

$options = [
    // Tampilkan error database sebagai exception agar mudah dilacak saat belajar
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    // Hasil query dikembalikan sebagai array asosiatif (nama kolom sebagai key)
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    // Gunakan prepared statements asli dari MySQL untuk keamanan lebih baik
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    // Jika koneksi gagal, hentikan halaman dan tampilkan pesan yang jelas
    die(
        'Koneksi ke database <strong>siakad_uhamka</strong> gagal. '
        . 'Pastikan MySQL di XAMPP sudah dijalankan dan file SQL sudah di-import.<br>'
        . 'Detail error: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')
    );
}

/**
 * Fungsi bantuan untuk mengamankan teks sebelum ditampilkan ke HTML (mencegah XSS).
 * Selalu gunakan fungsi ini saat menampilkan data dari database atau input pengguna.
 */
function e($nilai): string
{
    return htmlspecialchars((string) ($nilai ?? ''), ENT_QUOTES, 'UTF-8');
}
