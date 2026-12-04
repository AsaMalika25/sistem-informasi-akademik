<?php
/** Catat detail ke log server dan tampilkan petunjuk tanpa membocorkan kredensial. */
set_exception_handler(function (Throwable $error): void {
    http_response_code(500);
    error_log('[SIAKAD] ' . $error->getMessage());

    $pesan = 'Terjadi kesalahan aplikasi. Periksa log error PHP pada hosting.';
    if ($error instanceof PDOException) {
        $kode = (int) ($error->errorInfo[1] ?? 0);
        if ($kode === 1146) {
            $pesan = 'Tabel database belum ditemukan. Pastikan delapan tabel sudah diimpor '
                . 'dan penulisan huruf besar/kecil nama tabel sesuai file SQL.';
        } elseif ($kode === 1044 || $kode === 1045 || $kode === 1049) {
            $pesan = 'Akses database gagal. Periksa nama database dan akun pada config/koneksi.php.';
        } else {
            $pesan = 'Query database gagal. Periksa kelengkapan struktur database dan log error PHP pada hosting.';
        }
    }

    echo '<!doctype html><html lang="id"><meta charset="utf-8">'
        . '<title>SIAKAD - Kesalahan aplikasi</title><h1>Halaman belum dapat ditampilkan</h1><p>'
        . htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') . '</p></html>';
    exit;
});
