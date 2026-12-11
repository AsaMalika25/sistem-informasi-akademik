<?php
require_once __DIR__ . '/../config/koneksi.php';
require_once __DIR__ . '/../includes/krs_rules.php';

$pdo->beginTransaction();
try {
    $pdo->exec("INSERT INTO fakultas (kode_fak, nama_fak) VALUES ('TSTKRS', 'Uji KRS sementara')");
    $pdo->exec("INSERT INTO prodi (kode_prodi, nama_prodi, kode_fak) VALUES ('TSTKRS', 'Program uji KRS sementara', 'TSTKRS')");
    $pdo->exec("INSERT INTO dosen (nidn, nama_dosen, email_dosen, kode_prodi) VALUES ('9999999999', 'Dosen uji', 'uji-krs@example.test', 'TSTKRS')");
    $pdo->exec("INSERT INTO mata_kuliah (kode_mk, nama_mk, sks, semester, sifat, kode_prodi) VALUES ('TSTKRS1', 'Mata kuliah uji', 3, 1, 'Wajib', 'TSTKRS')");
    $pdo->exec("INSERT INTO mahasiswa (nim, nama_mhs, kode_prodi, angkatan, status_aktif, email) VALUES ('999999999999', 'Mahasiswa uji', 'TSTKRS', 2024, 'Aktif', 'mhs-krs@example.test'), ('999999999998', 'Mahasiswa uji kedua', 'TSTKRS', 2024, 'Aktif', 'mhs-krs-kedua@example.test')");
    $pdo->exec("INSERT INTO kelas (id_kelas, kode_mk, nidn, periode, label, hari, jam_mulai, jam_selesai, ruang, kuota, sisa_kuota) VALUES (2147483000, 'TSTKRS1', '9999999999', '2026/27', 'A', 'Senin', '08:00', '09:00', 'Uji', 1, 1)");

    $pdo->exec("INSERT INTO krs (nim, id_kelas, tgl_ambil, status_ambil) VALUES ('999999999999', 2147483000, CURRENT_DATE(), 'Diajukan')");
    if ((int) $pdo->query('SELECT sisa_kuota FROM kelas WHERE id_kelas = 2147483000')->fetchColumn() !== 1) {
        throw new RuntimeException('Pengajuan belum disetujui seharusnya tidak mengubah kuota tersimpan.');
    }
    $stmt = $pdo->query("SELECT COUNT(*) FROM krs WHERE id_kelas = 2147483000 AND status_ambil <> 'Batal'");
    if ((int) $stmt->fetchColumn() !== 1) {
        throw new RuntimeException('Kursi yang diajukan tidak terhitung.');
    }
    if (krs_package_label($pdo, '999999999999') !== 'A') {
        throw new RuntimeException('Label paket tidak terbaca dari KRS.');
    }
    $pdo->exec("UPDATE krs SET status_ambil = 'Disetujui' WHERE nim = '999999999999' AND id_kelas = 2147483000");
    if ((int) $pdo->query('SELECT sisa_kuota FROM kelas WHERE id_kelas = 2147483000')->fetchColumn() !== 0) {
        throw new RuntimeException('Persetujuan tidak mengurangi kuota.');
    }
    try {
        $pdo->exec("INSERT INTO krs (nim, id_kelas, tgl_ambil, status_ambil) VALUES ('999999999998', 2147483000, CURRENT_DATE(), 'Disetujui')");
        throw new RuntimeException('Kelas melewati kuota satu kursi.');
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) !== 1644) throw $error;
    }
    $pdo->exec("UPDATE krs SET status_ambil = 'Batal' WHERE nim = '999999999999' AND id_kelas = 2147483000");
    if (krs_package_label($pdo, '999999999999') !== null) {
        throw new RuntimeException('Paket batal masih mengunci label.');
    }
    if ((int) $pdo->query('SELECT sisa_kuota FROM kelas WHERE id_kelas = 2147483000')->fetchColumn() !== 1) {
        throw new RuntimeException('Kuota tidak kembali setelah pengajuan dibatalkan.');
    }
    echo "Kuota KRS OK\n";
} finally {
    $pdo->rollBack();
}
