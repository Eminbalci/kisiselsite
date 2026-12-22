<?php
declare(strict_types=1);

// Prevent direct access
if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit();
}

require_once __DIR__ . '/security.php';

/**
 * Strip CR, LF, and NULL bytes to prevent email header injection.
 */
function sanitize_mail_header(string $value): string {
    return trim((string)preg_replace('/[\r\n\0]+/', ' ', $value));
}

/**
 * Encode UTF-8 header value per RFC 2047 (Base64).
 */
function encode_mime_header(string $value): string {
    $clean = sanitize_mail_header($value);
    if ($clean === '') {
        return '';
    }
    if (!preg_match('/[^\x20-\x7E]/', $clean)) {
        return $clean;
    }
    return '=?UTF-8?B?' . base64_encode($clean) . '?=';
}

/**
 * Minimal RFC 5321/5322 SMTP client supporting implicit SSL, STARTTLS, AUTH LOGIN/PLAIN,
 * and multipart/alternative UTF-8 HTML + plain-text messages.
 */
class PortfolioSmtpClient {
    private string $host;
    private int $port;
    private string $encryption;
    private string $username;
    private string $password;
    private int $timeout;
    /** @var resource|null */
    private $socket = null;

    public function __construct(
        string $host,
        int $port = 587,
        string $encryption = 'tls',
        string $username = '',
        string $password = '',
        int $timeout = 12
    ) {
        $this->host = trim($host);
        $this->port = $port > 0 ? $port : 587;
        $this->encryption = strtolower(trim($encryption));
        $this->username = trim($username);
        $this->password = $password;
        $this->timeout = $timeout;
    }

    /**
     * Send an email via SMTP.
     *
     * @return array{success: bool, error: string}
     */
    public function send(
        string $from_email,
        string $from_name,
        string $to_email,
        string $subject,
        string $html_body,
        string $text_body,
        string $reply_to = ''
    ): array {
        $from_email = sanitize_mail_header($from_email);
        $to_email = sanitize_mail_header($to_email);
        $reply_to = sanitize_mail_header($reply_to);

        if ($this->host === '') {
            return ['success' => false, 'error' => 'SMTP sunucu adresi bos.'];
        }
        if (!filter_var($from_email, FILTER_VALIDATE_EMAIL) || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Gecerli gonderici veya alici e-posta adresi bulunamadi.'];
        }

        try {
            $remote = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
            $context = stream_context_create([
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                ],
            ]);

            $errno = 0;
            $errstr = '';
            $sock = @stream_socket_client($remote, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
            if (!is_resource($sock)) {
                return ['success' => false, 'error' => "SMTP baglantisi kurulamadi ({$errno}): {$errstr}"];
            }
            $this->socket = $sock;
            stream_set_timeout($this->socket, $this->timeout);

            $this->expect([220]);
            $ehlo_host = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
            $this->command("EHLO {$ehlo_host}", [250]);

            if ($this->encryption === 'tls') {
                $this->command('STARTTLS', [220]);
                $crypto_method = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $crypto_method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                if (!@stream_socket_enable_crypto($this->socket, true, $crypto_method)) {
                    throw new RuntimeException('STARTTLS sifrelemesi baslatilamadi.');
                }
                $this->command("EHLO {$ehlo_host}", [250]);
            }

            if ($this->username !== '') {
                $this->command('AUTH LOGIN', [334]);
                $this->command(base64_encode($this->username), [334]);
                $this->command(base64_encode($this->password), [235]);
            }

            $this->command("MAIL FROM:<{$from_email}>", [250]);
            $this->command("RCPT TO:<{$to_email}>", [250, 251]);
            $this->command('DATA', [354]);

            $payload = build_mime_message($from_email, $from_name, $to_email, $subject, $html_body, $text_body, $reply_to, $ehlo_host);
            // Dot-stuff lines starting with "." per RFC 5321 Section 4.5.2
            $payload = (string)preg_replace('/^\./m', '..', $payload);
            fwrite($this->socket, $payload . "\r\n.\r\n");
            $this->expect([250]);

            $this->sendRaw('QUIT');
            $this->close();

            return ['success' => true, 'error' => ''];
        } catch (Throwable $e) {
            $this->close();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function sendRaw(string $line): void {
        if (is_resource($this->socket)) {
            fwrite($this->socket, $line . "\r\n");
        }
    }

    /**
     * @param list<int> $expected_codes
     */
    private function command(string $cmd, array $expected_codes): string {
        $this->sendRaw($cmd);
        return $this->expect($expected_codes);
    }

    /**
     * @param list<int> $expected_codes
     */
    private function expect(array $expected_codes): string {
        if (!is_resource($this->socket)) {
            throw new RuntimeException('SMTP baglantisi kesildi.');
        }
        $response = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int)substr($response, 0, 3);
        if (!in_array($code, $expected_codes, true)) {
            $clean_resp = trim(str_replace(["\r", "\n"], ' ', $response));
            throw new RuntimeException("SMTP hatasi ({$code}): " . mb_substr($clean_resp, 0, 220));
        }
        return $response;
    }

    private function close(): void {
        if (is_resource($this->socket)) {
            @fclose($this->socket);
        }
        $this->socket = null;
    }
}

/**
 * Build RFC 5322 multipart/alternative MIME email payload.
 */
function build_mime_message(
    string $from_email,
    string $from_name,
    string $to_email,
    string $subject,
    string $html_body,
    string $text_body,
    string $reply_to = '',
    string $domain = 'localhost'
): string {
    $boundary = 'bnd_' . bin2hex(random_bytes(12));
    $from_hdr = $from_name !== ''
        ? encode_mime_header($from_name) . " <{$from_email}>"
        : "<{$from_email}>";

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $from_hdr,
        'To: <' . $to_email . '>',
        'Subject: ' . encode_mime_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    if ($reply_to !== '' && filter_var($reply_to, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: <' . $reply_to . '>';
    }

    $body = implode("\r\n", $headers) . "\r\n\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text_body), 76, "\r\n") . "\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html_body), 76, "\r\n") . "\r\n"
        . "--{$boundary}--";

    return $body;
}

/**
 * Render clean responsive HTML email body matching the site design.
 *
 * @param list<array{label: string, value: string}> $fields
 */
function render_email_template(string $title, string $intro, array $fields, string $message_body = '', string $cta_url = '', string $cta_label = ''): string {
    $safe_title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safe_intro = htmlspecialchars($intro, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $rows = '';
    foreach ($fields as $f) {
        $k = htmlspecialchars($f['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $v = htmlspecialchars($f['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $rows .= '<tr>'
            . '<td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:13px;font-weight:600;width:130px;vertical-align:top;">' . $k . '</td>'
            . '<td style="padding:10px 12px;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;word-break:break-word;">' . $v . '</td>'
            . '</tr>';
    }

    $msg_block = '';
    if ($message_body !== '') {
        $safe_msg = nl2br(htmlspecialchars($message_body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $msg_block = '<div style="margin-top:20px;padding:18px;background:#F8F7F4;border:1px solid #E7E3DB;border-left:4px solid #C2572B;border-radius:8px;color:#141413;font-size:14px;line-height:1.65;">'
            . $safe_msg . '</div>';
    }

    $cta_block = '';
    if ($cta_url !== '' && $cta_label !== '') {
        $safe_url = htmlspecialchars($cta_url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safe_cta = htmlspecialchars($cta_label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $cta_block = '<div style="margin-top:24px;">'
            . '<a href="' . $safe_url . '" style="display:inline-block;padding:11px 22px;background:#0f172a;color:#ffffff;text-decoration:none;border-radius:8px;font-size:14px;font-weight:600;">'
            . $safe_cta . '</a></div>';
    }

    return '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
        . '<body style="margin:0;padding:24px;background:#F8F7F4;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">'
        . '<div style="max-width:600px;margin:0 auto;background:#FFFFFF;border:1px solid #E7E3DB;border-radius:14px;overflow:hidden;">'
        . '<div style="background:#0E0E0D;padding:24px 28px;border-bottom:3px solid #C2572B;">'
        . '<h1 style="margin:0;color:#F2EFE9;font-size:20px;font-weight:700;letter-spacing:-0.01em;">' . $safe_title . '</h1>'
        . '</div>'
        . '<div style="padding:28px;">'
        . '<p style="margin:0 0 18px;color:#57534E;font-size:14px;line-height:1.6;">' . $safe_intro . '</p>'
        . ($rows !== '' ? '<table style="width:100%;border-collapse:collapse;border:1px solid #E7E3DB;border-radius:8px;overflow:hidden;">' . $rows . '</table>' : '')
        . $msg_block
        . $cta_block
        . '</div>'
        . '<div style="padding:16px 28px;background:#EFECE6;border-top:1px solid #E7E3DB;color:#78716C;font-size:12px;">'
        . 'Bu e-posta web sitenizdeki otomatik bildirim sistemi tarafindan gonderilmistir.'
        . '</div></div></body></html>';
}

/**
 * Write an entry to mail_logs table.
 */
function log_mail_attempt(PDO $pdo, ?int $message_id, string $mail_type, string $recipient, string $subject, string $status, string $error = ''): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO mail_logs (message_id, mail_type, recipient, subject, status, error_message, created_at)
             VALUES (:message_id, :mail_type, :recipient, :subject, :status, :error, :now)"
        );
        $stmt->execute([
            'message_id' => $message_id,
            'mail_type' => mb_substr($mail_type, 0, 40),
            'recipient' => mb_substr($recipient, 0, 191),
            'subject' => mb_substr($subject, 0, 255),
            'status' => mb_substr($status, 0, 20),
            'error' => $error !== '' ? mb_substr($error, 0, 1000) : null,
            'now' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        error_log('Mail log write error: ' . $e->getMessage());
    }
}

/**
 * Core email dispatcher reading transport configuration from site settings.
 *
 * @param array<string, string> $settings
 * @return array{success: bool, status: string, error: string}
 */
function dispatch_site_email(
    PDO $pdo,
    array $settings,
    string $to_email,
    string $subject,
    string $html_body,
    string $text_body,
    string $reply_to = '',
    string $mail_type = 'contact',
    ?int $message_id = null,
    bool $ignore_enabled_flag = false
): array {
    $enabled = ($settings['mail_enabled'] ?? '0') === '1';
    if (!$enabled && !$ignore_enabled_flag) {
        log_mail_attempt($pdo, $message_id, $mail_type, $to_email, $subject, 'disabled', 'Otomatik e-posta sistemi kapali.');
        return ['success' => false, 'status' => 'disabled', 'error' => 'Otomatik e-posta sistemi kapali.'];
    }

    $transport = strtolower(trim($settings['mail_transport'] ?? 'smtp'));
    $from_email = trim($settings['mail_from_address'] ?? '');
    if ($from_email === '' || !filter_var($from_email, FILTER_VALIDATE_EMAIL)) {
        $from_email = trim($settings['smtp_username'] ?? $settings['email'] ?? '');
    }
    $from_name = trim($settings['mail_from_name'] ?? ($settings['admin_name'] ?? 'Portfolio'));
    $to_email = sanitize_mail_header($to_email);
    $reply_to = sanitize_mail_header($reply_to);

    if (!filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Gecersiz alici e-posta adresi.';
        log_mail_attempt($pdo, $message_id, $mail_type, $to_email, $subject, 'failed', $err);
        return ['success' => false, 'status' => 'failed', 'error' => $err];
    }

    if ($transport === 'mail') {
        if (!filter_var($from_email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Gecerli gonderici (From) e-posta adresi yapilandirilmamis.';
            log_mail_attempt($pdo, $message_id, $mail_type, $to_email, $subject, 'failed', $err);
            return ['success' => false, 'status' => 'failed', 'error' => $err];
        }
        $boundary = 'bnd_' . bin2hex(random_bytes(10));
        $headers = [
            'From: ' . encode_mime_header($from_name) . " <{$from_email}>",
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        if ($reply_to !== '' && filter_var($reply_to, FILTER_VALIDATE_EMAIL)) {
            $headers[] = 'Reply-To: <' . $reply_to . '>';
        }
        $body = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($text_body), 76, "\r\n") . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html_body), 76, "\r\n") . "\r\n"
            . "--{$boundary}--";

        $sent = @mail($to_email, encode_mime_header($subject), $body, implode("\r\n", $headers));
        if ($sent) {
            log_mail_attempt($pdo, $message_id, $mail_type, $to_email, $subject, 'sent', '');
            return ['success' => true, 'status' => 'sent', 'error' => ''];
        }
        $err = 'PHP mail() fonksiyonu gonderimi tamamlayamadi. SMTP modunu kullanmaniz onerilir.';
        log_mail_attempt($pdo, $message_id, $mail_type, $to_email, $subject, 'failed', $err);
        return ['success' => false, 'status' => 'failed', 'error' => $err];
    }

    // SMTP transport
    $smtp_host = trim($settings['smtp_host'] ?? '');
    $smtp_port = (int)($settings['smtp_port'] ?? 587);
    $smtp_encryption = trim($settings['smtp_encryption'] ?? 'tls');
    $smtp_user = trim($settings['smtp_username'] ?? '');
    $smtp_pass = decrypt_secret((string)($settings['smtp_password'] ?? ''));

    $client = new PortfolioSmtpClient($smtp_host, $smtp_port, $smtp_encryption, $smtp_user, $smtp_pass);
    $result = $client->send($from_email, $from_name, $to_email, $subject, $html_body, $text_body, $reply_to);

    if ($result['success']) {
        log_mail_attempt($pdo, $message_id, $mail_type, $to_email, $subject, 'sent', '');
        return ['success' => true, 'status' => 'sent', 'error' => ''];
    }

    log_mail_attempt($pdo, $message_id, $mail_type, $to_email, $subject, 'failed', $result['error']);
    return ['success' => false, 'status' => 'failed', 'error' => $result['error']];
}

/**
 * Send admin notification email for an incoming contact message, update messages table status,
 * and optionally send an auto-reply confirmation email to the visitor.
 *
 * @param array<string, string> $settings
 * @return array{success: bool, status: string, error: string}
 */
function send_contact_notification(
    PDO $pdo,
    array $settings,
    int $message_id,
    string $sender_name,
    string $sender_email,
    string $message_text,
    string $sender_ip,
    string $sent_at,
    string $site_url
): array {
    if (($settings['mail_notify_contact'] ?? '1') !== '1') {
        $result = ['success' => false, 'status' => 'disabled', 'error' => 'Iletisim bildirimi kapali.'];
    } else {
        $to_email = trim($settings['mail_to_address'] ?? '') ?: trim($settings['email'] ?? '');
        $prefix = trim($settings['mail_subject_prefix'] ?? '[Portfolio Iletisim]');
        $subject = sanitize_mail_header("{$prefix} Yeni Mesaj: {$sender_name}");
        $admin_url = rtrim($site_url, '/') . '/admin/messages.php';

        $html_body = render_email_template(
            'Yeni Iletisim Formu Mesaji',
            'Web sitenizdeki iletisim formundan yeni bir mesaj aldiniz.',
            [
                ['label' => 'Gonderen', 'value' => $sender_name],
                ['label' => 'E-posta', 'value' => $sender_email],
                ['label' => 'IP Adresi', 'value' => $sender_ip],
                ['label' => 'Tarih', 'value' => $sent_at],
            ],
            $message_text,
            $admin_url,
            'Gelen Kutusunu Ac'
        );

        $text_body = "Yeni Iletisim Formu Mesaji\n"
            . "-------------------------\n"
            . "Gonderen: {$sender_name}\n"
            . "E-posta: {$sender_email}\n"
            . "IP: {$sender_ip}\n"
            . "Tarih: {$sent_at}\n\n"
            . "Mesaj:\n{$message_text}\n\n"
            . "Yonetim Paneli: {$admin_url}\n";

        $result = dispatch_site_email(
            $pdo,
            $settings,
            $to_email,
            $subject,
            $html_body,
            $text_body,
            $sender_email,
            'contact',
            $message_id
        );
    }

    // Persist delivery status on messages record
    try {
        $upd = $pdo->prepare(
            "UPDATE messages SET email_status = :status, email_error = :err, email_sent_at = :sent_at WHERE id = :id"
        );
        $upd->execute([
            'status' => $result['status'],
            'err' => $result['success'] ? null : mb_substr($result['error'], 0, 1000),
            'sent_at' => $result['success'] ? date('Y-m-d H:i:s') : null,
            'id' => $message_id,
        ]);
    } catch (Throwable $e) {
        error_log('Update message email status failed: ' . $e->getMessage());
    }

    // Optional visitor auto-reply
    if (($settings['mail_enabled'] ?? '0') === '1' && ($settings['mail_auto_reply'] ?? '0') === '1' && $result['success']) {
        $owner_name = (string)($settings['admin_name'] ?? 'Site Sahibi');
        $reply_subject = trim($settings['mail_auto_reply_subject'] ?? '') ?: 'Mesajiniz alindi - ' . $owner_name;
        $reply_template = trim($settings['mail_auto_reply_body'] ?? '')
            ?: "Merhaba {name},\n\nMesajiniz basariyla ulasti. En kisa surede size donus yapacagim.\n\nTesekkurler,\n{$owner_name}";
        $reply_text = str_replace(['{name}', '{email}'], [$sender_name, $sender_email], $reply_template);

        $reply_html = render_email_template(
            'Mesajiniz Alindi',
            'Iletisime gectiginiz icin tesekkurler.',
            [['label' => 'Konu', 'value' => $reply_subject]],
            $reply_text,
            rtrim($site_url, '/'),
            'Siteye Don'
        );

        dispatch_site_email(
            $pdo,
            $settings,
            $sender_email,
            $reply_subject,
            $reply_html,
            $reply_text,
            trim($settings['email'] ?? ''),
            'auto_reply',
            $message_id
        );
    }

    return $result;
}

/**
 * Send admin notification for a new blog comment awaiting moderation.
 *
 * @param array<string, string> $settings
 * @return array{success: bool, status: string, error: string}
 */
function send_comment_notification(
    PDO $pdo,
    array $settings,
    string $post_title,
    string $commenter_name,
    string $commenter_email,
    string $comment_text,
    string $site_url
): array {
    if (($settings['mail_enabled'] ?? '0') !== '1' || ($settings['mail_notify_comments'] ?? '1') !== '1') {
        return ['success' => false, 'status' => 'disabled', 'error' => 'Yorum bildirimi kapali.'];
    }

    $to_email = trim($settings['mail_to_address'] ?? '') ?: trim($settings['email'] ?? '');
    $prefix = trim($settings['mail_subject_prefix'] ?? '[Portfolio Iletisim]');
    $subject = sanitize_mail_header("{$prefix} Yeni Blog Yorumu: {$post_title}");
    $admin_url = rtrim($site_url, '/') . '/admin/comments.php';

    $html_body = render_email_template(
        'Yeni Blog Yorumu (Onay Bekliyor)',
        'Blog yaziniza onay bekleyen yeni bir yorum birakildi.',
        [
            ['label' => 'Yazi', 'value' => $post_title],
            ['label' => 'Gonderen', 'value' => $commenter_name],
            ['label' => 'E-posta', 'value' => $commenter_email],
        ],
        $comment_text,
        $admin_url,
        'Yorumlari Incele'
    );

    $text_body = "Yeni Blog Yorumu (Onay Bekliyor)\n"
        . "Yazi: {$post_title}\n"
        . "Gonderen: {$commenter_name} ({$commenter_email})\n\n"
        . "{$comment_text}\n\n"
        . "Onay Ekrani: {$admin_url}\n";

    return dispatch_site_email(
        $pdo,
        $settings,
        $to_email,
        $subject,
        $html_body,
        $text_body,
        $commenter_email,
        'comment',
        null
    );
}
