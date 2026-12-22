# PHP & SQLite Personal Portfolio

Modern, guvenligi sertlestirilmis, coklu dil (TR/EN), aydinlik/karanlik tema destekli ve `balcioglutr` renk paletini (`#F8F7F4` / `#FFFFFF` / `#C2572B` ve `#0E0E0D` / `#171715` / `#E07A4F`) kullanan kisisel portfoy web sitesi.

---

## One Cikan Ozellikler

- **Yenilenmis Editoryal Arayuz (`style.css`):** `Instrument Serif`, `Plus Jakarta Sans` ve `JetBrains Mono` tipografisi, mobil acilir menu, kompakt proje gorsel cerceveleri (`150px` kart, `290px` detay slider), emojisiz SVG ikonlar ve tam `balcioglutr` karanlik/aydinlik tema uyumu.
- **Yenilenmis Yonetim Paneli (`admin/`):** Ortak parcali sablon mimarisi (`admin/partials/`), karanlik/aydinlik tema anahtari, 4 KPI karti, 7 gunluk ziyaretci grafigi, sekmeli genel ayarlar, canli okunmamis mesaj/yorum sayaclari ve mobil yan menu cekmecesi.
- **Otomatik E-posta Bildirim Sistemi (`includes/mailer.php`, `admin/mail.php`):** Gelen iletisim mesajlari ve onay bekleyen blog yorumlari icin bagimliliksiz SMTP (STARTTLS/SSL) ve PHP `mail()` destegi, AES-256-CBC sifreli SMTP parola saklama, otomatik ziyaretci yaniti, HTML/duz metin e-posta sablonu, gonderim gunlugu (`mail_logs`) ve `admin/messages.php` uzerinden tek tikla yeniden gonderim.
- **AI/LLM & SEO Kesif Dosyalari:**
  - `llms.php` & `llms-full.php` (`/llms.txt` ve `/llms-full.txt` otomatik uretimi ve atomik dosya senkronizasyonu `includes/llms_generator.php`)
  - `robots.txt` (arama motorlari ve AI tarayicilari icin acik kurallar)
  - `.well-known/security.txt` (RFC 9116), `humans.txt`, `manifest.webmanifest`
  - `index.php` uzerinde Schema.org `Person` JSON-LD yapilandirilmis verisi
  - Dinamik `sitemap.php` (`/sitemap.xml`)
- **Coklu Dil & Otomatik Ceviri (TR/EN):**
  - Akademik tarih ve donem ceviri yardimcisi (`translate_date_range()`), kategori etiketi cevirisi (`translate_category_label()`).
  - Google Translate + MyMemory yedekli `auto_translate()` ve admin panelinde tek tikla eksik cevirileri doldurma (`sync_missing_translations()`).
- **Guvenli Favicon / Ikon Yukleme:** Magic-byte dogrulamali `.ico`, `.png`, `.jpg`, `.webp` yuklemesi, kok `/favicon.ico` aynalamasi ve tarayici onbellek kirma (`?v=mtime`). SVG yuklemeleri Stored XSS riskine karsi engellenir.
- **Canli Demo Sistemi (`includes/demo_manager.php`, `demo.php`, `admin/demo_api.php`):** `balcioglutr` projesinden uyarlanan sandbox'li statik dosya/klasor/.ZIP ve satir ici HTML demo barindirma sistemi (`/demo/<slug>`), canli AJAX dosya yoneticisi ve satir ici kod duzenleyici.
- **Yazdirilabilir CV (`cv.php`) ve Google Play Uyumlu Gizlilik Politikasi (`privacy.php`, `privacy.html`).**

---

## Guvenlik Mimarisi

1. **Uygulama Guvenlik Duvari & IP Engelleme (`includes/security.php`, `admin/security.php`):**
   - `blocked_ips` tablosu ile sureli/kalici IP engelleme (localhost ve kendi IP korumali).
   - `REQUEST_URI` / `QUERY_STRING` uzerinde null byte, path traversal, CMS tarama (`.env`, `.git`, `wp-admin`, `site.db`), SQLi/XSS problari ve kotu amacli tarayici User-Agent engellemesi.
   - Tum olaylar `security_logs` tablosuna kaydedilir; sistem saglik kontrolleri `admin/security.php` ekranindan izlenir.
2. **HTTP Guvenlik Basliklari:** `Content-Security-Policy`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, HTTPS uzerinde `Strict-Transport-Security`, `X-Powered-By` gizleme.
3. **Kimlik Dogrulama ve Oturum (`includes/auth.php`):** Kalici IP brute-force siniri (`login_attempts`), `use_strict_mode`, `HttpOnly`, `SameSite=Strict`, subnet+UA parmak izi dogrulamasi, 30 dk zaman asimi, `session_regenerate_id(true)`.
4. **CSRF ve Bot Korumasi:** Kriptografik `hash_equals` CSRF dogrulamasi (cikis ve tum admin islemleri dahil), honeypot alani, HMAC imzali form zamanlama tuzagi (`form_ts` / `form_sig`) ve `api/contact.php` uzerinde 60s cooldown + saatlik 5 mesaj IP hiz siniri.
5. **Dosya ve Veritabani Guvenligi:** PDO parametreli sorgular, `safe_delete_upload()` path traversal korumasi, `includes/.htaccess`, `data/.htaccess`, `docs/.htaccess`, `uploads/.htaccess` (betik calistirma kapali) ve Apache 2.2/2.4 uyumlu kok `.htaccess`.

---

## Dizin Yapisi

- `/admin/` — Yonetim paneli (`index.php`, `portfolio.php`, `skills.php`, `blog.php`, `comments.php`, `timeline.php`, `certificates.php`, `references.php`, `messages.php`, `mail.php`, `security.php`, `login.php`, `logout.php`) ve `/admin/partials/` ortak sablonlari.
- `/api/contact.php` — Iletisim formu JSON uc noktasi (CSRF, honeypot, HMAC timing, rate limit, otomatik mail).
- `/includes/` — `db.php`, `auth.php`, `security.php`, `mailer.php`, `llms_generator.php`, `functions.php`, `admin_lang.php`, `config.php`.
- `/data/` — SQLite veritabani (`site.db`) ve sifreleme anahtari (HTTP erisimine kapali).
- `/uploads/` — Medya ve proje ekleri (betik calistirma kapali).
- `/docs/` — Teknik dokumantasyon:
  - [`docs/demo_system.md`](file:///D:/GitHub/kisiselsite/docs/demo_system.md)
  - [`docs/email_notification_system.md`](file:///D:/GitHub/kisiselsite/docs/email_notification_system.md)
  - [`docs/security_hardening_waf.md`](file:///D:/GitHub/kisiselsite/docs/security_hardening_waf.md)
  - [`docs/llm_and_robots_discovery.md`](file:///D:/GitHub/kisiselsite/docs/llm_and_robots_discovery.md)
  - [`docs/ui_redesign_and_admin_partials.md`](file:///D:/GitHub/kisiselsite/docs/ui_redesign_and_admin_partials.md)
  - [`docs/contact_rate_limiting.md`](file:///D:/GitHub/kisiselsite/docs/contact_rate_limiting.md)
  - [`docs/security_and_error_audit_2026.md`](file:///D:/GitHub/kisiselsite/docs/security_and_error_audit_2026.md)
  - [`docs/privacy_policy_page.md`](file:///D:/GitHub/kisiselsite/docs/privacy_policy_page.md)
  - [`docs/auth_and_security.md`](file:///D:/GitHub/kisiselsite/docs/auth_and_security.md)
  - [`docs/database_architecture.md`](file:///D:/GitHub/kisiselsite/docs/database_architecture.md)
  - [`docs/helper_functions.md`](file:///D:/GitHub/kisiselsite/docs/helper_functions.md)
  - [`docs/upload_limit_configuration.md`](file:///D:/GitHub/kisiselsite/docs/upload_limit_configuration.md)
- `llms.php`, `llms-full.php`, `llms.txt`, `llms-full.txt`, `robots.txt`, `.well-known/security.txt`, `humans.txt`, `manifest.webmanifest`, `sitemap.php`.

---

## Kurulum ve Canliya Alma

1. PHP 8.0+ (`pdo_sqlite`, `sqlite3`, `curl`, `openssl`, `fileinfo`).
2. Yerel test: `php -S localhost:8000`
3. Canli sunucuya (cPanel / Apache) yuklemek icin olusturulan `kisiselsite_deploy.zip` arsivini `public_html` dizinine acin.
4. `data` ve `uploads` klasorlerine `755`, `data/site.db` dosyasina `664` izni verin.
5. Admin panelinden **E-posta (SMTP)** ayarlarini yapilandirip **Test Gonder** ile dogrulayin ve varsayilan yonetici parolasini degistirin.

---

## Lisans
Bu proje **Muhammet Emin Balcioglu** tarafindan gelistirilmistir.
