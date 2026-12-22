<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/demo_manager.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Oturum gerekli.']);
    exit();
}

$dm = new DemoManager(dirname(__DIR__));
$action = (string)($_REQUEST['action'] ?? '');
$project_id = (int)($_REQUEST['project_id'] ?? 0);

if ($project_id <= 0) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Geçersiz proje ID.']);
    exit();
}

$stmt = $pdo->prepare("SELECT * FROM portfolio WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $project_id]);
$project = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$project) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Proje bulunamadı.']);
    exit();
}

$demo_slug_exists = static function (PDO $pdo, string $slug, int $ignore_id): bool {
    $s = $pdo->prepare("SELECT COUNT(*) FROM portfolio WHERE demo_slug = :slug AND id != :id");
    $s->execute(['slug' => $slug, 'id' => $ignore_id]);
    return (int)$s->fetchColumn() > 0;
};

$resolve_slug = static function (array $proj, string $preferred) use ($pdo, $demo_slug_exists): string {
    if ($preferred !== '' && DemoManager::isValidSlug($preferred) && !$demo_slug_exists($pdo, $preferred, (int)$proj['id'])) {
        return $preferred;
    }
    return (string)($proj['demo_slug'] ?? '');
};

$ensure_slug = static function (array $proj, string $preferred) use ($pdo, $dm, $demo_slug_exists): string {
    $cur = (string)($proj['demo_slug'] ?? '');
    $type = (string)($proj['demo_type'] ?? 'none');

    if ($preferred !== '' && DemoManager::isValidSlug($preferred) && !$demo_slug_exists($pdo, $preferred, (int)$proj['id'])) {
        if ($cur !== '' && $cur !== $preferred) {
            $dm->renameDemoDir($cur, $preferred);
        }
        $cur = $preferred;
    } elseif ($cur !== '' && $type === 'files') {
        return $cur;
    }

    if ($cur === '') {
        $base = DemoManager::normalizeSlug((string)($proj['slug'] ?: $proj['title'] ?: 'demo'));
        if ($base === '' || !DemoManager::isValidSlug($base)) {
            $base = 'demo-' . (int)$proj['id'];
        }
        $cand = $base;
        $n = 2;
        while (!DemoManager::isValidSlug($cand) || $demo_slug_exists($pdo, $cand, (int)$proj['id'])) {
            $cand = $base . '-' . $n;
            $n++;
        }
        $cur = $cand;
    }

    $upd = $pdo->prepare("UPDATE portfolio SET demo_slug = :slug, demo_type = 'files' WHERE id = :id");
    $upd->execute(['slug' => $cur, 'id' => (int)$proj['id']]);
    sync_llms_files($pdo);
    return $cur;
};

$site_url = rtrim(get_site_url(), '/');

// Read-only actions (GET)
if ($action === 'list') {
    $pref = DemoManager::normalizeSlug((string)($_GET['slug'] ?? ''));
    $slug = $resolve_slug($project, $pref);
    $dir = $dm->normalizeSubDir((string)($_GET['dir'] ?? ''));
    echo json_encode([
        'ok' => true,
        'demo_slug' => $slug,
        'demo_url' => $slug !== '' ? ($site_url . '/demo/' . rawurlencode($slug)) : '',
        'listing' => $slug !== '' ? $dm->listDirectory($slug, $dir) : [
            'current_dir' => '',
            'parent_dir' => null,
            'breadcrumbs' => [['name' => 'Kök Klasör', 'path' => '']],
            'folders' => [],
            'files' => [],
        ],
    ]);
    exit();
}

if ($action === 'read') {
    $pref = DemoManager::normalizeSlug((string)($_GET['slug'] ?? ''));
    $slug = $resolve_slug($project, $pref);
    $file = trim((string)($_GET['file'] ?? ''));
    if ($slug === '' || $file === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Dosya belirtilmedi.']);
        exit();
    }
    $content = $dm->readTextFile($slug, $file);
    if ($content === null) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Dosya bulunamadı veya metin olarak düzenlenemez.']);
        exit();
    }
    echo json_encode(['ok' => true, 'path' => $dm->normalizeSubDir($file), 'content' => $content]);
    exit();
}

// Mutating actions require POST + CSRF
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit();
}

$csrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
if (!verify_csrf_token($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Güvenlik doğrulaması başarısız (CSRF).']);
    exit();
}

$target_dir = $dm->normalizeSubDir((string)($_POST['target_dir'] ?? ''));
$preferred_slug = DemoManager::normalizeSlug((string)($_POST['demo_slug'] ?? ''));

try {
    if ($action === 'mkdir') {
        $folder_name = trim((string)($_POST['folder_name'] ?? ''));
        $slug = $ensure_slug($project, $preferred_slug);
        $created = $dm->createFolder($slug, $target_dir, $folder_name);
        echo json_encode([
            'ok' => true,
            'message' => 'Klasör oluşturuldu: /' . $created,
            'demo_slug' => $slug,
            'demo_url' => $site_url . '/demo/' . rawurlencode($slug),
            'listing' => $dm->listDirectory($slug, $target_dir),
        ]);
        exit();
    }

    if ($action === 'upload') {
        $single = DemoManager::normalizeMultiple($_FILES['demo_files'] ?? null);
        $folder = DemoManager::normalizeMultiple($_FILES['demo_folder'] ?? null);
        $folder_paths = isset($_POST['demo_folder_paths']) && is_array($_POST['demo_folder_paths'])
            ? array_map('strval', $_POST['demo_folder_paths'])
            : [];

        if ($single === [] && $folder === []) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Yüklenecek dosya veya klasör seçilmedi.']);
            exit();
        }
        $slug = $ensure_slug($project, $preferred_slug);
        $count = 0;
        if ($single !== []) {
            $count += count($dm->saveUploadedFiles($slug, $single, [], false, $target_dir));
        }
        if ($folder !== []) {
            $count += count($dm->saveUploadedFiles($slug, $folder, $folder_paths, false, $target_dir));
        }
        echo json_encode([
            'ok' => true,
            'message' => $count . ' dosya "' . ($target_dir !== '' ? '/' . $target_dir : 'Kök Klasör') . '" içine yüklendi.',
            'demo_slug' => $slug,
            'demo_url' => $site_url . '/demo/' . rawurlencode($slug),
            'listing' => $dm->listDirectory($slug, $target_dir),
        ]);
        exit();
    }

    if ($action === 'save_file') {
        $file_path = trim((string)($_POST['file_path'] ?? ''));
        $file_name = trim((string)($_POST['file_name'] ?? ''));
        $content = (string)($_POST['file_content'] ?? '');
        $slug = $ensure_slug($project, $preferred_slug);

        if ($file_path !== '') {
            $saved = $dm->writeTextFile($slug, $file_path, $content);
            $msg = 'Dosya kaydedildi: ' . $saved;
        } else {
            if ($file_name === '') {
                throw new RuntimeException('Dosya adı boş bırakılamaz.');
            }
            $rel = $target_dir !== '' ? ($target_dir . '/' . ltrim($file_name, '/')) : ltrim($file_name, '/');
            $saved = $dm->writeTextFile($slug, $rel, $content);
            $msg = 'Dosya oluşturuldu: ' . $saved;
        }
        echo json_encode([
            'ok' => true,
            'message' => $msg,
            'saved_file' => $saved,
            'demo_slug' => $slug,
            'demo_url' => $site_url . '/demo/' . rawurlencode($slug),
            'listing' => $dm->listDirectory($slug, $target_dir),
        ]);
        exit();
    }

    if ($action === 'delete') {
        $entry_path = trim((string)($_POST['entry_path'] ?? ''));
        $slug = $resolve_slug($project, $preferred_slug);
        if ($slug !== '' && $dm->deleteEntry($slug, $entry_path)) {
            echo json_encode([
                'ok' => true,
                'message' => 'Silindi: ' . $entry_path,
                'demo_slug' => $slug,
                'demo_url' => $site_url . '/demo/' . rawurlencode($slug),
                'listing' => $dm->listDirectory($slug, $target_dir),
            ]);
            exit();
        }
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Öğe silinemedi.']);
        exit();
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Bilinmeyen işlem.']);
} catch (Throwable $e) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
