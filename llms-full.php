<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/llms_generator.php';

if (!headers_sent()) {
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=3600');
}

$site_url = PHP_SAPI === 'cli' ? 'https://muhammeteminbalcioglu.com' : get_site_url();
echo build_llms_full_txt($pdo, $site_url);
