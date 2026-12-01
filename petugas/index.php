<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('petugas');

$pdo = get_db();

$statusCounts = fetch_complaint_status_counts($pdo);
$totalAll = array_sum($statusCounts);
$completionRate = $totalAll > 0 ? (int) round(($statusCounts['Selesai'] / $totalAll) * 100) : 0;

$todayStmt = $pdo->prepare('SELECT COUNT(*) FROM complaints WHERE DATE(tanggal) = ?');
$todayStmt->execute([date('Y-m-d')]);
$todayCount = (int) $todayStmt->fetchColumn();

// Antrean pengaduan aktif (Baru diprioritaskan, lalu Diproses, urut terlama agar segera ditangani)
$activeQueue = $pdo->query("
    SELECT
        c.id,
        c.nomor_pengaduan,
        c.judul,
        c.tanggal,
        c.status,
        u.nama AS nama_pelapor,
        cat.nama_kategori
    FROM complaints c
    INNER JOIN users u ON u.id = c.user_id
    INNER JOIN categories cat ON cat.id = c.category_id
    WHERE LOWER(c.status) IN ('baru', 'diproses')
    ORDER BY FIELD(c.status, 'Baru', 'Diproses'), c.tanggal ASC, c.id ASC
    LIMIT 6
")->fetchAll();

$categoryMetrics = fetch_category_metrics($pdo);
$maxCategoryTotal = 1;
foreach ($categoryMetrics as $cm) {
    if ((int) $cm['total'] > $maxCategoryTotal) {
        $maxCategoryTotal = (int) $cm['total'];
    }
}

render_app_header(
    'Dashboard Petugas',
    'dashboard',
    'Meja kerja penanganan pengaduan: pantau antrean aktif dan selesaikan laporan masuk.',
    ['label' => 'Buka Kelola Pengaduan', 'href' => 'petugas/kelola_pengaduan.php']
);
?>

<section class="stats-grid" aria-label="Ringkasan Antrean Kerja">
    <div class="stat-panel stat-panel-dark">
        <div class="stat-top">
            <span class="kpi-icon-box kpi-icon-sand" aria-hidden="true">
                <?= kpi_icon_svg('pending') ?>
            </span>
            <div class="stat-head-text">
                <div class="stat-label">Perlu Ditinjau (Baru)</div>
                <div class="stat-value"><?= $statusCounts['Baru'] ?></div>
            </div>
        </div>
        <div class="stat-bottom">
            <span class="stat-foot-note">Masuk hari ini: <?= $todayCount ?> laporan</span>
            <a href="<?= e(app_url('petugas/kelola_pengaduan.php?status=Baru')) ?>" class="kpi-pill kpi-pill-light">
                Tinjau
            </a>
        </div>
    </div>

    <div class="stat-panel stat-panel-sand">
        <div class="stat-top">
            <span class="kpi-icon-box kpi-icon-dark" aria-hidden="true">
                <?= kpi_icon_svg('categories') ?>
            </span>
            <div class="stat-head-text">
                <div class="stat-label">Sedang Diproses</div>
                <div class="stat-value"><?= $statusCounts['Diproses'] ?></div>
            </div>
        </div>
        <div class="stat-bottom">
            <span class="stat-foot-note">Dalam tindak lanjut</span>
            <a href="<?= e(app_url('petugas/kelola_pengaduan.php?status=Diproses')) ?>" class="kpi-pill kpi-pill-green">
                Pantau
            </a>
        </div>
    </div>

    <div class="stat-panel">
        <div class="stat-top">
            <span class="kpi-icon-box kpi-icon-blue" aria-hidden="true">
                <?= kpi_icon_svg('done') ?>
            </span>
            <div class="stat-head-text">
                <div class="stat-label">Selesai Ditangani</div>
                <div class="stat-value"><?= $statusCounts['Selesai'] ?> <small class="stat-sub-of">/ <?= $totalAll ?></small></div>
            </div>
        </div>
        <div class="ratio-track" aria-label="Tingkat penyelesaian <?= $completionRate ?>%">
            <div class="ratio-fill seg-selesai" style="width: <?= $completionRate ?>%"></div>
        </div>
        <div class="stat-bottom">
            <span class="stat-foot-note">Tingkat penyelesaian</span>
            <a href="<?= e(app_url('petugas/laporan.php?status=Selesai')) ?>" class="kpi-pill kpi-pill-neutral">
                <?= $completionRate ?>% tuntas
            </a>
        </div>
    </div>
</section>

<section class="bento-chart-row" aria-label="Antrean Tugas dan Beban Kategori">
    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Antrean Perlu Tindakan</h2>
                <p class="panel-sub">Laporan berstatus Baru dan Diproses yang siap ditindaklanjuti langsung.</p>
            </div>
            <a href="<?= e(app_url('petugas/kelola_pengaduan.php')) ?>" class="text-link">Lihat semua</a>
        </div>

        <?php if (empty($activeQueue)): ?>
            <div class="empty-state">
                <p>Tidak ada pengaduan yang menunggu atau sedang diproses saat ini.</p>
                <a href="<?= e(app_url('petugas/laporan.php')) ?>" class="btn btn-outline">Buka Arsip Laporan</a>
            </div>
        <?php else: ?>
            <div class="queue-list">
                <?php foreach ($activeQueue as $qItem): ?>
                    <?php
                    $qStatus = normalize_status((string) $qItem['status']);
                    $nextStatus = $qStatus === 'Baru' ? 'Diproses' : 'Selesai';
                    $nextBtnLabel = $qStatus === 'Baru' ? 'Mulai Proses' : 'Tandai Selesai';
                    ?>
                    <article class="queue-card">
                        <div class="queue-main">
                            <div class="queue-meta">
                                <span class="col-mono"><?= e($qItem['nomor_pengaduan']) ?></span>
                                <span class="badge <?= e(status_badge_class($qStatus)) ?>"><?= e($qStatus) ?></span>
                                <span class="muted-text"><?= e($qItem['nama_kategori']) ?></span>
                            </div>
                            <h3 class="queue-title">
                                <a href="<?= e(app_url('petugas/kelola_pengaduan.php?detail=' . (int) $qItem['id'])) ?>" class="mini-link">
                                    <?= e($qItem['judul']) ?>
                                </a>
                            </h3>
                            <div class="queue-sub">
                                Pelapor: <strong><?= e($qItem['nama_pelapor']) ?></strong> &middot; <?= e(format_tanggal($qItem['tanggal'])) ?>
                            </div>
                        </div>

                        <div class="queue-actions">
                            <form method="post" action="<?= e(app_url('petugas/ubah_status.php')) ?>">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int) $qItem['id'] ?>">
                                <input type="hidden" name="status" value="<?= e($nextStatus) ?>">
                                <input type="hidden" name="redirect_to" value="dashboard">
                                <button type="submit" class="btn btn-sm btn-primary"><?= e($nextBtnLabel) ?></button>
                            </form>
                            <a href="<?= e(app_url('petugas/kelola_pengaduan.php?detail=' . (int) $qItem['id'])) ?>" class="btn btn-sm btn-outline">
                                Detail
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="side-stack">
        <div class="panel">
            <div>
                <div class="panel-header compact-header">
                    <h2>Beban per Kategori</h2>
                    <a href="<?= e(app_url('petugas/laporan.php')) ?>" class="text-link">Rekap</a>
                </div>
                <p class="panel-sub">Sebaran jumlah laporan pada setiap kategori layanan.</p>
            </div>
            <?php render_category_metrics_bars($categoryMetrics, $maxCategoryTotal); ?>
        </div>

        <div class="panel">
            <div>
                <div class="panel-header compact-header">
                    <h2>Pintasan Petugas</h2>
                </div>
                <p class="panel-sub">Navigasi cepat ke daftar dan laporan.</p>
            </div>
            <div class="quick-links">
                <a href="<?= e(app_url('petugas/kelola_pengaduan.php')) ?>" class="quick-link-item">
                    <span>Kelola Semua Pengaduan</span>
                    <span>&rarr;</span>
                </a>
                <a href="<?= e(app_url('petugas/laporan.php?status=aktif_selesai')) ?>" class="quick-link-item">
                    <span>Laporan Diproses &amp; Selesai</span>
                    <span>&rarr;</span>
                </a>
            </div>
        </div>
    </div>
</section>

<?php render_app_footer(); ?>
