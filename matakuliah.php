<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar Mata Kuliah';
$halaman_aktif = 'matakuliah';

$cari  = trim($_GET['cari'] ?? '');
$sifat = trim($_GET['sifat'] ?? '');

$sql = "SELECT mk.kode_mk, mk.nama_mk, mk.sks, mk.semester, mk.sifat,
               mk.kode_prodi, p.nama_prodi
        FROM MATAKULIAH mk
        JOIN PRODI p ON p.kode_prodi = mk.kode_prodi
        WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (mk.kode_mk LIKE ? OR mk.nama_mk LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

if ($sifat !== '') {
    $sql .= " AND mk.sifat = ?";
    $params[] = $sifat;
}

$sql .= " ORDER BY mk.semester ASC, mk.kode_mk ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_mk = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Mata Kuliah (MATAKULIAH)</h1>
    <p class="subtitle">Menampilkan katalog mata kuliah, jumlah SKS, semester, dan sifatnya.</p>

    <form method="GET" action="matakuliah.php" class="filter-form">
        <input type="text" name="cari" placeholder="Cari kode_mk atau nama_mk..."
               value="<?= e($cari) ?>">

        <select name="sifat">
            <option value="">-- Semua sifat --</option>
            <?php foreach (['Wajib', 'Pilihan'] as $pilihan) : ?>
                <option value="<?= e($pilihan) ?>" <?= $sifat === $pilihan ? 'selected' : '' ?>>
                    <?= e($pilihan) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn">Filter</button>
        <a href="matakuliah.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>kode_mk</th>
                    <th>nama_mk</th>
                    <th>sks</th>
                    <th>semester</th>
                    <th>sifat</th>
                    <th>kode_prodi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_mk)) : ?>
                    <tr>
                        <td colspan="7" class="empty-state">Data mata kuliah tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_mk as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['kode_mk']) ?></strong></td>
                            <td><?= e($row['nama_mk']) ?></td>
                            <td><?= e($row['sks']) ?></td>
                            <td><?= e($row['semester']) ?></td>
                            <td>
                                <span class="badge <?= $row['sifat'] === 'Wajib' ? 'badge-blue' : 'badge-yellow' ?>">
                                    <?= e($row['sifat']) ?>
                                </span>
                            </td>
                            <td><?= e($row['kode_prodi']) ?> (<?= e($row['nama_prodi']) ?>)</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
