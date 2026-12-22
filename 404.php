<?php
declare(strict_types=1);

http_response_code(404);
require_once 'includes/db.php';
require_once 'includes/functions.php';

$settings = get_settings($pdo);
$lang = get_lang();
$site_url = get_site_url();

$dark_primary = sanitize_hex_color($settings['theme_color'] ?? '#E07A4F', '#E07A4F');
$dark_secondary = sanitize_hex_color($settings['theme_secondary_color'] ?? '#EE8C62', '#EE8C62');
$light_primary = sanitize_hex_color($settings['theme_color_light'] ?? '#C2572B', '#C2572B');
$light_secondary = sanitize_hex_color($settings['theme_secondary_color_light'] ?? '#A34520', '#A34520');
$admin_name = (string)($settings['admin_name'] ?? 'Portfolio');
$logo_text = (string)($settings['logo_text'] ?? '');
$monogram = mb_strtoupper(mb_substr(trim($admin_name), 0, 1)) ?: 'P';
?>
<!DOCTYPE html>
<html lang="<?php echo escape($lang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - <?php echo __('Sayfa Bulunamadı', 'Page Not Found'); ?> | <?php echo escape($admin_name); ?></title>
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
    .error-container {
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 96px 20px 40px;
    }
    .error-card {
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-xl);
        padding: 48px 36px;
        max-width: 520px;
        width: 100%;
        text-align: center;
        box-shadow: var(--shadow-card);
    }
    .error-code {
        font-family: var(--font-mono);
        font-size: 5.5rem;
        font-weight: 800;
        line-height: 1;
        margin-bottom: 14px;
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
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
            <div class="nav-controls">
                <div class="lang-switcher">
                    <a href="?lang=tr" class="<?php echo $lang === 'tr' ? 'active' : ''; ?>">TR</a>
                    <a href="?lang=en" class="<?php echo $lang === 'en' ? 'active' : ''; ?>">EN</a>
                </div>
                <button id="theme-toggle" class="theme-toggle-btn" aria-label="Tema Değiştir">
                    <span class="theme-toggle-icon"></span>
                </button>
            </div>
        </div>
    </nav>

    <main class="error-container">
        <div class="error-card">
            <div class="error-code">404</div>
            <h1 style="font-size:1.5rem;font-weight:700;margin-bottom:10px;color:var(--text-primary);"><?php echo __('Sayfa Bulunamadı', 'Page Not Found'); ?></h1>
            <p style="font-size:0.95rem;color:var(--text-muted);margin-bottom:28px;">
                <?php echo __('Aradığınız sayfa silinmiş, taşınmış veya geçici olarak kullanım dışı olabilir.', 'The page you are looking for might have been removed, had its name changed, or is temporarily unavailable.'); ?>
            </p>
            <a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>" class="btn btn-primary">
                <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                <span><?php echo __('Ana Sayfaya Dön', 'Return Home'); ?></span>
            </a>
        </div>
    </main>

    <script src="<?php echo escape($site_url); ?>/app.js?v=<?php echo (int)@filemtime(__DIR__ . '/app.js'); ?>"></script>
</body>
</html>
