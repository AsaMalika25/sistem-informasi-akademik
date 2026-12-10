<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'fakultas');
$can_manage_page = role_can_manage($current_user['role'], 'fakultas');

$judul_halaman = 'Daftar Fakultas';
$halaman_aktif = 'fakultas';
$errors = [];
$kode_fak = '';
$nama_fak = '';
$form_mode = 'tambah';
$kode_fak_lama = '';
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
    require_manage($current_user, 'fakultas');
    $form_mode = $_POST['form_mode'] ?? 'tambah';
    $kode_fak_lama = strtoupper(trim($_POST['kode_fak_lama'] ?? ''));
    $kode_fak = strtoupper(trim($_POST['kode_fak'] ?? ''));
    $nama_fak = trim($_POST['nama_fak'] ?? '');
    $csrf_form = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_cookie, $csrf_form)) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    }
    if (!in_array($form_mode, ['tambah', 'update'], true)) {
        $errors[] = 'Aksi form tidak valid.';
    }
    if ($form_mode === 'update' && !preg_match('/^[A-Z0-9_-]{1,8}$/', $kode_fak_lama)) {
        $errors[] = 'Data fakultas yang akan diperbarui tidak valid.';
    }
    if (!preg_match('/^[A-Z0-9_-]{1,8}$/', $kode_fak)) {
        $errors[] = 'Kode fakultas wajib diisi, maksimal 8 karakter, dan hanya boleh berisi huruf, angka, garis bawah, atau tanda hubung.';
    }
    if ($nama_fak === '' || strlen($nama_fak) > 100) {
        $errors[] = 'Nama fakultas wajib diisi dan maksimal 100 karakter.';
    }

    if (empty($errors)) {
        try {
            if ($form_mode === 'update') {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM fakultas WHERE kode_fak = ?');
                $stmt->execute([$kode_fak_lama]);
                if (!(int) $stmt->fetchColumn()) {
                    $errors[] = 'Data fakultas yang akan diperbarui tidak ditemukan.';
                } else {
                    $stmt = $pdo->prepare('UPDATE fakultas SET kode_fak = ?, nama_fak = ? WHERE kode_fak = ?');
                    $stmt->execute([$kode_fak, $nama_fak, $kode_fak_lama]);
                    header('Location: fakultas.php?diperbarui=1');
                    exit;
                }
            } else {
                $stmt = $pdo->prepare('INSERT INTO fakultas (kode_fak, nama_fak) VALUES (?, ?)');
                $stmt->execute([$kode_fak, $nama_fak]);
                header('Location: fakultas.php?ditambah=1');
                exit;
            }
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? 0) === 1062) {
                $errors[] = 'Kode atau nama fakultas sudah terdaftar.';
            } else {
                throw $error;
            }
        }
    }
}

// Ambil seluruh data dari tabel FAKULTAS
$stmt = $pdo->query("SELECT kode_fak, nama_fak FROM fakultas ORDER BY kode_fak ASC");
$daftar_fakultas = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <header class="page-heading">
        <div>
            <h1>Daftar Fakultas (FAKULTAS)</h1>
            <p class="subtitle">Menampilkan data kode dan nama fakultas.</p>
        </div>
        <button class="btn btn-icon" type="button" data-open-fakultas
                aria-label="Tambah fakultas" title="Tambah fakultas">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"/>
            </svg>
        </button>
    </header>

    <?php if (($_GET['ditambah'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Fakultas berhasil ditambahkan.</p>
    <?php elseif (($_GET['diperbarui'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Fakultas berhasil diperbarui.</p>
    <?php endif; ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th style="text-align: center;"><?= strtoupper("No") ?></th>
                    <th><?= strtoupper("Kode Prodi") ?></th>
                    <th><?= strtoupper("Nama Fakultas") ?></th>
                    <th class="text-center"><?= strtoupper("Aksi") ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_fakultas)) : ?>
                    <tr>
                        <td colspan="4" class="empty-state">Belum ada data fakultas.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_fakultas as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['kode_fak']) ?></strong></td>
                            <td><?= e($row['nama_fak']) ?></td>
                            <td style="text-align: center;">
                                <button class="btn btn-reset btn-icon" type="button" data-edit-fakultas
                                        aria-label="Edit fakultas <?= e($row['nama_fak']) ?>"
                                        title="Edit fakultas"
                                        data-kode="<?= e($row['kode_fak']) ?>"
                                        data-nama="<?= e($row['nama_fak']) ?>">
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

<dialog class="form-dialog" id="fakultas-dialog" aria-labelledby="form-fakultas-title">
    <form method="POST" action="fakultas.php" class="dialog-form">
        <header class="dialog-heading">
            <div>
                <h2 id="form-fakultas-title">Tambah fakultas</h2>
                <p id="form-fakultas-description">Lengkapi kode dan nama fakultas baru.</p>
            </div>
            <button class="dialog-close" type="button" data-close-fakultas aria-label="Tutup form">&times;</button>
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
        <input id="kode-fakultas-lama" type="hidden" name="kode_fak_lama" value="<?= e($kode_fak_lama) ?>">

        <label class="field" for="kode-fakultas">
            Kode fakultas
            <input id="kode-fakultas" type="text" name="kode_fak" maxlength="8"
                   placeholder="Contoh: FTII" value="<?= e($kode_fak) ?>" required>
        </label>

        <label class="field" for="nama-fakultas">
            Nama fakultas
            <input id="nama-fakultas" type="text" name="nama_fak" maxlength="100"
                   placeholder="Contoh: Fakultas Teknologi Industri dan Informatika"
                   value="<?= e($nama_fak) ?>" required>
        </label>

        <div class="dialog-actions">
            <button class="btn btn-reset" type="button" data-close-fakultas>Batal</button>
            <button class="btn" type="submit" id="simpan-fakultas">Simpan Fakultas</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('fakultas-dialog');
        const openButton = document.querySelector('[data-open-fakultas]');
        const editButtons = document.querySelectorAll('[data-edit-fakultas]');
        const closeButtons = dialog.querySelectorAll('[data-close-fakultas]');
        const form = dialog.querySelector('form');
        const title = document.getElementById('form-fakultas-title');
        const description = document.getElementById('form-fakultas-description');
        const formMode = document.getElementById('form-mode');
        const oldCode = document.getElementById('kode-fakultas-lama');
        const code = document.getElementById('kode-fakultas');
        const name = document.getElementById('nama-fakultas');
        const submitButton = document.getElementById('simpan-fakultas');

        const showForm = (mode, values = {}) => {
            form.reset();
            formMode.value = mode;
            oldCode.value = values.oldCode || '';
            code.value = values.code || '';
            name.value = values.name || '';
            title.textContent = mode === 'update' ? 'Edit fakultas' : 'Tambah fakultas';
            description.textContent = mode === 'update'
                ? 'Perbarui kode atau nama fakultas.'
                : 'Lengkapi kode dan nama fakultas baru.';
            submitButton.textContent = mode === 'update' ? 'Simpan Perubahan' : 'Simpan Fakultas';
            dialog.showModal();
            code.focus();
        };

        openButton.addEventListener('click', () => showForm('tambah'));
        editButtons.forEach((button) => button.addEventListener('click', () => showForm('update', {
            oldCode: button.dataset.kode,
            code: button.dataset.kode,
            name: button.dataset.nama,
        })));
        closeButtons.forEach((button) => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });

        <?php if (!empty($errors)) : ?>
            showForm(
                <?= json_encode($form_mode, $json_flags) ?>,
                {
                    oldCode: <?= json_encode($kode_fak_lama, $json_flags) ?>,
                    code: <?= json_encode($kode_fak, $json_flags) ?>,
                    name: <?= json_encode($nama_fak, $json_flags) ?>,
                }
            );
        <?php endif; ?>
    })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
