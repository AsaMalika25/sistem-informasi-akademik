<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';

$current_user = require_page_access($pdo, 'nilai');
$can_manage_page = role_can_manage($current_user['role'], 'nilai');
$judul_halaman = 'Daftar Nilai';
$halaman_aktif = 'nilai';
$errors = [];
$form_mode = 'tambah';
$nim_form = $id_kelas_form = $nilai_tugas = $nilai_uts = $nilai_uas = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_manage($current_user, 'nilai');
    $form_mode = $_POST['form_mode'] ?? 'tambah';
    $nim_form = trim($_POST['nim'] ?? '');
    $id_kelas_form = trim($_POST['id_kelas'] ?? '');

    if (!verify_session_csrf()) $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    if (!in_array($form_mode, ['tambah', 'update', 'hapus'], true)) $errors[] = 'Aksi form tidak valid.';
    if (!preg_match('/^[0-9]{1,12}$/', $nim_form)
        || !filter_var($id_kelas_form, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
        $errors[] = 'Mahasiswa atau kelas tidak valid.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'SELECT r.status_ambil FROM krs r JOIN kelas k ON k.id_kelas = r.id_kelas
             WHERE r.nim = ? AND r.id_kelas = ? AND k.nidn = ? LIMIT 1'
        );
        $stmt->execute([$nim_form, $id_kelas_form, $current_user['nidn']]);
        $status_krs = $stmt->fetchColumn();
        if ($status_krs === false) {
            $errors[] = 'KRS tidak ditemukan atau kelas bukan tanggung jawab dosen yang sedang login.';
        } elseif ($form_mode === 'tambah' && $status_krs !== 'Disetujui') {
            $errors[] = 'Nilai hanya dapat ditambahkan untuk KRS yang sudah disetujui.';
        }
    }

    if (empty($errors) && in_array($form_mode, ['update', 'hapus'], true)) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM nilai WHERE nim = ? AND id_kelas = ?');
        $stmt->execute([$nim_form, $id_kelas_form]);
        if (!(int) $stmt->fetchColumn()) {
            $errors[] = 'Nilai yang akan diubah tidak ditemukan.';
        }
    }

    if ($form_mode !== 'hapus') {
        $nilai_tugas = trim($_POST['nilai_tugas'] ?? '');
        $nilai_uts = trim($_POST['nilai_uts'] ?? '');
        $nilai_uas = trim($_POST['nilai_uas'] ?? '');
        foreach (['Tugas' => $nilai_tugas, 'UTS' => $nilai_uts, 'UAS' => $nilai_uas] as $label => $value) {
            if ($value === '' || !is_numeric($value) || (float) $value < 0 || (float) $value > 100) {
                $errors[] = "Nilai {$label} wajib berupa angka antara 0 dan 100.";
            }
        }
    }

    if (empty($errors)) {
        try {
            if ($form_mode === 'hapus') {
                $stmt = $pdo->prepare('DELETE FROM nilai WHERE nim = ? AND id_kelas = ?');
                $stmt->execute([$nim_form, $id_kelas_form]);
                $result = 'dihapus';
            } elseif ($form_mode === 'update') {
                $stmt = $pdo->prepare('UPDATE nilai SET nilai_tugas = ?, nilai_uts = ?, nilai_uas = ? WHERE nim = ? AND id_kelas = ?');
                $stmt->execute([$nilai_tugas, $nilai_uts, $nilai_uas, $nim_form, $id_kelas_form]);
                $result = 'diperbarui';
            } else {
                $stmt = $pdo->prepare('INSERT INTO nilai (nim, id_kelas, nilai_tugas, nilai_uts, nilai_uas) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$nim_form, $id_kelas_form, $nilai_tugas, $nilai_uts, $nilai_uas]);
                $result = 'ditambah';
            }
            header("Location: nilai.php?{$result}=1");
            exit;
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? 0) === 1062) $errors[] = 'Nilai mahasiswa pada kelas tersebut sudah ada.';
            else throw $error;
        }
    }
}

$cari = trim($_GET['cari'] ?? '');
$sql = "SELECT n.nim, m.nama_mhs, n.id_kelas, mk.kode_mk, mk.nama_mk, k.periode,
               n.nilai_tugas, n.nilai_uts, n.nilai_uas,
               ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) AS nilai_akhir,
               CASE WHEN n.nilai_tugas IS NULL OR n.nilai_uts IS NULL OR n.nilai_uas IS NULL THEN NULL
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 85 THEN 'A'
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 80 THEN 'A-'
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 75 THEN 'B+'
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 70 THEN 'B'
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 65 THEN 'B-'
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 60 THEN 'C+'
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 55 THEN 'C'
                    WHEN ROUND(0.3*n.nilai_tugas + 0.3*n.nilai_uts + 0.4*n.nilai_uas, 2) >= 45 THEN 'D' ELSE 'E' END AS huruf_mutu
        FROM nilai n JOIN mahasiswa m ON m.nim = n.nim JOIN kelas k ON k.id_kelas = n.id_kelas
        JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk WHERE 1=1";
$params = [];
if ($current_user['role'] === 'dosen') {
    $sql .= ' AND k.nidn = ?';
    $params[] = $current_user['nidn'];
}
if ($cari !== '') {
    $sql .= ' AND (n.nim LIKE ? OR m.nama_mhs LIKE ? OR n.id_kelas LIKE ?)';
    $keyword = '%' . $cari . '%';
    array_push($params, $keyword, $keyword, $keyword);
}
$sql .= ' ORDER BY k.periode DESC, n.id_kelas, n.nim';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_nilai = $stmt->fetchAll();

$daftar_krs_belum_dinilai = [];
if ($can_manage_page) {
    $stmt = $pdo->prepare(
        "SELECT r.nim, m.nama_mhs, r.id_kelas, mk.nama_mk, k.label
         FROM krs r JOIN mahasiswa m ON m.nim = r.nim JOIN kelas k ON k.id_kelas = r.id_kelas
         JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
         LEFT JOIN nilai n ON n.nim = r.nim AND n.id_kelas = r.id_kelas
         WHERE k.nidn = ? AND r.status_ambil = 'Disetujui' AND n.nim IS NULL
         ORDER BY mk.nama_mk, m.nama_mhs"
    );
    $stmt->execute([$current_user['nidn']]);
    $daftar_krs_belum_dinilai = $stmt->fetchAll();
}

require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
    <header class="page-heading"><div>
        <h1>Daftar Nilai</h1>
        <p class="subtitle">Nilai akhir dihitung dari 30% tugas, 30% UTS, dan 40% UAS.</p>
    </div>
    <?php if ($can_manage_page) : ?><button class="btn btn-icon" type="button" data-open-nilai aria-label="Tambah nilai" title="Tambah nilai"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></button><?php endif; ?>
    </header>

    <?php foreach (['ditambah' => 'ditambahkan', 'diperbarui' => 'diperbarui', 'dihapus' => 'dihapus'] as $key => $message) : ?>
        <?php if (($_GET[$key] ?? '') === '1') : ?><p class="alert alert-success" role="status">Nilai berhasil <?= $message ?>.</p><?php endif; ?>
    <?php endforeach; ?>
    <?php if (!empty($errors) && $form_mode === 'hapus') : ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error) : ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

    <form method="GET" action="nilai.php" class="filter-form">
        <label class="field" for="cari-nilai">Cari nilai<input id="cari-nilai" type="text" name="cari" placeholder="NIM, nama mahasiswa, atau ID kelas" value="<?= e($cari) ?>"></label>
        <button type="submit" class="btn">Cari</button><a href="nilai.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap"><table><thead><tr>
        <th>NO</th><th>NIM</th><th>NAMA MAHASISWA</th><th>ID KELAS</th><th>MATA KULIAH</th><th>TUGAS</th><th>UTS</th><th>UAS</th><th>NILAI AKHIR</th><th>HURUF MUTU</th>
        <?php if ($can_manage_page) : ?><th class="text-center">AKSI</th><?php endif; ?>
    </tr></thead><tbody>
    <?php if (empty($daftar_nilai)) : ?><tr><td colspan="<?= $can_manage_page ? 11 : 10 ?>" class="empty-state">Data nilai tidak ditemukan.</td></tr>
    <?php else : foreach ($daftar_nilai as $index => $row) : ?><tr>
        <td><?= $index + 1 ?></td><td><strong><?= e($row['nim']) ?></strong></td><td><?= e($row['nama_mhs']) ?></td><td><?= e($row['id_kelas']) ?></td>
        <td><?= e($row['kode_mk']) ?> - <?= e($row['nama_mk']) ?></td><td><?= e($row['nilai_tugas']) ?></td><td><?= e($row['nilai_uts']) ?></td><td><?= e($row['nilai_uas']) ?></td>
        <td><strong><?= e($row['nilai_akhir']) ?></strong></td><td><span class="badge badge-blue"><?= e($row['huruf_mutu']) ?></span></td>
        <?php if ($can_manage_page) : ?><td class="text-center"><div class="action-group">
            <button class="btn btn-reset btn-icon" type="button" data-edit-nilai data-nim="<?= e($row['nim']) ?>" data-kelas="<?= e($row['id_kelas']) ?>" data-tugas="<?= e($row['nilai_tugas']) ?>" data-uts="<?= e($row['nilai_uts']) ?>" data-uas="<?= e($row['nilai_uas']) ?>" aria-label="Edit nilai <?= e($row['nama_mhs']) ?>" title="Edit nilai"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20l4.5-1 10.3-10.3a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20Z"/><path d="m14 6 4 4"/></svg></button>
            <form method="POST" action="nilai.php" data-delete-nilai data-nama="<?= e($row['nama_mhs']) ?>"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="form_mode" value="hapus"><input type="hidden" name="nim" value="<?= e($row['nim']) ?>"><input type="hidden" name="id_kelas" value="<?= e($row['id_kelas']) ?>"><button class="btn btn-danger btn-icon" type="submit" aria-label="Hapus nilai <?= e($row['nama_mhs']) ?>" title="Hapus nilai"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13M10 11v5M14 11v5"/></svg></button></form>
        </div></td><?php endif; ?>
    </tr><?php endforeach; endif; ?>
    </tbody></table></div>
</div>

<?php if ($can_manage_page) : ?>
<dialog class="form-dialog" id="nilai-dialog" aria-labelledby="form-nilai-title"><form method="POST" action="nilai.php" class="dialog-form">
    <header class="dialog-heading"><div><h2 id="form-nilai-title">Tambah nilai</h2><p id="form-nilai-description">Pilih KRS dari kelas yang Anda ampu.</p></div><button class="dialog-close" type="button" data-close-nilai aria-label="Tutup form">&times;</button></header>
    <?php if (!empty($errors) && $form_mode !== 'hapus') : ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error) : ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input id="form-mode-nilai" type="hidden" name="form_mode" value="<?= e($form_mode) ?>"><input id="nim-nilai" type="hidden" name="nim" value="<?= e($nim_form) ?>"><input id="kelas-nilai" type="hidden" name="id_kelas" value="<?= e($id_kelas_form) ?>">
    <label class="field" for="krs-nilai">Mahasiswa dan kelas<select id="krs-nilai" required><option value="">Pilih KRS yang belum dinilai</option><?php foreach ($daftar_krs_belum_dinilai as $krs) : ?><option value="<?= e($krs['nim'] . '|' . $krs['id_kelas']) ?>"><?= e($krs['nim'] . ' - ' . $krs['nama_mhs'] . ' | ' . $krs['nama_mk'] . ' (' . $krs['label'] . ')') ?></option><?php endforeach; ?></select></label>
    <?php foreach (['tugas' => 'Nilai tugas', 'uts' => 'Nilai UTS', 'uas' => 'Nilai UAS'] as $key => $label) : ?><label class="field" for="nilai-<?= $key ?>"><?= $label ?><input id="nilai-<?= $key ?>" type="number" name="nilai_<?= $key ?>" min="0" max="100" step="0.01" required></label><?php endforeach; ?>
    <div class="dialog-actions"><button class="btn btn-reset" type="button" data-close-nilai>Batal</button><button class="btn" type="submit" id="simpan-nilai">Simpan Nilai</button></div>
</form></dialog>
<script>
(() => {
    const dialog = document.getElementById('nilai-dialog'), form = dialog.querySelector('form'), select = document.getElementById('krs-nilai');
    const nim = document.getElementById('nim-nilai'), kelas = document.getElementById('kelas-nilai'), mode = document.getElementById('form-mode-nilai');
    const title = document.getElementById('form-nilai-title'), description = document.getElementById('form-nilai-description'), submit = document.getElementById('simpan-nilai');
    const score = { tugas: document.getElementById('nilai-tugas'), uts: document.getElementById('nilai-uts'), uas: document.getElementById('nilai-uas') };
    const openForm = (formMode, data = {}) => {
        form.reset(); mode.value = formMode; nim.value = data.nim || ''; kelas.value = data.kelas || '';
        select.closest('label').hidden = formMode === 'update'; select.required = formMode === 'tambah';
        title.textContent = formMode === 'update' ? 'Edit nilai' : 'Tambah nilai';
        description.textContent = formMode === 'update' ? `Perbarui nilai NIM ${data.nim}.` : 'Pilih KRS dari kelas yang Anda ampu.';
        submit.textContent = formMode === 'update' ? 'Simpan Perubahan' : 'Simpan Nilai';
        score.tugas.value = data.tugas || ''; score.uts.value = data.uts || ''; score.uas.value = data.uas || '';
        dialog.showModal(); (formMode === 'update' ? score.tugas : select).focus();
    };
    select.addEventListener('change', () => [nim.value, kelas.value] = select.value.split('|'));
    document.querySelector('[data-open-nilai]').addEventListener('click', () => openForm('tambah'));
    document.querySelectorAll('[data-edit-nilai]').forEach(button => button.addEventListener('click', () => openForm('update', button.dataset)));
    document.querySelectorAll('[data-delete-nilai]').forEach(deleteForm => deleteForm.addEventListener('submit', event => { if (!confirm(`Hapus nilai ${deleteForm.dataset.nama}?`)) event.preventDefault(); }));
    dialog.querySelectorAll('[data-close-nilai]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    <?php if (!empty($errors) && $form_mode !== 'hapus') : ?>openForm(<?= json_encode($form_mode) ?>, {nim: <?= json_encode($nim_form) ?>, kelas: <?= json_encode($id_kelas_form) ?>, tugas: <?= json_encode($nilai_tugas) ?>, uts: <?= json_encode($nilai_uts) ?>, uas: <?= json_encode($nilai_uas) ?>});<?php endif; ?>
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
