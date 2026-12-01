<?php

declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';

if (is_logged_in()) {
    redirect_to(dashboard_path_for_role(current_user_role()));
}

redirect_to('auth/login.php');
