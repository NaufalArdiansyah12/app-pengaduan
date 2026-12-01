<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

if (is_logged_in()) {
    redirect_to(dashboard_path_for_role(current_user_role()));
}

$error = '';
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($usernameInput === '' || $password === '') {
        $error = 'Username dan kata sandi wajib diisi.';
    } else {
        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT id, nama, username, password, role FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$usernameInput]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $role = strtolower(trim((string) $user['role']));
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['nama'] = $user['nama'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $role;

            redirect_to(dashboard_path_for_role($role));
        }

        $error = 'Username atau kata sandi tidak sesuai.';
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaduan Sterida — Masuk</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset_url('assets/img/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-shell auth-shell-single">
    <section class="auth-panel" aria-label="Formulir Masuk">
        <div class="auth-card">
            <div class="auth-logo-top">
                <span class="brand-mark auth-brand-mark" aria-hidden="true"><?= brand_logo_svg() ?></span>
                <div class="auth-logo-text">
                    <strong class="auth-logo-title">Pengaduan Sterida</strong>
                    <span class="auth-logo-sub">Layanan Pengaduan Sekolah</span>
                </div>
            </div>

            <div class="auth-card-head">
                <h2>Masuk ke Akun</h2>
                <p class="auth-card-sub">Gunakan akun yang telah didaftarkan oleh admin sekolah.</p>
            </div>

            <?php if ($flash !== null): ?>
                <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'error') ?>" role="status">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error" role="alert">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('auth/login.php')) ?>" class="stack-form">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        value="<?= e($usernameInput) ?>"
                        placeholder="Masukkan username"
                        autocomplete="username"
                        required
                        autofocus
                    >
                </div>

                <div class="form-group">
                    <label for="password">Kata Sandi</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Masukkan kata sandi"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-block">Masuk</button>
            </form>
        </div>
    </section>
</div>
</body>
</html>
