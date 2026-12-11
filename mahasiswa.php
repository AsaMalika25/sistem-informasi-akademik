<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'mahasiswa');
$can_manage_page = role_can_manage($current_user['role'], 'mahasiswa');

$judul_halaman = 'Daftar Mahasiswa';
$halaman_aktif = 'mahasiswa';
$errors = [];
$form_mode = 'tambah';
$nim_lama = '';
$akun_lama_ada = false;
$nim = '';
$nama_mhs = '';
$kode_prodi = '';
$angkatan = '';
$status_form = 'Aktif';
$email = '';
$alamat = '';
$tgl_lahir = '';
$daftar_status = ['Aktif', 'Cuti', 'Lulus', 'Nonaktif'];
$batas_angkatan = (int) date('Y') + 1;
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
    require_manage($current_user, 'mahasiswa');
    $form_mode = $_POST['form_mode'] ?? 'tambah';
    $nim_lama = trim($_POST['nim_lama'] ?? '');
    $csrf_form = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_cookie, $csrf_form)) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    }
    if (!in_array($form_mode, ['tambah', 'update', 'hapus'], true)) {
        $errors[] = 'Aksi form tidak valid.';
    }

    if ($form_mode === 'hapus') {
        if (!preg_match('/^[0-9]{1,12}$/', $nim_lama)) {
            $errors[] = 'Data mahasiswa yang akan dihapus tidak valid.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM mahasiswa WHERE nim = ? FOR UPDATE');
                $stmt->execute([$nim_lama]);
                if (!(int) $stmt->fetchColumn()) {
                    $errors[] = 'Mahasiswa yang akan dihapus tidak ditemukan.';
                    $pdo->rollBack();
                } else {
                    $stmt = $pdo->prepare("DELETE FROM users WHERE nim = ? AND role = 'mahasiswa'");
                    $stmt->execute([$nim_lama]);
                    $stmt = $pdo->prepare('DELETE FROM mahasiswa WHERE nim = ?');
                    $stmt->execute([$nim_lama]);
                    $pdo->commit();
                    header('Location: mahasiswa.php?dihapus=1');
                    exit;
                }
            } catch (PDOException $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (($error->errorInfo[1] ?? 0) === 1451) {
                    $errors[] = 'Mahasiswa tidak dapat dihapus karena masih memiliki data KRS.';
                } else {
                    throw $error;
                }
            }
        }
    } else {
        $nim = trim($_POST['nim'] ?? '');
        $nama_mhs = trim($_POST['nama_mhs'] ?? '');
        $kode_prodi = strtoupper(trim($_POST['kode_prodi'] ?? ''));
        $angkatan = trim($_POST['angkatan'] ?? '');
        $status_form = trim($_POST['status_aktif'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        $tgl_lahir = trim($_POST['tgl_lahir'] ?? '');
        $password = $_POST['password'] ?? '';
        $password_confirmation = $_POST['password_confirmation'] ?? '';

        if ($form_mode === 'update' && !preg_match('/^[0-9]{1,12}$/', $nim_lama)) {
            $errors[] = 'Data mahasiswa yang akan diperbarui tidak valid.';
        }
        if (!preg_match('/^[0-9]{1,12}$/', $nim)) {
            $errors[] = 'NIM wajib diisi, maksimal 12 angka.';
        }
        if ($form_mode === 'update' && $nim_lama !== '' && $nim !== $nim_lama) {
            $errors[] = 'NIM tidak dapat diubah karena sudah terhubung dengan akun mahasiswa.';
        }
        if ($nama_mhs === '' || strlen($nama_mhs) > 100) {
            $errors[] = 'Nama mahasiswa wajib diisi dan maksimal 100 karakter.';
        }
        if (!in_array($kode_prodi, $kode_prodi_tersedia, true)) {
            $errors[] = 'Program studi wajib dipilih.';
        }
        if (!preg_match('/^[0-9]{4}$/', $angkatan)
            || (int) $angkatan < 1901
            || (int) $angkatan > $batas_angkatan) {
            $errors[] = 'Angkatan harus berupa tahun antara 1901 dan ' . $batas_angkatan . '.';
        }
        if (!in_array($status_form, $daftar_status, true)) {
            $errors[] = 'Status mahasiswa tidak valid.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $errors[] = 'Email wajib diisi dengan format yang benar dan maksimal 100 karakter.';
        }
        if (strlen($alamat) > 200) {
            $errors[] = 'Alamat maksimal 200 karakter.';
        }
        if ($tgl_lahir !== '') {
            $tanggal = date_create_immutable($tgl_lahir);
            if (!$tanggal || $tanggal->format('Y-m-d') !== $tgl_lahir || $tgl_lahir > date('Y-m-d')) {
                $errors[] = 'Tanggal lahir tidak valid atau berada di masa depan.';
            }
        }
        if ($form_mode === 'tambah' || $password !== '' || $password_confirmation !== '') {
            if (strlen($password) < 8 || strlen($password) > 72) {
                $errors[] = 'Password wajib berisi 8 sampai 72 karakter.';
            } elseif (!hash_equals($password, $password_confirmation)) {
                $errors[] = 'Konfirmasi password tidak sama.';
            }
        }

        if ($form_mode === 'update' && preg_match('/^[0-9]{1,12}$/', $nim_lama)) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE nim = ? AND role = 'mahasiswa'");
            $stmt->execute([$nim_lama]);
            $akun_lama_ada = (bool) $stmt->fetchColumn();
            if (!$akun_lama_ada && $password === '') {
                $errors[] = 'Akun mahasiswa belum ada. Isi password untuk membuat akun saat menyimpan perubahan.';
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                if ($form_mode === 'update') {
                    $stmt = $pdo->prepare('SELECT kode_prodi, angkatan FROM mahasiswa WHERE nim = ? FOR UPDATE');
                    $stmt->execute([$nim_lama]);
                    $mahasiswa_lama = $stmt->fetch();
                    if (!$mahasiswa_lama) {
                        $errors[] = 'Mahasiswa yang akan diperbarui tidak ditemukan.';
                        $pdo->rollBack();
                    } else {
                        $stmt = $pdo->prepare('SELECT COUNT(*) FROM krs WHERE nim = ?');
                        $stmt->execute([$nim_lama]);
                        if ((int) $stmt->fetchColumn() > 0
                            && ($kode_prodi !== $mahasiswa_lama['kode_prodi'] || (int) $angkatan !== (int) $mahasiswa_lama['angkatan'])) {
                            $errors[] = 'Program studi dan angkatan tidak dapat diubah setelah mahasiswa memiliki KRS.';
                            $pdo->rollBack();
                        } else {
                            $stmt = $pdo->prepare(
                                'UPDATE mahasiswa
                                 SET nama_mhs = ?, kode_prodi = ?, angkatan = ?, status_aktif = ?,
                                     email = ?, alamat = ?, tgl_lahir = ?
                                 WHERE nim = ?'
                            );
                            $stmt->execute([
                                $nama_mhs,
                                $kode_prodi,
                                $angkatan,
                                $status_form,
                                $email,
                                $alamat !== '' ? $alamat : null,
                                $tgl_lahir !== '' ? $tgl_lahir : null,
                                $nim_lama,
                            ]);

                            if ($akun_lama_ada) {
                                if ($password !== '') {
                                    $stmt = $pdo->prepare(
                                        "UPDATE users SET password_hash = ? WHERE nim = ? AND role = 'mahasiswa'"
                                    );
                                    $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $nim_lama]);
                                }
                            } else {
                                $stmt = $pdo->prepare(
                                    'INSERT INTO users (username, password_hash, role, nim) VALUES (?, ?, ?, ?)'
                                );
                                $stmt->execute([$nim, password_hash($password, PASSWORD_DEFAULT), 'mahasiswa', $nim]);
                            }

                            $pdo->commit();
                            header('Location: mahasiswa.php?diperbarui=1');
                            exit;
                        }
                    }
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO mahasiswa (nim, nama_mhs, kode_prodi, angkatan, status_aktif, email, alamat, tgl_lahir)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $nim,
                        $nama_mhs,
                        $kode_prodi,
                        $angkatan,
                        $status_form,
                        $email,
                        $alamat !== '' ? $alamat : null,
                        $tgl_lahir !== '' ? $tgl_lahir : null,
                    ]);
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (username, password_hash, role, nim) VALUES (?, ?, ?, ?)'
                    );
                    $stmt->execute([$nim, password_hash($password, PASSWORD_DEFAULT), 'mahasiswa', $nim]);
                    $pdo->commit();
                    header('Location: mahasiswa.php?ditambah=1');
                    exit;
                }
            } catch (PDOException $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (($error->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = 'NIM, email, atau username akun sudah terdaftar.';
                } elseif (($error->errorInfo[1] ?? 0) === 1452) {
                    $errors[] = 'Program studi yang dipilih sudah tidak tersedia.';
                } else {
                    throw $error;
                }
            }
        }
    }
}

// Ambil input filter dari URL (GET) dan rapikan spasi di awal/akhir
$cari         = trim($_GET['cari'] ?? '');
$status_aktif = trim($_GET['status_aktif'] ?? '');

// Susun query secara aman menggunakan prepared statement (tanda tanya ?)
$sql = "SELECT m.nim, m.nama_mhs, m.kode_prodi, p.nama_prodi,
               m.angkatan, m.status_aktif, m.email, m.alamat, m.tgl_lahir,
               CASE WHEN u.id_user IS NULL THEN 0 ELSE 1 END AS punya_akun
        FROM mahasiswa m
        JOIN prodi p ON p.kode_prodi = m.kode_prodi
        LEFT JOIN users u ON u.nim = m.nim AND u.role = 'mahasiswa'
        WHERE 1=1";
$params = [];

if ($cari !== '') {
    $sql .= " AND (m.nim LIKE ? OR m.nama_mhs LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

if ($status_aktif !== '') {
    $sql .= " AND m.status_aktif = ?";
    $params[] = $status_aktif;
}

$sql .= " ORDER BY m.nim ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_mahasiswa = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <header class="page-heading">
        <div>
            <h1>Daftar Mahasiswa (MAHASISWA)</h1>
            <p class="subtitle">Menampilkan data mahasiswa beserta program studinya.</p>
        </div>
        <button class="btn btn-icon" type="button" data-open-mahasiswa
                aria-label="Tambah mahasiswa" title="Tambah mahasiswa">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"/>
            </svg>
        </button>
    </header>

    <?php if (($_GET['ditambah'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Mahasiswa dan akun berhasil ditambahkan.</p>
    <?php elseif (($_GET['diperbarui'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Data mahasiswa dan akun berhasil diperbarui.</p>
    <?php elseif (($_GET['dihapus'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Mahasiswa dan akun berhasil dihapus.</p>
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

    <form method="GET" action="mahasiswa.php" class="filter-form">
        <label class="field" for="cari-mahasiswa">
            Cari mahasiswa
            <input id="cari-mahasiswa" type="text" name="cari" placeholder="NIM atau nama mahasiswa"
                   value="<?= e($cari) ?>">
        </label>

        <label class="field" for="status-mahasiswa">
            Status aktif
            <select id="status-mahasiswa" name="status_aktif">
                <option value="">Semua status</option>
                <?php foreach (['Aktif', 'Cuti', 'Lulus', 'Nonaktif'] as $pilihan) : ?>
                    <option value="<?= e($pilihan) ?>" <?= $status_aktif === $pilihan ? 'selected' : '' ?>>
                        <?= e($pilihan) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <button type="submit" class="btn">Filter</button>
        <a href="mahasiswa.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap" style="width: 100%;">
        <table>
            <thead>
                <tr>
                    <th><?= strtoupper("no") ?></th>
                    <th><?= strtoupper("nim") ?></th>
                    <th><?= strtoupper("Nama Mahasiswa") ?></th>
                    <th><?= strtoupper("nama prodi") ?></th>
                    <th><?= strtoupper("angkatan") ?></th>
                    <th><?= strtoupper("email") ?></th>
                    <th><?= strtoupper("alamat") ?></th>
                    <th><?= strtoupper("tgl_lahir") ?></th>
                    <th><?= strtoupper("status") ?></th>
                    <th class="text-center"><?= strtoupper("Aksi") ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_mahasiswa)) : ?>
                    <tr>
                        <td colspan="10" class="empty-state">Data mahasiswa tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_mahasiswa as $index => $row) : ?>
                        <?php
                        $badge_class = 'badge-blue';
                        if ($row['status_aktif'] === 'Aktif') {
                            $badge_class = 'badge-green';
                        } elseif ($row['status_aktif'] === 'Cuti') {
                            $badge_class = 'badge-yellow';
                        } elseif ($row['status_aktif'] === 'Nonaktif') {
                            $badge_class = 'badge-red';
                        }
                        ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><strong><?= e($row['nim']) ?></strong></td>
                            <td><?= e($row['nama_mhs']) ?></td>
                            <td><?= e($row['kode_prodi']) ?> (<?= e($row['nama_prodi']) ?>)</td>
                            <td><?= e($row['angkatan']) ?></td>
                            <td><?= e($row['email']) ?></td>
                            <td><?= e($row['alamat'] ?? '-') ?></td>
                            <td><?= e($row['tgl_lahir'] ?? '-') ?></td>
                            <td><span class="badge <?= $badge_class ?>"><?= e($row['status_aktif']) ?></span></td>
                            <td class="text-center">
                                <div class="action-group">
                                    <button class="btn btn-reset btn-icon" type="button" data-edit-mahasiswa
                                            aria-label="Edit mahasiswa <?= e($row['nama_mhs']) ?>"
                                            title="Edit mahasiswa"
                                            data-nim="<?= e($row['nim']) ?>"
                                            data-nama="<?= e($row['nama_mhs']) ?>"
                                            data-prodi="<?= e($row['kode_prodi']) ?>"
                                            data-angkatan="<?= e($row['angkatan']) ?>"
                                            data-status="<?= e($row['status_aktif']) ?>"
                                            data-email="<?= e($row['email']) ?>"
                                            data-alamat="<?= e($row['alamat'] ?? '') ?>"
                                            data-tanggal-lahir="<?= e($row['tgl_lahir'] ?? '') ?>"
                                            data-punya-akun="<?= e($row['punya_akun']) ?>">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                            <path d="M4 20l4.5-1 10.3-10.3a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20Z"/>
                                            <path d="m14 6 4 4"/>
                                        </svg>
                                    </button>
                                    <form method="POST" action="mahasiswa.php" data-delete-mahasiswa
                                          data-nama="<?= e($row['nama_mhs']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf_cookie) ?>">
                                        <input type="hidden" name="form_mode" value="hapus">
                                        <input type="hidden" name="nim_lama" value="<?= e($row['nim']) ?>">
                                        <button class="btn btn-danger btn-icon" type="submit"
                                                aria-label="Hapus mahasiswa <?= e($row['nama_mhs']) ?>"
                                                title="Hapus mahasiswa">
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

<dialog class="form-dialog" id="mahasiswa-dialog" aria-labelledby="form-mahasiswa-title"
        aria-describedby="form-mahasiswa-description">
    <form method="POST" action="mahasiswa.php" class="dialog-form">
        <header class="dialog-heading">
            <div>
                <h2 id="form-mahasiswa-title">Tambah mahasiswa</h2>
                <p id="form-mahasiswa-description">Lengkapi data mahasiswa baru.</p>
            </div>
            <button class="dialog-close" type="button" data-close-mahasiswa aria-label="Tutup form">&times;</button>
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
        <input id="form-mode-mahasiswa" type="hidden" name="form_mode" value="<?= e($form_mode) ?>">
        <input id="nim-lama-mahasiswa" type="hidden" name="nim_lama" value="<?= e($nim_lama) ?>">

        <label class="field" for="nim-mahasiswa">
            NIM
            <input id="nim-mahasiswa" type="text" name="nim" inputmode="numeric" pattern="[0-9]+"
                   maxlength="12" placeholder="Masukkan NIM" value="<?= e($nim) ?>" required>
        </label>

        <label class="field" for="nama-mahasiswa">
            Nama mahasiswa
            <input id="nama-mahasiswa" type="text" name="nama_mhs" maxlength="100"
                   autocomplete="name" placeholder="Masukkan nama lengkap" value="<?= e($nama_mhs) ?>" required>
        </label>

        <label class="field" for="prodi-mahasiswa">
            Program studi
            <select id="prodi-mahasiswa" name="kode_prodi" required>
                <option value="">Pilih program studi</option>
                <?php foreach ($daftar_prodi as $prodi) : ?>
                    <option value="<?= e($prodi['kode_prodi']) ?>"
                            <?= $kode_prodi === $prodi['kode_prodi'] ? 'selected' : '' ?>>
                        <?= e($prodi['nama_prodi']) ?> (<?= e($prodi['kode_prodi']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="field" for="angkatan-mahasiswa">
            Angkatan
            <input id="angkatan-mahasiswa" type="number" name="angkatan" min="1901"
                   max="<?= $batas_angkatan ?>" step="1" placeholder="Contoh: <?= date('Y') ?>"
                   value="<?= e($angkatan) ?>" required>
        </label>

        <fieldset class="radio-field">
            <legend>Status</legend>
            <div class="radio-options">
                <?php foreach ($daftar_status as $status) : ?>
                    <label class="radio-option">
                        <input type="radio" name="status_aktif" value="<?= e($status) ?>"
                               <?= $status_form === $status ? 'checked' : '' ?> required>
                        <span><?= e($status) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <label class="field" for="email-mahasiswa">
            Email
            <input id="email-mahasiswa" type="email" name="email" maxlength="100"
                   autocomplete="email" placeholder="nama@contoh.com" value="<?= e($email) ?>" required>
        </label>

        <label class="field" for="alamat-mahasiswa">
            Alamat
            <textarea id="alamat-mahasiswa" name="alamat" maxlength="200" rows="3"
                      autocomplete="street-address" placeholder="Masukkan alamat mahasiswa"><?= e($alamat) ?></textarea>
        </label>

        <label class="field" for="tanggal-lahir-mahasiswa">
            Tanggal lahir
            <input id="tanggal-lahir-mahasiswa" type="date" name="tgl_lahir"
                   max="<?= date('Y-m-d') ?>" autocomplete="bday" value="<?= e($tgl_lahir) ?>">
        </label>

        <label class="field" for="password-mahasiswa">
            <span id="label-password-mahasiswa">Password awal</span>
            <input id="password-mahasiswa" type="password" name="password" minlength="8" maxlength="72"
                   autocomplete="new-password"
                   <?= $form_mode === 'tambah' || ($form_mode === 'update' && !$akun_lama_ada) ? 'required' : '' ?>>
            <small id="bantuan-password-mahasiswa" class="field-help">Minimal 8 karakter.</small>
        </label>

        <label class="field" for="konfirmasi-password-mahasiswa">
            Konfirmasi password
            <input id="konfirmasi-password-mahasiswa" type="password" name="password_confirmation"
                   minlength="8" maxlength="72" autocomplete="new-password"
                   <?= $form_mode === 'tambah' || ($form_mode === 'update' && !$akun_lama_ada) ? 'required' : '' ?>>
        </label>

        <div class="dialog-actions">
            <button class="btn btn-reset" type="button" data-close-mahasiswa>Batal</button>
            <button class="btn" id="simpan-mahasiswa" type="submit">Simpan Mahasiswa</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('mahasiswa-dialog');
        const form = dialog.querySelector('form');
        const nim = document.getElementById('nim-mahasiswa');
        const fields = {
            nim,
            nama: document.getElementById('nama-mahasiswa'),
            prodi: document.getElementById('prodi-mahasiswa'),
            angkatan: document.getElementById('angkatan-mahasiswa'),
            email: document.getElementById('email-mahasiswa'),
            alamat: document.getElementById('alamat-mahasiswa'),
            tanggalLahir: document.getElementById('tanggal-lahir-mahasiswa'),
            password: document.getElementById('password-mahasiswa'),
            konfirmasiPassword: document.getElementById('konfirmasi-password-mahasiswa'),
            mode: document.getElementById('form-mode-mahasiswa'),
            nimLama: document.getElementById('nim-lama-mahasiswa'),
        };
        const title = document.getElementById('form-mahasiswa-title');
        const description = document.getElementById('form-mahasiswa-description');
        const passwordLabel = document.getElementById('label-password-mahasiswa');
        const passwordHelp = document.getElementById('bantuan-password-mahasiswa');
        const submit = document.getElementById('simpan-mahasiswa');

        const configureForm = (mode, punyaAkun = true) => {
            const isUpdate = mode === 'update';
            const passwordRequired = !isUpdate || !punyaAkun;
            fields.mode.value = mode;
            fields.nim.readOnly = isUpdate;
            fields.password.required = passwordRequired;
            fields.konfirmasiPassword.required = passwordRequired;
            title.textContent = isUpdate ? 'Edit mahasiswa' : 'Tambah mahasiswa';
            description.textContent = !isUpdate
                ? 'Lengkapi data mahasiswa baru.'
                : punyaAkun
                    ? 'Perbarui data mahasiswa. Kosongkan password jika tidak ingin menggantinya.'
                    : 'Akun mahasiswa belum ada. Isi password untuk membuat akun saat menyimpan.';
            passwordLabel.textContent = isUpdate && punyaAkun ? 'Password baru' : 'Password awal';
            passwordHelp.textContent = passwordRequired
                ? 'Minimal 8 karakter.'
                : 'Opsional. Isi minimal 8 karakter untuk mengganti password.';
            submit.textContent = isUpdate ? 'Simpan Perubahan' : 'Simpan Mahasiswa';
        };

        const openForm = (mode, data = {}) => {
            form.reset();
            configureForm(mode, data.punyaAkun === '1');
            fields.nim.value = data.nim ?? '';
            fields.nimLama.value = data.nim ?? '';
            fields.nama.value = data.nama ?? '';
            fields.prodi.value = data.prodi ?? '';
            fields.angkatan.value = data.angkatan ?? '';
            fields.email.value = data.email ?? '';
            fields.alamat.value = data.alamat ?? '';
            fields.tanggalLahir.value = data.tanggalLahir ?? '';
            form.querySelectorAll('input[name="status_aktif"]').forEach((radio) => {
                radio.checked = radio.value === (data.status ?? 'Aktif');
            });
            dialog.showModal();
            nim.focus();
        };

        document.querySelector('[data-open-mahasiswa]').addEventListener('click', () => {
            openForm('tambah');
        });
        document.querySelectorAll('[data-edit-mahasiswa]').forEach((button) => {
            button.addEventListener('click', () => openForm('update', button.dataset));
        });
        document.querySelectorAll('[data-delete-mahasiswa]').forEach((deleteForm) => {
            deleteForm.addEventListener('submit', (event) => {
                if (!window.confirm(`Hapus mahasiswa ${deleteForm.dataset.nama} beserta akunnya?`)) {
                    event.preventDefault();
                }
            });
        });
        dialog.querySelectorAll('[data-close-mahasiswa]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });

        <?php if (!empty($errors) && $form_mode !== 'hapus') : ?>
            configureForm(<?= json_encode($form_mode) ?>, <?= $akun_lama_ada ? 'true' : 'false' ?>);
            dialog.showModal();
            nim.focus();
        <?php endif; ?>
    })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
