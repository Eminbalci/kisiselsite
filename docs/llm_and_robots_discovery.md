# AI/LLM Keşif, `robots.txt` ve Otomatik `llms.txt` Sistemi

## Dosyalar

- `includes/llms_generator.php`:
  - `build_llms_txt(PDO $pdo, string $site_url): string` — `llms.txt` standardında kısa Markdown dizini üretir (başlık, özet, ana sayfalar, projeler, gizlilik politikaları, blog, iletişim, özel alanlar).
  - `build_llms_full_txt(PDO $pdo, string $site_url): string` — Tüm profil, yetenekler, eğitim/deneyim (otomatik TR->EN tarih çevirisiyle), projeler, sertifikalar ve blog içeriklerini tek Markdown dosyasında birleştirir.
  - `sync_llms_files(PDO $pdo, ?string $site_url = null): bool` — Geçici dosya + atomik `rename()` ile kök dizindeki `llms.txt` ve `llms-full.txt` dosyalarını günceller.
- `llms.php` ve `llms-full.php`:
  - `.htaccess` üzerinden `/llms.txt` ve `/llms-full.txt` isteklerini dinamik `text/plain; charset=UTF-8` yanıtı olarak sunar.
- `robots.txt`:
  - Arama motorları ve AI tarayıcıları (`GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`) için açık izinler (`Allow: /llms.txt`, `/llms-full.txt`, `/proje/`, `/blog/`, `/privacy.html`, `/cv.php`), özel alan engelleri (`Disallow: /admin/`, `/includes/`, `/data/`, `/api/`, `/docs/`), zararlı tarayıcı engelleri (`sqlmap`, `Nikto`, `MJ12bot`) ve mutlak `Sitemap:` bağlantısı içerir.
- `.well-known/security.txt`: RFC 9116 uyumlu güvenlik iletişim dosyası.
- `humans.txt`: Geliştirici ve teknoloji yığını bilgileri.
- `manifest.webmanifest`: PWA uyumlu temel metadata (`balcioglutr` tema renkleri `#0E0E0D` / `#C2572B`).
- `index.php` JSON-LD: `Schema.org/Person` yapısal verisi.

## Otomatik Yenileme Tetikleyicileri

`sync_llms_files($pdo)` aşağıdaki admin modüllerinde içerik kaydı/güncelleme/silme sonrasında otomatik çağrılır:
- `admin/index.php` (genel ayarlar ve manuel **llms.txt Dosyalarını Şimdi Yenile** butonu + eksik çeviri tamamlama sonrası)
- `admin/portfolio.php`
- `admin/blog.php`
- `admin/skills.php`
- `admin/timeline.php`
- `admin/certificates.php`
