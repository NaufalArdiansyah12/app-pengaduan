<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

require_role('admin');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
redirect_to($id > 0 ? 'admin/kelola_user.php?edit=' . $id : 'admin/kelola_user.php');
