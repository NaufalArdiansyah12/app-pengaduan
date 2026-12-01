<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('pelapor');

$id = (int) ($_GET['id'] ?? 0);
redirect_to($id > 0 ? 'pelapor/pengaduan.php?detail=' . $id : 'pelapor/pengaduan.php');
