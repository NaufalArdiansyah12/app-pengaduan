<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('petugas');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_flash('error', 'Perubahan status harus dikirim melalui formulir yang valid.');
    redirect_to('petugas/kelola_pengaduan.php');
}

$id = (int) ($_POST['id'] ?? 0);
$newStatus = trim((string) ($_POST['status'] ?? ''));
$redirectTo = trim((string) ($_POST['redirect_to'] ?? 'kelola'));

$returnParams = [];
$returnStatus = trim((string) ($_POST['return_status'] ?? ''));
if (in_array($returnStatus, ['Baru', 'Diproses', 'Selesai'], true)) {
    $returnParams['status'] = $returnStatus;
}
$returnCategory = (int) ($_POST['return_category_id'] ?? 0);
if ($returnCategory > 0) {
    $returnParams['category_id'] = (string) $returnCategory;
}
$returnQ = trim((string) ($_POST['return_q'] ?? ''));
if ($returnQ !== '') {
    $returnParams['q'] = $returnQ;
}
$kelolaTarget = 'petugas/kelola_pengaduan.php' . ($returnParams ? '?' . http_build_query($returnParams) : '');

$fallbackTarget = match ($redirectTo) {
    'dashboard' => 'petugas/index.php',
    'laporan'   => $id > 0 ? 'petugas/laporan.php?detail=' . $id : 'petugas/laporan.php',
    default     => $kelolaTarget,
};

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('error', 'Sesi formulir tidak valid. Silakan coba lagi.');
    redirect_to($fallbackTarget);
}

if ($id <= 0) {
    set_flash('error', 'ID pengaduan tidak valid.');
    redirect_to('petugas/kelola_pengaduan.php');
}

$allowedStatuses = ['Baru', 'Diproses', 'Selesai'];
if (!in_array($newStatus, $allowedStatuses, true)) {
    set_flash('error', 'Nilai status pengaduan tidak valid.');
    redirect_to($fallbackTarget);
}

$pdo = get_db();

$checkStmt = $pdo->prepare('SELECT id, nomor_pengaduan FROM complaints WHERE id = ? LIMIT 1');
$checkStmt->execute([$id]);
$complaint = $checkStmt->fetch();

if (!$complaint) {
    set_flash('error', 'Data pengaduan tidak ditemukan.');
    redirect_to('petugas/kelola_pengaduan.php');
}

$updateStmt = $pdo->prepare('UPDATE complaints SET status = ? WHERE id = ?');
$updateStmt->execute([$newStatus, $id]);

set_flash(
    'success',
    'Status pengaduan ' . $complaint['nomor_pengaduan'] . ' berhasil diperbarui menjadi "' . $newStatus . '".'
);
redirect_to($fallbackTarget);
