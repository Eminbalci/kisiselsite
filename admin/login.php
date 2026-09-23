<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Redirect if already logged in
if (is_logged_in()) {
    header("Location: index.php");
    exit();
}

$settings = get_settings($pdo);
$error_message = '';
$client_ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

// Check persistent rate limit (5 attempts per 15 minutes per IP)
$rate_status = check_login_rate_limit($pdo, $client_ip, 5, 900);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = (string)($_POST['csrf_token'] ?? '');
    
    if (!$rate_status['allowed']) {
        $minutes = ceil($rate_status['retry_after'] / 60);
        $error_message = "Cok fazla basarisiz giris denemesi yapildi. Lutfen {$minutes} dakika sonra tekrar deneyiniz.";
    } elseif (!verify_csrf_token($csrf_token)) {
        $error_message = 'Guvenlik dogrulamasi basarisiz oldu (CSRF).';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = trim((string)($_POST['password'] ?? ''));
        
        if ($username === '' || $password === '') {
            $error_message = 'Lutfen tum alanlari doldurun.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username");
            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && is_string($user['password_hash']) && password_verify($password, $user['password_hash'])) {
                // Login successful
                session_regenerate_id(true);
                
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_user_id'] = $user['id'];
                $_SESSION['admin_username'] = $user['username'];
                $_SESSION['last_activity'] = time();
                
                // Fingerprint with SHA-256 and subnet masking
                $user_agent = (string)($_SERVER['HTTP_USER_AGENT'] ?? 'UnknownAgent');
                $ip_parts = explode('.', $client_ip);
                $ip_prefix = (count($ip_parts) === 4) ? $ip_parts[0] . '.' . $ip_parts[1] : substr($client_ip, 0, 19);
                $_SESSION['user_fingerprint'] = hash('sha256', $ip_prefix . '|' . $user_agent);
                
                // Clear failed login attempts
                record_login_attempt($pdo, $client_ip, true, $username);
                
                // Check if password hash needs upgrade
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    $new_hash = password_hash($password, PASSWORD_DEFAULT);
                    $up_pwd = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id");
                    $up_pwd->execute(['hash' => $new_hash, 'id' => $user['id']]);
                }
                
                header("Location: index.php");
                exit();
            } else {
                // Failed login attempt
                record_login_attempt($pdo, $client_ip, false, $username);
                usleep(300000); // 300ms delay to mitigate rapid automated brute force
                
                $rate_status = check_login_rate_limit($pdo, $client_ip, 5, 900);
                if (!$rate_status['allowed']) {
                    $minutes = ceil($rate_status['retry_after'] / 60);
                    $error_message = "Cok fazla basarisiz giris denemesi. Hesabiniz {$minutes} dakika askiya alindi.";
                } else {
                    $error_message = 'Kullanici adi veya sifre hatali.';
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
    <title>Yonetici Girisi | Admin Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../admin-style.css">
    <!-- Favicon -->
    <?php if (!empty($settings['site_favicon']) && file_exists('../uploads/' . $settings['site_favicon'])): ?>
        <link rel="icon" type="<?php 
            $fav_ext = pathinfo($settings['site_favicon'], PATHINFO_EXTENSION);
            if ($fav_ext === 'svg') echo 'image/svg+xml';
            elseif ($fav_ext === 'ico') echo 'image/x-icon';
            else echo 'image/' . $fav_ext;
        ?>" href="../uploads/<?php echo escape($settings['site_favicon']); ?>">
    <?php endif; ?>
</head>
<body class="login-body">
    <div class="login-container">
        <div class="login-box">
            <h2>Yonetim Paneli</h2>
            <p class="login-subtitle">Devam etmek icin lutfen giris yapin</p>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error">
                    <?php echo escape($error_message); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-warning">
                    <?php 
                    if ($_GET['error'] === 'session_timeout') {
                        echo 'Oturumunuz zaman asimina ugradi. Lutfen tekrar giris yapin.';
                    } elseif ($_GET['error'] === 'session_invalid') {
                        echo 'Oturum guvenligi dogrulanamadi. Tekrar giris yapin.';
                    } else {
                        echo 'Lutfen once giris yapin.';
                    }
                    ?>
                </div>
            <?php endif; ?>

            <form action="login.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                
                <div class="form-group">
                    <label for="username">Kullanici Adi</label>
                    <input type="text" id="username" name="username" required autocomplete="username" autofocus>
                </div>
                
                <div class="form-group">
                    <label for="password">Sifre</label>
                    <input type="password" id="password" name="password" required autocomplete="current-password">
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Giris Yap</button>
            </form>
            <div class="login-footer">
                <a href="../index.php">Siteye Geri Don</a>
            </div>
        </div>
    </div>
</body>
</html>
