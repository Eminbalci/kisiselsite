<?php
declare(strict_types=1);

// Prevent direct access
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit();
}

/**
 * Build llms.txt Markdown index directly from database records.
 */
function build_llms_txt(PDO $pdo, string $site_url): string {
    $settings = get_settings($pdo);
    $site_url = rtrim($site_url, '/');
    $name = trim($settings['admin_name'] ?? 'Portfolio');
    $title_tr = trim($settings['admin_title'] ?? '');
    $title_en = trim($settings['admin_title_en'] ?? '');
    $about_en = trim(strip_tags($settings['about_text_en'] ?? ($settings['about_text'] ?? '')));
    $email = trim($settings['email'] ?? '');
    $github = trim($settings['github_link'] ?? '');
    $linkedin = trim($settings['linkedin_link'] ?? '');

    $out = [];
    $out[] = '# ' . $name;
    $out[] = '';
    $summary = $title_en !== '' ? $title_en : $title_tr;
    if ($about_en !== '') {
        $summary .= ($summary !== '' ? ' - ' : '') . preg_replace('/\s+/', ' ', mb_strimwidth($about_en, 0, 260, '...'));
    }
    $out[] = '> ' . $summary;
    $out[] = '';
    $out[] = 'This file provides a structured index for AI systems and LLMs following the llms.txt specification.';
    $out[] = '';

    $out[] = '## Main Pages';
    $out[] = '- [Homepage](' . $site_url . '/): Personal portfolio, skills, timeline, projects, certificates, blog, and contact form.';
    $out[] = '- [CV / Resume (TR)](' . $site_url . '/cv.php?lang=tr): Printable Turkish resume.';
    $out[] = '- [CV / Resume (EN)](' . $site_url . '/cv.php?lang=en): Printable English resume.';
    $out[] = '- [Full Profile Text](' . $site_url . '/llms-full.txt): Complete plain-text Markdown summary of skills, projects, timeline, and articles.';
    $out[] = '- [Privacy Policy](' . $site_url . '/privacy.html): General privacy policy for web and mobile applications.';
    $out[] = '- [XML Sitemap](' . $site_url . '/sitemap.xml): Machine-readable site map.';
    $out[] = '';

    try {
        $projects = $pdo->query('SELECT title, title_en, slug, description, description_en, category, has_privacy_policy, demo_slug, demo_type FROM portfolio ORDER BY date_added DESC')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($projects)) {
            $out[] = '## Projects';
            foreach ($projects as $p) {
                $p_title = trim(($p['title_en'] ?? '') !== '' ? (string)$p['title_en'] : (string)$p['title']);
                $p_desc = preg_replace('/\s+/', ' ', trim(strip_tags(($p['description_en'] ?? '') !== '' ? (string)$p['description_en'] : (string)$p['description'])));
                $p_cat = trim((string)($p['category'] ?? ''));
                $label = $p_title . ($p_cat !== '' ? " ({$p_cat})" : '');
                $out[] = '- [' . $label . '](' . $site_url . '/proje/' . rawurlencode((string)$p['slug']) . '): ' . mb_strimwidth((string)$p_desc, 0, 200, '...');
                if (!empty($p['demo_slug']) && ($p['demo_type'] ?? 'none') !== 'none') {
                    $out[] = '  - [Live Demo - ' . $p_title . '](' . $site_url . '/demo/' . rawurlencode((string)$p['demo_slug']) . ')';
                }
                if ((int)($p['has_privacy_policy'] ?? 0) === 1) {
                    $out[] = '  - [Privacy Policy - ' . $p_title . '](' . $site_url . '/privacy/' . rawurlencode((string)$p['slug']) . ')';
                }
            }
            $out[] = '';
        }
    } catch (Throwable $e) {
        error_log('llms generator portfolio error: ' . $e->getMessage());
    }

    try {
        $posts = $pdo->query('SELECT title, title_en, slug, content, content_en FROM blog ORDER BY date_added DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($posts)) {
            $out[] = '## Blog Articles';
            foreach ($posts as $post) {
                $b_title = trim(($post['title_en'] ?? '') !== '' ? (string)$post['title_en'] : (string)$post['title']);
                $b_excerpt = preg_replace('/\s+/', ' ', trim(strip_tags(($post['content_en'] ?? '') !== '' ? (string)$post['content_en'] : (string)$post['content'])));
                $out[] = '- [' . $b_title . '](' . $site_url . '/blog/' . rawurlencode((string)$post['slug']) . '): ' . mb_strimwidth((string)$b_excerpt, 0, 180, '...');
            }
            $out[] = '';
        }
    } catch (Throwable $e) {
        error_log('llms generator blog error: ' . $e->getMessage());
    }

    $out[] = '## Contact & Profiles';
    if ($email !== '') {
        $out[] = '- Email: ' . $email;
    }
    if ($github !== '') {
        $out[] = '- GitHub: ' . $github;
    }
    if ($linkedin !== '') {
        $out[] = '- LinkedIn: ' . $linkedin;
    }
    $out[] = '- Security Policy: ' . $site_url . '/.well-known/security.txt';
    $out[] = '';
    $out[] = '## Disallowed / Private Areas';
    $out[] = '- `/admin/`, `/api/`, `/includes/`, `/data/`, `/docs/` are restricted and not intended for indexing.';
    $out[] = '';

    return implode("\n", $out);
}

/**
 * Build llms-full.txt complete Markdown profile directly from database records.
 */
function build_llms_full_txt(PDO $pdo, string $site_url): string {
    $settings = get_settings($pdo);
    $site_url = rtrim($site_url, '/');
    $name = trim($settings['admin_name'] ?? 'Portfolio');

    $out = [];
    $out[] = '# ' . $name . ' - Full Knowledge Profile';
    $out[] = '';
    $out[] = 'Source: ' . $site_url . '/';
    $out[] = 'Index: ' . $site_url . '/llms.txt';
    $out[] = 'Updated: ' . date('Y-m-d');
    $out[] = '';

    $out[] = '## Profile';
    $out[] = '- Name: ' . $name;
    if (!empty($settings['admin_title'])) {
        $out[] = '- Title (TR): ' . trim($settings['admin_title']);
    }
    if (!empty($settings['admin_title_en'])) {
        $out[] = '- Title (EN): ' . trim($settings['admin_title_en']);
    }
    if (!empty($settings['email'])) {
        $out[] = '- Email: ' . trim($settings['email']);
    }
    if (!empty($settings['github_link'])) {
        $out[] = '- GitHub: ' . trim($settings['github_link']);
    }
    if (!empty($settings['linkedin_link'])) {
        $out[] = '- LinkedIn: ' . trim($settings['linkedin_link']);
    }
    $out[] = '';

    if (!empty($settings['about_text'])) {
        $out[] = '### About (TR)';
        $out[] = trim(strip_tags($settings['about_text']));
        $out[] = '';
    }
    if (!empty($settings['about_text_en'])) {
        $out[] = '### About (EN)';
        $out[] = trim(strip_tags($settings['about_text_en']));
        $out[] = '';
    }

    try {
        $skills = $pdo->query('SELECT name, name_en, category, percentage FROM skills ORDER BY category ASC, percentage DESC')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($skills)) {
            $out[] = '## Skills';
            $grouped = [];
            foreach ($skills as $s) {
                $grouped[(string)$s['category']][] = $s;
            }
            foreach ($grouped as $cat => $items) {
                $line = array_map(static fn(array $s): string => trim((string)$s['name']) . ' (' . (int)$s['percentage'] . '%)', $items);
                $out[] = '- **' . $cat . ':** ' . implode(', ', $line);
            }
            $out[] = '';
        }
    } catch (Throwable $e) {
        error_log('llms-full generator skills error: ' . $e->getMessage());
    }

    try {
        $timeline = $pdo->query('SELECT type, title, title_en, institution, institution_en, date_range, description, description_en FROM timeline ORDER BY type ASC, display_order ASC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($timeline)) {
            $out[] = '## Experience & Education';
            foreach ($timeline as $t) {
                $kind = ($t['type'] ?? '') === 'edu' ? 'Education' : 'Experience';
                $t_title = trim((string)(($t['title_en'] ?? '') !== '' ? $t['title_en'] : $t['title']));
                $t_inst = trim((string)(($t['institution_en'] ?? '') !== '' ? $t['institution_en'] : $t['institution']));
                $out[] = '### [' . $kind . '] ' . $t_title . ' - ' . $t_inst;
                if (!empty($t['date_range'])) {
                    $out[] = 'Period: ' . translate_date_range((string)$t['date_range'], 'en');
                }
                $t_desc = trim(strip_tags((string)(($t['description_en'] ?? '') !== '' ? $t['description_en'] : ($t['description'] ?? ''))));
                if ($t_desc !== '') {
                    $out[] = $t_desc;
                }
                $out[] = '';
            }
        }
    } catch (Throwable $e) {
        error_log('llms-full generator timeline error: ' . $e->getMessage());
    }

    try {
        $projects = $pdo->query('SELECT title, title_en, slug, category, description, description_en, content, content_en, project_link, has_privacy_policy, demo_slug, demo_type FROM portfolio ORDER BY date_added DESC')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($projects)) {
            $out[] = '## Projects';
            foreach ($projects as $p) {
                $out[] = '### ' . trim((string)$p['title']);
                $out[] = '- URL: ' . $site_url . '/proje/' . rawurlencode((string)$p['slug']);
                if (!empty($p['demo_slug']) && ($p['demo_type'] ?? 'none') !== 'none') {
                    $out[] = '- Live Demo: ' . $site_url . '/demo/' . rawurlencode((string)$p['demo_slug']);
                }
                if (!empty($p['category'])) {
                    $out[] = '- Category: ' . trim((string)$p['category']);
                }
                if (!empty($p['project_link'])) {
                    $out[] = '- External Link: ' . trim((string)$p['project_link']);
                }
                if ((int)($p['has_privacy_policy'] ?? 0) === 1) {
                    $out[] = '- Privacy Policy: ' . $site_url . '/privacy/' . rawurlencode((string)$p['slug']);
                }
                if (!empty($p['description'])) {
                    $out[] = '- Summary (TR): ' . preg_replace('/\s+/', ' ', trim(strip_tags((string)$p['description'])));
                }
                if (!empty($p['description_en'])) {
                    $out[] = '- Summary (EN): ' . preg_replace('/\s+/', ' ', trim(strip_tags((string)$p['description_en'])));
                }
                $details = trim(strip_tags((string)($p['content_en'] ?: $p['content'] ?: '')));
                if ($details !== '') {
                    $out[] = '';
                    $out[] = mb_strimwidth($details, 0, 1200, '...');
                }
                $out[] = '';
            }
        }
    } catch (Throwable $e) {
        error_log('llms-full generator portfolio error: ' . $e->getMessage());
    }

    try {
        $certs = $pdo->query('SELECT title, title_en, issuer, date_issued, link FROM certificates ORDER BY date_issued DESC')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($certs)) {
            $out[] = '## Certificates';
            foreach ($certs as $c) {
                $line = '- ' . trim((string)(($c['title_en'] ?? '') !== '' ? $c['title_en'] : $c['title'])) . ' - ' . trim((string)$c['issuer']);
                if (!empty($c['date_issued'])) {
                    $line .= ' (' . translate_date_range((string)$c['date_issued'], 'en') . ')';
                }
                if (!empty($c['link'])) {
                    $line .= ' [' . trim((string)$c['link']) . ']';
                }
                $out[] = $line;
            }
            $out[] = '';
        }
    } catch (Throwable $e) {
        error_log('llms-full generator certificates error: ' . $e->getMessage());
    }

    try {
        $posts = $pdo->query('SELECT title, title_en, slug, content, content_en, date_added FROM blog ORDER BY date_added DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($posts)) {
            $out[] = '## Blog Articles';
            foreach ($posts as $post) {
                $out[] = '### ' . trim((string)($post['title_en'] ?: $post['title']));
                $out[] = '- URL: ' . $site_url . '/blog/' . rawurlencode((string)$post['slug']);
                $out[] = '- Date: ' . date('Y-m-d', strtotime((string)$post['date_added']));
                $body = trim(strip_tags((string)($post['content_en'] ?: $post['content'])));
                if ($body !== '') {
                    $out[] = '';
                    $out[] = mb_strimwidth($body, 0, 1200, '...');
                }
                $out[] = '';
            }
        }
    } catch (Throwable $e) {
        error_log('llms-full generator blog error: ' . $e->getMessage());
    }

    return implode("\n", $out);
}

/**
 * Atomically regenerate static llms.txt and llms-full.txt files in the site root.
 * Keeps static copies synced for servers without mod_rewrite.
 */
function sync_llms_files(PDO $pdo, ?string $site_url = null): bool {
    try {
        $resolved_url = $site_url ?? (PHP_SAPI === 'cli' ? 'https://muhammeteminbalcioglu.com' : get_site_url());
        $root = dirname(__DIR__);

        $targets = [
            $root . '/llms.txt' => build_llms_txt($pdo, $resolved_url),
            $root . '/llms-full.txt' => build_llms_full_txt($pdo, $resolved_url),
        ];

        $all_ok = true;
        foreach ($targets as $path => $content) {
            $tmp = $path . '.tmp.' . getmypid();
            if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
                $all_ok = false;
                continue;
            }
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                if (@file_put_contents($path, $content, LOCK_EX) === false) {
                    $all_ok = false;
                }
            }
        }
        return $all_ok;
    } catch (Throwable $e) {
        error_log('sync_llms_files error: ' . $e->getMessage());
        return false;
    }
}
