<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('admin');

$pdo = get_db();

$statusCounts = fetch_complaint_status_counts($pdo);
$totalAll = array_sum($statusCounts);
$totalProcessedDone = $statusCounts['Diproses'] + $statusCounts['Selesai'];
$completionRate = $totalAll > 0 ? (int) round(($statusCounts['Selesai'] / $totalAll) * 100) : 0;

$categories = $pdo->query('SELECT id, nama_kategori FROM categories ORDER BY id ASC')->fetchAll();

// Filter GET
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$allowedFilterStatuses = ['aktif_selesai', 'Baru', 'Diproses', 'Selesai'];
if (!in_array($filterStatus, $allowedFilterStatuses, true)) {
    $filterStatus = '';
}

$filterCategory = (int) ($_GET['category_id'] ?? 0);
$dateFrom = trim((string) ($_GET['dari'] ?? ''));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) !== 1) {
    $dateFrom = '';
}
$dateTo = trim((string) ($_GET['sampai'] ?? ''));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) !== 1) {
    $dateTo = '';
}
$searchQuery = trim((string) ($_GET['q'] ?? ''));

$sql = '
    SELECT
        c.id,
        c.nomor_pengaduan,
        c.judul,
        c.isi,
        c.tanggal,
        c.status,
        u.nama AS nama_pelapor,
        u.username AS username_pelapor,
        cat.nama_kategori
    FROM complaints c
    INNER JOIN users u ON u.id = c.user_id
    INNER JOIN categories cat ON cat.id = c.category_id
    WHERE 1=1
';
$params = [];

if ($filterStatus === 'aktif_selesai') {
    $sql .= " AND c.status IN ('Diproses', 'Selesai')";
} elseif ($filterStatus !== '') {
    $sql .= ' AND c.status = ?';
    $params[] = $filterStatus;
}

if ($filterCategory > 0) {
    $sql .= ' AND c.category_id = ?';
    $params[] = $filterCategory;
}

if ($dateFrom !== '') {
    $sql .= ' AND DATE(c.tanggal) >= ?';
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $sql .= ' AND DATE(c.tanggal) <= ?';
    $params[] = $dateTo;
}

if ($searchQuery !== '') {
    $sql .= ' AND (c.nomor_pengaduan LIKE ? OR c.judul LIKE ? OR u.nama LIKE ?)';
    $like = '%' . $searchQuery . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= " ORDER BY FIELD(c.status, 'Diproses', 'Selesai', 'Baru'), c.tanggal DESC, c.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$complaints = $stmt->fetchAll();

// Detail laporan yang dipilih (opsional ?detail=id)
$selectedDetail = null;
$detailId = (int) ($_GET['detail'] ?? 0);
if ($detailId > 0) {
    $detailStmt = $pdo->prepare('
        SELECT
            c.id,
            c.nomor_pengaduan,
            c.judul,
            c.isi,
            c.tanggal,
            c.status,
            u.nama AS nama_pelapor,
            u.username AS username_pelapor,
            cat.nama_kategori
        FROM complaints c
        INNER JOIN users u ON u.id = c.user_id
        INNER JOIN categories cat ON cat.id = c.category_id
        WHERE c.id = ?
        LIMIT 1
    ');
    $detailStmt->execute([$detailId]);
    $selectedDetail = $detailStmt->fetch() ?: null;
}

// Helper menjaga query filter saat membuka/menutup detail
$baseFilterParams = array_filter([
    'status'      => $filterStatus,
    'category_id' => $filterCategory > 0 ? (string) $filterCategory : '',
    'dari'        => $dateFrom,
    'sampai'      => $dateTo,
    'q'           => $searchQuery,
], static fn (string $val): bool => $val !== '');

$hasActiveFilters = !empty($baseFilterParams);

render_app_header(
    'Laporan',
    'laporan',
    'Rekap seluruh laporan pengaduan yang sedang diproses, telah selesai, maupun yang baru masuk.'
);
?>

<section class="stats-grid stats-grid-4 no-print" aria-label="Ringkasan Laporan">
    <?php
    render_kpi_card(
        'Semua Laporan',
        $totalAll,
        'total',
        'orange',
        'Status Baru',
        $statusCounts['Baru'] . ' baru',
        'neutral',
        'admin/laporan.php',
        $filterStatus === ''
    );
    render_kpi_card(
        'Diproses & Selesai',
        $totalProcessedDone,
        'categories',
        'blue',
        'Sudah ditindaklanjuti',
        $totalProcessedDone . ' laporan',
        'blue',
        'admin/laporan.php?status=aktif_selesai',
        $filterStatus === 'aktif_selesai'
    );
    render_kpi_card(
        'Sedang Diproses',
        $statusCounts['Diproses'],
        'pending',
        'purple',
        'Tahap penanganan',
        'Aktif',
        'orange',
        'admin/laporan.php?status=Diproses',
        $filterStatus === 'Diproses'
    );
    render_kpi_card(
        'Sudah Selesai',
        $statusCounts['Selesai'],
        'done',
        'amber',
        'Tingkat tuntas',
        $completionRate . '% selesai',
        'green',
        'admin/laporan.php?status=Selesai',
        $filterStatus === 'Selesai'
    );
    ?>
</section>

<?php
$closeDetailUrl = 'admin/laporan.php' . ($baseFilterParams ? '?' . http_build_query($baseFilterParams) : '');
render_complaint_detail_modal($selectedDetail, $closeDetailUrl);
?>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Laporan Pengaduan Sekolah</h2>
            <p class="panel-sub">Menampilkan <?= count($complaints) ?> data pengaduan sesuai filter.</p>
        </div>

        <div class="page-actions no-print">
            <button type="button" class="btn btn-outline" onclick="window.print()">Cetak Laporan</button>
        </div>
    </div>

    <div class="pill-tabs no-print" role="tablist" aria-label="Tab status laporan">
        <a href="<?= e(app_url('admin/laporan.php')) ?>" class="pill-tab<?= $filterStatus === '' ? ' is-active' : '' ?>">
            Semua (<?= $totalAll ?>)
        </a>
        <a href="<?= e(app_url('admin/laporan.php?status=aktif_selesai')) ?>" class="pill-tab<?= $filterStatus === 'aktif_selesai' ? ' is-active' : '' ?>">
            Diproses &amp; Selesai (<?= $totalProcessedDone ?>)
        </a>
        <a href="<?= e(app_url('admin/laporan.php?status=Diproses')) ?>" class="pill-tab<?= $filterStatus === 'Diproses' ? ' is-active' : '' ?>">
            Diproses (<?= $statusCounts['Diproses'] ?>)
        </a>
        <a href="<?= e(app_url('admin/laporan.php?status=Selesai')) ?>" class="pill-tab<?= $filterStatus === 'Selesai' ? ' is-active' : '' ?>">
            Selesai (<?= $statusCounts['Selesai'] ?>)
        </a>
        <a href="<?= e(app_url('admin/laporan.php?status=Baru')) ?>" class="pill-tab<?= $filterStatus === 'Baru' ? ' is-active' : '' ?>">
            Baru (<?= $statusCounts['Baru'] ?>)
        </a>
    </div>

    <form method="get" action="<?= e(app_url('admin/laporan.php')) ?>" class="report-filter-grid no-print">
        <select name="status" aria-label="Filter status">
            <option value="">Semua Status</option>
            <option value="aktif_selesai" <?= $filterStatus === 'aktif_selesai' ? 'selected' : '' ?>>Diproses &amp; Selesai</option>
            <option value="Diproses" <?= $filterStatus === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
            <option value="Selesai" <?= $filterStatus === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
            <option value="Baru" <?= $filterStatus === 'Baru' ? 'selected' : '' ?>>Baru</option>
        </select>

        <select name="category_id" aria-label="Filter kategori">
            <option value="0">Semua Kategori</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>" <?= $filterCategory === (int) $cat['id'] ? 'selected' : '' ?>>
                    <?= e($cat['nama_kategori']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <input type="date" name="dari" value="<?= e($dateFrom) ?>" aria-label="Tanggal mulai" title="Dari tanggal">
        <input type="date" name="sampai" value="<?= e($dateTo) ?>" aria-label="Tanggal akhir" title="Sampai tanggal">

        <input
            type="text"
            name="q"
            value="<?= e($searchQuery) ?>"
            placeholder="Cari nomor, judul, pelapor..."
            aria-label="Cari pengaduan"
        >

        <div class="row-actions">
            <button type="submit" class="btn btn-secondary">Terapkan</button>
            <?php if ($hasActiveFilters): ?>
                <a href="<?= e(app_url('admin/laporan.php')) ?>" class="btn btn-outline">Reset</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if (empty($complaints)): ?>
        <div class="empty-state">
            <p>Belum ada data laporan pengaduan yang sesuai dengan filter saat ini.</p>
            <?php if ($hasActiveFilters): ?>
                <a href="<?= e(app_url('admin/laporan.php')) ?>" class="btn btn-outline">Tampilkan Semua Laporan</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="col-num">No</th>
                        <th>Nomor</th>
                        <th>Tanggal</th>
                        <th>Pelapor</th>
                        <th>Kategori</th>
                        <th>Judul Pengaduan</th>
                        <th>Status</th>
                        <th class="col-actions no-print">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($complaints as $index => $item): ?>
                        <?php
                        $detailParams = $baseFilterParams;
                        $detailParams['detail'] = (string) $item['id'];
                        $detailHref = 'admin/laporan.php?' . http_build_query($detailParams);
                        $isSelectedRow = $selectedDetail !== null && (int) $selectedDetail['id'] === (int) $item['id'];
                        ?>
                        <tr class="<?= $isSelectedRow ? 'is-editing-row' : '' ?>">
                            <td class="col-num"><?= $index + 1 ?></td>
                            <td class="col-mono"><?= e($item['nomor_pengaduan']) ?></td>
                            <td class="col-date"><?= e(format_tanggal($item['tanggal'])) ?></td>
                            <td><?= e($item['nama_pelapor']) ?></td>
                            <td><?= e($item['nama_kategori']) ?></td>
                            <td><strong><?= e($item['judul']) ?></strong></td>
                            <td>
                                <span class="badge <?= e(status_badge_class($item['status'])) ?>">
                                    <?= e(normalize_status($item['status'])) ?>
                                </span>
                            </td>
                            <td class="col-actions no-print">
                                <a href="<?= e(app_url($detailHref)) ?>" class="btn btn-sm btn-outline">
                                    Lihat
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_app_footer(); ?>
