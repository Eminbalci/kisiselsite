<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$token = $_POST['csrf_token'] ?? $_GET['csrf'] ?? null;

if (verify_csrf_token($token)) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    session_destroy();
    header("Location: login.php");
    exit();
}

if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

$csrf = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Çıkış Onayı | Admin Panel</title>
    <link rel="stylesheet" href="../admin-style.css?v=<?php echo (int)@filemtime(__DIR__ . '/../admin-style.css'); ?>">
    <script>
        if (localStorage.getItem('admin_theme') === 'light') {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    </script>
</head>
<body class="login-body">
    <div class="login-container">
        <div class="login-box" style="text-align:center;">
            <h2>Oturumu Kapat</h2>
            <p class="login-subtitle">Yönetim paneli oturumunuzu kapatmak istediğinize emin misiniz?</p>
            <div style="display:flex;gap:10px;justify-content:center;">
                <form method="POST" action="logout.php">
                    <input type="hidden" name="csrf_token" value="<?php echo escape($csrf); ?>">
                    <button type="submit" class="btn btn-danger">Evet, Çıkış Yap</button>
                </form>
                <a href="index.php" class="btn btn-secondary">İptal</a>
            </div>
        </div>
    </div>
</body>
</html>
