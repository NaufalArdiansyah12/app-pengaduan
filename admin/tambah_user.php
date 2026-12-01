<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('admin');
redirect_to('admin/kelola_user.php');
