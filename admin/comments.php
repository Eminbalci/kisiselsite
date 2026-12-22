<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Force login
require_login();

$settings = get_settings($pdo);

$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Güvenlik doğrulaması başarısız (CSRF).';
    } else {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            $error_message = 'Gecersiz yorum ID.';
        } elseif ($action === 'approve') {
            try {
                $stmt = $pdo->prepare("UPDATE blog_comments SET is_approved = 1 WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $success_message = 'Yorum basariyla onaylandi ve yayina alindi.';
            } catch (Throwable $e) {
                error_log("Comment approve error: " . $e->getMessage());
                $error_message = 'Yorum onaylanirken bir hata olustu.';
            }
        } elseif ($action === 'unapprove') {
            try {
                $stmt = $pdo->prepare("UPDATE blog_comments SET is_approved = 0 WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $success_message = 'Yorum onayi kaldirildi.';
            } catch (Throwable $e) {
                error_log("Comment unapprove error: " . $e->getMessage());
                $error_message = 'Yorum guncellenirken bir hata olustu.';
            }
        } elseif ($action === 'delete') {
            try {
                $stmt = $pdo->prepare("DELETE FROM blog_comments WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $success_message = 'Yorum basariyla silindi.';
            } catch (Throwable $e) {
                error_log("Comment delete error: " . $e->getMessage());
                $error_message = 'Yorum silinirken bir hata olustu.';
            }
        }
    }
}

// Get all comments with blog post title
$stmt = $pdo->query("
    SELECT c.*, b.title as post_title, b.slug as post_slug 
    FROM blog_comments c 
    LEFT JOIN blog b ON c.post_id = b.id 
    ORDER BY c.date_added DESC
");
$comments = $stmt->fetchAll();

// Generate CSRF token
$token = generate_csrf_token();

$admin_page_title = 'Yorum Yönetimi';
$active_page = 'comments';
$extra_head_html = <<<'HTML'
<style>
    .comment-card {
        background: var(--bg-subtle);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-md);
        padding: 16px;
        margin-bottom: 14px;
        color: var(--text-primary);
    }
    .comment-card.pending {
        border-left: 3px solid var(--accent);
        background: var(--bg-main);
    }
    .comment-card.approved {
        border-left: 3px solid var(--success);
    }
    .comment-header {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 10px;
        font-size: 0.85rem;
        color: var(--text-muted);
    }
    .commenter-name {
        font-weight: 600;
        color: var(--text-primary);
        font-size: 1rem;
    }
    .comment-post-link {
        color: var(--accent);
        text-decoration: none;
        font-weight: 500;
    }
    .comment-post-link:hover {
        text-decoration: underline;
    }
    .comment-body {
        margin-bottom: 14px;
        line-height: 1.55;
        white-space: pre-wrap;
        color: var(--text-primary);
        word-break: break-word;
    }
    .comment-meta {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .badge-pending {
        background: var(--warning-soft, rgba(224, 162, 75, 0.15));
        color: var(--warning);
    }
    .badge-approved {
        background: var(--success-soft, rgba(69, 176, 127, 0.14));
        color: var(--success);
    }
</style>
HTML;
require __DIR__ . '/partials/header.php';
?>
<h2>Blog Yorumları</h2>
<p class="main-subtitle">Blog yazılarınıza gelen yorumları buradan onaylayabilir veya silebilirsiniz.</p>

<?php require __DIR__ . '/partials/alerts.php'; ?>

            <div class="card">
                <?php if (count($comments) === 0): ?>
                    <p class="empty-text">Henüz hiç yorum yapılmamış.</p>
                <?php else: ?>
                    <?php foreach ($comments as $comment): ?>
                        <div class="comment-card <?php echo $comment['is_approved'] == 0 ? 'pending' : 'approved'; ?>">
                            <div class="comment-header">
                                <div>
                                    <span class="commenter-name"><?php echo escape($comment['name']); ?></span>
                                    <span class="text-muted">(<?php echo escape($comment['email']); ?>)</span>
                                    yazı: 
                                    <?php if (!empty($comment['post_title'])): ?>
                                        <a href="../blog/<?php echo escape($comment['post_slug']); ?>" target="_blank" rel="noopener noreferrer" class="comment-post-link"><?php echo escape($comment['post_title']); ?></a>
                                    <?php else: ?>
                                        <span class="text-muted">Silinmiş Yazı</span>
                                    <?php endif; ?>
                                </div>
                                <div class="comment-meta">
                                    <span><?php echo date('d.m.Y H:i', strtotime($comment['date_added'])); ?></span>
                                    <?php if ($comment['is_approved'] == 1): ?>
                                        <span class="badge badge-approved">Onaylı</span>
                                    <?php else: ?>
                                        <span class="badge badge-pending">Onay Bekliyor</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="comment-body"><?php echo escape($comment['comment']); ?></div>
                            
                            <div class="action-buttons">
                                <?php if ($comment['is_approved'] == 0): ?>
                                    <form action="comments.php" method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="id" value="<?php echo (int)$comment['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-primary">Onayla</button>
                                    </form>
                                <?php else: ?>
                                    <form action="comments.php" method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                                        <input type="hidden" name="action" value="unapprove">
                                        <input type="hidden" name="id" value="<?php echo (int)$comment['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-secondary">Onayı Kaldır</button>
                                    </form>
                                <?php endif; ?>
                                
                                <form action="comments.php" method="POST" style="display: inline;" onsubmit="return confirm('Bu yorumu silmek istediğinize emin misiniz?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo (int)$comment['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Sil</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
<?php require __DIR__ . '/partials/footer.php'; ?>
