<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'arena_dashboard.php';
$arenaDashboardUser = arenaRequireDashboardRole(['CUSTOMER']);
$arenaDashboardRole = 'CUSTOMER';
require __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'sportify' . DIRECTORY_SEPARATOR . 'dashboard.php';
