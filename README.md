# PHP & SQLite Personal Portfolio

Modern, dinamik ve yonetim paneline sahip, coklu dil (TR/EN) ve aydinlik/karanlik tema destekli, guvenligi sertlestirilmis kisisel portfoy web sitesi.

---

## One Cikan Ozellikler

- **Modern Tasarim:** Glassmorphism etkileri, yumusak gecisli animasyonlar, ozel fontlar (Outfit) ve modern tipografi.
- **Aydinlik & Karanlik Tema:** Kullanici tercihine gore aninda degisebilen, admin panelinden ozel renk paletleri (Primary/Secondary) ayarlanabilen tema sistemi. CSS enjeksiyonuna karsi hex renk denetimi uygulanmistir.
- **Coklu Dil Destegi (TR/EN):** Google Ceviri API entegrasyonu (TLS sertifika dogrulamali) sayesinde admin panelinden girilen Turkce icerikler otomatik olarak Ingilizceye cevrilir.
- **Yazdirilabilir CV Destegi:** Ozellestirilmis ve dogrudan PDF olarak kaydedilebilir/yazdirilabilir TR/EN CV sablonu ([`cv.php`](file:///D:/GitHub/kisiselsite/cv.php)).
- **Resimlerde Lazy Loading:** Web performansini artirmak amaciyla gorsellerin tembel yuklenmesi (lazy loading) destegi.
- **Yonetim Paneli (Admin Dashboard):** Sitedeki tum icerikleri yonetme imkani:
  - **Genel Ayarlar:** Site basligi, sosyal medya linkleri, logo yazilari, profil fotografi, favicon yonetimi ve yonetici bilgileri.
  - **Yetenekler:** Yuzdelik oranlar, kategoriler ve dil bazli isimler.
  - **Portfoy/Projeler:** Gorsel, kategori, detayli TR/EN aciklama ve GitHub/Canli linkleri.
  - **Blog Yonetimi:** Blog gonderileri ekleme, kapak gorseli yukleme, TR/EN metin destegi ve ziyaretci sayaclari.
  - **Yorum Yonetimi:** Blog yazilarina gelen ziyaretci yorumlarini onaylama, yayindan kaldirma ve silme islemleri (CSRF ve bot tuzakli).
  - **Zaman Cizelgesi:** Egitim ve Is deneyimleri (Siralama ve tarih araliklari TR/EN yonetimi).
  - **Sertifikalar:** Dogrulama linkleri, veren kuruluslar ve gorsel yukleme.
  - **Referans Yonetimi:** CV sayfasinda gorunur referans bilgileri ekleme, duzenleme ve siralama.
  - **Gelen Kutusu:** Iletisim formundan gelen mesajlari okuma, filtreleme ve yonetme.
- **Istatistikler ve Analitik:** SQLite uzerinde calisan entegre sayfa goruntulenmesi ve gunluk tekil ziyaretci sayaci.
- **Google Play & App Store Uyumlu Gizlilik Politikasi:** Mobil uygulamalar (Bal Gamepad, Bal Tarifler vb.) ve web projeleri icin proje bazinda ozel gizlilik politikasi tanimlama (TR/EN metin destegi), admin panelinden sayfa acma/kapama secicisi (`has_privacy_policy`), temiz URL yonlendirmeleri (`/privacy/<slug>`), interaktif proje secici acilir kutusu ve Google Play crawlerlari ile tam uyumlu resmi gizlilik politikasi altyapisi ([`privacy.html`](file:///D:/GitHub/kisiselsite/privacy.html) & [`privacy.php`](file:///D:/GitHub/kisiselsite/privacy.php)).

---

## Guvenlik Mimarisi ve Sertlestirme

Sistem uzerinde kapsamli guvenlik denetimleri gerceklestirilmis ve asagidaki koruma katmanlari devreye alinmistir:

1. **Kaba Kuvvet (Brute-Force) ve Hizmet Engelleme Korumasi:**
   - [`includes/auth.php`](file:///D:/GitHub/kisiselsite/includes/auth.php) icerisinde veritabani destekli kalici IP hiz sinirlama (`login_attempts` tablosu).
   - 15 dakikalik zaman diliminde 5 hatali giris denemesini asan IP adresleri kilitlenir.
   - Zamanlama saldirilarini (timing attacks) engellemek amaciyla sahte hash karsilastirmalari uygulanir.
2. **Oturum Guvenligi:**
   - Siki oturum yapilandirmasi: `use_strict_mode = 1`, `cookie_httponly = 1`, `cookie_samesite = Strict`.
   - Istemci degismezligi (session hijacking) denetimi: SHA-256 tabanli User-Agent ve IP alt agi (subnet) parmak izi dogrulamasi.
   - Oturum sabitlemeye karsi oturum acilisinda `session_regenerate_id(true)`.
3. **CSRF Korumasi:**
   - Formlar ve AJAX istekleri icin `random_bytes(32)` ile kriptografik olarak guvenli CSRF belirtecleri.
   - Zamanlama guvenli dogrulama (`hash_equals`) ve tip guvenligi denetimi.
   - Tum admin CRUD aksiyonlarinda (silme, durum degistirme, yedekleme) ve oturum kapatmada zorunlu CSRF dogrulamasi ([`admin/logout.php`](file:///D:/GitHub/kisiselsite/admin/logout.php)). Dogrudan erisimlerde Logout CSRF onleyici onay arayuzu.
4. **Dosya Yukleme ve Dizin Atlama (Path Traversal) Guvenligi:**
   - Gorsel yuklemelerinde MIME tipi denetimi (`finfo`).
   - Proje ek dosyalarinda siki izin listesi (strict allowlist); calistirilabilir script uzantilari (`.php*`, `.cgi`, `.py`, `.sh`, `.bat` vb.) engellenir.
   - Favicon yuklemelerinde Depolanmis XSS (Stored XSS) onlemek icin SVG formatina izin verilmez.
   - Yuklenen dosyalari silerken [`safe_delete_upload()`](file:///D:/GitHub/kisiselsite/includes/functions.php) ile `realpath()` ve kok dizin sinir kontrolu.
   - `/uploads/.htaccess` ile yukleme dizininde betik calistirma tamamen yasaklanmistir.
5. **XSS ve Enjeksiyon Korumasi:**
   - Tum HTML ciktilarinda [`escape()`](file:///D:/GitHub/kisiselsite/includes/functions.php) (`htmlspecialchars`).
   - Markdown iceriklerinde istemci tarafinda DOMPurify ile sanitizasyon.
   - Dinamik renk ve baglanti alanlarinda [`sanitize_hex_color()`](file:///D:/GitHub/kisiselsite/includes/functions.php) ve [`sanitize_url()`](file:///D:/GitHub/kisiselsite/includes/functions.php).
   - PDO parametreli sorgulari (Prepared Statements) ile 100% SQL Injection korumasi.
6. **Iletisim Formu Bot ve Flood Korumasi (IP Rate Limiting & Cooldown):**
   - [`api/contact.php`](file:///D:/GitHub/kisiselsite/api/contact.php) uzerinde gorunmez honeypot tuzagi, CSRF belirtec dogrulamasi.
   - Çerez sifirlamalarina karsi kalici veritabani tabanli IP hiz sinirlama (`check_contact_rate_limit()`):
     - Ayni IP'den pes pese gonderimlerde 60 saniyelik zorunlu bekleme suresi (cooldown).
     - 1 saatlik kayan pencerede IP basina azami 5 mesaj siniri.
     - Sinir asiminda HTTP 429 Too Many Requests ve dinamik `Retry-After` basligi.
     - On yuzde form butonunda otomatik canli geri sayim sayaci ve admin panelinde gonderen IP adresini goruntuleme ([`docs/contact_rate_limiting.md`](file:///D:/GitHub/kisiselsite/docs/contact_rate_limiting.md)).
7. **Sunucu ve Baslik Guvenligi (Security Headers & Hardening):**
   - [`.htaccess`](file:///D:/GitHub/kisiselsite/.htaccess), [`data/.htaccess`](file:///D:/GitHub/kisiselsite/data/.htaccess) ve [`uploads/.htaccess`](file:///D:/GitHub/kisiselsite/uploads/.htaccess) uzerinde hem Apache 2.4 hem de Apache 2.2 (`mod_authz_core`) cift katmanli direktifleriyle dizin listeleme ve dosya korumasi.
   - Hassas dosya uzantilari (`.git`, `.env`, `.db`, `.sqlite`, `.lock`, `.yml`, `.ini`, `.log` vb.) dis erisime tamamen kapatilmistir.
   - Apache `mod_headers` ve PHP bootstrap katmaninda ([`send_security_headers()`](file:///D:/GitHub/kisiselsite/includes/functions.php)) sunucu turunden bagimsiz HTTP guvenlik basliklari (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-XSS-Protection: 1; mode=block`, `Permissions-Policy`, `X-Permitted-Cross-Domain-Policies: none`) zorunlu kilinmistir.

---

## Kurulum ve Calistirma

Bu proje **PHP (8.0+)** ve **SQLite3** kullanilarak gelistirilmistir. Harici bir MySQL sunucusuna ihtiyac duymaz, veritabani dogrudan `data/site.db` dosyasi icinde tutulur (opsiyonel MySQL destegi mevcuttur).

### Gereksinimler
- PHP 8.0 veya uzeri
- PHP eklentileri: `pdo_sqlite`, `sqlite3`, `curl` (otomatik ceviri icin), `openssl` (otomatik ceviri icin)

### Adimlar

1. Projeyi bilgisayariniza indirin veya klonlayin:
   ```bash
   git clone https://github.com/Eminbalci/kisiselsite.git
   ```
2. Proje dizinine gidin:
   ```bash
   cd kisiselsite
   ```
3. Yerel PHP sunucusunu baslatin:
   ```bash
   php -S localhost:8000
   ```
4. Tarayicinizda [http://localhost:8000](http://localhost:8000) adresine giderek siteyi goruntuleyin.
5. Yonetim paneline girmek icin [http://localhost:8000/admin](http://localhost:8000/admin) adresini ziyaret edin:
   - Varsayilan Admin Kullanici Adi: `admin`
   - Varsayilan Admin Sifresi: `123456`
   *(Giris yaptiktan sonra sifrenizi Ayarlar sayfasindan degistirmeniz onerilir.)*

---

## Canli Sunucuya (cPanel / Apache vb.) Yukleme (Deployment)

1. Proje dosyalarini bir `.zip` arsivi haline getirin (Git dizinleri veya yerel gecici dosyalari haric tutun).
2. Hosting panelinize (cPanel vb.) giris yapin ve **Dosya Yoneticisi (File Manager)** acin.
3. Sitenin yayinlanacagi ana dizine (`public_html`) arsivi yukleyip cikartin.
4. **Klasor ve Veritabani Izinleri:**
   - `data` klasorunun izni **755** olmalidir.
   - `data/site.db` dosyasinin izni **664** veya **666** olmalidir.
   - `uploads` klasorunun izni **755** olmalidir.
5. **PHP Modulleri:**
   PHP surumunun **8.0 veya uzeri** oldugundan ve su modullerin aktif oldugundan emin olun: `pdo_sqlite`, `sqlite3`, `curl`, `openssl`, `fileinfo`.
6. **Dosya Yukleme Limitleri:**
   Yukleme boyut limitleri hakkinda detayli bilgi icin [`docs/upload_limit_configuration.md`](file:///D:/GitHub/kisiselsite/docs/upload_limit_configuration.md) dokumanini inceleyin.

---

## Dizin Yapisi

- `/admin/` - Yonetim paneli dosyalari (Dashboard, CRUD modulleri, oturum yonetimi).
- `/api/` - Iletisim formu icin AJAX tabanli JSON ucnoktasi ([`api/contact.php`](file:///D:/GitHub/kisiselsite/api/contact.php)).
- `/data/` - SQLite veritabani dosyasinin (`site.db`) bulundugu dizin. `.htaccess` ile dogrudan web erisimine kapatilmistir.
- `/docs/` - Teknik dokumantasyon ve denetim raporlari:
  - [`docs/contact_rate_limiting.md`](file:///D:/GitHub/kisiselsite/docs/contact_rate_limiting.md): Iletisim formu kalici IP hiz sinirlama ve zaman asimi (cooldown) mimarisi.
  - [`docs/security_and_error_audit_2026.md`](file:///D:/GitHub/kisiselsite/docs/security_and_error_audit_2026.md): Kapsamli guvenlik sertlestirme ve hata denetim raporu (2026).
  - [`docs/privacy_policy_page.md`](file:///D:/GitHub/kisiselsite/docs/privacy_policy_page.md): Gizlilik politikasi mimarisi ve Google Play / Web uyumluluk dokumani.
  - [`docs/security_and_code_quality_audit.md`](file:///D:/GitHub/kisiselsite/docs/security_and_code_quality_audit.md): Genel ve cekirdek guvenlik denetim raporu.
  - [`docs/admin_crud_security_audit.md`](file:///D:/GitHub/kisiselsite/docs/admin_crud_security_audit.md): Admin CRUD modulleri guvenlik denetim raporu.
  - [`docs/auth_and_security.md`](file:///D:/GitHub/kisiselsite/docs/auth_and_security.md): Kimlik dogrulama, oturum ve CSRF guvenlik mimarisi.
  - [`docs/database_architecture.md`](file:///D:/GitHub/kisiselsite/docs/database_architecture.md): Cift katmanli veritabani semasi ve tablo yapilari.
  - [`docs/helper_functions.md`](file:///D:/GitHub/kisiselsite/docs/helper_functions.md): Yardimci fonksiyonlar ve tip bildirimleri.
  - [`docs/upload_limit_configuration.md`](file:///D:/GitHub/kisiselsite/docs/upload_limit_configuration.md): Dosya yukleme boyutu yapilandirmasi.
- `/includes/` - Veritabani baglantisi ([`includes/db.php`](file:///D:/GitHub/kisiselsite/includes/db.php)), kimlik dogrulama ([`includes/auth.php`](file:///D:/GitHub/kisiselsite/includes/auth.php)), yapilandirma ([`includes/config.php`](file:///D:/GitHub/kisiselsite/includes/config.php)) ve yardimci fonksiyonlar ([`includes/functions.php`](file:///D:/GitHub/kisiselsite/includes/functions.php)).
- `/uploads/` - Yuklenen gorsel ve dosyalarin bulundugu dizin. `.htaccess` ile betik calistirma engellenmistir.
- `index.php` - Ana portfoy sayfasi.
- `blog.php` - Blog listesi ve detay sayfasi.
- `project.php` - Proje detay sayfasi.
- `cv.php` - Yazdirilabilir TR/EN ozgecmis sayfasi.
- `404.php` - Ozel 404 hata sayfasi.
- `sitemap.php` - Dinamik XML site haritasi.
- `style.css` - Sitenin genel CSS stilleri.
- `app.js` - Animasyonlar, tema yonetimi ve AJAX isleyicileri.

---

## Lisans
Bu proje acik kaynak kodlu olarak sunulmustur. Kod kullanilirken veya uyarlanirken **orijinal yazar (Muhammet Emin Balcioglu)** referans gosterilmelidir.
