# Güvenlik Sertleştirme, WAF ve IP Koruma (`includes/security.php`, `admin/security.php`)

## Katmanlar

1. **HTTP Güvenlik Başlıkları (`send_security_headers()`):**
   - `X-Content-Type-Options: nosniff`
   - `X-Frame-Options: SAMEORIGIN`
   - `Referrer-Policy: strict-origin-when-cross-origin`
   - `X-XSS-Protection: 1; mode=block`
   - `Permissions-Policy: geolocation=(), microphone=(), camera=()`
   - `X-Permitted-Cross-Domain-Policies: none`
   - `Cross-Origin-Opener-Policy: same-origin`
   - `Content-Security-Policy` (`default-src 'self'`, güvenilir CDN ve `ghchart.rshah.org` izinli)
   - `Strict-Transport-Security` (yalnızca HTTPS isteklerinde)
   - `X-Powered-By` başlığı kaldırılır (`header_remove`).
2. **Hafif Uygulama Güvenlik Duvarı (`run_security_guard()`):**
   - `blocked_ips` tablosundan süresi dolmamış IP engellerini kontrol eder (`127.0.0.1` ve `::1` hariç).
   - `REQUEST_URI` ve `QUERY_STRING` üzerinde null byte, path traversal, CMS/hassas dosya taraması (`.env`, `.git`, `wp-admin`, `site.db`), SQLi/XSS sorgu probları ve bilinen tarayıcı User-Agent imzalarını (`sqlmap`, `nikto`, `acunetix`, vb.) denetler.
   - Admin rotalarında teknik içerik (HTML/Markdown/SQL) düzenlenebilmesi için POST gövdesi ve CMS tarama kuralı hariç tutulur.
   - Engellenen olaylar `security_logs` tablosuna kaydedilir ve HTTP 403 döndürülür.
3. **HMAC Form Zamanlama Koruması (`generate_form_time_token()`, `verify_form_time_token()`):**
   - `api/contact.php` ve `blog.php` formlarına HMAC-SHA256 imzalı `form_ts` / `form_sig` gizli alanları eklenir; 2 saniyeden kısa sürede tamamlanan bot gönderimleri reddedilir.
4. **Dizin ve `.htaccess` Sertleştirmesi:**
   - Kök `.htaccess`: `TRACE|TRACK` engeli, zararlı User-Agent engeli, `ServerSignature Off`, `includes|data|docs` doğrudan erişim engeli, `.app_key` ve hassas uzantı koruması (`.well-known` hariç tutulur).
   - `includes/.htaccess` ve `docs/.htaccess` eklendi (Apache 2.2 ve 2.4 uyumlu).
5. **Şifreleme ve Anahtar Yönetimi (`encrypt_secret()`, `decrypt_secret()`):**
   - `data/.app_key` dosyasında otomatik üretilen 256-bit anahtar ile AES-256-CBC şifreleme.
6. **Güvenlik Merkezi (`admin/security.php`):**
   - Sistem sağlık kontrol listesi (`get_security_health_checks()`), manuel IP engelleme/kaldırma (kendi IP ve localhost korumalı), güvenlik olay günlüğü ve son admin giriş denemeleri tablosu.

## Ek Düzeltmeler

- `index.php`, `project.php`, `blog.php` dış bağlantılarında `sanitize_url()` ve `rel="noopener noreferrer"` zorunlu hale getirildi.
- `admin/index.php` tema renkleri `sanitize_hex_color()` ve sosyal bağlantılar `sanitize_url()` ile doğrulanır; favicon metni SVG hariç tutularak güncellendi.
- `admin/index.php` MySQL/SQLite geçiş şemalarına `login_attempts`, `security_logs`, `blocked_ips`, `mail_logs` ve `messages` e-posta durum kolonları eklendi.
