<?php
declare(strict_types=1);

// Prevent direct access
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) {
    header("HTTP/1.1 404 Not Found");
    exit();
}

/**
 * Initialize session with hardened security settings
 */
function init_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.use_only_cookies', '1');

        $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $is_https,
            'httponly' => true,
            'samesite' => 'Strict'
        ]);

        session_name('Secure_PortfolioSession');
        session_start();
    }
}

// Start secure session
init_session();

/**
 * Safely extract and validate client IP address, preventing header spoofing
 */
if (!function_exists('get_client_ip')) {
    function get_client_ip(): string {
        $remote_addr = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        if (filter_var($remote_addr, FILTER_VALIDATE_IP)) {
            return $remote_addr;
        }
        return '127.0.0.1';
    }
}

// Session Hijacking and Expiration Protection for Admin
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    $remote_ip = get_client_ip();
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'UnknownAgent';
    
    // Subnet mask for IPv4 (first 2 octets) or IPv6 prefix to handle mobile IP roaming smoothly
    $ip_parts = explode('.', $remote_ip);
    $ip_prefix = (count($ip_parts) === 4) ? $ip_parts[0] . '.' . $ip_parts[1] : substr($remote_ip, 0, 19);
    $fingerprint = hash('sha256', $ip_prefix . '|' . $user_agent);

    if (!isset($_SESSION['user_fingerprint'])) {
        $_SESSION['user_fingerprint'] = $fingerprint;
    } elseif (!hash_equals((string)$_SESSION['user_fingerprint'], $fingerprint)) {
        // Fingerprint mismatch - possible hijacking
        session_unset();
        session_destroy();
        $script_dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
        header("Location: " . $script_dir . "/login.php?error=session_invalid");
        exit();
    }

    // Inactivity timeout: 30 minutes (1800 seconds)
    if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity'] > 1800)) {
        session_unset();
        session_destroy();
        $script_dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
        header("Location: " . $script_dir . "/login.php?error=session_timeout");
        exit();
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Check if current session belongs to an authenticated administrator
 */
function is_logged_in(): bool {
    return isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
}

/**
 * Enforce authentication for admin pages
 */
function require_login(): void {
    if (!is_logged_in()) {
        $script_dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
        header("Location: " . $script_dir . "/login.php");
        exit();
    }
}

/**
 * Generate cryptographically secure CSRF token
 */
function generate_csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

/**
 * Timing-safe CSRF token verification
 */
function verify_csrf_token(mixed $token): bool {
    if (!is_string($token) || empty($token)) {
        return false;
    }
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Persistent IP-based rate limiting for login attempts
 *
 * @param PDO $pdo Active PDO instance
 * @param string $ip Client IP address
 * @param int $max_attempts Maximum failed attempts before lockout
 * @param int $lockout_seconds Duration of lockout window in seconds
 * @return array{allowed: bool, retry_after: int, remaining: int}
 */
function check_login_rate_limit(PDO $pdo, string $ip, int $max_attempts = 5, int $lockout_seconds = 900): array {
    try {
        $window_start = date('Y-m-d H:i:s', time() - $lockout_seconds);
        $stmt = $pdo->prepare("SELECT COUNT(*) as failed_count, MAX(attempt_time) as last_attempt FROM login_attempts WHERE ip_address = :ip AND is_successful = 0 AND attempt_time >= :window_start");
        $stmt->execute(['ip' => $ip, 'window_start' => $window_start]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $failed_count = (int)($row['failed_count'] ?? 0);
        if ($failed_count >= $max_attempts) {
            $last_time = strtotime((string)($row['last_attempt'] ?? 'now'));
            $retry_after = max(1, $lockout_seconds - (time() - $last_time));
            return ['allowed' => false, 'retry_after' => $retry_after, 'remaining' => 0];
        }

        return ['allowed' => true, 'retry_after' => 0, 'remaining' => $max_attempts - $failed_count];
    } catch (Throwable) {
        // Fallback gracefully if login_attempts table is not yet accessible
        return ['allowed' => true, 'retry_after' => 0, 'remaining' => $max_attempts];
    }
}

/**
 * Record a login attempt for audit and rate-limiting
 */
function record_login_attempt(PDO $pdo, string $ip, bool $success, string $username = ''): void {
    try {
        $stmt = $pdo->prepare("INSERT INTO login_attempts (ip_address, username, is_successful, attempt_time) VALUES (:ip, :username, :success, :now)");
        $stmt->execute([
            'ip' => $ip,
            'username' => mb_substr($username, 0, 100),
            'success' => $success ? 1 : 0,
            'now' => date('Y-m-d H:i:s')
        ]);
        
        // If login succeeded, clear previous failed attempts for this IP
        if ($success) {
            $clear_stmt = $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = :ip");
            $clear_stmt->execute(['ip' => $ip]);
        }
    } catch (Throwable) {
        // Silently ignore if table does not exist
    }
}

// Automatically apply admin translations using Output Buffering
if ((strpos($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') !== false || strpos($_SERVER['SCRIPT_NAME'] ?? '', '\\admin\\') !== false) 
    && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'login.php' 
    && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'logout.php') {
    require_once __DIR__ . '/admin_lang.php';
    if (function_exists('translate_admin_html')) {
        ob_start('translate_admin_html');
    }
}
