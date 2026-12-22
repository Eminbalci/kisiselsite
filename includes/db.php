<?php
declare(strict_types=1);

// Prevent direct access to includes
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) {
    header("HTTP/1.1 404 Not Found");
    exit();
}

$config_file = __DIR__ . '/config.php';
if (!file_exists($config_file)) {
    $default_config = [
        'db_type' => 'sqlite',
        'mysql_host' => 'localhost',
        'mysql_db' => 'kisiselsite',
        'mysql_user' => 'root',
        'mysql_pass' => '',
    ];
    file_put_contents($config_file, "<?php\nreturn " . var_export($default_config, true) . ";\n");
}
$config = require $config_file;

$db_dir = __DIR__ . '/../data';
$db_file = $db_dir . '/site.db';

// Ensure data folder exists
if (!file_exists($db_dir)) {
    mkdir($db_dir, 0755, true);
}

$pdo = null;
$db_error = '';
$is_fallback = false;

// 1. Try MySQL if selected
if (isset($config['db_type']) && $config['db_type'] === 'mysql') {
    try {
        $dsn = "mysql:host=" . $config['mysql_host'] . ";dbname=" . $config['mysql_db'] . ";charset=utf8mb4";
        $pdo = new PDO($dsn, (string)$config['mysql_user'], (string)$config['mysql_pass'], [
            PDO::ATTR_TIMEOUT => 3,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
        $pdo->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");
        $pdo->exec("SET SESSION collation_connection = 'utf8mb4_unicode_ci'");
    } catch (PDOException $e) {
        $db_error = "MySQL connection failed. Falling back to local SQLite database.";
        error_log("Database error (MySQL): " . $e->getMessage());
        $is_fallback = true;
    }
}

// 2. Fallback to SQLite if MySQL failed or SQLite is selected
if ($pdo === null) {
    try {
        $pdo = new PDO("sqlite:" . $db_file);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec("PRAGMA foreign_keys = ON;");
    } catch (PDOException $e) {
        error_log("Database error (SQLite): " . $e->getMessage());
        http_response_code(500);
        die("Veritabanı bağlantı hatası oluştu. Lütfen daha sonra tekrar deneyiniz.");
    }
}

// Store fallback warning in session for admin alerts
if ($is_fallback) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['db_fallback_warning'] = $db_error;
}

/**
 * Initialize and migrate database schema if not already initialized
 */
try {
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $pk_auto = ($driver === 'mysql') ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';

    // Quick check whether core tables exist to avoid executing schema DDL on every single request
    $table_check_query = ($driver === 'mysql')
        ? "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'"
        : "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='users'";
    
    $tables_exist = (int)$pdo->query($table_check_query)->fetchColumn() > 0;

    if (!$tables_exist) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id $pk_auto,
            username VARCHAR(191) UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(191) PRIMARY KEY,
            setting_value TEXT
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS skills (
            id $pk_auto,
            name TEXT NOT NULL,
            name_en TEXT DEFAULT NULL,
            percentage INTEGER NOT NULL,
            category TEXT NOT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS portfolio (
            id $pk_auto,
            title TEXT NOT NULL,
            title_en TEXT DEFAULT NULL,
            slug VARCHAR(191) UNIQUE NOT NULL,
            description TEXT NOT NULL,
            description_en TEXT DEFAULT NULL,
            content TEXT DEFAULT NULL,
            content_en TEXT DEFAULT NULL,
            image_path TEXT NOT NULL,
            file_path TEXT DEFAULT NULL,
            project_link TEXT,
            category TEXT DEFAULT NULL,
            views INTEGER DEFAULT 0,
            has_privacy_policy INTEGER DEFAULT 0,
            privacy_policy TEXT DEFAULT NULL,
            privacy_policy_en TEXT DEFAULT NULL,
            demo_slug VARCHAR(191) DEFAULT NULL,
            demo_type VARCHAR(20) DEFAULT 'none',
            demo_html TEXT DEFAULT NULL,
            date_added DATETIME DEFAULT CURRENT_TIMESTAMP
        )");
        
        $pdo->exec("CREATE TABLE IF NOT EXISTS `references` (
            id $pk_auto,
            name TEXT NOT NULL,
            title TEXT,
            title_en TEXT,
            company TEXT,
            contact_info TEXT,
            display_order INTEGER DEFAULT 0,
            date_added DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS skill_categories (
            id $pk_auto,
            name VARCHAR(191) UNIQUE NOT NULL,
            name_en TEXT DEFAULT NULL
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog (
            id $pk_auto,
            title TEXT NOT NULL,
            title_en TEXT,
            slug VARCHAR(191) UNIQUE NOT NULL,
            content TEXT NOT NULL,
            content_en TEXT,
            image_path TEXT,
            views INTEGER DEFAULT 0,
            date_added DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
            id $pk_auto,
            name TEXT NOT NULL,
            email TEXT NOT NULL,
            message TEXT NOT NULL,
            is_read INTEGER DEFAULT 0,
            ip_address VARCHAR(45) DEFAULT NULL,
            email_status VARCHAR(20) DEFAULT 'pending',
            email_error TEXT DEFAULT NULL,
            email_sent_at DATETIME DEFAULT NULL,
            date_sent DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS timeline (
            id $pk_auto,
            type TEXT NOT NULL,
            title TEXT NOT NULL,
            title_en TEXT,
            institution TEXT NOT NULL,
            institution_en TEXT,
            date_range TEXT,
            description TEXT,
            description_en TEXT,
            display_order INTEGER DEFAULT 0
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS certificates (
            id $pk_auto,
            title TEXT NOT NULL,
            title_en TEXT,
            issuer TEXT NOT NULL,
            date_issued TEXT,
            image_path TEXT,
            link TEXT
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS analytics (
            id $pk_auto,
            visit_date DATE UNIQUE NOT NULL,
            page_views INTEGER DEFAULT 0,
            unique_visitors INTEGER DEFAULT 0
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS project_images (
            id $pk_auto,
            project_id INTEGER NOT NULL,
            image_path TEXT NOT NULL,
            display_order INTEGER DEFAULT 0
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS blog_comments (
            id $pk_auto,
            post_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            email TEXT NOT NULL,
            comment TEXT NOT NULL,
            is_approved INTEGER DEFAULT 0,
            date_added DATETIME DEFAULT CURRENT_TIMESTAMP
        )");

        $pdo->exec("CREATE TABLE IF NOT EXISTS project_files (
            id $pk_auto,
            project_id INTEGER NOT NULL,
            file_path TEXT NOT NULL,
            file_label TEXT NOT NULL,
            file_label_en TEXT NOT NULL,
            display_order INTEGER DEFAULT 0
        )");

        // Seed default admin if empty
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM users");
        if ((int)$stmt->fetchColumn() === 0) {
            $default_username = 'admin';
            $hash = password_hash('AdminPassword123!', PASSWORD_DEFAULT);
            
            $insert_stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (:username, :password)");
            $insert_stmt->execute([
                'username' => $default_username,
                'password' => $hash
            ]);
        }

        // Seed default settings
        $default_settings = [
            'site_title' => 'My Personal Portfolio',
            'admin_name' => 'Alex Morgan',
            'admin_title' => 'Full Stack Developer & UI/UX Designer',
            'logo_text' => 'Portfolio',
            'about_text' => 'Hello! I am a passionate developer dedicated to building beautiful, responsive, and secure web applications.',
            'profile_image' => '',
            'site_favicon' => '',
            'theme_color' => '#E07A4F',
            'theme_secondary_color' => '#EE8C62',
            'theme_color_light' => '#C2572B',
            'theme_secondary_color_light' => '#A34520',
            'github_link' => 'https://github.com',
            'linkedin_link' => 'https://linkedin.com',
            'twitter_link' => 'https://twitter.com',
            'email' => 'alex@example.com'
        ];

        $ins_set = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)");
        foreach ($default_settings as $k => $v) {
            $ins_set->execute(['key' => $k, 'value' => $v]);
        }

        // Seed default categories
        $default_cats = ['Frontend', 'Backend', 'UI/UX Tasarım', 'Diğer Araçlar'];
        $ins_cat = $pdo->prepare("INSERT INTO skill_categories (name) VALUES (:name)");
        foreach ($default_cats as $cat) {
            $ins_cat->execute(['name' => $cat]);
        }
    }

    // Ensure login_attempts table exists for rate-limiting
    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id $pk_auto,
        ip_address VARCHAR(45) NOT NULL,
        username VARCHAR(100) DEFAULT '',
        is_successful INTEGER DEFAULT 0,
        attempt_time DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Ensure portfolio table has privacy policy and demo columns
    try {
        if ($driver === 'mysql') {
            $col_check = $pdo->query("SHOW COLUMNS FROM portfolio LIKE 'has_privacy_policy'")->fetch();
            if (!$col_check) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN has_privacy_policy INT DEFAULT 0");
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN privacy_policy TEXT DEFAULT NULL");
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN privacy_policy_en TEXT DEFAULT NULL");
            }
            $demo_check = $pdo->query("SHOW COLUMNS FROM portfolio LIKE 'demo_slug'")->fetch();
            if (!$demo_check) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN demo_slug VARCHAR(191) DEFAULT NULL");
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN demo_type VARCHAR(20) DEFAULT 'none'");
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN demo_html TEXT DEFAULT NULL");
            }
        } else {
            $cols = $pdo->query("PRAGMA table_info(portfolio)")->fetchAll(PDO::FETCH_ASSOC);
            $existing_cols = array_column($cols, 'name');
            if (!in_array('has_privacy_policy', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN has_privacy_policy INTEGER DEFAULT 0");
            }
            if (!in_array('privacy_policy', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN privacy_policy TEXT DEFAULT NULL");
            }
            if (!in_array('privacy_policy_en', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN privacy_policy_en TEXT DEFAULT NULL");
            }
            if (!in_array('demo_slug', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN demo_slug VARCHAR(191) DEFAULT NULL");
            }
            if (!in_array('demo_type', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN demo_type VARCHAR(20) DEFAULT 'none'");
            }
            if (!in_array('demo_html', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE portfolio ADD COLUMN demo_html TEXT DEFAULT NULL");
            }
        }
    } catch (Throwable $e) {
        error_log("Portfolio column migration error: " . $e->getMessage());
    }

    // Ensure messages table has ip_address and email status columns + index
    try {
        if ($driver === 'mysql') {
            $col_check = $pdo->query("SHOW COLUMNS FROM messages LIKE 'ip_address'")->fetch();
            if (!$col_check) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN ip_address VARCHAR(45) DEFAULT NULL");
            }
            $email_status_check = $pdo->query("SHOW COLUMNS FROM messages LIKE 'email_status'")->fetch();
            if (!$email_status_check) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN email_status VARCHAR(20) DEFAULT 'pending'");
                $pdo->exec("ALTER TABLE messages ADD COLUMN email_error TEXT DEFAULT NULL");
                $pdo->exec("ALTER TABLE messages ADD COLUMN email_sent_at DATETIME DEFAULT NULL");
            }
            $idx_check = $pdo->query("SHOW INDEX FROM messages WHERE Key_name = 'idx_messages_ip_date'")->fetch();
            if (!$idx_check) {
                $pdo->exec("CREATE INDEX idx_messages_ip_date ON messages(ip_address, date_sent)");
            }
        } else {
            $cols = $pdo->query("PRAGMA table_info(messages)")->fetchAll(PDO::FETCH_ASSOC);
            $existing_cols = array_column($cols, 'name');
            if (!in_array('ip_address', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN ip_address VARCHAR(45) DEFAULT NULL");
            }
            if (!in_array('email_status', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN email_status VARCHAR(20) DEFAULT 'pending'");
            }
            if (!in_array('email_error', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN email_error TEXT DEFAULT NULL");
            }
            if (!in_array('email_sent_at', $existing_cols, true)) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN email_sent_at DATETIME DEFAULT NULL");
            }
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_messages_ip_date ON messages(ip_address, date_sent)");
        }
    } catch (Throwable $e) {
        error_log("Messages column migration error: " . $e->getMessage());
    }

    // Ensure security_logs table exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS security_logs (
        id $pk_auto,
        event_type VARCHAR(60) NOT NULL,
        severity VARCHAR(20) NOT NULL DEFAULT 'medium',
        ip_address VARCHAR(45) NOT NULL,
        request_uri TEXT DEFAULT NULL,
        user_agent VARCHAR(255) DEFAULT NULL,
        details TEXT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Ensure blocked_ips table exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS blocked_ips (
        id $pk_auto,
        ip_address VARCHAR(45) UNIQUE NOT NULL,
        reason VARCHAR(255) DEFAULT NULL,
        blocked_by VARCHAR(100) DEFAULT 'system',
        expires_at DATETIME DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Ensure mail_logs table exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS mail_logs (
        id $pk_auto,
        message_id INTEGER DEFAULT NULL,
        mail_type VARCHAR(40) NOT NULL DEFAULT 'contact',
        recipient VARCHAR(191) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL,
        error_message TEXT DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // One-time migration: upgrade legacy default amber/blue palette to balcioglutr palette
    try {
        $chk_mig = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'theme_migrated_balcioglutr'");
        $chk_mig->execute();
        if (!$chk_mig->fetchColumn()) {
            $old_to_new = [
                'theme_color' => [['#d97706'], '#E07A4F'],
                'theme_secondary_color' => [['#fbbf24'], '#EE8C62'],
                'theme_color_light' => [['#2563eb'], '#C2572B'],
                'theme_secondary_color_light' => [['#60a5fa'], '#A34520'],
            ];
            $sel_s = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = :k");
            $upd_s = $pdo->prepare("UPDATE settings SET setting_value = :v WHERE setting_key = :k");
            foreach ($old_to_new as $k => [$old_vals, $new_val]) {
                $sel_s->execute(['k' => $k]);
                $cur = strtolower(trim((string)$sel_s->fetchColumn()));
                if ($cur === '' || in_array($cur, $old_vals, true)) {
                    $upd_s->execute(['k' => $k, 'v' => $new_val]);
                }
            }
            $ins_m = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('theme_migrated_balcioglutr', '1')");
            $ins_m->execute();
        }
    } catch (Throwable $e) {
        error_log("Theme migration error: " . $e->getMessage());
    }

} catch (Throwable $e) {
    error_log("Database initialization error: " . $e->getMessage());
}
