<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('admin');

$pdo = get_db();
$errors = [];
$formMode = 'create';
$editId = (int) ($_GET['edit'] ?? 0);
$formNama = '';
$formUsername = '';
$formRole = 'pelapor';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($action === 'create') {
        $formMode = 'create';
        $formNama = trim((string) ($_POST['nama'] ?? ''));
        $formUsername = trim((string) ($_POST['username'] ?? ''));
        $formRole = trim((string) ($_POST['role'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

        if ($formNama === '' || mb_strlen($formNama) > 100) {
            $errors[] = 'Nama lengkap wajib diisi (maksimal 100 karakter).';
        }
        if ($formUsername === '' || !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $formUsername)) {
            $errors[] = 'Username harus 3-50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
        }
        if (!in_array($formRole, ['admin', 'petugas', 'pelapor'], true)) {
            $errors[] = 'Peran pengguna tidak valid.';
        }
        if (strlen($password) < 6) {
            $errors[] = 'Kata sandi minimal terdiri dari 6 karakter.';
        } elseif ($password !== $passwordConfirm) {
            $errors[] = 'Konfirmasi kata sandi tidak cocok.';
        }

        if (empty($errors)) {
            $checkStmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $checkStmt->execute([$formUsername]);
            if ($checkStmt->fetch()) {
                $errors[] = 'Username "' . $formUsername . '" sudah terdaftar. Gunakan username lain.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $insertStmt = $pdo->prepare('INSERT INTO users (nama, username, password, role) VALUES (?, ?, ?, ?)');
                $insertStmt->execute([$formNama, $formUsername, $hash, $formRole]);

                set_flash('success', 'Akun pengguna "' . $formUsername . '" berhasil ditambahkan.');
                redirect_to('admin/kelola_user.php');
            }
        }
    } elseif ($action === 'update') {
        $formMode = 'update';
        $editId = (int) ($_POST['id'] ?? 0);
        $formNama = trim((string) ($_POST['nama'] ?? ''));
        $formUsername = trim((string) ($_POST['username'] ?? ''));
        $formRole = trim((string) ($_POST['role'] ?? ''));
        $newPassword = (string) ($_POST['password'] ?? '');
        $newPasswordConfirm = (string) ($_POST['password_confirm'] ?? '');

        if ($editId <= 0) {
            set_flash('error', 'ID akun pengguna tidak valid.');
            redirect_to('admin/kelola_user.php');
        }

        $targetStmt = $pdo->prepare('SELECT id, nama, username, role FROM users WHERE id = ? LIMIT 1');
        $targetStmt->execute([$editId]);
        $targetUser = $targetStmt->fetch();
        if (!$targetUser) {
            set_flash('error', 'Akun pengguna tidak ditemukan.');
            redirect_to('admin/kelola_user.php');
        }

        $isEditingSelf = $editId === current_user_id();

        if ($formNama === '' || mb_strlen($formNama) > 100) {
            $errors[] = 'Nama lengkap wajib diisi (maksimal 100 karakter).';
        }
        if ($formUsername === '' || !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $formUsername)) {
            $errors[] = 'Username harus 3-50 karakter (huruf, angka, titik, garis bawah, atau tanda hubung).';
        }
        if (!in_array($formRole, ['admin', 'petugas', 'pelapor'], true)) {
            $errors[] = 'Peran pengguna tidak valid.';
        }
        if ($isEditingSelf && $formRole !== 'admin') {
            $errors[] = 'Anda tidak dapat menurunkan peran akun admin yang sedang digunakan.';
        }
        if ($newPassword !== '') {
            if (strlen($newPassword) < 6) {
                $errors[] = 'Kata sandi baru minimal terdiri dari 6 karakter.';
            } elseif ($newPassword !== $newPasswordConfirm) {
                $errors[] = 'Konfirmasi kata sandi baru tidak cocok.';
            }
        }

        if (empty($errors)) {
            $dupStmt = $pdo->prepare('SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1');
            $dupStmt->execute([$formUsername, $editId]);
            if ($dupStmt->fetch()) {
                $errors[] = 'Username "' . $formUsername . '" sudah digunakan akun lain.';
            } else {
                if ($newPassword !== '') {
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $updateStmt = $pdo->prepare('UPDATE users SET nama = ?, username = ?, role = ?, password = ? WHERE id = ?');
                    $updateStmt->execute([$formNama, $formUsername, $formRole, $hash, $editId]);
                } else {
                    $updateStmt = $pdo->prepare('UPDATE users SET nama = ?, username = ?, role = ? WHERE id = ?');
                    $updateStmt->execute([$formNama, $formUsername, $formRole, $editId]);
                }

                if ($isEditingSelf) {
                    $_SESSION['nama'] = $formNama;
                    $_SESSION['username'] = $formUsername;
                }

                set_flash('success', 'Data akun "' . $formUsername . '" berhasil diperbarui.');
                redirect_to('admin/kelola_user.php');
            }
        }
    } elseif ($action === 'delete') {
        $deleteId = (int) ($_POST['id'] ?? 0);
        if ($deleteId <= 0) {
            set_flash('error', 'ID akun pengguna tidak valid.');
            redirect_to('admin/kelola_user.php');
        }
        if ($deleteId === current_user_id()) {
            set_flash('error', 'Akun admin yang sedang aktif digunakan tidak dapat dihapus.');
            redirect_to('admin/kelola_user.php');
        }

        $targetStmt = $pdo->prepare('SELECT id, username FROM users WHERE id = ? LIMIT 1');
        $targetStmt->execute([$deleteId]);
        $targetUser = $targetStmt->fetch();
        if (!$targetUser) {
            set_flash('error', 'Akun pengguna tidak ditemukan.');
            redirect_to('admin/kelola_user.php');
        }

        $complaintCountStmt = $pdo->prepare('SELECT COUNT(*) FROM complaints WHERE user_id = ?');
        $complaintCountStmt->execute([$deleteId]);
        $complaintCount = (int) $complaintCountStmt->fetchColumn();

        if ($complaintCount > 0) {
            set_flash(
                'error',
                'Akun "' . $targetUser['username'] . '" tidak dapat dihapus karena masih memiliki ' . $complaintCount . ' riwayat pengaduan.'
            );
            redirect_to('admin/kelola_user.php');
        }

        $delStmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $delStmt->execute([$deleteId]);

        set_flash('success', 'Akun "' . $targetUser['username'] . '" berhasil dihapus.');
        redirect_to('admin/kelola_user.php');
    }
} elseif ($editId > 0) {
    $editStmt = $pdo->prepare('SELECT id, nama, username, role FROM users WHERE id = ? LIMIT 1');
    $editStmt->execute([$editId]);
    $editingUser = $editStmt->fetch();

    if ($editingUser) {
        $formMode = 'update';
        $formNama = $editingUser['nama'];
        $formUsername = $editingUser['username'];
        $formRole = strtolower(trim((string) $editingUser['role']));
    } else {
        set_flash('error', 'Akun pengguna yang akan diubah tidak ditemukan.');
        redirect_to('admin/kelola_user.php');
    }
}

$isEditingSelfForm = $formMode === 'update' && $editId === current_user_id();
$roleCounts = fetch_user_role_counts($pdo);
$totalAllUsers = array_sum($roleCounts);
$totalComplaints = (int) $pdo->query('SELECT COUNT(*) FROM complaints')->fetchColumn();
$openModal = ($formMode === 'update') || !empty($errors);

// Filter daftar akun
$filterRole = trim((string) ($_GET['role'] ?? ''));
if (!in_array($filterRole, ['admin', 'petugas', 'pelapor'], true)) {
    $filterRole = '';
}
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$sql = '
    SELECT
        u.id,
        u.nama,
        u.username,
        u.role,
        COUNT(c.id) AS total_pengaduan
    FROM users u
    LEFT JOIN complaints c ON c.user_id = u.id
    WHERE 1=1
';
$params = [];

if ($filterRole !== '') {
    $sql .= ' AND u.role = ?';
    $params[] = $filterRole;
}

if ($searchQuery !== '') {
    $sql .= ' AND (u.nama LIKE ? OR u.username LIKE ?)';
    $like = '%' . $searchQuery . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql .= "
    GROUP BY u.id, u.nama, u.username, u.role
    ORDER BY FIELD(u.role, 'admin', 'petugas', 'pelapor'), u.id ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

render_app_header(
    'Kelola User',
    'users',
    'Tambah, ubah, dan hapus akun pengguna (Pelapor, Petugas, Admin) dalam satu halaman.'
);
?>

<section class="stats-grid stats-grid-4" aria-label="Ringkasan Akun Pengguna">
    <?php
    render_kpi_card(
        'Total Akun Pengguna',
        $totalAllUsers,
        'users',
        'orange',
        'Seluruh akun terdaftar',
        'Semua',
        'neutral',
        'admin/kelola_user.php',
        $filterRole === ''
    );
    render_kpi_card(
        'Akun Admin',
        $roleCounts['admin'],
        'total',
        'amber',
        'Pengelola sistem',
        'Admin',
        'amber',
        'admin/kelola_user.php?role=admin',
        $filterRole === 'admin'
    );
    render_kpi_card(
        'Akun Petugas',
        $roleCounts['petugas'],
        'pending',
        'purple',
        'Penangan pengaduan',
        'Petugas',
        'blue',
        'admin/kelola_user.php?role=petugas',
        $filterRole === 'petugas'
    );
    render_kpi_card(
        'Akun Pelapor',
        $roleCounts['pelapor'],
        'done',
        'green',
        'Pengirim laporan',
        $totalComplaints . ' laporan',
        'green',
        'admin/kelola_user.php?role=pelapor',
        $filterRole === 'pelapor'
    );
    ?>
</section>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Daftar Akun Pengguna</h2>
            <p class="panel-sub">Menampilkan <?= count($users) ?> akun terdaftar dalam sistem.</p>
        </div>

        <div class="filter-bar">
            <form method="get" action="<?= e(app_url('admin/kelola_user.php')) ?>" class="filter-bar">
                <input type="hidden" name="role" value="<?= e($filterRole) ?>">
                <input
                    type="text"
                    name="q"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Cari nama atau username..."
                    aria-label="Cari nama atau username"
                >
                <button type="submit" class="btn btn-secondary">Cari</button>
                <?php if ($filterRole !== '' || $searchQuery !== ''): ?>
                    <a href="<?= e(app_url('admin/kelola_user.php')) ?>" class="btn btn-outline">Reset</a>
                <?php endif; ?>
            </form>
            <button type="button" id="openAddUserModal" class="btn btn-primary">
                + Tambah Akun Baru
            </button>
        </div>
    </div>

    <div class="pill-tabs" role="tablist" aria-label="Filter peran pengguna">
        <a href="<?= e(app_url('admin/kelola_user.php' . ($searchQuery !== '' ? '?q=' . urlencode($searchQuery) : ''))) ?>"
           class="pill-tab<?= $filterRole === '' ? ' is-active' : '' ?>">
            Semua (<?= $totalAllUsers ?>)
        </a>
        <a href="<?= e(app_url('admin/kelola_user.php?role=admin' . ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : ''))) ?>"
           class="pill-tab<?= $filterRole === 'admin' ? ' is-active' : '' ?>">
            Admin (<?= $roleCounts['admin'] ?>)
        </a>
        <a href="<?= e(app_url('admin/kelola_user.php?role=petugas' . ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : ''))) ?>"
           class="pill-tab<?= $filterRole === 'petugas' ? ' is-active' : '' ?>">
            Petugas (<?= $roleCounts['petugas'] ?>)
        </a>
        <a href="<?= e(app_url('admin/kelola_user.php?role=pelapor' . ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : ''))) ?>"
           class="pill-tab<?= $filterRole === 'pelapor' ? ' is-active' : '' ?>">
            Pelapor (<?= $roleCounts['pelapor'] ?>)
        </a>
    </div>

    <?php if (empty($users)): ?>
        <div class="empty-state">
            <p>Tidak ada akun pengguna yang cocok dengan filter pencarian.</p>
            <a href="<?= e(app_url('admin/kelola_user.php')) ?>" class="btn btn-outline">Tampilkan Semua Akun</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="col-num">No</th>
                        <th>Nama Lengkap</th>
                        <th>Username</th>
                        <th>Peran</th>
                        <th class="col-num">Pengaduan</th>
                        <th class="col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $index => $user): ?>
                        <?php
                        $isSelf = (int) $user['id'] === current_user_id();
                        $userRole = strtolower(trim((string) $user['role']));
                        $isEditingRow = $formMode === 'update' && (int) $user['id'] === $editId;
                        ?>
                        <tr class="<?= $isEditingRow ? 'is-editing-row' : '' ?>">
                            <td class="col-num"><?= $index + 1 ?></td>
                            <td>
                                <strong><?= e($user['nama']) ?></strong>
                                <?php if ($isSelf): ?>
                                    <span class="self-tag">Akun Aktif</span>
                                <?php endif; ?>
                            </td>
                            <td><code><?= e($user['username']) ?></code></td>
                            <td>
                                <span class="role-chip role-<?= e($userRole) ?>">
                                    <?= e(role_label($userRole)) ?>
                                </span>
                            </td>
                            <td class="col-num"><?= (int) $user['total_pengaduan'] ?></td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    <a href="<?= e(app_url('admin/kelola_user.php?edit=' . (int) $user['id'])) ?>" class="btn btn-sm btn-outline">
                                        Ubah
                                    </a>
                                    <?php if ($isSelf): ?>
                                        <button type="button" class="btn btn-sm btn-danger-outline" disabled title="Akun yang sedang login tidak dapat dihapus">
                                            Hapus
                                        </button>
                                    <?php else: ?>
                                        <form
                                            method="post"
                                            action="<?= e(app_url('admin/kelola_user.php')) ?>"
                                            onsubmit="return confirm(<?= e((string) json_encode('Hapus akun ' . $user['username'] . '?')) ?>);"
                                        >
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-outline">Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div
    id="userModal"
    class="modal-backdrop"
    role="dialog"
    aria-modal="true"
    aria-labelledby="userModalTitle"
    <?= $openModal ? '' : 'hidden' ?>
>
    <div class="modal-dialog">
        <div class="modal-header">
            <div>
                <h2 id="userModalTitle"><?= $formMode === 'update' ? 'Ubah Data Akun' : 'Tambah Akun Baru' ?></h2>
                <p class="modal-sub">
                    <?= $formMode === 'update'
                        ? 'Perbarui data akun atau kosongkan kata sandi jika tidak diganti.'
                        : 'Daftarkan akun baru untuk Pelapor, Petugas, atau Admin.' ?>
                </p>
            </div>
            <button type="button" id="closeUserModal" class="modal-close-btn" aria-label="Tutup modal">&times;</button>
        </div>

        <div class="modal-body">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" role="alert">
                    <ul class="error-list">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(app_url('admin/kelola_user.php')) ?>" class="stack-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= e($formMode) ?>">
                <?php if ($formMode === 'update'): ?>
                    <input type="hidden" name="id" value="<?= $editId ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="nama">Nama Lengkap</label>
                    <input
                        type="text"
                        id="nama"
                        name="nama"
                        value="<?= e($formNama) ?>"
                        maxlength="100"
                        placeholder="Contoh: Siti Rahmawati"
                        required
                    >
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            value="<?= e($formUsername) ?>"
                            maxlength="50"
                            placeholder="Contoh: siti.r"
                            required
                        >
                        <span class="field-hint">3-50 karakter tanpa spasi.</span>
                    </div>

                    <div class="form-group">
                        <label for="role">Peran (Role)</label>
                        <?php if ($isEditingSelfForm): ?>
                            <input type="hidden" name="role" value="admin">
                            <select id="role" disabled>
                                <option value="admin" selected>Admin (Akun Aktif)</option>
                            </select>
                            <span class="field-hint">Peran akun sendiri tidak dapat diturunkan.</span>
                        <?php else: ?>
                            <select id="role" name="role" required>
                                <option value="pelapor" <?= $formRole === 'pelapor' ? 'selected' : '' ?>>Pelapor</option>
                                <option value="petugas" <?= $formRole === 'petugas' ? 'selected' : '' ?>>Petugas</option>
                                <option value="admin" <?= $formRole === 'admin' ? 'selected' : '' ?>>Admin</option>
                            </select>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($formMode === 'update'): ?>
                    <div class="form-divider">Ganti Kata Sandi (Opsional)</div>
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password"><?= $formMode === 'update' ? 'Kata Sandi Baru' : 'Kata Sandi' ?></label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            minlength="6"
                            placeholder="<?= $formMode === 'update' ? 'Kosongkan jika tidak diubah' : 'Minimal 6 karakter' ?>"
                            <?= $formMode === 'create' ? 'required' : '' ?>
                        >
                    </div>

                    <div class="form-group">
                        <label for="password_confirm"><?= $formMode === 'update' ? 'Ulangi Kata Sandi Baru' : 'Ulangi Kata Sandi' ?></label>
                        <input
                            type="password"
                            id="password_confirm"
                            name="password_confirm"
                            minlength="6"
                            placeholder="Ketik ulang kata sandi"
                            <?= $formMode === 'create' ? 'required' : '' ?>
                        >
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $formMode === 'update' ? 'Simpan Perubahan' : 'Simpan Akun' ?>
                    </button>
                    <button type="button" id="cancelUserModal" class="btn btn-outline">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('userModal');
    var openBtn = document.getElementById('openAddUserModal');
    var closeBtn = document.getElementById('closeUserModal');
    var cancelBtn = document.getElementById('cancelUserModal');
    var namaInput = document.getElementById('nama');
    var isEditMode = <?= $formMode === 'update' ? 'true' : 'false' ?>;
    var baseUrl = <?= json_encode(app_url('admin/kelola_user.php')) ?>;

    function closeModal() {
        if (isEditMode) {
            window.location.href = baseUrl;
            return;
        }
        modal.hidden = true;
    }

    if (openBtn) {
        openBtn.addEventListener('click', function () {
            modal.hidden = false;
            if (namaInput) {
                namaInput.focus();
            }
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', closeModal);
    }

    if (cancelBtn) {
        cancelBtn.addEventListener('click', closeModal);
    }

    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                closeModal();
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && !modal.hidden) {
            closeModal();
        }
    });
})();
</script>

<?php render_app_footer(); ?>
