<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar Nilai';
$halaman_aktif = 'nilai';

$cari = trim($_GET['cari'] ?? '');

// InfinityFree: hitung nilai terkini melalui derived table sebagai pengganti V_NILAI.
$sql = "SELECT v.nim, m.nama_mhs, v.id_kelas, mk.kode_mk, mk.nama_mk,
               k.periode, v.nilai_tugas, v.nilai_uts, v.nilai_uas,
               v.nilai_akhir, v.huruf_mutu
        FROM (
SELECT x.nim, x.id_kelas, x.nilai_tugas, x.nilai_uts, x.nilai_uas, x.nilai_akhir,
  CASE WHEN x.nilai_akhir IS NULL THEN NULL
       WHEN x.nilai_akhir >= 85 THEN 'A'  WHEN x.nilai_akhir >= 80 THEN 'A-'
       WHEN x.nilai_akhir >= 75 THEN 'B+' WHEN x.nilai_akhir >= 70 THEN 'B'
       WHEN x.nilai_akhir >= 65 THEN 'B-' WHEN x.nilai_akhir >= 60 THEN 'C+'
       WHEN x.nilai_akhir >= 55 THEN 'C'  WHEN x.nilai_akhir >= 45 THEN 'D'
       ELSE 'E' END AS huruf_mutu
FROM (SELECT nim, id_kelas, nilai_tugas, nilai_uts, nilai_uas,
             ROUND(0.3*nilai_tugas + 0.3*nilai_uts + 0.4*nilai_uas, 2) AS nilai_akhir
      FROM NILAI) x
        ) v
        JOIN MAHASISWA m ON m.nim = v.nim
        JOIN KELAS k ON k.id_kelas = v.id_kelas
        JOIN MATAKULIAH mk ON mk.kode_mk = k.kode_mk
        WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (v.nim LIKE ? OR m.nama_mhs LIKE ? OR v.id_kelas LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

$sql .= " ORDER BY k.periode DESC, v.id_kelas ASC, v.nim ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_nilai = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Nilai</h1>
    <p class="subtitle">
        Menampilkan nilai tugas, UTS, UAS dari tabel <strong>NILAI</strong> beserta
        <code>nilai_akhir</code> dan <code>huruf_mutu</code> dengan bobot 30% tugas, 30% UTS, dan 40% UAS.
    </p>

    <form method="GET" action="nilai.php" class="filter-form">
        <input type="text" name="cari" placeholder="Cari nim, nama_mhs, atau id_kelas..."
               value="<?= e($cari) ?>">
        <button type="submit" class="btn">Cari</button>
        <a href="nilai.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>nim</th>
                    <th>nama_mhs</th>
                    <th>id_kelas</th>
                    <th>Mata Kuliah</th>
                    <th>nilai_tugas</th>
                    <th>nilai_uts</th>
                    <th>nilai_uas</th>
                    <th>nilai_akhir</th>
                    <th>huruf_mutu</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_nilai)) : ?>
                    <tr>
                        <td colspan="10" class="empty-state">Data nilai tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_nilai as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['nim']) ?></strong></td>
                            <td><?= e($row['nama_mhs']) ?></td>
                            <td><?= e($row['id_kelas']) ?></td>
                            <td><?= e($row['kode_mk']) ?> - <?= e($row['nama_mk']) ?></td>
                            <td><?= e($row['nilai_tugas'] ?? '-') ?></td>
                            <td><?= e($row['nilai_uts'] ?? '-') ?></td>
                            <td><?= e($row['nilai_uas'] ?? '-') ?></td>
                            <td><strong><?= e($row['nilai_akhir'] ?? '-') ?></strong></td>
                            <td>
                                <span class="badge badge-blue">
                                    <?= e($row['huruf_mutu'] ?? '-') ?>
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
