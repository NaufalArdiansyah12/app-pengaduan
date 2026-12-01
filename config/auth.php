<?php

declare(strict_types=1);

require_once __DIR__ . '/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Escape string untuk mencegah XSS saat ditampilkan ke HTML.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Mendeteksi base URL aplikasi secara dinamis (mendukung subfolder XAMPP maupun root server).
 */
function app_base_url(): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $dir = rtrim(dirname($scriptName), '/');

    foreach (['/auth', '/admin', '/petugas', '/pelapor'] as $moduleDir) {
        if (str_ends_with($dir, $moduleDir)) {
            $dir = substr($dir, 0, -strlen($moduleDir));
            break;
        }
    }

    return $dir === '/' ? '' : $dir;
}

/**
 * Membangun URL absolut relatif terhadap root aplikasi.
 */
function app_url(string $path = ''): string
{
    $base = app_base_url();
    $cleanPath = ltrim($path, '/');

    if ($cleanPath === '') {
        return $base === '' ? '/' : $base . '/';
    }

    return $base . '/' . $cleanPath;
}

function asset_url(string $path): string
{
    $cleanPath = ltrim($path, '/');
    $fullPath = dirname(__DIR__) . '/' . $cleanPath;
    $version = is_file($fullPath) ? (string) filemtime($fullPath) : '1';

    return app_url($cleanPath) . '?v=' . $version;
}

function redirect_to(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role']) && (int) $_SESSION['user_id'] > 0;
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function current_user_role(): string
{
    return (string) ($_SESSION['role'] ?? '');
}

function current_user_name(): string
{
    return (string) ($_SESSION['nama'] ?? 'Pengguna');
}

function current_user_username(): string
{
    return (string) ($_SESSION['username'] ?? '');
}

function dashboard_path_for_role(string $role): string
{
    return match ($role) {
        'admin'   => 'admin/index.php',
        'petugas' => 'petugas/index.php',
        'pelapor' => 'pelapor/index.php',
        default   => 'auth/login.php',
    };
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $token === null) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
        redirect_to('auth/login.php');
    }
}

function require_role(string ...$allowedRoles): void
{
    require_login();

    $role = current_user_role();
    if (!in_array($role, $allowedRoles, true)) {
        set_flash('error', 'Akses ditolak. Anda tidak memiliki izin membuka halaman tersebut.');
        redirect_to(dashboard_path_for_role($role));
    }
}

function role_label(string $role): string
{
    return match ($role) {
        'admin'   => 'Admin',
        'petugas' => 'Petugas',
        'pelapor' => 'Pelapor',
        default   => ucfirst($role),
    };
}

function normalize_status(string $status): string
{
    return match (strtolower(trim($status))) {
        'baru'     => 'Baru',
        'diproses' => 'Diproses',
        'selesai'  => 'Selesai',
        default    => trim($status),
    };
}

function status_badge_class(string $status): string
{
    return match (normalize_status($status)) {
        'Baru'     => 'badge-baru',
        'Diproses' => 'badge-diproses',
        'Selesai'  => 'badge-selesai',
        default    => 'badge-default',
    };
}

function status_indicator_svg(string $status): string
{
    $normalized = normalize_status($status);
    return match ($normalized) {
        'Selesai' => '<svg class="status-icon is-selesai" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9 12l2 2 4-4"/></svg>',
        'Diproses' => '<svg class="status-icon is-diproses" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>',
        default => '<svg class="status-icon is-baru" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><circle cx="12" cy="16" r="0.6" fill="currentColor"/></svg>',
    };
}

function fetch_user_role_counts(PDO $pdo): array
{
    $counts = ['admin' => 0, 'petugas' => 0, 'pelapor' => 0];
    $rows = $pdo->query('SELECT role, COUNT(*) AS total FROM users GROUP BY role')->fetchAll();
    foreach ($rows as $row) {
        $key = strtolower(trim((string) $row['role']));
        if (isset($counts[$key])) {
            $counts[$key] += (int) $row['total'];
        }
    }

    return $counts;
}

function render_kpi_card(
    string $label,
    string|int $value,
    string $iconType,
    string $iconTone,
    string $footNote,
    string $pillText,
    string $pillTone = 'neutral',
    string $href = '',
    bool $isSelected = false
): void {
    $isLink = $href !== '';
    $tag = $isLink ? 'a' : 'div';
    $classes = 'stat-panel' . ($isLink ? ' stat-link' : '') . ($isSelected ? ' is-selected' : '');
    $hrefAttr = $isLink ? ' href="' . e(app_url($href)) . '"' : '';
    ?>
    <<?= $tag ?><?= $hrefAttr ?> class="<?= e($classes) ?>">
        <div class="stat-top">
            <span class="kpi-icon-box kpi-icon-<?= e($iconTone) ?>" aria-hidden="true">
                <?= kpi_icon_svg($iconType) ?>
            </span>
            <div class="stat-head-text">
                <div class="stat-label"><?= e($label) ?></div>
                <div class="stat-value"><?= e((string) $value) ?></div>
            </div>
        </div>
        <div class="stat-bottom">
            <span class="stat-foot-note"><?= e($footNote) ?></span>
            <span class="kpi-pill kpi-pill-<?= e($pillTone) ?>"><?= e($pillText) ?></span>
        </div>
    </<?= $tag ?>>
    <?php
}

function fetch_complaint_status_counts(PDO $pdo): array
{
    $counts = ['Baru' => 0, 'Diproses' => 0, 'Selesai' => 0];
    $rows = $pdo->query('SELECT status, COUNT(*) AS total FROM complaints GROUP BY status')->fetchAll();
    foreach ($rows as $row) {
        $key = normalize_status((string) $row['status']);
        if (isset($counts[$key])) {
            $counts[$key] += (int) $row['total'];
        }
    }

    return $counts;
}

function ensure_complaint_foto_column(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $col = $pdo->query("SHOW COLUMNS FROM complaints LIKE 'foto'")->fetch();
    if (!$col) {
        $pdo->exec('ALTER TABLE complaints ADD COLUMN foto VARCHAR(255) NULL DEFAULT NULL AFTER isi');
    }
}

function handle_complaint_photo_upload(array $file, array &$errors): ?string
{
    if (empty($file) || !isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $errorCode = (int) $file['error'];
    if ($errorCode !== UPLOAD_ERR_OK) {
        if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
            $errors[] = 'Ukuran foto terlalu besar. Maksimal 3 MB.';
        } else {
            $errors[] = 'Gagal mengunggah foto pengaduan. Silakan coba kembali.';
        }
        return null;
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        $errors[] = 'File foto yang diunggah tidak valid.';
        return null;
    }

    $maxBytes = 3 * 1024 * 1024;
    if ((int) ($file['size'] ?? 0) > $maxBytes) {
        $errors[] = 'Ukuran foto maksimal 3 MB.';
        return null;
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    $mime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = (string) finfo_file($finfo, $tmpName);
            finfo_close($finfo);
        }
    } elseif (function_exists('mime_content_type')) {
        $mime = (string) mime_content_type($tmpName);
    }

    if (!isset($allowedMime[$mime])) {
        $errors[] = 'Format foto harus berupa JPG, PNG, WEBP, atau GIF.';
        return null;
    }

    $uploadDir = dirname(__DIR__) . '/uploads/pengaduan';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        $errors[] = 'Folder penyimpanan foto tidak dapat dibuat.';
        return null;
    }

    $filename = 'pgd_' . date('YmdHis') . '_' . bin2hex(random_bytes(5)) . '.' . $allowedMime[$mime];
    $destPath = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($tmpName, $destPath)) {
        $errors[] = 'Gagal menyimpan file foto ke server.';
        return null;
    }

    return 'uploads/pengaduan/' . $filename;
}

function delete_complaint_photo(?string $relativePath): void
{
    $relativePath = ltrim((string) $relativePath, '/');
    if ($relativePath === '' || strpos($relativePath, 'uploads/pengaduan/') !== 0) {
        return;
    }

    $baseDir = realpath(dirname(__DIR__) . '/uploads/pengaduan');
    $fullPath = realpath(dirname(__DIR__) . '/' . $relativePath);
    if ($baseDir !== false && $fullPath !== false && strpos($fullPath, $baseDir . DIRECTORY_SEPARATOR) === 0 && is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function fetch_complaints_report(PDO $pdo, array $filters = [], string $orderBy = "FIELD(c.status, 'Diproses', 'Selesai', 'Baru'), c.tanggal DESC, c.id DESC"): array
{
    ensure_complaint_foto_column($pdo);

    $sql = '
        SELECT
            c.id,
            c.nomor_pengaduan,
            c.judul,
            c.isi,
            c.foto,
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

    $status = (string) ($filters['status'] ?? '');
    if ($status === 'aktif_selesai') {
        $sql .= " AND c.status IN ('Diproses', 'Selesai')";
    } elseif ($status !== '') {
        $sql .= ' AND c.status = ?';
        $params[] = $status;
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $sql .= ' AND c.category_id = ?';
        $params[] = $categoryId;
    }

    $dateFrom = (string) ($filters['dari'] ?? '');
    if ($dateFrom !== '') {
        $sql .= ' AND DATE(c.tanggal) >= ?';
        $params[] = $dateFrom;
    }

    $dateTo = (string) ($filters['sampai'] ?? '');
    if ($dateTo !== '') {
        $sql .= ' AND DATE(c.tanggal) <= ?';
        $params[] = $dateTo;
    }

    $q = (string) ($filters['q'] ?? '');
    if ($q !== '') {
        $sql .= ' AND (c.nomor_pengaduan LIKE ? OR c.judul LIKE ? OR u.nama LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= ' ORDER BY ' . $orderBy;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function fetch_complaint_detail(PDO $pdo, int $id, int $userId = 0): ?array
{
    if ($id <= 0) {
        return null;
    }

    ensure_complaint_foto_column($pdo);

    $sql = '
        SELECT
            c.id,
            c.nomor_pengaduan,
            c.judul,
            c.isi,
            c.foto,
            c.tanggal,
            c.status,
            u.nama AS nama_pelapor,
            u.username AS username_pelapor,
            cat.nama_kategori
        FROM complaints c
        INNER JOIN users u ON u.id = c.user_id
        INNER JOIN categories cat ON cat.id = c.category_id
        WHERE c.id = ?
    ';
    $params = [$id];

    if ($userId > 0) {
        $sql .= ' AND c.user_id = ?';
        $params[] = $userId;
    }

    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

function fetch_category_metrics(PDO $pdo, int $userId = 0): array
{
    if ($userId > 0) {
        $stmt = $pdo->prepare("
            SELECT
                cat.id,
                cat.nama_kategori,
                COUNT(c.id) AS total,
                SUM(CASE WHEN LOWER(c.status) = 'baru' THEN 1 ELSE 0 END) AS total_baru,
                SUM(CASE WHEN LOWER(c.status) = 'diproses' THEN 1 ELSE 0 END) AS total_diproses,
                SUM(CASE WHEN LOWER(c.status) = 'selesai' THEN 1 ELSE 0 END) AS total_selesai
            FROM categories cat
            LEFT JOIN complaints c ON c.category_id = cat.id AND c.user_id = ?
            GROUP BY cat.id, cat.nama_kategori
            ORDER BY total DESC, cat.id ASC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    return $pdo->query("
        SELECT
            cat.id,
            cat.nama_kategori,
            COUNT(c.id) AS total,
            SUM(CASE WHEN LOWER(c.status) = 'baru' THEN 1 ELSE 0 END) AS total_baru,
            SUM(CASE WHEN LOWER(c.status) = 'diproses' THEN 1 ELSE 0 END) AS total_diproses,
            SUM(CASE WHEN LOWER(c.status) = 'selesai' THEN 1 ELSE 0 END) AS total_selesai
        FROM categories cat
        LEFT JOIN complaints c ON c.category_id = cat.id
        GROUP BY cat.id, cat.nama_kategori
        ORDER BY total DESC, cat.id ASC
    ")->fetchAll();
}

function render_category_metrics_bars(array $categoryMetrics, int $maxScale): void
{
    if (empty($categoryMetrics)) {
        echo '<div class="empty-state"><p>Belum ada kategori layanan yang terdaftar.</p></div>';
        return;
    }

    $scale = max(1, $maxScale);
    echo '<div class="metric-bars">';
    foreach ($categoryMetrics as $row) {
        $total = (int) $row['total'];
        $baru = (int) $row['total_baru'];
        $proses = (int) $row['total_diproses'];
        $selesai = (int) $row['total_selesai'];

        $wBaru = round(($baru / $scale) * 100, 2);
        $wProses = round(($proses / $scale) * 100, 2);
        $wSelesai = round(($selesai / $scale) * 100, 2);
        ?>
        <div class="metric-bar-item">
            <div class="metric-bar-head">
                <span class="metric-bar-title"><?= e($row['nama_kategori']) ?></span>
                <span class="metric-bar-count"><?= $total ?> laporan</span>
            </div>
            <div class="metric-bar-track" role="img" aria-label="<?= e($row['nama_kategori']) ?>: <?= $total ?> laporan">
                <?php if ($baru > 0): ?>
                    <span class="metric-seg seg-baru" style="width: <?= $wBaru ?>%" title="Baru: <?= $baru ?>"></span>
                <?php endif; ?>
                <?php if ($proses > 0): ?>
                    <span class="metric-seg seg-diproses" style="width: <?= $wProses ?>%" title="Diproses: <?= $proses ?>"></span>
                <?php endif; ?>
                <?php if ($selesai > 0): ?>
                    <span class="metric-seg seg-selesai" style="width: <?= $wSelesai ?>%" title="Selesai: <?= $selesai ?>"></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    echo '</div>';
}

function fetch_complaint_trend(PDO $pdo, string $periode, int $userId = 0): array
{
    $periode = in_array($periode, ['mingguan', 'bulanan', 'tahunan'], true) ? $periode : 'bulanan';
    $buckets = [];
    $userFilterSql = $userId > 0 ? ' AND user_id = ?' : '';

    if ($periode === 'mingguan') {
        $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
        for ($i = 6; $i >= 0; $i--) {
            $ts = strtotime("-{$i} days");
            $key = date('Y-m-d', $ts);
            $buckets[$key] = [
                'label'   => ($hari[(int) date('w', $ts)] ?? '') . ' ' . date('d', $ts),
                'masuk'   => 0,
                'selesai' => 0,
            ];
        }

        $startDate = date('Y-m-d', strtotime('-6 days'));
        $endDate = date('Y-m-d');
        $params = [$startDate, $endDate];
        if ($userId > 0) {
            $params[] = $userId;
        }
        $stmt = $pdo->prepare("
            SELECT
                DATE(tanggal) AS bucket,
                COUNT(*) AS total_masuk,
                SUM(CASE WHEN LOWER(status) = 'selesai' THEN 1 ELSE 0 END) AS total_selesai
            FROM complaints
            WHERE DATE(tanggal) >= ? AND DATE(tanggal) <= ?{$userFilterSql}
            GROUP BY DATE(tanggal)
        ");
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $k = (string) $row['bucket'];
            if (isset($buckets[$k])) {
                $buckets[$k]['masuk'] = (int) $row['total_masuk'];
                $buckets[$k]['selesai'] = (int) $row['total_selesai'];
            }
        }
        $subtitle = '7 hari terakhir';
    } elseif ($periode === 'tahunan') {
        $currentYear = (int) date('Y');
        $startYear = $currentYear - 4;
        for ($y = $startYear; $y <= $currentYear; $y++) {
            $buckets[(string) $y] = [
                'label'   => (string) $y,
                'masuk'   => 0,
                'selesai' => 0,
            ];
        }

        $params = [$startYear];
        if ($userId > 0) {
            $params[] = $userId;
        }
        $stmt = $pdo->prepare("
            SELECT
                YEAR(tanggal) AS bucket,
                COUNT(*) AS total_masuk,
                SUM(CASE WHEN LOWER(status) = 'selesai' THEN 1 ELSE 0 END) AS total_selesai
            FROM complaints
            WHERE YEAR(tanggal) >= ?{$userFilterSql}
            GROUP BY YEAR(tanggal)
        ");
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $k = (string) $row['bucket'];
            if (isset($buckets[$k])) {
                $buckets[$k]['masuk'] = (int) $row['total_masuk'];
                $buckets[$k]['selesai'] = (int) $row['total_selesai'];
            }
        }
        $subtitle = '5 tahun terakhir';
    } else {
        $bulanSingkat = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];
        $anchorMonth = date('Y-m-01');
        for ($i = 11; $i >= 0; $i--) {
            $ts = strtotime($anchorMonth . " -{$i} months");
            $key = date('Y-m', $ts);
            $m = (int) date('n', $ts);
            $buckets[$key] = [
                'label'   => $bulanSingkat[$m] ?? date('M', $ts),
                'masuk'   => 0,
                'selesai' => 0,
            ];
        }

        $startMonthDate = date('Y-m-01', strtotime($anchorMonth . ' -11 months'));
        $params = [$startMonthDate];
        if ($userId > 0) {
            $params[] = $userId;
        }
        $stmt = $pdo->prepare("
            SELECT
                DATE_FORMAT(tanggal, '%Y-%m') AS bucket,
                COUNT(*) AS total_masuk,
                SUM(CASE WHEN LOWER(status) = 'selesai' THEN 1 ELSE 0 END) AS total_selesai
            FROM complaints
            WHERE DATE(tanggal) >= ?{$userFilterSql}
            GROUP BY DATE_FORMAT(tanggal, '%Y-%m')
        ");
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $k = (string) $row['bucket'];
            if (isset($buckets[$k])) {
                $buckets[$k]['masuk'] = (int) $row['total_masuk'];
                $buckets[$k]['selesai'] = (int) $row['total_selesai'];
            }
        }
        $subtitle = '12 bulan terakhir';
    }

    $points = array_values($buckets);
    $totalMasuk = 0;
    $totalSelesai = 0;
    foreach ($points as $pt) {
        $totalMasuk += $pt['masuk'];
        $totalSelesai += $pt['selesai'];
    }

    return [
        'periode'       => $periode,
        'subtitle'      => $subtitle,
        'total_masuk'   => $totalMasuk,
        'total_selesai' => $totalSelesai,
        'points'        => $points,
    ];
}

function render_complaint_line_chart(array $points): void
{
    $count = count($points);
    if ($count === 0) {
        return;
    }

    $left = 40.0;
    $right = 738.0;
    $top = 18.0;
    $bottom = 208.0;
    $plotW = $right - $left;
    $plotH = $bottom - $top;

    $maxRaw = 0;
    foreach ($points as $p) {
        $maxRaw = max($maxRaw, (int) $p['masuk'], (int) $p['selesai']);
    }
    $yMax = max(4, (int) (ceil($maxRaw / 4) * 4));
    $stepX = $count > 1 ? $plotW / ($count - 1) : 0.0;

    $masukCoords = [];
    $selesaiCoords = [];
    $dotsMasuk = [];
    $dotsSelesai = [];
    $xLabels = [];

    foreach ($points as $idx => $pt) {
        $x = $count > 1 ? ($left + ($idx * $stepX)) : ($left + ($plotW / 2));
        $masukVal = (int) $pt['masuk'];
        $selesaiVal = (int) $pt['selesai'];
        $yMasuk = $bottom - (($masukVal / $yMax) * $plotH);
        $ySelesai = $bottom - (($selesaiVal / $yMax) * $plotH);

        $rx = round($x, 1);
        $ryM = round($yMasuk, 1);
        $ryS = round($ySelesai, 1);

        $masukCoords[] = $rx . ',' . $ryM;
        $selesaiCoords[] = $rx . ',' . $ryS;
        $dotsMasuk[] = ['x' => $rx, 'y' => $ryM, 'label' => $pt['label'], 'masuk' => $masukVal, 'selesai' => $selesaiVal];
        $dotsSelesai[] = ['x' => $rx, 'y' => $ryS, 'label' => $pt['label'], 'masuk' => $masukVal, 'selesai' => $selesaiVal];
        $xLabels[] = ['x' => $rx, 'label' => $pt['label']];
    }

    $firstX = $dotsMasuk[0]['x'];
    $lastX = $dotsMasuk[$count - 1]['x'];
    $areaPoints = $firstX . ',' . $bottom . ' ' . implode(' ', $masukCoords) . ' ' . $lastX . ',' . $bottom;
    ?>
    <div class="line-chart-wrap">
        <svg class="line-chart-svg" viewBox="0 0 760 248" role="img" aria-label="Grafik garis tren laporan pengaduan">
            <?php for ($i = 0; $i <= 4; $i++): ?>
                <?php
                $val = (int) (($yMax / 4) * $i);
                $y = round($bottom - (($val / $yMax) * $plotH), 1);
                ?>
                <line
                    x1="<?= $left ?>"
                    y1="<?= $y ?>"
                    x2="<?= $right ?>"
                    y2="<?= $y ?>"
                    stroke="#CCD0CF"
                    stroke-width="1"
                    <?= $i > 0 ? 'stroke-dasharray="4 4"' : '' ?>
                />
                <text x="30" y="<?= $y + 4 ?>" text-anchor="end" class="chart-axis-text"><?= $val ?></text>
            <?php endfor; ?>

            <polygon fill="rgba(17, 33, 45, 0.08)" points="<?= e($areaPoints) ?>" />

            <polyline
                fill="none"
                stroke="#11212D"
                stroke-width="2.4"
                stroke-linecap="round"
                stroke-linejoin="round"
                points="<?= e(implode(' ', $masukCoords)) ?>"
            />

            <polyline
                fill="none"
                stroke="#4A5C6A"
                stroke-width="2.2"
                stroke-linecap="round"
                stroke-linejoin="round"
                points="<?= e(implode(' ', $selesaiCoords)) ?>"
            />

            <?php foreach ($dotsSelesai as $dot): ?>
                <circle
                    cx="<?= $dot['x'] ?>"
                    cy="<?= $dot['y'] ?>"
                    r="4"
                    fill="#CCD0CF"
                    stroke="#4A5C6A"
                    stroke-width="2"
                    class="chart-point-dot"
                >
                    <title><?= e($dot['label'] . ': ' . $dot['selesai'] . ' selesai') ?></title>
                </circle>
            <?php endforeach; ?>

            <?php foreach ($dotsMasuk as $dot): ?>
                <circle
                    cx="<?= $dot['x'] ?>"
                    cy="<?= $dot['y'] ?>"
                    r="4.2"
                    fill="#FFFFFF"
                    stroke="#11212D"
                    stroke-width="2.2"
                    class="chart-point-dot"
                >
                    <title><?= e($dot['label'] . ': ' . $dot['masuk'] . ' laporan masuk, ' . $dot['selesai'] . ' selesai') ?></title>
                </circle>
            <?php endforeach; ?>

            <?php foreach ($xLabels as $xl): ?>
                <text x="<?= $xl['x'] ?>" y="232" text-anchor="middle" class="chart-axis-text"><?= e($xl['label']) ?></text>
            <?php endforeach; ?>
        </svg>
    </div>
    <?php
}

function format_tanggal(string $datetime): string
{
    $trimmed = trim($datetime);
    $timestamp = strtotime($trimmed);
    if ($timestamp === false) {
        return $datetime;
    }

    $bulan = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    $m = (int) date('n', $timestamp);
    $datePart = date('d', $timestamp) . ' ' . ($bulan[$m] ?? date('M', $timestamp)) . ' ' . date('Y', $timestamp);

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
        return $datePart;
    }

    return $datePart . ', ' . date('H:i', $timestamp);
}

function nav_items_for_role(string $role): array
{
    return match ($role) {
        'admin' => [
            ['key' => 'dashboard', 'label' => 'Dashboard',       'href' => 'admin/index.php'],
            ['key' => 'users',     'label' => 'Kelola User',     'href' => 'admin/kelola_user.php'],
            ['key' => 'kategori',  'label' => 'Kelola Kategori', 'href' => 'admin/kategori.php'],
            ['key' => 'laporan',   'label' => 'Laporan',         'href' => 'admin/laporan.php'],
        ],
        'petugas' => [
            ['key' => 'dashboard', 'label' => 'Dashboard',        'href' => 'petugas/index.php'],
            ['key' => 'kelola',    'label' => 'Kelola Pengaduan', 'href' => 'petugas/kelola_pengaduan.php'],
            ['key' => 'laporan',   'label' => 'Laporan',          'href' => 'petugas/laporan.php'],
        ],
        'pelapor' => [
            ['key' => 'dashboard', 'label' => 'Dashboard',      'href' => 'pelapor/index.php'],
            ['key' => 'pengaduan', 'label' => 'Pengaduan Saya', 'href' => 'pelapor/pengaduan.php'],
        ],
        default => [],
    };
}

function brand_logo_svg(): string
{
    return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">'
        . '<path d="M5 6.5C5 4.84315 6.34315 3.5 8 3.5H16C17.6569 3.5 19 4.84315 19 6.5V13.5C19 15.1569 17.6569 16.5 16 16.5H11.2L7.2 20V16.5H8C6.34315 16.5 5 15.1569 5 13.5V6.5Z" fill="currentColor"/>'
        . '<path d="M9 10L11.2 12.2L15.2 8.2" stroke="#11212D" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';
}

function nav_icon_svg(string $key): string
{
    $attrs = 'width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';

    return match ($key) {
        'dashboard' => '<svg ' . $attrs . '><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
        'users' => '<svg ' . $attrs . '><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'kategori' => '<svg ' . $attrs . '><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
        'laporan' => '<svg ' . $attrs . '><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/><line x1="8" y1="9" x2="10" y2="9"/></svg>',
        'kelola', 'daftar' => '<svg ' . $attrs . '><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M8 14h8"/><path d="M8 17h5"/></svg>',
        'pengaduan', 'riwayat' => '<svg ' . $attrs . '><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>',
        'tambah' => '<svg ' . $attrs . '><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>',
        'logout' => '<svg ' . $attrs . '><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        default => '<svg ' . $attrs . '><circle cx="12" cy="12" r="9"/></svg>',
    };
}

function kpi_icon_svg(string $type): string
{
    $attrs = 'width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';

    return match ($type) {
        'users' => '<svg ' . $attrs . '><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'categories' => '<svg ' . $attrs . '><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
        'pending' => '<svg ' . $attrs . '><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>',
        'done' => '<svg ' . $attrs . '><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
        'total' => '<svg ' . $attrs . '><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>',
        default => '<svg ' . $attrs . '><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="8" y1="10" x2="16" y2="10"/><line x1="8" y1="14" x2="13" y2="14"/></svg>',
    };
}

function format_hari_tanggal_sekarang(): string
{
    $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $bulan = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
    ];
    $w = (int) date('w');
    $m = (int) date('n');

    return ($hari[$w] ?? date('D')) . ', ' . date('d') . ' ' . ($bulan[$m] ?? date('M')) . ' ' . date('Y');
}

function quick_search_config_for_role(string $role): array
{
    return match ($role) {
        'admin' => [
            'href'        => 'admin/laporan.php',
            'placeholder' => 'Cari nomor laporan, judul, atau pelapor...',
        ],
        'petugas' => [
            'href'        => 'petugas/kelola_pengaduan.php',
            'placeholder' => 'Cari nomor laporan, judul, atau pelapor...',
        ],
        'pelapor' => [
            'href'        => 'pelapor/pengaduan.php',
            'placeholder' => 'Cari nomor atau judul pengaduan...',
        ],
        default => [
            'href'        => 'index.php',
            'placeholder' => 'Cari...',
        ],
    };
}

function user_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $initials = '';
    foreach ($parts as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
        if (strlen($initials) >= 2) {
            break;
        }
    }

    return $initials !== '' ? $initials : 'U';
}

function render_app_header(string $pageTitle, string $activeNav = '', string $pageLead = '', array $headerAction = []): void
{
    $role = current_user_role();
    $navItems = nav_items_for_role($role);
    $flash = get_flash();
    $quickSearch = quick_search_config_for_role($role);
    $currentQ = trim((string) ($_GET['q'] ?? ''));
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaduan Sterida — <?= e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset_url('assets/img/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('assets/css/style.css')) ?>">
</head>
<body class="app-body">
<div class="app-shell">
    <aside class="app-sidebar" aria-label="Navigasi Utama">
        <div class="sidebar-top">
            <a href="<?= e(app_url(dashboard_path_for_role($role))) ?>" class="brand-block">
                <span class="brand-mark" aria-hidden="true"><?= brand_logo_svg() ?></span>
                <span class="brand-text">
                    <strong>Pengaduan Sterida</strong>
                    <small>Layanan Sekolah</small>
                </span>
            </a>

            <div class="sidebar-search">
                <span class="sidebar-search-icon" aria-hidden="true">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input
                    type="text"
                    id="menuSearchInput"
                    placeholder="Cari menu..."
                    aria-label="Cari menu navigasi"
                    autocomplete="off"
                >
                <kbd class="kbd-hint">Ctrl K</kbd>
            </div>

            <div class="sidebar-nav-group">
                <div class="sidebar-section-label">Menu Utama</div>
                <nav class="sidebar-nav" id="sidebarNav">
                    <?php foreach ($navItems as $item): ?>
                        <?php $isActive = $item['key'] === $activeNav; ?>
                        <a href="<?= e(app_url($item['href'])) ?>"
                           class="nav-link<?= $isActive ? ' is-active' : '' ?>"
                           data-menu-label="<?= e(strtolower($item['label'])) ?>"
                           <?= $isActive ? 'aria-current="page"' : '' ?>>
                            <span class="nav-icon"><?= nav_icon_svg($item['key']) ?></span>
                            <span><?= e($item['label']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            </div>
        </div>

        <div class="sidebar-footer">
            <form method="post" action="<?= e(app_url('auth/logout.php')) ?>" class="logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="nav-logout-btn">
                    <span class="nav-icon"><?= nav_icon_svg('logout') ?></span>
                    <span>Keluar</span>
                </button>
            </form>

            <div class="account-box">
                <span class="account-avatar" aria-hidden="true"><?= e(user_initials(current_user_name())) ?></span>
                <div class="account-info">
                    <div class="account-name"><?= e(current_user_name()) ?></div>
                    <div class="account-meta">
                        <span>@<?= e(current_user_username()) ?></span>
                        <span>&middot;</span>
                        <span><?= e(role_label($role)) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </aside>

    <div class="app-main">
        <header class="top-navbar no-print">
            <form method="get" action="<?= e(app_url($quickSearch['href'])) ?>" class="top-search-form">
                <span class="top-search-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </span>
                <input
                    type="text"
                    name="q"
                    value="<?= e($currentQ) ?>"
                    placeholder="<?= e($quickSearch['placeholder']) ?>"
                    aria-label="Pencarian cepat"
                >
            </form>

            <div class="top-navbar-right">
                <div class="date-widget">
                    <span class="date-icon" aria-hidden="true">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </span>
                    <div class="date-text">
                        <strong><?= e(format_hari_tanggal_sekarang()) ?></strong>
                        <span>Portal Layanan Sekolah</span>
                    </div>
                </div>
                <span class="role-chip role-<?= e($role) ?>"><?= e(role_label($role)) ?></span>
            </div>
        </header>

        <div class="page-hero">
            <div class="page-heading">
                <h1><?= e($pageTitle) ?></h1>
                <?php if ($pageLead !== ''): ?>
                    <p class="page-lead"><?= e($pageLead) ?></p>
                <?php endif; ?>
            </div>
            <?php if (!empty($headerAction['label']) && !empty($headerAction['href'])): ?>
                <div class="page-actions">
                    <a href="<?= e(app_url($headerAction['href'])) ?>" class="btn btn-primary">
                        <?= e($headerAction['label']) ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <main class="page-content">
            <?php if ($flash !== null): ?>
                <div class="alert alert-<?= e($flash['type'] === 'success' ? 'success' : 'error') ?>" role="status">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>
    <?php
}

function render_complaint_detail_modal(?array $complaint, string $closeUrl, bool $canUpdateStatus = false, string $redirectTo = 'kelola'): void
{
    if ($complaint === null) {
        return;
    }

    $statuses = ['Baru', 'Diproses', 'Selesai'];
    $normalizedStatus = normalize_status((string) $complaint['status']);
    $currentIdx = array_search($normalizedStatus, $statuses, true);
    if ($currentIdx === false) {
        $currentIdx = 0;
    }

    $timelineItems = [
        [
            'title' => 'Baru — Laporan Diterima',
            'desc'  => 'Pengaduan tercatat pada ' . format_tanggal((string) $complaint['tanggal']) . '.',
            'state' => $currentIdx === 0 ? 'is-current' : 'is-done',
            'tag'   => $currentIdx === 0 ? 'Status Saat Ini' : 'Selesai',
        ],
        [
            'title' => 'Diproses — Penanganan Petugas',
            'desc'  => $currentIdx >= 1
                ? 'Petugas sedang meninjau dan menindaklanjuti kendala layanan yang dilaporkan.'
                : 'Menunggu antrean peninjauan oleh petugas layanan sekolah.',
            'state' => $currentIdx === 1 ? 'is-current' : ($currentIdx > 1 ? 'is-done' : 'is-pending'),
            'tag'   => $currentIdx === 1 ? 'Status Saat Ini' : ($currentIdx > 1 ? 'Selesai' : 'Menunggu'),
        ],
        [
            'title' => 'Selesai — Penanganan Tuntas',
            'desc'  => $currentIdx === 2
                ? 'Pengaduan telah selesai ditangani dan ditutup oleh petugas.'
                : 'Akan ditandai selesai setelah penanganan tuntas.',
            'state' => $currentIdx === 2 ? 'is-current' : 'is-pending',
            'tag'   => $currentIdx === 2 ? 'Tuntas' : 'Menunggu',
        ],
    ];
    ?>
    <div
        id="detailModal"
        class="modal-backdrop no-print"
        role="dialog"
        aria-modal="true"
        aria-labelledby="detailModalTitle"
    >
        <div class="modal-dialog modal-dialog-lg">
            <div class="modal-header">
                <div>
                    <div class="modal-eyebrow"><?= e($complaint['nomor_pengaduan']) ?></div>
                    <h2 id="detailModalTitle"><?= e($complaint['judul']) ?></h2>
                </div>
                <div class="row-actions">
                    <span class="badge <?= e(status_badge_class($normalizedStatus)) ?>">
                        <?= e($normalizedStatus) ?>
                    </span>
                    <a href="<?= e(app_url($closeUrl)) ?>" class="modal-close-btn" aria-label="Tutup modal detail">&times;</a>
                </div>
            </div>

            <div class="modal-body">
                <dl class="meta-grid">
                    <div class="meta-item">
                        <dt>Pelapor</dt>
                        <dd><?= e($complaint['nama_pelapor']) ?> (<code>@<?= e($complaint['username_pelapor']) ?></code>)</dd>
                    </div>
                    <div class="meta-item">
                        <dt>Kategori Layanan</dt>
                        <dd><?= e($complaint['nama_kategori']) ?></dd>
                    </div>
                    <div class="meta-item">
                        <dt>Tanggal Lapor</dt>
                        <dd><?= e(format_tanggal((string) $complaint['tanggal'])) ?></dd>
                    </div>
                </dl>

                <div class="detail-section">
                    <h3>Timeline Status Pengaduan</h3>
                    <ol class="status-timeline" aria-label="Timeline Status Pengaduan">
                        <?php foreach ($timelineItems as $step): ?>
                            <li class="timeline-item <?= e($step['state']) ?>">
                                <span class="timeline-marker" aria-hidden="true"></span>
                                <div class="timeline-content">
                                    <div class="timeline-head">
                                        <strong><?= e($step['title']) ?></strong>
                                        <span class="timeline-tag"><?= e($step['tag']) ?></span>
                                    </div>
                                    <p><?= e($step['desc']) ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <div class="detail-section">
                    <h3>Uraian Pengaduan</h3>
                    <div class="prose-box"><?= nl2br(e((string) $complaint['isi'])) ?></div>
                </div>

                <?php if (!empty($complaint['foto'])): ?>
                    <div class="detail-section">
                        <h3>Lampiran Foto</h3>
                        <a href="<?= e(app_url((string) $complaint['foto'])) ?>" target="_blank" rel="noopener noreferrer" class="detail-photo-link" title="Klik untuk melihat ukuran penuh">
                            <img src="<?= e(app_url((string) $complaint['foto'])) ?>" alt="Foto pengaduan <?= e($complaint['nomor_pengaduan']) ?>" class="detail-photo-img">
                        </a>
                    </div>
                <?php endif; ?>

                <?php if ($canUpdateStatus): ?>
                    <div class="detail-section detail-status-box">
                        <h3>Perbarui Status Penanganan</h3>
                        <form method="post" action="<?= e(app_url('petugas/ubah_status.php')) ?>" class="inline-status-update-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id" value="<?= (int) $complaint['id'] ?>">
                            <input type="hidden" name="redirect_to" value="<?= e($redirectTo) ?>">
                            <select name="status" aria-label="Pilih status baru" required>
                                <?php foreach ($statuses as $opt): ?>
                                    <option value="<?= e($opt) ?>" <?= $normalizedStatus === $opt ? 'selected' : '' ?>>
                                        <?= e($opt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary">Simpan Status</button>
                        </form>
                    </div>
                <?php endif; ?>

                <div class="form-actions modal-footer-actions">
                    <a href="<?= e(app_url($closeUrl)) ?>" class="btn btn-outline">Tutup</a>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var modal = document.getElementById('detailModal');
        var closeUrl = <?= json_encode(app_url($closeUrl)) ?>;
        if (!modal) return;
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                window.location.href = closeUrl;
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                window.location.href = closeUrl;
            }
        });
    })();
    </script>
    <?php
}

function render_app_footer(): void
{
    ?>
        </main>
    </div>
</div>
<script>
(function () {
    var input = document.getElementById('menuSearchInput');
    var nav = document.getElementById('sidebarNav');
    if (!input || !nav) return;
    var links = nav.querySelectorAll('.nav-link');
    input.addEventListener('input', function () {
        var term = input.value.trim().toLowerCase();
        links.forEach(function (link) {
            var label = link.getAttribute('data-menu-label') || '';
            link.style.display = (term === '' || label.indexOf(term) !== -1) ? '' : 'none';
        });
    });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            input.focus();
            input.select();
        }
    });
})();

(function () {
    var selects = document.querySelectorAll('select:not([disabled]):not([multiple])');
    if (!selects.length) return;

    var activeMenu = null;

    function closeAll() {
        if (!activeMenu) return;
        activeMenu.menu.hidden = true;
        activeMenu.trigger.setAttribute('aria-expanded', 'false');
        activeMenu.wrapper.classList.remove('is-open');
        activeMenu = null;
    }

    selects.forEach(function (select) {
        if (select.dataset.enhanced === '1') return;
        select.dataset.enhanced = '1';

        var wrapper = document.createElement('div');
        wrapper.className = 'custom-select';
        if (select.classList.contains('inline-status-select')) {
            wrapper.classList.add('custom-select-inline');
        }

        var trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'custom-select-trigger';
        if (select.classList.contains('inline-status-select')) {
            trigger.classList.add('inline-status-trigger');
        }
        ['status-select-baru', 'status-select-diproses', 'status-select-selesai'].forEach(function (cls) {
            if (select.classList.contains(cls)) {
                trigger.classList.add(cls);
            }
        });
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        if (select.getAttribute('aria-label')) {
            trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
        }

        var triggerLabel = document.createElement('span');
        triggerLabel.className = 'custom-select-label';
        var selectedOpt = select.options[select.selectedIndex];
        triggerLabel.textContent = selectedOpt ? selectedOpt.text : '';

        var chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        chevron.setAttribute('width', '14');
        chevron.setAttribute('height', '14');
        chevron.setAttribute('viewBox', '0 0 24 24');
        chevron.setAttribute('fill', 'none');
        chevron.setAttribute('stroke', 'currentColor');
        chevron.setAttribute('stroke-width', '2.2');
        chevron.setAttribute('stroke-linecap', 'round');
        chevron.setAttribute('stroke-linejoin', 'round');
        chevron.setAttribute('aria-hidden', 'true');
        chevron.classList.add('custom-select-chevron');
        var poly = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
        poly.setAttribute('points', '6 9 12 15 18 9');
        chevron.appendChild(poly);

        trigger.appendChild(triggerLabel);
        trigger.appendChild(chevron);

        var menu = document.createElement('div');
        menu.className = 'custom-select-menu';
        menu.setAttribute('role', 'listbox');
        menu.hidden = true;

        function buildOptions() {
            menu.innerHTML = '';
            Array.prototype.forEach.call(select.options, function (opt, idx) {
                var item = document.createElement('button');
                item.type = 'button';
                item.className = 'custom-select-option' + (idx === select.selectedIndex ? ' is-selected' : '');
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', idx === select.selectedIndex ? 'true' : 'false');
                item.dataset.value = opt.value;

                var textSpan = document.createElement('span');
                textSpan.textContent = opt.text;
                item.appendChild(textSpan);

                if (idx === select.selectedIndex) {
                    var check = document.createElement('span');
                    check.className = 'custom-select-check';
                    check.textContent = '✓';
                    item.appendChild(check);
                }

                item.addEventListener('click', function () {
                    var changed = select.value !== opt.value;
                    select.value = opt.value;
                    triggerLabel.textContent = opt.text;
                    closeAll();
                    buildOptions();
                    if (changed) {
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });

                menu.appendChild(item);
            });
        }

        buildOptions();

        function positionMenu() {
            var rect = trigger.getBoundingClientRect();
            menu.style.minWidth = Math.max(rect.width, 150) + 'px';
            menu.style.left = Math.min(rect.left, window.innerWidth - Math.max(rect.width, 150) - 12) + 'px';

            var spaceBelow = window.innerHeight - rect.bottom;
            var estHeight = Math.min(select.options.length * 38 + 12, 240);
            if (spaceBelow < estHeight + 12 && rect.top > estHeight + 12) {
                menu.style.top = 'auto';
                menu.style.bottom = (window.innerHeight - rect.top + 6) + 'px';
            } else {
                menu.style.bottom = 'auto';
                menu.style.top = (rect.bottom + 6) + 'px';
            }
        }

        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = menu.hidden;
            closeAll();
            if (willOpen) {
                menu.hidden = false;
                positionMenu();
                trigger.setAttribute('aria-expanded', 'true');
                wrapper.classList.add('is-open');
                activeMenu = { wrapper: wrapper, trigger: trigger, menu: menu };
            }
        });

        select.parentNode.insertBefore(wrapper, select);
        select.classList.add('native-select-hidden');
        select.setAttribute('tabindex', '-1');
        select.setAttribute('aria-hidden', 'true');
        wrapper.appendChild(select);
        wrapper.appendChild(trigger);
        wrapper.appendChild(menu);
    });

    document.addEventListener('click', function (e) {
        if (activeMenu && !activeMenu.wrapper.contains(e.target)) {
            closeAll();
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAll();
        }
    });

    window.addEventListener('scroll', closeAll, true);
    window.addEventListener('resize', closeAll);
})();

(function () {
    var mainEl = document.querySelector('.app-main');
    if (!mainEl) return;

    var bar = document.createElement('div');
    bar.className = 'page-transition-bar';
    document.body.appendChild(bar);

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var supportsCrossDocVT = typeof CSS !== 'undefined' && CSS.supports && CSS.supports('view-transition-name: app-main');
    var navigating = false;

    window.addEventListener('pageshow', function () {
        navigating = false;
        mainEl.classList.remove('is-page-leaving');
        bar.classList.remove('is-active');
    });

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
            return;
        }
        var link = e.target.closest('a[href]');
        if (!link) return;

        var href = link.getAttribute('href') || '';
        if (
            href === '' ||
            href.charAt(0) === '#' ||
            href.indexOf('javascript:') === 0 ||
            href.indexOf('mailto:') === 0 ||
            link.hasAttribute('download') ||
            (link.target && link.target !== '_self')
        ) {
            return;
        }

        if (link.origin !== window.location.origin) return;
        if (link.href === window.location.href) return;

        bar.classList.add('is-active');

        if (reducedMotion || supportsCrossDocVT || navigating) {
            return;
        }

        e.preventDefault();
        navigating = true;
        mainEl.classList.add('is-page-leaving');
        window.setTimeout(function () {
            window.location.href = link.href;
        }, 125);
    });
})();
</script>
</body>
</html>
    <?php
}
