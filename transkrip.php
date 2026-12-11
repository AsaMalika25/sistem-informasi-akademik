<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';

$current_user = require_page_access($pdo, 'transkrip');
$judul_halaman = 'Transkrip Nilai';
$halaman_aktif = 'transkrip';
$nim = $current_user['role'] === 'mahasiswa'
    ? (string) $current_user['nim']
    : trim($_GET['nim'] ?? '');

if ($nim !== '' && !preg_match('/^[0-9]{1,12}$/', $nim)) {
    $nim = '';
}

$nilai_akhir = 'ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2)';
$huruf_mutu = "CASE WHEN n.nilai_tugas IS NULL OR n.nilai_uts IS NULL OR n.nilai_uas IS NULL THEN NULL
                     WHEN {$nilai_akhir} >= 85 THEN 'A'  WHEN {$nilai_akhir} >= 80 THEN 'A-'
                     WHEN {$nilai_akhir} >= 75 THEN 'B+' WHEN {$nilai_akhir} >= 70 THEN 'B'
                     WHEN {$nilai_akhir} >= 65 THEN 'B-' WHEN {$nilai_akhir} >= 60 THEN 'C+'
                     WHEN {$nilai_akhir} >= 55 THEN 'C'  WHEN {$nilai_akhir} >= 45 THEN 'D'
                     ELSE 'E' END";

$sql = "SELECT n.nim, m.nama_mhs, mk.kode_mk, mk.nama_mk, mk.sks, k.periode, k.label,
               d.nama_dosen, n.nilai_tugas, n.nilai_uts, n.nilai_uas,
               {$nilai_akhir} AS nilai_akhir, {$huruf_mutu} AS huruf_mutu
        FROM nilai n
        JOIN krs r ON r.nim = n.nim AND r.id_kelas = n.id_kelas AND r.status_ambil = 'Disetujui'
        JOIN mahasiswa m ON m.nim = n.nim
        JOIN kelas k ON k.id_kelas = n.id_kelas
        JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
        JOIN dosen d ON d.nidn = k.nidn
        WHERE n.nilai_tugas IS NOT NULL AND n.nilai_uts IS NOT NULL AND n.nilai_uas IS NOT NULL";
$params = [];

if ($current_user['role'] === 'dosen') {
    $sql .= ' AND k.nidn = ?';
    $params[] = $current_user['nidn'];
}
if ($nim !== '') {
    $sql .= ' AND n.nim = ?';
    $params[] = $nim;
}
$sql .= ' ORDER BY n.nim, k.periode, mk.nama_mk';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_transkrip = $stmt->fetchAll();

$daftar_mahasiswa = [];
if ($current_user['role'] !== 'mahasiswa') {
    $student_sql = "SELECT DISTINCT m.nim, m.nama_mhs FROM nilai n
                    JOIN krs r ON r.nim = n.nim AND r.id_kelas = n.id_kelas AND r.status_ambil = 'Disetujui'
                    JOIN mahasiswa m ON m.nim = n.nim JOIN kelas k ON k.id_kelas = n.id_kelas
                    WHERE n.nilai_tugas IS NOT NULL AND n.nilai_uts IS NOT NULL AND n.nilai_uas IS NOT NULL";
    $student_params = [];
    if ($current_user['role'] === 'dosen') {
        $student_sql .= ' AND k.nidn = ?';
        $student_params[] = $current_user['nidn'];
    }
    $student_sql .= ' ORDER BY m.nama_mhs';
    $stmt = $pdo->prepare($student_sql);
    $stmt->execute($student_params);
    $daftar_mahasiswa = $stmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <header class="page-heading"><div>
        <h1>Transkrip Nilai</h1>
        <p class="subtitle">Nilai lengkap dari KRS yang disetujui otomatis tampil di transkrip mahasiswa.</p>
    </div></header>

    <?php if ($current_user['role'] !== 'mahasiswa') : ?>
        <form method="GET" action="transkrip.php" class="filter-form">
            <label class="field" for="nim-transkrip">Mahasiswa
                <select id="nim-transkrip" name="nim">
                    <option value="">Semua mahasiswa</option>
                    <?php foreach ($daftar_mahasiswa as $mahasiswa) : ?>
                        <option value="<?= e($mahasiswa['nim']) ?>" <?= $nim === $mahasiswa['nim'] ? 'selected' : '' ?>>
                            <?= e($mahasiswa['nim'] . ' - ' . $mahasiswa['nama_mhs']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="btn" type="submit">Tampilkan</button>
            <a class="btn btn-reset" href="transkrip.php">Reset</a>
        </form>
    <?php endif; ?>

    <div class="table-wrap"><table>
        <thead><tr>
            <th>NO</th><th>NIM</th><th>NAMA MAHASISWA</th><th>MATA KULIAH</th><th>SKS</th><th>PERIODE</th><th>KELAS</th><th>DOSEN</th><th>TUGAS</th><th>UTS</th><th>UAS</th><th>NILAI AKHIR</th><th>HURUF MUTU</th>
        </tr></thead>
        <tbody>
        <?php if (empty($daftar_transkrip)) : ?>
            <tr><td colspan="13" class="empty-state">Belum ada nilai yang dapat ditampilkan.</td></tr>
        <?php else : foreach ($daftar_transkrip as $index => $row) : ?>
            <tr>
                <td><?= $index + 1 ?></td><td><strong><?= e($row['nim']) ?></strong></td><td><?= e($row['nama_mhs']) ?></td>
                <td><?= e($row['kode_mk'] . ' - ' . $row['nama_mk']) ?></td><td><?= e($row['sks']) ?></td><td><?= e($row['periode']) ?></td><td><?= e($row['label']) ?></td><td><?= e($row['nama_dosen']) ?></td>
                <td><?= e($row['nilai_tugas'] ?? '-') ?></td><td><?= e($row['nilai_uts'] ?? '-') ?></td><td><?= e($row['nilai_uas'] ?? '-') ?></td><td><strong><?= e($row['nilai_akhir'] ?? '-') ?></strong></td><td><span class="badge badge-blue"><?= e($row['huruf_mutu'] ?? '-') ?></span></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table></div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
