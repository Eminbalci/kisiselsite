<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    header("Location: index.php");
    exit();
}

$settings = get_settings($pdo);
$error_message = '';
$client_ip = get_client_ip();
$brand_name = (string)($settings['admin_name'] ?? 'Portfolio');
$brand_mark = mb_strtoupper(mb_substr(trim($brand_name), 0, 1)) ?: 'P';

$rate_status = check_login_rate_limit($pdo, $client_ip, 5, 900);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = (string)($_POST['csrf_token'] ?? '');

    if (!$rate_status['allowed']) {
        $minutes = (int)ceil($rate_status['retry_after'] / 60);
        $error_message = "Çok fazla başarısız giriş denemesi yapıldı. Lütfen {$minutes} dakika sonra tekrar deneyiniz.";
    } elseif (!verify_csrf_token($csrf_token)) {
        log_security_event($pdo, 'csrf_login', 'medium', 'Invalid CSRF token on admin login.', $client_ip);
        $error_message = 'Güvenlik doğrulaması başarısız oldu (CSRF).';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = trim((string)($_POST['password'] ?? ''));

        if ($username === '' || $password === '') {
            $error_message = 'Lütfen tüm alanları doldurun.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username");
            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && is_string($user['password_hash']) && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_user_id'] = $user['id'];
                $_SESSION['admin_username'] = $user['username'];
                $_SESSION['last_activity'] = time();

                $user_agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? 'UnknownAgent');
                $ip_parts = explode('.', $client_ip);
                $ip_prefix = (count($ip_parts) === 4) ? $ip_parts[0] . '.' . $ip_parts[1] : substr($client_ip, 0, 19);
                $_SESSION['user_fingerprint'] = hash('sha256', $ip_prefix . '|' . $user_agent);

                record_login_attempt($pdo, $client_ip, true, $username);
                log_security_event($pdo, 'admin_login_ok', 'low', 'Successful admin login: ' . $username, $client_ip);

                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    $new_hash = password_hash($password, PASSWORD_DEFAULT);
                    $up_pwd = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
                    $up_pwd->execute(['hash' => $new_hash, 'id' => $user['id']]);
                }

                header("Location: index.php");
                exit();
            } else {
                record_login_attempt($pdo, $client_ip, false, $username);
                log_security_event($pdo, 'admin_login_fail', 'medium', 'Failed login attempt for user: ' . $username, $client_ip);
                usleep(300000);

                $rate_status = check_login_rate_limit($pdo, $client_ip, 5, 900);
                if (!$rate_status['allowed']) {
                    $minutes = (int)ceil($rate_status['retry_after'] / 60);
                    $error_message = "Çok fazla başarısız giriş denemesi. Erişiminiz {$minutes} dakika askıya alındı.";
                } else {
                    $error_message = 'Kullanıcı adı veya şifre hatalı. Kalan deneme: ' . (int)$rate_status['remaining'];
                }
            }
        }
    }
}

$token = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yönetici Girişi | Admin Panel</title>
    <link rel="stylesheet" href="../admin-style.css?v=<?php echo (int)@filemtime(__DIR__ . '/../admin-style.css'); ?>">
    <?php if (!empty($settings['site_favicon']) && file_exists('../uploads/' . $settings['site_favicon'])): ?>
        <?php $fav_ext = strtolower((string)pathinfo($settings['site_favicon'], PATHINFO_EXTENSION)); ?>
        <link rel="icon" type="<?php echo escape($fav_ext === 'ico' ? 'image/x-icon' : 'image/' . $fav_ext); ?>" href="../uploads/<?php echo escape($settings['site_favicon']); ?>">
    <?php endif; ?>
    <script>
        if (localStorage.getItem('admin_theme') === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    </script>
</head>
<body class="login-body">
    <div class="login-container">
        <div class="login-box">
            <div class="login-brand">
                <span class="login-brand-mark"><?php echo escape($brand_mark); ?></span>
                <div>
                    <div style="font-weight:700;font-size:0.95rem;color:var(--text-primary);"><?php echo escape($brand_name); ?></div>
                    <div style="font-family:var(--font-mono);font-size:0.7rem;color:var(--text-muted);text-transform:uppercase;">Admin Console</div>
                </div>
            </div>
            <h2>Hoş geldiniz</h2>
            <p class="login-subtitle">Yönetim paneline devam etmek için giriş yapın.</p>

            <?php if ($error_message !== ''): ?>
                <div class="alert alert-error"><?php echo escape($error_message); ?></div>
            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-warning">
                    <?php
                    if ($_GET['error'] === 'session_timeout') {
                        echo 'Oturumunuz zaman aşımına uğradı. Lütfen tekrar giriş yapın.';
                    } elseif ($_GET['error'] === 'session_invalid') {
                        echo 'Oturum güvenliği doğrulanamadı. Tekrar giriş yapın.';
                    } else {
                        echo 'Lütfen önce giriş yapın.';
                    }
                    ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">

                <div class="form-group">
                    <label for="username">Kullanıcı Adı</label>
                    <input type="text" id="username" name="username" required autocomplete="username" autofocus>
                </div>

                <div class="form-group">
                    <label for="password">Şifre</label>
                    <div class="password-wrap">
                        <input type="password" id="password" name="password" required autocomplete="current-password">
                        <button type="button" class="pwd-toggle-btn" id="toggle-pwd" aria-label="Şifreyi göster">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">Giriş Yap</button>
            </form>

            <div class="login-footer">
                <a href="../index.php">Siteye Geri Dön</a>
            </div>
        </div>
    </div>
    <script>
        const btn = document.getElementById('toggle-pwd');
        const input = document.getElementById('password');
        if (btn && input) {
            btn.addEventListener('click', () => {
                input.type = input.type === 'password' ? 'text' : 'password';
            });
        }
    </script>
</body>
</html>
