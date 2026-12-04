<?php
require_once 'config/koneksi.php';

$judul_halaman = 'Dashboard';
$halaman_aktif = 'index';

// Daftar tabel resmi dari database siakad_uhamka beserta tujuan halamannya
$ringkasan_tabel = [
    ['tabel' => 'FAKULTAS',   'judul' => 'Fakultas',    'url' => 'fakultas.php'],
    ['tabel' => 'PRODI',      'judul' => 'Program Studi', 'url' => 'prodi.php'],
    ['tabel' => 'MAHASISWA',  'judul' => 'Mahasiswa',   'url' => 'mahasiswa.php'],
    ['tabel' => 'DOSEN',      'judul' => 'Dosen',       'url' => 'dosen.php'],
    ['tabel' => 'MATAKULIAH', 'judul' => 'Mata Kuliah', 'url' => 'matakuliah.php'],
    ['tabel' => 'KELAS',      'judul' => 'Kelas',       'url' => 'kelas.php'],
    ['tabel' => 'KRS',        'judul' => 'KRS',         'url' => 'krs.php'],
    ['tabel' => 'NILAI',      'judul' => 'Nilai',       'url' => 'nilai.php'],
];

// Hitung jumlah baris di masing-masing tabel
foreach ($ringkasan_tabel as &$item) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM {$item['tabel']}");
    $item['jumlah'] = (int) $stmt->fetchColumn();
}
unset($item);

require_once 'includes/header.php';
?>

<div class="card">
    <h1>Dashboard Sistem Informasi Akademik</h1>
    <p class="subtitle">
        Ringkasan jumlah data pada database <strong>siakad_uhamka</strong>.
        Klik salah satu kartu di bawah untuk melihat daftar datanya.
    </p>

    <div class="grid-stats">
        <?php foreach ($ringkasan_tabel as $item) : ?>
            <a href="<?= e($item['url']) ?>" class="stat-card">
                <div class="stat-label"><?= e($item['judul']) ?> (<?= e($item['tabel']) ?>)</div>
                <div class="stat-number"><?= e($item['jumlah']) ?></div>
                <div class="stat-link">Lihat data &rarr;</div>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
