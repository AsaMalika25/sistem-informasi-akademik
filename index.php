<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'index');

$judul_halaman = 'Dashboard';
$halaman_aktif = 'index';

// Ringkasan utama dashboard beserta tujuan halamannya
$ringkasan_tabel = [
    ['judul' => 'Fakultas',               'url' => 'fakultas.php', 'sql' => 'SELECT COUNT(*) FROM fakultas'],
    ['judul' => 'Kelas',                  'url' => 'kelas.php', 'sql' => 'SELECT COUNT(*) FROM kelas'],
    ['judul' => 'Total mahasiswa',        'url' => 'mahasiswa.php', 'sql' => 'SELECT COUNT(*) FROM mahasiswa'],
    ['judul' => 'Total mahasiswa aktif',  'url' => 'mahasiswa.php', 'sql' => "SELECT COUNT(DISTINCT m.nim) FROM users u JOIN mahasiswa m ON m.nim = u.username WHERE u.role = 'mahasiswa'"],
    ['judul' => 'Total dosen',            'url' => 'dosen.php', 'sql' => 'SELECT COUNT(*) FROM dosen'],
    ['judul' => 'Prodi',                  'url' => 'prodi.php',  'sql' => 'SELECT COUNT(*) FROM prodi'],
];

// Hitung nilai setiap kartu ringkasan
foreach ($ringkasan_tabel as &$item) {
    $stmt = $pdo->query($item['sql']);
    $item['jumlah'] = (int) $stmt->fetchColumn();
}
unset($item);

$mahasiswa_per_fakultas = $pdo->query(
    "SELECT f.kode_fak, f.nama_fak, COUNT(m.nim) AS jumlah
     FROM fakultas f
     LEFT JOIN prodi p ON p.kode_fak = f.kode_fak
     LEFT JOIN mahasiswa m ON m.kode_prodi = p.kode_prodi
     GROUP BY f.kode_fak, f.nama_fak
     ORDER BY jumlah DESC, f.nama_fak ASC"
)->fetchAll() ?: [
    ['kode_fak' => 'Data kosong', 'nama_fak' => 'Belum ada fakultas', 'jumlah' => 0],
];

$dosen_per_fakultas = $pdo->query(
    "SELECT f.kode_fak, f.nama_fak, COUNT(d.nidn) AS jumlah
     FROM fakultas f
     LEFT JOIN prodi p ON p.kode_fak = f.kode_fak
     LEFT JOIN dosen d ON d.kode_prodi = p.kode_prodi
     GROUP BY f.kode_fak, f.nama_fak
     ORDER BY jumlah DESC, f.nama_fak ASC"
)->fetchAll() ?: [
    ['kode_fak' => 'Data kosong', 'nama_fak' => 'Belum ada fakultas', 'jumlah' => 0],
];

$json_flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$nilai_mahasiswa = array_map('intval', array_column($mahasiswa_per_fakultas, 'jumlah'));
$chart_mahasiswa_dummy = $mahasiswa_per_fakultas[0]['kode_fak'] === 'Data kosong';
$chart_mahasiswa = $chart_mahasiswa_dummy
    ? ['labels' => ['Fakultas A', 'Fakultas B', 'Fakultas C'], 'names' => ['Fakultas A', 'Fakultas B', 'Fakultas C'], 'values' => [4, 3, 2]]
    : [
        'labels' => array_column($mahasiswa_per_fakultas, 'kode_fak'),
        'names' => array_column($mahasiswa_per_fakultas, 'nama_fak'),
        'values' => $nilai_mahasiswa,
    ];

$nilai_dosen = array_map('intval', array_column($dosen_per_fakultas, 'jumlah'));
$chart_dosen_dummy = $dosen_per_fakultas[0]['kode_fak'] === 'Data kosong';
$chart_dosen = $chart_dosen_dummy
    ? ['labels' => ['Fakultas A', 'Fakultas B', 'Fakultas C'], 'names' => ['Fakultas A', 'Fakultas B', 'Fakultas C'], 'values' => [3, 2, 1]]
    : [
        'labels' => array_column($dosen_per_fakultas, 'kode_fak'),
        'names' => array_column($dosen_per_fakultas, 'nama_fak'),
        'values' => $nilai_dosen,
    ];

$per_halaman = 5;
$total_dosen_mengajar = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM kelas k
     JOIN dosen d ON d.nidn = k.nidn
     JOIN prodi p ON p.kode_prodi = d.kode_prodi
     JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk"
)->fetchColumn();
$total_halaman = max(1, (int) ceil($total_dosen_mengajar / $per_halaman));
$halaman = filter_var(
    $_GET['halaman'] ?? 1,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
) ?: 1;
$halaman = min($halaman, $total_halaman);
$offset = ($halaman - 1) * $per_halaman;

$stmt = $pdo->prepare(
    "SELECT d.nidn, d.nama_dosen, p.nama_prodi, mk.nama_mk,
            k.id_kelas, k.label
     FROM kelas k
     JOIN dosen d ON d.nidn = k.nidn
     JOIN prodi p ON p.kode_prodi = d.kode_prodi
     JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
     ORDER BY d.nama_dosen ASC, k.id_kelas ASC
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue(':limit', $per_halaman, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$daftar_dosen_mengajar = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="dashboard-page">
    <header class="dashboard-intro">
        <h1>Dashboard Sistem Informasi Akademik</h1>
        <p class="subtitle">
            Ringkasan jumlah data pada database <strong>siakad_uhamka</strong>.
            Klik salah satu kartu di bawah untuk melihat daftar datanya.
        </p>
    </header>

    <div class="grid-stats">
        <?php foreach ($ringkasan_tabel as $item) : ?>
            <a href="<?= e($item['url']) ?>" class="stat-card">
                <div class="stat-label"><?= e($item['judul']) ?></div>
                <div class="stat-number"><?= e($item['jumlah']) ?></div>
                <div class="stat-link">Buka data</div>
            </a>
        <?php endforeach; ?>
    </div>

    <section class="card dashboard-section" aria-labelledby="mahasiswa-fakultas-title" style="margin-top:10px;">
        <header class="section-heading">
            <h2 id="mahasiswa-fakultas-title">Mahasiswa terdaftar per fakultas</h2>
            <p>Perbandingan seluruh mahasiswa berdasarkan fakultas program studinya.</p>
            <?php if ($chart_mahasiswa_dummy) : ?>
                <p class="chart-sample-note">Data contoh ditampilkan karena data aktual masih kosong.</p>
            <?php endif; ?>
        </header>
        <div class="chart-shell">
            <canvas id="mahasiswa-fakultas-chart" role="img" aria-label="Chart batang jumlah mahasiswa yang terdaftar di setiap fakultas.">
                Chart jumlah mahasiswa per fakultas.
            </canvas>
        </div>
        <p class="chart-error" data-chart-error hidden>Chart tidak dapat dimuat. Periksa koneksi internet, lalu muat ulang halaman.</p>
    </section>

    <section class="card dashboard-section" aria-labelledby="dosen-fakultas-title" style="margin-top:10px;">
        <header class="section-heading">
            <h2 id="dosen-fakultas-title">Dosen terdaftar per fakultas</h2>
            <p>Perbandingan seluruh dosen berdasarkan fakultas program studinya.</p>
            <?php if ($chart_dosen_dummy) : ?>
                <p class="chart-sample-note">Data contoh ditampilkan karena data aktual masih kosong.</p>
            <?php endif; ?>
        </header>
        <div class="chart-shell">
            <canvas id="dosen-fakultas-chart" role="img" aria-label="Chart batang jumlah dosen yang terdaftar di setiap fakultas.">
                Chart jumlah dosen per fakultas.
            </canvas>
        </div>
        <p class="chart-error" data-chart-error hidden>Chart tidak dapat dimuat. Periksa koneksi internet, lalu muat ulang halaman.</p>
    </section>

    <section class="card dashboard-section" aria-labelledby="dosen-mengajar-title" style="margin-top: 10px;">
        <header class="section-heading">
            <h2 id="dosen-mengajar-title">Daftar dosen yang mengajar</h2>
            <p>Daftar dosen beserta program studi, mata kuliah, dan kelas yang diampu.</p>
        </header>

        <div class="table-wrap">
            <table aria-label="Daftar dosen yang mengajar">
                <thead>
                    <tr>
                        <th>NIDN</th>
                        <th>Nama dosen</th>
                        <th>Program studi</th>
                        <th>Mata kuliah</th>
                        <th>Kelas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($daftar_dosen_mengajar)) : ?>
                        <tr>
                            <td colspan="5" class="empty-state">
                                Belum ada dosen yang terhubung ke kelas. Tambahkan data melalui halaman <a href="kelas.php">Kelas</a>.
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ($daftar_dosen_mengajar as $row) : ?>
                            <tr>
                                <td><strong><?= e($row['nidn']) ?></strong></td>
                                <td><?= e($row['nama_dosen']) ?></td>
                                <td><?= e($row['nama_prodi']) ?></td>
                                <td><?= e($row['nama_mk']) ?></td>
                                <td><?= e($row['label']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_dosen_mengajar > 0) : ?>
            <nav class="pagination" aria-label="Pagination daftar dosen">
                <?php if ($halaman > 1) : ?>
                    <a class="pagination-link" href="?halaman=<?= $halaman - 1 ?>#dosen-mengajar-title">Sebelumnya</a>
                <?php else : ?>
                    <span class="pagination-link is-disabled" aria-disabled="true">Sebelumnya</span>
                <?php endif; ?>

                <span class="pagination-status">Halaman <?= $halaman ?> dari <?= $total_halaman ?></span>

                <?php if ($halaman < $total_halaman) : ?>
                    <a class="pagination-link" href="?halaman=<?= $halaman + 1 ?>#dosen-mengajar-title">Berikutnya</a>
                <?php else : ?>
                    <span class="pagination-link is-disabled" aria-disabled="true">Berikutnya</span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
<script>
    (() => {
        if (typeof Chart === 'undefined') {
            document.querySelectorAll('[data-chart-error]').forEach((element) => {
                element.hidden = false;
            });
            return;
        }

        const styles = getComputedStyle(document.documentElement);
        const textColor = styles.getPropertyValue('--text').trim();
        const mutedColor = styles.getPropertyValue('--text-muted').trim();
        const gridColor = styles.getPropertyValue('--outline-soft').trim();

        const renderBarChart = (id, data, label, color) => {
            new Chart(document.getElementById(id), {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [{
                        label,
                        data: data.values,
                        backgroundColor: color,
                        borderRadius: 4,
                        borderSkipped: false,
                        maxBarThickness: 42,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                title: (items) => data.names[items[0].dataIndex],
                            },
                        },
                    },
                    scales: {
                        x: {
                            ticks: { color: textColor, autoSkip: false },
                            grid: { display: false },
                        },
                        y: {
                            beginAtZero: true,
                            suggestedMax: 1,
                            ticks: { color: mutedColor, precision: 0 },
                            grid: { color: gridColor },
                        },
                    },
                },
            });
        };

        renderBarChart(
            'mahasiswa-fakultas-chart',
            <?= json_encode($chart_mahasiswa, $json_flags) ?>,
            <?= json_encode($chart_mahasiswa_dummy ? 'Data contoh' : 'Mahasiswa', $json_flags) ?>,
            styles.getPropertyValue('--primary').trim()
        );
        renderBarChart(
            'dosen-fakultas-chart',
            <?= json_encode($chart_dosen, $json_flags) ?>,
            <?= json_encode($chart_dosen_dummy ? 'Data contoh' : 'Dosen', $json_flags) ?>,
            styles.getPropertyValue('--secondary').trim()
        );
    })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
