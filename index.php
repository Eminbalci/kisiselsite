<?php
declare(strict_types=1);

require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/demo_manager.php';

// Fetch settings
$settings = get_settings($pdo);
$demo_manager = new DemoManager(__DIR__);

// Initialize language and log view
$lang = get_lang();
log_page_view($pdo);

// Fetch skills
$skills = $pdo->query("SELECT * FROM skills ORDER BY name ASC")->fetchAll();

$skills_by_category = [];
foreach ($skills as $skill) {
    $skills_by_category[$skill['category']][] = $skill;
}

$categories_db = $pdo->query("SELECT name, name_en FROM skill_categories")->fetchAll();
$cat_en_map = [];
foreach ($categories_db as $c) {
    $cat_en_map[$c['name']] = $c['name_en'];
}

// Fetch portfolio items
$portfolio_items = $pdo->query("SELECT * FROM portfolio ORDER BY date_added DESC")->fetchAll();

$project_categories = [];
foreach ($portfolio_items as $item) {
    if (!empty($item['category'])) {
        $cat = trim((string)$item['category']);
        if ($cat !== '' && !in_array($cat, $project_categories, true)) {
            $project_categories[] = $cat;
        }
    }
}

// Extract GitHub username
$github_username = '';
if (!empty($settings['github_link'])) {
    $parsed_url = parse_url((string)$settings['github_link']);
    if (isset($parsed_url['host']) && strpos($parsed_url['host'], 'github.com') !== false) {
        $path = isset($parsed_url['path']) ? trim($parsed_url['path'], '/') : '';
        $path_parts = explode('/', $path);
        if (!empty($path_parts[0])) {
            $github_username = $path_parts[0];
        }
    }
}

// Fetch timeline
$timeline_items = $pdo->query("SELECT * FROM timeline ORDER BY type, display_order ASC, id DESC")->fetchAll();
$timeline_edu = [];
$timeline_exp = [];
foreach ($timeline_items as $item) {
    if ($item['type'] === 'edu') {
        $timeline_edu[] = $item;
    } else {
        $timeline_exp[] = $item;
    }
}

// Fetch certificates
$certificates = $pdo->query("SELECT * FROM certificates ORDER BY date_issued DESC")->fetchAll();

// Fetch blog posts
$blog_posts = $pdo->query("SELECT * FROM blog ORDER BY date_added DESC LIMIT 3")->fetchAll();

// Site URL, theme colors, monogram, anti-bot form timing token
$site_url = get_site_url();
$dark_primary = sanitize_hex_color($settings['theme_color'] ?? '#E07A4F', '#E07A4F');
$dark_secondary = sanitize_hex_color($settings['theme_secondary_color'] ?? '#EE8C62', '#EE8C62');
$light_primary = sanitize_hex_color($settings['theme_color_light'] ?? '#C2572B', '#C2572B');
$light_secondary = sanitize_hex_color($settings['theme_secondary_color_light'] ?? '#A34520', '#A34520');
$admin_name = (string)($settings['admin_name'] ?? 'Portfolio');
$logo_text = (string)($settings['logo_text'] ?? '');
$name_parts = preg_split('/\s+/', trim($admin_name)) ?: [];
$monogram = '';
if (!empty($name_parts[0])) {
    $monogram .= mb_strtoupper(mb_substr($name_parts[0], 0, 1));
}
if (count($name_parts) > 1) {
    $monogram .= mb_strtoupper(mb_substr($name_parts[count($name_parts) - 1], 0, 1));
}
if ($monogram === '') {
    $monogram = 'P';
}
$form_time = generate_form_time_token();
$meta_desc = mb_strimwidth(strip_tags(get_setting_lang($settings, 'about_text')), 0, 160, '...');

$same_as = [];
foreach (['github_link', 'linkedin_link', 'instagram_link'] as $sk) {
    $u = sanitize_url($settings[$sk] ?? '');
    if ($u !== '') {
        $same_as[] = $u;
    }
}
$json_ld = [
    '@context' => 'https://schema.org',
    '@type' => 'Person',
    'name' => $admin_name,
    'jobTitle' => get_setting_lang($settings, 'admin_title'),
    'description' => $meta_desc,
    'url' => $site_url . '/',
];
if (!empty($settings['email'])) {
    $json_ld['email'] = 'mailto:' . $settings['email'];
}
if (!empty($settings['profile_image'])) {
    $json_ld['image'] = $site_url . '/uploads/' . $settings['profile_image'];
}
if (!empty($same_as)) {
    $json_ld['sameAs'] = $same_as;
}
?>
<!DOCTYPE html>
<html lang="<?php echo escape($lang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo escape(get_setting_lang($settings, 'site_title')); ?></title>
    <meta name="description" content="<?php echo escape($meta_desc); ?>">
    <meta name="keywords" content="<?php echo escape($admin_name); ?>, mekatronik, bilgisayar mühendisliği, portfolio, portfolyo, projeler, python, c#, java, web geliştirme">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?php echo escape($site_url); ?>/">
    <link rel="manifest" href="<?php echo escape($site_url); ?>/manifest.webmanifest">
    <link rel="alternate" type="text/plain" title="llms.txt" href="<?php echo escape($site_url); ?>/llms.txt">
    <meta name="theme-color" content="<?php echo escape($dark_primary); ?>">

    <?php if (!empty($settings['site_favicon']) && file_exists('uploads/' . $settings['site_favicon'])): ?>
        <?php
        $fav_path = 'uploads/' . $settings['site_favicon'];
        $fav_ver = (int)@filemtime($fav_path);
        $fav_ext = strtolower((string)pathinfo($settings['site_favicon'], PATHINFO_EXTENSION));
        $fav_type = $fav_ext === 'ico' ? 'image/x-icon' : 'image/' . ($fav_ext === 'jpg' ? 'jpeg' : $fav_ext);
        $fav_url = $site_url . '/uploads/' . $settings['site_favicon'] . '?v=' . $fav_ver;
        ?>
        <link rel="icon" type="<?php echo escape($fav_type); ?>" href="<?php echo escape($fav_url); ?>">
        <link rel="shortcut icon" type="<?php echo escape($fav_type); ?>" href="<?php echo escape($fav_url); ?>">
        <?php if ($fav_ext !== 'ico'): ?>
            <link rel="apple-touch-icon" href="<?php echo escape($fav_url); ?>">
        <?php endif; ?>
    <?php elseif (file_exists('favicon.ico')): ?>
        <link rel="icon" type="image/x-icon" href="<?php echo escape($site_url); ?>/favicon.ico?v=<?php echo (int)@filemtime('favicon.ico'); ?>">
    <?php endif; ?>

    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo escape($site_url); ?>/">
    <meta property="og:title" content="<?php echo escape(get_setting_lang($settings, 'site_title')); ?>">
    <meta property="og:description" content="<?php echo escape($meta_desc); ?>">
    <?php if (!empty($settings['profile_image'])): ?>
        <meta property="og:image" content="<?php echo escape($site_url); ?>/uploads/<?php echo escape($settings['profile_image']); ?>">
    <?php endif; ?>

    <!-- Twitter -->
    <meta property="twitter:card" content="summary_large_image">
    <meta property="twitter:url" content="<?php echo escape($site_url); ?>/">
    <meta property="twitter:title" content="<?php echo escape(get_setting_lang($settings, 'site_title')); ?>">
    <meta property="twitter:description" content="<?php echo escape($meta_desc); ?>">
    <?php if (!empty($settings['profile_image'])): ?>
        <meta property="twitter:image" content="<?php echo escape($site_url); ?>/uploads/<?php echo escape($settings['profile_image']); ?>">
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="<?php echo escape($site_url); ?>/style.css?v=<?php echo (int)@filemtime(__DIR__ . '/style.css'); ?>">

    <style>
    :root {
        --primary: <?php echo escape($dark_primary); ?>;
        --primary-glow: <?php echo hex2rgba($dark_primary, 0.24); ?>;
        --secondary: <?php echo escape($dark_secondary); ?>;
        --secondary-glow: <?php echo hex2rgba($dark_secondary, 0.18); ?>;
    }
    html.light-theme, body.light-theme {
        --primary: <?php echo escape($light_primary); ?>;
        --primary-glow: <?php echo hex2rgba($light_primary, 0.16); ?>;
        --secondary: <?php echo escape($light_secondary); ?>;
        --secondary-glow: <?php echo hex2rgba($light_secondary, 0.14); ?>;
    }
    </style>

    <script type="application/ld+json"><?php echo json_encode($json_ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?></script>
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.add('light-theme');
        }
    </script>
</head>
<body>
    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.body.classList.add('light-theme');
        }
    </script>

    <div class="bg-gradients" aria-hidden="true"></div>

    <!-- Navigation -->
    <nav class="navbar" id="main-nav">
        <div class="nav-container">
            <a href="#" class="logo">
                <span class="logo-mark"><?php echo escape($monogram); ?></span>
                <?php if ($logo_text !== ''): ?>
                    <span><?php echo escape($logo_text); ?></span>
                <?php endif; ?>
            </a>

            <div class="nav-actions">
                <ul class="nav-links">
                    <li><a href="#hakkimda"><?php echo __('Hakkımda', 'About'); ?></a></li>
                    <li><a href="#yetenekler"><?php echo __('Yetenekler', 'Skills'); ?></a></li>
                    <li><a href="#portfoy"><?php echo __('Projeler', 'Projects'); ?></a></li>
                    <?php if (count($blog_posts) > 0): ?>
                        <li><a href="#blog"><?php echo __('Blog', 'Blog'); ?></a></li>
                    <?php endif; ?>
                    <li><a href="#iletisim"><?php echo __('İletişim', 'Contact'); ?></a></li>
                </ul>

                <div class="nav-controls">
                    <div class="lang-switcher">
                        <a href="?lang=tr" class="<?php echo $lang === 'tr' ? 'active' : ''; ?>">TR</a>
                        <a href="?lang=en" class="<?php echo $lang === 'en' ? 'active' : ''; ?>">EN</a>
                    </div>
                    <button id="theme-toggle" class="theme-toggle-btn" aria-label="Tema Değiştir">
                        <span class="theme-toggle-icon"></span>
                    </button>
                    <button id="mobile-menu-btn" class="mobile-menu-btn" aria-label="Menü" aria-expanded="false">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="20" y2="17"/></svg>
                    </button>
                </div>
            </div>
        </div>
        <div class="mobile-nav-drawer" id="mobile-nav-drawer">
            <a href="#hakkimda"><?php echo __('Hakkımda', 'About'); ?></a>
            <a href="#yetenekler"><?php echo __('Yetenekler', 'Skills'); ?></a>
            <a href="#portfoy"><?php echo __('Projeler', 'Projects'); ?></a>
            <?php if (count($blog_posts) > 0): ?>
                <a href="#blog"><?php echo __('Blog', 'Blog'); ?></a>
            <?php endif; ?>
            <a href="#iletisim"><?php echo __('İletişim', 'Contact'); ?></a>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero" id="hakkimda">
        <div class="hero-content">
            <?php
            $badge_enabled = ($settings['status_badge_enabled'] ?? '1') !== '0';
            $badge_tr = array_key_exists('status_badge_text', $settings)
                ? trim((string)$settings['status_badge_text'])
                : 'İş birliklerine ve yeni projelere açık';
            $badge_en = array_key_exists('status_badge_text_en', $settings)
                ? trim((string)$settings['status_badge_text_en'])
                : 'Open to collaborations & new projects';
            $badge_text = $lang === 'en' ? ($badge_en !== '' ? $badge_en : $badge_tr) : $badge_tr;
            $badge_color_map = [
                'green' => 'var(--success)',
                'amber' => 'var(--warning)',
                'red'   => 'var(--danger)',
                'muted' => 'var(--text-muted)',
            ];
            $badge_dot_color = $badge_color_map[$settings['status_badge_color'] ?? 'green'] ?? 'var(--success)';
            ?>
            <?php if ($badge_enabled && $badge_text !== ''): ?>
            <div class="hero-badge">
                <span class="status-dot" style="background: <?php echo escape($badge_dot_color); ?>;" aria-hidden="true"></span>
                <span><?php echo escape($badge_text); ?></span>
            </div>
            <?php endif; ?>
            <h1 class="hero-title"><span><?php echo escape($admin_name); ?></span></h1>
            <h2 class="hero-role"><?php echo escape(get_setting_lang($settings, 'admin_title')); ?></h2>
            <p class="hero-desc"><?php echo nl2br(escape(get_setting_lang($settings, 'about_text'))); ?></p>

            <div class="hero-buttons">
                <a href="#iletisim" class="btn btn-primary">
                    <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                    <span><?php echo __('İletişime Geç', 'Get In Touch'); ?></span>
                </a>
                <a href="#portfoy" class="btn btn-outline">
                    <span><?php echo __('Projelerimi Gör', 'View Projects'); ?></span>
                    <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                </a>
                <a href="cv.php?lang=<?php echo escape($lang); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline">
                    <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                    <span>CV</span>
                </a>
            </div>

            <div class="hero-stats">
                <div>
                    <div class="hero-stat-value"><?php echo count($portfolio_items); ?></div>
                    <div class="hero-stat-label"><?php echo __('Proje', 'Projects'); ?></div>
                </div>
                <div>
                    <div class="hero-stat-value"><?php echo count($skills); ?></div>
                    <div class="hero-stat-label"><?php echo __('Yetenek', 'Skills'); ?></div>
                </div>
                <div>
                    <div class="hero-stat-value"><?php echo count($certificates); ?></div>
                    <div class="hero-stat-label"><?php echo __('Sertifika', 'Certificates'); ?></div>
                </div>
            </div>
        </div>

        <div class="hero-visual">
            <div class="hero-portrait-frame">
                <div class="hero-portrait-inner">
                    <?php if (!empty($settings['profile_image']) && file_exists('uploads/' . $settings['profile_image'])): ?>
                        <img src="uploads/<?php echo escape($settings['profile_image']); ?>" alt="<?php echo escape($admin_name); ?>" class="hero-image">
                    <?php else: ?>
                        <div class="portfolio-placeholder-img" style="font-size: 4rem;"><?php echo escape($monogram); ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="hero-social-row">
                <?php if (($gh = sanitize_url($settings['github_link'] ?? '')) !== ''): ?>
                    <a href="<?php echo escape($gh); ?>" target="_blank" rel="noopener noreferrer" class="social-icon" title="GitHub" aria-label="GitHub">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.477 2 2 6.477 2 12c0 4.42 2.867 8.167 6.839 9.49.5.092.682-.217.682-.482 0-.237-.008-.866-.013-1.7-2.782.603-3.369-1.34-3.369-1.34-.454-1.156-1.11-1.464-1.11-1.464-.908-.62.069-.608.069-.608 1.003.07 1.531 1.03 1.531 1.03.892 1.529 2.341 1.087 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.11-4.555-4.943 0-1.091.39-1.984 1.029-2.683-.103-.253-.446-1.27.098-2.647 0 0 .84-.269 2.75 1.025A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.294 2.747-1.025 2.747-1.025.546 1.377.203 2.394.1 2.647.64.699 1.028 1.592 1.028 2.683 0 3.842-2.339 4.687-4.566 4.935.359.309.678.919.678 1.852 0 1.336-.012 2.415-.012 2.743 0 .267.18.579.688.481C19.137 20.164 22 16.418 22 12c0-5.523-4.477-10-10-10z"/></svg>
                    </a>
                <?php endif; ?>
                <?php if (($li = sanitize_url($settings['linkedin_link'] ?? '')) !== ''): ?>
                    <a href="<?php echo escape($li); ?>" target="_blank" rel="noopener noreferrer" class="social-icon" title="LinkedIn" aria-label="LinkedIn">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="currentColor"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.779-1.75-1.75s.784-1.75 1.75-1.75 1.75.779 1.75 1.75-.784 1.75-1.75 1.75zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                    </a>
                <?php endif; ?>
                <?php if (($ig = sanitize_url($settings['instagram_link'] ?? '')) !== ''): ?>
                    <a href="<?php echo escape($ig); ?>" target="_blank" rel="noopener noreferrer" class="social-icon" title="Instagram" aria-label="Instagram">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.051.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Portfolio Section -->
    <section id="portfoy">
        <div class="section-header">
            <div class="section-kicker"><?php echo __('Seçilmiş Çalışmalar', 'Selected Work'); ?></div>
            <h2 class="section-title"><?php echo __('Son', 'Latest'); ?> <span><?php echo __('Projelerim', 'Projects'); ?></span></h2>
        </div>

        <?php if (count($portfolio_items) === 0): ?>
            <p class="empty-text"><?php echo __('Henüz portföy projesi eklenmemiş.', 'No portfolio projects added yet.'); ?></p>
        <?php else: ?>
            <?php if (count($project_categories) > 0): ?>
                <div class="filter-tabs">
                    <button class="filter-tab active" data-filter="all"><?php echo __('Tümü', 'All'); ?></button>
                    <?php foreach ($project_categories as $cat): ?>
                        <button class="filter-tab" data-filter="<?php echo escape(slugify($cat)); ?>"><?php echo escape(translate_category_label($cat, $lang)); ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="portfolio-grid">
                <?php foreach ($portfolio_items as $item): ?>
                    <?php
                    $proj_title = ($lang === 'en' && !empty($item['title_en'])) ? $item['title_en'] : $item['title'];
                    $proj_desc = ($lang === 'en' && !empty($item['description_en'])) ? $item['description_en'] : $item['description'];
                    $proj_link = sanitize_url($item['project_link'] ?? '');
                    ?>
                    <article class="portfolio-card" data-category="<?php echo !empty($item['category']) ? escape(slugify((string)$item['category'])) : ''; ?>">
                        <div class="portfolio-img-wrapper">
                            <?php if (!empty($item['image_path']) && file_exists('uploads/' . $item['image_path'])): ?>
                                <img src="uploads/<?php echo escape($item['image_path']); ?>" alt="<?php echo escape($proj_title); ?>" class="portfolio-img" loading="lazy">
                            <?php else: ?>
                                <div class="portfolio-placeholder-img">
                                    <span><?php echo escape(mb_strtoupper(mb_substr((string)$proj_title, 0, 1))); ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($item['category'])): ?>
                                <span class="portfolio-category-badge"><?php echo escape(translate_category_label((string)$item['category'], $lang)); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="portfolio-info-body">
                            <h3 class="portfolio-card-title"><?php echo escape($proj_title); ?></h3>
                            <p class="portfolio-card-desc"><?php echo escape(strip_tags((string)$proj_desc)); ?></p>
                            <div class="portfolio-card-footer">
                                <a href="proje/<?php echo escape(urlencode((string)$item['slug'])); ?>" class="portfolio-card-link">
                                    <span><?php echo __('Detayları Gör', 'View Details'); ?></span>
                                    <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                                </a>
                                <div style="display:inline-flex;align-items:center;gap:10px;">
                                    <?php if ($demo_manager->hasActiveDemo($item)): ?>
                                        <a href="demo/<?php echo escape(rawurlencode((string)$item['demo_slug'])); ?>" target="_blank" rel="noopener noreferrer" class="portfolio-card-link" style="font-size:0.8rem;">
                                            <span>Demo</span>
                                            <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($proj_link !== ''): ?>
                                        <a href="<?php echo escape($proj_link); ?>" target="_blank" rel="noopener noreferrer" class="portfolio-card-link portfolio-ext-link">
                                            <span>GitHub</span>
                                            <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Skills Section -->
    <section id="yetenekler">
        <div class="section-header">
            <div class="section-kicker"><?php echo __('Teknik Yığın', 'Tech Stack'); ?></div>
            <h2 class="section-title"><?php echo __('Yetenekler', 'Skills'); ?> <span><?php echo __('& Teknolojiler', '& Technologies'); ?></span></h2>
        </div>

        <?php if (count($skills_by_category) === 0): ?>
            <p class="empty-text"><?php echo __('Henüz yetenek eklenmemiş.', 'No skills added yet.'); ?></p>
        <?php else: ?>
            <div class="skills-grid">
                <?php foreach ($skills_by_category as $category => $cat_skills): ?>
                    <div class="skills-card">
                        <h3>
                            <span><?php echo escape(($lang === 'en' && !empty($cat_en_map[$category])) ? $cat_en_map[$category] : translate_category_label((string)$category, $lang)); ?></span>
                            <span class="skill-count"><?php echo count($cat_skills); ?></span>
                        </h3>
                        <?php foreach ($cat_skills as $s): ?>
                            <div class="skill-item">
                                <div class="skill-info">
                                    <span class="skill-name"><?php echo escape(($lang === 'en' && !empty($s['name_en'])) ? $s['name_en'] : $s['name']); ?></span>
                                    <span class="skill-percentage"><?php echo (int)$s['percentage']; ?>%</span>
                                </div>
                                <div class="skill-bar">
                                    <div class="skill-fill" data-percent="<?php echo (int)$s['percentage']; ?>"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Timeline Section -->
    <?php if (count($timeline_edu) > 0 || count($timeline_exp) > 0): ?>
    <section id="zaman-cizelgesi">
        <div class="section-header">
            <div class="section-kicker"><?php echo __('Geçmiş', 'Background'); ?></div>
            <h2 class="section-title"><?php echo __('Deneyim', 'Experience'); ?> <span><?php echo __('& Eğitim', '& Education'); ?></span></h2>
        </div>

        <div class="grid grid-2">
            <?php if (count($timeline_exp) > 0): ?>
            <div>
                <h3 class="timeline-group-title">
                    <span class="timeline-icon-box">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="7" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    </span>
                    <span><?php echo __('İş Deneyimi', 'Work Experience'); ?></span>
                </h3>
                <div class="timeline-container">
                    <?php foreach ($timeline_exp as $item): ?>
                        <?php
                        $translated_date = translate_date_range((string)$item['date_range'], $lang);
                        ?>
                        <div class="timeline-entry">
                            <span class="timeline-date"><?php echo escape($translated_date); ?></span>
                            <h4><?php echo escape(($lang === 'en' && !empty($item['title_en'])) ? $item['title_en'] : $item['title']); ?></h4>
                            <div class="timeline-institution"><?php echo escape(($lang === 'en' && !empty($item['institution_en'])) ? $item['institution_en'] : $item['institution']); ?></div>
                            <?php $td = ($lang === 'en' && !empty($item['description_en'])) ? $item['description_en'] : $item['description']; ?>
                            <?php if (!empty($td)): ?>
                                <p class="timeline-desc"><?php echo escape($td); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (count($timeline_edu) > 0): ?>
            <div>
                <h3 class="timeline-group-title">
                    <span class="timeline-icon-box">
                        <svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                    </span>
                    <span><?php echo __('Eğitim', 'Education'); ?></span>
                </h3>
                <div class="timeline-container">
                    <?php foreach ($timeline_edu as $item): ?>
                        <?php
                        $translated_date = translate_date_range((string)$item['date_range'], $lang);
                        ?>
                        <div class="timeline-entry edu">
                            <span class="timeline-date"><?php echo escape($translated_date); ?></span>
                            <h4><?php echo escape(($lang === 'en' && !empty($item['title_en'])) ? $item['title_en'] : $item['title']); ?></h4>
                            <div class="timeline-institution"><?php echo escape(($lang === 'en' && !empty($item['institution_en'])) ? $item['institution_en'] : $item['institution']); ?></div>
                            <?php $td = ($lang === 'en' && !empty($item['description_en'])) ? $item['description_en'] : $item['description']; ?>
                            <?php if (!empty($td)): ?>
                                <p class="timeline-desc"><?php echo escape($td); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- GitHub Contributions -->
    <?php if ($github_username !== '' && ($gh_url = sanitize_url($settings['github_link'] ?? '')) !== ''): ?>
    <section id="github-katkilari">
        <div class="section-header">
            <div class="section-kicker"><?php echo __('Açık Kaynak', 'Open Source'); ?></div>
            <h2 class="section-title">GitHub <span><?php echo __('Katkılarım', 'Contributions'); ?></span></h2>
        </div>
        <div class="github-card">
            <p class="github-intro"><?php echo __('Açık kaynak dünyasındaki güncel kodlama hareketliliğim:', 'My recent open source coding activity:'); ?></p>
            <div class="github-chart-container">
                <img src="https://ghchart.rshah.org/<?php echo escape(ltrim($dark_primary, '#')); ?>/<?php echo escape($github_username); ?>" alt="<?php echo escape($github_username); ?> GitHub Contributions" class="github-chart" loading="lazy">
            </div>
            <a href="<?php echo escape($gh_url); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                <span><?php echo __('GitHub Profilimi Ziyaret Et', 'Visit GitHub Profile'); ?></span>
                <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
            </a>
        </div>
    </section>
    <?php endif; ?>

    <!-- Certificates -->
    <?php if (count($certificates) > 0): ?>
    <section id="sertifikalar">
        <div class="section-header">
            <div class="section-kicker"><?php echo __('Doğrulamalar', 'Credentials'); ?></div>
            <h2 class="section-title"><?php echo __('Sertifikalar', 'Certificates'); ?> <span><?php echo __('& Başarılar', '& Achievements'); ?></span></h2>
        </div>
        <div class="grid grid-3">
            <?php foreach ($certificates as $cert): ?>
                <?php $cert_link = sanitize_url($cert['link'] ?? ''); ?>
                <div class="cert-card">
                    <?php if (!empty($cert['image_path']) && file_exists('uploads/' . $cert['image_path'])): ?>
                        <img src="uploads/<?php echo escape($cert['image_path']); ?>" alt="<?php echo escape($cert['title']); ?>" class="cert-thumb" loading="lazy">
                    <?php else: ?>
                        <div class="cert-icon-fallback">
                            <svg class="icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
                        </div>
                    <?php endif; ?>
                    <div style="min-width: 0;">
                        <h4 style="font-size: 0.98rem; margin-bottom: 4px; color: var(--text-primary);"><?php echo escape(($lang === 'en' && !empty($cert['title_en'])) ? $cert['title_en'] : $cert['title']); ?></h4>
                        <div style="font-size: 0.84rem; color: var(--primary); font-weight: 500;"><?php echo escape($cert['issuer']); ?></div>
                        <div style="font-family: var(--font-mono); font-size: 0.76rem; color: var(--text-muted); margin-top: 2px;"><?php echo escape(translate_date_range((string)$cert['date_issued'], $lang)); ?></div>
                        <?php if ($cert_link !== ''): ?>
                            <a href="<?php echo escape($cert_link); ?>" target="_blank" rel="noopener noreferrer" class="portfolio-card-link" style="margin-top: 8px; font-size: 0.8rem;">
                                <span><?php echo __('Doğrula', 'Verify'); ?></span>
                                <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Blog -->
    <?php if (count($blog_posts) > 0): ?>
    <section id="blog">
        <div class="section-header">
            <div class="section-kicker"><?php echo __('Notlar & Yazılar', 'Articles'); ?></div>
            <h2 class="section-title"><?php echo __('Son', 'Latest'); ?> <span><?php echo __('Yazılar', 'Posts'); ?></span></h2>
        </div>
        <div class="grid grid-3">
            <?php foreach ($blog_posts as $post): ?>
                <article class="blog-card">
                    <?php if (!empty($post['image_path']) && file_exists('uploads/' . $post['image_path'])): ?>
                        <img src="uploads/<?php echo escape($post['image_path']); ?>" alt="<?php echo escape($post['title']); ?>" class="blog-card-cover" loading="lazy">
                    <?php else: ?>
                        <div class="blog-card-cover-placeholder">
                            <svg style="width:32px;height:32px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                        </div>
                    <?php endif; ?>
                    <div class="blog-card-body">
                        <div class="blog-card-date"><?php echo date('d.m.Y', strtotime((string)$post['date_added'])); ?></div>
                        <h3 class="blog-card-title">
                            <a href="blog/<?php echo escape(urlencode((string)$post['slug'])); ?>"><?php echo escape(($lang === 'en' && !empty($post['title_en'])) ? $post['title_en'] : $post['title']); ?></a>
                        </h3>
                        <p class="blog-card-excerpt">
                            <?php echo escape(mb_strimwidth(strip_tags(($lang === 'en' && !empty($post['content_en'])) ? $post['content_en'] : $post['content']), 0, 140, '...')); ?>
                        </p>
                        <a href="blog/<?php echo escape(urlencode((string)$post['slug'])); ?>" class="portfolio-card-link">
                            <span><?php echo __('Devamını Oku', 'Read More'); ?></span>
                            <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Contact Section -->
    <section id="iletisim">
        <div class="section-header">
            <div class="section-kicker"><?php echo __('Bağlantı Kur', 'Connect'); ?></div>
            <h2 class="section-title"><?php echo __('İletişime', 'Get In'); ?> <span><?php echo __('Geç', 'Touch'); ?></span></h2>
        </div>

        <div class="contact-shell">
            <div class="contact-info-col">
                <h3><?php echo __('Birlikte bir şeyler inşa edelim', 'Let us build something together'); ?></h3>
                <p class="contact-text"><?php echo __('Yeni projeler, iş birlikleri veya teknik sohbetler için formu doldurabilir ya da doğrudan e-posta gönderebilirsiniz.', 'Reach out using the form or direct email for new projects, collaborations, or technical discussions.'); ?></p>

                <?php if (!empty($settings['email'])): ?>
                    <div class="contact-email-box">
                        <a href="mailto:<?php echo escape($settings['email']); ?>" class="contact-email"><?php echo escape($settings['email']); ?></a>
                        <button type="button" id="copy-email-btn" class="copy-btn" data-email="<?php echo escape($settings['email']); ?>" title="<?php echo __('Kopyala', 'Copy'); ?>" aria-label="<?php echo __('E-postayı kopyala', 'Copy email'); ?>">
                            <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                        </button>
                    </div>
                <?php endif; ?>

                <div class="social-links">
                    <?php if (($gh = sanitize_url($settings['github_link'] ?? '')) !== ''): ?>
                        <a href="<?php echo escape($gh); ?>" target="_blank" rel="noopener noreferrer" class="social-icon" aria-label="GitHub">
                            <svg class="icon-svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.477 2 2 6.477 2 12c0 4.42 2.867 8.167 6.839 9.49.5.092.682-.217.682-.482 0-.237-.008-.866-.013-1.7-2.782.603-3.369-1.34-3.369-1.34-.454-1.156-1.11-1.464-1.11-1.464-.908-.62.069-.608.069-.608 1.003.07 1.531 1.03 1.531 1.03.892 1.529 2.341 1.087 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.11-4.555-4.943 0-1.091.39-1.984 1.029-2.683-.103-.253-.446-1.27.098-2.647 0 0 .84-.269 2.75 1.025A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.294 2.747-1.025 2.747-1.025.546 1.377.203 2.394.1 2.647.64.699 1.028 1.592 1.028 2.683 0 3.842-2.339 4.687-4.566 4.935.359.309.678.919.678 1.852 0 1.336-.012 2.415-.012 2.743 0 .267.18.579.688.481C19.137 20.164 22 16.418 22 12c0-5.523-4.477-10-10-10z"/></svg>
                        </a>
                    <?php endif; ?>
                    <?php if (($li = sanitize_url($settings['linkedin_link'] ?? '')) !== ''): ?>
                        <a href="<?php echo escape($li); ?>" target="_blank" rel="noopener noreferrer" class="social-icon" aria-label="LinkedIn">
                            <svg class="icon-svg" viewBox="0 0 24 24" fill="currentColor"><path d="M19 0h-14c-2.761 0-5 2.239-5 5v14c0 2.761 2.239 5 5 5h14c2.762 0 5-2.239 5-5v-14c0-2.761-2.238-5-5-5zm-11 19h-3v-11h3v11zm-1.5-12.268c-.966 0-1.75-.779-1.75-1.75s.784-1.75 1.75-1.75 1.75.779 1.75 1.75-.784 1.75-1.75 1.75zm13.5 12.268h-3v-5.604c0-3.368-4-3.113-4 0v5.604h-3v-11h3v1.765c1.396-2.586 7-2.777 7 2.476v6.759z"/></svg>
                        </a>
                    <?php endif; ?>
                    <?php if (($ig = sanitize_url($settings['instagram_link'] ?? '')) !== ''): ?>
                        <a href="<?php echo escape($ig); ?>" target="_blank" rel="noopener noreferrer" class="social-icon" aria-label="Instagram">
                            <svg class="icon-svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.051.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z"/></svg>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <form id="contact-form" class="contact-form">
                <input type="hidden" name="csrf_token" value="<?php echo escape(generate_csrf_token()); ?>">
                <input type="hidden" name="form_ts" value="<?php echo escape($form_time['ts']); ?>">
                <input type="hidden" name="form_sig" value="<?php echo escape($form_time['sig']); ?>">
                <div style="display:none;" aria-hidden="true">
                    <input type="text" name="website_url" tabindex="-1" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="contact-name"><?php echo __('Adınız Soyadınız', 'Your Name'); ?></label>
                    <input type="text" id="contact-name" name="name" placeholder="<?php echo __('Örn: Ahmet Yılmaz', 'e.g. Alex Morgan'); ?>" required maxlength="100">
                </div>
                <div class="form-group">
                    <label for="contact-email"><?php echo __('E-posta Adresiniz', 'Your Email'); ?></label>
                    <input type="email" id="contact-email" name="email" placeholder="ornek@domain.com" required maxlength="150">
                </div>
                <div class="form-group">
                    <label for="contact-message"><?php echo __('Mesajınız', 'Your Message'); ?></label>
                    <textarea id="contact-message" name="message" rows="4" placeholder="<?php echo __('Projeniz veya mesajınız hakkında kısa bilgi...', 'Tell me briefly about your project or message...'); ?>" required maxlength="5000"></textarea>
                </div>
                <button type="submit" class="btn btn-primary" id="contact-submit" style="width: 100%;">
                    <?php echo __('Mesaj Gönder', 'Send Message'); ?>
                </button>
                <div id="contact-status" class="contact-status-msg"></div>
            </form>
        </div>
    </section>

    <footer>
        <div class="footer-inner">
            <p>
                <a href="https://github.com/Eminbalci/kisiselsite" target="_blank" rel="noopener noreferrer">
                    &copy; <?php echo date('Y'); ?> <?php echo escape($admin_name); ?>. <?php echo __('Tüm Hakları Saklıdır.', 'All Rights Reserved.'); ?>
                </a>
            </p>
            <div class="footer-links">
                <a href="<?php echo escape($site_url); ?>/privacy.html"><?php echo __('Gizlilik Politikası', 'Privacy Policy'); ?></a>
                <a href="<?php echo escape($site_url); ?>/llms.txt">llms.txt</a>
                <a href="<?php echo escape($site_url); ?>/sitemap.xml">sitemap.xml</a>
            </div>
        </div>
    </footer>

    <script src="<?php echo escape($site_url); ?>/app.js?v=<?php echo (int)@filemtime(__DIR__ . '/app.js'); ?>"></script>
</body>
</html>
