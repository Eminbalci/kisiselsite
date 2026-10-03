<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// Fetch settings
$settings = get_settings($pdo);
$lang = get_lang();
log_page_view($pdo);

// Dynamic Site URL
$site_url = get_site_url();
$clean_host = (string)(parse_url($site_url, PHP_URL_HOST) ?? 'localhost');

$admin_name = !empty($settings['admin_name']) ? (string)$settings['admin_name'] : 'Muhammet Emin Balcıoğlu';
$contact_email = !empty($settings['email']) ? (string)$settings['email'] : 'iletisim@muhammeteminbalcioglu.com';

// Fetch all projects that have privacy policy enabled
$active_privacy_projects = [];
try {
    $stmt_active = $pdo->query("SELECT id, title, title_en, slug, category, has_privacy_policy FROM portfolio WHERE has_privacy_policy = 1 ORDER BY id DESC");
    $active_privacy_projects = $stmt_active->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Failed to fetch active privacy projects: " . $e->getMessage());
}

// Check if a specific project was requested
$requested_project_slug = trim((string)($_GET['project'] ?? $_GET['slug'] ?? $_GET['app'] ?? ''));
$current_project = null;
$project_not_found = false;
$project_policy_disabled = false;

if ($requested_project_slug !== '') {
    try {
        if (is_numeric($requested_project_slug) && (int)$requested_project_slug > 0) {
            $stmt_proj = $pdo->prepare("SELECT * FROM portfolio WHERE slug = :slug OR id = :id LIMIT 1");
            $stmt_proj->execute([
                'slug' => $requested_project_slug,
                'id' => (int)$requested_project_slug
            ]);
        } else {
            $stmt_proj = $pdo->prepare("SELECT * FROM portfolio WHERE slug = :slug LIMIT 1");
            $stmt_proj->execute(['slug' => $requested_project_slug]);
        }
        $current_project = $stmt_proj->fetch(PDO::FETCH_ASSOC);
        
        if (!$current_project) {
            $project_not_found = true;
            http_response_code(404);
        } elseif (empty($current_project['has_privacy_policy'])) {
            $project_policy_disabled = true;
            http_response_code(404);
        }
    } catch (Throwable $e) {
        error_log("Project privacy query error: " . $e->getMessage());
        $project_not_found = true;
        http_response_code(404);
    }
}

// Prepare Page Titles and Meta Tags
$project_title = '';
if ($current_project && !$project_policy_disabled) {
    $project_title = ($lang === 'en' && !empty($current_project['title_en'])) ? $current_project['title_en'] : $current_project['title'];
    $page_title = $project_title . ' - ' . ($lang === 'en' ? 'Privacy Policy' : 'Gizlilik Politikası') . ' | ' . $admin_name;
    $meta_desc = $project_title . ($lang === 'en' ? ' official privacy policy and legal compliance details.' : ' resmi gizlilik politikası ve yasal uyum beyanı.');
    $canonical_url = $site_url . '/privacy/' . urlencode($current_project['slug']);
} else {
    $page_title = ($lang === 'en' ? 'Privacy Policy' : 'Gizlilik Politikası') . ' | ' . $admin_name;
    $meta_desc = ($lang === 'en' ? 'Official privacy policy for applications and software projects published by ' . $admin_name : $admin_name . ' tarafından geliştirilen ve yayınlanan mobil uygulamalar ve web projeleri için resmi gizlilik politikası.');
    $canonical_url = $site_url . '/privacy.html';
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($page_title); ?></title>
    <meta name="description" content="<?php echo escape($meta_desc); ?>">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?php echo escape($canonical_url); ?>">

    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?php echo escape($page_title); ?>">
    <meta property="og:description" content="<?php echo escape($meta_desc); ?>">
    <meta property="og:url" content="<?php echo escape($canonical_url); ?>">
    <?php if ($current_project && !empty($current_project['image_path'])): ?>
        <meta property="og:image" content="<?php echo escape($site_url); ?>/uploads/<?php echo escape($current_project['image_path']); ?>">
    <?php endif; ?>

    <!-- Favicon -->
    <?php if (!empty($settings['site_favicon']) && file_exists(__DIR__ . '/uploads/' . $settings['site_favicon'])): ?>
        <link rel="icon" type="<?php 
            $fav_ext = pathinfo($settings['site_favicon'], PATHINFO_EXTENSION);
            if ($fav_ext === 'svg') echo 'image/svg+xml';
            elseif ($fav_ext === 'ico') echo 'image/x-icon';
            else echo 'image/' . $fav_ext;
        ?>" href="<?php echo escape($site_url); ?>/uploads/<?php echo escape($settings['site_favicon']); ?>">
    <?php endif; ?>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo escape($site_url); ?>/style.css">

    <!-- Dynamic Theme Colors -->
    <?php 
    $dyn_primary = escape(sanitize_hex_color($settings['theme_color'] ?? '#d97706', '#d97706'));
    $dyn_primary_glow = hex2rgba(sanitize_hex_color($settings['theme_color'] ?? '#d97706', '#d97706'), 0.35);
    $dyn_secondary = escape(sanitize_hex_color($settings['theme_secondary_color'] ?? '#fbbf24', '#fbbf24'));
    $dyn_secondary_glow = hex2rgba(sanitize_hex_color($settings['theme_secondary_color'] ?? '#fbbf24', '#fbbf24'), 0.35);
    $dyn_primary_light = escape(sanitize_hex_color($settings['theme_color_light'] ?? '#2563eb', '#2563eb'));
    $dyn_primary_glow_light = hex2rgba(sanitize_hex_color($settings['theme_color_light'] ?? '#2563eb', '#2563eb'), 0.35);
    $dyn_secondary_light = escape(sanitize_hex_color($settings['theme_secondary_color_light'] ?? '#60a5fa', '#60a5fa'));
    $dyn_secondary_glow_light = hex2rgba(sanitize_hex_color($settings['theme_secondary_color_light'] ?? '#60a5fa', '#60a5fa'), 0.35);

    echo "<style>\n"
       . ":root {\n"
       . "    --primary: {$dyn_primary};\n"
       . "    --primary-glow: {$dyn_primary_glow};\n"
       . "    --secondary: {$dyn_secondary};\n"
       . "    --secondary-glow: {$dyn_secondary_glow};\n"
       . "}\n"
       . "html.light-theme, body.light-theme {\n"
       . "    --primary: {$dyn_primary_light};\n"
       . "    --primary-glow: {$dyn_primary_glow_light};\n"
       . "    --secondary: {$dyn_secondary_light};\n"
       . "    --secondary-glow: {$dyn_secondary_glow_light};\n"
       . "}\n"
       . "</style>\n";
    ?>

    <style>
    :root {
        --primary: #d97706;
        --primary-glow: rgba(217, 119, 6, 0.35);
        --secondary: #fbbf24;
        --secondary-glow: rgba(251, 191, 36, 0.35);
        --bg-dark: #0c0804;
        --bg-card: rgba(28, 19, 10, 0.7);
        --bg-card-inner: rgba(40, 27, 14, 0.5);
        --border-glass: rgba(255, 243, 224, 0.1);
        --text-primary: #fdfaf7;
        --text-secondary: #e6dfd5;
        --text-muted: #9c9183;
        --radius-xl: 20px;
        --radius-lg: 16px;
        --radius-md: 10px;
        --transition-smooth: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
    }
    html.light-theme, body.light-theme {
        --primary: #2563eb;
        --primary-glow: rgba(37, 99, 235, 0.35);
        --secondary: #60a5fa;
        --secondary-glow: rgba(96, 165, 250, 0.35);
        --bg-dark: #f8fafc;
        --bg-card: rgba(255, 255, 255, 0.85);
        --bg-card-inner: rgba(241, 245, 249, 0.8);
        --border-glass: rgba(0, 0, 0, 0.08);
        --text-primary: #0f172a;
        --text-secondary: #334155;
        --text-muted: #64748b;
    }

    body {
        font-family: 'Outfit', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        background-color: var(--bg-dark);
        color: var(--text-primary);
        line-height: 1.7;
        margin: 0;
        padding: 0;
        min-height: 100vh;
    }

    .privacy-page-container {
        max-width: 960px;
        margin: 100px auto 60px;
        padding: 0 24px;
    }

    .header-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        flex-wrap: wrap;
        gap: 16px;
    }

    .back-nav-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: var(--text-secondary);
        text-decoration: none;
        font-weight: 500;
        padding: 8px 16px;
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-md);
        transition: var(--transition-smooth);
    }

    .back-nav-btn:hover {
        color: var(--primary);
        border-color: var(--primary);
        transform: translateX(-3px);
    }

    .control-toggles {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .lang-btn-group {
        display: inline-flex;
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-md);
        padding: 4px;
    }

    .lang-btn {
        background: transparent;
        border: none;
        color: var(--text-muted);
        font-weight: 600;
        font-size: 0.85rem;
        padding: 6px 12px;
        border-radius: 6px;
        cursor: pointer;
        text-decoration: none;
        transition: var(--transition-smooth);
    }

    .lang-btn.active {
        background: var(--primary);
        color: #ffffff;
    }

    .theme-btn, .print-btn {
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        color: var(--text-primary);
        padding: 8px 14px;
        border-radius: var(--radius-md);
        cursor: pointer;
        font-size: 0.85rem;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: var(--transition-smooth);
    }

    .theme-btn:hover, .print-btn:hover {
        border-color: var(--primary);
        color: var(--primary);
    }

    /* Project Picker Bar */
    .project-picker-bar {
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-lg);
        padding: 16px 20px;
        margin-bottom: 30px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }

    .project-picker-label {
        font-size: 0.95rem;
        font-weight: 600;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .project-select-dropdown {
        background: var(--bg-card-inner);
        color: var(--text-primary);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-md);
        padding: 8px 14px;
        font-family: inherit;
        font-size: 0.9rem;
        font-weight: 500;
        outline: none;
        cursor: pointer;
        transition: var(--transition-smooth);
        min-width: 260px;
    }

    .project-select-dropdown:focus {
        border-color: var(--primary);
    }

    .project-select-dropdown option {
        background: #18120c;
        color: #ffffff;
    }
    html.light-theme .project-select-dropdown option {
        background: #ffffff;
        color: #0f172a;
    }

    .policy-card {
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-xl);
        padding: 48px;
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        box-shadow: 0 16px 40px rgba(0, 0, 0, 0.25);
    }

    .policy-badge {
        display: inline-block;
        background: var(--primary-glow);
        color: var(--primary);
        border: 1px solid var(--primary);
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        padding: 6px 14px;
        border-radius: 999px;
        margin-bottom: 16px;
    }

    .policy-title {
        font-size: 2.3rem;
        font-weight: 800;
        line-height: 1.25;
        margin: 0 0 12px 0;
        background: linear-gradient(135deg, var(--primary), var(--secondary));
        -webkit-background-clip: text;
        background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .policy-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
        color: var(--text-muted);
        font-size: 0.9rem;
        padding-bottom: 24px;
        border-bottom: 1px solid var(--border-glass);
        margin-bottom: 32px;
    }

    .app-scope-box {
        background: var(--bg-card-inner);
        border: 1px solid var(--border-glass);
        border-left: 4px solid var(--primary);
        border-radius: var(--radius-md);
        padding: 20px;
        margin-bottom: 36px;
    }

    .app-scope-title {
        font-weight: 700;
        color: var(--primary);
        margin-bottom: 8px;
        font-size: 1.05rem;
    }

    .app-tag-list {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 12px;
    }

    .app-tag {
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        color: var(--text-secondary);
        font-size: 0.85rem;
        padding: 4px 10px;
        border-radius: 6px;
        font-weight: 500;
        text-decoration: none;
        transition: var(--transition-smooth);
    }
    a.app-tag:hover {
        border-color: var(--primary);
        color: var(--primary);
    }

    .policy-section {
        margin-bottom: 36px;
    }

    .section-heading {
        font-size: 1.35rem;
        font-weight: 700;
        color: var(--text-primary);
        margin-bottom: 14px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .section-heading .num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: var(--primary-glow);
        color: var(--primary);
        font-size: 0.85rem;
        font-weight: 700;
    }

    .policy-section p {
        color: var(--text-secondary);
        margin-bottom: 14px;
        font-size: 1rem;
    }

    .policy-section ul {
        list-style: none;
        padding-left: 0;
        margin-bottom: 16px;
    }

    .policy-section ul li {
        position: relative;
        padding-left: 24px;
        margin-bottom: 10px;
        color: var(--text-secondary);
    }

    .policy-section ul li::before {
        content: "•";
        position: absolute;
        left: 8px;
        color: var(--primary);
        font-weight: bold;
        font-size: 1.2rem;
        line-height: 1;
    }

    .custom-policy-content {
        background: var(--bg-card-inner);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-lg);
        padding: 28px;
        margin-bottom: 36px;
        white-space: pre-wrap;
        color: var(--text-secondary);
        font-size: 1.05rem;
        line-height: 1.8;
    }

    .policy-table-wrapper {
        overflow-x: auto;
        margin: 18px 0;
        border-radius: var(--radius-md);
        border: 1px solid var(--border-glass);
    }

    .policy-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.95rem;
        text-align: left;
    }

    .policy-table th {
        background: var(--bg-card-inner);
        color: var(--text-primary);
        padding: 12px 16px;
        font-weight: 600;
        border-bottom: 1px solid var(--border-glass);
    }

    .policy-table td {
        padding: 12px 16px;
        border-bottom: 1px solid var(--border-glass);
        color: var(--text-secondary);
    }

    .policy-table tr:last-child td {
        border-bottom: none;
    }

    .external-link {
        color: var(--primary);
        text-decoration: underline;
        text-underline-offset: 3px;
        transition: var(--transition-smooth);
    }

    .external-link:hover {
        color: var(--secondary);
    }

    .contact-box {
        background: var(--bg-card-inner);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-lg);
        padding: 24px;
        margin-top: 32px;
    }

    .contact-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 16px;
        margin-top: 16px;
    }

    .contact-item {
        background: var(--bg-card);
        border: 1px solid var(--border-glass);
        padding: 14px 18px;
        border-radius: var(--radius-md);
    }

    .contact-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: var(--text-muted);
        margin-bottom: 4px;
    }

    .contact-val {
        font-size: 0.95rem;
        font-weight: 600;
        color: var(--text-primary);
        word-break: break-all;
    }

    .contact-val a {
        color: inherit;
        text-decoration: none;
    }

    .contact-val a:hover {
        color: var(--primary);
    }

    .alert-box {
        background: var(--bg-card-inner);
        border: 1px solid var(--border-glass);
        border-left: 4px solid var(--primary);
        border-radius: var(--radius-md);
        padding: 24px;
        margin-bottom: 30px;
    }

    .btn-return-general {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: var(--primary);
        color: #ffffff;
        padding: 10px 20px;
        border-radius: var(--radius-md);
        text-decoration: none;
        font-weight: 600;
        margin-top: 16px;
        transition: var(--transition-smooth);
    }
    .btn-return-general:hover {
        opacity: 0.9;
        transform: translateY(-2px);
    }

    .footer-simple {
        text-align: center;
        padding: 30px 20px;
        color: var(--text-muted);
        font-size: 0.85rem;
        border-top: 1px solid var(--border-glass);
        margin-top: 50px;
    }

    .footer-simple a {
        color: inherit;
        text-decoration: none;
    }

    .footer-simple a:hover {
        color: var(--primary);
    }

    @media (max-width: 768px) {
        .policy-card {
            padding: 28px 20px;
        }
        .policy-title {
            font-size: 1.8rem;
        }
        .section-heading {
            font-size: 1.2rem;
        }
        .privacy-page-container {
            margin-top: 40px;
            padding: 0 16px;
        }
        .header-actions {
            flex-direction: column;
            align-items: stretch;
        }
        .control-toggles {
            justify-content: space-between;
        }
        .project-select-dropdown {
            width: 100%;
        }
    }

    @media print {
        body {
            background: #ffffff !important;
            color: #000000 !important;
        }
        .bg-gradients, .header-actions, .project-picker-bar, .theme-btn, .lang-btn-group, .print-btn, .footer-simple {
            display: none !important;
        }
        .privacy-page-container {
            margin: 0 !important;
            padding: 0 !important;
            max-width: 100% !important;
        }
        .policy-card {
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
        }
        .policy-title {
            color: #000000 !important;
            -webkit-text-fill-color: #000000 !important;
        }
        .policy-table th, .policy-table td, .app-scope-box, .contact-box, .custom-policy-content {
            border-color: #cccccc !important;
            background: transparent !important;
            color: #000000 !important;
        }
    }
    </style>
</head>
<body>

    <!-- Background Glow Blobs -->
    <div class="bg-gradients" aria-hidden="true">
        <div class="gradient-blob blob-1"></div>
        <div class="gradient-blob blob-2"></div>
    </div>

    <div class="privacy-page-container">

        <!-- Top Navigation -->
        <header class="header-actions">
            <?php if ($current_project): ?>
                <a href="<?php echo escape($site_url); ?>/proje/<?php echo escape($current_project['slug']); ?>?lang=<?php echo $lang; ?>" class="back-nav-btn">
                    <span aria-hidden="true">&larr;</span>
                    <span><?php echo $lang === 'en' ? 'Project Details' : 'Proje Detayına Dön'; ?></span>
                </a>
            <?php else: ?>
                <a href="<?php echo escape($site_url); ?>/?lang=<?php echo $lang; ?>" class="back-nav-btn">
                    <span aria-hidden="true">&larr;</span>
                    <span><?php echo $lang === 'en' ? 'Home Page' : 'Ana Sayfa'; ?></span>
                </a>
            <?php endif; ?>

            <div class="control-toggles">
                <div class="lang-btn-group" role="group" aria-label="Language">
                    <?php 
                    $lang_query_tr = '?lang=tr' . ($current_project ? '&project=' . urlencode($current_project['slug']) : '');
                    $lang_query_en = '?lang=en' . ($current_project ? '&project=' . urlencode($current_project['slug']) : '');
                    ?>
                    <a href="<?php echo escape($lang_query_tr); ?>" class="lang-btn <?php echo $lang === 'tr' ? 'active' : ''; ?>">TR</a>
                    <a href="<?php echo escape($lang_query_en); ?>" class="lang-btn <?php echo $lang === 'en' ? 'active' : ''; ?>">EN</a>
                </div>
                <button type="button" class="theme-btn" id="themeToggleBtn" onclick="toggleTheme()" aria-label="Tema Degistir">
                    <span id="themeBtnText"><?php echo $lang === 'en' ? 'Theme' : 'Tema'; ?></span>
                </button>
                <button type="button" class="print-btn" onclick="window.print()" aria-label="Yazdir">
                    <span><?php echo $lang === 'en' ? 'Print / PDF' : 'Yazdır'; ?></span>
                </button>
            </div>
        </header>

        <!-- Project Selector Toolbar -->
        <div class="project-picker-bar">
            <div class="project-picker-label">
                <span><?php echo $lang === 'en' ? 'Select Project / Application Policy:' : 'Proje / Uygulama Politikası Seçin:'; ?></span>
            </div>
            <div>
                <select class="project-select-dropdown" id="projectSelector" onchange="onProjectSelect(this.value)" aria-label="Proje Sec">
                    <option value="" <?php echo empty($current_project) ? 'selected' : ''; ?>>
                        <?php echo $lang === 'en' ? 'General Policy (All Applications)' : 'Genel Politika (Tüm Uygulamalar)'; ?>
                    </option>
                    <?php foreach ($active_privacy_projects as $proj_item): ?>
                        <?php 
                        $opt_title = ($lang === 'en' && !empty($proj_item['title_en'])) ? $proj_item['title_en'] : $proj_item['title'];
                        $is_sel = ($current_project && $current_project['id'] == $proj_item['id']);
                        ?>
                        <option value="<?php echo escape($proj_item['slug']); ?>" <?php echo $is_sel ? 'selected' : ''; ?>>
                            <?php echo escape($opt_title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Main Card Content -->
        <main class="policy-card">

            <?php if ($project_not_found): ?>
                <!-- Project Not Found State -->
                <div class="alert-box">
                    <h2 style="margin-top:0; font-size:1.4rem; color:var(--primary);"><?php echo $lang === 'en' ? 'Project Not Found' : 'Proje Bulunamadı'; ?></h2>
                    <p><?php echo $lang === 'en' ? 'The requested project could not be found or has been removed.' : 'Belirtilen proje bulunamadı veya sistemden kaldırılmış olabilir.'; ?></p>
                    <a href="privacy.php?lang=<?php echo $lang; ?>" class="btn-return-general">
                        &larr; <?php echo $lang === 'en' ? 'View General Privacy Policy' : 'Genel Gizlilik Politikasını İncele'; ?>
                    </a>
                </div>

            <?php elseif ($project_policy_disabled): ?>
                <!-- Privacy Policy Disabled For This Project -->
                <div class="alert-box">
                    <h2 style="margin-top:0; font-size:1.4rem; color:var(--primary);"><?php echo $lang === 'en' ? 'Privacy Policy Not Enabled' : 'Gizlilik Politikası Aktif Değil'; ?></h2>
                    <p>
                        <?php if ($lang === 'en'): ?>
                            The privacy policy page is currently not enabled for <strong><?php echo escape($current_project['title']); ?></strong> by the administrator.
                        <?php else: ?>
                            <strong><?php echo escape($current_project['title']); ?></strong> projesi için özel gizlilik politikası sayfası yönetici tarafından henüz aktif edilmemiştir.
                        <?php endif; ?>
                    </p>
                    <a href="privacy.php?lang=<?php echo $lang; ?>" class="btn-return-general">
                        &larr; <?php echo $lang === 'en' ? 'View General Privacy Policy' : 'Genel Gizlilik Politikasını İncele'; ?>
                    </a>
                </div>

            <?php elseif ($current_project): ?>
                <!-- SPECIFIC PROJECT PRIVACY POLICY -->
                <?php 
                $cur_title = ($lang === 'en' && !empty($current_project['title_en'])) ? $current_project['title_en'] : $current_project['title'];
                $cur_custom_text = ($lang === 'en' && !empty($current_project['privacy_policy_en'])) 
                    ? $current_project['privacy_policy_en'] 
                    : (!empty($current_project['privacy_policy']) ? $current_project['privacy_policy'] : '');
                ?>

                <span class="policy-badge"><?php echo $lang === 'en' ? 'Project Specific Privacy Policy' : 'Projeye Özel Gizlilik Politikası'; ?></span>
                <h1 class="policy-title"><?php echo escape($cur_title); ?></h1>

                <div class="policy-meta">
                    <div><strong><?php echo $lang === 'en' ? 'Developer:' : 'Geliştirici:'; ?></strong> <?php echo escape($admin_name); ?></div>
                    <div><strong><?php echo $lang === 'en' ? 'Category:' : 'Kategori:'; ?></strong> <?php echo escape($current_project['category'] ?? 'Mobil / Web'); ?></div>
                    <div><strong><?php echo $lang === 'en' ? 'Last Updated:' : 'Son Güncelleme:'; ?></strong> 4 Ekim 2026</div>
                </div>

                <div class="app-scope-box">
                    <div class="app-scope-title"><?php echo $lang === 'en' ? 'Application Scope & Direct Link' : 'Uygulama Kapsamı ve Proje Bağlantısı'; ?></div>
                    <p>
                        <?php if ($lang === 'en'): ?>
                            This official privacy statement specifically governs the usage, permissions, and diagnostic data handling for <strong><?php echo escape($cur_title); ?></strong>.
                        <?php else: ?>
                            Bu resmi gizlilik beyanı doğrudan <strong><?php echo escape($cur_title); ?></strong> uygulamasının kullanımı, gerekli izinleri ve veri güvenliği için geçerlidir.
                        <?php endif; ?>
                    </p>
                    <div style="margin-top: 10px;">
                        <a href="<?php echo escape($site_url); ?>/proje/<?php echo escape($current_project['slug']); ?>?lang=<?php echo $lang; ?>" class="external-link">
                            &rarr; <?php echo $lang === 'en' ? 'View Project Details on Portfolio' : 'Portföy Üzerinde Proje Detaylarını Gör'; ?>
                        </a>
                        <span style="margin: 0 10px; color: var(--border-glass);">|</span>
                        <a href="privacy.php?lang=<?php echo $lang; ?>" class="external-link">
                            <?php echo $lang === 'en' ? 'General Privacy Policy' : 'Genel Gizlilik Politikası'; ?>
                        </a>
                    </div>
                </div>

                <?php if (!empty($cur_custom_text)): ?>
                    <!-- Admin Provided Custom Policy Content -->
                    <div class="custom-policy-content">
                        <?php echo nl2br(escape($cur_custom_text)); ?>
                    </div>
                <?php endif; ?>

                <!-- Standard Compliant Clauses for this specific project -->
                <section class="policy-section">
                    <h2 class="section-heading"><span class="num">1</span> <?php echo $lang === 'en' ? 'Data Collection & Processing Philosophy' : 'Veri Toplama ve İşleme Felsefesi'; ?></h2>
                    <p>
                        <?php if ($lang === 'en'): ?>
                            <strong><?php echo escape($cur_title); ?></strong> operates under a strict data minimization standard. The application does not collect, sell, or rent personal identifiable information (PII) such as phone numbers, biometric data, or government IDs. Any diagnostic information processed is strictly anonymous and solely used to ensure software stability and responsiveness.
                        <?php else: ?>
                            <strong><?php echo escape($cur_title); ?></strong> veri minimizasyonu prensibiyle çalışır. Uygulama; telefon numarası, biyometrik veri veya kimlik numarası gibi hassas kişisel verileri toplamaz, satmaz veya üçüncü taraflarla paylaşmaz. İşlenen teknik veriler anonim olup yalnızca yazılımın kararlı ve performanslı çalışması amacıyla kullanılır.
                        <?php endif; ?>
                    </p>
                </section>

                <section class="policy-section">
                    <h2 class="section-heading"><span class="num">2</span> <?php echo $lang === 'en' ? 'Application Permissions & Device Capabilities' : 'Uygulama İzinleri ve Cihaz Yetenekleri'; ?></h2>
                    <p>
                        <?php if ($lang === 'en'): ?>
                            The application only requests hardware and platform permissions required for its intended functional behavior (such as network connectivity for updates, local socket communication for low-latency controllers, or media read permission for user-selected assets). Permissions are never activated in the background without user interaction.
                        <?php else: ?>
                            Uygulama yalnızca amaçlanan işlevlerini yerine getirmek için gerekli donanım ve platform izinlerini talep eder (örneğin güncellemeler için ağ erişimi, gamepad gibi cihazlar için yerel soket iletişimi veya kullanıcı tarafından seçilen içeriklerin önbelleklenmesi için yerel depolama). İzinler kullanıcı bilgisi ve onayı dışında arka planda çalıştırılmaz.
                        <?php endif; ?>
                    </p>
                </section>

                <section class="policy-section">
                    <h2 class="section-heading"><span class="num">3</span> <?php echo $lang === 'en' ? 'Third-Party Services & Analytics' : 'Üçüncü Taraf Kütüphaneler ve Analitik'; ?></h2>
                    <p>
                        <?php if ($lang === 'en'): ?>
                            The application may utilize verified SDKs provided by Google (Google Play Services, AdMob advertising units, or Firebase Crashlytics for anonymous error monitoring). Each service processes diagnostic parameters in compliance with Google's official privacy policies:
                        <?php else: ?>
                            Uygulama, Google tarafından sunulan doğrulanmış kütüphanelerden (Google Play Hizmetleri, isteğe bağlı AdMob reklam birimleri veya anonim hata tespiti için Firebase Crashlytics) faydalanabilir. Her sağlayıcı kendi resmi gizlilik politikasına tabidir:
                        <?php endif; ?>
                    </p>
                    <ul>
                        <li><a class="external-link" href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Google Play Services & Google Privacy Policy</a></li>
                        <li><a class="external-link" href="https://firebase.google.com/support/privacy" target="_blank" rel="noopener noreferrer">Google Firebase Security & Privacy Policy</a></li>
                    </ul>
                </section>

                <section class="policy-section">
                    <h2 class="section-heading"><span class="num">4</span> <?php echo $lang === 'en' ? 'User Rights & Permanent Data Deletion' : 'Kullanıcı Hakları ve Kalıcı Veri Silme'; ?></h2>
                    <p>
                        <?php if ($lang === 'en'): ?>
                            In accordance with GDPR, KVKK, and Google Play developer requirements, every user has the right to request the inspection or permanent deletion of any data linked to their device or session. You can submit deletion requests directly to <a class="external-link" href="mailto:<?php echo escape($contact_email); ?>"><?php echo escape($contact_email); ?></a>. Requests are completed within 30 days.
                        <?php else: ?>
                            GDPR, KVKK ve Google Play geliştirici kuralları uyarınca, her kullanıcı cihazı veya oturumu ile ilgili tutulan verilerin incelenmesini veya kalıcı olarak silinmesini talep etme hakkına sahiptir. Veri silme taleplerinizi doğrudan <a class="external-link" href="mailto:<?php echo escape($contact_email); ?>"><?php echo escape($contact_email); ?></a> adresine gönderebilirsiniz. Talepler 30 gün içinde sonuçlandırılır.
                        <?php endif; ?>
                    </p>
                </section>

                <section class="policy-section">
                    <h2 class="section-heading"><span class="num">5</span> <?php echo $lang === 'en' ? 'Developer Contact' : 'Geliştirici İletişim Bilgileri'; ?></h2>
                    <div class="contact-box">
                        <div class="contact-grid">
                            <div class="contact-item">
                                <div class="contact-label"><?php echo $lang === 'en' ? 'Developer' : 'Geliştirici'; ?></div>
                                <div class="contact-val"><?php echo escape($admin_name); ?></div>
                            </div>
                            <div class="contact-item">
                                <div class="contact-label"><?php echo $lang === 'en' ? 'Email' : 'E-posta'; ?></div>
                                <div class="contact-val"><a href="mailto:<?php echo escape($contact_email); ?>"><?php echo escape($contact_email); ?></a></div>
                            </div>
                            <div class="contact-item">
                                <div class="contact-label"><?php echo $lang === 'en' ? 'Website' : 'Web Sitesi'; ?></div>
                                <div class="contact-val"><a href="<?php echo escape($site_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo escape($clean_host); ?></a></div>
                            </div>
                        </div>
                    </div>
                </section>

            <?php else: ?>
                <!-- GENERAL PRIVACY POLICY (COVERING ALL APPLICATIONS) -->
                <?php if ($lang === 'en'): ?>
                    <span class="policy-badge">Google Play & App Store Compliance Document</span>
                    <h1 class="policy-title">Mobile Applications & Projects Privacy Policy</h1>
                    
                    <div class="policy-meta">
                        <div><strong>Developer:</strong> <?php echo escape($admin_name); ?></div>
                        <div><strong>Effective Date:</strong> January 1, 2024</div>
                        <div><strong>Last Updated:</strong> October 4, 2026</div>
                    </div>

                    <div class="app-scope-box">
                        <div class="app-scope-title">Scope and Applicability</div>
                        <p>This Privacy Policy applies to all mobile applications, games, and connected software services developed and published by independent software engineer <strong><?php echo escape($admin_name); ?></strong> on Google Play Store and other distribution platforms.</p>
                        
                        <?php if (!empty($active_privacy_projects)): ?>
                            <div style="margin-top: 10px; font-weight: 600; font-size: 0.9rem; color: var(--text-primary);">
                                Active Applications with Dedicated Policies:
                            </div>
                            <div class="app-tag-list">
                                <?php foreach ($active_privacy_projects as $p): ?>
                                    <a href="privacy.php?project=<?php echo escape($p['slug']); ?>&lang=en" class="app-tag">
                                        <?php echo escape(!empty($p['title_en']) ? $p['title_en'] : $p['title']); ?> &rarr;
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">1</span> Introduction and Overview</h2>
                        <p>Protecting user privacy is our top priority. This Privacy Policy clearly outlines what information is collected, how it is handled, and your legal rights when utilizing our software applications.</p>
                        <p>By downloading, installing, or using any of our applications, you accept the practices described in this document.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">2</span> Information Collection and Usage</h2>
                        <p>Our engineering architecture follows a strict "data minimization" principle. Only data technically necessary to provide application functionality is processed:</p>
                        <ul>
                            <li><strong>Personal Identification Data:</strong> Unless explicitly required by an optional cloud feature, our apps do not mandate, collect, or store personal identifiers such as real names, government IDs, or phone numbers.</li>
                            <li><strong>Device and Diagnostic Information:</strong> In order to maintain stability and compatibility, non-identifying technical data including device model, operating system version (Android/iOS), screen density, and locale preference may be accessed locally.</li>
                            <li><strong>Crash Logs & Performance Diagnostics:</strong> If an unforeseen application error occurs, anonymous stack traces may be recorded to debug and patch defects. This data cannot be correlated with any individual user identity.</li>
                        </ul>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">3</span> Application Permissions and Justifications</h2>
                        <p>Our applications only request runtime or manifest permissions strictly necessary for their core capabilities. Permissions are never used for undisclosed background tracking:</p>
                        
                        <div class="policy-table-wrapper">
                            <table class="policy-table">
                                <thead>
                                    <tr>
                                        <th>Permission</th>
                                        <th>App / Scope</th>
                                        <th>Explicit Purpose</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><code>INTERNET</code> & <code>ACCESS_NETWORK_STATE</code></td>
                                        <td>All Applications</td>
                                        <td>Verify network state, fetch updates, and transmit diagnostic crash reports.</td>
                                    </tr>
                                    <tr>
                                        <td><code>BLUETOOTH</code> & <code>BLUETOOTH_CONNECT</code></td>
                                        <td>Bal Gamepad</td>
                                        <td>Local peer-to-peer pairing with a host computer or console for wireless controller input.</td>
                                    </tr>
                                    <tr>
                                        <td><code>ACCESS_WIFI_STATE</code></td>
                                        <td>Bal Gamepad</td>
                                        <td>Low-latency local Wi-Fi UDP/TCP transmission of gamepad button and joystick inputs.</td>
                                    </tr>
                                    <tr>
                                        <td><code>VIBRATE</code></td>
                                        <td>Bal Gamepad, Bal Tarifler</td>
                                        <td>Haptic vibration feedback upon button taps or controller vibration events.</td>
                                    </tr>
                                    <tr>
                                        <td><code>READ_EXTERNAL_STORAGE</code> / Media</td>
                                        <td>Bal Tarifler, Food Ordering</td>
                                        <td>Local user image selection for recipe notes or profile avatar caching on device.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">4</span> Third-Party Libraries and Service Providers</h2>
                        <p>To support application delivery, analytics, and non-intrusive monetization, trusted third-party providers may process limited diagnostic signals under their respective privacy policies:</p>
                        <ul>
                            <li><strong>Google Play Services:</strong> Core Android runtime APIs and in-app distribution. <a class="external-link" href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Google Privacy Policy</a></li>
                            <li><strong>Google AdMob:</strong> Delivery of mobile advertising units. <a class="external-link" href="https://support.google.com/admob/answer/6128543" target="_blank" rel="noopener noreferrer">AdMob Privacy Guide</a></li>
                            <li><strong>Google Analytics for Firebase:</strong> Aggregated anonymous engagement and retention statistics. <a class="external-link" href="https://firebase.google.com/support/privacy" target="_blank" rel="noopener noreferrer">Firebase Privacy Information</a></li>
                        </ul>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">5</span> Cookies and Local Storage</h2>
                        <p>Our applications store configuration preferences (such as dark/light theme, language selection, offline saved recipes, and controller button mappings) strictly within sandboxed device storage (SharedPreferences / SQLite). This data remains on your physical hardware and is deleted upon uninstalling the application.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">6</span> Children's Privacy (COPPA Compliance)</h2>
                        <p>Our applications do not knowingly collect personal identifiable information from children under the age of 13. If you are a parent or guardian and discover that a minor under your care has transmitted personal information to us without authorization, please notify us immediately so that we can take required corrective measures to delete such records.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">7</span> Data Security, Retention and Deletion Rights (GDPR / CCPA)</h2>
                        <p>Industry-standard technical safeguards, including TLS encryption and least-privilege configurations, are enforced across all services.</p>
                        <p><strong>Data Deletion Request:</strong> Any user has the absolute right to request the inspection, correction, or permanent erasure of any data associated with their usage. To initiate a deletion request, please contact <a class="external-link" href="mailto:<?php echo escape($contact_email); ?>"><?php echo escape($contact_email); ?></a>. Requests are fulfilled within 30 days without fee.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">8</span> Policy Modifications</h2>
                        <p>We may revise this Privacy Policy periodically to reflect technological updates, legal requirements, or feature enhancements. Updates will be indicated by the "Last Updated" date on this page.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">9</span> Contact Information</h2>
                        <div class="contact-box">
                            <div class="contact-grid">
                                <div class="contact-item">
                                    <div class="contact-label">Developer</div>
                                    <div class="contact-val"><?php echo escape($admin_name); ?></div>
                                </div>
                                <div class="contact-item">
                                    <div class="contact-label">Email</div>
                                    <div class="contact-val"><a href="mailto:<?php echo escape($contact_email); ?>"><?php echo escape($contact_email); ?></a></div>
                                </div>
                                <div class="contact-item">
                                    <div class="contact-label">Website</div>
                                    <div class="contact-val"><a href="<?php echo escape($site_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo escape($clean_host); ?></a></div>
                                </div>
                                <div class="contact-item">
                                    <div class="contact-label">Location</div>
                                    <div class="contact-val">Turkey</div>
                                </div>
                            </div>
                        </div>
                    </section>

                <?php else: ?>
                    <span class="policy-badge">Google Play ve Yasal Uyum Belgesi</span>
                    <h1 class="policy-title">Mobil Uygulamalar ve Projeler Gizlilik Politikası</h1>
                    
                    <div class="policy-meta">
                        <div><strong>Geliştirici:</strong> <?php echo escape($admin_name); ?></div>
                        <div><strong>Yürürlük Tarihi:</strong> 1 Ocak 2024</div>
                        <div><strong>Son Güncelleme:</strong> 4 Ekim 2026</div>
                    </div>

                    <div class="app-scope-box">
                        <div class="app-scope-title">Kapsam ve Geçerlilik</div>
                        <p>Bu Gizlilik Politikası; bağımsız yazılım geliştiricisi <strong><?php echo escape($admin_name); ?></strong> tarafından geliştirilen, Google Play Store ve diğer platformlarda yayınlanan tüm mobil uygulamalar, oyunlar ve bağlantılı dijital servisler için geçerlidir.</p>
                        
                        <?php if (!empty($active_privacy_projects)): ?>
                            <div style="margin-top: 10px; font-weight: 600; font-size: 0.9rem; color: var(--text-primary);">
                                Özel Gizlilik Sayfası Bulunan Uygulamalar:
                            </div>
                            <div class="app-tag-list">
                                <?php foreach ($active_privacy_projects as $p): ?>
                                    <a href="privacy.php?project=<?php echo escape($p['slug']); ?>&lang=tr" class="app-tag">
                                        <?php echo escape($p['title']); ?> &rarr;
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">1</span> Giriş ve Genel Bakış</h2>
                        <p>Kullanıcılarımızın gizliliği bizim için en yüksek önceliğe sahiptir. Bu gizlilik politikası, uygulamalarımızı kullandığınızda hangi bilgilerin işlendiğini, bu bilgilerin ne amaçla kullanıldığını ve kullanıcı haklarınızı açık, şeffaf ve anlaşılır bir şekilde açıklamaktadır.</p>
                        <p>Uygulamalarımızı cihazınıza yükleyerek ve kullanarak bu politikada belirtilen şartları kabul etmiş sayılırsınız.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">2</span> Toplanan Bilgiler ve Kullanım Amaçları</h2>
                        <p>Uygulamalarımızın temel felsefesi "veri minimizasyonu"dur. Yalnızca uygulamanın temel işlevlerini yerine getirebilmesi için teknik olarak zorunlu olan veriler işlenir.</p>
                        <ul>
                            <li><strong>Kişisel Bilgiler:</strong> Uygulamalarımız kullanıcı kaydı, e-posta doğrulama veya kimlik numarası gibi hassas kişisel verileri zorunlu kılmadıkça doğrudan talep etmez ve toplamaz.</li>
                            <li><strong>Cihaz ve Donanım Bilgileri:</strong> Uygulama kararlılığını sağlamak amacıyla cihaz modeli, işletim sistemi sürümü (Android/iOS), ekran çözünürlüğü ve dil tercihi gibi teknik donanım bilgileri işlenebilir.</li>
                            <li><strong>Hata ve Çökme Raporları (Crash Logs):</strong> Uygulama beklenmedik bir şekilde kapandığında, hatanın tespit edilip düzeltilmesi için anonim çökme yığın izleri (stack traces) kaydedilebilir. Bu veriler herhangi bir kişisel kimlik ile eşleştirilmez.</li>
                        </ul>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">3</span> Uygulama İzinleri ve Gerekçeleri</h2>
                        <p>Uygulamalarımız yalnızca sundukları işlevsellik için gerekli olan izinleri talep eder. Bu izinler kesinlikle kötüye kullanılmaz veya kullanıcı izni dışında arka planda çalıştırılmaz:</p>
                        
                        <div class="policy-table-wrapper">
                            <table class="policy-table">
                                <thead>
                                    <tr>
                                        <th>İzin Türü</th>
                                        <th>İlgili Uygulama / Kapsam</th>
                                        <th>Kullanım Amacı</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td><code>INTERNET</code> & <code>ACCESS_NETWORK_STATE</code></td>
                                        <td>Tüm Uygulamalar</td>
                                        <td>Ağ bağlantı durumunu kontrol etme, içerik güncelleme ve hata raporlama.</td>
                                    </tr>
                                    <tr>
                                        <td><code>BLUETOOTH</code> & <code>BLUETOOTH_CONNECT</code></td>
                                        <td>Bal Gamepad</td>
                                        <td>Mobil cihazı bilgisayar veya konsola sanal oyun kolu olarak bağlamak için yerel iletişim.</td>
                                    </tr>
                                    <tr>
                                        <td><code>ACCESS_WIFI_STATE</code></td>
                                        <td>Bal Gamepad</td>
                                        <td>Yerel Wi-Fi ağı üzerinden düşük gecikmeli UDP/TCP gamepad sinyali aktarımı.</td>
                                    </tr>
                                    <tr>
                                        <td><code>VIBRATE</code></td>
                                        <td>Bal Gamepad, Bal Tarifler</td>
                                        <td>Kullanıcı etkileşimlerinde haptik dokunsal geri bildirim ve titreşim sağlama.</td>
                                    </tr>
                                    <tr>
                                        <td><code>READ_EXTERNAL_STORAGE</code> / Medya</td>
                                        <td>Bal Tarifler, Yemek Sipariş</td>
                                        <td>Kullanıcının seçtiği tarif fotoğraflarını cihaz yerelinde görüntüleme ve önbellekleme.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">4</span> Üçüncü Taraf Kütüphaneler ve Servisler</h2>
                        <p>Uygulama performansını optimize etmek, altyapı hizmeti sağlamak ve isteğe bağlı reklam gösterimi için güvenilir üçüncü taraf servis sağlayıcılar kullanılabilir. Bu servis sağlayıcılar kendi gizlilik politikalarına tabidir:</p>
                        <ul>
                            <li><strong>Google Play Hizmetleri (Google Play Services):</strong> Temel Android API altyapısı ve uygulama güncellemeleri. <a class="external-link" href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Google Gizlilik Politikası</a></li>
                            <li><strong>Google AdMob:</strong> Uygulama içi banner, geçiş veya ödüllü reklam sunumu. <a class="external-link" href="https://support.google.com/admob/answer/6128543" target="_blank" rel="noopener noreferrer">AdMob Politikaları</a></li>
                            <li><strong>Google Analytics for Firebase:</strong> Anonim kullanım metrikleri ve oturum süreleri analizi. <a class="external-link" href="https://firebase.google.com/support/privacy" target="_blank" rel="noopener noreferrer">Firebase Gizlilik Bilgisi</a></li>
                        </ul>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">5</span> Çerezler ve Yerel Depolama (Local Storage)</h2>
                        <p>Mobil uygulamalarımızda kullanıcı deneyimini iyileştirmek için çevrimdışı önbellekleme (cache) ve yerel tercihler (örneğin tema tercihi, favori tarifler, gamepad tuş dizilimi ayarları) doğrudan cihazınızın yerel hafızasında saklanır. Bu veriler sunucularımıza iletilmez ve cihazdan uygulama kaldırıldığında otomatik olarak silinir.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">6</span> Çocukların Gizliliği (COPPA Uyum Beyanı)</h2>
                        <p>Uygulamalarımız 13 yaşın (veya ilgili ülkedeki yasal yaş sınırının) altındaki çocuklardan bilerek ve isteyerek kişisel kimlik bilgisi toplamamaktadır. Bir ebeveyn veya veli, çocuğunun izni olmadan bize kişisel bilgi verdiğini fark ederse, lütfen bizimle derhal iletişime geçsin. Bildirilen veriler sistemlerimizden ivedilikle silinecektir.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">7</span> Veri Güvenliği, Saklama ve Silme Hakları (GDPR / KVKK)</h2>
                        <p>Kullanıcılarımızın verilerini korumak amacıyla endüstri standardı güvenlik önlemleri uygulanmaktadır. Veri aktarımlarında TLS/HTTPS şifreleme protokolleri kullanılır.</p>
                        <p><strong>Veri Silme Talebi (Data Deletion Request):</strong> Kullanıcılar, sistemlerimizde tutulan herhangi bir bilginin silinmesini veya düzeltilmesini talep etme hakkına sahiptir. Veri silme taleplerinizi doğrudan <a class="external-link" href="mailto:<?php echo escape($contact_email); ?>"><?php echo escape($contact_email); ?></a> e-posta adresine iletebilirsiniz. Talebiniz en geç 30 gün içinde incelenip kalıcı olarak işleme alınacaktır.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">8</span> Politika Değişiklikleri ve Güncellemeler</h2>
                        <p>Bu Gizlilik Politikası, yeni yasal düzenlemeler veya uygulamalarımıza eklenen yeni özellikler doğrultusunda güncellenebilir. Herhangi bir değişiklik yapıldığında bu sayfadaki "Son Güncelleme" tarihi yenilenecektir.</p>
                    </section>

                    <section class="policy-section">
                        <h2 class="section-heading"><span class="num">9</span> İletişim Bilgileri</h2>
                        <div class="contact-box">
                            <div class="contact-grid">
                                <div class="contact-item">
                                    <div class="contact-label">Geliştirici</div>
                                    <div class="contact-val"><?php echo escape($admin_name); ?></div>
                                </div>
                                <div class="contact-item">
                                    <div class="contact-label">E-posta</div>
                                    <div class="contact-val"><a href="mailto:<?php echo escape($contact_email); ?>"><?php echo escape($contact_email); ?></a></div>
                                </div>
                                <div class="contact-item">
                                    <div class="contact-label">Web Sitesi</div>
                                    <div class="contact-val"><a href="<?php echo escape($site_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo escape($clean_host); ?></a></div>
                                </div>
                                <div class="contact-item">
                                    <div class="contact-label">Konum / Ülke</div>
                                    <div class="contact-val">Türkiye</div>
                                </div>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>
            <?php endif; ?>

        </main>

        <!-- Footer -->
        <footer class="footer-simple">
            <p>&copy; <?php echo date('Y'); ?> <?php echo escape($admin_name); ?>. <?php echo $lang === 'en' ? 'All Rights Reserved.' : 'Tüm Hakları Saklıdır.'; ?> | <a href="<?php echo escape($site_url); ?>/"><?php echo escape($clean_host); ?></a></p>
        </footer>

    </div>

    <!-- Theme & Dropdown Synchronization -->
    <script>
        (function() {
            var savedTheme = localStorage.getItem('theme');
            if (savedTheme === 'light') {
                document.documentElement.classList.add('light-theme');
                document.body.classList.add('light-theme');
            }
        })();

        function toggleTheme() {
            var isLight = document.documentElement.classList.toggle('light-theme');
            document.body.classList.toggle('light-theme', isLight);
            localStorage.setItem('theme', isLight ? 'light' : 'dark');
            var btnText = document.getElementById('themeBtnText');
            if (btnText) {
                var lang = '<?php echo $lang; ?>';
                if (lang === 'en') {
                    btnText.textContent = isLight ? 'Dark Theme' : 'Light Theme';
                } else {
                    btnText.textContent = isLight ? 'Karanlık Tema' : 'Aydınlık Tema';
                }
            }
        }

        function onProjectSelect(slug) {
            var currentLang = '<?php echo $lang; ?>';
            if (slug && slug.trim() !== '') {
                window.location.href = 'privacy.php?project=' + encodeURIComponent(slug) + '&lang=' + currentLang;
            } else {
                window.location.href = 'privacy.php?lang=' + currentLang;
            }
        }
    </script>
</body>
</html>
