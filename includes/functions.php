<?php
declare(strict_types=1);

// Prevent direct access
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) {
    header("HTTP/1.1 404 Not Found");
    exit();
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/llms_generator.php';

/**
 * Safely generate normalized site base URL, preventing Host Header injection
 */
function get_site_url(): string {
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $protocol = $is_https ? 'https' : 'http';

    $raw_host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $clean_host = preg_match('/^[a-zA-Z0-9.:-]+$/', $raw_host) ? $raw_host : 'localhost';

    $php_self = $_SERVER['PHP_SELF'] ?? '/';
    $dir = dirname($php_self);
    $script_dir = rtrim(str_replace('\\', '/', $dir), '/');
    if ($script_dir === '.' || $script_dir === '/' || $script_dir === '') {
        $script_dir = '';
    }
    if (str_ends_with($script_dir, '/admin')) {
        $script_dir = substr($script_dir, 0, -6);
    } elseif (str_ends_with($script_dir, '/api')) {
        $script_dir = substr($script_dir, 0, -4);
    }

    return $protocol . '://' . $clean_host . $script_dir;
}

/**
 * Get current language (tr/en)
 */
function get_lang(): string {
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['tr', 'en'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
    }
    return (isset($_SESSION['lang']) && $_SESSION['lang'] === 'en') ? 'en' : 'tr';
}

/**
 * Translate static text
 */
function __(string $tr_text, string $en_text): string {
    $lang = get_lang();
    return ($lang === 'en' && $en_text !== '') ? $en_text : $tr_text;
}

/**
 * Get language specific setting
 *
 * @param array<string, mixed> $settings
 * @param string $key
 * @return string
 */
function get_setting_lang(array $settings, string $key): string {
    $lang = get_lang();
    if ($lang === 'en' && !empty($settings[$key . '_en'])) {
        return (string)$settings[$key . '_en'];
    }
    return isset($settings[$key]) ? (string)$settings[$key] : '';
}

/**
 * Translate Turkish academic/date range strings into English reliably without requiring API calls.
 */
function translate_date_range(string $date_str, string $lang): string {
    if ($lang !== 'en' || trim($date_str) === '') {
        return $date_str;
    }

    $replacements = [
        'Eğitim Yılı' => 'Academic Year',
        'Egitim Yili' => 'Academic Year',
        'Öğretim Yılı' => 'Academic Year',
        'Ogretim Yili' => 'Academic Year',
        'Güz Dönemi' => 'Fall Semester',
        'Guz Donemi' => 'Fall Semester',
        'Bahar Dönemi' => 'Spring Semester',
        'Bahar Donemi' => 'Spring Semester',
        'Yaz Dönemi' => 'Summer Term',
        'Yaz Donemi' => 'Summer Term',
        'Dönemi' => 'Semester',
        'Donemi' => 'Semester',
        'Dönem' => 'Semester',
        'Devam Ediyor' => 'Present',
        'Devam ediyor' => 'Present',
        'Günümüz' => 'Present',
        'Gunumuz' => 'Present',
        'Şu An' => 'Present',
        'Su An' => 'Present',
        'Yatay Geçiş' => 'Transfer',
        'Yatay Gecis' => 'Transfer',
        'Ocak' => 'January',
        'Şubat' => 'February',
        'Mart' => 'March',
        'Nisan' => 'April',
        'Mayıs' => 'May',
        'Haziran' => 'June',
        'Temmuz' => 'July',
        'Ağustos' => 'August',
        'Eylül' => 'September',
        'Ekim' => 'October',
        'Kasım' => 'November',
        'Aralık' => 'December',
    ];

    return str_ireplace(array_keys($replacements), array_values($replacements), $date_str);
}

/**
 * Translate common Turkish category names into English when no DB override is defined.
 */
function translate_category_label(string $category, string $lang): string {
    if ($lang !== 'en' || trim($category) === '') {
        return $category;
    }
    $key = mb_strtolower(trim($category), 'UTF-8');
    $map = [
        'mobil' => 'Mobile',
        'web' => 'Web',
        'masaüstü' => 'Desktop',
        'masaustu' => 'Desktop',
        'oyun' => 'Game',
        'yapay zeka' => 'AI',
        'veri tabanı' => 'Database',
        'veri tabani' => 'Database',
        'veritabanı' => 'Database',
        'dil' => 'Languages',
        'diller' => 'Languages',
        '3d modelleme' => '3D Modeling',
        'donanım' => 'Hardware',
        'donanim' => 'Hardware',
        'tasarım' => 'Design',
        'tasarim' => 'Design',
        'diğer' => 'Other',
        'diger' => 'Other',
        'diğer araçlar' => 'Other Tools',
        'ui/ux tasarım' => 'UI/UX Design',
    ];
    return $map[$key] ?? $category;
}

/**
 * Auto translate using Google Translate Free API with MyMemory fallback and error logging.
 */
function auto_translate(string $text, string $source = 'tr', string $target = 'en'): string {
    $trimmed = trim($text);
    if ($trimmed === '') {
        return '';
    }

    $http_get = static function (string $url): string {
        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
            $res = curl_exec($ch);
            if ($res === false) {
                error_log('auto_translate cURL error: ' . curl_error($ch));
                curl_close($ch);
                return '';
            }
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ($code >= 200 && $code < 300) ? (string)$res : '';
        }
        if (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create([
                'http' => ['timeout' => 10, 'header' => "User-Agent: Mozilla/5.0\r\n"],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            $res = @file_get_contents($url, false, $ctx);
            return $res === false ? '' : $res;
        }
        return '';
    };

    // Primary: Google Translate single endpoint
    $google_url = 'https://translate.googleapis.com/translate_a/single?client=gtx&sl=' . urlencode($source) . '&tl=' . urlencode($target) . '&dt=t&q=' . urlencode($trimmed);
    $response = $http_get($google_url);
    if ($response !== '') {
        $json = json_decode($response, true);
        if (isset($json[0]) && is_array($json[0])) {
            $translated = '';
            foreach ($json[0] as $segment) {
                if (isset($segment[0]) && is_string($segment[0])) {
                    $translated .= $segment[0];
                }
            }
            if (trim($translated) !== '') {
                return trim($translated);
            }
        }
    }

    // Fallback: MyMemory API
    $mymemory_url = 'https://api.mymemory.translated.net/get?q=' . urlencode(mb_substr($trimmed, 0, 500)) . '&langpair=' . urlencode($source . '|' . $target);
    $mm_response = $http_get($mymemory_url);
    if ($mm_response !== '') {
        $mm_json = json_decode($mm_response, true);
        $mm_text = trim((string)($mm_json['responseData']['translatedText'] ?? ''));
        if ($mm_text !== '' && stripos($mm_text, 'MYMEMORY WARNING') === false) {
            return $mm_text;
        }
    }

    return '';
}

/**
 * Automatically translate any empty *_en columns across content tables.
 *
 * @return array{updated: int, failed: int}
 */
function sync_missing_translations(PDO $pdo): array {
    $updated = 0;
    $failed = 0;

    $specs = [
        ['table' => 'timeline', 'pairs' => [['title', 'title_en'], ['institution', 'institution_en'], ['description', 'description_en']]],
        ['table' => 'portfolio', 'pairs' => [['title', 'title_en'], ['description', 'description_en'], ['content', 'content_en']]],
        ['table' => 'blog', 'pairs' => [['title', 'title_en'], ['content', 'content_en']]],
        ['table' => 'skills', 'pairs' => [['name', 'name_en']]],
        ['table' => 'skill_categories', 'pairs' => [['name', 'name_en']]],
        ['table' => 'certificates', 'pairs' => [['title', 'title_en']]],
        ['table' => '`references`', 'pairs' => [['title', 'title_en']]],
    ];

    foreach ($specs as $spec) {
        try {
            $rows = $pdo->query('SELECT * FROM ' . $spec['table'])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $sets = [];
                $params = ['id' => $row['id']];
                foreach ($spec['pairs'] as [$src, $dst]) {
                    $src_val = trim((string)($row[$src] ?? ''));
                    $dst_val = trim((string)($row[$dst] ?? ''));
                    if ($src_val !== '' && $dst_val === '') {
                        $tr = auto_translate($src_val, 'tr', 'en');
                        if ($tr !== '') {
                            $sets[] = "`{$dst}` = :{$dst}";
                            $params[$dst] = $tr;
                            $updated++;
                        } else {
                            $failed++;
                        }
                    }
                }
                if (!empty($sets)) {
                    $sql = 'UPDATE ' . $spec['table'] . ' SET ' . implode(', ', $sets) . ' WHERE id = :id';
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute($params);
                }
            }
        } catch (Throwable $e) {
            error_log('sync_missing_translations error on ' . $spec['table'] . ': ' . $e->getMessage());
        }
    }

    return ['updated' => $updated, 'failed' => $failed];
}

/**
 * Track page views securely using prepared statements
 */
function log_page_view(PDO $pdo): void {
    $today = date('Y-m-d');
    
    try {
        $stmt = $pdo->prepare("SELECT id FROM analytics WHERE visit_date = :today");
        $stmt->execute(['today' => $today]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$row) {
            $ins = $pdo->prepare("INSERT INTO analytics (visit_date, page_views, unique_visitors) VALUES (:today, 1, 1)");
            $ins->execute(['today' => $today]);
            $_SESSION['visited_today_' . $today] = true;
        } else {
            $up = $pdo->prepare("UPDATE analytics SET page_views = page_views + 1 WHERE visit_date = :today");
            $up->execute(['today' => $today]);
            
            if (!isset($_SESSION['visited_today_' . $today])) {
                $up_unique = $pdo->prepare("UPDATE analytics SET unique_visitors = unique_visitors + 1 WHERE visit_date = :today");
                $up_unique->execute(['today' => $today]);
                $_SESSION['visited_today_' . $today] = true;
            }
        }
    } catch (Throwable $e) {
        error_log("Page view tracking error: " . $e->getMessage());
    }
}

/**
 * Escape text for HTML output to prevent XSS
 */
function escape(?string $text): string {
    if ($text === null) {
        return '';
    }
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Validate and sanitize an HTTP/HTTPS URL
 */
function sanitize_url(?string $url): string {
    if ($url === null) {
        return '';
    }
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }
    return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

/**
 * Validate and sanitize hex color to prevent CSS injection
 */
function sanitize_hex_color(?string $color, string $default = '#2563eb'): string {
    if ($color === null) {
        return $default;
    }
    $color = trim($color);
    if (preg_match('/^#[0-9a-fA-F]{3,6}$/', $color)) {
        return $color;
    }
    return $default;
}

/**
 * Fetch all site settings into an associative array
 *
 * @param PDO $pdo
 * @return array<string, string>
 */
function get_settings(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
        $settings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[(string)$row['setting_key']] = (string)($row['setting_value'] ?? '');
        }
        return $settings;
    } catch (Throwable $e) {
        error_log("Failed to load settings: " . $e->getMessage());
        return [];
    }
}

/**
 * Sanitizes a filename to prevent directory traversal and remove unsafe characters
 */
function sanitize_filename(string $filename): string {
    $filename = basename($filename);
    $pathinfo = pathinfo($filename);
    $name = (string)($pathinfo['filename'] ?? '');
    $ext = (string)($pathinfo['extension'] ?? '');
    
    // Turkish to English conversion
    $find = ['Ç', 'Ş', 'Ğ', 'Ü', 'İ', 'Ö', 'ç', 'ş', 'ğ', 'ü', 'ı', 'ö'];
    $replace = ['c', 's', 'g', 'u', 'i', 'o', 'c', 's', 'g', 'u', 'i', 'o'];
    $name = str_replace($find, $replace, $name);
    
    // Keep only alphanumeric characters, dashes, and underscores
    $name = (string)preg_replace('/[^a-zA-Z0-9_-]/', '-', $name);
    $name = (string)preg_replace('/-+/', '-', $name);
    $name = trim($name, '-_');
    
    if ($name === '') {
        $name = 'file_' . bin2hex(random_bytes(4));
    }
    
    $clean_ext = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $ext));
    return $clean_ext !== '' ? $name . '.' . $clean_ext : $name;
}

/**
 * Returns a unique filename in the target directory
 */
function get_unique_filename(string $target_dir, string $filename): string {
    $filename = sanitize_filename($filename);
    $pathinfo = pathinfo($filename);
    $name = (string)($pathinfo['filename'] ?? '');
    $ext = isset($pathinfo['extension']) ? '.' . strtolower($pathinfo['extension']) : '';
    
    $dest_path = rtrim($target_dir, '/') . '/' . $filename;
    if (!file_exists($dest_path)) {
        return $filename;
    }
    
    $counter = 1;
    while (true) {
        $new_filename = $name . '-' . $counter . $ext;
        $dest_path = rtrim($target_dir, '/') . '/' . $new_filename;
        if (!file_exists($dest_path)) {
            return $new_filename;
        }
        $counter++;
    }
}

/**
 * Safely delete an uploaded file, validating directory boundaries against path traversal
 */
function safe_delete_upload(?string $filename, string $base_dir = '../uploads/'): bool {
    if ($filename === null || trim($filename) === '') {
        return false;
    }
    
    $safe_name = basename($filename);
    $real_base = realpath($base_dir);
    if ($real_base === false) {
        return false;
    }
    
    $target_file = $real_base . DIRECTORY_SEPARATOR . $safe_name;
    if (file_exists($target_file) && is_file($target_file)) {
        $real_target = realpath($target_file);
        if ($real_target !== false && strpos($real_target, $real_base) === 0) {
            return @unlink($real_target);
        }
    }
    return false;
}

/**
 * Securely handles image upload preserving original filename if unique
 *
 * @param array<string, mixed> $file $_FILES['input_name']
 * @param string $target_dir
 * @return string Uploaded filename
 * @throws Exception
 */
function handle_image_upload(array $file, string $target_dir = '../uploads/'): string {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Dosya yüklenirken hata oluştu.");
    }
    
    if (!isset($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
        throw new Exception("Geçersiz dosya yükleme isteği.");
    }

    // Verify MIME Type using finfo, mime_content_type, getimagesize, or binary magic bytes
    $allowed_mimes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp'
    ];

    $tmp_path = (string)$file['tmp_name'];
    $mime = '';

    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string)$finfo->file($tmp_path));
    } elseif (function_exists('mime_content_type')) {
        $detected = @mime_content_type($tmp_path);
        if (is_string($detected)) {
            $mime = strtolower($detected);
        }
    }

    if (!array_key_exists($mime, $allowed_mimes) && function_exists('getimagesize')) {
        $img_info = @getimagesize($tmp_path);
        if (is_array($img_info) && isset($img_info['mime'])) {
            $mime = strtolower((string)$img_info['mime']);
        }
    }

    if (!array_key_exists($mime, $allowed_mimes)) {
        $fh = @fopen($tmp_path, 'rb');
        $hdr = $fh ? (string)@fread($fh, 16) : '';
        if ($fh) {
            @fclose($fh);
        }
        if (strlen($hdr) >= 3 && substr($hdr, 0, 3) === "\xFF\xD8\xFF") {
            $mime = 'image/jpeg';
        } elseif (strlen($hdr) >= 8 && substr($hdr, 0, 8) === "\x89PNG\r\n\x1a\n") {
            $mime = 'image/png';
        } elseif (strlen($hdr) >= 6 && (substr($hdr, 0, 6) === 'GIF87a' || substr($hdr, 0, 6) === 'GIF89a')) {
            $mime = 'image/gif';
        } elseif (strlen($hdr) >= 12 && substr($hdr, 0, 4) === 'RIFF' && substr($hdr, 8, 4) === 'WEBP') {
            $mime = 'image/webp';
        }
    }

    if (!array_key_exists($mime, $allowed_mimes)) {
        throw new Exception("Sadece JPG, PNG, GIF ve WEBP formatları desteklenmektedir.");
    }
    
    $ext = $allowed_mimes[$mime];
    $original_name = pathinfo((string)$file['name'], PATHINFO_FILENAME);
    $new_filename = get_unique_filename($target_dir, $original_name . '.' . $ext);
    
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0755, true);
    }
    
    $dest_path = rtrim($target_dir, '/') . '/' . $new_filename;
    
    if (move_uploaded_file((string)$file['tmp_name'], $dest_path)) {
        return $new_filename;
    }
    throw new Exception("Dosya taşınırken bir sunucu hatası oluştu.");
}

/**
 * Securely handles project file upload using strict allowlist of extensions
 *
 * @param array<string, mixed> $file $_FILES['input_name']
 * @param string $target_dir
 * @return string Uploaded filename
 * @throws Exception
 */
function handle_file_upload(array $file, string $target_dir = '../uploads/'): string {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Dosya yüklenirken hata oluştu.");
    }

    if (!isset($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
        throw new Exception("Geçersiz dosya yükleme isteği.");
    }
    
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    
    // Strict allowlist: documents, archives, multimedia, and binaries
    $allowed_exts = [
        'pdf', 'zip', 'rar', '7z', 'tar', 'gz', 
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 
        'txt', 'csv', 'apk', 'exe', 'dmg', 'deb', 'rpm',
        'jpg', 'jpeg', 'png', 'webp', 'ico', 'mp4', 'mp3'
    ];
    
    // Prohibited dangerous script / web extensions
    $dangerous_exts = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'pht',
        'shtml', 'cgi', 'pl', 'py', 'sh', 'bash', 'cmd', 'bat', 'js', 'html', 'htm',
        'svg', 'svgz', 'htaccess', 'htpasswd', 'ini', 'env', 'config', 'asp', 'aspx', 'jsp'
    ];

    if (!in_array($ext, $allowed_exts, true) || in_array($ext, $dangerous_exts, true)) {
        throw new Exception("Bu dosya formatının yüklenmesi güvenlik nedeniyle yasaktır.");
    }
    
    $new_filename = get_unique_filename($target_dir, (string)$file['name']);
    
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0755, true);
    }
    
    $dest_path = rtrim($target_dir, '/') . '/' . $new_filename;
    
    if (move_uploaded_file((string)$file['tmp_name'], $dest_path)) {
        return $new_filename;
    }
    throw new Exception("Dosya kaydedilirken bir hata oluştu.");
}

/**
 * Securely handles favicon upload (ICO, PNG, JPG, WEBP only; SVG disallowed to prevent Stored XSS)
 *
 * @param array<string, mixed> $file $_FILES['favicon']
 * @param string $target_dir
 * @return string Filename
 * @throws Exception
 */
function handle_favicon_upload(array $file, string $target_dir = '../uploads/'): string {
    $err_code = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err_code !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => 'Favicon dosyası sunucu yükleme limitini aşıyor.',
            UPLOAD_ERR_FORM_SIZE  => 'Favicon dosyası form limitini aşıyor.',
            UPLOAD_ERR_PARTIAL    => 'Favicon dosyası kısmen yüklendi. Lütfen tekrar deneyin.',
            UPLOAD_ERR_NO_FILE    => 'Lütfen bir favicon dosyası seçin.',
            UPLOAD_ERR_NO_TMP_DIR => 'Sunucuda geçici yükleme klasörü bulunamadı.',
            UPLOAD_ERR_CANT_WRITE => 'Favicon dosyası diske yazılamadı.',
            UPLOAD_ERR_EXTENSION  => 'Dosya yüklemesi bir PHP eklentisi tarafından engellendi.',
        ];
        throw new Exception($messages[$err_code] ?? 'Favicon yüklenirken hata oluştu.');
    }

    $tmp_path = (string)($file['tmp_name'] ?? '');
    if ($tmp_path === '' || !is_uploaded_file($tmp_path)) {
        throw new Exception('Geçersiz dosya yükleme isteği.');
    }

    $file_size = (int)($file['size'] ?? @filesize($tmp_path));
    if ($file_size <= 0 || $file_size > 5 * 1024 * 1024) {
        throw new Exception('Favicon dosyası boş olamaz ve en fazla 5 MB olabilir.');
    }

    $original_ext = strtolower((string)pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if ($original_ext === 'svg' || $original_ext === 'svgz') {
        throw new Exception('SVG dosyaları güvenlik nedeniyle favicon olarak kullanılamaz. Lütfen ICO, PNG, JPG veya WEBP yükleyin.');
    }

    $allowed_mimes = [
        'image/x-icon'              => 'ico',
        'image/vnd.microsoft.icon'  => 'ico',
        'image/ico'                 => 'ico',
        'image/icon'                => 'ico',
        'image/x-ico'               => 'ico',
        'text/ico'                  => 'ico',
        'application/ico'           => 'ico',
        'image/png'                 => 'png',
        'image/jpeg'                => 'jpg',
        'image/webp'                => 'webp',
    ];

    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string)$finfo->file($tmp_path));
    }

    // Read magic bytes for reliable ICO / raster detection across Windows & Linux libmagic
    $fh = @fopen($tmp_path, 'rb');
    $header = $fh ? (string)@fread($fh, 16) : '';
    if ($fh) {
        @fclose($fh);
    }

    $is_ico_magic = (strlen($header) >= 4)
        && (substr($header, 0, 4) === "\x00\x00\x01\x00" || substr($header, 0, 4) === "\x00\x00\x02\x00");
    $is_png_magic = (strlen($header) >= 8) && (substr($header, 0, 8) === "\x89PNG\r\n\x1a\n");
    $is_jpg_magic = (strlen($header) >= 3) && (substr($header, 0, 3) === "\xFF\xD8\xFF");
    $is_webp_magic = (strlen($header) >= 12) && (substr($header, 0, 4) === 'RIFF') && (substr($header, 8, 4) === 'WEBP');

    $ext = '';
    if ($is_ico_magic || ($original_ext === 'ico' && isset($allowed_mimes[$mime]))) {
        $ext = 'ico';
    } elseif ($is_png_magic || $mime === 'image/png') {
        $ext = 'png';
    } elseif ($is_jpg_magic || $mime === 'image/jpeg') {
        $ext = 'jpg';
    } elseif ($is_webp_magic || $mime === 'image/webp') {
        $ext = 'webp';
    }

    if ($ext === '') {
        throw new Exception('Geçerli bir ICO, PNG, JPG veya WEBP ikon dosyası seçiniz.');
    }

    $new_filename = 'favicon.' . $ext;
    if (!is_dir($target_dir) && !mkdir($target_dir, 0755, true)) {
        throw new Exception('Yükleme klasörü oluşturulamadı.');
    }

    // Delete existing favicons
    $existing = glob(rtrim($target_dir, '/') . '/favicon.*');
    if ($existing !== false) {
        foreach ($existing as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
    }

    $dest_path = rtrim($target_dir, '/') . '/' . $new_filename;
    if (move_uploaded_file($tmp_path, $dest_path)) {
        // Mirror root favicon.ico for direct /favicon.ico browser requests
        $root_ico = dirname(__DIR__) . '/favicon.ico';
        if ($ext === 'ico') {
            @copy($dest_path, $root_ico);
        } elseif (is_file($root_ico)) {
            @unlink($root_ico);
        }
        return $new_filename;
    }
    throw new Exception('Favicon kaydedilirken bir hata oluştu.');
}

/**
 * Polyfills for mb_* functions if mbstring extension is disabled
 */
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int {
        return strlen($string);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string {
        if ($length === null) {
            return substr($string, $start);
        }
        return substr($string, $start, $length);
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $string, ?string $encoding = null): string {
        return strtoupper($string);
    }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string {
        return strtolower($string);
    }
}

if (!function_exists('mb_check_encoding')) {
    function mb_check_encoding(mixed $value = null, ?string $encoding = null): bool {
        return true;
    }
}

if (!function_exists('mb_convert_encoding')) {
    function mb_convert_encoding(array|string $string, string $to_encoding, array|string|null $from_encoding = null): array|string {
        return $string;
    }
}

if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $str, int $start, int $width, string $trimmarker = '', ?string $encoding = 'UTF-8'): string {
        $enc = $encoding ?? 'UTF-8';
        if (function_exists('mb_substr') && function_exists('mb_strlen')) {
            if (mb_strlen($str, $enc) <= $width) {
                return $str;
            }
            return mb_substr($str, $start, $width, $enc) . $trimmarker;
        }
        if (strlen($str) <= $width) {
            return $str;
        }
        return substr($str, $start, $width) . $trimmarker;
    }
}

/**
 * Convert string into clean, URL-friendly slug
 */
function slugify(string $text): string {
    $find = ['Ç', 'Ş', 'Ğ', 'Ü', 'İ', 'Ö', 'ç', 'ş', 'ğ', 'ü', 'ı', 'ö'];
    $replace = ['c', 's', 'g', 'u', 'i', 'o', 'c', 's', 'g', 'u', 'i', 'o'];
    $text = str_replace($find, $replace, $text);
    $text = (string)preg_replace('/[^a-zA-Z0-9\s-]/', '', $text);
    $text = (string)preg_replace('/[\s-]+/', '-', $text);
    return strtolower(trim($text, '-'));
}

/**
 * Convert hex color to rgba color string
 */
function hex2rgba(string $hex, float $opacity): string {
    $clean_hex = str_replace("#", "", $hex);
    if (strlen($clean_hex) === 3) {
        $r = hexdec(substr($clean_hex, 0, 1) . substr($clean_hex, 0, 1));
        $g = hexdec(substr($clean_hex, 1, 1) . substr($clean_hex, 1, 1));
        $b = hexdec(substr($clean_hex, 2, 1) . substr($clean_hex, 2, 1));
    } elseif (strlen($clean_hex) === 6) {
        $r = hexdec(substr($clean_hex, 0, 2));
        $g = hexdec(substr($clean_hex, 2, 2));
        $b = hexdec(substr($clean_hex, 4, 2));
    } else {
        $r = 37; $g = 99; $b = 235;
    }
    return "rgba($r, $g, $b, $opacity)";
}

/**
 * Emit hardened HTTP security headers if not already sent
 */
function send_security_headers(): void {
    if (!headers_sent()) {
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-XSS-Protection: 1; mode=block');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header('X-Permitted-Cross-Domain-Policies: none');
        header('Cross-Origin-Opener-Policy: same-origin');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
            . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; "
            . "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com; "
            . "img-src 'self' data: https:; "
            . "connect-src 'self'; "
            . "frame-ancestors 'self'; "
            . "base-uri 'self'; "
            . "form-action 'self';"
        );

        $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        if ($is_https) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

// Automatically emit security headers and enforce WAF/blocklist across requests
send_security_headers();
if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO && PHP_SAPI !== 'cli') {
    run_security_guard($GLOBALS['pdo']);
}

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

/**
 * Check persistent IP rate limit and cooldown timeout for contact form submissions
 *
 * @param PDO $pdo Active PDO instance
 * @param string $ip Client IP address
 * @param int $cooldown_seconds Minimum seconds required between consecutive messages (default: 60)
 * @param int $max_per_hour Maximum allowed messages per 1-hour window (default: 5)
 * @return array{allowed: bool, retry_after: int, reason: string}
 */
function check_contact_rate_limit(
    PDO $pdo,
    string $ip,
    int $cooldown_seconds = 60,
    int $max_per_hour = 5
): array {
    try {
        $one_hour_ago = date('Y-m-d H:i:s', time() - 3600);

        // Fetch recent messages sent from this IP in the last 1-hour window
        $stmt = $pdo->prepare("SELECT date_sent FROM messages WHERE ip_address = :ip AND date_sent >= :one_hour_ago ORDER BY date_sent DESC");
        $stmt->execute([
            'ip' => $ip,
            'one_hour_ago' => $one_hour_ago
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $count = count($rows);

        // Check 1: Consecutive submission cooldown timeout
        if ($count > 0) {
            $last_sent_str = (string)$rows[0];
            $last_sent_time = strtotime($last_sent_str);
            if ($last_sent_time !== false) {
                $elapsed = time() - $last_sent_time;
                if ($elapsed < $cooldown_seconds) {
                    $retry_after = max(1, $cooldown_seconds - $elapsed);
                    return [
                        'allowed' => false,
                        'retry_after' => $retry_after,
                        'reason' => 'cooldown'
                    ];
                }
            }
        }

        // Check 2: Hourly rate limit threshold
        if ($count >= $max_per_hour) {
            $oldest_in_window = strtotime((string)end($rows));
            $retry_after = ($oldest_in_window !== false)
                ? max(1, 3600 - (time() - $oldest_in_window))
                : 3600;
            return [
                'allowed' => false,
                'retry_after' => $retry_after,
                'reason' => 'hourly_limit'
            ];
        }

        return [
            'allowed' => true,
            'retry_after' => 0,
            'reason' => ''
        ];
    } catch (Throwable $e) {
        error_log("check_contact_rate_limit error: " . $e->getMessage());
        return [
            'allowed' => true,
            'retry_after' => 0,
            'reason' => ''
        ];
    }
}
