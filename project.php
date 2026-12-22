<?php
declare(strict_types=1);

require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/demo_manager.php';

$settings = get_settings($pdo);
$demo_manager = new DemoManager(__DIR__);
$lang = get_lang();
log_page_view($pdo);

$site_url = get_site_url();
$project = null;

if (isset($_GET['slug'])) {
    $slug = trim((string)$_GET['slug']);
    $stmt = $pdo->prepare("SELECT * FROM portfolio WHERE slug = :slug");
    $stmt->execute(['slug' => $slug]);
    $project = $stmt->fetch();
}

if (!$project && isset($_GET['id'])) {
    $project_id = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM portfolio WHERE id = :id");
    $stmt->execute(['id' => $project_id]);
    $project = $stmt->fetch();
}

if (!$project) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_SESSION['viewed_project_' . $project['id']])) {
    $stmt = $pdo->prepare("UPDATE portfolio SET views = views + 1 WHERE id = :id");
    $stmt->execute(['id' => $project['id']]);
    $_SESSION['viewed_project_' . $project['id']] = true;
}

$stmt_gallery = $pdo->prepare("SELECT * FROM project_images WHERE project_id = :project_id ORDER BY display_order ASC, id ASC");
$stmt_gallery->execute(['project_id' => $project['id']]);
$gallery_images = $stmt_gallery->fetchAll();

$stmt_files = $pdo->prepare("SELECT * FROM project_files WHERE project_id = :project_id ORDER BY display_order ASC, id ASC");
$stmt_files->execute(['project_id' => $project['id']]);
$project_files = $stmt_files->fetchAll();

$dark_primary = sanitize_hex_color($settings['theme_color'] ?? '#E07A4F', '#E07A4F');
$dark_secondary = sanitize_hex_color($settings['theme_secondary_color'] ?? '#EE8C62', '#EE8C62');
$light_primary = sanitize_hex_color($settings['theme_color_light'] ?? '#C2572B', '#C2572B');
$light_secondary = sanitize_hex_color($settings['theme_secondary_color_light'] ?? '#A34520', '#A34520');
$proj_title = ($lang === 'en' && !empty($project['title_en'])) ? $project['title_en'] : $project['title'];
$proj_desc = ($lang === 'en' && !empty($project['description_en'])) ? $project['description_en'] : $project['description'];
$proj_link = sanitize_url($project['project_link'] ?? '');
$admin_name = (string)($settings['admin_name'] ?? 'Portfolio');
$logo_text = (string)($settings['logo_text'] ?? '');
$monogram = mb_strtoupper(mb_substr(trim($admin_name), 0, 1)) ?: 'P';
?>
<!DOCTYPE html>
<html lang="<?php echo escape($lang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo escape($proj_title); ?> | <?php echo escape($admin_name); ?></title>
    <meta name="description" content="<?php echo escape(mb_strimwidth(strip_tags((string)$proj_desc), 0, 160, '...')); ?>">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?php echo escape($site_url); ?>/proje/<?php echo escape(urlencode((string)$project['slug'])); ?>">

    <?php if (!empty($settings['site_favicon']) && file_exists('uploads/' . $settings['site_favicon'])): ?>
        <?php
        $fav_ver = (int)@filemtime('uploads/' . $settings['site_favicon']);
        $fav_ext = strtolower((string)pathinfo($settings['site_favicon'], PATHINFO_EXTENSION));
        $fav_type = $fav_ext === 'ico' ? 'image/x-icon' : 'image/' . ($fav_ext === 'jpg' ? 'jpeg' : $fav_ext);
        ?>
        <link rel="icon" type="<?php echo escape($fav_type); ?>" href="<?php echo escape($site_url); ?>/uploads/<?php echo escape($settings['site_favicon']); ?>?v=<?php echo $fav_ver; ?>">
        <link rel="shortcut icon" type="<?php echo escape($fav_type); ?>" href="<?php echo escape($site_url); ?>/uploads/<?php echo escape($settings['site_favicon']); ?>?v=<?php echo $fav_ver; ?>">
    <?php elseif (file_exists('favicon.ico')): ?>
        <link rel="icon" type="image/x-icon" href="<?php echo escape($site_url); ?>/favicon.ico?v=<?php echo (int)@filemtime('favicon.ico'); ?>">
    <?php endif; ?>

    <meta property="og:type" content="article">
    <meta property="og:url" content="<?php echo escape($site_url); ?>/proje/<?php echo escape(urlencode((string)$project['slug'])); ?>">
    <meta property="og:title" content="<?php echo escape($proj_title); ?> | <?php echo escape($admin_name); ?>">
    <meta property="og:description" content="<?php echo escape(mb_strimwidth(strip_tags((string)$proj_desc), 0, 160, '...')); ?>">
    <?php if (!empty($project['image_path'])): ?>
        <meta property="og:image" content="<?php echo escape($site_url); ?>/uploads/<?php echo escape($project['image_path']); ?>">
    <?php endif; ?>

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
    .project-meta-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        margin-bottom: 14px;
        font-family: var(--font-mono);
        font-size: 0.78rem;
        color: var(--text-muted);
    }
    .project-pill {
        padding: 3px 10px;
        border-radius: 999px;
        background: color-mix(in srgb, var(--primary) 12%, transparent);
        color: var(--primary);
        font-weight: 600;
    }
    .project-meta-title {
        font-size: clamp(1.7rem, 3vw, 2.3rem);
        font-weight: 800;
        color: var(--text-primary);
        margin-bottom: 16px;
        line-height: 1.18;
    }
    .project-summary-callout {
        font-size: 1rem;
        color: var(--text-primary);
        background: var(--bg-surface);
        border: 1px solid var(--border-glass);
        border-left: 3px solid var(--primary);
        border-radius: var(--radius-md);
        padding: 16px 18px;
        margin-bottom: 24px;
        line-height: 1.6;
    }
    .project-action-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        border-top: 1px solid var(--border-glass);
        padding-top: 24px;
        margin-top: 28px;
    }
    .btn-download {
        background: #059669;
        color: #fff;
    }
    .btn-download:hover {
        background: #047857;
        transform: translateY(-2px);
    }
    </style>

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

    <nav class="navbar" id="main-nav">
        <div class="nav-container">
            <a href="<?php echo escape($site_url); ?>/" class="logo">
                <span class="logo-mark"><?php echo escape($monogram); ?></span>
                <?php if ($logo_text !== ''): ?>
                    <span><?php echo escape($logo_text); ?></span>
                <?php endif; ?>
            </a>
            <div class="nav-actions">
                <ul class="nav-links">
                    <li><a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#hakkimda"><?php echo __('Hakkımda', 'About'); ?></a></li>
                    <li><a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#yetenekler"><?php echo __('Yetenekler', 'Skills'); ?></a></li>
                    <li><a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#portfoy"><?php echo __('Projeler', 'Projects'); ?></a></li>
                    <li><a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#iletisim"><?php echo __('İletişim', 'Contact'); ?></a></li>
                </ul>
                <div class="nav-controls">
                    <div class="lang-switcher">
                        <a href="<?php echo escape($site_url); ?>/proje/<?php echo escape(urlencode((string)$project['slug'])); ?>?lang=tr" class="<?php echo $lang === 'tr' ? 'active' : ''; ?>">TR</a>
                        <a href="<?php echo escape($site_url); ?>/proje/<?php echo escape(urlencode((string)$project['slug'])); ?>?lang=en" class="<?php echo $lang === 'en' ? 'active' : ''; ?>">EN</a>
                    </div>
                    <button id="theme-toggle" class="theme-toggle-btn" aria-label="Tema Değiştir">
                        <span class="theme-toggle-icon"></span>
                    </button>
                </div>
            </div>
        </div>
    </nav>

    <main class="detail-container">
        <a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#portfoy" class="back-link">
            <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
            <span><?php echo __('Projelere Dön', 'Back to Projects'); ?></span>
        </a>

        <article class="detail-card">
            <div class="project-slider-wrapper">
                <div class="project-slider" id="projectSlider">
                    <?php if (!empty($project['image_path']) && file_exists('uploads/' . $project['image_path'])): ?>
                        <div class="slide">
                            <img src="<?php echo escape($site_url); ?>/uploads/<?php echo escape($project['image_path']); ?>" alt="<?php echo escape($proj_title); ?>" class="project-detail-img-slide">
                        </div>
                    <?php else: ?>
                        <div class="slide">
                            <div class="project-detail-placeholder-img"><?php echo escape(mb_strtoupper(mb_substr((string)$proj_title, 0, 1))); ?></div>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($gallery_images as $g_img): ?>
                        <?php if (file_exists('uploads/' . $g_img['image_path'])): ?>
                            <div class="slide">
                                <img src="<?php echo escape($site_url); ?>/uploads/<?php echo escape($g_img['image_path']); ?>" alt="<?php echo escape($proj_title); ?>" class="project-detail-img-slide" loading="lazy">
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <?php if (!empty($gallery_images)): ?>
                    <button class="slider-btn prev-btn" id="prevSlideBtn" aria-label="Önceki Görsel">
                        <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                    <button class="slider-btn next-btn" id="nextSlideBtn" aria-label="Sonraki Görsel">
                        <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                    </button>
                    <div class="slider-dots">
                        <span class="dot active" data-index="0"></span>
                        <?php $dot_index = 1; foreach ($gallery_images as $g_img): ?>
                            <?php if (file_exists('uploads/' . $g_img['image_path'])): ?>
                                <span class="dot" data-index="<?php echo $dot_index++; ?>"></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="project-meta-row">
                <?php if (!empty($project['category'])): ?>
                    <span class="project-pill"><?php echo escape(translate_category_label((string)$project['category'], $lang)); ?></span>
                <?php endif; ?>
                <span><?php echo date('d.m.Y', strtotime((string)$project['date_added'])); ?></span>
                <span><?php echo (int)($project['views'] ?? 0); ?> <?php echo __('görüntülenme', 'views'); ?></span>
            </div>

            <h1 class="project-meta-title"><?php echo escape($proj_title); ?></h1>

            <div class="project-summary-callout">
                <?php echo escape($proj_desc); ?>
            </div>

            <div class="markdown-body" id="project-rendered-content">
                <?php if (empty($project['content']) && empty($project['content_en'])): ?>
                    <p class="empty-text"><?php echo __('Bu projeye ait detaylı dokümantasyon bulunmuyor.', 'There is no detailed documentation for this project.'); ?></p>
                <?php endif; ?>
            </div>
            <script type="text/plain" style="display:none;" id="project-markdown-source"><?php echo escape(($lang === 'en' && !empty($project['content_en'])) ? $project['content_en'] : ($project['content'] ?? '')); ?></script>

            <div class="project-action-buttons">
                <?php if ($demo_manager->hasActiveDemo($project)): ?>
                    <a href="<?php echo escape($site_url); ?>/demo/<?php echo escape(rawurlencode((string)$project['demo_slug'])); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                        <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                        <span><?php echo __('Canlı Önizleme', 'Live Demo'); ?></span>
                    </a>
                <?php endif; ?>
                <?php if ($proj_link !== ''): ?>
                    <a href="<?php echo escape($proj_link); ?>" target="_blank" rel="noopener noreferrer" class="btn <?php echo $demo_manager->hasActiveDemo($project) ? 'btn-outline' : 'btn-primary'; ?>">
                        <span><?php echo __('Projeyi İncele (GitHub / Web)', 'View Project (GitHub / Web)'); ?></span>
                        <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7"/><path d="M7 7h10v10"/></svg>
                    </a>
                <?php endif; ?>

                <?php foreach ($project_files as $p_file): ?>
                    <?php if (file_exists('uploads/' . $p_file['file_path'])): ?>
                        <a href="<?php echo escape($site_url); ?>/uploads/<?php echo escape($p_file['file_path']); ?>" download class="btn btn-download">
                            <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                            <span><?php echo escape(($lang === 'en' && !empty($p_file['file_label_en'])) ? $p_file['file_label_en'] : $p_file['file_label']); ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if (!empty($project['file_path']) && file_exists('uploads/' . $project['file_path'])): ?>
                    <a href="<?php echo escape($site_url); ?>/uploads/<?php echo escape($project['file_path']); ?>" download class="btn btn-download">
                        <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/></svg>
                        <span><?php echo __('Proje Dosyasını İndir', 'Download Project File'); ?></span>
                    </a>
                <?php endif; ?>

                <?php if (!empty($project['has_privacy_policy'])): ?>
                    <a href="<?php echo escape($site_url); ?>/privacy/<?php echo escape(urlencode((string)$project['slug'])); ?>" class="btn btn-outline">
                        <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <span><?php echo __('Gizlilik Politikası', 'Privacy Policy'); ?></span>
                    </a>
                <?php endif; ?>
            </div>
        </article>
    </main>

    <footer>
        <div class="footer-inner">
            <p>&copy; <?php echo date('Y'); ?> <?php echo escape($admin_name); ?>. <?php echo __('Tüm Hakları Saklıdır.', 'All Rights Reserved.'); ?></p>
            <div class="footer-links">
                <a href="<?php echo escape($site_url); ?>/privacy.html"><?php echo __('Gizlilik Politikası', 'Privacy Policy'); ?></a>
                <a href="<?php echo escape($site_url); ?>/llms.txt">llms.txt</a>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/dompurify@3.0.6/dist/purify.min.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const mdSource = document.getElementById('project-markdown-source');
            const renderedDiv = document.getElementById('project-rendered-content');
            if (mdSource && renderedDiv && mdSource.textContent.trim()) {
                const rawText = mdSource.textContent;
                if (typeof marked !== 'undefined' && typeof DOMPurify !== 'undefined') {
                    renderedDiv.innerHTML = DOMPurify.sanitize(marked.parse(rawText));
                } else {
                    renderedDiv.textContent = rawText;
                }
            }

            let currentSlideIndex = 0;
            const slides = document.querySelectorAll('.slide');
            const dots = document.querySelectorAll('.dot');
            const slider = document.getElementById('projectSlider');
            const prevBtn = document.getElementById('prevSlideBtn');
            const nextBtn = document.getElementById('nextSlideBtn');

            function updateSlider() {
                if (!slider) return;
                slider.style.transform = `translateX(-${currentSlideIndex * 100}%)`;
                dots.forEach((dot, idx) => dot.classList.toggle('active', idx === currentSlideIndex));
            }
            function moveSlide(dir) {
                if (slides.length === 0) return;
                currentSlideIndex = (currentSlideIndex + dir + slides.length) % slides.length;
                updateSlider();
            }
            if (prevBtn) prevBtn.addEventListener('click', () => moveSlide(-1));
            if (nextBtn) nextBtn.addEventListener('click', () => moveSlide(1));
            dots.forEach(dot => dot.addEventListener('click', (e) => {
                currentSlideIndex = parseInt(e.target.getAttribute('data-index'), 10) || 0;
                updateSlider();
            }));
        });
    </script>
    <script src="<?php echo escape($site_url); ?>/app.js?v=<?php echo (int)@filemtime(__DIR__ . '/app.js'); ?>"></script>
</body>
</html>
