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
$edit_issuer = '';
$edit_date_issued = '';
$edit_link = '';
$edit_image_path = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check for upload max size issue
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
                $issuer = trim((string)($_POST['issuer'] ?? ''));
                $date_issued = trim((string)($_POST['date_issued'] ?? ''));
                $link = sanitize_url(trim((string)($_POST['link'] ?? '')));
                
                if (empty($title) || empty($issuer)) {
                    $error_message = 'Sertifika adı ve veren kurum zorunludur.';
                } else {
                    try {
                        if ($action === 'add') {
                            $image_path = '';
                            if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                                $image_path = handle_image_upload($_FILES['image']);
                            }
                            
                            $stmt = $pdo->prepare("INSERT INTO certificates (title, title_en, issuer, date_issued, image_path, link) VALUES (:title, :title_en, :issuer, :date_issued, :image_path, :link)");
                            $stmt->execute([
                                'title' => $title,
                                'title_en' => $title_en,
                                'issuer' => $issuer,
                                'date_issued' => $date_issued,
                                'image_path' => $image_path,
                                'link' => $link
                            ]);
                            sync_llms_files($pdo);
                            $success_message = 'Sertifika başarıyla eklendi.';
                        } else {
                            $id = intval($_POST['id'] ?? 0);
                            if ($id <= 0) {
                                $error_message = 'Geçersiz sertifika ID.';
                            } else {
                                $stmt = $pdo->prepare("SELECT image_path FROM certificates WHERE id = :id");
                                $stmt->execute(['id' => $id]);
                                $cert = $stmt->fetch(PDO::FETCH_ASSOC);

                                if (!$cert) {
                                    $error_message = 'Güncellenecek sertifika bulunamadı.';
                                } else {
                                    $image_path = (string)($cert['image_path'] ?? '');
                                    
                                    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                                        $new_image = handle_image_upload($_FILES['image']);
                                        if (!empty($image_path)) {
                                            safe_delete_upload($image_path);
                                        }
                                        $image_path = $new_image;
                                    }
                                    
                                    $stmt = $pdo->prepare("UPDATE certificates SET title = :title, title_en = :title_en, issuer = :issuer, date_issued = :date_issued, image_path = :image_path, link = :link WHERE id = :id");
                                    $stmt->execute([
                                        'title' => $title,
                                        'title_en' => $title_en,
                                        'issuer' => $issuer,
                                        'date_issued' => $date_issued,
                                        'image_path' => $image_path,
                                        'link' => $link,
                                        'id' => $id
                                    ]);
                                    sync_llms_files($pdo);
                                    $success_message = 'Sertifika başarıyla güncellendi.';
                                }
                            }
                        }
                    } catch (Throwable $e) {
                        error_log("Certificate update error: " . $e->getMessage());
                        $error_message = 'Sertifika kaydedilirken bir hata oluştu.';
                    }
                }
            } elseif ($action === 'delete') {
                $id = intval($_POST['id'] ?? 0);
                if ($id <= 0) {
                    $error_message = 'Geçersiz sertifika ID.';
                } else {
                    try {
                        $stmt = $pdo->prepare("SELECT image_path FROM certificates WHERE id = :id");
                        $stmt->execute(['id' => $id]);
                        $cert = $stmt->fetch(PDO::FETCH_ASSOC);
                        
                        if ($cert) {
                            $stmt = $pdo->prepare("DELETE FROM certificates WHERE id = :id");
                            $stmt->execute(['id' => $id]);
                            
                            if (!empty($cert['image_path'])) {
                                safe_delete_upload((string)$cert['image_path']);
                            }
                            sync_llms_files($pdo);
                            $success_message = 'Sertifika başarıyla silindi.';
                        } else {
                            $error_message = 'Silinecek sertifika bulunamadı.';
                        }
                    } catch (Throwable $e) {
                        error_log("Certificate delete error: " . $e->getMessage());
                        $error_message = 'Sertifika silinirken bir hata oluştu.';
                    }
                }
            }
        }
    }
}

// Check if edit mode
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $stmt = $pdo->prepare("SELECT * FROM certificates WHERE id = :id");
    $stmt->execute(['id' => $edit_id]);
    $cert = $stmt->fetch();
    
    if ($cert) {
        $edit_mode = true;
        $edit_title = $cert['title'];
        $edit_title_en = $cert['title_en'] ?? '';
        $edit_issuer = $cert['issuer'];
        $edit_date_issued = $cert['date_issued'];
        $edit_link = $cert['link'];
        $edit_image_path = $cert['image_path'];
    }
}

// Get all items
$stmt = $pdo->query("SELECT * FROM certificates ORDER BY id DESC");
$certificates = $stmt->fetchAll();

// Generate CSRF token
$token = generate_csrf_token();

$admin_page_title = 'Sertifikalar Yönetimi';
$active_page = 'certificates';
require __DIR__ . '/partials/header.php';
?>
<h2>Sertifikalar Yönetimi</h2>
<p class="main-subtitle">Sitenizde sergilenecek sertifikalarınızı buradan yönetebilirsiniz.</p>

<?php require __DIR__ . '/partials/alerts.php'; ?>

            <div class="grid grid-3-1">
                <div class="card">
                    <h3><?php echo $edit_mode ? 'Sertifika Düzenle' : 'Yeni Sertifika Ekle'; ?></h3>
                    <form action="certificates.php" method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                        <input type="hidden" name="action" value="<?php echo $edit_mode ? 'edit' : 'add'; ?>">
                        
                        <?php if ($edit_mode): ?>
                            <input type="hidden" name="id" value="<?php echo (int)$edit_id; ?>">
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="title">Sertifika Adı (TR)</label>
                            <input type="text" id="title" name="title" value="<?php echo escape($edit_title); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="title_en">Sertifika Adı (EN)</label>
                            <input type="text" id="title_en" name="title_en" value="<?php echo escape($edit_title_en); ?>">
                        </div>

                        <div class="form-group">
                            <label for="issuer">Veren Kurum</label>
                            <input type="text" id="issuer" name="issuer" value="<?php echo escape($edit_issuer); ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="date_issued">Tarih</label>
                            <input type="text" id="date_issued" name="date_issued" value="<?php echo escape($edit_date_issued); ?>" placeholder="Örn: Ekim 2023">
                        </div>

                        <div class="form-group">
                            <label for="link">Doğrulama / Detay Linki (Opsiyonel)</label>
                            <input type="url" id="link" name="link" value="<?php echo escape($edit_link); ?>">
                        </div>

                        <div class="form-group">
                            <label for="image">Sertifika Görseli (Opsiyonel)</label>
                            <?php if ($edit_mode && !empty($edit_image_path)): ?>
                                <div class="thumbnail-preview mb-1">
                                    <img src="../uploads/<?php echo escape($edit_image_path); ?>" alt="Önizleme" style="max-width: 100px; height: auto;">
                                </div>
                            <?php endif; ?>
                            <input type="file" id="image" name="image" accept="image/jpeg, image/png, image/webp">
                        </div>

                        <div class="flex gap-1">
                            <button type="submit" class="btn btn-primary"><?php echo $edit_mode ? 'Güncelle' : 'Ekle'; ?></button>
                            <?php if ($edit_mode): ?>
                                <a href="certificates.php" class="btn btn-secondary">İptal Et</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
                
                <div class="card" style="grid-column: span 2;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <h3 style="margin: 0;">Mevcut Sertifikalar</h3>
                    </div>

                    <?php if (count($certificates) === 0): ?>
                        <div class="alert alert-info">Henüz hiç sertifika eklenmemiş.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Görsel</th>
                                        <th>Sertifika</th>
                                        <th>Kurum</th>
                                        <th>Tarih</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($certificates as $cert): ?>
                                        <tr>
                                            <td>
                                                <?php if (!empty($cert['image_path'])): ?>
                                                    <img src="../uploads/<?php echo escape($cert['image_path']); ?>" alt="Görsel" style="width: 50px; height: 50px; object-fit: cover; border-radius: 4px;">
                                                <?php else: ?>
                                                    <div style="width: 50px; height: 50px; background: rgba(255,255,255,0.1); border-radius: 4px; display: flex; align-items: center; justify-content: center; font-size: 0.8rem;">Yok</div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div style="font-weight: 500;"><?php echo escape($cert['title']); ?></div>
                                            </td>
                                            <td><?php echo escape($cert['issuer']); ?></td>
                                            <td><?php echo escape($cert['date_issued']); ?></td>
                                            <td>
                                                <div class="action-buttons">
                                                    <a href="certificates.php?edit=<?php echo (int)$cert['id']; ?>" class="btn btn-sm btn-primary-outline" title="Düzenle">Düzenle</a>
                                                    
                                                    <form action="certificates.php" method="POST" style="display: inline;" onsubmit="return confirm('Bu sertifikayı silmek istediğinize emin misiniz?');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?php echo (int)$cert['id']; ?>">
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
<?php require __DIR__ . '/partials/footer.php'; ?>
