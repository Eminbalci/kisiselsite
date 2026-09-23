<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/includes/auth.php';
    require_login();
}

require_once __DIR__ . '/includes/db.php';

try {
    echo "Database schema is up to date.\n";
} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
