<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_login();

// Handle database backup
if (isset($_GET['action']) && $_GET['action'] === 'backup_db') {
    $backup_csrf = $_GET['csrf'] ?? '';
    if (!verify_csrf_token($backup_csrf)) {
        http_response_code(403);
        die('Güvenlik doğrulaması başarısız oldu (CSRF).');
    }
    $file = __DIR__ . '/../data/site.db';
    if (file_exists($file)) {
        log_security_event($pdo, 'db_backup', 'low', 'Admin downloaded SQLite database backup.');
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="site_backup_' . date('Y-m-d_H-i-s') . '.db"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($file));
        readfile($file);
        exit;
    }
}

$success_message = '';
$error_message = '';

if (isset($_SESSION['db_success_msg'])) {
    $success_message = (string)$_SESSION['db_success_msg'];
    unset($_SESSION['db_success_msg']);
}

$settings = get_settings($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $max_size = (string)ini_get('post_max_size');
        $error_message = "Yüklemeye çalıştığınız dosya sunucu limitlerini aşıyor (Maksimum limit: {$max_size}).";
    } else {
        $action = (string)($_POST['action'] ?? '');
        $csrf_token = $_POST['csrf_token'] ?? '';

        if (!verify_csrf_token($csrf_token)) {
            $error_message = 'Güvenlik doğrulaması başarısız (CSRF).';
        } elseif ($action === 'update_settings') {
            $site_title = trim((string)($_POST['site_title'] ?? ''));
            $admin_name = trim((string)($_POST['admin_name'] ?? ''));
            $logo_text = trim((string)($_POST['logo_text'] ?? ''));
            $admin_title = trim((string)($_POST['admin_title'] ?? ''));
            $admin_title_en = trim((string)($_POST['admin_title_en'] ?? ''));
            if ($admin_title_en === '' && $admin_title !== '') {
                $admin_title_en = auto_translate($admin_title, 'tr', 'en');
            }
            $about_text = trim((string)($_POST['about_text'] ?? ''));
            $about_text_en = trim((string)($_POST['about_text_en'] ?? ''));
            if ($about_text_en === '' && $about_text !== '') {
                $about_text_en = auto_translate($about_text, 'tr', 'en');
            }
            $status_badge_enabled = isset($_POST['status_badge_enabled']) ? '1' : '0';
            $status_badge_text = trim((string)($_POST['status_badge_text'] ?? ''));
            $status_badge_text_en = trim((string)($_POST['status_badge_text_en'] ?? ''));
            if ($status_badge_text_en === '' && $status_badge_text !== '') {
                $status_badge_text_en = auto_translate($status_badge_text, 'tr', 'en');
            }
            $status_badge_color = in_array($_POST['status_badge_color'] ?? 'green', ['green', 'amber', 'red', 'muted'], true)
                ? (string)$_POST['status_badge_color']
                : 'green';
            $github_link = sanitize_url((string)($_POST['github_link'] ?? ''));
            $linkedin_link = sanitize_url((string)($_POST['linkedin_link'] ?? ''));
            $instagram_link = sanitize_url((string)($_POST['instagram_link'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error_message = 'Geçersiz e-posta adresi.';
            } else {
                $theme_color = sanitize_hex_color((string)($_POST['theme_color'] ?? '#E07A4F'), '#E07A4F');
                $theme_secondary_color = sanitize_hex_color((string)($_POST['theme_secondary_color'] ?? '#EE8C62'), '#EE8C62');
                $theme_color_light = sanitize_hex_color((string)($_POST['theme_color_light'] ?? '#C2572B'), '#C2572B');
                $theme_secondary_color_light = sanitize_hex_color((string)($_POST['theme_secondary_color_light'] ?? '#A34520'), '#A34520');

                try {
                    $data = [
                        'site_title' => $site_title,
                        'admin_name' => $admin_name,
                        'logo_text' => $logo_text,
                        'admin_title' => $admin_title,
                        'admin_title_en' => $admin_title_en,
                        'about_text' => $about_text,
                        'about_text_en' => $about_text_en,
                        'status_badge_enabled' => $status_badge_enabled,
                        'status_badge_text' => $status_badge_text,
                        'status_badge_text_en' => $status_badge_text_en,
                        'status_badge_color' => $status_badge_color,
                        'github_link' => $github_link,
                        'linkedin_link' => $linkedin_link,
                        'instagram_link' => $instagram_link,
                        'email' => $email,
                        'theme_color' => $theme_color,
                        'theme_secondary_color' => $theme_secondary_color,
                        'theme_color_light' => $theme_color_light,
                        'theme_secondary_color_light' => $theme_secondary_color_light,
                    ];

                    $stmt = $pdo->prepare("UPDATE settings SET setting_value = :value WHERE setting_key = :key");
                    $checkStmt = $pdo->prepare("SELECT setting_key FROM settings WHERE setting_key = :key");
                    $insertStmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)");

                    foreach ($data as $key => $value) {
                        $checkStmt->execute(['key' => $key]);
                        if ($checkStmt->fetch()) {
                            $stmt->execute(['value' => $value, 'key' => $key]);
                        } else {
                            $insertStmt->execute(['key' => $key, 'value' => $value]);
                        }
                    }

                    sync_llms_files($pdo);
                    $settings = get_settings($pdo);
                    $success_message = 'Genel ayarlar ve llms.txt dosyaları başarıyla güncellendi.';
                } catch (PDOException $e) {
                    error_log("Settings update error: " . $e->getMessage());
                    $error_message = 'Ayarlar kaydedilirken bir veritabanı hatası oluştu.';
                }
            }
        } elseif ($action === 'sync_llms') {
            if (sync_llms_files($pdo)) {
                $success_message = 'llms.txt ve llms-full.txt başarıyla yeniden oluşturuldu.';
            } else {
                $error_message = 'llms.txt dosyaları yazılırken hata oluştu (klasör yazma izinlerini kontrol edin).';
            }
        } elseif ($action === 'sync_translations') {
            $res = sync_missing_translations($pdo);
            sync_llms_files($pdo);
            if ($res['updated'] > 0) {
                $success_message = "{$res['updated']} eksik İngilizce alan otomatik çevrildi." . ($res['failed'] > 0 ? " ({$res['failed']} alan çevrilemedi.)" : '');
            } elseif ($res['failed'] > 0) {
                $error_message = "Eksik alanlar çevrilemedi ({$res['failed']}). Sunucunun dış HTTPS erişimini kontrol edin.";
            } else {
                $success_message = 'Tüm içeriklerin İngilizce çevirileri zaten tamamlanmış.';
            }
        } elseif ($action === 'update_password') {
            $new_username = trim((string)($_POST['new_username'] ?? ''));
            $old_password = (string)($_POST['old_password'] ?? '');
            $new_password = (string)($_POST['new_password'] ?? '');
            $confirm_password = (string)($_POST['confirm_password'] ?? '');

            if ($new_username === '' || $old_password === '') {
                $error_message = 'Kullanıcı adı ve mevcut şifre alanları zorunludur.';
            } else {
                $stmt = $pdo->prepare("SELECT username, password_hash FROM users WHERE id = :id");
                $stmt->execute(['id' => $_SESSION['admin_user_id']]);
                $user = $stmt->fetch();

                if ($user && password_verify($old_password, (string)$user['password_hash'])) {
                    $username_valid = true;
                    if ($new_username !== $user['username']) {
                        $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = :username AND id != :id");
                        $check_stmt->execute(['username' => $new_username, 'id' => $_SESSION['admin_user_id']]);
                        if ((int)$check_stmt->fetchColumn() > 0) {
                            $error_message = 'Bu kullanıcı adı zaten kullanılmaktadır.';
                            $username_valid = false;
                        }
                    }

                    if ($username_valid) {
                        $update_fields = ["username = :username"];
                        $params = ['username' => $new_username, 'id' => $_SESSION['admin_user_id']];
                        $password_valid = true;

                        if ($new_password !== '') {
                            if ($new_password !== $confirm_password) {
                                $error_message = 'Yeni şifreler eşleşmiyor.';
                                $password_valid = false;
                            } elseif (strlen($new_password) < 8) {
                                $error_message = 'Yeni şifre en az 8 karakter olmalıdır.';
                                $password_valid = false;
                            } else {
                                $update_fields[] = "password_hash = :hash";
                                $params['hash'] = password_hash($new_password, PASSWORD_DEFAULT);
                            }
                        }

                        if ($password_valid) {
                            $sql = "UPDATE users SET " . implode(", ", $update_fields) . " WHERE id = :id";
                            $update_stmt = $pdo->prepare($sql);
                            $update_stmt->execute($params);
                            $_SESSION['admin_username'] = $new_username;
                            log_security_event($pdo, 'admin_cred_change', 'medium', 'Admin username/password updated.');
                            $success_message = 'Giriş bilgileri başarıyla güncellendi.';
                        }
                    }
                } else {
                    $error_message = 'Mevcut şifre hatalı.';
                }
            }
        } elseif ($action === 'update_profile_image') {
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                try {
                    $uploaded_file = handle_image_upload($_FILES['profile_image']);
                    if (!empty($settings['profile_image'])) {
                        safe_delete_upload((string)$settings['profile_image']);
                    }
                    $chk = $pdo->prepare("SELECT setting_key FROM settings WHERE setting_key = 'profile_image'");
                    $chk->execute();
                    if ($chk->fetch()) {
                        $stmt = $pdo->prepare("UPDATE settings SET setting_value = :value WHERE setting_key = 'profile_image'");
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('profile_image', :value)");
                    }
                    $stmt->execute(['value' => $uploaded_file]);
                    $success_message = 'Profil resmi başarıyla güncellendi.';
                    $settings = get_settings($pdo);
                } catch (Exception $e) {
                    $error_message = $e->getMessage();
                }
            } else {
                $error_message = 'Lütfen geçerli bir dosya seçin.';
            }
        } elseif ($action === 'update_favicon') {
            if (isset($_FILES['site_favicon']) && $_FILES['site_favicon']['error'] !== UPLOAD_ERR_NO_FILE) {
                try {
                    $uploaded_file = handle_favicon_upload($_FILES['site_favicon']);
                    $chk = $pdo->prepare("SELECT setting_key FROM settings WHERE setting_key = 'site_favicon'");
                    $chk->execute();
                    if ($chk->fetch()) {
                        $stmt = $pdo->prepare("UPDATE settings SET setting_value = :value WHERE setting_key = 'site_favicon'");
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('site_favicon', :value)");
                    }
                    $stmt->execute(['value' => $uploaded_file]);
                    $success_message = 'Site faviconu başarıyla güncellendi.';
                    $settings = get_settings($pdo);
                } catch (Exception $e) {
                    $error_message = $e->getMessage();
                }
            } else {
                $error_message = 'Lütfen geçerli bir favicon dosyası seçin.';
            }
        } elseif ($action === 'update_db_config') {
            $db_type = trim((string)($_POST['db_type'] ?? 'sqlite'));
            $mysql_host = trim((string)($_POST['mysql_host'] ?? 'localhost'));
            $mysql_db = trim((string)($_POST['mysql_db'] ?? ''));
            $mysql_user = trim((string)($_POST['mysql_user'] ?? ''));
            $mysql_pass = (string)($_POST['mysql_pass'] ?? '');
            $migrate_data = isset($_POST['migrate_data']) && $_POST['migrate_data'] === '1';
            $migrate_mysql_to_sqlite = isset($_POST['migrate_mysql_to_sqlite']) && $_POST['migrate_mysql_to_sqlite'] === '1';

            $test_failed = false;
            $test_err = '';
            $test_pdo = null;

            if ($db_type === 'mysql' || ($db_type === 'sqlite' && $migrate_mysql_to_sqlite)) {
                if (!preg_match('/^[a-zA-Z0-9_-]+$/', $mysql_db)) {
                    $test_failed = true;
                    $test_err = 'Geçersiz MySQL veritabanı adı formatı.';
                } else {
                    try {
                        $dsn = "mysql:host={$mysql_host};dbname={$mysql_db};charset=utf8mb4";
                        $test_pdo = new PDO($dsn, $mysql_user, $mysql_pass, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_TIMEOUT => 3,
                        ]);
                        $test_pdo->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");
                    } catch (PDOException $e) {
                        $test_failed = true;
                        error_log("MySQL connection test error: " . $e->getMessage());
                        $test_err = 'Sunucu, veritabanı adı, kullanıcı adı ve şifre bilgilerinizi kontrol edin.';
                    }
                }
            }

            if ($test_failed) {
                $error_message = 'MySQL sunucusuna bağlanılamadı. ' . $test_err;
            } else {
                $new_config = [
                    'db_type' => $db_type,
                    'mysql_host' => $mysql_host,
                    'mysql_db' => $mysql_db,
                    'mysql_user' => $mysql_user,
                    'mysql_pass' => $mysql_pass,
                ];
                $config_path = __DIR__ . '/../includes/config.php';
                $content = "<?php\nreturn " . var_export($new_config, true) . ";\n";
                if (file_put_contents($config_path, $content) === false) {
                    $error_message = 'Yapılandırma dosyası (includes/config.php) yazılırken hata oluştu.';
                } else {
                    $success_message = 'Veritabanı yapılandırması kaydedildi.';

                    $tables_drop_order = [
                        'project_files', 'blog_comments', 'project_images', 'analytics',
                        'certificates', 'timeline', 'messages', 'blog',
                        '`references`', 'portfolio', 'skill_categories', 'skills',
                        'settings', 'users', 'login_attempts', 'security_logs', 'blocked_ips', 'mail_logs'
                    ];
                    $build_schemas = static function (string $pk_auto, string $suffix = ''): array {
                        return [
                            "CREATE TABLE users (id $pk_auto, username VARCHAR(191) UNIQUE NOT NULL, password_hash TEXT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE settings (setting_key VARCHAR(191) PRIMARY KEY, setting_value TEXT) $suffix",
                            "CREATE TABLE skills (id $pk_auto, name TEXT NOT NULL, percentage INTEGER NOT NULL, category TEXT NOT NULL, name_en TEXT DEFAULT NULL) $suffix",
                            "CREATE TABLE skill_categories (id $pk_auto, name VARCHAR(191) UNIQUE NOT NULL, name_en TEXT DEFAULT NULL) $suffix",
                            "CREATE TABLE portfolio (id $pk_auto, title TEXT NOT NULL, title_en TEXT DEFAULT NULL, description TEXT NOT NULL, description_en TEXT DEFAULT NULL, content TEXT DEFAULT NULL, content_en TEXT DEFAULT NULL, file_path TEXT DEFAULT NULL, image_path TEXT NOT NULL, project_link TEXT DEFAULT NULL, slug VARCHAR(191) UNIQUE, category TEXT DEFAULT NULL, views INTEGER DEFAULT 0, has_privacy_policy INTEGER DEFAULT 0, privacy_policy TEXT DEFAULT NULL, privacy_policy_en TEXT DEFAULT NULL, demo_slug VARCHAR(191) DEFAULT NULL, demo_type VARCHAR(20) DEFAULT 'none', demo_html TEXT DEFAULT NULL, date_added DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE `references` (id $pk_auto, name TEXT NOT NULL, title TEXT DEFAULT NULL, title_en TEXT DEFAULT NULL, company TEXT DEFAULT NULL, contact_info TEXT DEFAULT NULL, display_order INTEGER DEFAULT 0, date_added DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE blog (id $pk_auto, title TEXT NOT NULL, title_en TEXT DEFAULT NULL, slug VARCHAR(191) UNIQUE NOT NULL, content TEXT NOT NULL, content_en TEXT DEFAULT NULL, image_path TEXT DEFAULT NULL, views INTEGER DEFAULT 0, date_added DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE messages (id $pk_auto, name TEXT NOT NULL, email TEXT NOT NULL, message TEXT NOT NULL, is_read INTEGER DEFAULT 0, ip_address VARCHAR(45) DEFAULT NULL, email_status VARCHAR(20) DEFAULT 'pending', email_error TEXT DEFAULT NULL, email_sent_at DATETIME DEFAULT NULL, date_sent DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE timeline (id $pk_auto, type TEXT NOT NULL, title TEXT NOT NULL, title_en TEXT DEFAULT NULL, institution TEXT NOT NULL, institution_en TEXT DEFAULT NULL, date_range TEXT DEFAULT NULL, description TEXT DEFAULT NULL, description_en TEXT DEFAULT NULL, display_order INTEGER DEFAULT 0) $suffix",
                            "CREATE TABLE certificates (id $pk_auto, title TEXT NOT NULL, title_en TEXT DEFAULT NULL, issuer TEXT NOT NULL, date_issued TEXT DEFAULT NULL, image_path TEXT DEFAULT NULL, link TEXT DEFAULT NULL) $suffix",
                            "CREATE TABLE analytics (id $pk_auto, visit_date DATE UNIQUE NOT NULL, page_views INTEGER DEFAULT 0, unique_visitors INTEGER DEFAULT 0) $suffix",
                            "CREATE TABLE project_images (id $pk_auto, project_id INTEGER NOT NULL, image_path TEXT NOT NULL, display_order INTEGER DEFAULT 0) $suffix",
                            "CREATE TABLE blog_comments (id $pk_auto, post_id INTEGER NOT NULL, name TEXT NOT NULL, email TEXT NOT NULL, comment TEXT NOT NULL, is_approved INTEGER DEFAULT 0, date_added DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE project_files (id $pk_auto, project_id INTEGER NOT NULL, file_path TEXT NOT NULL, file_label TEXT NOT NULL, file_label_en TEXT NOT NULL, display_order INTEGER DEFAULT 0) $suffix",
                            "CREATE TABLE login_attempts (id $pk_auto, ip_address VARCHAR(45) NOT NULL, username VARCHAR(100) DEFAULT '', is_successful INTEGER DEFAULT 0, attempt_time DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE security_logs (id $pk_auto, event_type VARCHAR(60) NOT NULL, severity VARCHAR(20) NOT NULL DEFAULT 'medium', ip_address VARCHAR(45) NOT NULL, request_uri TEXT DEFAULT NULL, user_agent VARCHAR(255) DEFAULT NULL, details TEXT DEFAULT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE blocked_ips (id $pk_auto, ip_address VARCHAR(45) UNIQUE NOT NULL, reason VARCHAR(255) DEFAULT NULL, blocked_by VARCHAR(100) DEFAULT 'system', expires_at DATETIME DEFAULT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                            "CREATE TABLE mail_logs (id $pk_auto, message_id INTEGER DEFAULT NULL, mail_type VARCHAR(40) NOT NULL DEFAULT 'contact', recipient VARCHAR(191) NOT NULL, subject VARCHAR(255) NOT NULL, status VARCHAR(20) NOT NULL, error_message TEXT DEFAULT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) $suffix",
                        ];
                    };
                    $tables_copy = array_reverse($tables_drop_order);

                    if ($db_type === 'mysql' && $migrate_data && $test_pdo instanceof PDO) {
                        try {
                            $sqlite_pdo = new PDO("sqlite:" . __DIR__ . '/../data/site.db');
                            $sqlite_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                            $sqlite_pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

                            $test_pdo->exec("ALTER DATABASE `{$mysql_db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                            $test_pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
                            foreach ($tables_drop_order as $t) {
                                $test_pdo->exec("DROP TABLE IF EXISTS $t");
                            }
                            $test_pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                            foreach ($build_schemas('INT AUTO_INCREMENT PRIMARY KEY', 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci') as $sql) {
                                $test_pdo->exec($sql);
                            }
                            foreach ($tables_copy as $table) {
                                $rows = $sqlite_pdo->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
                                if (!empty($rows)) {
                                    $columns = array_keys($rows[0]);
                                    $col_list = implode(', ', array_map(static fn(string $c): string => "`$c`", $columns));
                                    $param_list = implode(', ', array_map(static fn(string $c): string => ":$c", $columns));
                                    $ins_stmt = $test_pdo->prepare("INSERT INTO $table ($col_list) VALUES ($param_list)");
                                    foreach ($rows as $row) {
                                        $ins_stmt->execute($row);
                                    }
                                }
                            }
                            $success_message .= ' SQLite verileri MySQL veritabanına aktarıldı.';
                        } catch (Throwable $ex) {
                            error_log("SQLite to MySQL migration error: " . $ex->getMessage());
                            $error_message .= ' Veri aktarımı sırasında bir hata oluştu.';
                        }
                    } elseif ($db_type === 'sqlite' && $migrate_mysql_to_sqlite && $test_pdo instanceof PDO) {
                        try {
                            $sqlite_pdo = new PDO("sqlite:" . __DIR__ . '/../data/site.db');
                            $sqlite_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                            $sqlite_pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

                            foreach ($tables_drop_order as $t) {
                                $sqlite_pdo->exec("DROP TABLE IF EXISTS $t");
                            }
                            foreach ($build_schemas('INTEGER PRIMARY KEY AUTOINCREMENT') as $sql) {
                                $sqlite_pdo->exec($sql);
                            }
                            foreach ($tables_copy as $table) {
                                $rows = $test_pdo->query("SELECT * FROM $table")->fetchAll(PDO::FETCH_ASSOC);
                                if (!empty($rows)) {
                                    $columns = array_keys($rows[0]);
                                    $col_list = implode(', ', array_map(static fn(string $c): string => "`$c`", $columns));
                                    $param_list = implode(', ', array_map(static fn(string $c): string => ":$c", $columns));
                                    $ins_stmt = $sqlite_pdo->prepare("INSERT INTO $table ($col_list) VALUES ($param_list)");
                                    foreach ($rows as $row) {
                                        $ins_stmt->execute($row);
                                    }
                                }
                            }
                            $success_message .= ' MySQL verileri SQLite veritabanına aktarıldı.';
                        } catch (Throwable $ex) {
                            error_log("MySQL to SQLite migration error: " . $ex->getMessage());
                            $error_message .= ' Veri aktarımı sırasında bir hata oluştu.';
                        }
                    }

                    $_SESSION['db_success_msg'] = $success_message;
                    header("Location: index.php");
                    exit;
                }
            }
        }
    }
}

// Dashboard analytics & KPIs
$today = date('Y-m-d');
$stmt_today = $pdo->prepare("SELECT page_views, unique_visitors FROM analytics WHERE visit_date = :today");
$stmt_today->execute(['today' => $today]);
$stats_today = $stmt_today->fetch() ?: ['page_views' => 0, 'unique_visitors' => 0];
$total_views = (int)($pdo->query("SELECT COALESCE(SUM(page_views), 0) FROM analytics")->fetchColumn());
$unread_msg = (int)($pdo->query("SELECT COUNT(*) FROM messages WHERE is_read = 0")->fetchColumn());
$recent_messages = $pdo->query("SELECT id, name, email, is_read, email_status, date_sent FROM messages ORDER BY date_sent DESC LIMIT 4")->fetchAll(PDO::FETCH_ASSOC);

// Last 7 days visitor chart
$chart_days = [];
$max_views = 1;
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $stmt_d = $pdo->prepare("SELECT page_views FROM analytics WHERE visit_date = :d");
    $stmt_d->execute(['d' => $d]);
    $v = (int)($stmt_d->fetchColumn() ?: 0);
    if ($v > $max_views) {
        $max_views = $v;
    }
    $chart_days[] = ['label' => date('d.m', strtotime($d)), 'views' => $v];
}

$health_checks = get_security_health_checks($pdo, $settings);
$sec_ok = count(array_filter($health_checks, static fn(array $c): bool => $c['ok']));
$sec_total = count($health_checks);
$mail_enabled = ($settings['mail_enabled'] ?? '0') === '1';
$llms_path = __DIR__ . '/../llms.txt';
$llms_mtime = is_file($llms_path) ? date('d.m.Y H:i', (int)filemtime($llms_path)) : 'Oluşturulmadı';

$driver_name = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
$active_db_label = ($driver_name === 'mysql') ? 'MySQL' : 'SQLite';
$token = generate_csrf_token();

$admin_page_title = 'Genel Ayarlar & İstatistikler';
$active_page = 'dashboard';
require __DIR__ . '/partials/header.php';
?>
<h2>Genel Bakış & Ayarlar</h2>
<p class="main-subtitle">Ziyaretçi istatistiklerini izleyin ve site ayarlarını, çevirileri, SEO dosyalarını ve veritabanını yönetin.</p>

<?php require __DIR__ . '/partials/alerts.php'; ?>

<!-- KPI Grid -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-label">Bugün Gösterim</span><?php echo admin_icon('eye', 'btn-svg'); ?></div>
        <div class="stat-value"><?php echo (int)$stats_today['page_views']; ?></div>
        <div class="stat-hint">Tekil: <?php echo (int)$stats_today['unique_visitors']; ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-label">Toplam Gösterim</span><?php echo admin_icon('trend', 'btn-svg'); ?></div>
        <div class="stat-value"><?php echo $total_views; ?></div>
        <div class="stat-hint">Tüm zamanlar</div>
    </div>
    <div class="stat-card <?php echo $unread_msg > 0 ? 'is-highlight' : ''; ?>">
        <div class="stat-card-top"><span class="stat-label">Okunmamış Mesaj</span><?php echo admin_icon('messages', 'btn-svg'); ?></div>
        <div class="stat-value"><?php echo $unread_msg; ?></div>
        <div class="stat-hint"><a href="messages.php" style="color:var(--accent);text-decoration:none;">Gelen kutusuna git</a></div>
    </div>
    <div class="stat-card">
        <div class="stat-card-top"><span class="stat-label">Güvenlik & E-posta</span><?php echo admin_icon('shield', 'btn-svg'); ?></div>
        <div class="stat-value"><?php echo $sec_ok; ?>/<?php echo $sec_total; ?></div>
        <div class="stat-hint">Oto-mail: <?php echo $mail_enabled ? 'Aktif' : 'Kapalı'; ?></div>
    </div>
</div>

<!-- Chart & Recent Messages -->
<div class="grid grid-2 mb-1">
    <div class="card">
        <h3>Son 7 Günlük Ziyaret</h3>
        <div class="chart-bars">
            <?php foreach ($chart_days as $day): ?>
                <?php $pct = $day['views'] > 0 ? max(8, (int)round(($day['views'] / $max_views) * 100)) : 3; ?>
                <div class="chart-col">
                    <span class="chart-bar-val"><?php echo $day['views']; ?></span>
                    <div class="chart-bar-track">
                        <div class="chart-bar-fill" style="height: <?php echo $pct; ?>%;"></div>
                    </div>
                    <span class="chart-bar-lbl"><?php echo escape($day['label']); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
            <h3 style="margin:0;border:none;padding:0;">Son Mesajlar</h3>
            <a href="messages.php" class="btn btn-xs btn-secondary">Tümü</a>
        </div>
        <?php if (count($recent_messages) === 0): ?>
            <p class="empty-text">Henüz mesaj yok.</p>
        <?php else: ?>
            <div class="mini-list">
                <?php foreach ($recent_messages as $rm): ?>
                    <div class="mini-list-item">
                        <div style="min-width:0;">
                            <strong style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo escape((string)$rm['name']); ?></strong>
                            <small style="color:var(--text-muted);font-family:var(--font-mono);"><?php echo escape(date('d.m H:i', strtotime((string)$rm['date_sent']))); ?></small>
                        </div>
                        <span class="badge <?php echo (int)$rm['is_read'] === 0 ? '' : 'badge-muted'; ?>">
                            <?php echo (int)$rm['is_read'] === 0 ? 'Yeni' : 'Okundu'; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Tabbed Settings -->
<div class="admin-tabs" role="tablist">
    <button type="button" class="admin-tab-btn active" data-tab="general">Genel Bilgiler</button>
    <button type="button" class="admin-tab-btn" data-tab="media">Profil & Favicon</button>
    <button type="button" class="admin-tab-btn" data-tab="seo">Çeviri & SEO (llms.txt)</button>
    <button type="button" class="admin-tab-btn" data-tab="account">Hesap & Parola</button>
    <button type="button" class="admin-tab-btn" data-tab="database">Veritabanı & Yedek</button>
</div>

<!-- Tab: General -->
<div class="admin-tab-panel active" id="tab-general">
    <div class="card">
        <h3>Kişisel Bilgiler, Sosyal Bağlantılar & Tema Renkleri</h3>
        <form action="index.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
            <input type="hidden" name="action" value="update_settings">

            <div class="grid grid-2-eq" style="gap:14px;">
                <div class="form-group">
                    <label for="site_title">Site Başlığı</label>
                    <input type="text" id="site_title" name="site_title" value="<?php echo escape($settings['site_title'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="admin_name">Adınız Soyadınız</label>
                    <input type="text" id="admin_name" name="admin_name" value="<?php echo escape($settings['admin_name'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="logo_text">Logo Metni</label>
                    <input type="text" id="logo_text" name="logo_text" value="<?php echo escape($settings['logo_text'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="email">E-posta Adresi</label>
                    <input type="email" id="email" name="email" value="<?php echo escape($settings['email'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="admin_title">Unvanınız (TR)</label>
                    <input type="text" id="admin_title" name="admin_title" value="<?php echo escape($settings['admin_title'] ?? ''); ?>" required>
                </div>
                <div class="form-group">
                    <label for="admin_title_en">Unvanınız (EN)</label>
                    <input type="text" id="admin_title_en" name="admin_title_en" value="<?php echo escape($settings['admin_title_en'] ?? ''); ?>">
                </div>
            </div>

            <div class="grid grid-2-eq" style="gap:14px;">
                <div class="form-group">
                    <label for="about_text">Hakkımda Yazısı (TR)</label>
                    <textarea id="about_text" name="about_text" rows="4" required><?php echo escape($settings['about_text'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label for="about_text_en">Hakkımda Yazısı (EN)</label>
                    <textarea id="about_text_en" name="about_text_en" rows="4"><?php echo escape($settings['about_text_en'] ?? ''); ?></textarea>
                </div>
            </div>

            <div style="padding:14px;background:var(--bg-subtle);border:1px solid var(--border-color);border-radius:var(--radius-sm);margin-bottom:16px;">
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px;">
                    <label style="display:flex;align-items:center;gap:8px;margin:0;font-weight:600;font-size:0.86rem;cursor:pointer;color:var(--text-primary);">
                        <input type="checkbox" name="status_badge_enabled" value="1" <?php echo ($settings['status_badge_enabled'] ?? '1') !== '0' ? 'checked' : ''; ?> style="width:auto;cursor:pointer;">
                        Hero Durum Rozetini Göster
                    </label>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <label for="status_badge_color" style="margin:0;font-size:0.8rem;color:var(--text-secondary);">Nokta Rengi:</label>
                        <select id="status_badge_color" name="status_badge_color" style="width:auto;padding:6px 10px;font-size:0.82rem;background:var(--bg-main);border:1px solid var(--border-color);border-radius:var(--radius-sm);color:var(--text-primary);">
                            <option value="green" <?php echo ($settings['status_badge_color'] ?? 'green') === 'green' ? 'selected' : ''; ?>>Yeşil (Müsait / Açık)</option>
                            <option value="amber" <?php echo ($settings['status_badge_color'] ?? 'green') === 'amber' ? 'selected' : ''; ?>>Sarı (Meşgul / Sınırlı)</option>
                            <option value="red" <?php echo ($settings['status_badge_color'] ?? 'green') === 'red' ? 'selected' : ''; ?>>Kırmızı (Kapalı)</option>
                            <option value="muted" <?php echo ($settings['status_badge_color'] ?? 'green') === 'muted' ? 'selected' : ''; ?>>Gri (Nötr)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-2-eq" style="gap:12px;">
                    <div class="form-group" style="margin:0;">
                        <label for="status_badge_text">Durum Rozeti Metni (TR)</label>
                        <input type="text" id="status_badge_text" name="status_badge_text" value="<?php echo escape($settings['status_badge_text'] ?? 'İş birliklerine ve yeni projelere açık'); ?>" placeholder="Örn: İş birliklerine ve yeni projelere açık">
                    </div>
                    <div class="form-group" style="margin:0;">
                        <label for="status_badge_text_en">Durum Rozeti Metni (EN)</label>
                        <input type="text" id="status_badge_text_en" name="status_badge_text_en" value="<?php echo escape($settings['status_badge_text_en'] ?? 'Open to collaborations & new projects'); ?>" placeholder="Boş bırakırsanız otomatik çevrilir">
                    </div>
                </div>
            </div>

            <div class="grid grid-3" style="gap:14px;">
                <div class="form-group">
                    <label for="github_link">GitHub Linki</label>
                    <input type="url" id="github_link" name="github_link" value="<?php echo escape($settings['github_link'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="linkedin_link">LinkedIn Linki</label>
                    <input type="url" id="linkedin_link" name="linkedin_link" value="<?php echo escape($settings['linkedin_link'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label for="instagram_link">Instagram Linki</label>
                    <input type="url" id="instagram_link" name="instagram_link" value="<?php echo escape($settings['instagram_link'] ?? ''); ?>">
                </div>
            </div>

            <div class="grid grid-2-eq" style="gap:14px;margin-bottom:16px;">
                <div class="form-group" style="margin:0;">
                    <label for="theme_color">Karanlık Mod Ana Renk</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <input type="color" id="theme_color" name="theme_color" value="<?php echo escape(sanitize_hex_color($settings['theme_color'] ?? '#E07A4F', '#E07A4F')); ?>" style="width:46px;height:36px;padding:0;border:none;cursor:pointer;border-radius:6px;">
                        <span style="font-family:var(--font-mono);font-size:0.84rem;"><?php echo escape($settings['theme_color'] ?? '#E07A4F'); ?></span>
                    </div>
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="theme_secondary_color">Karanlık Mod İkincil Renk</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <input type="color" id="theme_secondary_color" name="theme_secondary_color" value="<?php echo escape(sanitize_hex_color($settings['theme_secondary_color'] ?? '#EE8C62', '#EE8C62')); ?>" style="width:46px;height:36px;padding:0;border:none;cursor:pointer;border-radius:6px;">
                        <span style="font-family:var(--font-mono);font-size:0.84rem;"><?php echo escape($settings['theme_secondary_color'] ?? '#EE8C62'); ?></span>
                    </div>
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="theme_color_light">Aydınlık Mod Ana Renk</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <input type="color" id="theme_color_light" name="theme_color_light" value="<?php echo escape(sanitize_hex_color($settings['theme_color_light'] ?? '#C2572B', '#C2572B')); ?>" style="width:46px;height:36px;padding:0;border:none;cursor:pointer;border-radius:6px;">
                        <span style="font-family:var(--font-mono);font-size:0.84rem;"><?php echo escape($settings['theme_color_light'] ?? '#C2572B'); ?></span>
                    </div>
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="theme_secondary_color_light">Aydınlık Mod İkincil Renk</label>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <input type="color" id="theme_secondary_color_light" name="theme_secondary_color_light" value="<?php echo escape(sanitize_hex_color($settings['theme_secondary_color_light'] ?? '#A34520', '#A34520')); ?>" style="width:46px;height:36px;padding:0;border:none;cursor:pointer;border-radius:6px;">
                        <span style="font-family:var(--font-mono);font-size:0.84rem;"><?php echo escape($settings['theme_secondary_color_light'] ?? '#A34520'); ?></span>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Ayarları Kaydet</button>
        </form>
    </div>
</div>

<!-- Tab: Media -->
<div class="admin-tab-panel" id="tab-media">
    <div class="grid grid-2-eq">
        <div class="card">
            <h3>Profil Resmi</h3>
            <div class="profile-preview-wrapper">
                <?php if (!empty($settings['profile_image']) && file_exists(__DIR__ . '/../uploads/' . $settings['profile_image'])): ?>
                    <img src="../uploads/<?php echo escape($settings['profile_image']); ?>" alt="Profil" class="admin-profile-preview">
                <?php else: ?>
                    <div class="admin-profile-placeholder">Resim Yok</div>
                <?php endif; ?>
            </div>
            <form action="index.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="update_profile_image">
                <div class="form-group">
                    <label for="profile_image">Yeni Profil Resmi (JPG, PNG, GIF, WEBP)</label>
                    <input type="file" id="profile_image" name="profile_image" accept="image/jpeg,image/png,image/gif,image/webp" required>
                </div>
                <button type="submit" class="btn btn-secondary btn-block">Yükle</button>
            </form>
        </div>

        <div class="card">
            <h3>Site Favicon</h3>
            <div class="profile-preview-wrapper" style="min-height:112px;align-items:center;">
                <?php if (!empty($settings['site_favicon']) && file_exists(__DIR__ . '/../uploads/' . $settings['site_favicon'])): ?>
                    <img src="../uploads/<?php echo escape($settings['site_favicon']); ?>?v=<?php echo (int)@filemtime(__DIR__ . '/../uploads/' . $settings['site_favicon']); ?>" alt="Favicon" style="width:48px;height:48px;border-radius:8px;border:1px solid var(--border-color);padding:6px;background:var(--bg-subtle);object-fit:contain;">
                <?php else: ?>
                    <div class="admin-profile-placeholder" style="width:64px;height:64px;">Yok</div>
                <?php endif; ?>
            </div>
            <form action="index.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="update_favicon">
                <div class="form-group">
                    <label for="site_favicon">Favicon Seç (ICO, PNG, JPG, WEBP)</label>
                    <input type="file" id="site_favicon" name="site_favicon" accept=".ico,.png,.jpg,.jpeg,.webp,image/x-icon,image/vnd.microsoft.icon,image/png,image/jpeg,image/webp" required>
                    <div class="form-hint">Maks. 5 MB. .ico dosyaları otomatik olarak kök /favicon.ico konumuna da kopyalanır. SVG dosyaları XSS güvenliği nedeniyle engellenmiştir.</div>
                </div>
                <button type="submit" class="btn btn-secondary btn-block">Yükle</button>
            </form>
        </div>
    </div>
</div>

<!-- Tab: SEO & Translations -->
<div class="admin-tab-panel" id="tab-seo">
    <div class="grid grid-2-eq">
        <div class="card">
            <h3>Otomatik llms.txt & Keşif Dosyaları</h3>
            <p class="form-hint" style="margin-bottom:14px;">İçerikler (projeler, blog, yetenekler, eğitim, sertifikalar) güncellendiğinde <code>llms.txt</code> ve <code>llms-full.txt</code> otomatik olarak yeniden üretilir. Son güncelleme: <strong><?php echo escape($llms_mtime); ?></strong></p>
            <div class="mini-list mb-1">
                <div class="mini-list-item"><span>llms.txt (AI Dizin)</span><a href="../llms.txt" target="_blank" rel="noopener noreferrer" class="badge">Görüntüle</a></div>
                <div class="mini-list-item"><span>llms-full.txt (Tam Profil)</span><a href="../llms-full.txt" target="_blank" rel="noopener noreferrer" class="badge">Görüntüle</a></div>
                <div class="mini-list-item"><span>robots.txt</span><a href="../robots.txt" target="_blank" rel="noopener noreferrer" class="badge">Görüntüle</a></div>
                <div class="mini-list-item"><span>sitemap.xml</span><a href="../sitemap.xml" target="_blank" rel="noopener noreferrer" class="badge">Görüntüle</a></div>
                <div class="mini-list-item"><span>.well-known/security.txt</span><a href="../.well-known/security.txt" target="_blank" rel="noopener noreferrer" class="badge">Görüntüle</a></div>
            </div>
            <form action="index.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="sync_llms">
                <button type="submit" class="btn btn-primary btn-block"><?php echo admin_icon('refresh', 'btn-svg'); ?> llms.txt Dosyalarını Şimdi Yenile</button>
            </form>
        </div>

        <div class="card">
            <h3>Eksik Otomatik Çevirileri Tamamla</h3>
            <p class="form-hint" style="margin-bottom:16px;">Zaman çizelgesi, projeler, blog, yetenekler ve sertifikalarda boş kalmış İngilizce (<code>*_en</code>) alanları Google Translate / MyMemory üzerinden otomatik olarak doldurur.</p>
            <form action="index.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="sync_translations">
                <button type="submit" class="btn btn-secondary btn-block"><?php echo admin_icon('globe', 'btn-svg'); ?> Eksik Çevirileri Otomatik Tamamla</button>
            </form>
        </div>
    </div>
</div>

<!-- Tab: Account -->
<div class="admin-tab-panel" id="tab-account">
    <div class="card" style="max-width:560px;">
        <h3>Giriş Bilgilerini Güncelle</h3>
        <form action="index.php" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
            <input type="hidden" name="action" value="update_password">
            <div class="form-group">
                <label for="new_username">Kullanıcı Adı</label>
                <input type="text" id="new_username" name="new_username" value="<?php echo escape((string)$_SESSION['admin_username']); ?>" required autocomplete="username">
            </div>
            <div class="form-group">
                <label for="old_password">Mevcut Şifre</label>
                <input type="password" id="old_password" name="old_password" required autocomplete="current-password">
            </div>
            <div class="form-group">
                <label for="new_password">Yeni Şifre (En az 8 karakter, değiştirmek istemiyorsanız boş bırakın)</label>
                <input type="password" id="new_password" name="new_password" minlength="8" autocomplete="new-password">
            </div>
            <div class="form-group">
                <label for="confirm_password">Yeni Şifre (Tekrar)</label>
                <input type="password" id="confirm_password" name="confirm_password" minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary">Bilgileri Güncelle</button>
        </form>
    </div>
</div>

<!-- Tab: Database -->
<div class="admin-tab-panel" id="tab-database">
    <div class="grid grid-2-eq">
        <div class="card">
            <h3>Veritabanı Yapılandırması (Aktif: <?php echo escape($active_db_label); ?>)</h3>
            <form action="index.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                <input type="hidden" name="action" value="update_db_config">
                <div class="form-group">
                    <label for="db_type">Veritabanı Türü</label>
                    <select id="db_type" name="db_type" onchange="toggleMysqlFields()">
                        <option value="sqlite" <?php echo ($config['db_type'] ?? 'sqlite') === 'sqlite' ? 'selected' : ''; ?>>SQLite (Dosya Tabanlı)</option>
                        <option value="mysql" <?php echo ($config['db_type'] ?? 'sqlite') === 'mysql' ? 'selected' : ''; ?>>MySQL (Sunucu Tabanlı)</option>
                    </select>
                </div>
                <div id="migrate-sqlite-to-mysql-group" class="form-group" style="display:<?php echo ($config['db_type'] ?? 'sqlite') === 'mysql' ? 'flex' : 'none'; ?>;align-items:center;gap:8px;">
                    <input type="checkbox" id="migrate_data" name="migrate_data" value="1" style="width:auto;">
                    <label for="migrate_data" style="margin:0;">SQLite verilerini MySQL'e aktar</label>
                </div>
                <div id="migrate-mysql-to-sqlite-group" class="form-group" style="display:<?php echo ($config['db_type'] ?? 'sqlite') === 'sqlite' ? 'flex' : 'none'; ?>;align-items:center;gap:8px;">
                    <input type="checkbox" id="migrate_mysql_to_sqlite" name="migrate_mysql_to_sqlite" value="1" onchange="toggleMysqlFields()" style="width:auto;">
                    <label for="migrate_mysql_to_sqlite" style="margin:0;">MySQL verilerini SQLite'a aktar</label>
                </div>
                <div id="mysql-fields-wrapper" style="display:<?php echo ($config['db_type'] ?? 'sqlite') === 'mysql' ? 'block' : 'none'; ?>;">
                    <div class="form-group"><label for="mysql_host">MySQL Host</label><input type="text" id="mysql_host" name="mysql_host" value="<?php echo escape((string)($config['mysql_host'] ?? 'localhost')); ?>"></div>
                    <div class="form-group"><label for="mysql_db">MySQL Veritabanı Adı</label><input type="text" id="mysql_db" name="mysql_db" value="<?php echo escape((string)($config['mysql_db'] ?? 'kisiselsite')); ?>"></div>
                    <div class="form-group"><label for="mysql_user">MySQL Kullanıcı</label><input type="text" id="mysql_user" name="mysql_user" value="<?php echo escape((string)($config['mysql_user'] ?? 'root')); ?>"></div>
                    <div class="form-group"><label for="mysql_pass">MySQL Şifre</label><input type="password" id="mysql_pass" name="mysql_pass" value="<?php echo escape((string)($config['mysql_pass'] ?? '')); ?>"></div>
                </div>
                <button type="submit" class="btn btn-secondary btn-block">Yapılandırmayı Kaydet</button>
            </form>
        </div>

        <div class="card">
            <h3>Yedekleme</h3>
            <p class="form-hint" style="margin-bottom:16px;">SQLite veritabanı dosyanızın (<code>data/site.db</code>) anlık yedeğini güvenli CSRF korumalı bağlantı ile indirin.</p>
            <a href="index.php?action=backup_db&csrf=<?php echo urlencode($token); ?>" class="btn btn-primary btn-block">Veritabanını Yedekle (.db)</a>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.admin-tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const target = btn.getAttribute('data-tab');
        document.querySelectorAll('.admin-tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.admin-tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        const panel = document.getElementById('tab-' + target);
        if (panel) panel.classList.add('active');
    });
});
function toggleMysqlFields() {
    const dbType = document.getElementById('db_type').value;
    const m2s = document.getElementById('migrate_mysql_to_sqlite')?.checked;
    document.getElementById('migrate-sqlite-to-mysql-group').style.display = dbType === 'mysql' ? 'flex' : 'none';
    document.getElementById('migrate-mysql-to-sqlite-group').style.display = dbType === 'sqlite' ? 'flex' : 'none';
    document.getElementById('mysql-fields-wrapper').style.display = (dbType === 'mysql' || m2s) ? 'block' : 'none';
}
</script>

<?php require __DIR__ . '/partials/footer.php'; ?>
