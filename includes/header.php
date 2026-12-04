<?php
// Nilai default jika halaman pemanggil belum mengisi judul atau menu aktif
$judul_halaman = $judul_halaman ?? 'SIAKAD UHAMKA';
$halaman_aktif = $halaman_aktif ?? '';

$daftar_menu = [
    'index'      => ['label' => 'Dashboard',   'url' => 'index.php'],
    'fakultas'   => ['label' => 'Fakultas',    'url' => 'fakultas.php'],
    'prodi'      => ['label' => 'Prodi',       'url' => 'prodi.php'],
    'mahasiswa'  => ['label' => 'Mahasiswa',   'url' => 'mahasiswa.php'],
    'dosen'      => ['label' => 'Dosen',       'url' => 'dosen.php'],
    'matakuliah' => ['label' => 'Mata Kuliah', 'url' => 'matakuliah.php'],
    'kelas'      => ['label' => 'Kelas',       'url' => 'kelas.php'],
    'krs'        => ['label' => 'KRS',         'url' => 'krs.php'],
    'nilai'      => ['label' => 'Nilai',       'url' => 'nilai.php'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul_halaman) ?> - SIAKAD</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a href="../index.php" class="brand">SIAKAD (siakad_uhamka)</a>
            <nav class="nav">
                <?php foreach ($daftar_menu as $kode => $menu) : ?>
                    <a href="<?= e($menu['url']) ?>"
                       class="<?= $halaman_aktif === $kode ? 'active' : '' ?>">
                        <?= e($menu['label']) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>
    </header>
    <main class="container">
