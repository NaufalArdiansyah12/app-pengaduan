<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('admin');

$pdo = get_db();
$errors = [];
$formMode = 'create';
$editId = (int) ($_GET['edit'] ?? 0);
$formNamaKategori = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba kembali.';
    } elseif ($action === 'create') {
        $formMode = 'create';
        $formNamaKategori = trim((string) ($_POST['nama_kategori'] ?? ''));

        if ($formNamaKategori === '' || mb_strlen($formNamaKategori) > 100) {
            $errors[] = 'Nama kategori wajib diisi (maksimal 100 karakter).';
        } else {
            $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE LOWER(nama_kategori) = LOWER(?) LIMIT 1');
            $dupStmt->execute([$formNamaKategori]);
            if ($dupStmt->fetch()) {
                $errors[] = 'Kategori "' . $formNamaKategori . '" sudah tersedia.';
            } else {
                $insertStmt = $pdo->prepare('INSERT INTO categories (nama_kategori) VALUES (?)');
                $insertStmt->execute([$formNamaKategori]);
                set_flash('success', 'Kategori "' . $formNamaKategori . '" berhasil ditambahkan.');
                redirect_to('admin/kategori.php');
            }
        }
    } elseif ($action === 'update') {
        $formMode = 'update';
        $editId = (int) ($_POST['id'] ?? 0);
        $formNamaKategori = trim((string) ($_POST['nama_kategori'] ?? ''));

        if ($editId <= 0) {
            set_flash('error', 'ID kategori tidak valid.');
            redirect_to('admin/kategori.php');
        }

        $targetStmt = $pdo->prepare('SELECT id, nama_kategori FROM categories WHERE id = ? LIMIT 1');
        $targetStmt->execute([$editId]);
        if (!$targetStmt->fetch()) {
            set_flash('error', 'Kategori tidak ditemukan.');
            redirect_to('admin/kategori.php');
        }

        if ($formNamaKategori === '' || mb_strlen($formNamaKategori) > 100) {
            $errors[] = 'Nama kategori wajib diisi (maksimal 100 karakter).';
        } else {
            $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE LOWER(nama_kategori) = LOWER(?) AND id != ? LIMIT 1');
            $dupStmt->execute([$formNamaKategori, $editId]);
            if ($dupStmt->fetch()) {
                $errors[] = 'Nama kategori "' . $formNamaKategori . '" sudah digunakan kategori lain.';
            } else {
                $updateStmt = $pdo->prepare('UPDATE categories SET nama_kategori = ? WHERE id = ?');
                $updateStmt->execute([$formNamaKategori, $editId]);
                set_flash('success', 'Kategori berhasil diperbarui menjadi "' . $formNamaKategori . '".');
                redirect_to('admin/kategori.php');
            }
        }
    } elseif ($action === 'delete') {
        $deleteId = (int) ($_POST['id'] ?? 0);
        if ($deleteId <= 0) {
            set_flash('error', 'ID kategori tidak valid.');
            redirect_to('admin/kategori.php');
        }

        $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM complaints WHERE category_id = ?');
        $usedStmt->execute([$deleteId]);
        $usedCount = (int) $usedStmt->fetchColumn();

        if ($usedCount > 0) {
            set_flash('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh ' . $usedCount . ' pengaduan.');
            redirect_to('admin/kategori.php');
        }

        $delStmt = $pdo->prepare('DELETE FROM categories WHERE id = ?');
        $delStmt->execute([$deleteId]);
        set_flash('success', 'Kategori berhasil dihapus.');
        redirect_to('admin/kategori.php');
    }
} elseif ($editId > 0) {
    $editStmt = $pdo->prepare('SELECT id, nama_kategori FROM categories WHERE id = ? LIMIT 1');
    $editStmt->execute([$editId]);
    $editingCategory = $editStmt->fetch();

    if ($editingCategory) {
        $formMode = 'update';
        $formNamaKategori = $editingCategory['nama_kategori'];
    } else {
        set_flash('error', 'Kategori yang akan diubah tidak ditemukan.');
        redirect_to('admin/kategori.php');
    }
}

$openModal = ($formMode === 'update') || !empty($errors);

// Ambil semua kategori untuk statistik card & pill tab
$allCategories = $pdo->query('
    SELECT
        cat.id,
        cat.nama_kategori,
        COUNT(c.id) AS total_pengaduan
    FROM categories cat
    LEFT JOIN complaints c ON c.category_id = cat.id
    GROUP BY cat.id, cat.nama_kategori
    ORDER BY cat.id ASC
')->fetchAll();

$totalCategories = count($allCategories);
$usedCategoriesCount = 0;
$unusedCategoriesCount = 0;
$totalComplaintsInCategories = 0;

foreach ($allCategories as $row) {
    $cnt = (int) $row['total_pengaduan'];
    $totalComplaintsInCategories += $cnt;
    if ($cnt > 0) {
        $usedCategoriesCount++;
    } else {
        $unusedCategoriesCount++;
    }
}

// Filter GET
$filterUsage = trim((string) ($_GET['filter'] ?? ''));
if (!in_array($filterUsage, ['terpakai', 'kosong'], true)) {
    $filterUsage = '';
}
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$categories = array_values(array_filter($allCategories, static function (array $row) use ($filterUsage, $searchQuery): bool {
    $cnt = (int) $row['total_pengaduan'];
    if ($filterUsage === 'terpakai' && $cnt === 0) {
        return false;
    }
    if ($filterUsage === 'kosong' && $cnt > 0) {
        return false;
    }
    if ($searchQuery !== '' && stripos((string) $row['nama_kategori'], $searchQuery) === false) {
        return false;
    }

    return true;
}));

render_app_header(
    'Kelola Kategori',
    'kategori',
    'Tambah, ubah, dan hapus kategori layanan pengaduan dalam satu halaman.'
);
?>

<section class="stats-grid stats-grid-4" aria-label="Ringkasan Kategori Layanan">
    <?php
    render_kpi_card(
        'Total Kategori',
        $totalCategories,
        'categories',
        'orange',
        'Seluruh kategori aktif',
        'Semua',
        'neutral',
        'admin/kategori.php',
        $filterUsage === ''
    );
    render_kpi_card(
        'Kategori Terpakai',
        $usedCategoriesCount,
        'done',
        'amber',
        'Sudah ada pengaduan',
        'Terpakai',
        'amber',
        'admin/kategori.php?filter=terpakai',
        $filterUsage === 'terpakai'
    );
    render_kpi_card(
        'Belum Terpakai',
        $unusedCategoriesCount,
        'pending',
        'purple',
        'Belum ada laporan',
        'Kosong',
        'blue',
        'admin/kategori.php?filter=kosong',
        $filterUsage === 'kosong'
    );
    render_kpi_card(
        'Total Pengaduan',
        $totalComplaintsInCategories,
        'total',
        'green',
        'Tercatat di kategori',
        'Lihat laporan',
        'green',
        'admin/laporan.php'
    );
    ?>
</section>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Daftar Kategori Pengaduan</h2>
            <p class="panel-sub">Menampilkan <?= count($categories) ?> dari <?= $totalCategories ?> kategori tersedia.</p>
        </div>

        <div class="filter-bar">
            <form method="get" action="<?= e(app_url('admin/kategori.php')) ?>" class="filter-bar">
                <input type="hidden" name="filter" value="<?= e($filterUsage) ?>">
                <input
                    type="text"
                    name="q"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Cari nama kategori..."
                    aria-label="Cari nama kategori"
                >
                <button type="submit" class="btn btn-secondary">Cari</button>
                <?php if ($filterUsage !== '' || $searchQuery !== ''): ?>
                    <a href="<?= e(app_url('admin/kategori.php')) ?>" class="btn btn-outline">Reset</a>
                <?php endif; ?>
            </form>
            <button type="button" id="openAddCategoryModal" class="btn btn-primary">
                + Tambah Kategori Baru
            </button>
        </div>
    </div>

    <div class="pill-tabs" role="tablist" aria-label="Filter status pemakaian kategori">
        <a href="<?= e(app_url('admin/kategori.php' . ($searchQuery !== '' ? '?q=' . urlencode($searchQuery) : ''))) ?>"
           class="pill-tab<?= $filterUsage === '' ? ' is-active' : '' ?>">
            Semua (<?= $totalCategories ?>)
        </a>
        <a href="<?= e(app_url('admin/kategori.php?filter=terpakai' . ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : ''))) ?>"
           class="pill-tab<?= $filterUsage === 'terpakai' ? ' is-active' : '' ?>">
            Terpakai (<?= $usedCategoriesCount ?>)
        </a>
        <a href="<?= e(app_url('admin/kategori.php?filter=kosong' . ($searchQuery !== '' ? '&q=' . urlencode($searchQuery) : ''))) ?>"
           class="pill-tab<?= $filterUsage === 'kosong' ? ' is-active' : '' ?>">
            Belum Terpakai (<?= $unusedCategoriesCount ?>)
        </a>
    </div>

    <?php if (empty($categories)): ?>
        <div class="empty-state">
            <?php if ($totalCategories === 0): ?>
                <p>Belum ada kategori pengaduan yang terdaftar.</p>
            <?php else: ?>
                <p>Tidak ada kategori yang cocok dengan filter pencarian.</p>
                <a href="<?= e(app_url('admin/kategori.php')) ?>" class="btn btn-outline">Tampilkan Semua Kategori</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="col-num">No</th>
                        <th>Nama Kategori</th>
                        <th class="col-num">Dipakai</th>
                        <th>Keterangan</th>
                        <th class="col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categories as $index => $cat): ?>
                        <?php
                        $isEditingCat = $formMode === 'update' && (int) $cat['id'] === $editId;
                        $usedTotal = (int) $cat['total_pengaduan'];
                        ?>
                        <tr class="<?= $isEditingCat ? 'is-editing-row' : '' ?>">
                            <td class="col-num"><?= $index + 1 ?></td>
                            <td><strong><?= e($cat['nama_kategori']) ?></strong></td>
                            <td class="col-num"><?= $usedTotal ?></td>
                            <td>
                                <?php if ($usedTotal > 0): ?>
                                    <span class="kpi-pill kpi-pill-green">Aktif digunakan</span>
                                <?php else: ?>
                                    <span class="kpi-pill kpi-pill-neutral">Belum ada laporan</span>
                                <?php endif; ?>
                            </td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    <a href="<?= e(app_url('admin/kategori.php?edit=' . (int) $cat['id'])) ?>" class="btn btn-sm btn-outline">
                                        Ubah
                                    </a>
                                    <form
                                        method="post"
                                        action="<?= e(app_url('admin/kategori.php')) ?>"
                                        onsubmit="return confirm(<?= e((string) json_encode('Hapus kategori ' . $cat['nama_kategori'] . '?')) ?>);"
                                    >
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-danger-outline">Hapus</button>
                                    </form>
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
    id="categoryModal"
    class="modal-backdrop"
    role="dialog"
    aria-modal="true"
    aria-labelledby="categoryModalTitle"
    <?= $openModal ? '' : 'hidden' ?>
>
    <div class="modal-dialog">
        <div class="modal-header">
            <div>
                <h2 id="categoryModalTitle"><?= $formMode === 'update' ? 'Ubah Kategori' : 'Tambah Kategori Baru' ?></h2>
                <p class="modal-sub">
                    <?= $formMode === 'update'
                        ? 'Perbarui nama kategori layanan pengaduan.'
                        : 'Tambahkan kategori layanan baru agar dapat dipilih oleh Pelapor.' ?>
                </p>
            </div>
            <button type="button" id="closeCategoryModal" class="modal-close-btn" aria-label="Tutup modal">&times;</button>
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

            <form method="post" action="<?= e(app_url('admin/kategori.php')) ?>" class="stack-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= e($formMode) ?>">
                <?php if ($formMode === 'update'): ?>
                    <input type="hidden" name="id" value="<?= $editId ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="nama_kategori">Nama Kategori</label>
                    <input
                        type="text"
                        id="nama_kategori"
                        name="nama_kategori"
                        value="<?= e($formNamaKategori) ?>"
                        maxlength="100"
                        placeholder="Contoh: Jaringan &amp; Internet"
                        required
                    >
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <?= $formMode === 'update' ? 'Simpan Perubahan' : 'Tambah Kategori' ?>
                    </button>
                    <button type="button" id="cancelCategoryModal" class="btn btn-outline">Batal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    var modal = document.getElementById('categoryModal');
    var openBtn = document.getElementById('openAddCategoryModal');
    var closeBtn = document.getElementById('closeCategoryModal');
    var cancelBtn = document.getElementById('cancelCategoryModal');
    var namaInput = document.getElementById('nama_kategori');
    var isEditMode = <?= $formMode === 'update' ? 'true' : 'false' ?>;
    var baseUrl = <?= json_encode(app_url('admin/kategori.php')) ?>;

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
