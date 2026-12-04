<?php
require_once __DIR__ . '/config/koneksi.php';

$judul_halaman = 'Daftar Fakultas';
$halaman_aktif = 'fakultas';

// Ambil seluruh data dari tabel FAKULTAS
$stmt = $pdo->query("SELECT kode_fak, nama_fak FROM FAKULTAS ORDER BY kode_fak ASC");
$daftar_fakultas = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <h1>Daftar Fakultas (FAKULTAS)</h1>
    <p class="subtitle">Menampilkan data kode dan nama fakultas.</p>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>kode_fak</th>
                    <th>nama_fak</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_fakultas)) : ?>
                    <tr>
                        <td colspan="3" class="empty-state">Belum ada data fakultas.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_fakultas as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['kode_fak']) ?></strong></td>
                            <td><?= e($row['nama_fak']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
