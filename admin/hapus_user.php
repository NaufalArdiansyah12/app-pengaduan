<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Penghapusan akun harus dilakukan melalui tombol hapus.');
    redirect_to('admin/kelola_user.php');
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect_to('admin/kelola_user.php');
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    set_flash('error', 'ID akun pengguna tidak valid.');
    redirect_to('admin/kelola_user.php');
}

if ($id === current_user_id()) {
    set_flash('error', 'Akun admin yang sedang aktif digunakan tidak dapat dihapus.');
    redirect_to('admin/kelola_user.php');
}

$pdo = get_db();

$stmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$user = $stmt->fetch();

if (!$user) {
    set_flash('error', 'Akun pengguna tidak ditemukan.');
    redirect_to('admin/kelola_user.php');
}

$complaintCountStmt = $pdo->prepare('SELECT COUNT(*) FROM complaints WHERE user_id = ?');
$complaintCountStmt->execute([$id]);
$complaintCount = (int) $complaintCountStmt->fetchColumn();

if ($complaintCount > 0) {
    set_flash(
        'error',
        'Akun "' . $user['username'] . '" tidak dapat dihapus karena masih memiliki ' . $complaintCount . ' riwayat pengaduan.'
    );
    redirect_to('admin/kelola_user.php');
}

$deleteStmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
$deleteStmt->execute([$id]);

set_flash('success', 'Akun "' . $user['username'] . '" berhasil dihapus.');
redirect_to('admin/kelola_user.php');
