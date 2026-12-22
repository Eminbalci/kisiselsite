<?php
declare(strict_types=1);

if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit();
}

$active_page = $active_page ?? 'dashboard';
$brand_name = (string)($settings['admin_name'] ?? 'Portfolio');
$brand_mark = mb_strtoupper(mb_substr(trim($brand_name), 0, 1)) ?: 'P';
$nav_items = [
    ['id' => 'dashboard', 'href' => 'index.php', 'label' => 'Genel Ayarlar', 'icon' => 'dashboard', 'badge' => 0],
    ['id' => 'portfolio', 'href' => 'portfolio.php', 'label' => 'Portföy', 'icon' => 'portfolio', 'badge' => 0],
    ['id' => 'skills', 'href' => 'skills.php', 'label' => 'Yetenekler', 'icon' => 'skills', 'badge' => 0],
    ['id' => 'blog', 'href' => 'blog.php', 'label' => 'Blog', 'icon' => 'blog', 'badge' => 0],
    ['id' => 'comments', 'href' => 'comments.php', 'label' => 'Yorumlar', 'icon' => 'comments', 'badge' => $nav_pending_comments ?? 0],
    ['id' => 'timeline', 'href' => 'timeline.php', 'label' => 'Zaman Çizelgesi', 'icon' => 'timeline', 'badge' => 0],
    ['id' => 'certificates', 'href' => 'certificates.php', 'label' => 'Sertifikalar', 'icon' => 'certificates', 'badge' => 0],
    ['id' => 'references', 'href' => 'references.php', 'label' => 'Referanslar', 'icon' => 'references', 'badge' => 0],
    ['id' => 'messages', 'href' => 'messages.php', 'label' => 'Gelen Kutusu', 'icon' => 'messages', 'badge' => $nav_unread_messages ?? 0],
];
$sys_items = [
    ['id' => 'mail', 'href' => 'mail.php', 'label' => 'E-posta (SMTP)', 'icon' => 'mail'],
    ['id' => 'security', 'href' => 'security.php', 'label' => 'Güvenlik', 'icon' => 'shield'],
];
?>
<aside class="admin-sidebar" id="admin-sidebar">
    <a href="index.php" class="sidebar-brand">
        <span class="sidebar-brand-mark"><?php echo escape($brand_mark); ?></span>
        <span class="sidebar-brand-text">
            <strong>Portföy Admin</strong>
            <small>Yönetim Merkezi</small>
        </span>
    </a>

    <nav class="admin-nav">
        <div class="nav-section-label">İçerik</div>
        <?php foreach ($nav_items as $item): ?>
            <a href="<?php echo escape($item['href']); ?>" class="nav-item <?php echo $active_page === $item['id'] ? 'active' : ''; ?>">
                <?php echo admin_icon($item['icon']); ?>
                <span class="nav-label"><?php echo escape($item['label']); ?></span>
                <?php if ($item['badge'] > 0): ?>
                    <span class="nav-badge"><?php echo (int)$item['badge']; ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <div class="nav-section-label">Sistem</div>
        <?php foreach ($sys_items as $item): ?>
            <a href="<?php echo escape($item['href']); ?>" class="nav-item <?php echo $active_page === $item['id'] ? 'active' : ''; ?>">
                <?php echo admin_icon($item['icon']); ?>
                <span class="nav-label"><?php echo escape($item['label']); ?></span>
            </a>
        <?php endforeach; ?>

        <div class="nav-divider"></div>
        <a href="../index.php" target="_blank" rel="noopener noreferrer" class="nav-item">
            <?php echo admin_icon('globe'); ?>
            <span class="nav-label">Siteyi Görüntüle</span>
        </a>
        <a href="../llms.txt" target="_blank" rel="noopener noreferrer" class="nav-item">
            <?php echo admin_icon('file'); ?>
            <span class="nav-label">llms.txt</span>
        </a>
        <a href="../cv.php?lang=tr" target="_blank" rel="noopener noreferrer" class="nav-item">
            <?php echo admin_icon('file'); ?>
            <span class="nav-label">CV İndir (TR)</span>
        </a>
        <a href="../cv.php?lang=en" target="_blank" rel="noopener noreferrer" class="nav-item">
            <?php echo admin_icon('file'); ?>
            <span class="nav-label">CV İndir (EN)</span>
        </a>
    </nav>
</aside>
<div class="sidebar-backdrop" id="sidebar-backdrop"></div>
