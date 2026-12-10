<?php
require_once __DIR__ . '/config/koneksi.php';
require_once __DIR__ . '/includes/auth.php';

$logged_in_user = current_user($pdo);
if ($logged_in_user !== null) {
    header('Location: ' . role_home($logged_in_user['role']));
    exit;
}

$login_error = '';
$selected_role = $_POST['role'] ?? 'mahasiswa';
if (!in_array($selected_role, ['mahasiswa', 'dosen', 'admin'], true)) {
    $selected_role = 'mahasiswa';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $username = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!verify_session_csrf()) {
        $login_error = 'Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.';
    } elseif ($username === '' || $password === '') {
        $login_error = 'Username dan kata sandi wajib diisi.';
    } elseif (attempt_login($pdo, $username, $password, $selected_role)) {
        header('Location: ' . role_home($selected_role));
        exit;
    } else {
        $login_error = 'Username, kata sandi, atau peran tidak sesuai.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk | SIAKAD UHAMKA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&amp;family=JetBrains+Mono:wght@500&amp;family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20,400,0,0&amp;family=Plus+Jakarta+Sans:wght@500;600;700&amp;display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-page">
    <a class="skip-link" href="#login-card">Lewati ke formulir masuk</a>

    <div class="login-shell">
        <header class="login-brand-bar">
            <div class="login-brand">
                <span class="login-logo" aria-hidden="true">
                    <svg viewBox="0 0 40 40" role="img">
                        <path d="M10 9h20v17a10 10 0 0 1-20 0V9Z" fill="currentColor"/>
                        <path d="M15 15v10a5 5 0 0 0 10 0V15" fill="none" stroke="#fff" stroke-width="3"/>
                    </svg>
                </span>
                <span class="login-brand-copy">
                    <strong>SIAKAD UHAMKA</strong>
                    <small>Universitas Muhammadiyah Prof. Dr. Hamka</small>
                </span>
            </div>

            <div class="login-semester">
                <span class="material-symbols-outlined" aria-hidden="true">event_available</span>
                <span>Gasal 2026/2027</span>
            </div>
        </header>

        <main class="login-main">
            <section class="login-card" id="login-card" aria-labelledby="login-heading">
                <header class="login-card-heading">
                    <h1 id="login-heading">Masuk ke Portal Akademik</h1>
                    <p>Pilih peran Anda dan gunakan kredensial kampus yang terdaftar.</p>
                </header>

                <div class="login-role-tabs" role="tablist" aria-label="Pilih peran pengguna">
                    <button type="button" role="tab" aria-selected="<?= $selected_role === 'mahasiswa' ? 'true' : 'false' ?>" data-role="mahasiswa"><span>Mahasiswa</span></button>
                    <button type="button" role="tab" aria-selected="<?= $selected_role === 'dosen' ? 'true' : 'false' ?>" data-role="dosen"><span>Dosen</span></button>
                    <button type="button" role="tab" aria-selected="<?= $selected_role === 'admin' ? 'true' : 'false' ?>" data-role="admin"><span>Superadmin</span></button>
                </div>

                <form class="login-form" method="POST" action="login.php">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input id="login-role" type="hidden" name="role" value="<?= e($selected_role) ?>">

                    <?php if ($login_error !== '') : ?>
                        <p class="alert alert-error" role="alert"><?= e($login_error) ?></p>
                    <?php endif; ?>

                    <label class="login-field">
                        <span id="identifier-label">Nomor Induk Mahasiswa (NIM)</span>
                        <input
                            id="identifier-input"
                            name="identifier"
                            type="text"
                            autocomplete="username"
                            placeholder="Contoh: 2023104018"
                            value="<?= e($_POST['identifier'] ?? '') ?>"
                            required
                        >
                    </label>

                    <div class="login-field">
                        <div class="login-password-label">
                            <label for="password-input">Kata Sandi</label>
                            <a href="#lupa-sandi">Lupa kata sandi?</a>
                        </div>
                        <div class="login-password-input">
                            <input
                                id="password-input"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                placeholder="Masukkan kata sandi"
                                required
                            >
                            <button type="button" id="toggle-password" aria-label="Tampilkan kata sandi">
                                <span class="material-symbols-outlined" aria-hidden="true">visibility</span>
                            </button>
                        </div>
                    </div>

                    <label class="login-remember">
                        <input name="remember" type="checkbox">
                        <span>Pertahankan sesi di perangkat ini</span>
                    </label>

                    <button class="login-submit" type="submit">Masuk ke Portal</button>

                    <div class="login-divider" aria-hidden="true">
                        <span></span>
                        <small>atau</small>
                        <span></span>
                    </div>

                    <button class="login-sso" type="button">
                        <span class="material-symbols-outlined" aria-hidden="true">verified_user</span>
                        <span>Masuk dengan SSO Kampus</span>
                    </button>
                </form>
            </section>
        </main>

        <footer class="login-footer">
            <span>&copy; 2026 UHAMKA · Biro Administrasi Akademik</span>
            <span>helpdesk@uhamka.ac.id</span>
        </footer>
    </div>

    <script>
        (() => {
            const roles = {
                mahasiswa: ['Nomor Induk Mahasiswa (NIM)', 'Contoh: 2023104018'],
                dosen: ['Nomor Induk Dosen Nasional (NIDN)', 'Contoh: 0415087802'],
                admin: ['Username Superadmin', 'Masukkan username superadmin'],
            };
            const tabs = document.querySelectorAll('[role="tab"]');
            const label = document.getElementById('identifier-label');
            const identifier = document.getElementById('identifier-input');
            const roleInput = document.getElementById('login-role');

            tabs.forEach((tab) => {
                tab.addEventListener('click', () => {
                    tabs.forEach((item) => item.setAttribute('aria-selected', String(item === tab)));
                    [label.textContent, identifier.placeholder] = roles[tab.dataset.role];
                    roleInput.value = tab.dataset.role;
                });
            });

            [label.textContent, identifier.placeholder] = roles[roleInput.value];

            document.getElementById('toggle-password').addEventListener('click', (event) => {
                const password = document.getElementById('password-input');
                const visible = password.type === 'text';
                password.type = visible ? 'password' : 'text';
                event.currentTarget.setAttribute('aria-label', visible ? 'Tampilkan kata sandi' : 'Sembunyikan kata sandi');
                event.currentTarget.firstElementChild.textContent = visible ? 'visibility' : 'visibility_off';
            });
        })();
    </script>
</body>
</html>
