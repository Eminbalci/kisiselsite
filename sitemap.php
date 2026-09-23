<?php
declare(strict_types=1);

header("Content-Type: application/xml; charset=utf-8");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// Prepare base URL dynamically with sanitized Host header
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ? 'https' : 'http';
$raw_host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$clean_host = preg_match('/^[a-zA-Z0-9.:-]+$/', $raw_host) ? $raw_host : 'localhost';
$site_url = $protocol . '://' . $clean_host . rtrim(str_replace('\\', '/', dirname($_SERVER['PHP_SELF'])), '/');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

// Home Page
echo '  <url>' . "\n";
echo '    <loc>' . escape($site_url) . '/</loc>' . "\n";
echo '    <priority>1.0</priority>' . "\n";
echo '    <changefreq>daily</changefreq>' . "\n";
echo '  </url>' . "\n";

// CV Page
echo '  <url>' . "\n";
echo '    <loc>' . escape($site_url) . '/cv.php</loc>' . "\n";
echo '    <priority>0.8</priority>' . "\n";
echo '    <changefreq>monthly</changefreq>' . "\n";
echo '  </url>' . "\n";

// Project Slugs
try {
    $stmt = $pdo->query("SELECT slug, date_added FROM portfolio ORDER BY date_added DESC");
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($projects as $project) {
        if (!empty($project['slug'])) {
            echo '  <url>' . "\n";
            echo '    <loc>' . escape($site_url) . '/proje/' . escape($project['slug']) . '</loc>' . "\n";
            if (!empty($project['date_added'])) {
                echo '    <lastmod>' . date('Y-m-d', strtotime($project['date_added'])) . '</lastmod>' . "\n";
            }
            echo '    <priority>0.8</priority>' . "\n";
            echo '    <changefreq>weekly</changefreq>' . "\n";
            echo '  </url>' . "\n";
        }
    }
} catch (Throwable $e) {
    error_log("Sitemap project fetch error: " . $e->getMessage());
}

// Blog Slugs
try {
    $stmt = $pdo->query("SELECT slug, date_added FROM blog ORDER BY date_added DESC");
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($posts as $post) {
        if (!empty($post['slug'])) {
            echo '  <url>' . "\n";
            echo '    <loc>' . escape($site_url) . '/blog/' . escape($post['slug']) . '</loc>' . "\n";
            if (!empty($post['date_added'])) {
                echo '    <lastmod>' . date('Y-m-d', strtotime($post['date_added'])) . '</lastmod>' . "\n";
            }
            echo '    <priority>0.7</priority>' . "\n";
            echo '    <changefreq>weekly</changefreq>' . "\n";
            echo '  </url>' . "\n";
        }
    }
} catch (Throwable $e) {
    error_log("Sitemap blog fetch error: " . $e->getMessage());
}

echo '</urlset>' . "\n";
