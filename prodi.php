<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar Program Studi';
$halaman_aktif = 'prodi';

// Gabungkan tabel PRODI dengan FAKULTAS agar nama_fak ikut tampil
$sql = "SELECT p.kode_prodi, p.nama_prodi, p.kode_fak, f.nama_fak
        FROM PRODI p
        JOIN FAKULTAS f ON f.kode_fak = p.kode_fak
        ORDER BY p.kode_prodi ASC";
$daftar_prodi = $pdo->query($sql)->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Program Studi (PRODI)</h1>
    <p class="subtitle">Menampilkan data program studi beserta fakultas induknya.</p>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>kode_prodi</th>
                    <th>nama_prodi</th>
                    <th>kode_fak</th>
                    <th>nama_fak (Relasi)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_prodi)) : ?>
                    <tr>
                        <td colspan="5" class="empty-state">Belum ada data program studi.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_prodi as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['kode_prodi']) ?></strong></td>
                            <td><?= e($row['nama_prodi']) ?></td>
                            <td><?= e($row['kode_fak']) ?></td>
                            <td><?= e($row['nama_fak']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
