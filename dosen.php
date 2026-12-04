<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar Dosen';
$halaman_aktif = 'dosen';

$cari = trim($_GET['cari'] ?? '');

$sql = "SELECT d.nidn, d.nama_dosen, d.email_dosen, d.kode_prodi,
               p.nama_prodi, d.jabatan_akademik
        FROM DOSEN d
        JOIN PRODI p ON p.kode_prodi = d.kode_prodi
        WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (d.nidn LIKE ? OR d.nama_dosen LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

$sql .= " ORDER BY d.nidn ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_dosen = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Dosen (DOSEN)</h1>
    <p class="subtitle">Menampilkan data dosen beserta program studi dan jabatan akademiknya.</p>

    <form method="GET" action="dosen.php" class="filter-form">
        <input type="text" name="cari" placeholder="Cari nidn atau nama_dosen..."
               value="<?= e($cari) ?>">
        <button type="submit" class="btn">Cari</button>
        <a href="dosen.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>nidn</th>
                    <th>nama_dosen</th>
                    <th>email_dosen</th>
                    <th>kode_prodi</th>
                    <th>jabatan_akademik</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_dosen)) : ?>
                    <tr>
                        <td colspan="6" class="empty-state">Data dosen tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_dosen as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['nidn']) ?></strong></td>
                            <td><?= e($row['nama_dosen']) ?></td>
                            <td><?= e($row['email_dosen']) ?></td>
                            <td><?= e($row['kode_prodi']) ?> (<?= e($row['nama_prodi']) ?>)</td>
                            <td><?= e($row['jabatan_akademik'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
