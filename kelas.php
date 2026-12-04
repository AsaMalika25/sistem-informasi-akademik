<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar Kelas';
$halaman_aktif = 'kelas';

$periode = trim($_GET['periode'] ?? '');
$cari    = trim($_GET['cari'] ?? '');

// Ambil daftar periode yang tersedia untuk pilihan dropdown
$daftar_periode = $pdo->query("SELECT DISTINCT periode FROM KELAS ORDER BY periode DESC")
                      ->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT k.id_kelas, k.kode_mk, mk.nama_mk, k.nidn, d.nama_dosen,
               k.periode, k.label, k.hari, k.jam_mulai, k.jam_selesai,
               k.ruang, k.kuota, k.sisa_kuota
        FROM KELAS k
        JOIN MATAKULIAH mk ON mk.kode_mk = k.kode_mk
        JOIN DOSEN d ON d.nidn = k.nidn
        WHERE 1=1";
$params = [];

if ($periode !== '') {
    $sql .= " AND k.periode = ?";
    $params[] = $periode;
}

if ($cari !== '') {
    $sql .= " AND (k.id_kelas LIKE ? OR mk.nama_mk LIKE ? OR d.nama_dosen LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

$sql .= " ORDER BY k.periode DESC, k.id_kelas ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_kelas = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Kelas (KELAS)</h1>
    <p class="subtitle">Menampilkan jadwal kelas, mata kuliah, dosen pengampu, ruang, dan sisa kuota.</p>

    <form method="GET" action="kelas.php" class="filter-form">
        <input type="text" name="cari" placeholder="Cari id_kelas, nama_mk, atau nama_dosen..."
               value="<?= e($cari) ?>">

        <select name="periode">
            <option value="">-- Semua periode --</option>
            <?php foreach ($daftar_periode as $p) : ?>
                <option value="<?= e($p) ?>" <?= $periode === $p ? 'selected' : '' ?>>
                    <?= e($p) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn">Filter</button>
        <a href="kelas.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>id_kelas</th>
                    <th>kode_mk &amp; nama_mk</th>
                    <th>nidn &amp; nama_dosen</th>
                    <th>periode</th>
                    <th>label</th>
                    <th>hari</th>
                    <th>jam_mulai - jam_selesai</th>
                    <th>ruang</th>
                    <th>kuota</th>
                    <th>sisa_kuota</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_kelas)) : ?>
                    <tr>
                        <td colspan="11" class="empty-state">Data kelas tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_kelas as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['id_kelas']) ?></strong></td>
                            <td><?= e($row['kode_mk']) ?> - <?= e($row['nama_mk']) ?></td>
                            <td><?= e($row['nama_dosen']) ?> (<?= e($row['nidn']) ?>)</td>
                            <td><?= e($row['periode']) ?></td>
                            <td><?= e($row['label']) ?></td>
                            <td><?= e($row['hari']) ?></td>
                            <td><?= e(substr($row['jam_mulai'], 0, 5)) ?> - <?= e(substr($row['jam_selesai'], 0, 5)) ?></td>
                            <td><?= e($row['ruang']) ?></td>
                            <td><?= e($row['kuota']) ?></td>
                            <td>
                                <span class="badge <?= (int)$row['sisa_kuota'] > 0 ? 'badge-green' : 'badge-red' ?>">
                                    <?= e($row['sisa_kuota']) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
