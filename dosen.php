<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'dosen');
$can_manage_page = role_can_manage($current_user['role'], 'dosen');

$judul_halaman = 'Daftar Dosen';
$halaman_aktif = 'dosen';
$errors = [];
$form_mode = 'tambah';
$nidn_lama = '';
$akun_lama_ada = false;
$nidn = '';
$nama_dosen = '';
$email_dosen = '';
$kode_prodi = '';
$jabatan_akademik = '';
$csrf_cookie = $_COOKIE['csrf_token'] ?? '';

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
    require_manage($current_user, 'dosen');
    $form_mode = $_POST['form_mode'] ?? 'tambah';
    $nidn_lama = trim($_POST['nidn_lama'] ?? '');
    $csrf_form = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_cookie, $csrf_form)) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    }
    if (!in_array($form_mode, ['tambah', 'update', 'hapus'], true)) {
        $errors[] = 'Aksi form tidak valid.';
    }

    if ($form_mode === 'hapus') {
        if (!preg_match('/^[0-9]{10}$/', $nidn_lama)) {
            $errors[] = 'Data dosen yang akan dihapus tidak valid.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM dosen WHERE nidn = ? FOR UPDATE');
                $stmt->execute([$nidn_lama]);
                if (!(int) $stmt->fetchColumn()) {
                    $errors[] = 'Dosen yang akan dihapus tidak ditemukan.';
                    $pdo->rollBack();
                } else {
                    $stmt = $pdo->prepare("DELETE FROM users WHERE nidn = ? AND role = 'dosen'");
                    $stmt->execute([$nidn_lama]);
                    $stmt = $pdo->prepare('DELETE FROM dosen WHERE nidn = ?');
                    $stmt->execute([$nidn_lama]);
                    $pdo->commit();
                    header('Location: dosen.php?dihapus=1');
                    exit;
                }
            } catch (PDOException $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (($error->errorInfo[1] ?? 0) === 1451) {
                    $errors[] = 'Dosen tidak dapat dihapus karena masih digunakan pada data kelas.';
                } else {
                    throw $error;
                }
            }
        }
    } else {
        $nidn = trim($_POST['nidn'] ?? '');
        $nama_dosen = trim($_POST['nama_dosen'] ?? '');
        $email_dosen = trim($_POST['email_dosen'] ?? '');
        $kode_prodi = strtoupper(trim($_POST['kode_prodi'] ?? ''));
        $jabatan_akademik = trim($_POST['jabatan_akademik'] ?? '');
        $password = $_POST['password'] ?? '';
        $password_confirmation = $_POST['password_confirmation'] ?? '';

        if ($form_mode === 'update' && !preg_match('/^[0-9]{10}$/', $nidn_lama)) {
            $errors[] = 'Data dosen yang akan diperbarui tidak valid.';
        }
        if (!preg_match('/^[0-9]{10}$/', $nidn)) {
            $errors[] = 'NIDN wajib terdiri dari 10 angka.';
        }
        if ($form_mode === 'update' && $nidn_lama !== '' && $nidn !== $nidn_lama) {
            $errors[] = 'NIDN tidak dapat diubah karena sudah terhubung dengan akun dosen.';
        }
        if ($nama_dosen === '' || strlen($nama_dosen) > 100) {
            $errors[] = 'Nama dosen wajib diisi dan maksimal 100 karakter.';
        }
        if (!filter_var($email_dosen, FILTER_VALIDATE_EMAIL) || strlen($email_dosen) > 100) {
            $errors[] = 'Email dosen wajib diisi dengan format yang benar dan maksimal 100 karakter.';
        }
        if (!in_array($kode_prodi, $kode_prodi_tersedia, true)) {
            $errors[] = 'Program studi wajib dipilih.';
        }
        if ($jabatan_akademik === '' || strlen($jabatan_akademik) > 30) {
            $errors[] = 'Jabatan akademik wajib diisi dan maksimal 30 karakter.';
        }
        if ($form_mode === 'tambah' || $password !== '' || $password_confirmation !== '') {
            if (strlen($password) < 8 || strlen($password) > 72) {
                $errors[] = 'Password wajib berisi 8 sampai 72 karakter.';
            } elseif (!hash_equals($password, $password_confirmation)) {
                $errors[] = 'Konfirmasi password tidak sama.';
            }
        }

        if ($form_mode === 'update' && preg_match('/^[0-9]{10}$/', $nidn_lama)) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE nidn = ? AND role = 'dosen'");
            $stmt->execute([$nidn_lama]);
            $akun_lama_ada = (bool) $stmt->fetchColumn();
            if (!$akun_lama_ada && $password === '') {
                $errors[] = 'Akun dosen belum ada. Isi password untuk membuat akun saat menyimpan perubahan.';
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                if ($form_mode === 'update') {
                    $stmt = $pdo->prepare('SELECT COUNT(*) FROM dosen WHERE nidn = ? FOR UPDATE');
                    $stmt->execute([$nidn_lama]);
                    if (!(int) $stmt->fetchColumn()) {
                        $errors[] = 'Dosen yang akan diperbarui tidak ditemukan.';
                        $pdo->rollBack();
                    } else {
                        $stmt = $pdo->prepare(
                            'UPDATE dosen
                             SET nama_dosen = ?, email_dosen = ?, kode_prodi = ?, jabatan_akademik = ?
                             WHERE nidn = ?'
                        );
                        $stmt->execute([$nama_dosen, $email_dosen, $kode_prodi, $jabatan_akademik, $nidn_lama]);

                        if ($akun_lama_ada) {
                            if ($password !== '') {
                                $stmt = $pdo->prepare(
                                    "UPDATE users SET password_hash = ? WHERE nidn = ? AND role = 'dosen'"
                                );
                                $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $nidn_lama]);
                            }
                        } else {
                            $stmt = $pdo->prepare(
                                'INSERT INTO users (username, password_hash, role, nidn) VALUES (?, ?, ?, ?)'
                            );
                            $stmt->execute([
                                $nidn_lama,
                                password_hash($password, PASSWORD_DEFAULT),
                                'dosen',
                                $nidn_lama,
                            ]);
                        }

                        $pdo->commit();
                        header('Location: dosen.php?diperbarui=1');
                        exit;
                    }
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO dosen (nidn, nama_dosen, email_dosen, kode_prodi, jabatan_akademik)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([$nidn, $nama_dosen, $email_dosen, $kode_prodi, $jabatan_akademik]);

                    $stmt = $pdo->prepare(
                        'INSERT INTO users (username, password_hash, role, nidn) VALUES (?, ?, ?, ?)'
                    );
                    $stmt->execute([$nidn, password_hash($password, PASSWORD_DEFAULT), 'dosen', $nidn]);

                    $pdo->commit();
                    header('Location: dosen.php?ditambah=1');
                    exit;
                }
            } catch (PDOException $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_number = $error->errorInfo[1] ?? 0;
                if ($error_number === 1062) {
                    $errors[] = 'NIDN, email dosen, atau username akun sudah terdaftar.';
                } elseif ($error_number === 1452) {
                    $errors[] = 'Program studi yang dipilih sudah tidak tersedia.';
                } else {
                    throw $error;
                }
            }
        }
    }
}

$cari = trim($_GET['cari'] ?? '');

$sql = "SELECT d.nidn, d.nama_dosen, d.email_dosen, d.kode_prodi,
               p.nama_prodi, d.jabatan_akademik,
               EXISTS(
                   SELECT 1 FROM users u WHERE u.nidn = d.nidn AND u.role = 'dosen'
               ) AS punya_akun
        FROM dosen d
        JOIN prodi p ON p.kode_prodi = d.kode_prodi
        WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (d.nidn LIKE ? OR d.nama_dosen LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

$sql .= " ORDER BY d.nidn ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_dosen = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <header class="page-heading">
        <div>
            <h1>Daftar Dosen (DOSEN)</h1>
            <p class="subtitle">Menampilkan data dosen beserta program studi dan jabatan akademiknya.</p>
        </div>
        <button class="btn btn-icon" type="button" data-open-dosen
                aria-label="Tambah dosen" title="Tambah dosen">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"/>
            </svg>
        </button>
    </header>

    <?php if (($_GET['ditambah'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Data dosen dan akun berhasil ditambahkan.</p>
    <?php elseif (($_GET['diperbarui'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Data dosen berhasil diperbarui.</p>
    <?php elseif (($_GET['dihapus'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Data dosen dan akun berhasil dihapus.</p>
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

    <form method="GET" action="dosen.php" class="filter-form">
        <label class="field" for="cari-dosen">
            Cari dosen
            <input id="cari-dosen" type="text" name="cari" placeholder="NIDN atau nama dosen"
                   value="<?= e($cari) ?>">
        </label>
        <button type="submit" class="btn">Cari</button>
        <a href="dosen.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th><?= strtoupper("No") ?></th>
                    <th><?= strtoupper("nidn") ?></th>
                    <th><?= strtoupper("nama dosen") ?></th>
                    <th><?= strtoupper("email dosen") ?></th>
                    <th><?= strtoupper("nama prodi") ?></th>
                    <th><?= strtoupper("jabatan akademik") ?></th>
                    <th class="text-center"><?= strtoupper("aksi") ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_dosen)) : ?>
                    <tr>
                        <td colspan="7" class="empty-state">Data dosen tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_dosen as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['nidn']) ?></strong></td>
                            <td><?= e($row['nama_dosen']) ?></td>
                            <td><?= e($row['email_dosen']) ?></td>
                            <td><?= e($row['kode_prodi']) ?> (<?= e($row['nama_prodi']) ?>)</td>
                            <td><?= e($row['jabatan_akademik'] ?? '-') ?></td>
                            <td class="text-center">
                                <div class="action-group">
                                    <button class="btn btn-reset btn-icon" type="button" data-edit-dosen
                                            aria-label="Edit dosen <?= e($row['nama_dosen']) ?>"
                                            title="Edit dosen"
                                            data-nidn="<?= e($row['nidn']) ?>"
                                            data-nama="<?= e($row['nama_dosen']) ?>"
                                            data-email="<?= e($row['email_dosen']) ?>"
                                            data-prodi="<?= e($row['kode_prodi']) ?>"
                                            data-jabatan="<?= e($row['jabatan_akademik'] ?? '') ?>"
                                            data-punya-akun="<?= e($row['punya_akun']) ?>">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                            <path d="M4 20l4.5-1 10.3-10.3a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20Z"/>
                                            <path d="m14 6 4 4"/>
                                        </svg>
                                    </button>
                                    <form method="POST" action="dosen.php" data-delete-dosen
                                          data-nama="<?= e($row['nama_dosen']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf_cookie) ?>">
                                        <input type="hidden" name="form_mode" value="hapus">
                                        <input type="hidden" name="nidn_lama" value="<?= e($row['nidn']) ?>">
                                        <button class="btn btn-danger btn-icon" type="submit"
                                                aria-label="Hapus dosen <?= e($row['nama_dosen']) ?>"
                                                title="Hapus dosen">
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

<dialog class="form-dialog" id="dosen-dialog" aria-labelledby="form-dosen-title"
        aria-describedby="form-dosen-description">
    <form method="POST" action="dosen.php" class="dialog-form">
        <header class="dialog-heading">
            <div>
                <h2 id="form-dosen-title">Tambah dosen</h2>
                <p id="form-dosen-description">Lengkapi data dosen dan password akun.</p>
            </div>
            <button class="dialog-close" type="button" data-close-dosen aria-label="Tutup form">&times;</button>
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
        <input id="form-mode-dosen" type="hidden" name="form_mode" value="<?= e($form_mode) ?>">
        <input id="nidn-lama-dosen" type="hidden" name="nidn_lama" value="<?= e($nidn_lama) ?>">

        <label class="field" for="nidn-dosen">
            NIDN
            <input id="nidn-dosen" type="text" name="nidn" inputmode="numeric" pattern="[0-9]{10}"
                   maxlength="10" placeholder="Masukkan 10 angka NIDN" value="<?= e($nidn) ?>" required>
        </label>

        <label class="field" for="nama-dosen">
            Nama dosen
            <input id="nama-dosen" type="text" name="nama_dosen" maxlength="100"
                   autocomplete="name" placeholder="Masukkan nama lengkap" value="<?= e($nama_dosen) ?>" required>
        </label>

        <label class="field" for="email-dosen">
            Email dosen
            <input id="email-dosen" type="email" name="email_dosen" maxlength="100"
                   autocomplete="email" placeholder="nama@contoh.com" value="<?= e($email_dosen) ?>" required>
        </label>

        <label class="field" for="prodi-dosen">
            Program studi
            <select id="prodi-dosen" name="kode_prodi" required>
                <option value="">Pilih program studi</option>
                <?php foreach ($daftar_prodi as $prodi) : ?>
                    <option value="<?= e($prodi['kode_prodi']) ?>"
                            <?= $kode_prodi === $prodi['kode_prodi'] ? 'selected' : '' ?>>
                        <?= e($prodi['nama_prodi']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="field" for="jabatan-dosen">
            Jabatan akademik
            <input id="jabatan-dosen" type="text" name="jabatan_akademik" maxlength="30"
                   placeholder="Contoh: Lektor" value="<?= e($jabatan_akademik) ?>" required>
        </label>

        <label class="field" for="password-dosen">
            <span id="label-password-dosen">Password akun</span>
            <input id="password-dosen" type="password" name="password" minlength="8" maxlength="72"
                   autocomplete="new-password"
                   <?= $form_mode === 'tambah' || ($form_mode === 'update' && !$akun_lama_ada) ? 'required' : '' ?>>
            <small id="bantuan-password-dosen" class="field-help">Minimal 8 karakter. Username akun menggunakan NIDN.</small>
        </label>

        <label class="field" for="konfirmasi-password-dosen">
            Konfirmasi password
            <input id="konfirmasi-password-dosen" type="password" name="password_confirmation"
                   minlength="8" maxlength="72" autocomplete="new-password"
                   <?= $form_mode === 'tambah' || ($form_mode === 'update' && !$akun_lama_ada) ? 'required' : '' ?>>
        </label>

        <div class="dialog-actions">
            <button class="btn btn-reset" type="button" data-close-dosen>Batal</button>
            <button class="btn" id="simpan-dosen" type="submit">Simpan Dosen</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('dosen-dialog');
        const form = dialog.querySelector('form');
        const fields = {
            mode: document.getElementById('form-mode-dosen'),
            nidnLama: document.getElementById('nidn-lama-dosen'),
            nidn: document.getElementById('nidn-dosen'),
            nama: document.getElementById('nama-dosen'),
            email: document.getElementById('email-dosen'),
            prodi: document.getElementById('prodi-dosen'),
            jabatan: document.getElementById('jabatan-dosen'),
            password: document.getElementById('password-dosen'),
            konfirmasiPassword: document.getElementById('konfirmasi-password-dosen'),
        };
        const title = document.getElementById('form-dosen-title');
        const description = document.getElementById('form-dosen-description');
        const passwordLabel = document.getElementById('label-password-dosen');
        const passwordHelp = document.getElementById('bantuan-password-dosen');
        const submit = document.getElementById('simpan-dosen');

        const configureForm = (mode, punyaAkun = true) => {
            const isUpdate = mode === 'update';
            const passwordRequired = !isUpdate || !punyaAkun;
            fields.mode.value = mode;
            fields.nidn.readOnly = isUpdate;
            fields.password.required = passwordRequired;
            fields.konfirmasiPassword.required = passwordRequired;
            title.textContent = isUpdate ? 'Edit dosen' : 'Tambah dosen';
            description.textContent = !isUpdate
                ? 'Lengkapi data dosen dan password akun.'
                : punyaAkun
                    ? 'Perbarui data dosen. Kosongkan password jika tidak ingin menggantinya.'
                    : 'Akun dosen belum ada. Isi password untuk membuat akun saat menyimpan.';
            passwordLabel.textContent = isUpdate && punyaAkun ? 'Password baru' : 'Password akun';
            passwordHelp.textContent = passwordRequired
                ? 'Minimal 8 karakter. Username akun menggunakan NIDN.'
                : 'Opsional. Isi minimal 8 karakter untuk mengganti password.';
            submit.textContent = isUpdate ? 'Simpan Perubahan' : 'Simpan Dosen';
        };

        const openForm = (mode, data = {}) => {
            form.reset();
            configureForm(mode, data.punyaAkun === '1');
            fields.nidn.value = data.nidn ?? '';
            fields.nidnLama.value = data.nidn ?? '';
            fields.nama.value = data.nama ?? '';
            fields.email.value = data.email ?? '';
            fields.prodi.value = data.prodi ?? '';
            fields.jabatan.value = data.jabatan ?? '';
            dialog.showModal();
            fields.nidn.focus();
        };

        document.querySelector('[data-open-dosen]').addEventListener('click', () => {
            openForm('tambah');
        });
        document.querySelectorAll('[data-edit-dosen]').forEach((button) => {
            button.addEventListener('click', () => openForm('update', button.dataset));
        });
        document.querySelectorAll('[data-delete-dosen]').forEach((deleteForm) => {
            deleteForm.addEventListener('submit', (event) => {
                if (!window.confirm(`Hapus dosen ${deleteForm.dataset.nama} beserta akunnya?`)) {
                    event.preventDefault();
                }
            });
        });
        dialog.querySelectorAll('[data-close-dosen]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });

        <?php if (!empty($errors) && $form_mode !== 'hapus') : ?>
            configureForm(<?= json_encode($form_mode) ?>, <?= $akun_lama_ada ? 'true' : 'false' ?>);
            dialog.showModal();
            fields.nidn.focus();
        <?php endif; ?>
    })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
