<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
$current_user = require_page_access($pdo, 'kelas');
$can_manage_page = role_can_manage($current_user['role'], 'kelas');

$judul_halaman = 'Daftar Kelas';
$halaman_aktif = 'kelas';
$errors = [];
$form_mode = 'tambah';
$id_kelas_lama = '';
$kode_mk = '';
$nidn = '';
$periode_form = '';
$label_kelas = '';
$hari = '';
$jam_mulai = '';
$jam_selesai = '';
$ruang = '';
$kuota_form = '';
$daftar_hari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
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

$daftar_mata_kuliah = $pdo->query(
    'SELECT kode_mk, nama_mk FROM mata_kuliah ORDER BY nama_mk ASC'
)->fetchAll();
$kode_mk_tersedia = array_column($daftar_mata_kuliah, 'kode_mk');
$daftar_dosen = $pdo->query('SELECT nidn, nama_dosen FROM dosen ORDER BY nama_dosen ASC')->fetchAll();
$nidn_tersedia = array_column($daftar_dosen, 'nidn');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require_manage($current_user, 'kelas');
    $form_mode = $_POST['form_mode'] ?? 'tambah';
    $id_kelas_lama = trim($_POST['id_kelas_lama'] ?? '');
    $csrf_form = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_cookie, $csrf_form)) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    }
    if (!in_array($form_mode, ['tambah', 'update', 'hapus'], true)) {
        $errors[] = 'Aksi form tidak valid.';
    }

    if ($form_mode === 'hapus') {
        if (!preg_match('/^[1-9][0-9]*$/', $id_kelas_lama)) {
            $errors[] = 'Data kelas yang akan dihapus tidak valid.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare('DELETE FROM kelas WHERE id_kelas = ?');
                $stmt->execute([(int) $id_kelas_lama]);
                if ($stmt->rowCount() === 0) {
                    $errors[] = 'Kelas yang akan dihapus tidak ditemukan.';
                } else {
                    header('Location: kelas.php?dihapus=1');
                    exit;
                }
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? 0) === 1451) {
                    $errors[] = 'Kelas tidak dapat dihapus karena sudah memiliki data KRS atau nilai.';
                } else {
                    throw $error;
                }
            }
        }
    } else {
        $kode_mk = strtoupper(trim($_POST['kode_mk'] ?? ''));
        $nidn = trim($_POST['nidn'] ?? '');
        $periode_form = trim($_POST['periode'] ?? '');
        $label_kelas = strtoupper(trim($_POST['label'] ?? ''));
        $hari = ucfirst(strtolower(trim($_POST['hari'] ?? '')));
        $jam_mulai = trim($_POST['jam_mulai'] ?? '');
        $jam_selesai = trim($_POST['jam_selesai'] ?? '');
        $ruang = trim($_POST['ruang'] ?? '');
        $kuota_form = trim($_POST['kuota'] ?? '');

        if ($form_mode === 'update' && !preg_match('/^[1-9][0-9]*$/', $id_kelas_lama)) {
            $errors[] = 'Data kelas yang akan diperbarui tidak valid.';
        }
        if (!in_array($kode_mk, $kode_mk_tersedia, true)) {
            $errors[] = 'Mata kuliah wajib dipilih.';
        }
        if (!in_array($nidn, $nidn_tersedia, true)) {
            $errors[] = 'Dosen wajib dipilih.';
        }
        if ($periode_form === '' || strlen($periode_form) > 8) {
            $errors[] = 'Periode wajib diisi dan maksimal 8 karakter.';
        }
        if ($label_kelas === '' || strlen($label_kelas) > 5) {
            $errors[] = 'Label kelas wajib diisi dan maksimal 5 karakter.';
        }
        if (!in_array($hari, $daftar_hari, true)) {
            $errors[] = 'Hari harus diisi dengan Senin sampai Sabtu.';
        }
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $jam_mulai)) {
            $errors[] = 'Jam mulai tidak valid.';
        }
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $jam_selesai)) {
            $errors[] = 'Jam selesai tidak valid.';
        } elseif ($jam_mulai !== '' && $jam_selesai <= $jam_mulai) {
            $errors[] = 'Jam selesai harus lebih besar dari jam mulai.';
        }
        if ($ruang === '' || strlen($ruang) > 20) {
            $errors[] = 'Ruang wajib diisi dan maksimal 20 karakter.';
        }
        if (!preg_match('/^[0-9]+$/', $kuota_form)
            || (int) $kuota_form < 1
            || (int) $kuota_form > 32767) {
            $errors[] = 'Kuota harus berupa bilangan bulat antara 1 dan 32767.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                if ($form_mode === 'update') {
                    $stmt = $pdo->prepare('SELECT kode_mk, periode, label FROM kelas WHERE id_kelas = ? FOR UPDATE');
                    $stmt->execute([(int) $id_kelas_lama]);
                    $kelas_lama = $stmt->fetch();
                    if (!$kelas_lama) {
                        $errors[] = 'Kelas yang akan diperbarui tidak ditemukan.';
                        $pdo->rollBack();
                    } else {
                        $stmt = $pdo->prepare(
                            "SELECT COUNT(*) AS peserta, SUM(status_ambil = 'Disetujui') AS disetujui
                             FROM krs WHERE id_kelas = ? AND status_ambil <> 'Batal'"
                        );
                        $stmt->execute([(int) $id_kelas_lama]);
                        $jumlah = $stmt->fetch();
                        $jumlah_peserta = (int) $jumlah['peserta'];
                        $jumlah_disetujui = (int) $jumlah['disetujui'];

                        if ($jumlah_peserta > 0 && ($kode_mk !== $kelas_lama['kode_mk']
                            || $periode_form !== $kelas_lama['periode'] || $label_kelas !== $kelas_lama['label'])) {
                            $errors[] = 'Mata kuliah, periode, dan label kelas tidak dapat diubah setelah KRS diambil.';
                            $pdo->rollBack();
                        } elseif ((int) $kuota_form < $jumlah_peserta) {
                            $errors[] = 'Kuota tidak boleh lebih kecil dari jumlah mahasiswa yang sudah mengambil kelas.';
                            $pdo->rollBack();
                        } else {
                            $stmt = $pdo->prepare(
                                'UPDATE kelas
                                 SET kode_mk = ?, nidn = ?, periode = ?, label = ?, hari = ?,
                                     jam_mulai = ?, jam_selesai = ?, ruang = ?, kuota = ?, sisa_kuota = ?
                                 WHERE id_kelas = ?'
                            );
                            $stmt->execute([
                                $kode_mk,
                                $nidn,
                                $periode_form,
                                $label_kelas,
                                $hari,
                                $jam_mulai,
                                $jam_selesai,
                                $ruang,
                                (int) $kuota_form,
                                (int) $kuota_form - $jumlah_disetujui,
                                (int) $id_kelas_lama,
                            ]);
                            $pdo->commit();
                            header('Location: kelas.php?diperbarui=1');
                            exit;
                        }
                    }
                } else {
                    $stmt = $pdo->query(
                        'SELECT id_kelas FROM kelas ORDER BY id_kelas DESC LIMIT 1 FOR UPDATE'
                    );
                    $id_kelas_baru = ((int) $stmt->fetchColumn()) + 1;
                    if ($id_kelas_baru > 2147483647) {
                        $errors[] = 'ID kelas sudah mencapai batas maksimum database.';
                        $pdo->rollBack();
                    } else {
                        $stmt = $pdo->prepare(
                            'INSERT INTO kelas
                             (id_kelas, kode_mk, nidn, periode, label, hari, jam_mulai, jam_selesai, ruang, kuota, sisa_kuota)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                        );
                        $stmt->execute([
                            $id_kelas_baru,
                            $kode_mk,
                            $nidn,
                            $periode_form,
                            $label_kelas,
                            $hari,
                            $jam_mulai,
                            $jam_selesai,
                            $ruang,
                            (int) $kuota_form,
                            (int) $kuota_form,
                        ]);
                        $pdo->commit();
                        header('Location: kelas.php?ditambah=1');
                        exit;
                    }
                }
            } catch (PDOException $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_number = $error->errorInfo[1] ?? 0;
                if ($error_number === 1062) {
                    $errors[] = 'Kelas dengan mata kuliah, periode, dan label tersebut sudah terdaftar.';
                } elseif ($error_number === 1452) {
                    $errors[] = 'Mata kuliah atau dosen yang dipilih sudah tidak tersedia.';
                } elseif ($error_number === 3819) {
                    $errors[] = 'Hari, jam, atau kuota kelas tidak memenuhi aturan database.';
                } else {
                    throw $error;
                }
            }
        }
    }
}

$periode = trim($_GET['periode'] ?? '');
$cari    = trim($_GET['cari'] ?? '');

// Ambil daftar periode yang tersedia untuk pilihan dropdown
$daftar_periode = $pdo->query("SELECT DISTINCT periode FROM kelas ORDER BY periode DESC")
                      ->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT k.id_kelas, k.kode_mk, mk.nama_mk, k.nidn, d.nama_dosen,
               k.periode, k.label, k.hari, k.jam_mulai, k.jam_selesai,
               k.ruang, k.kuota,
               GREATEST(k.kuota - (
                   SELECT COUNT(*) FROM krs r
                   WHERE r.id_kelas = k.id_kelas AND r.status_ambil <> 'Batal'
               ), 0) AS sisa_kuota
        FROM kelas k
        JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
        JOIN dosen d ON d.nidn = k.nidn
        WHERE 1=1";
$params = [];

if ($periode !== '') {
    $sql .= " AND k.periode = ?";
    $params[] = $periode;
}

if ($cari !== '') {
    $sql .= " AND (k.id_kelas LIKE ? OR mk.nama_mk LIKE ? OR d.nama_dosen LIKE ?)";
    $kata_kunci = '%' . $cari . '%';
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
    $params[] = $kata_kunci;
}

$sql .= " ORDER BY k.periode DESC, k.id_kelas ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_kelas = $stmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
    <header class="page-heading">
        <div>
            <h1>Daftar Kelas (KELAS)</h1>
            <p class="subtitle">Menampilkan jadwal kelas, mata kuliah, dosen pengampu, dan sisa kuota.</p>
        </div>
        <button class="btn btn-icon" type="button" data-open-kelas
                aria-label="Tambah kelas" title="Tambah kelas">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5v14M5 12h14"/>
            </svg>
        </button>
    </header>

    <?php if (($_GET['ditambah'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Kelas berhasil ditambahkan.</p>
    <?php elseif (($_GET['diperbarui'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Kelas berhasil diperbarui.</p>
    <?php elseif (($_GET['dihapus'] ?? '') === '1') : ?>
        <p class="alert alert-success" role="status">Kelas berhasil dihapus.</p>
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

    <form method="GET" action="kelas.php" class="filter-form">
        <label class="field" for="cari-kelas">
            Cari kelas
            <input id="cari-kelas" type="text" name="cari" placeholder="ID kelas, mata kuliah, atau dosen"
                   value="<?= e($cari) ?>">
        </label>

        <label class="field" for="periode-kelas">
            Periode
            <select id="periode-kelas" name="periode">
                <option value="">Semua periode</option>
                <?php foreach ($daftar_periode as $p) : ?>
                    <option value="<?= e($p) ?>" <?= $periode === $p ? 'selected' : '' ?>>
                        <?= e($p) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <button type="submit" class="btn">Filter</button>
        <a href="kelas.php" class="btn btn-reset">Reset</a>
    </form>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th><?= strtoupper("No") ?></th>
                    <th><?= strtoupper("Nama Mata Kuliah") ?></th>
                    <th><?= strtoupper("Nama Dosen") ?></th>
                    <th><?= strtoupper("Periode") ?></th>
                    <th><?= strtoupper("Kelas") ?></th>
                    <th><?= strtoupper("Hari") ?></th>
                    <th><?= strtoupper("Jam Mulai") ?></th>
                    <th><?= strtoupper("Jam Selesai") ?></th>
                    <th><?= strtoupper("Kuota") ?></th>
                    <th><?= strtoupper("Sisa Kuota") ?></th>
                    <th class="text-center"><?= strtoupper("Aksi") ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($daftar_kelas)) : ?>
                    <tr>
                        <td colspan="11" class="empty-state">Data kelas tidak ditemukan.</td>
                    </tr>
                <?php else : ?>
                    <?php foreach ($daftar_kelas as $index => $row) : ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= e($row['nama_mk']) ?></td>
                            <td><?= e($row['nama_dosen']) ?></td>
                            <td><?= e($row['periode']) ?></td>
                            <td style="text-align: center;"><?= e($row['label']) ?></td>
                            <td><?= e($row['hari']) ?></td>
                            <td><?= e(substr($row['jam_mulai'], 0, 5)) ?></td>
                            <td><?= e(substr($row['jam_selesai'], 0, 5)) ?></td>
                            <td style="text-align: center;"><?= e($row['kuota']) ?></td>
                            <td style="text-align: center;">
                                <span class="badge <?= (int)$row['sisa_kuota'] > 0 ? 'badge-green' : 'badge-red' ?>" style="text-align: center;">
                                    <?= e($row['sisa_kuota']) ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <div class="action-group">
                                    <button class="btn btn-reset btn-icon" type="button" data-edit-kelas
                                            aria-label="Edit kelas <?= e($row['nama_mk']) ?> <?= e($row['label']) ?>"
                                            title="Edit kelas"
                                            data-id="<?= e($row['id_kelas']) ?>"
                                            data-mata-kuliah="<?= e($row['kode_mk']) ?>"
                                            data-dosen="<?= e($row['nidn']) ?>"
                                            data-periode="<?= e($row['periode']) ?>"
                                            data-label="<?= e($row['label']) ?>"
                                            data-hari="<?= e($row['hari']) ?>"
                                            data-jam-mulai="<?= e(substr($row['jam_mulai'], 0, 5)) ?>"
                                            data-jam-selesai="<?= e(substr($row['jam_selesai'], 0, 5)) ?>"
                                            data-ruang="<?= e($row['ruang']) ?>"
                                            data-kuota="<?= e($row['kuota']) ?>">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                            <path d="M4 20l4.5-1 10.3-10.3a2.5 2.5 0 0 0-3.5-3.5L5 15.5 4 20Z"/>
                                            <path d="m14 6 4 4"/>
                                        </svg>
                                    </button>
                                    <form method="POST" action="kelas.php" data-delete-kelas
                                          data-nama="<?= e($row['nama_mk']) ?> <?= e($row['label']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf_cookie) ?>">
                                        <input type="hidden" name="form_mode" value="hapus">
                                        <input type="hidden" name="id_kelas_lama" value="<?= e($row['id_kelas']) ?>">
                                        <button class="btn btn-danger btn-icon" type="submit"
                                                aria-label="Hapus kelas <?= e($row['nama_mk']) ?> <?= e($row['label']) ?>"
                                                title="Hapus kelas">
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

<dialog class="form-dialog" id="kelas-dialog" aria-labelledby="form-kelas-title"
        aria-describedby="form-kelas-description">
    <form method="POST" action="kelas.php" class="dialog-form">
        <header class="dialog-heading">
            <div>
                <h2 id="form-kelas-title">Tambah kelas</h2>
                <p id="form-kelas-description">Lengkapi jadwal dan kuota kelas baru.</p>
            </div>
            <button class="dialog-close" type="button" data-close-kelas aria-label="Tutup form">&times;</button>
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
        <input id="form-mode-kelas" type="hidden" name="form_mode" value="<?= e($form_mode) ?>">
        <input id="id-kelas-lama" type="hidden" name="id_kelas_lama" value="<?= e($id_kelas_lama) ?>">

        <label class="field" for="mata-kuliah-kelas">
            Mata kuliah
            <select id="mata-kuliah-kelas" name="kode_mk" required>
                <option value="">Pilih mata kuliah</option>
                <?php foreach ($daftar_mata_kuliah as $mata_kuliah) : ?>
                    <option value="<?= e($mata_kuliah['kode_mk']) ?>"
                            <?= $kode_mk === $mata_kuliah['kode_mk'] ? 'selected' : '' ?>>
                        <?= e($mata_kuliah['nama_mk']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="field" for="dosen-kelas">
            Dosen
            <select id="dosen-kelas" name="nidn" required>
                <option value="">Pilih dosen</option>
                <?php foreach ($daftar_dosen as $dosen) : ?>
                    <option value="<?= e($dosen['nidn']) ?>" <?= $nidn === $dosen['nidn'] ? 'selected' : '' ?>>
                        <?= e($dosen['nama_dosen']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="field" for="periode-form-kelas">
            Periode
            <input id="periode-form-kelas" type="text" name="periode" maxlength="8"
                   placeholder="Contoh: 2026/27" value="<?= e($periode_form) ?>" required>
        </label>

        <label class="field" for="label-kelas">
            Label kelas
            <input id="label-kelas" type="text" name="label" maxlength="5"
                   placeholder="Contoh: A" value="<?= e($label_kelas) ?>" required>
        </label>

        <label class="field" for="hari-kelas">
            Hari
            <input id="hari-kelas" type="text" name="hari" maxlength="10" list="pilihan-hari"
                   placeholder="Contoh: Senin" value="<?= e($hari) ?>" required>
            <datalist id="pilihan-hari">
                <?php foreach ($daftar_hari as $pilihan_hari) : ?>
                    <option value="<?= e($pilihan_hari) ?>"></option>
                <?php endforeach; ?>
            </datalist>
        </label>

        <label class="field" for="jam-mulai-kelas">
            Jam mulai
            <input id="jam-mulai-kelas" type="time" name="jam_mulai" step="60"
                   value="<?= e($jam_mulai) ?>" required>
        </label>

        <label class="field" for="jam-selesai-kelas">
            Jam selesai
            <input id="jam-selesai-kelas" type="time" name="jam_selesai" step="60"
                   value="<?= e($jam_selesai) ?>" required>
        </label>

        <label class="field" for="ruang-kelas">
            Ruang
            <input id="ruang-kelas" type="text" name="ruang" maxlength="20"
                   placeholder="Contoh: Lab 1" value="<?= e($ruang) ?>" required>
        </label>

        <label class="field" for="kuota-kelas">
            Kuota
            <input id="kuota-kelas" type="number" name="kuota" min="1" max="32767" step="1"
                   placeholder="Contoh: 30" value="<?= e($kuota_form) ?>" required>
        </label>

        <div class="dialog-actions">
            <button class="btn btn-reset" type="button" data-close-kelas>Batal</button>
            <button class="btn" id="simpan-kelas" type="submit">Simpan Kelas</button>
        </div>
    </form>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('kelas-dialog');
        const form = dialog.querySelector('form');
        const fields = {
            mode: document.getElementById('form-mode-kelas'),
            idLama: document.getElementById('id-kelas-lama'),
            mataKuliah: document.getElementById('mata-kuliah-kelas'),
            dosen: document.getElementById('dosen-kelas'),
            periode: document.getElementById('periode-form-kelas'),
            label: document.getElementById('label-kelas'),
            hari: document.getElementById('hari-kelas'),
            jamMulai: document.getElementById('jam-mulai-kelas'),
            jamSelesai: document.getElementById('jam-selesai-kelas'),
            ruang: document.getElementById('ruang-kelas'),
            kuota: document.getElementById('kuota-kelas'),
        };
        const title = document.getElementById('form-kelas-title');
        const description = document.getElementById('form-kelas-description');
        const submit = document.getElementById('simpan-kelas');

        const openForm = (mode, data = {}) => {
            form.reset();
            fields.mode.value = mode;
            fields.idLama.value = data.id ?? '';
            fields.mataKuliah.value = data.mataKuliah ?? '';
            fields.dosen.value = data.dosen ?? '';
            fields.periode.value = data.periode ?? '';
            fields.label.value = data.label ?? '';
            fields.hari.value = data.hari ?? '';
            fields.jamMulai.value = data.jamMulai ?? '';
            fields.jamSelesai.value = data.jamSelesai ?? '';
            fields.ruang.value = data.ruang ?? '';
            fields.kuota.value = data.kuota ?? '';
            title.textContent = mode === 'update' ? 'Edit kelas' : 'Tambah kelas';
            description.textContent = mode === 'update'
                ? 'Perbarui jadwal atau kuota kelas.'
                : 'Lengkapi jadwal dan kuota kelas baru.';
            submit.textContent = mode === 'update' ? 'Simpan Perubahan' : 'Simpan Kelas';
            dialog.showModal();
            fields.mataKuliah.focus();
        };

        document.querySelector('[data-open-kelas]').addEventListener('click', () => openForm('tambah'));
        document.querySelectorAll('[data-edit-kelas]').forEach((button) => {
            button.addEventListener('click', () => openForm('update', button.dataset));
        });
        document.querySelectorAll('[data-delete-kelas]').forEach((deleteForm) => {
            deleteForm.addEventListener('submit', (event) => {
                if (!window.confirm(`Hapus kelas ${deleteForm.dataset.nama}?`)) {
                    event.preventDefault();
                }
            });
        });
        dialog.querySelectorAll('[data-close-kelas]').forEach((button) => {
            button.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });

        <?php if (!empty($errors) && $form_mode !== 'hapus') : ?>
            openForm(
                <?= json_encode($form_mode, $json_flags) ?>,
                {
                    id: <?= json_encode($id_kelas_lama, $json_flags) ?>,
                    mataKuliah: <?= json_encode($kode_mk, $json_flags) ?>,
                    dosen: <?= json_encode($nidn, $json_flags) ?>,
                    periode: <?= json_encode($periode_form, $json_flags) ?>,
                    label: <?= json_encode($label_kelas, $json_flags) ?>,
                    hari: <?= json_encode($hari, $json_flags) ?>,
                    jamMulai: <?= json_encode($jam_mulai, $json_flags) ?>,
                    jamSelesai: <?= json_encode($jam_selesai, $json_flags) ?>,
                    ruang: <?= json_encode($ruang, $json_flags) ?>,
                    kuota: <?= json_encode($kuota_form, $json_flags) ?>,
                }
            );
        <?php endif; ?>
    })();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
