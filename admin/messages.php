<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

require_login();

$settings = get_settings($pdo);
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $csrf_token = $_POST['csrf_token'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Güvenlik doğrulaması başarısız (CSRF).';
    } elseif ($id <= 0) {
        $error_message = 'Geçersiz mesaj ID.';
    } else {
        try {
            if ($action === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM messages WHERE id = :id");
                $stmt->execute(['id' => $id]);
                $success_message = $stmt->rowCount() > 0 ? 'Mesaj başarıyla silindi.' : 'Mesaj bulunamadı.';
            } elseif ($action === 'mark_read') {
                $stmt = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = :id");
                $stmt->execute(['id' => $id]);
            } elseif ($action === 'mark_unread') {
                $stmt = $pdo->prepare("UPDATE messages SET is_read = 0 WHERE id = :id");
                $stmt->execute(['id' => $id]);
            } elseif ($action === 'retry_email') {
                $stmt = $pdo->prepare("SELECT * FROM messages WHERE id = :id LIMIT 1");
                $stmt->execute(['id' => $id]);
                $msg = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$msg) {
                    $error_message = 'Mesaj bulunamadı.';
                } else {
                    $res = send_contact_notification(
                        $pdo,
                        $settings,
                        (int)$msg['id'],
                        (string)$msg['name'],
                        (string)$msg['email'],
                        (string)$msg['message'],
                        (string)($msg['ip_address'] ?? '-'),
                        (string)$msg['date_sent'],
                        get_site_url()
                    );
                    if ($res['success']) {
                        $success_message = 'Bildirim e-postası başarıyla gönderildi.';
                    } else {
                        $error_message = 'E-posta gönderilemedi: ' . $res['error'];
                    }
                }
            }
        } catch (Throwable $e) {
            error_log("Messages action error: " . $e->getMessage());
            $error_message = 'İşlem sırasında bir hata oluştu.';
        }
    }
}

$filter = (string)($_GET['filter'] ?? 'all');
if ($filter === 'unread') {
    $messages = $pdo->query("SELECT * FROM messages WHERE is_read = 0 ORDER BY date_sent DESC")->fetchAll(PDO::FETCH_ASSOC);
} elseif ($filter === 'read') {
    $messages = $pdo->query("SELECT * FROM messages WHERE is_read = 1 ORDER BY date_sent DESC")->fetchAll(PDO::FETCH_ASSOC);
} else {
    $filter = 'all';
    $messages = $pdo->query("SELECT * FROM messages ORDER BY date_sent DESC")->fetchAll(PDO::FETCH_ASSOC);
}

$token = generate_csrf_token();
$admin_page_title = 'Gelen Kutusu';
$active_page = 'messages';
require __DIR__ . '/partials/header.php';
?>
<h2>Gelen Kutusu</h2>
<p class="main-subtitle">İletişim formundan gelen mesajları filtreleyin, yanıtlayın veya bildirim e-postasını yeniden gönderin.</p>

<?php require __DIR__ . '/partials/alerts.php'; ?>

<div class="admin-tabs">
    <a href="messages.php?filter=all" class="admin-tab-btn <?php echo $filter === 'all' ? 'active' : ''; ?>" style="text-decoration:none;">Tümü</a>
    <a href="messages.php?filter=unread" class="admin-tab-btn <?php echo $filter === 'unread' ? 'active' : ''; ?>" style="text-decoration:none;">Okunmamış</a>
    <a href="messages.php?filter=read" class="admin-tab-btn <?php echo $filter === 'read' ? 'active' : ''; ?>" style="text-decoration:none;">Okunmuş</a>
</div>

<div class="card">
    <?php if (count($messages) === 0): ?>
        <div class="alert alert-info" style="margin:0;">Bu filtrede mesaj bulunmuyor.</div>
    <?php else: ?>
        <?php foreach ($messages as $msg): ?>
            <?php
            $mail_status = (string)($msg['email_status'] ?? 'pending');
            $mail_badge = $mail_status === 'sent' ? 'badge-success' : ($mail_status === 'failed' ? 'badge-danger' : 'badge-muted');
            $mail_label = $mail_status === 'sent' ? 'Mail Gönderildi' : ($mail_status === 'failed' ? 'Mail Hatası' : ($mail_status === 'disabled' ? 'Mail Kapalı' : 'Mail Bekliyor'));
            ?>
            <div class="msg-card <?php echo (int)$msg['is_read'] === 0 ? 'unread' : ''; ?>">
                <div class="msg-header">
                    <div>
                        <span class="msg-sender"><?php echo escape((string)$msg['name']); ?></span>
                        <a href="mailto:<?php echo escape((string)$msg['email']); ?>" style="color:var(--accent);text-decoration:none;"><?php echo escape((string)$msg['email']); ?></a>
                        <?php if (!empty($msg['ip_address'])): ?>
                            <span style="font-family:var(--font-mono);font-size:0.74rem;margin-left:8px;">IP: <?php echo escape((string)$msg['ip_address']); ?></span>
                        <?php endif; ?>
                    </div>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <span class="badge <?php echo $mail_badge; ?>" title="<?php echo escape((string)($msg['email_error'] ?? '')); ?>"><?php echo escape($mail_label); ?></span>
                        <span style="font-family:var(--font-mono);font-size:0.76rem;"><?php echo escape(date('d.m.Y H:i', strtotime((string)$msg['date_sent']))); ?></span>
                    </div>
                </div>
                <div class="msg-body"><?php echo escape((string)$msg['message']); ?></div>
                <?php if ($mail_status === 'failed' && !empty($msg['email_error'])): ?>
                    <div style="font-size:0.78rem;color:var(--error);margin-bottom:10px;">Hata: <?php echo escape((string)$msg['email_error']); ?></div>
                <?php endif; ?>
                <div class="action-buttons">
                    <?php if ((int)$msg['is_read'] === 0): ?>
                        <form action="messages.php?filter=<?php echo escape($filter); ?>" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                            <input type="hidden" name="action" value="mark_read">
                            <input type="hidden" name="id" value="<?php echo (int)$msg['id']; ?>">
                            <button type="submit" class="btn btn-xs btn-primary">Okundu İşaretle</button>
                        </form>
                    <?php else: ?>
                        <form action="messages.php?filter=<?php echo escape($filter); ?>" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                            <input type="hidden" name="action" value="mark_unread">
                            <input type="hidden" name="id" value="<?php echo (int)$msg['id']; ?>">
                            <button type="submit" class="btn btn-xs btn-secondary">Okunmadı Yap</button>
                        </form>
                    <?php endif; ?>

                    <a href="mailto:<?php echo escape((string)$msg['email']); ?>?subject=<?php echo urlencode('Re: Portfolio Mesajınız'); ?>" class="btn btn-xs btn-secondary">Yanıtla</a>

                    <form action="messages.php?filter=<?php echo escape($filter); ?>" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                        <input type="hidden" name="action" value="retry_email">
                        <input type="hidden" name="id" value="<?php echo (int)$msg['id']; ?>">
                        <button type="submit" class="btn btn-xs btn-primary-outline">E-postayı Tekrar Gönder</button>
                    </form>

                    <form action="messages.php?filter=<?php echo escape($filter); ?>" method="POST" onsubmit="return confirm('Bu mesajı silmek istediğinize emin misiniz?');">
                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo (int)$msg['id']; ?>">
                        <button type="submit" class="btn btn-xs btn-danger">Sil</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
