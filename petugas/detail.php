<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('petugas');

$id = (int) ($_GET['id'] ?? 0);
redirect_to($id > 0 ? 'petugas/kelola_pengaduan.php?detail=' . $id : 'petugas/kelola_pengaduan.php');
