<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('admin');

$pdo = get_db();

// Ringkasan jumlah pengguna per role
$userCounts = fetch_user_role_counts($pdo);
$totalUsers = array_sum($userCounts);

// Ringkasan jumlah pengaduan per status
$complaintCounts = fetch_complaint_status_counts($pdo);
$totalComplaints = array_sum($complaintCounts);
$completionRate = $totalComplaints > 0 ? (int) round(($complaintCounts['Selesai'] / $totalComplaints) * 100) : 0;
$baruPct = $totalComplaints > 0 ? (int) round(($complaintCounts['Baru'] / $totalComplaints) * 100) : 0;
$prosesPct = $totalComplaints > 0 ? (int) round(($complaintCounts['Diproses'] / $totalComplaints) * 100) : 0;
$selesaiPct = $totalComplaints > 0 ? (int) round(($complaintCounts['Selesai'] / $totalComplaints) * 100) : 0;

$totalCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$categoryMetrics = fetch_category_metrics($pdo);
$maxCategoryTotal = 1;
foreach ($categoryMetrics as $cm) {
    if ((int) $cm['total'] > $maxCategoryTotal) {
        $maxCategoryTotal = (int) $cm['total'];
    }
}

// Filter grafik line laporan: mingguan | bulanan | tahunan
$periode = strtolower(trim((string) ($_GET['periode'] ?? 'bulanan')));
if (!in_array($periode, ['mingguan', 'bulanan', 'tahunan'], true)) {
    $periode = 'bulanan';
}
$trendData = fetch_complaint_trend($pdo, $periode);

// Laporan terbaru
$recentComplaints = $pdo->query('
    SELECT
        c.id,
        c.nomor_pengaduan,
        c.judul,
        c.status,
        cat.nama_kategori
    FROM complaints c
    INNER JOIN categories cat ON cat.id = c.category_id
    ORDER BY c.tanggal DESC, c.id DESC
    LIMIT 6
')->fetchAll();

// Pelapor teraktif
$topReporters = $pdo->query("
    SELECT
        u.nama,
        u.username,
        COUNT(c.id) AS total_laporan
    FROM users u
    LEFT JOIN complaints c ON c.user_id = u.id
    WHERE LOWER(u.role) = 'pelapor'
    GROUP BY u.id, u.nama, u.username
    ORDER BY total_laporan DESC, u.id ASC
    LIMIT 3
")->fetchAll();

render_app_header(
    'Dashboard',
    'dashboard',
    'Ringkasan sistem, tren laporan pengaduan, dan aktivitas layanan sekolah.'
);
?>

<section class="stats-grid stats-grid-4" aria-label="Ringkasan Sistem">
    <?php
    render_kpi_card(
        'Total Akun Pengguna',
        $totalUsers,
        'users',
        'orange',
        'Admin ' . $userCounts['admin'] . ' · Petugas ' . $userCounts['petugas'],
        'Pelapor ' . $userCounts['pelapor'],
        'green',
        'admin/kelola_user.php'
    );
    render_kpi_card(
        'Kategori Layanan',
        $totalCategories,
        'categories',
        'blue',
        'Seluruh kategori aktif',
        $totalComplaints . ' pengaduan',
        'blue',
        'admin/kategori.php'
    );
    render_kpi_card(
        'Perlu & Sedang Diproses',
        $complaintCounts['Baru'] + $complaintCounts['Diproses'],
        'pending',
        'purple',
        'Baru ' . $complaintCounts['Baru'],
        'Diproses ' . $complaintCounts['Diproses'],
        'orange',
        'admin/laporan.php?status=Diproses'
    );
    render_kpi_card(
        'Pengaduan Selesai',
        $complaintCounts['Selesai'],
        'done',
        'amber',
        'Persentase tuntas',
        $completionRate . '% selesai',
        'green',
        'admin/laporan.php?status=Selesai'
    );
    ?>
</section>

<section class="bento-chart-row" aria-label="Grafik Tren dan Status">
    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Tren Laporan Pengaduan</h2>
                <p class="panel-sub">Perkembangan laporan masuk dan selesai (<?= e($trendData['subtitle']) ?>).</p>
            </div>

            <div class="chart-controls">
                <div class="period-tabs" role="tablist" aria-label="Filter periode grafik">
                    <a href="<?= e(app_url('admin/index.php?periode=mingguan')) ?>"
                       class="period-tab<?= $periode === 'mingguan' ? ' is-active' : '' ?>">
                        Mingguan
                    </a>
                    <a href="<?= e(app_url('admin/index.php?periode=bulanan')) ?>"
                       class="period-tab<?= $periode === 'bulanan' ? ' is-active' : '' ?>">
                        Bulanan
                    </a>
                    <a href="<?= e(app_url('admin/index.php?periode=tahunan')) ?>"
                       class="period-tab<?= $periode === 'tahunan' ? ' is-active' : '' ?>">
                        Tahunan
                    </a>
                </div>
            </div>
        </div>

        <div class="chart-summary-row">
            <div class="chart-headline">
                <strong><?= (int) $trendData['total_masuk'] ?></strong>
                <span>laporan masuk &middot; <?= (int) $trendData['total_selesai'] ?> selesai pada periode ini</span>
            </div>

            <div class="chart-legend" aria-label="Keterangan Garis">
                <span class="legend-item"><i class="legend-dot seg-baru"></i>Total Masuk</span>
                <span class="legend-item"><i class="legend-dot seg-selesai"></i>Selesai</span>
            </div>
        </div>

        <?php render_complaint_line_chart($trendData['points']); ?>
    </div>

    <div class="side-stack">
        <div class="panel">
            <div>
                <div class="panel-header compact-header">
                    <h2>Rasio Status Laporan</h2>
                    <a href="<?= e(app_url('admin/laporan.php')) ?>" class="text-link">Detail</a>
                </div>
                <p class="panel-sub">Proporsi status seluruh pengaduan saat ini.</p>
            </div>

            <div class="ratio-list">
                <div class="ratio-item">
                    <div class="ratio-head">
                        <span class="ratio-label">Baru</span>
                        <span class="ratio-val"><?= $complaintCounts['Baru'] ?> (<?= $baruPct ?>%)</span>
                    </div>
                    <div class="ratio-track">
                        <div class="ratio-fill seg-baru" style="width: <?= $baruPct ?>%"></div>
                    </div>
                </div>

                <div class="ratio-item">
                    <div class="ratio-head">
                        <span class="ratio-label">Diproses</span>
                        <span class="ratio-val"><?= $complaintCounts['Diproses'] ?> (<?= $prosesPct ?>%)</span>
                    </div>
                    <div class="ratio-track">
                        <div class="ratio-fill seg-diproses" style="width: <?= $prosesPct ?>%"></div>
                    </div>
                </div>

                <div class="ratio-item">
                    <div class="ratio-head">
                        <span class="ratio-label">Selesai</span>
                        <span class="ratio-val"><?= $complaintCounts['Selesai'] ?> (<?= $selesaiPct ?>%)</span>
                    </div>
                    <div class="ratio-track">
                        <div class="ratio-fill seg-selesai" style="width: <?= $selesaiPct ?>%"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="panel">
            <div>
                <div class="panel-header compact-header">
                    <h2>Komposisi Akun</h2>
                    <a href="<?= e(app_url('admin/kelola_user.php')) ?>" class="text-link">Kelola user</a>
                </div>
                <p class="panel-sub">Distribusi hak akses pengguna terdaftar.</p>
            </div>

            <ul class="compact-stat-list">
                <li class="compact-stat-row">
                    <span class="compact-stat-name">Pelapor</span>
                    <span class="kpi-pill kpi-pill-neutral"><?= $userCounts['pelapor'] ?> akun</span>
                </li>
                <li class="compact-stat-row">
                    <span class="compact-stat-name">Petugas Layanan</span>
                    <span class="kpi-pill kpi-pill-blue"><?= $userCounts['petugas'] ?> akun</span>
                </li>
                <li class="compact-stat-row">
                    <span class="compact-stat-name">Administrator</span>
                    <span class="kpi-pill kpi-pill-green"><?= $userCounts['admin'] ?> akun</span>
                </li>
            </ul>
        </div>
    </div>
</section>

<section class="bento-split" aria-label="Distribusi Kategori dan Laporan Terbaru">
    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Distribusi per Kategori</h2>
                <p class="panel-sub"><?= $totalComplaints ?> total pengaduan tercatat.</p>
            </div>
            <div class="chart-legend" aria-label="Keterangan Status">
                <span class="legend-item"><i class="legend-dot seg-baru"></i>Baru</span>
                <span class="legend-item"><i class="legend-dot seg-diproses"></i>Diproses</span>
                <span class="legend-item"><i class="legend-dot seg-selesai"></i>Selesai</span>
            </div>
        </div>
        <?php render_category_metrics_bars($categoryMetrics, $maxCategoryTotal); ?>
    </div>

    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Pengaduan Terbaru</h2>
                <p class="panel-sub">Ringkasan laporan yang baru masuk.</p>
            </div>
            <a href="<?= e(app_url('admin/laporan.php')) ?>" class="text-link">Lihat laporan</a>
        </div>

        <?php if (empty($recentComplaints)): ?>
            <div class="empty-state empty-compact">
                <p>Belum ada laporan pengaduan yang masuk.</p>
            </div>
        <?php else: ?>
            <div class="mini-list-wrap">
                <table class="mini-table">
                    <thead>
                        <tr>
                            <th>Judul</th>
                            <th>Kategori</th>
                            <th class="col-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentComplaints as $rc): ?>
                            <tr>
                                <td class="mini-title">
                                    <a href="<?= e(app_url('admin/laporan.php?detail=' . (int) $rc['id'])) ?>" class="mini-link" title="<?= e($rc['judul']) ?>">
                                        <?= e($rc['judul']) ?>
                                    </a>
                                </td>
                                <td class="mini-cat"><?= e($rc['nama_kategori']) ?></td>
                                <td class="col-center">
                                    <span title="<?= e(normalize_status($rc['status'])) ?>">
                                        <?= status_indicator_svg($rc['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="stats-grid" aria-label="Ringkasan Tambahan">
    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Kategori Teratas</h2>
                <p class="panel-sub">Kategori dengan jumlah laporan tertinggi.</p>
            </div>
            <a href="<?= e(app_url('admin/kategori.php')) ?>" class="text-link">Kelola</a>
        </div>

        <?php if (empty($categoryMetrics)): ?>
            <div class="empty-state empty-compact">
                <p>Belum ada kategori layanan.</p>
            </div>
        <?php else: ?>
            <ul class="compact-stat-list">
                <?php foreach (array_slice($categoryMetrics, 0, 3) as $catRow): ?>
                    <li class="compact-stat-row">
                        <span class="compact-stat-name"><?= e($catRow['nama_kategori']) ?></span>
                        <span class="kpi-pill kpi-pill-neutral"><?= (int) $catRow['total'] ?> laporan</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Pelapor Terdaftar</h2>
                <p class="panel-sub">Ringkasan jumlah laporan per akun pelapor.</p>
            </div>
            <a href="<?= e(app_url('admin/kelola_user.php?role=pelapor')) ?>" class="text-link">Lihat semua</a>
        </div>

        <?php if (empty($topReporters)): ?>
            <div class="empty-state empty-compact">
                <p>Belum ada akun pelapor terdaftar.</p>
            </div>
        <?php else: ?>
            <ul class="compact-stat-list">
                <?php foreach ($topReporters as $rep): ?>
                    <li class="compact-stat-row">
                        <span class="compact-stat-name">
                            <?= e($rep['nama']) ?>
                            <span class="muted-text">@<?= e($rep['username']) ?></span>
                        </span>
                        <span class="kpi-pill kpi-pill-blue"><?= (int) $rep['total_laporan'] ?> laporan</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Pintasan Admin</h2>
                <p class="panel-sub">Akses cepat pengelolaan harian.</p>
            </div>
        </div>

        <div class="quick-links">
            <a href="<?= e(app_url('admin/kelola_user.php')) ?>" class="quick-link-item">
                <span>Kelola Akun Pengguna</span>
                <span>&rarr;</span>
            </a>
            <a href="<?= e(app_url('admin/kategori.php')) ?>" class="quick-link-item">
                <span>Atur Kategori Pengaduan</span>
                <span>&rarr;</span>
            </a>
            <a href="<?= e(app_url('admin/laporan.php?status=aktif_selesai')) ?>" class="quick-link-item">
                <span>Rekap Laporan Diproses &amp; Selesai</span>
                <span>&rarr;</span>
            </a>
        </div>
    </div>
</section>

<?php render_app_footer(); ?>
