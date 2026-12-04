<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar KRS';
$halaman_aktif = 'krs';

$cari         = trim($_GET['cari'] ?? '');
$status_ambil = trim($_GET['status_ambil'] ?? '');

$sql = "SELECT r.nim, m.nama_mhs, r.id_kelas, mk.kode_mk, mk.nama_mk,
               k.periode, k.label, r.tgl_ambil, r.status_ambil
        FROM KRS r
        JOIN MAHASISWA m ON m.nim = r.nim
        JOIN KELAS k ON k.id_kelas = r.id_kelas
        JOIN MATAKULIAH mk ON mk.kode_mk = k.kode_mk
        WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (r.nim LIKE ? OR m.nama_mhs LIKE ? OR r.id_kelas LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

if ($status_ambil !== '') {
    $sql .= " AND r.status_ambil = ?";
    $params[] = $status_ambil;
}

$sql .= " ORDER BY r.tgl_ambil DESC, r.nim ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_krs = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Kartu Rencana Studi (KRS)</h1>
    <p class="subtitle">Menampilkan pengambilan kelas oleh mahasiswa beserta tanggal dan status persetujuannya.</p>

    <form method="GET" action="krs.php" class="filter-form">
        <input type="text" name="cari" placeholder="Cari nim, nama_mhs, atau id_kelas..."
               value="<?= e($cari) ?>">

        <select name="status_ambil">
            <option value="">-- Semua status_ambil --</option>
            <?php foreach (['Diajukan', 'Disetujui', 'Batal'] as $pilihan) : ?>
                <option value="<?= e($pilihan) ?>" <?= $status_ambil === $pilihan ? 'selected' : '' ?>>
                    <?= e($pilihan) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit" class="btn">Filter</button>
        <a href="krs.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>nim</th>
                    <th>nama_mhs</th>
                    <th>id_kelas</th>
                    <th>Mata Kuliah (kode_mk - nama_mk)</th>
                    <th>periode / label</th>
                    <th>tgl_ambil</th>
                    <th>status_ambil</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_krs)) : ?>
                    <tr>
                        <td colspan="8" class="empty-state">Data KRS tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_krs as $index => $row) : ?>
                        <?php
                        $badge_class = 'badge-yellow';
                        if ($row['status_ambil'] === 'Disetujui') {
                            $badge_class = 'badge-green';
                        } elseif ($row['status_ambil'] === 'Batal') {
                            $badge_class = 'badge-red';
                        }
                        ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['nim']) ?></strong></td>
                            <td><?= e($row['nama_mhs']) ?></td>
                            <td><?= e($row['id_kelas']) ?></td>
                            <td><?= e($row['kode_mk']) ?> - <?= e($row['nama_mk']) ?></td>
                            <td><?= e($row['periode']) ?> / <?= e($row['label']) ?></td>
                            <td><?= e($row['tgl_ambil']) ?></td>
                            <td><span class="badge <?= $badge_class ?>"><?= e($row['status_ambil']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
