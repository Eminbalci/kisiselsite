<?php
declare(strict_types=1);

require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/mailer.php';

$settings = get_settings($pdo);
$lang = get_lang();
log_page_view($pdo);

$site_url = get_site_url();
$post = null;

if (isset($_GET['slug'])) {
    $slug = trim((string)$_GET['slug']);
    $stmt = $pdo->prepare("SELECT * FROM blog WHERE slug = :slug");
    $stmt->execute(['slug' => $slug]);
    $post = $stmt->fetch();
}

if (!$post && isset($_GET['id'])) {
    $post_id = intval($_GET['id']);
    $stmt = $pdo->prepare("SELECT * FROM blog WHERE id = :id");
    $stmt->execute(['id' => $post_id]);
    $post = $stmt->fetch();
}

if (!$post) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_SESSION['viewed_blog_' . $post['id']])) {
    $stmt = $pdo->prepare("UPDATE blog SET views = views + 1 WHERE id = :id");
    $stmt->execute(['id' => $post['id']]);
    $_SESSION['viewed_blog_' . $post['id']] = true;
}

$title = ($lang === 'en' && !empty($post['title_en'])) ? $post['title_en'] : $post['title'];
$content = ($lang === 'en' && !empty($post['content_en'])) ? $post['content_en'] : $post['content'];

$comment_success = '';
$comment_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_comment'])) {
    $ip = get_client_ip();
    if (!empty($_POST['website_url'])) {
        log_security_event($pdo, 'honeypot_comment', 'low', 'Honeypot triggered on blog comment form.', $ip);
        $comment_success = __('Yorumunuz alındı. Onaylandıktan sonra yayınlanacaktır.', 'Your comment has been received. It will be published after approval.');
    } elseif (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        log_security_event($pdo, 'csrf_comment', 'medium', 'Invalid CSRF token on blog comment form.', $ip);
        $comment_error = __('Güvenlik doğrulaması başarısız (CSRF). Lütfen sayfayı yenileyip tekrar deneyin.', 'Security verification failed (CSRF). Please refresh and try again.');
    } elseif (isset($_POST['form_ts'], $_POST['form_sig']) && !verify_form_time_token($_POST['form_ts'], $_POST['form_sig'], 2, 14400)) {
        $comment_error = __('Lütfen yorum göndermeden önce birkaç saniye bekleyin veya sayfayı yenileyin.', 'Please wait a moment or refresh the page before submitting.');
    } elseif (isset($_SESSION['last_comment_time']) && (time() - (int)$_SESSION['last_comment_time'] < 30)) {
        $wait_secs = 30 - (time() - (int)$_SESSION['last_comment_time']);
        $comment_error = __('Lütfen yeni bir yorum yazmadan önce ' . $wait_secs . ' saniye bekleyin.', 'Please wait ' . $wait_secs . ' seconds before submitting another comment.');
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $comment = trim((string)($_POST['comment'] ?? ''));

        if ($name === '' || $email === '' || $comment === '') {
            $comment_error = __('Lütfen tüm alanları doldurun.', 'Please fill in all fields.');
        } elseif (mb_strlen($name) > 100 || mb_strlen($email) > 150 || mb_strlen($comment) > 3000) {
            $comment_error = __('Girdi izin verilen maksimum karakter sınırını aşıyor.', 'Input exceeds maximum allowed length.');
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $comment_error = __('Geçersiz e-posta adresi.', 'Invalid email address.');
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO blog_comments (post_id, name, email, comment, is_approved) VALUES (:post_id, :name, :email, :comment, 0)");
                $stmt->execute([
                    'post_id' => $post['id'],
                    'name' => $name,
                    'email' => $email,
                    'comment' => $comment
                ]);
                $_SESSION['last_comment_time'] = time();

                // Notify admin by email if enabled
                try {
                    send_comment_notification($pdo, $settings, (string)$post['title'], $name, $email, $comment, $site_url);
                } catch (Throwable $mailEx) {
                    error_log('Comment notification mail error: ' . $mailEx->getMessage());
                }

                $comment_success = __('Yorumunuz alındı. Onaylandıktan sonra yayınlanacaktır.', 'Your comment has been received. It will be published after approval.');
            } catch (Throwable $e) {
                error_log("Comment submission error: " . $e->getMessage());
                $comment_error = __('Yorum kaydedilirken bir hata oluştu. Lütfen daha sonra tekrar deneyiniz.', 'An error occurred while saving your comment. Please try again later.');
            }
        }
    }
}

$stmt_comments = $pdo->prepare("SELECT * FROM blog_comments WHERE post_id = :post_id AND is_approved = 1 ORDER BY date_added ASC");
$stmt_comments->execute(['post_id' => $post['id']]);
$comments_list = $stmt_comments->fetchAll();

$dark_primary = sanitize_hex_color($settings['theme_color'] ?? '#E07A4F', '#E07A4F');
$dark_secondary = sanitize_hex_color($settings['theme_secondary_color'] ?? '#EE8C62', '#EE8C62');
$light_primary = sanitize_hex_color($settings['theme_color_light'] ?? '#C2572B', '#C2572B');
$light_secondary = sanitize_hex_color($settings['theme_secondary_color_light'] ?? '#A34520', '#A34520');
$admin_name = (string)($settings['admin_name'] ?? 'Portfolio');
$logo_text = (string)($settings['logo_text'] ?? '');
$monogram = mb_strtoupper(mb_substr(trim($admin_name), 0, 1)) ?: 'P';
$canonical_url = $site_url . '/blog/' . urlencode((string)$post['slug']);
$form_time = generate_form_time_token();
?>
<!DOCTYPE html>
<html lang="<?php echo escape($lang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo escape($title); ?> | <?php echo escape(get_setting_lang($settings, 'site_title')); ?></title>
    <meta name="description" content="<?php echo escape(mb_strimwidth(strip_tags((string)$content), 0, 160, '...')); ?>">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?php echo escape($canonical_url); ?>">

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
    <meta property="og:url" content="<?php echo escape($canonical_url); ?>">
    <meta property="og:title" content="<?php echo escape($title); ?>">
    <meta property="og:description" content="<?php echo escape(mb_strimwidth(strip_tags((string)$content), 0, 160, '...')); ?>">
    <?php if (!empty($post['image_path'])): ?>
        <meta property="og:image" content="<?php echo escape($site_url); ?>/uploads/<?php echo escape($post['image_path']); ?>">
    <?php endif; ?>

    <link rel="stylesheet" href="<?php echo escape($site_url); ?>/style.css?v=<?php echo (int)@filemtime(__DIR__ . '/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.7.0/styles/atom-one-dark.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/github-markdown-css/5.2.0/github-markdown-dark.min.css">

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
    .blog-detail-img {
        width: 100%;
        max-height: 320px;
        object-fit: cover;
        border-radius: var(--radius-lg);
        margin-bottom: 24px;
        outline: 1px solid var(--img-outline);
        outline-offset: -1px;
    }
    .blog-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 14px;
        font-family: var(--font-mono);
        font-size: 0.78rem;
        color: var(--text-muted);
        margin-bottom: 12px;
    }
    .blog-title {
        font-size: clamp(1.7rem, 3vw, 2.3rem);
        font-weight: 800;
        margin-bottom: 24px;
        color: var(--text-primary);
        line-height: 1.2;
    }
    .share-section {
        margin: 32px 0 24px;
        padding-top: 20px;
        border-top: 1px solid var(--border-glass);
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }
    .share-btn {
        width: 38px;
        height: 38px;
        border-radius: var(--radius-sm);
        border: 1px solid var(--border-glass);
        background: var(--bg-surface);
        color: var(--text-secondary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        transition-property: color, border-color, transform;
        transition-duration: 160ms;
    }
    .share-btn:hover {
        color: var(--primary);
        border-color: var(--primary);
        transform: translateY(-2px);
    }
    .comments-section {
        margin-top: 36px;
        padding-top: 28px;
        border-top: 1px solid var(--border-glass);
    }
    .comment-item {
        background: var(--bg-surface);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-md);
        padding: 16px;
        margin-bottom: 12px;
    }
    .comment-meta-info {
        display: flex;
        justify-content: space-between;
        margin-bottom: 8px;
        font-size: 0.82rem;
        color: var(--text-muted);
    }
    .comment-author {
        font-weight: 700;
        color: var(--primary);
    }
    .comment-form-container {
        margin-top: 22px;
        background: var(--bg-surface);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-lg);
        padding: 22px;
    }
    .comment-form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
        margin-bottom: 14px;
    }
    .comment-input-group {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .comment-input-group label {
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--text-secondary);
    }
    .comment-input-group input,
    .comment-input-group textarea {
        background: var(--bg-elevated);
        border: 1px solid var(--border-glass);
        border-radius: var(--radius-sm);
        color: var(--text-color);
        padding: 10px 12px;
        font-family: inherit;
        font-size: 0.92rem;
    }
    .comment-input-group input:focus,
    .comment-input-group textarea:focus {
        outline: none;
        border-color: var(--primary);
    }
    @media (max-width: 600px) {
        .comment-form-grid {
            grid-template-columns: 1fr;
        }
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
                    <li><a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#blog"><?php echo __('Blog', 'Blog'); ?></a></li>
                    <li><a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#iletisim"><?php echo __('İletişim', 'Contact'); ?></a></li>
                </ul>
                <div class="nav-controls">
                    <div class="lang-switcher">
                        <a href="<?php echo escape($canonical_url); ?>?lang=tr" class="<?php echo $lang === 'tr' ? 'active' : ''; ?>">TR</a>
                        <a href="<?php echo escape($canonical_url); ?>?lang=en" class="<?php echo $lang === 'en' ? 'active' : ''; ?>">EN</a>
                    </div>
                    <button id="theme-toggle" class="theme-toggle-btn" aria-label="Tema Değiştir">
                        <span class="theme-toggle-icon"></span>
                    </button>
                </div>
            </div>
        </div>
    </nav>

    <main class="detail-container">
        <a href="<?php echo escape($site_url); ?>/?lang=<?php echo escape($lang); ?>#blog" class="back-link">
            <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
            <span><?php echo __('Yazılara Dön', 'Back to Posts'); ?></span>
        </a>

        <article class="detail-card">
            <?php if (!empty($post['image_path']) && file_exists('uploads/' . $post['image_path'])): ?>
                <img src="<?php echo escape($site_url); ?>/uploads/<?php echo escape($post['image_path']); ?>" alt="<?php echo escape($title); ?>" class="blog-detail-img" loading="lazy">
            <?php endif; ?>

            <div class="blog-meta">
                <span><?php echo date('d.m.Y', strtotime((string)$post['date_added'])); ?></span>
                <span><?php echo (int)$post['views']; ?> <?php echo __('görüntülenme', 'views'); ?></span>
            </div>

            <h1 class="blog-title"><?php echo escape($title); ?></h1>

            <div class="markdown-body" id="project-rendered-content"></div>
            <script type="text/plain" style="display:none;" id="project-markdown-source"><?php echo escape((string)($content ?? '')); ?></script>

            <?php
            $encoded_url = urlencode($canonical_url);
            $encoded_title = urlencode((string)$title);
            ?>
            <div class="share-section">
                <span style="font-size:0.86rem;font-weight:600;color:var(--text-secondary);"><?php echo __('Paylaş:', 'Share:'); ?></span>
                <a href="https://twitter.com/intent/tweet?text=<?php echo $encoded_title; ?>&url=<?php echo $encoded_url; ?>" target="_blank" rel="noopener noreferrer" class="share-btn" aria-label="X">
                    <svg class="icon-sm" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                </a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo $encoded_url; ?>" target="_blank" rel="noopener noreferrer" class="share-btn" aria-label="LinkedIn">
                    <svg class="icon-sm" viewBox="0 0 24 24" fill="currentColor"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452z"/></svg>
                </a>
                <a href="mailto:?subject=<?php echo $encoded_title; ?>&body=<?php echo $encoded_url; ?>" class="share-btn" aria-label="E-posta">
                    <svg class="icon-sm" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                </a>
            </div>

            <section class="comments-section" style="padding:28px 0 0;margin:28px 0 0;">
                <h2 style="font-size:1.25rem;font-weight:700;margin-bottom:16px;color:var(--text-primary);"><?php echo __('Yorumlar', 'Comments'); ?> (<?php echo count($comments_list); ?>)</h2>

                <?php if ($comment_success !== ''): ?>
                    <div class="alert alert-success"><?php echo escape($comment_success); ?></div>
                <?php endif; ?>
                <?php if ($comment_error !== ''): ?>
                    <div class="alert alert-error"><?php echo escape($comment_error); ?></div>
                <?php endif; ?>

                <?php if (count($comments_list) === 0): ?>
                    <p class="empty-text" style="text-align:left;padding:8px 0;"><?php echo __('Henüz yorum yapılmamış. İlk yorumu siz yapın.', 'No comments yet. Be the first to comment.'); ?></p>
                <?php else: ?>
                    <?php foreach ($comments_list as $c_item): ?>
                        <div class="comment-item">
                            <div class="comment-meta-info">
                                <span class="comment-author"><?php echo escape($c_item['name']); ?></span>
                                <span><?php echo date('d.m.Y H:i', strtotime((string)$c_item['date_added'])); ?></span>
                            </div>
                            <div style="color:var(--text-secondary);font-size:0.93rem;line-height:1.6;"><?php echo nl2br(escape($c_item['comment'])); ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="comment-form-container">
                    <h3 style="font-size:1.05rem;font-weight:700;margin-bottom:14px;color:var(--text-primary);"><?php echo __('Yorum Yapın', 'Leave a Comment'); ?></h3>
                    <form action="" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(generate_csrf_token()); ?>">
                        <input type="hidden" name="form_ts" value="<?php echo escape($form_time['ts']); ?>">
                        <input type="hidden" name="form_sig" value="<?php echo escape($form_time['sig']); ?>">
                        <div style="display:none;" aria-hidden="true">
                            <input type="text" name="website_url" tabindex="-1" autocomplete="off">
                        </div>
                        <div class="comment-form-grid">
                            <div class="comment-input-group">
                                <label for="c_name"><?php echo __('Ad Soyad', 'Name'); ?> *</label>
                                <input type="text" id="c_name" name="name" required maxlength="100">
                            </div>
                            <div class="comment-input-group">
                                <label for="c_email"><?php echo __('E-posta', 'Email'); ?> *</label>
                                <input type="email" id="c_email" name="email" required maxlength="150">
                            </div>
                        </div>
                        <div class="comment-input-group" style="margin-bottom:14px;">
                            <label for="c_comment"><?php echo __('Yorumunuz', 'Your Comment'); ?> *</label>
                            <textarea id="c_comment" name="comment" rows="4" required maxlength="3000"></textarea>
                        </div>
                        <button type="submit" name="submit_comment" class="btn btn-primary btn-sm"><?php echo __('Yorum Gönder', 'Submit Comment'); ?></button>
                    </form>
                </div>
            </section>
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
            const contentDiv = document.getElementById('project-rendered-content');
            if (mdSource && contentDiv) {
                const rawText = mdSource.textContent || "";
                if (typeof marked !== 'undefined' && typeof DOMPurify !== 'undefined') {
                    marked.setOptions({ breaks: true, gfm: true });
                    contentDiv.innerHTML = DOMPurify.sanitize(marked.parse(rawText));
                } else {
                    contentDiv.textContent = rawText;
                }
            }
        });
    </script>
    <script src="<?php echo escape($site_url); ?>/app.js?v=<?php echo (int)@filemtime(__DIR__ . '/app.js'); ?>"></script>
</body>
</html>
