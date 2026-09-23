# Admin CRUD Modülleri Güvenlik ve Kod Kalitesi Denetim Raporu

Bu doküman, yönetim paneli altındaki 8 CRUD modülünün (`blog.php`, `portfolio.php`, `certificates.php`, `comments.php`, `messages.php`, `references.php`, `skills.php`, `timeline.php`) kapsamlı güvenlik açığı, veri bütünlüğü ve kod kalitesi analizini içerir.

---

## 1. Güvenlik Açıkları Matrisi (Security Vulnerabilities)

| No | Modül | Satır(lar) | Açık Türü | Şiddet | Açıklama |
|---|---|---|---|---|---|
| SEC-01 | `admin/messages.php` | 42-48, 183 | **CSRF (Cross-Site Request Forgery)** | Yüksek | `GET` isteğiyle durum değiştirme (`?mark_read=ID`) CSRF korumasından yoksundur. |
| SEC-02 | `admin/blog.php` | 95-97, 125-127 | **Path Traversal / Arbitrary File Unlink** | Yüksek | Veritabanından gelen dosya yolu doğrulanmadan `unlink()` fonksiyonuna iletilmektedir. |
| SEC-03 | `admin/portfolio.php` | 267-272, 278-282, 289-294, 321-325, 392-396, 505-508, 511-515, 522-526, 535-539 | **Path Traversal / Arbitrary File Unlink** | Yüksek | 9 ayrı noktada dizin doğrulamasız dosya silme (`unlink`) işlemi yapılmaktadır. |
| SEC-04 | `admin/certificates.php` | 75-77, 105-107 | **Path Traversal / Arbitrary File Unlink** | Yüksek | Sertifika görseli güncellenirken ve silinirken sınırlandırılmamış dosya yolu silinmektedir. |
| SEC-05 | `admin/portfolio.php` | 789, `functions.php:249` | **Güvensiz Dosya Yükleme (Blacklist Bypass)** | Yüksek | Kara liste tabanlı uzantı engellemesi (`.html`, `.svg`, `.phar`, `.shtml` hariç) Stored XSS ve kod yürütme riski taşır. |
| SEC-06 | `admin/portfolio.php`, `admin/certificates.php` | `portfolio.php:708`, `certificates.php:252` | **URL Doğrulama Eksikliği / Stored XSS** | Orta | `project_link` ve `link` alanlarında `javascript:` URI şeması kontrol edilmemektedir. |
| SEC-07 | `admin/portfolio.php` | 15-16, 676-682, 999-1021 | **Reflected Message Injection via GET** | Düşük | URL parametrelerinden (`?success_msg=...`, `?error_msg=...`) alert mesajı basılması manipülasyona açıktır. |
| SEC-08 | `admin/portfolio.php` | 844 | **Bozuk HTML Varlıkları (Entity Slicing)** | Düşük | `escape()` fonksiyonunun `mb_strimwidth()` öncesinde çağrılması HTML varlıklarını ortadan bölebilir. |

---

## 2. Veri Bütünlüğü ve Mantıksal Hatalar Matrisi (Data Integrity & Logic Flaws)

| No | Modül | Satır(lar) | Kusur Türü | Açıklama |
|---|---|---|---|---|
| INT-01 | `admin/portfolio.php` | 89-131, 169-176, 297-400, 527-545 | **Transaction Sınırlarının Eksikliği** | Proje, resim galerisi ve indirilebilir dosyalar arası çok tablolu INSERT/UPDATE/DELETE işlemleri transaction olmadan yapılmaktadır. |
| INT-02 | `admin/blog.php` | 125-131 | **Ters Sırada Silme / Yetim Yorumlar** | Disk üzerindeki görsel veritabanından önce silinmekte; ilişkili `blog_comments` kayıtları temizlenmemektedir. |
| INT-03 | `admin/skills.php` | 106-115 | **Kategori Silinirken Bağımlılık Denetimi Eksikliği** | `skill_categories` tablosundan kategori silindiğinde o kategoriye ait `skills` kayıtları yetim kalmaktadır. |
| INT-04 | `admin/timeline.php` | 35, 55, 70 | **Enum / Değer Doğrulama Eksikliği** | `type` alanı için whitelist denetimi (`in_array($type, ['exp', 'edu'])`) yapılmadan DB'ye yazılmaktadır. |
| INT-05 | Tümü | Çeşitli | **Pozitif ID Doğrulama Eksikliği** | `intval($_POST['id'])` değerinin `<= 0` kontrolü yapılmamaktadır. |
| INT-06 | Tümü | Çeşitli | **`rowCount()` Denetimsiz Başarı Mesajı** | Var olmayan ID ile UPDATE/DELETE yapıldığında 0 satır etkilense dahi kullanıcıya "Başarıyla güncellendi" denmektedir. |
| INT-07 | Tümü | Çeşitli | **Sessiz Düzenleme Hatası (`$_GET['edit']`)** | Var olmayan bir ID düzenlenmek istendiğinde hata uyarısı verilmeyip sessizce yeni ekleme formuna dönülmektedir. |

---

## 3. Modül Bazlı Detaylı İnceleme ve Düzeltmeler

### 3.1. `admin/blog.php`

#### [Açık 1] Path Traversal / Arbitrary File Deletion (Satır 95-97, 125-127)
* **Mevcut Kod:**
  ```php
  // Satır 95-97
  $old_image = '../uploads/' . $image_path;
  if (file_exists($old_image)) @unlink($old_image);

  // Satır 125-127
  if ($blog && !empty($blog['image_path'])) {
      $img = '../uploads/' . $blog['image_path'];
      if (file_exists($img)) @unlink($img);
  }
  ```
* **Sorun Analizi:** `$image_path` veritabanından doğrudan dosya yoluna eklenmektedir. Eğer veritabanındaki kayıt manipüle edilmişse veya `../` karakterleri içeriyorsa, hedef sistemdeki kritik dosyalar (`../data/site.db`, `.htaccess` vb.) silinebilir.
* **Önerilen Düzeltme:** Güvenli silme yardımcı fonksiyonu kullanılmalı ve `realpath()` denetimi yapılmalıdır:
  ```php
  function safe_delete_upload(?string $filename, string $base_dir = '../uploads/'): bool {
      if (empty($filename)) return false;
      $safe_name = basename($filename);
      $real_base = realpath($base_dir);
      $target = realpath($base_dir . '/' . $safe_name);
      if ($real_base && $target && strpos($target, $real_base) === 0 && is_file($target)) {
          return @unlink($target);
      }
      return false;
  }
  ```

#### [Kusur 2] Transaction Eksikliği ve Yetim Yorumlar (Satır 117-135)
* **Sorun Analizi:** Blog yazısı silindiğinde ilişkili yorumlar (`blog_comments` tablosundaki `post_id`) silinmemektedir. Ayrıca veritabanı silme işlemi başarısız olursa resim diskten önceden silinmiş olmaktadır.
* **Önerilen Düzeltme:**
  ```php
  $pdo->beginTransaction();
  try {
      $stmt = $pdo->prepare("SELECT image_path FROM blog WHERE id = :id");
      $stmt->execute(['id' => $id]);
      $blog = $stmt->fetch();
      
      if (!$blog) {
          throw new Exception("Silinecek blog yazısı bulunamadı.");
      }

      // 1. İlişkili yorumları sil
      $del_comments = $pdo->prepare("DELETE FROM blog_comments WHERE post_id = :post_id");
      $del_comments->execute(['post_id' => $id]);

      // 2. Blog kaydını sil
      $del_blog = $pdo->prepare("DELETE FROM blog WHERE id = :id");
      $del_blog->execute(['id' => $id]);

      $pdo->commit();

      // 3. Veritabanı işlemi başarılı olduktan sonra dosyayı sil
      if (!empty($blog['image_path'])) {
          safe_delete_upload($blog['image_path']);
      }
      $success_message = 'Blog yazısı ve ilişkili yorumlar başarıyla silindi.';
  } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $error_message = 'Hata: ' . $e->getMessage();
  }
  ```

---

### 3.2. `admin/portfolio.php`

#### [Açık 1] 9 Farklı Noktada Path Traversal Riskiyle Dosya Silme
* **Konumlar:** Satır 269, 280, 291, 323, 394, 507, 513, 524, 537.
* **Sorun Analizi:** Tekli indirilebilir dosyalar, kapak resimleri, proje galerisi ve dinamik proje dosyaları `basename()` ve kök dizin doğrulaması olmaksızın doğrudan `@unlink('../uploads/' . $path)` ile silinmektedir.
* **Önerilen Düzeltme:** Tüm dosya silme işlemleri `safe_delete_upload()` fonksiyonu üzerinden yapılmalıdır.

#### [Kusur 2] Transaction Sınırlarının Eksikliği (Satır 89-131, 297-400, 527-545)
* **Sorun Analizi:** Proje ekleme, güncelleme ve silme işlemleri `portfolio`, `project_images` ve `project_files` tabloları arasında yayılmıştır. Herhangi bir adımda (örneğin dosya listesi kaydedilirken) hata oluşursa işlem yarım kalmakta, veritabanında tutarsızlık oluşmaktadır.
* **Önerilen Düzeltme:** `$pdo->beginTransaction()` ve `$pdo->rollBack()` blokları zorunlu kılınmalı; diskten dosya silme işlemleri yalnızca `$pdo->commit()` sonrasında yürütülmelidir.

#### [Kusur 3] Güvensiz Dosya Formatı Kara Listesi (Satır 789, `functions.php:249`)
* **Sorun Analizi:** `handle_file_upload()` fonksiyonu sadece `['php', 'phtml', ...]` gibi kısıtlı bir listeyi engellemektedir. `.svg`, `.html`, `.shtml`, `.phar` gibi zararlı içerik (XSS / Server-side include) barındırabilecek dosyaların yüklenmesine izin vermektedir.
* **Önerilen Düzeltme:** Kara liste (blacklist) yerine güvenli dosya uzantıları beyaz listesi (whitelist) uygulanmalıdır:
  ```php
  $allowed_exts = ['pdf', 'zip', 'rar', '7z', 'tar', 'gz', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv'];
  if (!in_array($original_ext, $allowed_exts)) {
      throw new Exception("Sadece güvenli arşiv ve doküman formatları yüklenebilir.");
  }
  ```

#### [Kusur 4] HTML Entity Kesilme Hatası (Satır 844)
* **Mevcut Kod:**
  ```php
  <?php echo mb_strimwidth(escape($item['description']), 0, 80, '...'); ?>
  ```
* **Sorun Analizi:** `escape()` fonksiyonu özel karakterleri `&amp;`, `&#039;`, `&quot;` formatına çevirir. `mb_strimwidth()` bu metni 80 karaktere kırptığında, bir entity tam ortasından kesilerek (örn. `&am...`) bozuk HTML oluşturabilir.
* **Önerilen Düzeltme:** Önce kırpma, sonra HTML escape işlemi yapılmalıdır:
  ```php
  <?php echo escape(mb_strimwidth($item['description'], 0, 80, '...')); ?>
  ```

---

### 3.3. `admin/certificates.php`

#### [Açık 1] Path Traversal / Arbitrary File Deletion (Satır 75-77, 105-107)
* **Sorun Analizi:** Sertifika resmi güncellenirken ve silinirken dosya adı kontrol edilmeden silinmektedir.
* **Önerilen Düzeltme:** `safe_delete_upload($cert['image_path'])` kullanılmalıdır.

#### [Kusur 2] XSS / javascript: URL Doğrulama Eksikliği (Satır 43, 252)
* **Sorun Analizi:** Doğrulama linki (`link`) alanına `javascript:alert(1)` veya zararlı şemalar girilebilir.
* **Önerilen Düzeltme:**
  ```php
  if (!empty($link) && !filter_var($link, FILTER_VALIDATE_URL)) {
      $error_message = 'Lütfen geçerli bir URL formatı girin (http/https).';
  } elseif (!empty($link)) {
      $scheme = parse_url($link, PHP_URL_SCHEME);
      if (!in_array(strtolower($scheme), ['http', 'https'])) {
          $error_message = 'Sadece HTTP ve HTTPS bağlantılarına izin verilir.';
      }
  }
  ```

---

### 3.4. `admin/comments.php`

#### [Kusur 1] Yetim Yorumlar (Orphaned Comments) (Satır 53-59)
* **Sorun Analizi:** Blog yazısı silindiğinde yorumlar veritabanında kalmaktadır. Arayüzde `Silinmiş Yazı` olarak gösterilmekte fakat veritabanı şişmektedir.
* **Önerilen Düzeltme:** Blog silme işleminde cascade silme tetiklenmeli veya SQLite üzerinde foreign key cascade aktif edilmelidir.

#### [Kusur 2] Satır Güncelleme / Silme Doğrulaması (Satır 24-48)
* **Sorun Analizi:** `$id = intval($_POST['id']);` kontrolünde `$id > 0` şartı aranmamakta ve `$stmt->rowCount()` denetlenmemektedir.
* **Önerilen Düzeltme:**
  ```php
  if ($id <= 0) {
      $error_message = 'Geçersiz yorum ID.';
  } else {
      $stmt = $pdo->prepare("UPDATE blog_comments SET is_approved = 1 WHERE id = :id");
      $stmt->execute(['id' => $id]);
      if ($stmt->rowCount() > 0) {
          $success_message = 'Yorum başarıyla onaylandı.';
      } else {
          $error_message = 'Yorum bulunamadı veya zaten onaylı.';
      }
  }
  ```

---

### 3.5. `admin/messages.php`

#### [Kritik Açık 1] GET İsteğiyle Tetiklenen CSRF Açığı (Satır 42-48, 183)
* **Mevcut Kod:**
  ```php
  // Satır 42-48
  if (isset($_GET['mark_read'])) {
      $id = intval($_GET['mark_read']);
      $pdo->prepare("UPDATE messages SET is_read = 1 WHERE id = :id")->execute(['id' => $id]);
      header("Location: messages.php");
      exit;
  }
  ```
  ```html
  <!-- Satır 183 -->
  <a href="messages.php?mark_read=<?php echo $msg['id']; ?>" class="btn btn-sm btn-primary">Okundu İşaretle</a>
  ```
* **Sorun Analizi:** HTTP GET isteği ile doğrudan veri tabanında durum değişikliği (`is_read = 1`) yapılmaktadır. CSRF token doğrulaması yoktur. Bir saldırgan `messages.php?mark_read=1` linkini içeren bir görseli admin paneline veya e-postaya yerleştirerek adminin haberi olmadan tüm mesajları okunmuş olarak işaretleyebilir. Üstelik dosyanın 30-38. satırlarında CSRF korumalı bir POST bloğu zaten mevcuttur!
* **Önerilen Düzeltme:**
  1. 42-48. satırlardaki `$_GET['mark_read']` bloğu tamamen kaldırılmalıdır.
  2. 183. satırdaki `<a>` linki yerine CSRF tokenlı POST formu kullanılmalıdır:
  ```html
  <form action="messages.php" method="POST" style="display: inline;">
      <input type="hidden" name="csrf_token" value="<?php echo escape($token); ?>">
      <input type="hidden" name="action" value="mark_read">
      <input type="hidden" name="id" value="<?php echo (int)$msg['id']; ?>">
      <button type="submit" class="btn btn-sm btn-primary">Okundu İşaretle</button>
  </form>
  ```

---

### 3.6. `admin/references.php`

#### [Kusur 1] Girdi Doğrulama ve Etkilenen Satır Kontrolü (Satır 40, 58-69)
* **Sorun Analizi:** `$display_order` değeri negatif veya geçersiz olabilir. Güncelleme sorgusunda `$stmt->rowCount()` kontrol edilmemektedir.
* **Önerilen Düzeltme:** Pozitif ID denetimi, sıralama için varsayılan sınır değerleri ve `rowCount()` denetimi eklenmelidir.

---

### 3.7. `admin/skills.php`

#### [Kusur 1] Kategori Silinirken Yetim Yetenekler Oluşması (Satır 106-115)
* **Sorun Analizi:**
  ```php
  $cat_id = intval($_POST['category_id']);
  $stmt = $pdo->prepare("DELETE FROM skill_categories WHERE id = :id");
  $stmt->execute(['id' => $cat_id]);
  ```
  `skill_categories` tablosundan bir kategori silindiğinde, o kategoriye atanmış olan yeteneklerin `category` sütunu metin olarak kalmakta, kategori listelerinde bulunamayan hayalet kategoriler oluşmaktadır.
* **Önerilen Düzeltme:** Kategori silinmeden önce o kategoriye bağlı yetenek olup olmadığı sorgulanmalı; varsa silme işlemi engellenmeli veya yetenekler varsayılan bir kategoriye aktarılmalıdır:
  ```php
  $stmt_check = $pdo->prepare("SELECT COUNT(*) as cnt FROM skills WHERE category = (SELECT name FROM skill_categories WHERE id = :id)");
  $stmt_check->execute(['id' => $cat_id]);
  if ($stmt_check->fetch()['cnt'] > 0) {
      $error_message = 'Bu kategoriye atanmış yetenekler bulunmaktadır. Lütfen önce ilgili yeteneklerin kategorisini değiştirin.';
  } else {
      $stmt = $pdo->prepare("DELETE FROM skill_categories WHERE id = :id");
      $stmt->execute(['id' => $cat_id]);
      $success_message = 'Kategori başarıyla silindi.';
  }
  ```

#### [Kusur 2] Hata Mesajlarında Veritabanı Detaylarının Sızması (Satır 51, 78, 88, 113)
* **Sorun Analizi:** `$error_message = 'Hata: ' . $e->getMessage();` doğrudan PDO hata detaylarını (tablo isimleri, sözdizimi hataları) ekrana basmaktadır.
* **Önerilen Düzeltme:** Hatalar `error_log()` ile sunucu loglarına kaydedilmeli, kullanıcıya dostça ve genel bir mesaj verilmelidir.

---

### 3.8. `admin/timeline.php`

#### [Kusur 1] Tür (Type) Alanında Whitelist Denetimi Eksikliği (Satır 35)
* **Sorun Analizi:** `$type = trim($_POST['type']);` değeri doğrudan veritabanına kaydedilmektedir. Form arayüzünde sadece `'exp'` ve `'edu'` seçenekleri bulunmasına rağmen sunucu tarafında whitelist doğrulaması yapılmamaktadır.
* **Önerilen Düzeltme:**
  ```php
  $allowed_types = ['edu', 'exp'];
  if (!in_array($type, $allowed_types, true)) {
      $error_message = 'Geçersiz zaman çizelgesi türü seçildi.';
  }
  ```

---

## 4. Kod Kalitesi ve Yeniden Yapılandırma (Refactoring) Mimarisi

### 4.1. Devasa Kod Tekrarı Analizi (Code Duplication)
İncelenen 8 dosyanın her birinde:
1. **HTML Header & Meta Tagleri:** 25-30 satır birebir aynı.
2. **Kullanıcı Bilgisi ve Çıkış Butonu:** 10 satır birebir aynı.
3. **Sidebar Navigasyonu:** 40 satır (sadece `active` sınıfı değişen 11 adet link) her sayfaya tek tek kopyalanmış.
4. **Alert Kutuları:** Success ve error mesaj blokları her dosyada tekrar ediyor.
5. **Otomatik Çeviri Blokları:** `auto_translate()` çağrıları her form işleme bloğunda tekrarlanıyor.

### 4.2. Önerilen Parçalı Şablon Mimarisi (View Partials)
Admin paneli dizinine `includes/` veya `partials/` klasörü eklenerek ortak bileşenler ayrıştırılmalıdır:
* `admin/partials/header.php` - HTML head, fontlar, CSS, üst bar.
* `admin/partials/sidebar.php` - Aktif sayfa parametresi (`$active_page`) alan tekil navigasyon menüsü.
* `admin/partials/alerts.php` - `$success_message` ve `$error_message` gösterim bileşeni.
* `admin/partials/footer.php` - Kapanış tagleri ve ortak scriptler.

### 4.3. Tip Güvenliği ve Modern PHP Standartları
* Tüm PHP dosyalarının başına `declare(strict_types=1);` eklenmelidir.
* Tüm yardımcı fonksiyonlarda (`functions.php`, `auth.php`) parametre ve dönüş tipleri belirtilmelidir (`string`, `int`, `?string`, `void`, `bool`).
* Veritabanı sorguları ve CRUD eylemleri prosedürel sayfa gövdesinden çıkarılarak basit bir servis veya controller katmanına taşınmalıdır.
