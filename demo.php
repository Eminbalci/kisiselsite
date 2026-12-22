<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/demo_manager.php';

$demo_slug = DemoManager::normalizeSlug((string)($_GET['slug'] ?? ''));
$asset_path = ltrim(str_replace('\\', '/', (string)($_GET['asset'] ?? '')), '/');

if ($demo_slug === '' || !DemoManager::isValidSlug($demo_slug)) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM portfolio WHERE demo_slug = :slug LIMIT 1");
$stmt->execute(['slug' => $demo_slug]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$project || ($project['demo_type'] ?? 'none') === 'none') {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
}

$sandbox_csp = 'sandbox allow-scripts allow-forms allow-downloads allow-modals allow-popups allow-pointer-lock';
$demo_type = (string)$project['demo_type'];

if ($demo_type === 'html') {
    $raw_html = (string)($project['demo_html'] ?? '');
    if (trim($raw_html) === '') {
        http_response_code(404);
        require __DIR__ . '/404.php';
        exit();
    }
    if (stripos($raw_html, '<html') === false) {
        $safe_title = escape((string)($project['title'] ?? 'Demo'));
        $raw_html = "<!doctype html>\n<html lang=\"tr\">\n<head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>{$safe_title} - Demo</title></head>\n<body>\n{$raw_html}\n</body>\n</html>";
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Security-Policy: ' . $sandbox_csp);
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    echo $raw_html;
    exit();
}

if ($demo_type === 'files') {
    $dm = new DemoManager(__DIR__);
    $resolved = $dm->resolveFile($demo_slug, $asset_path);
    if ($resolved === null) {
        http_response_code(404);
        require __DIR__ . '/404.php';
        exit();
    }

    $contents = (string)@file_get_contents($resolved['path']);
    if ($resolved['is_html'] && $asset_path === '') {
        $base_href = rtrim(get_site_url(), '/') . '/demo/' . rawurlencode($demo_slug) . '/';
        if (stripos($contents, '<base') === false) {
            $base_tag = '<base href="' . escape($base_href) . '">';
            $replaced = preg_replace('/(<head\b[^>]*>)/i', '$1' . $base_tag, $contents, 1);
            if (is_string($replaced)) {
                $contents = $replaced;
            }
        }
    }

    header('Content-Type: ' . $resolved['mime']);
    header('Content-Security-Policy: ' . $sandbox_csp);
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    if (!$resolved['is_html']) {
        header('Access-Control-Allow-Origin: *');
    }
    echo $contents;
    exit();
}

http_response_code(404);
require __DIR__ . '/404.php';
