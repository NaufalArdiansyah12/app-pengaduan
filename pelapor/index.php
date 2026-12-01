<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('pelapor');

$pdo = get_db();
$userId = current_user_id();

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

// 5 pengaduan terbaru milik pelapor
$recentStmt = $pdo->prepare('
    SELECT
        c.id,
        c.nomor_pengaduan,
        c.judul,
        c.isi,
        c.tanggal,
        c.status,
        cat.nama_kategori
    FROM complaints c
    INNER JOIN categories cat ON cat.id = c.category_id
    WHERE c.user_id = ?
    ORDER BY c.tanggal DESC, c.id DESC
    LIMIT 5
');
$recentStmt->execute([$userId]);
$recentComplaints = $recentStmt->fetchAll();
$latestComplaint = $recentComplaints[0] ?? null;

render_app_header(
    'Dashboard',
    'dashboard',
    'Pusat pelaporan pribadi dan pemantauan perkembangan aduan Anda.'
);
?>

<section class="panel welcome-banner" aria-label="Sambutan Pelapor">
    <div class="welcome-copy">
        <span class="kpi-pill kpi-pill-green">Portal Pelapor</span>
        <h2>Halo, <?= e(current_user_name()) ?></h2>
        <p>
            <?php if ($totalMine === 0): ?>
                Anda belum pernah mengirim laporan pengaduan. Sampaikan kendala fasilitas atau layanan sekolah kapan saja di sini.
            <?php else: ?>
                Anda memiliki <strong><?= $totalMine ?></strong> total pengaduan:
                <?= $statusCounts['Baru'] ?> menunggu, <?= $statusCounts['Diproses'] ?> sedang diproses, dan <?= $statusCounts['Selesai'] ?> telah selesai.
            <?php endif; ?>
        </p>
    </div>
    <div class="welcome-actions">
        <a href="<?= e(app_url('pelapor/pengaduan.php?tambah=1')) ?>" class="btn btn-primary">
            + Buat Pengaduan Baru
        </a>
        <a href="<?= e(app_url('pelapor/pengaduan.php')) ?>" class="btn btn-outline">
            Kelola Pengaduan Saya
        </a>
    </div>
</section>

<section class="bento-split" aria-label="Sorotan Laporan dan Ringkasan">
    <div class="panel">
        <div class="panel-header compact-header">
            <div>
                <h2>Status Laporan Terakhir</h2>
                <p class="panel-sub">Pantau progres laporan terbaru yang Anda kirimkan.</p>
            </div>
            <?php if ($latestComplaint !== null): ?>
                <a href="<?= e(app_url('pelapor/pengaduan.php?detail=' . (int) $latestComplaint['id'])) ?>" class="text-link">
                    Detail &amp; Timeline
                </a>
            <?php endif; ?>
        </div>

        <?php if ($latestComplaint === null): ?>
            <div class="empty-state">
                <p>Belum ada laporan terbaru untuk ditampilkan.</p>
                <a href="<?= e(app_url('pelapor/pengaduan.php?tambah=1')) ?>" class="btn btn-primary">+ Buat Pengaduan Pertama</a>
            </div>
        <?php else: ?>
            <?php
            $latestStatus = normalize_status((string) $latestComplaint['status']);
            $steps = [
                ['label' => 'Baru', 'desc' => 'Laporan terkirim'],
                ['label' => 'Diproses', 'desc' => 'Ditangani petugas'],
                ['label' => 'Selesai', 'desc' => 'Tuntas'],
            ];
            $stepIdx = 0;
            foreach ($steps as $idx => $stepInfo) {
                if ($stepInfo['label'] === $latestStatus) {
                    $stepIdx = $idx;
                    break;
                }
            }
            $progressPercent = $stepIdx === 0 ? 0 : ($stepIdx === 1 ? 50 : 100);
            ?>
            <div class="spotlight-box">
                <div class="spotlight-top">
                    <div>
                        <span class="col-mono"><?= e($latestComplaint['nomor_pengaduan']) ?></span>
                        <h3 class="spotlight-title"><?= e($latestComplaint['judul']) ?></h3>
                    </div>
                    <span class="badge <?= e(status_badge_class($latestStatus)) ?>"><?= e($latestStatus) ?></span>
                </div>

                <div class="spotlight-meta">
                    <span>Kategori: <strong><?= e($latestComplaint['nama_kategori']) ?></strong></span>
                    <span>&middot;</span>
                    <span>Dikirim: <?= e(format_tanggal((string) $latestComplaint['tanggal'])) ?></span>
                </div>

                <div class="spotlight-timeline-wrap">
                    <div class="mini-progress-track" aria-hidden="true">
                        <div class="mini-progress-fill" style="width: <?= $progressPercent ?>%;"></div>
                    </div>
                    <ol class="mini-progress" aria-label="Tahapan laporan terakhir">
                        <?php foreach ($steps as $idx => $stepInfo): ?>
                            <?php
                            $cls = 'is-pending';
                            if ($idx < $stepIdx) {
                                $cls = 'is-done';
                            } elseif ($idx === $stepIdx) {
                                $cls = $latestStatus === 'Selesai' ? 'is-done is-current' : 'is-current';
                            }
                            ?>
                            <li class="mini-progress-step <?= $cls ?>">
                                <span class="mini-progress-dot" aria-hidden="true">
                                    <?php if ($idx < $stepIdx || ($idx === $stepIdx && $latestStatus === 'Selesai')): ?>
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                    <?php elseif ($idx === $stepIdx): ?>
                                        <span class="mini-progress-pulse"></span>
                                    <?php else: ?>
                                        <span><?= $idx + 1 ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="mini-progress-text">
                                    <strong><?= e($stepInfo['label']) ?></strong>
                                    <small><?= e($stepInfo['desc']) ?></small>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <div class="spotlight-actions">
                    <a href="<?= e(app_url('pelapor/pengaduan.php?detail=' . (int) $latestComplaint['id'])) ?>" class="btn btn-sm btn-outline">
                        Buka Detail Lengkap
                    </a>
                    <?php if ($latestStatus === 'Baru'): ?>
                        <a href="<?= e(app_url('pelapor/pengaduan.php?edit=' . (int) $latestComplaint['id'])) ?>" class="btn btn-sm btn-secondary">
                            Ubah Laporan
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="side-stack">
        <div class="panel">
            <div class="panel-header compact-header">
                <div>
                    <h2>Ringkasan Laporan Saya</h2>
                    <p class="panel-sub">Tingkat penyelesaian: <?= $completionRate ?>%.</p>
                </div>
            </div>

            <div class="mini-kpi-grid">
                <a href="<?= e(app_url('pelapor/pengaduan.php')) ?>" class="mini-kpi-tile">
                    <span>Total</span>
                    <strong><?= $totalMine ?></strong>
                </a>
                <a href="<?= e(app_url('pelapor/pengaduan.php?status=Baru')) ?>" class="mini-kpi-tile">
                    <span>Baru</span>
                    <strong><?= $statusCounts['Baru'] ?></strong>
                </a>
                <a href="<?= e(app_url('pelapor/pengaduan.php?status=Diproses')) ?>" class="mini-kpi-tile">
                    <span>Diproses</span>
                    <strong><?= $statusCounts['Diproses'] ?></strong>
                </a>
                <a href="<?= e(app_url('pelapor/pengaduan.php?status=Selesai')) ?>" class="mini-kpi-tile mini-kpi-dark">
                    <span>Selesai</span>
                    <strong><?= $statusCounts['Selesai'] ?></strong>
                </a>
            </div>
        </div>

        <div class="panel">
            <div class="panel-header compact-header">
                <h2>Panduan Singkat</h2>
            </div>
            <ol class="guide-list">
                <li>Pilih kategori layanan dan tuliskan lokasi serta rincian masalah secara jelas.</li>
                <li>Laporan berstatus <strong>Baru</strong> masih dapat diubah atau dihapus sebelum ditangani petugas.</li>
                <li>Klik tombol <strong>Detail</strong> pada riwayat untuk melihat timeline progres penanganan.</li>
            </ol>
        </div>
    </div>
</section>

<section class="panel" aria-label="Riwayat Singkat Pengaduan">
    <div class="panel-header compact-header">
        <div>
            <h2>Riwayat Singkat Pengaduan Anda</h2>
            <p class="panel-sub">Menampilkan maksimal 5 laporan terbaru milik akun Anda.</p>
        </div>
        <a href="<?= e(app_url('pelapor/pengaduan.php')) ?>" class="btn btn-sm btn-outline">Kelola Semua</a>
    </div>

    <?php if (empty($recentComplaints)): ?>
        <div class="empty-state empty-compact">
            <p>Belum ada riwayat pengaduan.</p>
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
                    <?php foreach ($recentComplaints as $rc): ?>
                        <?php $rcStatus = normalize_status((string) $rc['status']); ?>
                        <tr>
                            <td class="col-mono"><?= e($rc['nomor_pengaduan']) ?></td>
                            <td class="col-date"><?= e(format_tanggal((string) $rc['tanggal'])) ?></td>
                            <td><?= e($rc['nama_kategori']) ?></td>
                            <td><strong><?= e($rc['judul']) ?></strong></td>
                            <td>
                                <span class="badge <?= e(status_badge_class($rcStatus)) ?>"><?= e($rcStatus) ?></span>
                            </td>
                            <td class="col-actions">
                                <a href="<?= e(app_url('pelapor/pengaduan.php?detail=' . (int) $rc['id'])) ?>" class="btn btn-sm btn-outline">
                                    Detail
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
