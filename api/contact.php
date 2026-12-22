<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/mailer.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Client IP detection (anti-spoofing)
$ip = get_client_ip();

// Honeypot bot protection: if hidden field is filled, silently discard
if (!empty($_POST['website_url'])) {
    log_security_event($pdo, 'honeypot_contact', 'low', 'Honeypot field triggered on contact form.', $ip);
    echo json_encode(['success' => true, 'message' => 'Mesajınız başarıyla gönderildi! / Your message has been sent successfully!']);
    exit;
}

// CSRF Verification
$csrf_token = $_POST['csrf_token'] ?? '';
if (!verify_csrf_token($csrf_token)) {
    log_security_event($pdo, 'csrf_contact', 'medium', 'Invalid CSRF token on contact form.', $ip);
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Güvenlik doğrulaması başarısız oldu (CSRF). Lütfen sayfayı yenileyip tekrar deneyin. / Security verification failed.']);
    exit;
}

// HMAC Form Timing Anti-Bot Check (if fields are provided, verify they are valid and >= 2s old)
if (isset($_POST['form_ts']) || isset($_POST['form_sig'])) {
    if (!verify_form_time_token($_POST['form_ts'] ?? '', $_POST['form_sig'] ?? '', 2, 14400)) {
        log_security_event($pdo, 'bot_timing_contact', 'low', 'Contact form submitted too fast or with invalid timing signature.', $ip);
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Lütfen formu göndermeden önce birkaç saniye bekleyin veya sayfayı yenileyin. / Please wait a moment or refresh the page.']);
        exit;
    }
}

// Rate limiting Layer 1: Fast session cooldown check (60 seconds)
if (isset($_SESSION['last_contact_time']) && (time() - (int)$_SESSION['last_contact_time'] < 60)) {
    $session_retry = max(1, 60 - (time() - (int)$_SESSION['last_contact_time']));
    http_response_code(429);
    header('Retry-After: ' . $session_retry);
    echo json_encode([
        'success' => false,
        'retry_after' => $session_retry,
        'message' => "Lütfen yeni bir mesaj göndermeden önce {$session_retry} saniye bekleyin. / Please wait {$session_retry} seconds before sending another message."
    ]);
    exit;
}

// Rate limiting Layer 2: Persistent database IP rate limiting (60s cooldown, max 5 per hour)
$rate_limit = check_contact_rate_limit($pdo, $ip, 60, 5);
if (!$rate_limit['allowed']) {
    $retry_after = $rate_limit['retry_after'];
    http_response_code(429);
    header('Retry-After: ' . $retry_after);

    if ($rate_limit['reason'] === 'hourly_limit') {
        $minutes = (int)ceil($retry_after / 60);
        log_security_event($pdo, 'contact_rate_limit', 'medium', 'Hourly contact form limit reached.', $ip);
        $msg = "Mesaj gönderme sınırına ulaştınız (1 saatte en fazla 5 mesaj). Lütfen {$minutes} dakika sonra tekrar deneyin. / You have reached the message limit (max 5 per hour). Please try again in {$minutes} minutes.";
    } else {
        $msg = "Lütfen yeni bir mesaj göndermeden önce {$retry_after} saniye bekleyin. / Please wait {$retry_after} seconds before sending another message.";
    }

    echo json_encode([
        'success' => false,
        'retry_after' => $retry_after,
        'message' => $msg
    ]);
    exit;
}

$name = trim((string)($_POST['name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));

if ($name === '' || $email === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Lütfen tüm alanları doldurun. / Please fill in all fields.']);
    exit;
}

if (mb_strlen($name) > 100 || mb_strlen($email) > 150 || mb_strlen($message) > 5000) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Girdi izin verilen maksimum karakter sınırını aşıyor. / Input length exceeds maximum limit.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Geçersiz e-posta adresi. / Invalid email address.']);
    exit;
}

try {
    $now = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        "INSERT INTO messages (name, email, message, is_read, ip_address, email_status, date_sent)
         VALUES (:name, :email, :message, 0, :ip, 'pending', :now)"
    );
    $stmt->execute([
        'name' => $name,
        'email' => $email,
        'message' => $message,
        'ip' => $ip,
        'now' => $now
    ]);
    $message_id = (int)$pdo->lastInsertId();

    $_SESSION['last_contact_time'] = time();

    // Trigger automatic email notification (non-blocking: failure never breaks visitor submission)
    try {
        $settings = get_settings($pdo);
        $site_url = get_site_url();
        send_contact_notification($pdo, $settings, $message_id, $name, $email, $message, $ip, $now, $site_url);
    } catch (Throwable $mailEx) {
        error_log("Contact notification email error: " . $mailEx->getMessage());
    }

    echo json_encode(['success' => true, 'message' => 'Mesajınız başarıyla gönderildi! / Your message has been sent successfully!']);
} catch (Throwable $e) {
    error_log("Contact API insert error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Bir sunucu hatası oluştu. / A server error occurred.']);
}
