<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('petugas');

$pdo = get_db();

$statusCounts = fetch_complaint_status_counts($pdo);
$totalAll = array_sum($statusCounts);
$completionRate = $totalAll > 0 ? (int) round(($statusCounts['Selesai'] / $totalAll) * 100) : 0;

$categories = $pdo->query('SELECT id, nama_kategori FROM categories ORDER BY id ASC')->fetchAll();

// Filter GET
$filterStatus = trim((string) ($_GET['status'] ?? ''));
if (!in_array($filterStatus, ['Baru', 'Diproses', 'Selesai'], true)) {
    $filterStatus = '';
}
$filterCategory = (int) ($_GET['category_id'] ?? 0);
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$complaints = fetch_complaints_report(
    $pdo,
    [
        'status'      => $filterStatus,
        'category_id' => $filterCategory,
        'q'           => $searchQuery,
    ],
    "FIELD(c.status, 'Baru', 'Diproses', 'Selesai'), c.tanggal DESC, c.id DESC"
);

$detailId = (int) ($_GET['detail'] ?? 0);
$selectedDetail = null;
if ($detailId > 0) {
    $selectedDetail = fetch_complaint_detail($pdo, $detailId);
    if ($selectedDetail === null) {
        set_flash('error', 'Data pengaduan tidak ditemukan.');
        redirect_to('petugas/kelola_pengaduan.php');
    }
}

$baseFilterParams = array_filter([
    'status'      => $filterStatus,
    'category_id' => $filterCategory > 0 ? (string) $filterCategory : '',
    'q'           => $searchQuery,
], static fn (string $val): bool => $val !== '');

render_app_header(
    'Kelola Pengaduan',
    'kelola',
    'Tinjau seluruh pengaduan masuk, filter kategori/status, dan perbarui status penanganannya.'
);
?>

<section class="stats-grid stats-grid-4" aria-label="Ringkasan Pengaduan">
    <?php
    render_kpi_card(
        'Total Pengaduan',
        $totalAll,
        'total',
        'orange',
        'Seluruh laporan masuk',
        'Semua',
        'neutral',
        'petugas/kelola_pengaduan.php',
        $filterStatus === ''
    );
    render_kpi_card(
        'Menunggu (Baru)',
        $statusCounts['Baru'],
        'pending',
        'amber',
        'Belum ditindaklanjuti',
        'Perlu tinjau',
        'orange',
        'petugas/kelola_pengaduan.php?status=Baru',
        $filterStatus === 'Baru'
    );
    render_kpi_card(
        'Sedang Diproses',
        $statusCounts['Diproses'],
        'categories',
        'purple',
        'Dalam penanganan',
        'Aktif',
        'blue',
        'petugas/kelola_pengaduan.php?status=Diproses',
        $filterStatus === 'Diproses'
    );
    render_kpi_card(
        'Selesai',
        $statusCounts['Selesai'],
        'done',
        'green',
        'Tingkat tuntas',
        $completionRate . '% selesai',
        'green',
        'petugas/kelola_pengaduan.php?status=Selesai',
        $filterStatus === 'Selesai'
    );
    ?>
</section>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Daftar Pengaduan Masuk</h2>
            <p class="panel-sub">Menampilkan <?= count($complaints) ?> pengaduan.</p>
        </div>

        <form method="get" action="<?= e(app_url('petugas/kelola_pengaduan.php')) ?>" class="filter-bar">
            <select name="status" aria-label="Filter status">
                <option value="">Semua Status</option>
                <option value="Baru" <?= $filterStatus === 'Baru' ? 'selected' : '' ?>>Baru</option>
                <option value="Diproses" <?= $filterStatus === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                <option value="Selesai" <?= $filterStatus === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
            </select>

            <select name="category_id" aria-label="Filter kategori">
                <option value="0">Semua Kategori</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>" <?= $filterCategory === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['nama_kategori']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <input
                type="text"
                name="q"
                value="<?= e($searchQuery) ?>"
                placeholder="Cari nomor, judul, pelapor..."
                aria-label="Cari pengaduan"
            >
            <button type="submit" class="btn btn-secondary">Filter</button>
            <?php if ($filterStatus !== '' || $filterCategory > 0 || $searchQuery !== ''): ?>
                <a href="<?= e(app_url('petugas/kelola_pengaduan.php')) ?>" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="pill-tabs" role="tablist" aria-label="Tab status pengaduan">
        <a href="<?= e(app_url('petugas/kelola_pengaduan.php')) ?>" class="pill-tab<?= $filterStatus === '' ? ' is-active' : '' ?>">
            Semua (<?= $totalAll ?>)
        </a>
        <a href="<?= e(app_url('petugas/kelola_pengaduan.php?status=Baru')) ?>" class="pill-tab<?= $filterStatus === 'Baru' ? ' is-active' : '' ?>">
            Baru (<?= $statusCounts['Baru'] ?>)
        </a>
        <a href="<?= e(app_url('petugas/kelola_pengaduan.php?status=Diproses')) ?>" class="pill-tab<?= $filterStatus === 'Diproses' ? ' is-active' : '' ?>">
            Diproses (<?= $statusCounts['Diproses'] ?>)
        </a>
        <a href="<?= e(app_url('petugas/kelola_pengaduan.php?status=Selesai')) ?>" class="pill-tab<?= $filterStatus === 'Selesai' ? ' is-active' : '' ?>">
            Selesai (<?= $statusCounts['Selesai'] ?>)
        </a>
    </div>

    <?php if (empty($complaints)): ?>
        <div class="empty-state">
            <p>Belum ada pengaduan yang sesuai dengan kriteria filter.</p>
            <?php if ($filterStatus !== '' || $filterCategory > 0 || $searchQuery !== ''): ?>
                <a href="<?= e(app_url('petugas/kelola_pengaduan.php')) ?>" class="btn btn-outline">Tampilkan Semua Pengaduan</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nomor</th>
                        <th>Tanggal</th>
                        <th>Pelapor</th>
                        <th>Kategori</th>
                        <th>Judul Pengaduan</th>
                        <th>Status</th>
                        <th class="col-actions">Tindak Lanjut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($complaints as $item): ?>
                        <?php
                        $itemStatus = normalize_status((string) $item['status']);
                        $detailParams = $baseFilterParams;
                        $detailParams['detail'] = (string) $item['id'];
                        $detailHref = 'petugas/kelola_pengaduan.php?' . http_build_query($detailParams);
                        $isSelectedRow = $selectedDetail !== null && (int) $selectedDetail['id'] === (int) $item['id'];
                        ?>
                        <tr class="<?= $isSelectedRow ? 'is-editing-row' : '' ?>">
                            <td class="col-mono"><?= e($item['nomor_pengaduan']) ?></td>
                            <td class="col-date"><?= e(format_tanggal($item['tanggal'])) ?></td>
                            <td><?= e($item['nama_pelapor']) ?></td>
                            <td><?= e($item['nama_kategori']) ?></td>
                            <td><strong><?= e($item['judul']) ?></strong></td>
                            <td>
                                <span class="badge <?= e(status_badge_class($itemStatus)) ?>">
                                    <?= e($itemStatus) ?>
                                </span>
                            </td>
                            <td class="col-actions">
                                <div class="row-actions">
                                    <form method="post" action="<?= e(app_url('petugas/ubah_status.php')) ?>" class="inline-status-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                        <input type="hidden" name="redirect_to" value="kelola">
                                        <input type="hidden" name="return_status" value="<?= e($filterStatus) ?>">
                                        <input type="hidden" name="return_category_id" value="<?= (int) $filterCategory ?>">
                                        <input type="hidden" name="return_q" value="<?= e($searchQuery) ?>">
                                        <select
                                            name="status"
                                            aria-label="Ubah status <?= e($item['nomor_pengaduan']) ?>"
                                            class="inline-status-select status-select-<?= e(strtolower($itemStatus)) ?>"
                                            onchange="this.form.submit()"
                                        >
                                            <option value="Baru" <?= $itemStatus === 'Baru' ? 'selected' : '' ?>>Baru</option>
                                            <option value="Diproses" <?= $itemStatus === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                                            <option value="Selesai" <?= $itemStatus === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                                        </select>
                                        <noscript>
                                            <button type="submit" class="btn btn-sm btn-secondary">Simpan</button>
                                        </noscript>
                                    </form>
                                    <a href="<?= e(app_url($detailHref)) ?>" class="btn btn-sm btn-outline">
                                        Detail
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php
$closeDetailUrl = 'petugas/kelola_pengaduan.php' . ($baseFilterParams ? '?' . http_build_query($baseFilterParams) : '');
render_complaint_detail_modal($selectedDetail, $closeDetailUrl, true, 'kelola');
?>

<?php render_app_footer(); ?>
