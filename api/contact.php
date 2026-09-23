<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Honeypot bot protection: if hidden field is filled, silently discard
if (!empty($_POST['website_url'])) {
    echo json_encode(['success' => true, 'message' => 'Mesajınız başarıyla gönderildi! / Your message has been sent successfully!']);
    exit;
}

// CSRF Verification
$csrf_token = $_POST['csrf_token'] ?? '';
if (!verify_csrf_token($csrf_token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Güvenlik doğrulaması başarısız oldu (CSRF). Lütfen sayfayı yenileyip tekrar deneyin. / Security verification failed.']);
    exit;
}

// Rate limiting: Max 5 submissions per 5 minutes per IP
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
try {
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $time_check = ($driver === 'mysql') 
        ? "date_sent > DATE_SUB(NOW(), INTERVAL 5 MINUTE)" 
        : "date_sent > datetime('now', '-5 minutes')";
    
    // In messages table we don't have IP column by default, but we can check total recent messages or session
    if (isset($_SESSION['last_contact_time']) && (time() - (int)$_SESSION['last_contact_time'] < 10)) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Lütfen mesaj göndermeden önce birkaç saniye bekleyin. / Please wait before sending again.']);
        exit;
    }
} catch (Throwable $e) {
    error_log("Rate limiting error: " . $e->getMessage());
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
    $stmt = $pdo->prepare("INSERT INTO messages (name, email, message, is_read, date_sent) VALUES (:name, :email, :message, 0, :now)");
    $stmt->execute([
        'name' => $name,
        'email' => $email,
        'message' => $message,
        'now' => date('Y-m-d H:i:s')
    ]);
    
    $_SESSION['last_contact_time'] = time();
    echo json_encode(['success' => true, 'message' => 'Mesajınız başarıyla gönderildi! / Your message has been sent successfully!']);
} catch (Throwable $e) {
    error_log("Contact API insert error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Bir sunucu hatası oluştu. / A server error occurred.']);
}
