# Guvenlik ve Hata Denetim Raporu (Security & Error Audit 2026)

Bu dokuman, kisisel portfoy web sitesinin tum genel (public), yonetici (admin), API ve cekirdek altyapi bilesenlerinde gerceklestirilen kapsamli hata kontrolu (error checking) ve guvenlik denetimi (security audit) bulgularini, giderilen kusurlari, eklenen fonksiyonlari ve sinir durumlarini (edge cases) belgeler.

---

## 1. Denetim Ozeti ve Kapsam

- **Denetlenen Dizinler ve Dosyalar:**
  - Genel Ucnoktalar: `index.php`, `blog.php`, `project.php`, `cv.php`, `privacy.php`, `privacy.html`, `404.php`, `sitemap.php`
  - API Ucnoktasi: `api/contact.php`
  - Yonetim Paneli: `admin/index.php`, `admin/login.php`, `admin/logout.php`, `admin/blog.php`, `admin/certificates.php`, `admin/comments.php`, `admin/messages.php`, `admin/portfolio.php`, `admin/references.php`, `admin/skills.php`, `admin/timeline.php`
  - Cekirdek Moduller: `includes/db.php`, `includes/auth.php`, `includes/functions.php`, `includes/config.php`, `includes/admin_lang.php`
  - Sunucu Guvenlik Dosyalari: `.htaccess`, `uploads/.htaccess`, `robots.txt`

- **Sintaks Denetimi Sonucu:** Tum 25 PHP dosyasi ve `privacy.html` PHP 8.2 CLI uzerinde `php -l` ile denetlenmis, 0 hata tespit edilmistir.

---

## 2. Tespit Edilen ve Giderilen Guvenlik Aciklari ve Hatalar

### SEC-01: Host Header Injection ve Protokol Tutarsizligi
- **Etkilenen Dosyalar:** `index.php`, `blog.php`, `project.php`, `404.php`, `sitemap.php`, `privacy.php`
- **Sorun:** Sayfalarda `$site_url` degiskeni olusturulurken dogrudan `$_SERVER['HTTP_HOST']` kullanilmaktaydi ve ters vekil sunucu (reverse proxy) arkasindaki HTTPS istekleri (`HTTP_X_FORWARDED_PROTO`, port 443) goz ardi edilmekteydi. Bu durum Host Header Injection, sahte canonical/OpenGraph baglantilari ve SEO zehirlenmesine yol acabilmekteydi.
- **Cozum:** [`includes/functions.php`](file:///D:/GitHub/kisiselsite/includes/functions.php) icerisine `get_site_url(): string` yardimci fonksiyonu eklendi. Regex ile host kontrolu (`^[a-zA-Z0-9.:-]+$`), SSL ve port dogrulamasi ve Windows dizin ters slash duzeltmesi tek merkezde toplandi.

### SEC-02: Veritabani Gocu (Migration) Sema Uyumsuzlugu
- **Etkilenen Dosya:** `admin/index.php` (Satir 306 ve 379)
- **Sorun:** `portfolio` tablosuna eklenen `has_privacy_policy`, `privacy_policy` ve `privacy_policy_en` kolonlari, `admin/index.php` icerisindeki MySQL ve SQLite gecis DDL scriptlerine dahil edilmemisti. Admin panelinden SQLite -> MySQL veya MySQL -> SQLite aktarimi yapildiginda veritabani tablosu eksik kolonla olusturulmakta ve aktarim sirasinda PDO istisnasi firlatilmaktaydi.
- **Cozum:** Her iki veritabani goc SQL semasina eksik 3 kolon eklendi (`has_privacy_policy INTEGER DEFAULT 0, privacy_policy TEXT DEFAULT NULL, privacy_policy_en TEXT DEFAULT NULL`).

### SEC-03: Arbitrary File Deletion / Path Traversal
- **Etkilenen Dosya:** `admin/index.php` (Satir 188-193)
- **Sorun:** Yonetici profil fotografi guncellenirken eski gorsel `unlink('../uploads/' . $settings['profile_image'])` ile dogrudan siliniyordu. Dosya adi manipule edilmis bir deger tasidiginda dizin sinirlari asilabilirdi.
- **Cozum:** `safe_delete_upload((string)$settings['profile_image'])` cagrisiyla degistirildi. `realpath()` ve kok dizin sinir kontrolu devreye alindi.

### SEC-04: Bilgi Sizintisi (Information Disclosure via Exception Messages)
- **Etkilenen Dosyalar:** `admin/index.php`, `admin/blog.php`, `admin/certificates.php`, `admin/messages.php`, `admin/skills.php`, `admin/timeline.php`
- **Sorun:** Catch bloklarinda `$error_message = 'Hata: ' . $e->getMessage();` seklinde ham PDO istisna mesajlari ekrana basiliyordu. Bu durum tablo isimleri, dosya yollari ve veritabani mimarisini kullaniciya sızdırmaktaydı.
- **Cozum:** Hatalarin tamami `error_log()` ile sunucu loglarina yonlendirildi; arayuzde kullaniciya jenerik ve guvenli hata mesajlari donduruldu.

### SEC-05: Kod Tekrari ve Ayrisma (privacy.html Kod Klonu)
- **Etkilenen Dosya:** `privacy.html`
- **Sorun:** `privacy.html` dosyasi 62 KB boyutunda `privacy.php` dosyasinin birebir PHP kaynak kodu kopyasiydi. Herhangi bir duzenlemede iki dosyanin birbirinden kopmasi (code drift) kacinilmazdi.
- **Cozum:** `privacy.html` dosyasi, dogrudan `privacy.php` dosyasini `require_once` eden 4 satirlik yalin ve guvenli bir kopruye donusturuldu.

### SEC-06: Tanimsiz Degisken Uyarisi (Undefined Variable $clean_host)
- **Etkilenen Dosya:** `privacy.php` (Satir 1146 ve 1162)
- **Sorun:** Iletisim kutusu ve altbilgi (footer) icerisinde `$clean_host` kullanilmis fakat `$clean_host` tanimlanmadigi icin PHP 8 Warning uyarisi uretilmekteydi.
- **Cozum:** `$site_url = get_site_url();` sonrasinda `$clean_host = (string)(parse_url($site_url, PHP_URL_HOST) ?? 'localhost');` tanimlanarak uyari tamamen giderildi.

### SEC-07: SQL Sorgusu Belirsizligi (Query Ambiguity)
- **Etkilenen Dosya:** `privacy.php` (Satir 38-42)
- **Sorun:** Proje sorgulanirken `WHERE slug = :slug OR id = :id_alt` sorgusunda metin girdilerde `:id_alt` degeri `0` olarak baglaniyordu.
- **Cozum:** Girdinin numerik olup olmadigi kontrol edilerek sorgu dallandirildi; sayisal olmayan slug isteklerinde yalnizca `slug = :slug` calistirilmasi saglandi.

### SEC-08: Apache 2.4 / PHP 8 Modul Uyumlulugu
- **Etkilenen Dosyalar:** `.htaccess`, `uploads/.htaccess`
- **Sorun:** `.htaccess` dosyalarinda yalnizca `mod_php.c` ve `mod_php7.c` kontrol ediliyordu. Modern PHP 8 Apache ortamlarinda `mod_php8.c` kontrolu eksikti.
- **Cozum:** `<IfModule mod_php8.c>` bloklari hem kok `.htaccess` dosyasina hem de `uploads/.htaccess` dosyasina eklendi.

### SEC-09: Istemci Tarafi XSS Fallback Guvenligi
- **Etkilenen Dosyalar:** `blog.php`, `project.php`
- **Sorun:** `Marked.js` ciktisi DOMPurify ile temizlenirken, `typeof DOMPurify !== 'undefined'` kosulu saglanmadiginda ham HTML ciktisi dogrudan `innerHTML`'e aktariliyordu. CDN ag kesintisi veya adblocker durumunda bu durum potansiyel XSS acigi olusturuyordu.
- **Cozum:** DOMPurify kutuphanesi yuklenemediginde script `textContent` uzerinden guvenli metin cikartacak sekilde guclendirildi.

### QUAL-10: `cv.php` Modernizasyonu ve Tip Guvenligi
- **Etkilenen Dosya:** `cv.php`
- **Sorun:** Dosya basinda `declare(strict_types=1);` eksikti. `functions.php` icerisindeki `get_lang()` ve `__()` fonksiyonlari yerine dosya icerisinde tanimlanan yerel `t()` fonksiyonu kullanilmaktaydi.
- **Cozum:** `cv.php` dosyasina `declare(strict_types=1);` eklendi, `$lang = get_lang();` yapilandirildi, yerel `t()` kaldirilarak tum cagrilari `__()` yardimcisina yonlendirildi ve `translate_date_string(?string): string` katı tip bildirimleriyle guclendirildi.

### SEC-10: Logout CSRF ve Navigasyon Uyumsuzlugu
- **Etkilenen Dosyalar:** `admin/logout.php`, `admin/blog.php`, `admin/certificates.php`, `admin/comments.php`, `admin/index.php`, `admin/messages.php`, `admin/portfolio.php`, `admin/references.php`, `admin/skills.php`, `admin/timeline.php`
- **Sorun:** `admin/logout.php` uzerinde CSRF denetimi (`verify_csrf_token($token)`) zorunlu kilinmis ancak tum admin sayfalarindaki cikis baglantisi parametresiz `<a href="logout.php">` olarak kalmisti. Bu nedenle yonetici cikis butonuna bastiginda CSRF basarisiz sayilarak tekrar panele yonlendiriliyordu ve cikis yapilamiyordu.
- **Cozum:** Tum 9 admin sayfasindaki cikis baglantilarina `?csrf=<?php echo urlencode(generate_csrf_token()); ?>` parametresi eklendi. `admin/logout.php` uzerinde dogrudan parametresiz erisimlerde sessiz yonlendirme yerine CSRF korumali dogrulama ekrani sunularak Logout CSRF tamamen engellendi.

### SEC-11: Veritabani Yapilandirmasinda Bilgi Sizintisi (PDO Error Disclosure)
- **Etkilenen Dosya:** `admin/index.php` (Satir 249 ve 349)
- **Sorun:** MySQL baglanti testi ve SQLite-MySQL veri aktarimi sirasinda firlatilan istisnalar `Hata: ' . $test_err` veya `$ex->getMessage()` seklinde arayuz uyarilarinda gosteriliyordu. Bu durum baglanti basarisiz oldugunda veritabani sunucusu, baglanti portu veya ic sema detaylarini sizdirabilmekteydi.
- **Cozum:** Istisna detaylari `error_log()` ile sunucu loglarina yonlendirildi; yonetici paneline guvenli, temiz hata uyarilari donduruldu.

### SEC-12: Istatistik Sorgusunda SQL Degisken Interpolasyonu
- **Etkilenen Dosya:** `admin/index.php` (Satir 521)
- **Sorun:** Gunluk istatistikler sorgulanirken `$stats_today = $pdo->query("SELECT ... WHERE visit_date = '$today'")` seklinde string icine degisken gomulmustu.
- **Cozum:** Sorgu PDO prepared statement yapisina gecirildi: `$stmt_today = $pdo->prepare("SELECT ... WHERE visit_date = :today"); $stmt_today->execute(['today' => $today]);`.

### SEC-13: Apache 2.2 / 2.4 Uyumlu Dizin ve Veritabani Erisim Engeli
- **Etkilenen Dosyalar:** `data/.htaccess`, `uploads/.htaccess`, `.htaccess`
- **Sorun:** `.htaccess` dosyalarinda yalnizca Apache 2.4+ direktifi olan `Require all denied` kullanilmisti. Apache 2.2 veya uyumluluk modundaki eski paylasimli hosting ortamlarinda `Order deny,allow \n Deny from all` direktifi bulunmadiginda veritabani dosyasina erisim riski dogabilmekteydi.
- **Cozum:** `<IfModule mod_authz_core.c>` ve `<IfModule !mod_authz_core.c>` bloklariyla hem Apache 2.4 hem de Apache 2.2 icin cift katmanli erisim engeli saglandi.

### SEC-14: Blog Yorumlarinda Flood ve Bot Korumasi
- **Etkilenen Dosya:** `blog.php` (Satir 58-81)
- **Sorun:** Ziyaretci yorumlarinda CSRF ve honeypot bulunmasina ragmen, ardisik gonderimlerde zaman asimi (cooldown) denetimi yoktu. Bir saldirgan oturum icerisinde saniyede onlarca sahte yorum gonderebilirdi.
- **Cozum:** Yorum formu gonderimlerine 30 saniyelik zorunlu oturum bekleme suresi (`$_SESSION['last_comment_time']`) eklendi.

### SEC-15: Sunucu Bagimsiz HTTP Guvenlik Basliklari Bootstrap'i
- **Etkilenen Dosya:** `includes/functions.php`
- **Sorun:** Guvenlik basliklari yalnizca Apache modulu (`mod_headers.c`) uzerinden verilmekteydi; Nginx, Caddy, Docker veya yerel PHP sunucusu calistirildiginda guvenlik basliklari gonderilmiyordu.
- **Cozum:** `send_security_headers(): void` fonksiyonu olusturuldu ve `functions.php` bootstrap asamasinda otomatik cagrilarak sunucu turunden bagimsiz guvenlik basliklarinin yayinlanmasi saglandi.

---

## 3. Eklenen / Guncellenen Fonksiyonlar Teknik Detaylari

### `get_site_url(): string` ([`includes/functions.php`](file:///D:/GitHub/kisiselsite/includes/functions.php))
- **Aciklama:** Sunucu ortam degiskenlerinden guvenli, normalize edilmis ve trailing slash icermeyen site kok URL adresini dondurur.
- **Parametreler:** Yok.
- **Donus Tipi:** `string` (Ornek: `https://muhammeteminbalcioglu.com` veya `http://localhost:8000`).
- **Guvenlik Mekanizmasi:** Host regex kontrolu (`^[a-zA-Z0-9.:-]+$`), SSL ve port dogrulamasi, Windows ters slash duzeltmesi.

### `send_security_headers(): void` ([`includes/functions.php`](file:///D:/GitHub/kisiselsite/includes/functions.php))
- **Aciklama:** Apache disindaki sunucularda da (Nginx, Caddy vb.) guvenlik basliklarinin eksiksiz iletilmesini saglar.
- **Parametreler:** Yok.
- **Donus Tipi:** `void`.
- **Eklenen Basliklar:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-XSS-Protection: 1; mode=block`, `Permissions-Policy`, `X-Permitted-Cross-Domain-Policies: none`.

### `get_client_ip(): string` ([`includes/auth.php`](file:///D:/GitHub/kisiselsite/includes/auth.php) & [`includes/functions.php`](file:///D:/GitHub/kisiselsite/includes/functions.php))
- **Aciklama:** Sahte `X-Forwarded-For` basliklarina karsi guvenli istemci IP tespiti yapar.
- **Parametreler:** Yok.
- **Donus Tipi:** `string` (Gecerli IP adresi veya fallback `'127.0.0.1'`).

