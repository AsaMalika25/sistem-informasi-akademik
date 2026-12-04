<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Dashboard';
$halaman_aktif = 'index';

// Daftar tabel resmi dari database siakad_uhamka beserta tujuan halamannya
$ringkasan_tabel = [
    ['tabel' => 'FAKULTAS',   'judul' => 'fakultas',    'url' => 'fakultas.php'],
    ['tabel' => 'KELAS',      'judul' => 'kelas',       'url' => 'kelas.php'],
    ['tabel' => 'KRS',        'judul' => 'krs',         'url' => 'krs.php'],
    ['tabel' => 'MAHASISWA',  'judul' => 'mahasiswa',   'url' => 'mahasiswa.php'],
    ['tabel' => 'MATAKULIAH', 'judul' => 'matakuliah', 'url' => 'matakuliah.php'],
    ['tabel' => 'NILAI',      'judul' => 'nilai',       'url' => 'nilai.php'],
    ['tabel' => 'PRODI',      'judul' => 'prodi',       'url' => 'prodi.php'],
    ['tabel' => 'DOSEN',      'judul' => 'dosen',       'url' => 'dosen.php'],
];

// Hitung jumlah baris di masing-masing tabel
foreach ($ringkasan_tabel as &$item) {
    $stmt = $pdo->query("SELECT COUNT(*) FROM {$item['tabel']}");
    $item['jumlah'] = (int) $stmt->fetchColumn();
}
unset($item);

require_once __DIR__ . '/includes/header.php';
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
