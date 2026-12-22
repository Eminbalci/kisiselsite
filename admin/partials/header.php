<?php
declare(strict_types=1);

if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit();
}

require_once __DIR__ . '/icons.php';

$admin_page_title = $admin_page_title ?? 'Yönetim Paneli';
$active_page = $active_page ?? 'dashboard';
$extra_head_html = $extra_head_html ?? '';
$csrf_logout = urlencode(generate_csrf_token());
$site_lang = get_lang();

// Live unread/pending badge counters for sidebar
$nav_unread_messages = 0;
$nav_pending_comments = 0;
if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $nav_unread_messages = (int)$pdo->query("SELECT COUNT(*) FROM messages WHERE is_read = 0")->fetchColumn();
    } catch (Throwable) {
        $nav_unread_messages = 0;
    }
    try {
        $nav_pending_comments = (int)$pdo->query("SELECT COUNT(*) FROM blog_comments WHERE is_approved = 0")->fetchColumn();
    } catch (Throwable) {
        $nav_pending_comments = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo escape($site_lang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($admin_page_title); ?> | Admin Panel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="../admin-style.css?v=<?php echo (int)@filemtime(__DIR__ . '/../../admin-style.css'); ?>">
    <?php if (!empty($settings['site_favicon']) && file_exists(__DIR__ . '/../../uploads/' . $settings['site_favicon'])): ?>
        <?php
        $fav_path = __DIR__ . '/../../uploads/' . $settings['site_favicon'];
        $fav_ver = (int)@filemtime($fav_path);
        $fav_ext = strtolower((string)pathinfo($settings['site_favicon'], PATHINFO_EXTENSION));
        $fav_type = $fav_ext === 'ico' ? 'image/x-icon' : 'image/' . ($fav_ext === 'jpg' ? 'jpeg' : $fav_ext);
        ?>
        <link rel="icon" type="<?php echo escape($fav_type); ?>" href="../uploads/<?php echo escape($settings['site_favicon']); ?>?v=<?php echo $fav_ver; ?>">
        <link rel="shortcut icon" type="<?php echo escape($fav_type); ?>" href="../uploads/<?php echo escape($settings['site_favicon']); ?>?v=<?php echo $fav_ver; ?>">
    <?php endif; ?>
    <script>
        if (localStorage.getItem('admin_theme') === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    </script>
    <?php echo $extra_head_html; ?>
</head>
<body class="admin-body">
    <div class="admin-shell">
        <?php require __DIR__ . '/sidebar.php'; ?>
        <div class="admin-content-wrap">
            <header class="admin-topbar">
                <div class="topbar-left">
                    <button type="button" id="admin-menu-btn" class="admin-icon-btn mobile-only" aria-label="Menü">
                        <?php echo admin_icon('menu', 'btn-svg'); ?>
                    </button>
                    <h1 class="topbar-title"><?php echo escape($admin_page_title); ?></h1>
                </div>
                <div class="user-info">
                    <button type="button" id="admin-theme-btn" class="admin-icon-btn" title="Tema Değiştir" aria-label="Tema Değiştir">
                        <?php echo admin_icon('sun', 'btn-svg theme-icon-light'); ?>
                        <?php echo admin_icon('moon', 'btn-svg theme-icon-dark'); ?>
                    </button>
                    <span class="user-greeting"><strong><?php echo escape((string)($_SESSION['admin_username'] ?? 'admin')); ?></strong></span>
                    <a href="logout.php?csrf=<?php echo $csrf_logout; ?>" class="btn btn-sm btn-danger-outline" title="Çıkış Yap">
                        <?php echo admin_icon('logout', 'btn-svg'); ?>
                        <span class="hide-mobile">Çıkış Yap</span>
                    </a>
                </div>
            </header>
            <main class="admin-main">
