<?php

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

/**
 * Mengembalikan instance koneksi PDO ke database pengaduan_sekolah.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: 'localhost';
    $port = getenv('DB_PORT') ?: '3306';
    $dbName = getenv('DB_NAME') ?: 'pengaduan_sekolah';
    $username = getenv('DB_USER') ?: 'root';
    $password = getenv('DB_PASS');
    if ($password === false) {
        $password = '';
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $dsns = [
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbName),
    ];

    // Fallback khusus Linux XAMPP / CLI jika socket default berbeda
    if ($host === 'localhost') {
        $lamppSocket = '/opt/lampp/var/mysql/mysql.sock';
        if (file_exists($lamppSocket)) {
            $dsns[] = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $lamppSocket, $dbName);
        }
        $dsns[] = sprintf('mysql:host=127.0.0.1;port=%s;dbname=%s;charset=utf8mb4', $port, $dbName);
    }

    $lastException = null;
    foreach ($dsns as $dsn) {
        try {
            $pdo = new PDO($dsn, $username, $password, $options);
            return $pdo;
        } catch (PDOException $e) {
            $lastException = $e;
        }
    }

    http_response_code(500);
    exit(
        'Koneksi ke database "' . htmlspecialchars($dbName, ENT_QUOTES, 'UTF-8') .
        '" gagal. Pastikan MySQL/MariaDB aktif dan pengaturan di config/koneksi.php sudah sesuai.'
    );
}
