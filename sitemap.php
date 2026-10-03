<?php
declare(strict_types=1);

header("Content-Type: application/xml; charset=utf-8");
header("X-Content-Type-Options: nosniff");
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// Prepare base URL dynamically with sanitized Host header
$site_url = get_site_url();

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

// Privacy Policy Page (General)
echo '  <url>' . "\n";
echo '    <loc>' . escape($site_url) . '/privacy.html</loc>' . "\n";
echo '    <priority>0.7</priority>' . "\n";
echo '    <changefreq>monthly</changefreq>' . "\n";
echo '  </url>' . "\n";

// Project-Specific Privacy Policy URLs
try {
    $stmt_priv = $pdo->query("SELECT slug, date_added FROM portfolio WHERE has_privacy_policy = 1 ORDER BY date_added DESC");
    $priv_projects = $stmt_priv->fetchAll(PDO::FETCH_ASSOC);
    foreach ($priv_projects as $p_priv) {
        if (!empty($p_priv['slug'])) {
            echo '  <url>' . "\n";
            echo '    <loc>' . escape($site_url) . '/privacy/' . escape($p_priv['slug']) . '</loc>' . "\n";
            echo '    <priority>0.6</priority>' . "\n";
            echo '    <changefreq>monthly</changefreq>' . "\n";
            echo '  </url>' . "\n";
        }
    }
} catch (Throwable $e) {
    error_log("Sitemap project privacy fetch error: " . $e->getMessage());
}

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
