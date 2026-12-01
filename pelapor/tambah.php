<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('pelapor');
redirect_to('pelapor/pengaduan.php?tambah=1');
