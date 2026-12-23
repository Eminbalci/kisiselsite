<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

// Force login
require_login();

$settings = get_settings($pdo);

$success_message = '';
$error_message = '';

// Edit Mode Variables
$edit_mode = false;
$edit_id = 0;
$edit_title = '';
$edit_title_en = '';
$edit_slug = '';
$edit_content = '';
$edit_content_en = '';
$edit_image_path = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $max_size = ini_get('post_max_size');
        $error_message = "Yüklemeye çalıştığınız dosya sunucu limitlerini aşıyor (Maksimum limit: {$max_size}).";
    } else {
        $action = isset($_POST['action']) ? $_POST['action'] : '';
        $csrf_token = isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
        
        if (!verify_csrf_token($csrf_token)) {
            $error_message = 'Güvenlik doğrulaması başarısız (CSRF).';
        } else {
            if ($action === 'add' || $action === 'edit') {
                $title = trim((string)($_POST['title'] ?? ''));
                $title_en = trim((string)($_POST['title_en'] ?? ''));
                if (empty($title_en) && !empty($title)) $title_en = auto_translate($title, 'tr', 'en');
                $slug = trim((string)($_POST['slug'] ?? ''));
                $content = trim((string)($_POST['content'] ?? ''));
                $content_en = trim((string)($_POST['content_en'] ?? ''));
                if (empty($content_en) && !empty($content)) $content_en = auto_translate($content, 'tr', 'en');
                
                if (empty($slug)) {
                    $slug = slugify($title);
                } else {
                    $slug = slugify($slug);
                }
                
                if (empty($title) || empty($content)) {
                    $error_message = 'Başlık ve içerik alanları zorunludur.';
                } else {
                    try {
                        if ($action === 'add') {
                            // Uniqueness check
                            $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM blog WHERE slug = :slug");
                            $check_stmt->execute(['slug' => $slug]);
                            if ($check_stmt->fetch()['count'] > 0) {
                                $slug = $slug . '-' . time();
                            }
                            
                            $image_path = '';
                            if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                                $image_path = handle_image_upload($_FILES['image']);
                            }
                            
                            $stmt = $pdo->prepare("INSERT INTO blog (title, title_en, slug, content, content_en, image_path) VALUES (:title, :title_en, :slug, :content, :content_en, :image_path)");
                            $stmt->execute([
                                'title' => $title,
                                'title_en' => $title_en,
                                'slug' => $slug,
                                'content' => $content,
                                'content_en' => $content_en,
                                'image_path' => $image_path
                            ]);
                            sync_llms_files($pdo);
                            $success_message = 'Blog yazısı başarıyla eklendi.';
                        } else {
                            $id = intval($_POST['id'] ?? 0);
                            if ($id <= 0) {
                                $error_message = 'Geçersiz blog yazısı ID.';
                            } else {
                                $stmt = $pdo->prepare("SELECT image_path FROM blog WHERE id = :id");
                                $stmt->execute(['id' => $id]);
                                $blog = $stmt->fetch(PDO::FETCH_ASSOC);

                                if (!$blog) {
                                    $error_message = 'Güncellenecek blog yazısı bulunamadı.';
                                } else {
                                    // Uniqueness check
                                    $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM blog WHERE slug = :slug AND id != :id");
                                    $check_stmt->execute(['slug' => $slug, 'id' => $id]);
                                    if ($check_stmt->fetch()['count'] > 0) {
                                        $slug = $slug . '-' . time();
                                    }

                                    $image_path = (string)($blog['image_path'] ?? '');
                                    
                                    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                                        $new_image = handle_image_upload($_FILES['image']);
                                        if (!empty($image_path)) {
                                            safe_delete_upload($image_path);
                                        }
                                        $image_path = $new_image;
                                    }
                                    
                                    $stmt = $pdo->prepare("UPDATE blog SET title = :title, title_en = :title_en, slug = :slug, content = :content, content_en = :content_en, image_path = :image_path WHERE id = :id");
                                    $stmt->execute([
                                        'title' => $title,
                                        'title_en' => $title_en,
                                        'slug' => $slug,
                                        'content' => $content,
                                        'content_en' => $content_en,
                                        'image_path' => $image_path,
                                        'id' => $id
                                    ]);
                                    sync_llms_files($pdo);
                                    $success_message = 'Blog yazısı başarıyla güncellendi.';
                                }
                            }
                        }
                    } catch (Throwable $e) {
                        error_log("Blog update error: " . $e->getMessage());
                        $error_message = 'Blog kaydedilirken bir hata oluştu.';
                    }
                }
            } elseif ($action === 'delete') {
                $id = intval($_POST['id'] ?? 0);
                if ($id <= 0) {
                    $error_message = 'Geçersiz blog yazısı ID.';
                } else {
                    try {
                        $stmt = $pdo->prepare("SELECT image_path FROM blog WHERE id = :id");
                        $stmt->execute(['id' => $id]);
                        $blog = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($blog) {
                            $pdo->beginTransaction();
                            // Delete related comments
                            $del_c = $pdo->prepare("DELETE FROM blog_comments WHERE post_id = :id");
                            $del_c->execute(['id' => $id]);
                            
                            // Delete blog post
                            $del_b = $pdo->prepare("DELETE FROM blog WHERE id = :id");
                            $del_b->execute(['id' => $id]);
                            $pdo->commit();
                            
                            // Safely remove image file after successful database commit
                            if (!empty($blog['image_path'])) {
                                safe_delete_upload((string)$blog['image_path']);
                            }
                            sync_llms_files($pdo);
                            $success_message = 'Blog yazısı ve ilişkili yorumlar başarıyla silindi.';
                        } else {
                            $error_message = 'Silinecek blog yazısı bulunamadı.';
                        }
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log("Blog delete error: " . $e->getMessage());
                        $error_message = 'Blog yazısı silinirken bir hata oluştu.';
                    }
                }
            }
        }
    }
}

// Check if edit mode
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $stmt = $pdo->prepare("SELECT * FROM blog WHERE id = :id");
    $stmt->execute(['id' => $edit_id]);
    $blog = $stmt->fetch();
    
    if ($blog) {
        $edit_mode = true;
        $edit_title = $blog['title'];
        $edit_title_en = $blog['title_en'] ?? '';
        $edit_slug = $blog['slug'];
        $edit_content = $blog['content'];
        $edit_content_en = $blog['content_en'] ?? '';
        $edit_image_path = $blog['image_path'];
    }
}

// Get all items
$stmt = $pdo->query("SELECT * FROM blog ORDER BY date_added DESC");
$blog_posts = $stmt->fetchAll();

// Generate CSRF token
$token = generate_csrf_token();

$admin_page_title = 'Blog Yönetimi';
$active_page = 'blog';
$extra_head_html = '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">' . "\n"
    . '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/easymde/dist/easymde.min.css">' . "\n"
    . '<script src="https://cdn.jsdelivr.net/npm/easymde/dist/easymde.min.js"></script>';
require __DIR__ . '/partials/header.php';
?>
<h2>Blog Yönetimi</h2>
<p class="main-subtitle">Sitenizde yayınlanacak blog yazılarını buradan yönetebilirsiniz.</p>

<?php require __DIR__ . '/partials/alerts.php'; ?>

            <div class="grid grid-3-1">
                <div class="card" style="grid-column: span 3;">
                    <h3><?php echo $edit_mode ? 'Yazıyı Düzenle' : 'Yeni Yazı Ekle'; ?></h3>
                    <form action="blog.php" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                        <input type="hidden" name="action" value="<?php echo $edit_mode ? 'edit' : 'add'; ?>">
                        
                        <?php if ($edit_mode): ?>
                            <input type="hidden" name="id" value="<?php echo (int)$edit_id; ?>">
                        <?php endif; ?>

                        <div class="grid grid-2">
                            <div class="form-group">
                                <label for="title">Yazı Başlığı (TR)</label>
                                <input type="text" id="title" name="title" value="<?php echo escape($edit_title); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="title_en">Yazı Başlığı (EN)</label>
                                <input type="text" id="title_en" name="title_en" value="<?php echo escape($edit_title_en); ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="slug">URL Slug (Boş bırakırsanız otomatik oluşur)</label>
                            <input type="text" id="slug" name="slug" value="<?php echo escape($edit_slug); ?>">
                        </div>

                        <div class="grid grid-2">
                            <div class="form-group">
                                <label for="content">İçerik (TR)</label>
                                <textarea id="content" name="content" rows="12" required><?php echo escape($edit_content); ?></textarea>
                            </div>
                            <div class="form-group">
                                <label for="content_en">İçerik (EN)</label>
                                <textarea id="content_en" name="content_en" rows="12"><?php echo escape($edit_content_en); ?></textarea>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="image">Kapak Görseli (Opsiyonel)</label>
                            <?php if ($edit_mode && !empty($edit_image_path)): ?>
                                <div class="thumbnail-preview mb-1">
                                    <img src="../uploads/<?php echo escape($edit_image_path); ?>" alt="Önizleme" style="max-width: 150px; height: auto;">
                                </div>
                            <?php endif; ?>
                            <input type="file" id="image" name="image" accept="image/jpeg, image/png, image/webp">
                        </div>

                        <div class="flex gap-1 mt-2">
                            <button type="submit" class="btn btn-primary"><?php echo $edit_mode ? 'Güncelle' : 'Ekle'; ?></button>
                            <?php if ($edit_mode): ?>
                                <a href="blog.php" class="btn btn-secondary">İptal Et</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
                
                <div class="card" style="grid-column: span 3;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <h3 style="margin: 0;">Yayınlanan Yazılar</h3>
                    </div>

                    <?php if (count($blog_posts) === 0): ?>
                        <div class="alert alert-info">Henüz hiç blog yazısı eklenmemiş.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Görsel</th>
                                        <th>Başlık</th>
                                        <th>Görüntülenme</th>
                                        <th>Tarih</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($blog_posts as $post): ?>
                                        <tr>
                                            <td>
                                                <?php if (!empty($post['image_path'])): ?>
                                                    <img src="../uploads/<?php echo escape($post['image_path']); ?>" alt="Görsel" style="width: 50px; height: 50px; object-fit: cover; border-radius: 4px;">
                                                <?php else: ?>
                                                    <div style="width: 50px; height: 50px; background: rgba(255,255,255,0.1); border-radius: 4px; display: flex; align-items: center; justify-content: center; font-size: 0.8rem;">Yok</div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="font-weight: 500;"><?php echo escape($post['title']); ?></div>
                                            </td>
                                            <td><?php echo (int)$post['views']; ?></td>
                                            <td><?php echo date('d.m.Y H:i', strtotime($post['date_added'])); ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <a href="blog.php?edit=<?php echo (int)$post['id']; ?>" class="btn btn-sm btn-primary-outline" title="Düzenle">Düzenle</a>
                                                    
                                                    <form action="blog.php" method="POST" style="display: inline;" onsubmit="return confirm('Bu yazıyı silmek istediğinize emin misiniz?');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?php echo (int)$post['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger-outline" title="Sil">Sil</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
    <script>
        const easyMDE = new EasyMDE({ 
            element: document.getElementById('content'),
            forceSync: true,
            spellChecker: false,
            autoDownloadFontAwesome: false,
            maxHeight: "300px"
        });
        const easyMDE_en = new EasyMDE({ 
            element: document.getElementById('content_en'),
            forceSync: true,
            spellChecker: false,
            autoDownloadFontAwesome: false,
            maxHeight: "300px"
        });
    </script>
<?php require __DIR__ . '/partials/footer.php'; ?>
