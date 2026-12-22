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

$save_setting = static function (PDO $pdo, string $key, string $value): void {
    $chk = $pdo->prepare("SELECT setting_key FROM settings WHERE setting_key = :key");
    $chk->execute(['key' => $key]);
    if ($chk->fetch()) {
        $upd = $pdo->prepare("UPDATE settings SET setting_value = :value WHERE setting_key = :key");
        $upd->execute(['value' => $value, 'key' => $key]);
    } else {
        $ins = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)");
        $ins->execute(['key' => $key, 'value' => $value]);
    }
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Güvenlik doğrulaması başarısız (CSRF).';
    } elseif ($action === 'save_mail_settings') {
        $mail_enabled = isset($_POST['mail_enabled']) ? '1' : '0';
        $mail_transport = in_array($_POST['mail_transport'] ?? 'smtp', ['smtp', 'mail'], true) ? (string)$_POST['mail_transport'] : 'smtp';
        $smtp_host = trim((string)($_POST['smtp_host'] ?? ''));
        $smtp_port = max(1, min(65535, (int)($_POST['smtp_port'] ?? 587)));
        $smtp_encryption = in_array($_POST['smtp_encryption'] ?? 'tls', ['tls', 'ssl', 'none'], true) ? (string)$_POST['smtp_encryption'] : 'tls';
        $smtp_username = trim((string)($_POST['smtp_username'] ?? ''));
        $smtp_password_new = (string)($_POST['smtp_password'] ?? '');
        $mail_from_address = trim((string)($_POST['mail_from_address'] ?? ''));
        $mail_from_name = trim((string)($_POST['mail_from_name'] ?? ''));
        $mail_to_address = trim((string)($_POST['mail_to_address'] ?? ''));
        $mail_subject_prefix = trim((string)($_POST['mail_subject_prefix'] ?? '[Portfolio İletişim]'));
        $mail_notify_contact = isset($_POST['mail_notify_contact']) ? '1' : '0';
        $mail_notify_comments = isset($_POST['mail_notify_comments']) ? '1' : '0';
        $mail_auto_reply = isset($_POST['mail_auto_reply']) ? '1' : '0';
        $mail_auto_reply_subject = trim((string)($_POST['mail_auto_reply_subject'] ?? ''));
        $mail_auto_reply_body = trim((string)($_POST['mail_auto_reply_body'] ?? ''));

        if ($mail_to_address !== '' && !filter_var($mail_to_address, FILTER_VALIDATE_EMAIL)) {
            $error_message = 'Geçersiz alıcı e-posta adresi.';
        } elseif ($mail_from_address !== '' && !filter_var($mail_from_address, FILTER_VALIDATE_EMAIL)) {
            $error_message = 'Geçersiz gönderici (From) e-posta adresi.';
        } else {
            try {
                $pairs = [
                    'mail_enabled' => $mail_enabled,
                    'mail_transport' => $mail_transport,
                    'smtp_host' => $smtp_host,
                    'smtp_port' => (string)$smtp_port,
                    'smtp_encryption' => $smtp_encryption,
                    'smtp_username' => $smtp_username,
                    'mail_from_address' => $mail_from_address,
                    'mail_from_name' => $mail_from_name,
                    'mail_to_address' => $mail_to_address,
                    'mail_subject_prefix' => $mail_subject_prefix,
                    'mail_notify_contact' => $mail_notify_contact,
                    'mail_notify_comments' => $mail_notify_comments,
                    'mail_auto_reply' => $mail_auto_reply,
                    'mail_auto_reply_subject' => $mail_auto_reply_subject,
                    'mail_auto_reply_body' => $mail_auto_reply_body,
                ];
                foreach ($pairs as $k => $v) {
                    $save_setting($pdo, $k, $v);
                }
                if ($smtp_password_new !== '') {
                    $save_setting($pdo, 'smtp_password', encrypt_secret($smtp_password_new));
                } elseif (isset($_POST['clear_smtp_password'])) {
                    $save_setting($pdo, 'smtp_password', '');
                }
                $settings = get_settings($pdo);
                $success_message = 'E-posta bildirim ayarları kaydedildi.';
            } catch (Throwable $e) {
                error_log('Mail settings save error: ' . $e->getMessage());
                $error_message = 'Ayarlar kaydedilirken bir veritabanı hatası oluştu.';
            }
        }
    } elseif ($action === 'send_test_mail') {
        $test_to = trim((string)($_POST['test_recipient'] ?? ''));
        if ($test_to === '') {
            $test_to = trim($settings['mail_to_address'] ?? '') ?: trim($settings['email'] ?? '');
        }
        if (!filter_var($test_to, FILTER_VALIDATE_EMAIL)) {
            $error_message = 'Test için geçerli bir alıcı e-posta adresi girin.';
        } else {
            $html = render_email_template(
                'SMTP Test E-postası',
                'Bu mesaj otomatik e-posta bildirim sisteminizin doğru çalıştığını doğrulamak için gönderilmiştir.',
                [
                    ['label' => 'Sunucu', 'value' => (string)($settings['smtp_host'] ?? 'PHP mail()')],
                    ['label' => 'Port', 'value' => (string)($settings['smtp_port'] ?? '-')],
                    ['label' => 'Tarih', 'value' => date('d.m.Y H:i:s')],
                ],
                'Her şey yolunda! İletişim formundan gelen yeni mesajlar otomatik olarak bu adrese iletilecektir.'
            );
            $text = "SMTP Test E-postasi\nOtomatik bildirim sisteminiz basariyla calisiyor.\nTarih: " . date('d.m.Y H:i:s');
            $res = dispatch_site_email($pdo, $settings, $test_to, '[Test] Portfolio E-posta Doğrulama', $html, $text, '', 'test', null, true);
            if ($res['success']) {
                $success_message = 'Test e-postası başarıyla gönderildi: ' . $test_to;
            } else {
                $error_message = 'Test e-postası gönderilemedi: ' . $res['error'];
            }
        }
    } elseif ($action === 'clear_mail_logs') {
        try {
            $pdo->exec("DELETE FROM mail_logs");
            $success_message = 'E-posta gönderim günlükleri temizlendi.';
        } catch (Throwable $e) {
            error_log('Clear mail logs error: ' . $e->getMessage());
            $error_message = 'Günlükler temizlenemedi.';
        }
    }
}

$mail_logs = [];
try {
    $mail_logs = $pdo->query("SELECT * FROM mail_logs ORDER BY id DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable) {
    $mail_logs = [];
}

$token = generate_csrf_token();
$admin_page_title = 'E-posta (SMTP) Ayarları';
$active_page = 'mail';
require __DIR__ . '/partials/header.php';
?>
<h2>Otomatik E-posta Bildirim Sistemi</h2>
<p class="main-subtitle">İletişim formundan gelen mesajları ve blog yorumlarını otomatik olarak e-posta adresinize gönderin.</p>

<?php require __DIR__ . '/partials/alerts.php'; ?>

<div class="grid grid-2">
    <div class="card">
        <h3>SMTP & Bildirim Yapılandırması</h3>
        <form action="mail.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
            <input type="hidden" name="action" value="save_mail_settings">

            <div class="form-group" style="display:flex;align-items:center;gap:10px;padding:12px;background:var(--bg-subtle);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
                <input type="checkbox" id="mail_enabled" name="mail_enabled" value="1" <?php echo ($settings['mail_enabled'] ?? '0') === '1' ? 'checked' : ''; ?> style="width:auto;cursor:pointer;">
                <label for="mail_enabled" style="margin:0;cursor:pointer;color:var(--text-primary);">Otomatik E-posta Gönderimini Aktifleştir</label>
            </div>

            <div class="grid grid-2-eq" style="gap:12px;">
                <div class="form-group">
                    <label for="mail_transport">Gönderim Yöntemi</label>
                    <select id="mail_transport" name="mail_transport">
                        <option value="smtp" <?php echo ($settings['mail_transport'] ?? 'smtp') === 'smtp' ? 'selected' : ''; ?>>SMTP (Önerilen - Gmail / Yandex / cPanel)</option>
                        <option value="mail" <?php echo ($settings['mail_transport'] ?? 'smtp') === 'mail' ? 'selected' : ''; ?>>PHP mail()</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="mail_subject_prefix">Konu Ön Eki</label>
                    <input type="text" id="mail_subject_prefix" name="mail_subject_prefix" value="<?php echo escape($settings['mail_subject_prefix'] ?? '[Portfolio İletişim]'); ?>">
                </div>
            </div>

            <div class="grid grid-2-eq" style="gap:12px;">
                <div class="form-group">
                    <label for="smtp_host">SMTP Sunucusu (Host)</label>
                    <input type="text" id="smtp_host" name="smtp_host" value="<?php echo escape($settings['smtp_host'] ?? ''); ?>" placeholder="smtp.gmail.com">
                </div>
                <div class="grid grid-2-eq" style="gap:10px;">
                    <div class="form-group">
                        <label for="smtp_port">Port</label>
                        <input type="number" id="smtp_port" name="smtp_port" value="<?php echo escape($settings['smtp_port'] ?? '587'); ?>">
                    </div>
                    <div class="form-group">
                        <label for="smtp_encryption">Şifreleme</label>
                        <select id="smtp_encryption" name="smtp_encryption">
                            <option value="tls" <?php echo ($settings['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : ''; ?>>STARTTLS (587)</option>
                            <option value="ssl" <?php echo ($settings['smtp_encryption'] ?? 'tls') === 'ssl' ? 'selected' : ''; ?>>SSL/TLS (465)</option>
                            <option value="none" <?php echo ($settings['smtp_encryption'] ?? 'tls') === 'none' ? 'selected' : ''; ?>>Yok (25)</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="grid grid-2-eq" style="gap:12px;">
                <div class="form-group">
                    <label for="smtp_username">SMTP Kullanıcı Adı</label>
                    <input type="text" id="smtp_username" name="smtp_username" value="<?php echo escape($settings['smtp_username'] ?? ''); ?>" placeholder="siz@gmail.com" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="smtp_password">SMTP Şifresi / Uygulama Şifresi</label>
                    <input type="password" id="smtp_password" name="smtp_password" placeholder="<?php echo !empty($settings['smtp_password']) ? 'Kayıtlı (değiştirmek için yazın)' : 'Uygulama şifresi girin'; ?>" autocomplete="new-password">
                    <?php if (!empty($settings['smtp_password'])): ?>
                        <label style="display:flex;align-items:center;gap:6px;margin-top:6px;font-weight:400;font-size:0.78rem;">
                            <input type="checkbox" name="clear_smtp_password" value="1" style="width:auto;"> Kayıtlı şifreyi sil
                        </label>
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid grid-2-eq" style="gap:12px;">
                <div class="form-group">
                    <label for="mail_from_address">Gönderen E-posta (From)</label>
                    <input type="email" id="mail_from_address" name="mail_from_address" value="<?php echo escape($settings['mail_from_address'] ?? ($settings['email'] ?? '')); ?>">
                </div>
                <div class="form-group">
                    <label for="mail_from_name">Gönderen Adı</label>
                    <input type="text" id="mail_from_name" name="mail_from_name" value="<?php echo escape($settings['mail_from_name'] ?? ($settings['admin_name'] ?? 'Portfolio')); ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="mail_to_address">Bildirimlerin Gideceği E-posta (Alıcı)</label>
                <input type="email" id="mail_to_address" name="mail_to_address" value="<?php echo escape($settings['mail_to_address'] ?? ($settings['email'] ?? '')); ?>">
                <div class="form-hint">İletişim formundan ve yorumlardan gelen bildirimler bu adrese iletilir.</div>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:16px;margin:14px 0 18px;padding:12px;background:var(--bg-subtle);border:1px solid var(--border-color);border-radius:var(--radius-sm);">
                <label style="display:flex;align-items:center;gap:7px;font-size:0.84rem;cursor:pointer;">
                    <input type="checkbox" name="mail_notify_contact" value="1" <?php echo ($settings['mail_notify_contact'] ?? '1') === '1' ? 'checked' : ''; ?> style="width:auto;"> İletişim mesajı bildir
                </label>
                <label style="display:flex;align-items:center;gap:7px;font-size:0.84rem;cursor:pointer;">
                    <input type="checkbox" name="mail_notify_comments" value="1" <?php echo ($settings['mail_notify_comments'] ?? '1') === '1' ? 'checked' : ''; ?> style="width:auto;"> Blog yorumu bildir
                </label>
                <label style="display:flex;align-items:center;gap:7px;font-size:0.84rem;cursor:pointer;">
                    <input type="checkbox" name="mail_auto_reply" value="1" <?php echo ($settings['mail_auto_reply'] ?? '0') === '1' ? 'checked' : ''; ?> style="width:auto;"> Gönderene otomatik yanıt
                </label>
            </div>

            <div class="form-group">
                <label for="mail_auto_reply_subject">Otomatik Yanıt Konusu (Opsiyonel)</label>
                <input type="text" id="mail_auto_reply_subject" name="mail_auto_reply_subject" value="<?php echo escape($settings['mail_auto_reply_subject'] ?? ''); ?>" placeholder="Mesajınız alındı">
            </div>
            <div class="form-group">
                <label for="mail_auto_reply_body">Otomatik Yanıt Metni ({name} kullanabilirsiniz)</label>
                <textarea id="mail_auto_reply_body" name="mail_auto_reply_body" rows="3" placeholder="Merhaba {name}, mesajınız ulaştı. En kısa sürede dönüş yapacağım."><?php echo escape($settings['mail_auto_reply_body'] ?? ''); ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary">Ayarları Kaydet</button>
        </form>
    </div>

    <div class="flex-column gap-1">
        <div class="card">
            <h3>Test E-postası Gönder</h3>
            <p class="form-hint" style="margin-bottom:14px;">SMTP bağlantınızı ve şifrelemenizi anında test edin. (Şifreler AES-256-CBC ile şifrelenerek saklanır.)</p>
            <form action="mail.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="send_test_mail">
                <div class="form-group">
                    <label for="test_recipient">Test Alıcı Adresi</label>
                    <input type="email" id="test_recipient" name="test_recipient" value="<?php echo escape($settings['mail_to_address'] ?? ($settings['email'] ?? '')); ?>" required>
                </div>
                <button type="submit" class="btn btn-secondary btn-block">Test Gönder</button>
            </form>
        </div>

        <div class="card">
            <h3>Hızlı Kurulum İpuçları</h3>
            <div class="mini-list">
                <div class="mini-list-item"><span><strong>Gmail:</strong> smtp.gmail.com</span><span class="badge badge-muted">587 / TLS</span></div>
                <div class="mini-list-item"><span><strong>Yandex:</strong> smtp.yandex.com</span><span class="badge badge-muted">465 / SSL</span></div>
                <div class="mini-list-item"><span><strong>Outlook:</strong> smtp.office365.com</span><span class="badge badge-muted">587 / TLS</span></div>
                <div class="mini-list-item"><span><strong>cPanel:</strong> mail.domain.com</span><span class="badge badge-muted">465 / SSL</span></div>
            </div>
            <p class="form-hint" style="margin-top:10px;">Gmail ve Yandex için normal şifre yerine "Uygulama Şifresi" oluşturup girmeniz gerekir.</p>
        </div>
    </div>
</div>

<div class="card mt-1">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;flex-wrap:wrap;">
        <h3 style="margin:0;border:none;padding:0;">Son E-posta Gönderim Günlüğü</h3>
        <?php if (count($mail_logs) > 0): ?>
            <form action="mail.php" method="POST" onsubmit="return confirm('Tüm e-posta günlüklerini silmek istediğinize emin misiniz?');">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="clear_mail_logs">
                <button type="submit" class="btn btn-xs btn-danger-outline">Günlüğü Temizle</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Tarih</th>
                    <th>Tür</th>
                    <th>Alıcı</th>
                    <th>Konu</th>
                    <th>Durum</th>
                    <th>Hata / Detay</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($mail_logs) === 0): ?>
                    <tr><td colspan="6" class="empty-text">Henüz gönderim kaydı yok.</td></tr>
                <?php else: ?>
                    <?php foreach ($mail_logs as $log): ?>
                        <?php
                        $st = (string)$log['status'];
                        $bclass = $st === 'sent' ? 'badge-success' : ($st === 'failed' ? 'badge-danger' : 'badge-muted');
                        ?>
                        <tr>
                            <td style="white-space:nowrap;font-family:var(--font-mono);font-size:0.78rem;"><?php echo escape(date('d.m.Y H:i', strtotime((string)$log['created_at']))); ?></td>
                            <td><span class="badge badge-muted"><?php echo escape((string)$log['mail_type']); ?></span></td>
                            <td><?php echo escape((string)$log['recipient']); ?></td>
                            <td><?php echo escape((string)$log['subject']); ?></td>
                            <td><span class="badge <?php echo $bclass; ?>"><?php echo escape($st); ?></span></td>
                            <td style="font-size:0.8rem;color:var(--text-muted);max-width:260px;word-break:break-word;"><?php echo escape((string)($log['error_message'] ?? '-')); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
