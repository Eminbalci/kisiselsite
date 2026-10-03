<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Validate CSRF token via POST or GET parameter to prevent Logout CSRF attacks
$token = $_POST['csrf_token'] ?? $_GET['csrf'] ?? null;

if (verify_csrf_token($token)) {
    // Unset all session variables
    $_SESSION = [];

    // Delete session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    // Destroy session
    session_destroy();

    header("Location: login.php");
    exit();
}

// If user is not logged in anyway, redirect to login
if (!is_logged_in()) {
    header("Location: login.php");
    exit();
}

// If accessed directly without valid CSRF, render safe confirmation prompt to prevent Logout CSRF
$csrf = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Çıkış Onayı | Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../admin-style.css">
    <style>
        .logout-box {
            max-width: 420px;
            margin: 100px auto;
            padding: 30px;
            background: var(--card-bg, rgba(30, 41, 59, 0.7));
            border: 1px solid var(--border-color, rgba(255, 255, 255, 0.1));
            border-radius: 12px;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="logout-box">
        <h2>Oturumu Kapat</h2>
        <p style="margin: 20px 0; color: var(--text-muted, #94a3b8);">Yönetim paneli oturumunuzu kapatmak istediğinize emin misiniz?</p>
        <form method="POST" action="logout.php" style="display: inline-block;">
            <input type="hidden" name="csrf_token" value="<?php echo escape($csrf); ?>">
            <button type="submit" class="btn btn-danger">Evet, Çıkış Yap</button>
        </form>
        <a href="index.php" class="btn btn-secondary" style="margin-left: 10px;">İptal</a>
    </div>
</body>
</html>
