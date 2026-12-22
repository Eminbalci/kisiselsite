<?php
declare(strict_types=1);

// Prevent direct access
if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(404);
    exit();
}

/**
 * Resolve or lazily generate secret key for HMAC form tokens and credential encryption.
 * Stored inside data/ which is protected from HTTP access.
 */
function get_app_secret_key(): string {
    $data_dir = __DIR__ . '/../data';
    if (!is_dir($data_dir)) {
        @mkdir($data_dir, 0755, true);
    }
    $key_file = $data_dir . '/.app_key';
    if (is_file($key_file)) {
        $stored = trim((string)@file_get_contents($key_file));
        if (strlen($stored) >= 32) {
            return $stored;
        }
    }
    $new_key = bin2hex(random_bytes(32));
    @file_put_contents($key_file, $new_key, LOCK_EX);
    return $new_key;
}

/**
 * Encrypt sensitive string value (e.g., SMTP password) using AES-256-CBC.
 */
function encrypt_secret(string $plaintext): string {
    if ($plaintext === '') {
        return '';
    }
    if (!function_exists('openssl_encrypt')) {
        return 'b64:' . base64_encode($plaintext);
    }
    $key = hash('sha256', get_app_secret_key(), true);
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        return '';
    }
    return 'enc:' . base64_encode($iv . $cipher);
}

/**
 * Decrypt sensitive string value encrypted by encrypt_secret().
 */
function decrypt_secret(string $stored): string {
    if ($stored === '') {
        return '';
    }
    if (str_starts_with($stored, 'b64:')) {
        $decoded = base64_decode(substr($stored, 4), true);
        return $decoded === false ? '' : $decoded;
    }
    if (!str_starts_with($stored, 'enc:')) {
        return $stored;
    }
    if (!function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = base64_decode(substr($stored, 4), true);
    if ($raw === false || strlen($raw) <= 16) {
        return '';
    }
    $key = hash('sha256', get_app_secret_key(), true);
    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $plain = openssl_decrypt($cipher, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return $plain === false ? '' : $plain;
}

/**
 * Record a security event into the security_logs table.
 */
function log_security_event(
    PDO $pdo,
    string $event_type,
    string $severity = 'medium',
    string $details = '',
    ?string $ip = null
): void {
    try {
        $client_ip = $ip ?? (function_exists('get_client_ip') ? get_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
        $allowed_sev = ['low', 'medium', 'high', 'critical'];
        $clean_sev = in_array($severity, $allowed_sev, true) ? $severity : 'medium';
        $uri = mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 500);
        $ua = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);

        $stmt = $pdo->prepare(
            "INSERT INTO security_logs (event_type, severity, ip_address, request_uri, user_agent, details, created_at)
             VALUES (:event_type, :severity, :ip, :uri, :ua, :details, :now)"
        );
        $stmt->execute([
            'event_type' => mb_substr($event_type, 0, 60),
            'severity' => $clean_sev,
            'ip' => mb_substr($client_ip, 0, 45),
            'uri' => $uri,
            'ua' => $ua,
            'details' => mb_substr($details, 0, 1000),
            'now' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        error_log('Security log write failed: ' . $e->getMessage());
    }
}

/**
 * Check whether an IP address is currently blocked (ignoring expired records).
 */
function is_ip_blocked(PDO $pdo, string $ip): bool {
    if ($ip === '127.0.0.1' || $ip === '::1') {
        return false;
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT expires_at FROM blocked_ips WHERE ip_address = :ip LIMIT 1"
        );
        $stmt->execute(['ip' => $ip]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }
        if (!empty($row['expires_at'])) {
            $exp = strtotime((string)$row['expires_at']);
            if ($exp !== false && $exp < time()) {
                $del = $pdo->prepare("DELETE FROM blocked_ips WHERE ip_address = :ip");
                $del->execute(['ip' => $ip]);
                return false;
            }
        }
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Inspect URI and query string for common exploit probes (lightweight WAF).
 * Skips POST inspection on admin routes where technical/HTML content is legitimate.
 *
 * @return array{blocked: bool, rule: string, severity: string}
 */
function detect_malicious_request(bool $is_admin_route = false): array {
    $raw_uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $raw_query = (string)($_SERVER['QUERY_STRING'] ?? '');
    $decoded_uri = rawurldecode($raw_uri);
    $decoded_query = urldecode($raw_query);

    // 1. Null byte injection
    if (strpos($decoded_uri, "\0") !== false || stripos($raw_uri, '%00') !== false) {
        return ['blocked' => true, 'rule' => 'null_byte', 'severity' => 'high'];
    }

    // 2. Path traversal attempts
    if (preg_match('#(\.\./|\.\.\\|%2e%2e%2f|%2e%2e/)#i', $raw_uri) || preg_match('#(\.\./|\.\.\\)#', $decoded_uri)) {
        return ['blocked' => true, 'rule' => 'path_traversal', 'severity' => 'high'];
    }

    // 3. Common CMS/sensitive file scanner probes
    if (!$is_admin_route && preg_match('#/(wp-admin|wp-login\.php|xmlrpc\.php|phpmyadmin|\.env|\.git/config|site\.db|config\.php)#i', $decoded_uri)) {
        return ['blocked' => true, 'rule' => 'scanner_probe', 'severity' => 'medium'];
    }

    // 4. Query-string SQLi / XSS exploit probes (public routes & query string only)
    if ($decoded_query !== '') {
        if (preg_match('#(\bunion\s+(all\s+)?select\b|\binformation_schema\b|\bsleep\s*\(|\bbenchmark\s*\(|\bload_file\s*\(|\binto\s+outfile\b)#i', $decoded_query)) {
            return ['blocked' => true, 'rule' => 'sqli_probe', 'severity' => 'high'];
        }
        if (preg_match('#(<\s*script\b|javascript\s*:|vbscript\s*:|\bon(error|load|mouseover|focus)\s*=)#i', $decoded_query)) {
            return ['blocked' => true, 'rule' => 'xss_probe', 'severity' => 'high'];
        }
    }

    // 5. Known aggressive vulnerability scanner user agents
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua !== '' && preg_match('#\b(sqlmap|nikto|acunetix|masscan|zgrab|nessus|openvas|havij|dirbuster)\b#i', $ua)) {
        return ['blocked' => true, 'rule' => 'scanner_ua', 'severity' => 'high'];
    }

    return ['blocked' => false, 'rule' => '', 'severity' => 'low'];
}

/**
 * Render clean HTTP 403 security block page or JSON response and terminate.
 */
function abort_security_block(string $message = 'Request blocked by security policy.', int $status = 403): void {
    http_response_code($status);
    $is_api = (strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/api/') !== false)
        || (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);
    if ($is_api) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        header('Content-Type: text/html; charset=UTF-8');
        $safe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
            . '<title>' . $status . ' Forbidden</title>'
            . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#090d16;color:#e2e8f0;font-family:system-ui,-apple-system,sans-serif;padding:24px;}'
            . '.box{max-width:440px;background:#0f172a;border:1px solid rgba(148,163,184,0.2);border-radius:16px;padding:36px;text-align:center;}'
            . 'h1{margin:0 0 8px;font-size:2.5rem;color:#f43f5e;}p{margin:0;color:#94a3b8;line-height:1.6;}</style></head>'
            . '<body><div class="box"><h1>' . $status . '</h1><p>' . $safe . '</p></div></body></html>';
    }
    exit();
}

/**
 * Enforce IP blocklist and lightweight WAF rules on live HTTP requests.
 */
function run_security_guard(PDO $pdo): void {
    if (PHP_SAPI === 'cli') {
        return;
    }

    $script_name = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $is_admin = str_contains($script_name, '/admin/');
    $ip = function_exists('get_client_ip') ? get_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

    // Enforce manual/auto IP blocklist
    if (is_ip_blocked($pdo, $ip)) {
        abort_security_block('Erisiminiz guvenlik politikasi nedeniyle engellenmistir. / Access denied by security policy.', 403);
    }

    // Run lightweight WAF rules
    $check = detect_malicious_request($is_admin);
    if ($check['blocked']) {
        log_security_event(
            $pdo,
            'waf_' . $check['rule'],
            $check['severity'],
            'Blocked request matching rule: ' . $check['rule'],
            $ip
        );
        abort_security_block('Guvenlik duvari bu istegi engelledi. / Request blocked by firewall.', 403);
    }
}

/**
 * Generate HMAC-signed form timestamp fields to defeat instant bot submissions.
 *
 * @return array{ts: string, sig: string}
 */
function generate_form_time_token(): array {
    $ts = (string)time();
    $sig = hash_hmac('sha256', $ts, get_app_secret_key());
    return ['ts' => $ts, 'sig' => $sig];
}

/**
 * Verify HMAC-signed form timestamp token (must be >= $min_seconds and <= $max_seconds old).
 */
function verify_form_time_token(mixed $ts, mixed $sig, int $min_seconds = 2, int $max_seconds = 14400): bool {
    if (!is_string($ts) || !is_string($sig) || !ctype_digit($ts) || $sig === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $ts, get_app_secret_key());
    if (!hash_equals($expected, $sig)) {
        return false;
    }
    $age = time() - (int)$ts;
    return $age >= $min_seconds && $age <= $max_seconds;
}

/**
 * Compute security posture checks for the Admin Security dashboard.
 *
 * @return list<array{label: string, ok: bool, detail: string}>
 */
function get_security_health_checks(PDO $pdo, array $settings): array {
    $checks = [];

    $checks[] = [
        'label' => 'HTTPS Baglantisi',
        'ok' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
        'detail' => 'Canli ortamda SSL/TLS zorunlu olmalidir.',
    ];

    $checks[] = [
        'label' => 'Data Dizini Korumasi (.htaccess)',
        'ok' => is_file(__DIR__ . '/../data/.htaccess'),
        'detail' => 'data/site.db ve gizli anahtar dosyalari web erisimine kapatilir.',
    ];

    $checks[] = [
        'label' => 'Includes Dizini Korumasi (.htaccess)',
        'ok' => is_file(__DIR__ . '/../includes/.htaccess'),
        'detail' => 'PHP cekirdek dosyalarinin dogrudan cagrilmasini engeller.',
    ];

    $checks[] = [
        'label' => 'Uploads Betik Engeli (.htaccess)',
        'ok' => is_file(__DIR__ . '/../uploads/.htaccess'),
        'detail' => 'Yukleme klasorunde PHP/CGI calistirilmasini kapatir.',
    ];

    $checks[] = [
        'label' => 'Security.txt (RFC 9116)',
        'ok' => is_file(__DIR__ . '/../.well-known/security.txt'),
        'detail' => 'Guvenlik acigi bildirimi icin standart iletisim dosyasi.',
    ];

    $checks[] = [
        'label' => 'Robots.txt ve LLMs.txt',
        'ok' => is_file(__DIR__ . '/../robots.txt') && is_file(__DIR__ . '/../llms.php'),
        'detail' => 'Arama motorlari ve yapay zeka tarayicilari icin indeks kurallari.',
    ];

    $has_default_admin_pwd = false;
    try {
        $stmt = $pdo->query("SELECT password_hash FROM users WHERE username = 'admin' LIMIT 1");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        if ($row && is_string($row['password_hash'])) {
            $has_default_admin_pwd = password_verify('123456', $row['password_hash'])
                || password_verify('AdminPassword123!', $row['password_hash']);
        }
    } catch (Throwable) {
        $has_default_admin_pwd = false;
    }

    $checks[] = [
        'label' => 'Guclu Yonetici Parolasi',
        'ok' => !$has_default_admin_pwd,
        'detail' => $has_default_admin_pwd
            ? 'Varsayilan parola tespit edildi! Genel Ayarlar sekmesinden degistirin.'
            : 'Varsayilan parola kullanilmiyor.',
    ];

    $mail_ready = ($settings['mail_enabled'] ?? '0') === '1'
        && !empty($settings['mail_to_address'] ?? $settings['email'] ?? '');
    $checks[] = [
        'label' => 'Otomatik E-posta Bildirimi',
        'ok' => $mail_ready,
        'detail' => $mail_ready
            ? 'Gelen mesaj bildirim sistemi aktif.'
            : 'E-posta Ayarlari sayfasindan SMTP bilgilerini yapilandirin.',
    ];

    return $checks;
}
