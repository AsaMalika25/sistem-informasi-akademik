<?php
define('AUTH_SKIP_SESSION', true);
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/krs_rules.php';

$role = $argv[1] ?? '';
if (!in_array($role, ['admin', 'mahasiswa'], true)) {
    throw new InvalidArgumentException('Jalankan dengan argumen admin atau mahasiswa.');
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$buffer_level = ob_get_level();
$pdo->beginTransaction();
try {
    if ($role === 'mahasiswa') {
        $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
        $academic_year = (int) $today->format('Y') - ((int) $today->format('n') < 7 ? 1 : 0);
        $angkatan = $academic_year - 2;
        $term = krs_current_term($angkatan, $today);
        $pdo->exec("INSERT INTO fakultas (kode_fak, nama_fak) VALUES ('TSTKRS', 'Uji KRS sementara')");
        $pdo->exec("INSERT INTO prodi (kode_prodi, nama_prodi, kode_fak) VALUES ('TSTKRS', 'Program uji KRS sementara', 'TSTKRS')");
        $stmt = $pdo->prepare("INSERT INTO mahasiswa (nim, nama_mhs, kode_prodi, angkatan, status_aktif, email) VALUES ('999999999999', 'Mahasiswa uji', 'TSTKRS', ?, 'Aktif', 'mhs-krs@example.test')");
        $stmt->execute([$angkatan]);
        $pdo->exec("INSERT INTO dosen (nidn, nama_dosen, email_dosen, kode_prodi) VALUES ('9999999999', 'Dosen uji', 'uji-krs@example.test', 'TSTKRS')");
        $stmt = $pdo->prepare("INSERT INTO mata_kuliah (kode_mk, nama_mk, sks, semester, sifat, kode_prodi) VALUES ('TSTKRS5', 'Mata kuliah uji', 3, ?, 'Wajib', 'TSTKRS')");
        $stmt->execute([$term['semester']]);
        $pdo->exec("INSERT INTO mata_kuliah (kode_mk, nama_mk, sks, semester, sifat, kode_prodi) VALUES ('TSTPIL5', 'Pilihan uji', 2, {$term['semester']}, 'Pilihan', 'TSTKRS')");
        $stmt = $pdo->prepare("INSERT INTO kelas (id_kelas, kode_mk, nidn, periode, label, hari, jam_mulai, jam_selesai, ruang, kuota, sisa_kuota) VALUES (2147483000, 'TSTKRS5', '9999999999', ?, 'A', 'Senin', '08:00', '09:00', 'Uji', 1, 1), (2147483002, 'TSTPIL5', '9999999999', ?, 'B', 'Selasa', '10:00', '11:00', 'Uji', 1, 1)");
        $stmt->execute([$term['periode'], $term['periode']]);
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role, nim) VALUES (?, 'x', 'mahasiswa', ?)");
        $stmt->execute(['uji-krs-mahasiswa', '999999999999']);
        $test_user_id = (int) $pdo->lastInsertId();
        if (krs_missing_required($pdo, '999999999999', 'TSTKRS', $term['semester'], $term['periode']) !== 1) {
            throw new RuntimeException('Mata kuliah Wajib yang belum ditetapkan tidak terdeteksi.');
        }
    } else {
        $pdo->exec("INSERT INTO fakultas (kode_fak, nama_fak) VALUES ('TSTADM', 'Uji admin KRS sementara')");
        $pdo->exec("INSERT INTO prodi (kode_prodi, nama_prodi, kode_fak) VALUES ('TSTADM', 'Program uji admin KRS', 'TSTADM')");
        $pdo->exec("INSERT INTO dosen (nidn, nama_dosen, email_dosen, kode_prodi) VALUES ('8888888888', 'Dosen uji admin', 'uji-admin-krs@example.test', 'TSTADM')");
        $pdo->exec("INSERT INTO mata_kuliah (kode_mk, nama_mk, sks, semester, sifat, kode_prodi) VALUES ('TSTADM4', 'Mata kuliah uji admin', 3, 4, 'Wajib', 'TSTADM')");
        $pdo->exec("INSERT INTO mahasiswa (nim, nama_mhs, kode_prodi, angkatan, status_aktif, email) VALUES ('888888888888', 'Mahasiswa uji admin', 'TSTADM', 2025, 'Aktif', 'mhs-admin-krs@example.test')");
        $pdo->exec("INSERT INTO kelas (id_kelas, kode_mk, nidn, periode, label, hari, jam_mulai, jam_selesai, ruang, kuota, sisa_kuota) VALUES (2147483001, 'TSTADM4', '8888888888', '2025/26', 'A', 'Senin', '08:00', '09:00', 'Uji', 1, 0)");
        $pdo->exec("INSERT INTO krs (nim, id_kelas, tgl_ambil, status_ambil) VALUES ('888888888888', 2147483001, CURRENT_DATE(), 'Diajukan')");
        $pdo->exec("INSERT INTO users (username, password_hash, role) VALUES ('uji-krs-admin', 'x', 'admin')");
        $test_user_id = (int) $pdo->lastInsertId();
    }
    $_SESSION['user_id'] = $test_user_id;

    ob_start();
    require __DIR__ . '/../krs.php';
    $html = ob_get_clean();
    $required = $role === 'admin'
        ? ['Tetapkan mata kuliah Wajib', 'Total SKS per mahasiswa dan semester', 'Setujui', 'Tolak', 'Daftar pengambilan KRS']
        : ['Pilih mata kuliah Pilihan', 'Ajukan pilihan', 'Admin belum menetapkan 1 mata kuliah Wajib', 'KRS yang disetujui', 'SKS disetujui'];
    foreach ($required as $label) {
        if (!str_contains($html, $label)) {
            throw new RuntimeException('Halaman ' . $role . ' tidak menampilkan: ' . $label);
        }
    }
    if ($role === 'mahasiswa') {
        $pdo->exec("INSERT INTO krs (nim, id_kelas, tgl_ambil, status_ambil) VALUES ('999999999999', 2147483000, CURRENT_DATE(), 'Disetujui')");
        if (krs_missing_required($pdo, '999999999999', 'TSTKRS', $term['semester'], $term['periode']) !== 0) {
            throw new RuntimeException('Mata kuliah Wajib yang sudah ditetapkan masih dianggap kurang.');
        }
    }
} finally {
    while (ob_get_level() > $buffer_level) ob_end_clean();
    $pdo->rollBack();
}
echo 'Halaman KRS ' . $role . " OK\n";
