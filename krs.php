<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/krs_rules.php';
$current_user = require_page_access($pdo, 'krs');
$is_admin = role_can_manage($current_user['role'], 'krs');
$is_student = $current_user['role'] === 'mahasiswa';
$judul_halaman = 'Kartu Rencana Studi';
$halaman_aktif = 'krs';
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $nim = $is_student ? (string) $current_user['nim'] : (is_string($_POST['nim'] ?? null) ? trim($_POST['nim']) : '');
    $id_kelas = filter_var($_POST['id_kelas'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!verify_session_csrf()) {
        $errors[] = 'Sesi form tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif (!preg_match('/^[0-9]{1,12}$/', $nim)) {
        $errors[] = 'Mahasiswa tidak valid.';
    } elseif (!in_array($action, ['ambil_paket', 'ambil_kelas', 'setujui', 'tolak', 'batal'], true)
        || (in_array($action, ['setujui', 'tolak'], true) && !$is_admin)
        || (in_array($action, ['ambil_kelas', 'batal'], true) && !$is_student)
        || ($action === 'ambil_paket' && !$is_admin)
        || (in_array($action, ['ambil_kelas', 'setujui', 'tolak', 'batal'], true) && !$id_kelas)) {
        $errors[] = 'Aksi KRS tidak diizinkan.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT nim, kode_prodi, angkatan, status_aktif FROM mahasiswa WHERE nim = ? FOR UPDATE');
            $stmt->execute([$nim]);
            $student = $stmt->fetch();
            if (!$student) {
                throw new DomainException('Mahasiswa tidak ditemukan.');
            }
            if ($student['status_aktif'] !== 'Aktif' && in_array($action, ['ambil_paket', 'ambil_kelas'], true)) {
                throw new DomainException('Mahasiswa tidak aktif. Pengambilan KRS tidak diizinkan.');
            }
            $term = krs_current_term((int) $student['angkatan']);
            $semester = $term['semester'];
            $periode = $term['periode'];
            if (in_array($action, ['ambil_paket', 'ambil_kelas'], true) && ($semester < 1 || $semester > 8)) {
                throw new DomainException('Semester studi berada di luar rentang 1–8. Periksa angkatan mahasiswa.');
            }

            if ($action === 'ambil_paket') {
                $label = $semester <= 4 ? krs_package_label($pdo, $nim) : null;
                if ($label === null) {
                    $label = strtoupper(trim(is_string($_POST['label'] ?? null) ? $_POST['label'] : ''));
                    if (!preg_match('/^[A-Z0-9_-]{1,5}$/', $label)) {
                        throw new DomainException('Label paket harus 1–5 huruf atau angka.');
                    }
                }
                $stmt = $pdo->prepare(
                    "SELECT mk.kode_mk, mk.nama_mk, k.id_kelas FROM mata_kuliah mk
                     LEFT JOIN kelas k ON k.kode_mk = mk.kode_mk AND k.periode = ? AND k.label = ?
                     WHERE mk.kode_prodi = ? AND mk.semester = ? AND mk.sifat = 'Wajib'
                     ORDER BY mk.kode_mk"
                );
                $stmt->execute([$periode, $label, $student['kode_prodi'], $semester]);
                $courses = $stmt->fetchAll();
                if (!$courses) {
                    throw new DomainException('Belum ada mata kuliah wajib semester ini untuk program studi mahasiswa.');
                }
                foreach ($courses as $course) {
                    if ($course['id_kelas'] === null) {
                        throw new DomainException('Kelas paket ' . $label . ' untuk ' . $course['nama_mk'] . ' belum tersedia pada periode ' . $periode . '.');
                    }
                }
                $class_ids = array_map('intval', array_column($courses, 'id_kelas'));
            } elseif ($action === 'ambil_kelas') {
                $stmt = $pdo->prepare(
                    "SELECT k.id_kelas FROM kelas k JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
                     WHERE k.id_kelas = ? AND k.periode = ? AND mk.kode_prodi = ? AND mk.semester = ? AND mk.sifat = 'Pilihan'"
                );
                $stmt->execute([$id_kelas, $periode, $student['kode_prodi'], $semester]);
                if (!$stmt->fetchColumn()) {
                    throw new DomainException('Hanya mata kuliah Pilihan pada program studi, semester, dan periode aktif yang dapat diajukan.');
                }
                if (krs_missing_required($pdo, $nim, $student['kode_prodi'], $semester, $periode) > 0) {
                    throw new DomainException('Admin belum menetapkan semua mata kuliah Wajib semester ini.');
                }
                $class_ids = [(int) $id_kelas];
            } else {
                $stmt = $pdo->prepare(
                    'SELECT r.id_kelas, r.status_ambil, k.periode, mk.semester, mk.sifat FROM krs r
                     JOIN kelas k ON k.id_kelas = r.id_kelas JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
                     WHERE r.nim = ? AND r.id_kelas = ? FOR UPDATE'
                );
                $stmt->execute([$nim, $id_kelas]);
                $request = $stmt->fetch();
                if (!$request || $request['status_ambil'] !== 'Diajukan') {
                    throw new DomainException('Pengajuan sudah diproses atau tidak ditemukan.');
                }
                if ($action === 'batal' && $request['sifat'] !== 'Pilihan') {
                    throw new DomainException('Mata kuliah Wajib hanya dapat diubah oleh admin.');
                }
                $class_ids = [(int) $id_kelas];
            }

            if (in_array($action, ['ambil_paket', 'ambil_kelas'], true)) {
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(mk.sks), 0) FROM krs r
                     JOIN kelas k ON k.id_kelas = r.id_kelas JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
                     WHERE r.nim = ? AND k.periode = ? AND mk.semester = ? AND r.status_ambil <> 'Batal'"
                );
                $stmt->execute([$nim, $periode, $semester]);
                $used_sks = (int) $stmt->fetchColumn();
            }
            sort($class_ids, SORT_NUMERIC);
            $added = 0;
            foreach ($class_ids as $class_id) {
                if ($action === 'ambil_paket' || $action === 'ambil_kelas') {
                    $stmt = $pdo->prepare(
                        "SELECT COUNT(*) FROM krs r JOIN kelas k ON k.id_kelas = r.id_kelas
                         WHERE r.nim = ? AND k.kode_mk = (SELECT kode_mk FROM kelas WHERE id_kelas = ?)
                           AND k.periode = ? AND r.status_ambil <> 'Batal'"
                    );
                    $stmt->execute([$nim, $class_id, $periode]);
                    if ((int) $stmt->fetchColumn() > 0) {
                        if ($action === 'ambil_paket') continue;
                        throw new DomainException('Mata kuliah sudah ada pada KRS periode ini.');
                    }
                    $stmt = $pdo->prepare('SELECT k.kuota, k.sisa_kuota, mk.sks FROM kelas k JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk WHERE k.id_kelas = ? FOR UPDATE');
                    $stmt->execute([$class_id]);
                    $class = $stmt->fetch();
                    if (!$class) throw new DomainException('Kelas tidak ditemukan. Muat ulang halaman.');
                    if ($used_sks + (int) $class['sks'] > krs_target_sks($semester)) {
                        throw new DomainException('Target SKS semester ini akan terlampaui. Pilih kelas lain atau hubungi admin.');
                    }
                    $stmt = $pdo->prepare("SELECT nim FROM krs WHERE id_kelas = ? AND status_ambil <> 'Batal' FOR UPDATE");
                    $stmt->execute([$class_id]);
                    if ((int) $class['sisa_kuota'] < 1 || count($stmt->fetchAll(PDO::FETCH_COLUMN)) >= (int) $class['kuota']) {
                        throw new DomainException('Kuota kelas sudah habis. Muat ulang halaman untuk melihat ketersediaan terbaru.');
                    }
                    $status = $action === 'ambil_paket' || $semester < 4 ? 'Disetujui' : 'Diajukan';
                    $stmt = $pdo->prepare(
                        "INSERT INTO krs (nim, id_kelas, tgl_ambil, status_ambil) VALUES (?, ?, CURRENT_DATE(), ?)
                         ON DUPLICATE KEY UPDATE tgl_ambil = CURRENT_DATE(), status_ambil = VALUES(status_ambil)"
                    );
                    $stmt->execute([$nim, $class_id, $status]);
                    $added++;
                    $used_sks += (int) $class['sks'];
                } else {
                    $status = $action === 'setujui' ? 'Disetujui' : 'Batal';
                    $stmt = $pdo->prepare("UPDATE krs SET status_ambil = ? WHERE nim = ? AND id_kelas = ? AND status_ambil = 'Diajukan'");
                    $stmt->execute([$status, $nim, $class_id]);
                    if ($stmt->rowCount() !== 1) {
                        throw new DomainException('Pengajuan sudah diproses. Muat ulang halaman.');
                    }
                }
            }
            if (in_array($action, ['ambil_paket', 'ambil_kelas'], true) && $added === 0) {
                throw new DomainException('KRS semester ini sudah diambil.');
            }
            $pdo->commit();
            header('Location: krs.php?berhasil=' . urlencode($action));
            exit;
        } catch (DomainException $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $error->getMessage();
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (in_array((int) ($error->errorInfo[1] ?? 0), [1062, 1205, 1213, 1644, 3819], true)) {
                $errors[] = 'KRS berubah saat diproses. Muat ulang halaman dan coba lagi.';
            } else {
                throw $error;
            }
        }
    }
}

$student_info = null;
$term = null;
$package_label = null;
$available_classes = [];
$pending_requests = [];
$total_sks = 0;
$reserved_sks = 0;
$missing_required = 0;
if ($is_student) {
    $stmt = $pdo->prepare('SELECT nim, nama_mhs, kode_prodi, angkatan, status_aktif FROM mahasiswa WHERE nim = ?');
    $stmt->execute([$current_user['nim']]);
    $student_info = $stmt->fetch();
    if ($student_info) {
        $term = krs_current_term((int) $student_info['angkatan']);
        try {
            $package_label = krs_package_label($pdo, $student_info['nim']);
        } catch (DomainException $error) {
            $errors[] = $error->getMessage();
        }
        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(mk.sks), 0) FROM krs r JOIN kelas k ON k.id_kelas = r.id_kelas
             JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
             WHERE r.nim = ? AND k.periode = ? AND mk.semester = ? AND r.status_ambil = 'Disetujui'"
        );
        $stmt->execute([$student_info['nim'], $term['periode'], $term['semester']]);
        $total_sks = (int) $stmt->fetchColumn();
        $stmt = $pdo->prepare(
            "SELECT r.id_kelas, mk.nama_mk, mk.sks, mk.sifat FROM krs r JOIN kelas k ON k.id_kelas = r.id_kelas
             JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
             WHERE r.nim = ? AND k.periode = ? AND mk.semester = ? AND r.status_ambil = 'Diajukan'"
        );
        $stmt->execute([$student_info['nim'], $term['periode'], $term['semester']]);
        $pending_requests = $stmt->fetchAll();
        $reserved_sks = $total_sks + array_sum(array_column($pending_requests, 'sks'));
        if ($term['semester'] >= 1 && $term['semester'] <= 8) {
            $missing_required = krs_missing_required($pdo, $student_info['nim'], $student_info['kode_prodi'], $term['semester'], $term['periode']);
            $stmt = $pdo->prepare(
                "SELECT k.id_kelas, mk.kode_mk, mk.nama_mk, mk.sks, k.label, k.hari, k.jam_mulai,
                        GREATEST(LEAST(k.sisa_kuota, k.kuota - (
                            SELECT COUNT(*) FROM krs r WHERE r.id_kelas = k.id_kelas AND r.status_ambil <> 'Batal'
                        )), 0) AS sisa_kuota
                 FROM kelas k JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
                 WHERE k.periode = ? AND mk.kode_prodi = ? AND mk.semester = ? AND mk.sifat = 'Pilihan'
                 ORDER BY mk.nama_mk, k.label"
            );
            $stmt->execute([$term['periode'], $student_info['kode_prodi'], $term['semester']]);
            $available_classes = $stmt->fetchAll();
        }
    }
}

$admin_students = $is_admin
    ? array_values(array_filter(
        $pdo->query("SELECT nim, nama_mhs, angkatan FROM mahasiswa WHERE status_aktif = 'Aktif' ORDER BY nama_mhs")->fetchAll(),
        static function (array $row): bool {
            $semester = krs_current_term((int) $row['angkatan'])['semester'];
            return $semester >= 1 && $semester <= 8;
        }
    ))
    : [];
$admin_totals = $is_admin
    ? $pdo->query(
        "SELECT r.nim, m.nama_mhs, k.periode, mk.semester,
                SUM(CASE WHEN r.status_ambil = 'Disetujui' THEN mk.sks ELSE 0 END) AS sks_disetujui,
                SUM(CASE WHEN r.status_ambil = 'Diajukan' THEN mk.sks ELSE 0 END) AS sks_diajukan
         FROM krs r JOIN mahasiswa m ON m.nim = r.nim
         JOIN kelas k ON k.id_kelas = r.id_kelas JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk
         WHERE r.status_ambil <> 'Batal'
         GROUP BY r.nim, m.nama_mhs, k.periode, mk.semester
         ORDER BY k.periode DESC, r.nim, mk.semester"
    )->fetchAll()
    : [];
$cari = trim(is_string($_GET['cari'] ?? null) ? $_GET['cari'] : '');
$status_ambil = trim(is_string($_GET['status_ambil'] ?? null) ? $_GET['status_ambil'] : '');
$sql = "SELECT r.nim, m.nama_mhs, r.id_kelas, mk.kode_mk, mk.nama_mk, mk.sks, mk.semester,
               k.periode, k.label, r.tgl_ambil, r.status_ambil
        FROM krs r JOIN mahasiswa m ON m.nim = r.nim
        JOIN kelas k ON k.id_kelas = r.id_kelas JOIN mata_kuliah mk ON mk.kode_mk = k.kode_mk WHERE 1=1";
$params = [];
if ($is_student) {
    $sql .= " AND r.nim = ? AND r.status_ambil = 'Disetujui'";
    $params[] = $current_user['nim'];
}
if ($cari !== '' && !$is_student) {
    $sql .= ' AND (r.nim LIKE ? OR m.nama_mhs LIKE ? OR r.id_kelas LIKE ?)';
    $keyword = '%' . $cari . '%';
    array_push($params, $keyword, $keyword, $keyword);
}
if ($status_ambil !== '' && !$is_student && in_array($status_ambil, ['Diajukan', 'Disetujui', 'Batal'], true)) {
    $sql .= ' AND r.status_ambil = ?';
    $params[] = $status_ambil;
}
$sql .= ' ORDER BY k.periode DESC, r.nim, mk.semester, mk.kode_mk';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar_krs = $stmt->fetchAll();
require_once __DIR__ . '/includes/header.php';
?>
<div class="card">
    <header class="page-heading"><div><h1>Kartu Rencana Studi</h1><p class="subtitle">Admin menetapkan mata kuliah Wajib setiap semester. Mahasiswa memilih mata kuliah Pilihan sesuai target SKS.</p></div></header>
    <?php if ($errors) : ?><div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $error) : ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <?php if (isset($_GET['berhasil'])) : ?><p class="alert alert-success" role="status">Perubahan KRS berhasil diproses.</p><?php endif; ?>

    <?php if ($is_student && $student_info) : ?>
        <div class="krs-summary"><p><strong>Semester <?= e($term['semester']) ?></strong> · Periode <?= e($term['periode']) ?><?php if ($package_label !== null && $term['semester'] <= 4) : ?> · Kelas paket <?= e($package_label) ?><?php endif; ?></p><p><strong><?= $total_sks ?> SKS disetujui</strong> · <?= $reserved_sks ?> / <?= krs_target_sks($term['semester']) ?> SKS terpakai termasuk pengajuan</p></div>
        <?php if ($student_info['status_aktif'] !== 'Aktif') : ?><p class="alert alert-error">Status mahasiswa tidak aktif. Hubungi admin untuk mengambil KRS.</p>
        <?php elseif ($term['semester'] >= 1 && $term['semester'] <= 8) : ?>
            <?php if ($missing_required > 0) : ?><p class="empty-state">Admin belum menetapkan <?= $missing_required ?> mata kuliah Wajib semester ini. Pilihan dapat diajukan setelah penetapan selesai.</p><?php endif; ?>
            <h2>Pilih mata kuliah Pilihan</h2>
            <p class="subtitle">Sisa target: <?= max(0, krs_target_sks($term['semester']) - $reserved_sks) ?> SKS. Pengajuan semester 4 ke atas menunggu persetujuan admin.</p>
            <?php if (!$available_classes) : ?><p class="empty-state">Belum ada kelas mata kuliah Pilihan untuk semester dan periode ini. Hubungi admin jika seharusnya tersedia.</p>
            <?php else : ?><div class="table-wrap"><table><thead><tr><th>Mata kuliah</th><th>SKS</th><th>Kelas</th><th>Jadwal</th><th>Sisa kuota</th><th>Aksi</th></tr></thead><tbody><?php foreach ($available_classes as $class) : ?><tr>
                <td><?= e($class['kode_mk'] . ' - ' . $class['nama_mk']) ?></td><td><?= e($class['sks']) ?></td><td><?= e($class['label']) ?></td><td><?= e($class['hari'] . ' ' . substr($class['jam_mulai'], 0, 5)) ?></td><td><?= e($class['sisa_kuota']) ?></td><td><form method="POST" action="krs.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="ambil_kelas"><input type="hidden" name="id_kelas" value="<?= e($class['id_kelas']) ?>"><button class="btn" type="submit" <?= $missing_required > 0 || (int) $class['sisa_kuota'] < 1 || $reserved_sks + (int) $class['sks'] > krs_target_sks($term['semester']) ? 'disabled' : '' ?>><?= $term['semester'] < 4 ? 'Ambil pilihan' : 'Ajukan pilihan' ?></button></form></td>
            </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <?php else : ?><p class="empty-state">Semester studi di luar rentang 1–8. Hubungi admin untuk memeriksa angkatan.</p><?php endif; ?>
        <?php if ($pending_requests) : ?><h2>Menunggu persetujuan</h2><div class="table-wrap"><table><thead><tr><th>Mata kuliah</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach ($pending_requests as $request) : ?><tr><td><?= e($request['nama_mk']) ?></td><td>Menunggu admin</td><td><?php if ($request['sifat'] === 'Pilihan') : ?><form method="POST" action="krs.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="batal"><input type="hidden" name="id_kelas" value="<?= e($request['id_kelas']) ?>"><button class="btn btn-reset" type="submit">Batalkan pengajuan</button></form><?php else : ?>Hubungi admin<?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    <?php endif; ?>

    <?php if ($is_admin) : ?><h2>Tetapkan mata kuliah Wajib</h2><p class="subtitle">Pilih mahasiswa aktif dan label kelas untuk semester berjalan. Label semester 1–4 mengikuti kelas paket pertama; mulai semester 5, isi label kelas pada semester tersebut.</p><?php if (!$admin_students) : ?><p class="empty-state">Belum ada mahasiswa aktif semester 1–8 yang dapat ditetapkan mata kuliah Wajib.</p><?php else : ?><form method="POST" action="krs.php" class="filter-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="ambil_paket"><label class="field" for="paket-nim">Mahasiswa<select id="paket-nim" name="nim" required><option value="">Pilih mahasiswa</option><?php foreach ($admin_students as $student) : ?><option value="<?= e($student['nim']) ?>"><?= e($student['nim'] . ' - ' . $student['nama_mhs'] . ' (semester ' . krs_current_term((int) $student['angkatan'])['semester'] . ')') ?></option><?php endforeach; ?></select></label><label class="field" for="paket-label">Label kelas Wajib (kosongkan jika paket 1–4 sudah ada)<input id="paket-label" type="text" name="label" maxlength="5" placeholder="Contoh: 3F"></label><button class="btn" type="submit">Tetapkan Wajib</button></form><?php endif; ?><?php endif; ?>

    <?php if ($is_admin) : ?><h2>Total SKS per mahasiswa dan semester</h2><p class="subtitle">SKS disetujui dijumlah dari mata kuliah pada KRS berstatus Disetujui. SKS diajukan belum masuk total KRS.</p><div class="table-wrap"><table><thead><tr><th>NIM</th><th>Mahasiswa</th><th>Periode</th><th>Semester</th><th>SKS disetujui</th><th>SKS diajukan</th></tr></thead><tbody><?php if (!$admin_totals) : ?><tr><td colspan="6" class="empty-state">Belum ada pengambilan KRS untuk dihitung.</td></tr><?php endif; ?><?php foreach ($admin_totals as $total) : ?><tr><td><?= e($total['nim']) ?></td><td><?= e($total['nama_mhs']) ?></td><td><?= e($total['periode']) ?></td><td><?= e($total['semester']) ?></td><td><?= e($total['sks_disetujui']) ?></td><td><?= e($total['sks_diajukan']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>

    <?php if (!$is_student) : ?><form method="GET" action="krs.php" class="filter-form"><label class="field" for="cari-krs">Cari KRS<input id="cari-krs" type="text" name="cari" placeholder="NIM, nama, atau ID kelas" value="<?= e($cari) ?>"></label><label class="field" for="status-krs">Status<select id="status-krs" name="status_ambil"><option value="">Semua status</option><?php foreach (['Diajukan', 'Disetujui', 'Batal'] as $choice) : ?><option value="<?= e($choice) ?>" <?= $status_ambil === $choice ? 'selected' : '' ?>><?= e($choice) ?></option><?php endforeach; ?></select></label><button class="btn" type="submit">Filter</button><a class="btn btn-reset" href="krs.php">Reset</a></form><?php endif; ?>

    <h2><?= $is_student ? 'KRS yang disetujui' : 'Daftar pengambilan KRS' ?></h2>
    <div class="table-wrap"><table><thead><tr><th>NIM</th><th>Mahasiswa</th><th>Mata kuliah</th><th>Semester</th><th>SKS</th><th>Periode / kelas</th><th>Tanggal</th><th>Status</th><?php if ($is_admin) : ?><th>Aksi</th><?php endif; ?></tr></thead><tbody>
    <?php if (!$daftar_krs) : ?><tr><td colspan="<?= $is_admin ? 9 : 8 ?>" class="empty-state"><?= $is_student ? 'Belum ada KRS yang disetujui. Admin menetapkan Wajib; Anda dapat mengambil Pilihan setelahnya.' : 'Belum ada KRS sesuai filter.' ?></td></tr><?php endif; ?>
    <?php foreach ($daftar_krs as $row) : ?><tr><td><strong><?= e($row['nim']) ?></strong></td><td><?= e($row['nama_mhs']) ?></td><td><?= e($row['kode_mk'] . ' - ' . $row['nama_mk']) ?></td><td><?= e($row['semester']) ?></td><td><?= e($row['sks']) ?></td><td><?= e($row['periode'] . ' / ' . $row['label']) ?></td><td><?= e($row['tgl_ambil']) ?></td><td><span class="badge <?= $row['status_ambil'] === 'Disetujui' ? 'badge-green' : ($row['status_ambil'] === 'Batal' ? 'badge-red' : 'badge-yellow') ?>"><?= e($row['status_ambil']) ?></span></td>
        <?php if ($is_admin) : ?><td><?php if ($row['status_ambil'] === 'Diajukan') : ?><div class="action-group"><?php foreach (['setujui' => 'Setujui', 'tolak' => 'Tolak'] as $row_action => $label) : ?><form method="POST" action="krs.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="<?= e($row_action) ?>"><input type="hidden" name="nim" value="<?= e($row['nim']) ?>"><input type="hidden" name="id_kelas" value="<?= e($row['id_kelas']) ?>"><button class="btn <?= $row_action === 'tolak' ? 'btn-danger' : '' ?>" type="submit"><?= $label ?></button></form><?php endforeach; ?></div><?php else : ?>-<?php endif; ?></td><?php endif; ?>
    </tr><?php endforeach; ?></tbody></table></div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
