<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar Mahasiswa';
$halaman_aktif = 'mahasiswa';

// Ambil input filter dari URL (GET) dan rapikan spasi di awal/akhir
$cari         = trim($_GET['cari'] ?? '');
$status_aktif = trim($_GET['status_aktif'] ?? '');

// Susun query secara aman menggunakan prepared statement (tanda tanya ?)
$sql = "SELECT m.nim, m.nama_mhs, m.kode_prodi, p.nama_prodi,
               m.angkatan, m.status_aktif, m.email, m.alamat, m.tgl_lahir
        FROM MAHASISWA m
        JOIN PRODI p ON p.kode_prodi = m.kode_prodi
        WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (m.nim LIKE ? OR m.nama_mhs LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

if ($status_aktif !== '') {
    $sql .= " AND m.status_aktif = ?";
    $params[] = $status_aktif;
}

$sql .= " ORDER BY m.nim ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_mahasiswa = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Mahasiswa (MAHASISWA)</h1>
    <p class="subtitle">Menampilkan data mahasiswa beserta program studinya.</p>

    <form method="GET" action="mahasiswa.php" class="filter-form">
        <input type="text" name="cari" placeholder="Cari nim atau nama_mhs..."
               value="<?= e($cari) ?>">

        <select name="status_aktif">
            <option value="">-- Semua status_aktif --</option>
            <?php foreach (['Aktif', 'Cuti', 'Lulus', 'Nonaktif'] as $pilihan) : ?>
                <option value="<?= e($pilihan) ?>" <?= $status_aktif === $pilihan ? 'selected' : '' ?>>
                    <?= e($pilihan) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn">Filter</button>
        <a href="mahasiswa.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>nim</th>
                    <th>nama_mhs</th>
                    <th>kode_prodi</th>
                    <th>angkatan</th>
                    <th>status_aktif</th>
                    <th>email</th>
                    <th>alamat</th>
                    <th>tgl_lahir</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_mahasiswa)) : ?>
                    <tr>
                        <td colspan="9" class="empty-state">Data mahasiswa tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_mahasiswa as $index => $row) : ?>
                        <?php
                        $badge_class = 'badge-blue';
                        if ($row['status_aktif'] === 'Aktif') {
                            $badge_class = 'badge-green';
                        } elseif ($row['status_aktif'] === 'Cuti') {
                            $badge_class = 'badge-yellow';
                        } elseif ($row['status_aktif'] === 'Nonaktif') {
                            $badge_class = 'badge-red';
                        }
                        ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['nim']) ?></strong></td>
                            <td><?= e($row['nama_mhs']) ?></td>
                            <td><?= e($row['kode_prodi']) ?> (<?= e($row['nama_prodi']) ?>)</td>
                            <td><?= e($row['angkatan']) ?></td>
                            <td><span class="badge <?= $badge_class ?>"><?= e($row['status_aktif']) ?></span></td>
                            <td><?= e($row['email']) ?></td>
                            <td><?= e($row['alamat'] ?? '-') ?></td>
                            <td><?= e($row['tgl_lahir'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
