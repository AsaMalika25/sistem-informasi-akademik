<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'krs');

$judul_halaman = 'Daftar KRS';
$halaman_aktif = 'krs';

$cari         = trim($_GET['cari'] ?? '');
$status_ambil = trim($_GET['status_ambil'] ?? '');

$sql = "SELECT r.nim, m.nama_mhs, r.id_kelas, mk.kode_mk, mk.nama_mk,
               k.periode, k.label, r.tgl_ambil, r.status_ambil
        FROM krs r
        JOIN mahasiswa m ON m.nim = r.nim
        JOIN kelas k ON k.id_kelas = r.id_kelas
        JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
        WHERE 1=1";
$params = [];

if ($current_user['role'] === 'mahasiswa') {
    $sql .= " AND r.nim = ?";
    $params[] = $current_user['nim'];
}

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
        <label class="field" for="cari-krs">
            Cari KRS
            <input id="cari-krs" type="text" name="cari" placeholder="NIM, nama mahasiswa, atau ID kelas"
                   value="<?= e($cari) ?>">
        </label>

        <label class="field" for="status-krs">
            Status pengambilan
            <select id="status-krs" name="status_ambil">
                <option value="">Semua status</option>
                <?php foreach (['Diajukan', 'Disetujui', 'Batal'] as $pilihan) : ?>
                    <option value="<?= e($pilihan) ?>" <?= $status_ambil === $pilihan ? 'selected' : '' ?>>
                        <?= e($pilihan) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <button type="submit" class="btn">Filter</button>
        <a href="krs.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>NIM</th>
                    <th>NAMA MAHASISWA</th>
                    <th>ID KELAS</th>
                    <th>MATA KULIAH</th>
                    <th>PERIODE / KELAS</th>
                    <th>TANGGAL AMBIL</th>
                    <th>STATUS</th>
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
