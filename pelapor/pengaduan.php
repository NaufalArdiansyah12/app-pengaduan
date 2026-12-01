<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('pelapor');

$pdo = get_db();
ensure_complaint_foto_column($pdo);
$userId = current_user_id();
$categories = $pdo->query('SELECT id, nama_kategori FROM categories ORDER BY id ASC')->fetchAll();

$errors = [];
$formMode = 'create';
$editId = (int) ($_GET['edit'] ?? 0);
$formCategoryId = 0;
$formJudul = '';
$formIsi = '';
$formFoto = '';
$openCreateFromQuery = isset($_GET['tambah']) && (string) $_GET['tambah'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($action === 'create') {
        $formMode = 'create';
        $formCategoryId = (int) ($_POST['category_id'] ?? 0);
        $formJudul = trim((string) ($_POST['judul'] ?? ''));
        $formIsi = trim((string) ($_POST['isi'] ?? ''));

        if ($formCategoryId <= 0) {
            $errors[] = 'Silakan pilih kategori pengaduan.';
        } else {
            $catStmt = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
            $catStmt->execute([$formCategoryId]);
            if (!$catStmt->fetch()) {
                $errors[] = 'Kategori yang dipilih tidak ditemukan.';
            }
        }

        if ($formJudul === '' || mb_strlen($formJudul) > 150) {
            $errors[] = 'Judul pengaduan wajib diisi (maksimal 150 karakter).';
        }
        if ($formIsi === '') {
            $errors[] = 'Isi pengaduan wajib diisi.';
        }

        $uploadedFoto = null;
        if (empty($errors)) {
            $uploadedFoto = handle_complaint_photo_upload($_FILES['foto'] ?? [], $errors);
        }

        if (empty($errors)) {
            $datePrefix = date('Ymd');
            $nomorCol = $pdo->query("SHOW COLUMNS FROM complaints LIKE 'nomor_pengaduan'")->fetch();
            if ($nomorCol && preg_match('/\((\d+)\)/', (string) ($nomorCol['Type'] ?? ''), $lenMatch) && (int) $lenMatch[1] < 16) {
                $datePrefix = date('ymd');
            }

            $prefix = 'PGD-' . $datePrefix . '-';
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM complaints WHERE nomor_pengaduan LIKE ?');
            $countStmt->execute([$prefix . '%']);
            $seq = (int) $countStmt->fetchColumn() + 1;

            $checkNomorStmt = $pdo->prepare('SELECT id FROM complaints WHERE nomor_pengaduan = ? LIMIT 1');
            do {
                $nomorPengaduan = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                $checkNomorStmt->execute([$nomorPengaduan]);
                $seq++;
            } while ($checkNomorStmt->fetch());

            $tanggalCol = $pdo->query("SHOW COLUMNS FROM complaints LIKE 'tanggal'")->fetch();
            $isDateOnly = $tanggalCol && strtolower((string) ($tanggalCol['Type'] ?? '')) === 'date';
            $tanggal = $isDateOnly ? date('Y-m-d') : date('Y-m-d H:i:s');

            try {
                $insertStmt = $pdo->prepare('
                    INSERT INTO complaints (nomor_pengaduan, user_id, category_id, judul, isi, foto, tanggal, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $insertStmt->execute([
                    $nomorPengaduan,
                    $userId,
                    $formCategoryId,
                    $formJudul,
                    $formIsi,
                    $uploadedFoto,
                    $tanggal,
                    'Baru',
                ]);
            } catch (Throwable $e) {
                delete_complaint_photo($uploadedFoto);
                throw $e;
            }

            set_flash('success', 'Pengaduan berhasil dikirim dengan nomor ' . $nomorPengaduan . '.');
            redirect_to('pelapor/pengaduan.php');
        } elseif ($uploadedFoto !== null) {
            delete_complaint_photo($uploadedFoto);
        }
    } elseif ($action === 'update') {
        $formMode = 'update';
        $editId = (int) ($_POST['id'] ?? 0);
        $formCategoryId = (int) ($_POST['category_id'] ?? 0);
        $formJudul = trim((string) ($_POST['judul'] ?? ''));
        $formIsi = trim((string) ($_POST['isi'] ?? ''));

        if ($editId <= 0) {
            set_flash('error', 'ID pengaduan tidak valid.');
            redirect_to('pelapor/pengaduan.php');
        }

        $ownerStmt = $pdo->prepare('SELECT id, nomor_pengaduan, status, foto FROM complaints WHERE id = ? AND user_id = ? LIMIT 1');
        $ownerStmt->execute([$editId, $userId]);
        $existing = $ownerStmt->fetch();

        if (!$existing) {
            set_flash('error', 'Pengaduan tidak ditemukan atau Anda tidak memiliki akses.');
            redirect_to('pelapor/pengaduan.php');
        }

        $formFoto = (string) ($existing['foto'] ?? '');

        if (normalize_status((string) $existing['status']) !== 'Baru') {
            set_flash('error', 'Pengaduan ' . $existing['nomor_pengaduan'] . ' sudah diproses atau selesai sehingga tidak dapat diubah.');
            redirect_to('pelapor/pengaduan.php');
        }

        if ($formCategoryId <= 0) {
            $errors[] = 'Silakan pilih kategori pengaduan.';
        } else {
            $catStmt = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
            $catStmt->execute([$formCategoryId]);
            if (!$catStmt->fetch()) {
                $errors[] = 'Kategori yang dipilih tidak ditemukan.';
            }
        }

        if ($formJudul === '' || mb_strlen($formJudul) > 150) {
            $errors[] = 'Judul pengaduan wajib diisi (maksimal 150 karakter).';
        }
        if ($formIsi === '') {
            $errors[] = 'Isi pengaduan wajib diisi.';
        }

        $removeOldFoto = isset($_POST['hapus_foto']) && (string) $_POST['hapus_foto'] === '1';
        $newFoto = null;
        if (empty($errors)) {
            $newFoto = handle_complaint_photo_upload($_FILES['foto'] ?? [], $errors);
        }

        if (empty($errors)) {
            $finalFoto = $formFoto !== '' ? $formFoto : null;
            if ($newFoto !== null) {
                $finalFoto = $newFoto;
            } elseif ($removeOldFoto) {
                $finalFoto = null;
            }

            try {
                $updateStmt = $pdo->prepare('
                    UPDATE complaints
                    SET category_id = ?, judul = ?, isi = ?, foto = ?
                    WHERE id = ? AND user_id = ?
                ');
                $updateStmt->execute([$formCategoryId, $formJudul, $formIsi, $finalFoto, $editId, $userId]);
            } catch (Throwable $e) {
                delete_complaint_photo($newFoto);
                throw $e;
            }

            if ($formFoto !== '' && ($newFoto !== null || $removeOldFoto)) {
                delete_complaint_photo($formFoto);
            }

            set_flash('success', 'Pengaduan ' . $existing['nomor_pengaduan'] . ' berhasil diperbarui.');
            redirect_to('pelapor/pengaduan.php');
        } elseif ($newFoto !== null) {
            delete_complaint_photo($newFoto);
        }
    } elseif ($action === 'delete') {
        $deleteId = (int) ($_POST['id'] ?? 0);
        if ($deleteId <= 0) {
            set_flash('error', 'ID pengaduan tidak valid.');
            redirect_to('pelapor/pengaduan.php');
        }

        $ownerStmt = $pdo->prepare('SELECT id, nomor_pengaduan, status, foto FROM complaints WHERE id = ? AND user_id = ? LIMIT 1');
        $ownerStmt->execute([$deleteId, $userId]);
        $existing = $ownerStmt->fetch();

        if (!$existing) {
            set_flash('error', 'Pengaduan tidak ditemukan atau Anda tidak memiliki akses.');
            redirect_to('pelapor/pengaduan.php');
        }

        if (normalize_status((string) $existing['status']) !== 'Baru') {
            set_flash('error', 'Pengaduan ' . $existing['nomor_pengaduan'] . ' sudah diproses atau selesai sehingga tidak dapat dihapus.');
            redirect_to('pelapor/pengaduan.php');
        }

        $delStmt = $pdo->prepare('DELETE FROM complaints WHERE id = ? AND user_id = ?');
        $delStmt->execute([$deleteId, $userId]);
        delete_complaint_photo($existing['foto'] ?? null);

        set_flash('success', 'Pengaduan ' . $existing['nomor_pengaduan'] . ' berhasil dihapus.');
        redirect_to('pelapor/pengaduan.php');
    }
} elseif ($editId > 0) {
    $editStmt = $pdo->prepare('SELECT id, category_id, judul, isi, foto, status FROM complaints WHERE id = ? AND user_id = ? LIMIT 1');
    $editStmt->execute([$editId, $userId]);
    $editingComplaint = $editStmt->fetch();

    if (!$editingComplaint) {
        set_flash('error', 'Pengaduan tidak ditemukan atau Anda tidak memiliki akses.');
        redirect_to('pelapor/pengaduan.php');
    }

    if (normalize_status((string) $editingComplaint['status']) !== 'Baru') {
        set_flash('error', 'Hanya pengaduan berstatus "Baru" yang dapat diubah.');
        redirect_to('pelapor/pengaduan.php');
    }

    $formMode = 'update';
    $formCategoryId = (int) $editingComplaint['category_id'];
    $formJudul = $editingComplaint['judul'];
    $formIsi = $editingComplaint['isi'];
    $formFoto = (string) ($editingComplaint['foto'] ?? '');
}

$openModal = ($formMode === 'update') || !empty($errors) || $openCreateFromQuery;

// Ringkasan status milik pelapor yang sedang login
$statusCounts = ['Baru' => 0, 'Diproses' => 0, 'Selesai' => 0];
$countStmt = $pdo->prepare('SELECT status, COUNT(*) AS total FROM complaints WHERE user_id = ? GROUP BY status');
$countStmt->execute([$userId]);
foreach ($countStmt->fetchAll() as $row) {
    $statusKey = normalize_status((string) $row['status']);
    if (isset($statusCounts[$statusKey])) {
        $statusCounts[$statusKey] += (int) $row['total'];
    }
}
$totalMine = array_sum($statusCounts);
$completionRate = $totalMine > 0 ? (int) round(($statusCounts['Selesai'] / $totalMine) * 100) : 0;

// Filter GET
$filterStatus = trim((string) ($_GET['status'] ?? ''));
if (!in_array($filterStatus, ['Baru', 'Diproses', 'Selesai'], true)) {
    $filterStatus = '';
}
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$sql = '
    SELECT
        c.id,
        c.nomor_pengaduan,
        c.judul,
        c.tanggal,
        c.status,
        cat.nama_kategori
    FROM complaints c
    INNER JOIN categories cat ON cat.id = c.category_id
    WHERE c.user_id = ?
';
$params = [$userId];

if ($filterStatus !== '') {
    $sql .= ' AND c.status = ?';
    $params[] = $filterStatus;
}

if ($searchQuery !== '') {
    $sql .= ' AND (c.nomor_pengaduan LIKE ? OR c.judul LIKE ?)';
    $like = '%' . $searchQuery . '%';
    $params[] = $like;
    $params[] = $like;
}

$sql .= ' ORDER BY c.tanggal DESC, c.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

// Detail pengaduan untuk modal (isolasi IDOR: wajib cocok dengan user_id)
$selectedDetail = null;
$detailId = (int) ($_GET['detail'] ?? 0);
if ($detailId > 0) {
    $selectedDetail = fetch_complaint_detail($pdo, $detailId, $userId);
    if ($selectedDetail === null) {
        set_flash('error', 'Pengaduan tidak ditemukan atau Anda tidak memiliki akses ke pengaduan tersebut.');
        redirect_to('pelapor/pengaduan.php');
    }
}

$baseFilterParams = array_filter([
    'status' => $filterStatus,
    'q'      => $searchQuery,
], static fn (string $val): bool => $val !== '');

render_app_header(
    'Pengaduan Saya',
    'pengaduan',
    'Kirim pengaduan baru, kelola laporan berstatus Baru, dan pantau perkembangan tindak lanjutnya.'
);
?>

<section class="stats-grid stats-grid-4" aria-label="Ringkasan Pengaduan Saya">
    <?php
    render_kpi_card(
        'Total Laporan',
        $totalMine,
        'total',
        'orange',
        'Laporan Anda',
        'Semua',
        'neutral',
        'pelapor/pengaduan.php',
        $filterStatus === ''
    );
    render_kpi_card(
        'Baru',
        $statusCounts['Baru'],
        'pending',
        'amber',
        'Dapat diubah/dihapus',
        'Menunggu',
        'orange',
        'pelapor/pengaduan.php?status=Baru',
        $filterStatus === 'Baru'
    );
    render_kpi_card(
        'Diproses',
        $statusCounts['Diproses'],
        'categories',
        'purple',
        'Sedang ditangani',
        'Aktif',
        'blue',
        'pelapor/pengaduan.php?status=Diproses',
        $filterStatus === 'Diproses'
    );
    render_kpi_card(
        'Selesai',
        $statusCounts['Selesai'],
        'done',
        'green',
        'Tingkat selesai',
        $completionRate . '% tuntas',
        'green',
        'pelapor/pengaduan.php?status=Selesai',
        $filterStatus === 'Selesai'
    );
    ?>
</section>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Riwayat Pengaduan Saya</h2>
            <p class="panel-sub">Menampilkan <?= count($complaints) ?> pengaduan milik akun Anda. Laporan berstatus <strong>Baru</strong> masih dapat diubah atau dihapus.</p>
        </div>

        <div class="filter-bar">
            <form method="get" action="<?= e(app_url('pelapor/pengaduan.php')) ?>" class="filter-bar">
                <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
                <input
                    type="text"
                    name="q"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Cari nomor atau judul..."
                    aria-label="Cari pengaduan"
                >
                <button type="submit" class="btn btn-secondary">Cari</button>
                <?php if ($filterStatus !== '' || $searchQuery !== ''): ?>
                    <a href="<?= e(app_url('pelapor/pengaduan.php')) ?>" class="btn btn-outline">Reset</a>
                <?php endif; ?>
            </form>
            <button type="button" id="openAddComplaintModal" class="btn btn-primary">
                + Buat Pengaduan Baru
            </button>
        </div>
    </div>

    <div class="pill-tabs" role="tablist" aria-label="Tab status pengaduan saya">
        <a href="<?= e(app_url('pelapor/pengaduan.php')) ?>" class="pill-tab<?= $filterStatus === '' ? ' is-active' : '' ?>">
            Semua (<?= $totalMine ?>)
        </a>
        <a href="<?= e(app_url('pelapor/pengaduan.php?status=Baru')) ?>" class="pill-tab<?= $filterStatus === 'Baru' ? ' is-active' : '' ?>">
            Baru (<?= $statusCounts['Baru'] ?>)
        </a>
        <a href="<?= e(app_url('pelapor/pengaduan.php?status=Diproses')) ?>" class="pill-tab<?= $filterStatus === 'Diproses' ? ' is-active' : '' ?>">
            Diproses (<?= $statusCounts['Diproses'] ?>)
        </a>
        <a href="<?= e(app_url('pelapor/pengaduan.php?status=Selesai')) ?>" class="pill-tab<?= $filterStatus === 'Selesai' ? ' is-active' : '' ?>">
            Selesai (<?= $statusCounts['Selesai'] ?>)
        </a>
    </div>

    <?php if (empty($complaints)): ?>
        <div class="empty-state">
            <?php if ($totalMine === 0): ?>
                <p>Anda belum memiliki pengaduan yang tercatat.</p>
                <button type="button" id="openAddComplaintEmpty" class="btn btn-primary">+ Buat Pengaduan Pertama</button>
            <?php else: ?>
                <p>Tidak ada pengaduan yang sesuai dengan filter saat ini.</p>
                <a href="<?= e(app_url('pelapor/pengaduan.php')) ?>" class="btn btn-outline">Tampilkan Semua</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Tanggal</th>
                        <th>Kategori</th>
                        <th>Judul Pengaduan</th>
                        <th>Status</th>
                        <th class="col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($complaints as $item): ?>
                        <?php
                        $itemStatus = normalize_status((string) $item['status']);
                        $canModify = $itemStatus === 'Baru';
                        $isEditingRow = ($formMode === 'update' && (int) $item['id'] === $editId)
                            || ($selectedDetail !== null && (int) $selectedDetail['id'] === (int) $item['id']);
                        $detailParams = $baseFilterParams;
                        $detailParams['detail'] = (string) $item['id'];
                        $detailHref = 'pelapor/pengaduan.php?' . http_build_query($detailParams);
                        ?>
                        <tr class="<?= $isEditingRow ? 'is-editing-row' : '' ?>">
                            <td class="col-mono"><?= e($item['nomor_pengaduan']) ?></td>
                            <td class="col-date"><?= e(format_tanggal($item['tanggal'])) ?></td>
                            <td><?= e($item['nama_kategori']) ?></td>
                            <td><strong><?= e($item['judul']) ?></strong></td>
                            <td>
                                <span class="badge <?= e(status_badge_class($itemStatus)) ?>">
                                    <?= e($itemStatus) ?>
                                </span>
                            </td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    <a href="<?= e(app_url($detailHref)) ?>" class="btn btn-sm btn-outline">
                                        Detail
                                    </a>
                                    <?php if ($canModify): ?>
                                        <a href="<?= e(app_url('pelapor/pengaduan.php?edit=' . (int) $item['id'])) ?>" class="btn btn-sm btn-outline">
                                            Ubah
                                        </a>
                                        <form
                                            method="post"
                                            action="<?= e(app_url('pelapor/pengaduan.php')) ?>"
                                            onsubmit="return confirm(<?= e((string) json_encode('Hapus pengaduan ' . $item['nomor_pengaduan'] . '?')) ?>);"
                                        >
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-outline">Hapus</button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-outline" disabled title="Laporan yang sudah diproses atau selesai tidak dapat diubah">
                                            Ubah
                                        </button>
                                        <button type="button" class="btn btn-sm btn-danger-outline" disabled title="Laporan yang sudah diproses atau selesai tidak dapat dihapus">
                                            Hapus
                                        </button>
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
    id="complaintModal"
    class="modal-backdrop"
    role="dialog"
    aria-modal="true"
    aria-labelledby="complaintModalTitle"
    <?= $openModal ? '' : 'hidden' ?>
>
    <div class="modal-dialog">
        <div class="modal-header">
            <div>
                <h2 id="complaintModalTitle"><?= $formMode === 'update' ? 'Ubah Pengaduan' : 'Buat Pengaduan Baru' ?></h2>
                <p class="modal-sub">
                    <?= $formMode === 'update'
                        ? 'Perbarui kategori, judul, atau isi pengaduan Anda sebelum diproses petugas.'
                        : 'Nomor pengaduan dan tanggal pencatatan dibuat otomatis setelah dikirim.' ?>
                </p>
            </div>
            <button type="button" id="closeComplaintModal" class="modal-close-btn" aria-label="Tutup modal">&times;</button>
        </div>

        <div class="modal-body">
            <?php if (empty($categories)): ?>
                <div class="alert alert-error" role="alert">
                    Belum ada kategori layanan yang tersedia. Hubungi admin sekolah untuk menambahkan kategori terlebih dahulu.
                </div>
            <?php else: ?>
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-error" role="alert">
                        <ul class="error-list">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" action="<?= e(app_url('pelapor/pengaduan.php')) ?>" enctype="multipart/form-data" class="stack-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= e($formMode) ?>">
                    <?php if ($formMode === 'update'): ?>
                        <input type="hidden" name="id" value="<?= $editId ?>">
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="category_id">Kategori Layanan</label>
                        <select id="category_id" name="category_id" required>
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['id'] ?>" <?= $formCategoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="judul">Judul Pengaduan</label>
                        <input
                            type="text"
                            id="judul"
                            name="judul"
                            value="<?= e($formJudul) ?>"
                            maxlength="150"
                            placeholder="Contoh: Lampu kelas XII TKJ 1 mati"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="isi">Isi / Rincian Pengaduan</label>
                        <textarea
                            id="isi"
                            name="isi"
                            rows="4"
                            placeholder="Jelaskan lokasi, waktu kejadian, dan rincian masalah yang ditemukan..."
                            required
                        ><?= e($formIsi) ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="foto">Lampiran Foto (Opsional)</label>
                        <div class="foto-dropzone" id="fotoDropzone" tabindex="0" role="button" aria-label="Unggah atau seret foto ke sini">
                            <input
                                type="file"
                                id="foto"
                                name="foto"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                class="foto-dropzone-input"
                            >
                            <div class="foto-dropzone-icon" aria-hidden="true">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                    <polyline points="17 8 12 3 7 8"/>
                                    <line x1="12" y1="3" x2="12" y2="15"/>
                                </svg>
                            </div>
                            <div class="foto-dropzone-title">Seret &amp; lepas foto di sini</div>
                            <div class="foto-dropzone-sub">atau <span class="foto-dropzone-browse">pilih file dari perangkat</span></div>
                            <div class="foto-dropzone-meta">JPG, PNG, WEBP, GIF &middot; Maks. 3 MB</div>
                        </div>
                        <p class="foto-dropzone-error" id="fotoDropzoneError" hidden></p>

                        <?php if ($formMode === 'update' && $formFoto !== ''): ?>
                            <div class="foto-preview-box" id="fotoPreviewBox">
                                <div class="foto-preview-row">
                                    <img src="<?= e(app_url($formFoto)) ?>" alt="Foto pengaduan saat ini" class="foto-preview-img" id="fotoPreviewImg">
                                    <div class="foto-preview-info">
                                        <strong id="fotoFileName">Foto lampiran saat ini</strong>
                                        <span id="fotoFileSize">Tersimpan di laporan</span>
                                    </div>
                                </div>
                                <label class="foto-remove-check" id="fotoRemoveLabel">
                                    <input type="checkbox" name="hapus_foto" value="1">
                                    <span>Hapus foto lampiran saat ini</span>
                                </label>
                            </div>
                        <?php else: ?>
                            <div class="foto-preview-box" id="fotoPreviewBox" hidden>
                                <div class="foto-preview-row">
                                    <img src="" alt="Pratinjau foto" class="foto-preview-img" id="fotoPreviewImg">
                                    <div class="foto-preview-info">
                                        <strong id="fotoFileName">Pratinjau foto</strong>
                                        <span id="fotoFileSize"></span>
                                    </div>
                                    <button type="button" id="clearSelectedFotoBtn" class="btn btn-sm btn-outline">Hapus</button>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <?= $formMode === 'update' ? 'Simpan Perubahan' : 'Kirim Pengaduan' ?>
                        </button>
                        <button type="button" id="cancelComplaintModal" class="btn btn-outline">Batal</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('complaintModal');
    var openBtn = document.getElementById('openAddComplaintModal');
    var openEmptyBtn = document.getElementById('openAddComplaintEmpty');
    var closeBtn = document.getElementById('closeComplaintModal');
    var cancelBtn = document.getElementById('cancelComplaintModal');
    var categoryInput = document.getElementById('category_id');
    var shouldRedirectOnClose = <?= ($formMode === 'update' || $openCreateFromQuery) ? 'true' : 'false' ?>;
    var baseUrl = <?= json_encode(app_url('pelapor/pengaduan.php')) ?>;

    function openModal() {
        modal.hidden = false;
        if (categoryInput) {
            categoryInput.focus();
        }
    }

    function closeModal() {
        if (shouldRedirectOnClose) {
            window.location.href = baseUrl;
            return;
        }
        modal.hidden = true;
    }

    if (openBtn) {
        openBtn.addEventListener('click', openModal);
    }
    if (openEmptyBtn) {
        openEmptyBtn.addEventListener('click', openModal);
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

    var fotoInput = document.getElementById('foto');
    var fotoDropzone = document.getElementById('fotoDropzone');
    var fotoError = document.getElementById('fotoDropzoneError');
    var fotoPreviewBox = document.getElementById('fotoPreviewBox');
    var fotoPreviewImg = document.getElementById('fotoPreviewImg');
    var fotoFileName = document.getElementById('fotoFileName');
    var fotoFileSize = document.getElementById('fotoFileSize');
    var clearFotoBtn = document.getElementById('clearSelectedFotoBtn');
    var allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    var maxBytes = 3 * 1024 * 1024;

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function showFotoError(msg) {
        if (!fotoError) return;
        if (msg) {
            fotoError.textContent = msg;
            fotoError.hidden = false;
        } else {
            fotoError.textContent = '';
            fotoError.hidden = true;
        }
    }

    function renderSelectedFile(file) {
        if (!file) {
            if (fotoPreviewBox && clearFotoBtn) {
                fotoPreviewBox.hidden = true;
            }
            return;
        }
        if (allowedTypes.indexOf(file.type) === -1) {
            showFotoError('Format foto harus JPG, PNG, WEBP, atau GIF.');
            if (fotoInput) fotoInput.value = '';
            return;
        }
        if (file.size > maxBytes) {
            showFotoError('Ukuran foto terlalu besar. Maksimal 3 MB.');
            if (fotoInput) fotoInput.value = '';
            return;
        }

        showFotoError('');
        var reader = new FileReader();
        reader.onload = function (ev) {
            if (fotoPreviewImg) {
                fotoPreviewImg.src = String(ev.target && ev.target.result ? ev.target.result : '');
            }
            if (fotoFileName) {
                fotoFileName.textContent = file.name;
            }
            if (fotoFileSize) {
                fotoFileSize.textContent = formatBytes(file.size);
            }
            if (fotoPreviewBox) {
                fotoPreviewBox.hidden = false;
            }
        };
        reader.readAsDataURL(file);
    }

    if (fotoInput && fotoDropzone) {
        fotoDropzone.addEventListener('click', function (e) {
            if (e.target !== fotoInput) {
                fotoInput.click();
            }
        });

        fotoDropzone.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                fotoInput.click();
            }
        });

        fotoInput.addEventListener('change', function () {
            var file = fotoInput.files && fotoInput.files[0];
            renderSelectedFile(file);
        });

        ['dragenter', 'dragover'].forEach(function (evtName) {
            fotoDropzone.addEventListener(evtName, function (e) {
                e.preventDefault();
                e.stopPropagation();
                fotoDropzone.classList.add('is-dragover');
            });
        });

        ['dragleave', 'drop'].forEach(function (evtName) {
            fotoDropzone.addEventListener(evtName, function (e) {
                e.preventDefault();
                e.stopPropagation();
                fotoDropzone.classList.remove('is-dragover');
            });
        });

        fotoDropzone.addEventListener('drop', function (e) {
            var files = e.dataTransfer && e.dataTransfer.files;
            if (!files || !files.length) return;
            var file = files[0];
            if (typeof DataTransfer !== 'undefined') {
                var dt = new DataTransfer();
                dt.items.add(file);
                fotoInput.files = dt.files;
            }
            renderSelectedFile(file);
        });
    }

    if (clearFotoBtn && fotoInput && fotoPreviewBox) {
        clearFotoBtn.addEventListener('click', function () {
            fotoInput.value = '';
            fotoPreviewBox.hidden = true;
            if (fotoPreviewImg) fotoPreviewImg.src = '';
            showFotoError('');
        });
    }
})();
</script>

<?php
$closeDetailUrl = 'pelapor/pengaduan.php' . ($baseFilterParams ? '?' . http_build_query($baseFilterParams) : '');
render_complaint_detail_modal($selectedDetail, $closeDetailUrl);
?>

<?php render_app_footer(); ?>
