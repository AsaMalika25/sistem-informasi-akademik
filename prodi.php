<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'prodi');
$can_manage_page = role_can_manage($current_user['role'], 'prodi');

$judul_halaman = 'Daftar Program Studi';
$halaman_aktif = 'prodi';
$errors = [];
$kode_prodi = '';
$nama_prodi = '';
$kode_fak = '';
$form_mode = 'tambah';
$kode_prodi_lama = '';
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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_manage($current_user, 'prodi');
    $form_mode = $_POST['form_mode'] ?? 'tambah';
    $kode_prodi_lama = strtoupper(trim($_POST['kode_prodi_lama'] ?? ''));
    $kode_prodi = strtoupper(trim($_POST['kode_prodi'] ?? ''));
    $nama_prodi = trim($_POST['nama_prodi'] ?? '');
    $kode_fak = strtoupper(trim($_POST['kode_fak'] ?? ''));
    $csrf_form = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_cookie, $csrf_form)) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    }
    if (!in_array($form_mode, ['tambah', 'update'], true)) {
        $errors[] = 'Aksi form tidak valid.';
    }
    if ($form_mode === 'update' && !preg_match('/^[A-Z0-9_-]{1,10}$/', $kode_prodi_lama)) {
        $errors[] = 'Data program studi yang akan diperbarui tidak valid.';
    }
    if (!preg_match('/^[A-Z0-9_-]{1,10}$/', $kode_prodi)) {
        $errors[] = 'Kode prodi wajib diisi, maksimal 10 karakter, dan hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.';
    }
    if ($nama_prodi === '' || strlen($nama_prodi) > 100) {
        $errors[] = 'Nama prodi wajib diisi dan maksimal 100 karakter.';
    }
    if (!preg_match('/^[A-Z0-9_-]{1,8}$/', $kode_fak)) {
        $errors[] = 'Fakultas wajib dipilih.';
    }

    if (empty($errors)) {
        try {
            if ($form_mode === 'update') {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM prodi WHERE kode_prodi = ?');
                $stmt->execute([$kode_prodi_lama]);
                if (!(int) $stmt->fetchColumn()) {
                    $errors[] = 'Data program studi yang akan diperbarui tidak ditemukan.';
                } else {
                    $stmt = $pdo->prepare('UPDATE prodi SET kode_prodi = ?, nama_prodi = ?, kode_fak = ? WHERE kode_prodi = ?');
                    $stmt->execute([$kode_prodi, $nama_prodi, $kode_fak, $kode_prodi_lama]);
                    header('Location: prodi.php?diperbarui=1');
                    exit;
                }
            } else {
                $stmt = $pdo->prepare('INSERT INTO prodi (kode_prodi, nama_prodi, kode_fak) VALUES (?, ?, ?)');
                $stmt->execute([$kode_prodi, $nama_prodi, $kode_fak]);
                header('Location: prodi.php?ditambah=1');
                exit;
            }
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? 0) === 1062) {
                $errors[] = 'Kode prodi sudah terdaftar.';
            } else {
                throw $error;
            }
        }
    }
}

// Ambil daftar fakultas untuk dropdown
$daftar_fakultas = $pdo->query("SELECT kode_fak, nama_fak FROM fakultas ORDER BY nama_fak ASC")->fetchAll();

// Gabungkan tabel PRODI dengan FAKULTAS agar nama_fak ikut tampil
$sql = "SELECT p.kode_prodi, p.nama_prodi, p.kode_fak, f.nama_fak
        FROM prodi p
        JOIN fakultas f ON f.kode_fak = p.kode_fak
        ORDER BY p.kode_prodi ASC";
$daftar_prodi = $pdo->query($sql)->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <header class="page-heading">
        <div>
            <h1>Daftar Program Studi (PRODI)</h1>
            <p class="subtitle">Menampilkan data program studi beserta fakultas induknya.</p>
        </div>
        <button class="btn btn-icon" type="button" data-open-prodi
                aria-label="Tambah program studi" title="Tambah program studi">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"/>
            </svg>
        </button>
    </header>

    <?php if (($_GET['ditambah'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Program studi berhasil ditambahkan.</p>
    <?php elseif (($_GET['diperbarui'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Program studi berhasil diperbarui.</p>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th style="text-align: center;"><?= strtoupper("No") ?></th>
                    <th><?= strtoupper("Kode Prodi") ?></th>
                    <th><?= strtoupper("Nama Prodi") ?></th>
                    <th><?= strtoupper("Nama Fakultas") ?></th>
                    <th class="text-center"><?= strtoupper("Aksi") ?></th>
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
                            <td style="text-align: center;"><?= $index + 1 ?></td>
                            <td><strong><?= e($row['kode_prodi']) ?></strong></td>
                            <td><?= e($row['nama_prodi']) ?></td>
                            <td><?= e($row['nama_fak']) ?></td>
                            <td class="text-center">
                                <button class="btn btn-reset btn-icon" type="button" data-edit-prodi
                                        aria-label="Edit program studi <?= e($row['nama_prodi']) ?>"
                                        title="Edit program studi"
                                        data-kode="<?= e($row['kode_prodi']) ?>"
                                        data-nama="<?= e($row['nama_prodi']) ?>"
                                        data-fak="<?= e($row['kode_fak']) ?>">
                                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                        <path d="M4 20l4.5-1 10.3-10.3a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20Z"/>
                                        <path d="m14 6 4 4"/>
                                    </svg>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<dialog class="form-dialog" id="prodi-dialog" aria-labelledby="form-prodi-title">
    <form method="POST" action="prodi.php" class="dialog-form">
        <header class="dialog-heading">
            <div>
                <h2 id="form-prodi-title">Tambah program studi</h2>
                <p id="form-prodi-description">Lengkapi kode, nama, dan fakultas program studi baru.</p>
            </div>
            <button class="dialog-close" type="button" data-close-prodi aria-label="Tutup form">&times;</button>
        </header>

        <?php if (!empty($errors)) : ?>
            <div class="alert alert-error" role="alert">
                <ul>
                    <?php foreach ($errors as $error) : ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <input type="hidden" name="csrf_token" value="<?= e($csrf_cookie) ?>">
        <input id="form-mode" type="hidden" name="form_mode" value="<?= e($form_mode) ?>">
        <input id="kode-prodi-lama" type="hidden" name="kode_prodi_lama" value="<?= e($kode_prodi_lama) ?>">

        <label class="field" for="kode-prodi">
            Kode prodi
            <input id="kode-prodi" type="text" name="kode_prodi" maxlength="10"
                   placeholder="Contoh: TI" value="<?= e($kode_prodi) ?>" required>
        </label>

        <label class="field" for="nama-prodi">
            Nama prodi
            <input id="nama-prodi" type="text" name="nama_prodi" maxlength="100"
                   placeholder="Contoh: Teknik Informatika"
                   value="<?= e($nama_prodi) ?>" required>
        </label>

        <label class="field" for="kode-fak">
            Fakultas
            <select id="kode-fak" name="kode_fak" required>
                <option value="">Pilih fakultas</option>
                <?php foreach ($daftar_fakultas as $fak) : ?>
                    <option value="<?= e($fak['kode_fak']) ?>" <?= $kode_fak === $fak['kode_fak'] ? 'selected' : '' ?>>
                        <?= e($fak['nama_fak']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <div class="dialog-actions">
            <button class="btn btn-reset" type="button" data-close-prodi>Batal</button>
            <button class="btn" type="submit" id="simpan-prodi">Simpan Prodi</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('prodi-dialog');
        const openButton = document.querySelector('[data-open-prodi]');
        const editButtons = document.querySelectorAll('[data-edit-prodi]');
        const closeButtons = dialog.querySelectorAll('[data-close-prodi]');
        const form = dialog.querySelector('form');
        const title = document.getElementById('form-prodi-title');
        const description = document.getElementById('form-prodi-description');
        const formMode = document.getElementById('form-mode');
        const oldCode = document.getElementById('kode-prodi-lama');
        const code = document.getElementById('kode-prodi');
        const name = document.getElementById('nama-prodi');
        const fakultas = document.getElementById('kode-fak');
        const submitButton = document.getElementById('simpan-prodi');

        const showForm = (mode, values = {}) => {
            form.reset();
            formMode.value = mode;
            oldCode.value = values.oldCode || '';
            code.value = values.code || '';
            name.value = values.name || '';
            fakultas.value = values.fakultas || '';
            title.textContent = mode === 'update' ? 'Edit program studi' : 'Tambah program studi';
            description.textContent = mode === 'update'
                ? 'Perbarui kode, nama, atau fakultas program studi.'
                : 'Lengkapi kode, nama, dan fakultas program studi baru.';
            submitButton.textContent = mode === 'update' ? 'Simpan Perubahan' : 'Simpan Prodi';
            dialog.showModal();
            code.focus();
        };

        openButton.addEventListener('click', () => showForm('tambah'));
        editButtons.forEach((button) => button.addEventListener('click', () => showForm('update', {
            oldCode: button.dataset.kode,
            code: button.dataset.kode,
            name: button.dataset.nama,
            fakultas: button.dataset.fak,
        })));
        closeButtons.forEach((button) => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });

        <?php if (!empty($errors)) : ?>
            showForm(
                <?= json_encode($form_mode, $json_flags) ?>,
                {
                    oldCode: <?= json_encode($kode_prodi_lama, $json_flags) ?>,
                    code: <?= json_encode($kode_prodi, $json_flags) ?>,
                    name: <?= json_encode($nama_prodi, $json_flags) ?>,
                    fakultas: <?= json_encode($kode_fak, $json_flags) ?>,
                }
            );
        <?php endif; ?>
    })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
