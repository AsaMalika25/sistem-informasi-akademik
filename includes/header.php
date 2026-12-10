<?php
$judul_halaman = $judul_halaman ?? 'SIAKAD UHAMKA';
$halaman_aktif = $halaman_aktif ?? '';
$current_user = $current_user ?? require_login($pdo);

$kelompok_menu = [
    'Utama' => [
        'index' => ['label' => 'Dashboard', 'url' => 'index.php'],
    ],
    'Data Akademik' => [
        'fakultas'   => ['label' => 'Fakultas',     'url' => 'fakultas.php'],
        'prodi'      => ['label' => 'Program Studi','url' => 'prodi.php'],
        'matakuliah' => ['label' => 'Mata Kuliah',  'url' => 'matakuliah.php'],
        'kelas'      => ['label' => 'Kelas',        'url' => 'kelas.php'],
    ],
    'Civitas' => [
        'mahasiswa' => ['label' => 'Mahasiswa', 'url' => 'mahasiswa.php'],
        'dosen'     => ['label' => 'Dosen',     'url' => 'dosen.php'],
    ],
    'Perkuliahan' => [
        'krs'       => ['label' => 'KRS',             'url' => 'krs.php'],
        'nilai'     => ['label' => 'Nilai',           'url' => 'nilai.php'],
        'transkrip' => ['label' => 'Transkrip Nilai', 'url' => 'transkrip.php'],
    ],
];

foreach ($kelompok_menu as $nama_kelompok => $daftar_menu) {
    $kelompok_menu[$nama_kelompok] = array_filter(
        $daftar_menu,
        fn (array $menu, string $kode): bool => role_can_access($current_user['role'], $kode),
        ARRAY_FILTER_USE_BOTH
    );
    if ($kelompok_menu[$nama_kelompok] === []) {
        unset($kelompok_menu[$nama_kelompok]);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul_halaman) ?> | SIAKAD UHAMKA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=JetBrains+Mono:wght@500&amp;family=Plus+Jakarta+Sans:wght@500;600;700&amp;display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="role-<?= e($current_user['role']) ?> page-<?= e($halaman_aktif) ?>">
    <a class="skip-link" href="#konten-utama">Lewati ke konten utama</a>
    <div class="app-shell">
        <div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>

        <aside class="sidebar" id="app-sidebar" aria-label="Navigasi SIAKAD">
            <div>
                <a href="<?= e(role_home($current_user['role'])) ?>" class="brand">
                    <span class="brand-name">SIAKAD</span>
                    <span class="brand-subtitle">Universitas Muhammadiyah Prof. Dr. Hamka</span>
                </a>

                <nav class="nav" aria-label="Menu utama">
                    <?php foreach ($kelompok_menu as $nama_kelompok => $daftar_menu) : ?>
                        <div class="nav-group">
                            <p class="nav-group-label"><?= e($nama_kelompok) ?></p>
                            <?php foreach ($daftar_menu as $kode => $menu) : ?>
                                <a href="<?= e($menu['url']) ?>"
                                   <?= $halaman_aktif === $kode ? 'class="active" aria-current="page"' : '' ?>>
                                    <span><?= e($menu['label']) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </nav>
            </div>

            <div class="sidebar-footer">
                <span><?= e(role_label($current_user['role'])) ?></span>
                <strong><?= e($current_user['username']) ?></strong>
            </div>
        </aside>

        <div class="app-main">
            <header class="topbar">
                <button class="menu-toggle" id="menu-toggle" type="button"
                        aria-controls="app-sidebar" aria-expanded="false">
                    <span aria-hidden="true">&#9776;</span>
                    <span>Menu</span>
                </button>
                <div class="page-context">
                    <span>Portal Akademik</span>
                    <strong><?= e($judul_halaman) ?></strong>
                </div>
                <form class="logout-form" method="POST" action="logout.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <button class="btn btn-reset" type="submit">Keluar</button>
                </form>
            </header>

            <main class="container" id="konten-utama">
