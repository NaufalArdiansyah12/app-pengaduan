<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Permintaan keluar tidak valid. Silakan coba lagi.');
        redirect_to(is_logged_in() ? dashboard_path_for_role(current_user_role()) : 'auth/login.php');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();

    session_start();
    set_flash('success', 'Anda telah keluar dari sistem.');
    redirect_to('auth/login.php');
}

if (!is_logged_in()) {
    redirect_to('auth/login.php');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaduan Sterida — Konfirmasi Keluar</title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset_url('assets/img/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="auth-body">
<div class="confirm-wrap">
    <div class="auth-card">
        <div class="auth-brand confirm-brand">
            <span class="brand-mark" aria-hidden="true"><?= brand_logo_svg() ?></span>
            <div>
                <strong class="auth-brand-title">Pengaduan Sterida</strong>
                <div class="muted-text">Layanan Pengaduan Sekolah</div>
            </div>
        </div>
        <h2>Keluar dari Sistem</h2>
        <p class="auth-card-sub">
            Anda saat ini masuk sebagai <strong><?= e(current_user_name()) ?></strong> (<?= e(role_label(current_user_role())) ?>).
        </p>
        <div class="inline-actions">
            <form method="post" action="<?= e(app_url('auth/logout.php')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary">Ya, Keluar</button>
            </form>
            <a href="<?= e(app_url(dashboard_path_for_role(current_user_role()))) ?>" class="btn btn-outline">Batal</a>
        </div>
    </div>
</div>
</body>
</html>
