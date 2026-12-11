<?php
define('AUTH_SKIP_SESSION', true);
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/auth.php';

$_SERVER['REQUEST_METHOD'] = 'GET';
$buffer_level = ob_get_level();
$pdo->beginTransaction();
try {
    $pdo->exec("INSERT INTO fakultas (kode_fak, nama_fak) VALUES ('TSTTRK', 'Fakultas uji transkrip')");
    $pdo->exec("INSERT INTO prodi (kode_prodi, nama_prodi, kode_fak) VALUES ('TSTTRK', 'Prodi uji transkrip', 'TSTTRK')");
    $pdo->exec("INSERT INTO mahasiswa (nim, nama_mhs, kode_prodi, angkatan, status_aktif, email) VALUES ('777777777777', 'Mahasiswa uji transkrip', 'TSTTRK', 2026, 'Aktif', 'transkrip-mhs@example.test')");
    $pdo->exec("INSERT INTO mahasiswa (nim, nama_mhs, kode_prodi, angkatan, status_aktif, email) VALUES ('666666666666', 'Mahasiswa lain', 'TSTTRK', 2026, 'Aktif', 'transkrip-lain@example.test')");
    $pdo->exec("INSERT INTO dosen (nidn, nama_dosen, email_dosen, kode_prodi) VALUES ('7777777777', 'Dosen uji transkrip', 'transkrip-dosen@example.test', 'TSTTRK')");
    $pdo->exec("INSERT INTO mata_kuliah (kode_mk, nama_mk, sks, semester, sifat, kode_prodi) VALUES ('TSTLULUS', 'Mata kuliah disetujui', 3, 1, 'Wajib', 'TSTTRK'), ('TSTTUNGGU', 'Mata kuliah menunggu', 2, 1, 'Pilihan', 'TSTTRK')");
    $pdo->exec("INSERT INTO kelas (id_kelas, kode_mk, nidn, periode, label, hari, jam_mulai, jam_selesai, ruang, kuota, sisa_kuota) VALUES (2147482900, 'TSTLULUS', '7777777777', '2026/27', 'A', 'Senin', '08:00', '09:00', 'Uji', 2, 2), (2147482901, 'TSTTUNGGU', '7777777777', '2026/27', 'A', 'Selasa', '08:00', '09:00', 'Uji', 2, 2)");
    $pdo->exec("INSERT INTO krs (nim, id_kelas, tgl_ambil, status_ambil) VALUES ('777777777777', 2147482900, CURRENT_DATE(), 'Disetujui'), ('777777777777', 2147482901, CURRENT_DATE(), 'Diajukan'), ('666666666666', 2147482900, CURRENT_DATE(), 'Disetujui')");
    $pdo->exec("INSERT INTO nilai (nim, id_kelas, nilai_tugas, nilai_uts, nilai_uas) VALUES ('777777777777', 2147482900, 80, 90, 90), ('777777777777', 2147482901, 99, 99, 99), ('666666666666', 2147482900, 50, 50, 50)");
    $pdo->exec("INSERT INTO users (username, password_hash, role, nim) VALUES ('uji-transkrip-mahasiswa', 'x', 'mahasiswa', '777777777777')");
    $_SESSION['user_id'] = (int) $pdo->lastInsertId();
    $_GET['nim'] = '666666666666';

    ob_start();
    require __DIR__ . '/../transkrip.php';
    $html = ob_get_clean();
    if (!str_contains($html, 'Mata kuliah disetujui') || !str_contains($html, '87.00')
        || str_contains($html, 'Mata kuliah menunggu') || str_contains($html, 'Mahasiswa lain')) {
        throw new RuntimeException('Transkrip tidak sesuai dengan nilai KRS yang disetujui.');
    }
} finally {
    while (ob_get_level() > $buffer_level) ob_end_clean();
    $pdo->rollBack();
}
echo "Nilai ke transkrip mahasiswa OK\n";
