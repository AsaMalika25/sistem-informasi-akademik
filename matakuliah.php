<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'matakuliah');
$can_manage_page = role_can_manage($current_user['role'], 'matakuliah');

$judul_halaman = 'Daftar Mata Kuliah';
$halaman_aktif = 'matakuliah';
$errors = [];
$form_mode = 'tambah';
$kode_mk_lama = '';
$kode_mk = '';
$nama_mk = '';
$sks_form = '';
$semester_form = '';
$sifat_form = 'Wajib';
$kode_prodi = '';
$daftar_sifat = ['Wajib', 'Pilihan'];
$csrf_cookie = $_COOKIE['csrf_token'] ?? '';
$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

if (!preg_match('/^[a-f0-9]{64}$/', $csrf_cookie)) {
    $csrf_cookie = bin2hex(random_bytes(32));
    setcookie('csrf_token', $csrf_cookie, [
        'expires' => time() + 7200,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

$daftar_prodi = $pdo->query('SELECT kode_prodi, nama_prodi FROM prodi ORDER BY nama_prodi ASC')->fetchAll();
$kode_prodi_tersedia = array_column($daftar_prodi, 'kode_prodi');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_manage($current_user, 'matakuliah');
    $form_mode = $_POST['form_mode'] ?? 'tambah';
    $kode_mk_lama = strtoupper(trim($_POST['kode_mk_lama'] ?? ''));
    $csrf_form = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_cookie, $csrf_form)) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    }
    if (!in_array($form_mode, ['tambah', 'update', 'hapus'], true)) {
        $errors[] = 'Aksi form tidak valid.';
    }

    if ($form_mode === 'hapus') {
        if (!preg_match('/^[A-Z0-9_-]{1,10}$/', $kode_mk_lama)) {
            $errors[] = 'Data mata kuliah yang akan dihapus tidak valid.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare('DELETE FROM mata_kuliah WHERE kode_mk = ?');
                $stmt->execute([$kode_mk_lama]);
                if ($stmt->rowCount() === 0) {
                    $errors[] = 'Mata kuliah yang akan dihapus tidak ditemukan.';
                } else {
                    header('Location: matakuliah.php?dihapus=1');
                    exit;
                }
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? 0) === 1451) {
                    $errors[] = 'Mata kuliah tidak dapat dihapus karena masih dipakai pada data kelas.';
                } else {
                    throw $error;
                }
            }
        }
    } else {
        $kode_mk = strtoupper(trim($_POST['kode_mk'] ?? ''));
        $nama_mk = trim($_POST['nama_mk'] ?? '');
        $sks_form = trim($_POST['sks'] ?? '');
        $semester_form = trim($_POST['semester'] ?? '');
        $sifat_form = trim($_POST['sifat'] ?? '');
        $kode_prodi = strtoupper(trim($_POST['kode_prodi'] ?? ''));

        if ($form_mode === 'update' && !preg_match('/^[A-Z0-9_-]{1,10}$/', $kode_mk_lama)) {
            $errors[] = 'Data mata kuliah yang akan diperbarui tidak valid.';
        }
        if (!preg_match('/^[A-Z0-9_-]{1,10}$/', $kode_mk)) {
            $errors[] = 'Kode mata kuliah wajib diisi, maksimal 10 karakter, dan hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.';
        }
        if ($nama_mk === '' || strlen($nama_mk) > 100) {
            $errors[] = 'Nama mata kuliah wajib diisi dan maksimal 100 karakter.';
        }
        if (!preg_match('/^[0-9]+$/', $sks_form) || (int) $sks_form < 1 || (int) $sks_form > 127) {
            $errors[] = 'SKS harus berupa bilangan bulat antara 1 dan 127.';
        }
        if (!preg_match('/^[0-9]+$/', $semester_form)
            || (int) $semester_form < 1
            || (int) $semester_form > 127) {
            $errors[] = 'Semester harus berupa bilangan bulat antara 1 dan 127.';
        }
        if (!in_array($sifat_form, $daftar_sifat, true)) {
            $errors[] = 'Sifat mata kuliah wajib dipilih.';
        }
        if (!in_array($kode_prodi, $kode_prodi_tersedia, true)) {
            $errors[] = 'Program studi wajib dipilih.';
        }

        if (empty($errors)) {
            try {
                if ($form_mode === 'update') {
                    $stmt = $pdo->prepare('SELECT sks, semester, kode_prodi, sifat FROM mata_kuliah WHERE kode_mk = ?');
                    $stmt->execute([$kode_mk_lama]);
                    $mata_kuliah_lama = $stmt->fetch();
                    if (!$mata_kuliah_lama) {
                        $errors[] = 'Mata kuliah yang akan diperbarui tidak ditemukan.';
                    } else {
                        $stmt = $pdo->prepare('SELECT COUNT(*) FROM krs r JOIN kelas k ON k.id_kelas = r.id_kelas WHERE k.kode_mk = ?');
                        $stmt->execute([$kode_mk_lama]);
                        if ((int) $stmt->fetchColumn() > 0
                            && ((int) $sks_form !== (int) $mata_kuliah_lama['sks']
                                || (int) $semester_form !== (int) $mata_kuliah_lama['semester']
                                || $kode_prodi !== $mata_kuliah_lama['kode_prodi']
                                || $sifat_form !== $mata_kuliah_lama['sifat'])) {
                            $errors[] = 'SKS, semester, sifat, dan program studi tidak dapat diubah setelah mata kuliah memiliki KRS.';
                        } else {
                            $stmt = $pdo->prepare(
                                'UPDATE mata_kuliah
                                 SET kode_mk = ?, nama_mk = ?, sks = ?, semester = ?, sifat = ?, kode_prodi = ?
                                 WHERE kode_mk = ?'
                            );
                            $stmt->execute([
                                $kode_mk,
                                $nama_mk,
                                (int) $sks_form,
                                (int) $semester_form,
                                $sifat_form,
                                $kode_prodi,
                                $kode_mk_lama,
                            ]);
                            header('Location: matakuliah.php?diperbarui=1');
                            exit;
                        }
                    }
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO mata_kuliah (kode_mk, nama_mk, sks, semester, sifat, kode_prodi)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $kode_mk,
                        $nama_mk,
                        (int) $sks_form,
                        (int) $semester_form,
                        $sifat_form,
                        $kode_prodi,
                    ]);
                    header('Location: matakuliah.php?ditambah=1');
                    exit;
                }
            } catch (PDOException $error) {
                $error_number = $error->errorInfo[1] ?? 0;
                if ($error_number === 1062) {
                    $errors[] = 'Kode mata kuliah sudah terdaftar.';
                } elseif ($error_number === 1451) {
                    $errors[] = 'Kode mata kuliah tidak dapat diubah karena masih dipakai pada data kelas.';
                } elseif ($error_number === 1452) {
                    $errors[] = 'Program studi yang dipilih sudah tidak tersedia.';
                } else {
                    throw $error;
                }
            }
        }
    }
}

$cari  = trim($_GET['cari'] ?? '');
$sifat = trim($_GET['sifat'] ?? '');

$sql = "SELECT mk.kode_mk, mk.nama_mk, mk.sks, mk.semester, mk.sifat,
               mk.kode_prodi, p.nama_prodi
        FROM mata_kuliah mk
        JOIN prodi p ON p.kode_prodi = mk.kode_prodi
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
    <header class="page-heading">
        <div>
            <h1>Daftar Mata Kuliah (MATAKULIAH)</h1>
            <p class="subtitle">Menampilkan katalog mata kuliah, jumlah SKS, semester, dan sifatnya.</p>
        </div>
        <button class="btn btn-icon" type="button" data-open-matakuliah
                aria-label="Tambah mata kuliah" title="Tambah mata kuliah">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"/>
            </svg>
        </button>
    </header>

    <?php if (($_GET['ditambah'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Mata kuliah berhasil ditambahkan.</p>
    <?php elseif (($_GET['diperbarui'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Mata kuliah berhasil diperbarui.</p>
    <?php elseif (($_GET['dihapus'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Mata kuliah berhasil dihapus.</p>
    <?php endif; ?>

    <?php if (!empty($errors) && $form_mode === 'hapus') : ?>
        <div class="alert alert-error" role="alert">
            <ul>
                <?php foreach ($errors as $error) : ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="GET" action="matakuliah.php" class="filter-form">
        <label class="field" for="cari-mata-kuliah">
            Cari mata kuliah
            <input id="cari-mata-kuliah" type="text" name="cari" placeholder="Kode atau nama mata kuliah"
                   value="<?= e($cari) ?>">
        </label>

        <label class="field" for="sifat-mata-kuliah">
            Sifat mata kuliah
            <select id="sifat-mata-kuliah" name="sifat">
                <option value="">Semua sifat</option>
                <?php foreach (['Wajib', 'Pilihan'] as $pilihan) : ?>
                    <option value="<?= e($pilihan) ?>" <?= $sifat === $pilihan ? 'selected' : '' ?>>
                        <?= e($pilihan) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <button type="submit" class="btn">Filter</button>
        <a href="matakuliah.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th><?= strtoupper("No") ?></th>
                    <th><?= strtoupper("Kode Mata Kuliah") ?></th>
                    <th><?= strtoupper("Nama Mata Kuliah") ?></th>
                    <th><?= strtoupper("SKS") ?></th>
                    <th><?= strtoupper("Semester") ?></th>
                    <th><?= strtoupper("Sifat") ?></th>
                    <th><?= strtoupper("Nama Prodi") ?></th>
                    <th class="text-center"><?= strtoupper("Aksi") ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_mk)) : ?>
                    <tr>
                        <td colspan="8" class="empty-state">Data mata kuliah tidak ditemukan.</td>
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
                            <td><?= e($row['nama_prodi']) ?></td>
                            <td class="text-center">
                                <div class="action-group">
                                    <button class="btn btn-reset btn-icon" type="button" data-edit-matakuliah
                                            aria-label="Edit mata kuliah <?= e($row['nama_mk']) ?>"
                                            title="Edit mata kuliah"
                                            data-kode="<?= e($row['kode_mk']) ?>"
                                            data-nama="<?= e($row['nama_mk']) ?>"
                                            data-sks="<?= e($row['sks']) ?>"
                                            data-semester="<?= e($row['semester']) ?>"
                                            data-sifat="<?= e($row['sifat']) ?>"
                                            data-prodi="<?= e($row['kode_prodi']) ?>">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                            <path d="M4 20l4.5-1 10.3-10.3a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20Z"/>
                                            <path d="m14 6 4 4"/>
                                        </svg>
                                    </button>
                                    <form method="POST" action="matakuliah.php" data-delete-matakuliah
                                          data-nama="<?= e($row['nama_mk']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf_cookie) ?>">
                                        <input type="hidden" name="form_mode" value="hapus">
                                        <input type="hidden" name="kode_mk_lama" value="<?= e($row['kode_mk']) ?>">
                                        <button class="btn btn-danger btn-icon" type="submit"
                                                aria-label="Hapus mata kuliah <?= e($row['nama_mk']) ?>"
                                                title="Hapus mata kuliah">
                                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                                <path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13M10 11v5M14 11v5"/>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<dialog class="form-dialog" id="matakuliah-dialog" aria-labelledby="form-matakuliah-title"
        aria-describedby="form-matakuliah-description">
    <form method="POST" action="matakuliah.php" class="dialog-form">
        <header class="dialog-heading">
            <div>
                <h2 id="form-matakuliah-title">Tambah mata kuliah</h2>
                <p id="form-matakuliah-description">Lengkapi data mata kuliah baru.</p>
            </div>
            <button class="dialog-close" type="button" data-close-matakuliah aria-label="Tutup form">&times;</button>
        </header>

        <?php if (!empty($errors) && $form_mode !== 'hapus') : ?>
            <div class="alert alert-error" role="alert">
                <ul>
                    <?php foreach ($errors as $error) : ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <input type="hidden" name="csrf_token" value="<?= e($csrf_cookie) ?>">
        <input id="form-mode-matakuliah" type="hidden" name="form_mode" value="<?= e($form_mode) ?>">
        <input id="kode-mk-lama" type="hidden" name="kode_mk_lama" value="<?= e($kode_mk_lama) ?>">

        <label class="field" for="kode-mk">
            Kode mata kuliah
            <input id="kode-mk" type="text" name="kode_mk" maxlength="10"
                   placeholder="Contoh: IF101" value="<?= e($kode_mk) ?>" required>
        </label>

        <label class="field" for="nama-mk">
            Nama mata kuliah
            <input id="nama-mk" type="text" name="nama_mk" maxlength="100"
                   placeholder="Contoh: Algoritma dan Pemrograman" value="<?= e($nama_mk) ?>" required>
        </label>

        <label class="field" for="sks-mk">
            SKS
            <input id="sks-mk" type="number" name="sks" min="1" max="127" step="1"
                   placeholder="Contoh: 3" value="<?= e($sks_form) ?>" required>
        </label>

        <label class="field" for="semester-mk">
            Semester
            <input id="semester-mk" type="number" name="semester" min="1" max="127" step="1"
                   placeholder="Contoh: 1" value="<?= e($semester_form) ?>" required>
        </label>

        <label class="field" for="sifat-mk">
            Sifat
            <select id="sifat-mk" name="sifat" required>
                <?php foreach ($daftar_sifat as $pilihan) : ?>
                    <option value="<?= e($pilihan) ?>" <?= $sifat_form === $pilihan ? 'selected' : '' ?>>
                        <?= e($pilihan) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="field" for="prodi-mk">
            Program studi
            <select id="prodi-mk" name="kode_prodi" required>
                <option value="">Pilih program studi</option>
                <?php foreach ($daftar_prodi as $prodi) : ?>
                    <option value="<?= e($prodi['kode_prodi']) ?>"
                            <?= $kode_prodi === $prodi['kode_prodi'] ? 'selected' : '' ?>>
                        <?= e($prodi['nama_prodi']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <div class="dialog-actions">
            <button class="btn btn-reset" type="button" data-close-matakuliah>Batal</button>
            <button class="btn" id="simpan-matakuliah" type="submit">Simpan Mata Kuliah</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('matakuliah-dialog');
        const form = dialog.querySelector('form');
        const fields = {
            mode: document.getElementById('form-mode-matakuliah'),
            kodeLama: document.getElementById('kode-mk-lama'),
            kode: document.getElementById('kode-mk'),
            nama: document.getElementById('nama-mk'),
            sks: document.getElementById('sks-mk'),
            semester: document.getElementById('semester-mk'),
            sifat: document.getElementById('sifat-mk'),
            prodi: document.getElementById('prodi-mk'),
        };
        const title = document.getElementById('form-matakuliah-title');
        const description = document.getElementById('form-matakuliah-description');
        const submit = document.getElementById('simpan-matakuliah');

        const openForm = (mode, data = {}) => {
            form.reset();
            fields.mode.value = mode;
            fields.kodeLama.value = data.kode ?? '';
            fields.kode.value = data.kode ?? '';
            fields.nama.value = data.nama ?? '';
            fields.sks.value = data.sks ?? '';
            fields.semester.value = data.semester ?? '';
            fields.sifat.value = data.sifat ?? 'Wajib';
            fields.prodi.value = data.prodi ?? '';
            title.textContent = mode === 'update' ? 'Edit mata kuliah' : 'Tambah mata kuliah';
            description.textContent = mode === 'update'
                ? 'Perbarui data mata kuliah.'
                : 'Lengkapi data mata kuliah baru.';
            submit.textContent = mode === 'update' ? 'Simpan Perubahan' : 'Simpan Mata Kuliah';
            dialog.showModal();
            fields.kode.focus();
        };

        document.querySelector('[data-open-matakuliah]').addEventListener('click', () => openForm('tambah'));
        document.querySelectorAll('[data-edit-matakuliah]').forEach((button) => {
            button.addEventListener('click', () => openForm('update', button.dataset));
        });
        document.querySelectorAll('[data-delete-matakuliah]').forEach((deleteForm) => {
            deleteForm.addEventListener('submit', (event) => {
                if (!window.confirm(`Hapus mata kuliah ${deleteForm.dataset.nama}?`)) {
                    event.preventDefault();
                }
            });
        });
        dialog.querySelectorAll('[data-close-matakuliah]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });

        <?php if (!empty($errors) && $form_mode !== 'hapus') : ?>
            openForm(
                <?= json_encode($form_mode, $json_flags) ?>,
                {
                    kode: <?= json_encode($kode_mk, $json_flags) ?>,
                    nama: <?= json_encode($nama_mk, $json_flags) ?>,
                    sks: <?= json_encode($sks_form, $json_flags) ?>,
                    semester: <?= json_encode($semester_form, $json_flags) ?>,
                    sifat: <?= json_encode($sifat_form, $json_flags) ?>,
                    prodi: <?= json_encode($kode_prodi, $json_flags) ?>,
                }
            );
            fields.kodeLama.value = <?= json_encode($kode_mk_lama, $json_flags) ?>;
        <?php endif; ?>
    })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
