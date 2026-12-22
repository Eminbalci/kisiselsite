# Canlı Demo Sistemi (`includes/demo_manager.php`, `demo.php`, `admin/demo_api.php`)

`D:\GitHub\balcioglutr` projesindeki korumalı statik ve satır içi HTML demo barındırma sistemi bu projeye uyarlanmıştır.

## Bileşenler

- `includes/demo_manager.php` (`DemoManager`):
  - **Güvenli Uzantı Listesi:** `html`, `htm`, `css`, `js`, `mjs`, `json`, `webmanifest`, `svg`, `png`, `jpg`, `jpeg`, `webp`, `avif`, `gif`, `ico`, `woff`, `woff2`, `ttf`, `otf`, `txt`, `md`, `csv`, `xml`, `map`, `pdf`, `mp4`, `webm`, `mp3`, `ogg`, `wav`, `wasm`, `glb`, `gltf`, `bin`, `obj`, `mtl`, `glsl`, `vert`, `frag`, `data`, `pck`. PHP ve sunucu betikleri kesinlikle engellenir.
  - **Ayrılmış Slug Koruması:** `admin`, `api`, `data`, `docs`, `includes`, `uploads`, `demos`, `proje`, `blog`, `privacy`, `sitemap.xml`, `robots.txt`, `llms.txt` vb. sistem yolları kullanılamaz.
  - **Limitler:** Proje başına toplam 50 MB boyut sınırı ve ZIP başına maksimum 1000 dosya.
  - **ZIP ve Klasör Yükleme:** `ZipArchive` eklentisi yoksa saf PHP ZIP okuyucu (Stored/Deflate) devreye girer; tek üst klasör otomatik soyulur.
  - **Yol Güvenliği:** `sanitizeRelativePath()`, `realpath()` sınır denetimi, symlink ve gizli dosya engeli.
- `demo.php`:
  - `/demo/<slug>` ve `/demo/<slug>/<asset>` rotalarını (`.htaccess` ile) `sandbox allow-scripts allow-forms allow-downloads allow-modals allow-popups allow-pointer-lock` CSP başlığı ve `X-Robots-Tag: noindex, nofollow` ile sunar.
  - `files` modunda kök `index.html` içine otomatik `<base href="...">` enjekte eder; statik varlıklara `Access-Control-Allow-Origin: *` ekler.
- `admin/demo_api.php`:
  - Oturum (`is_logged_in()`) ve CSRF (`X-CSRF-Token` / `csrf_token`) korumalı JSON dosya yöneticisi uç noktası: `list`, `read`, `mkdir`, `upload`, `save_file`, `delete`.
- `demos/.htaccess`:
  - `demos/` dizininde doğrudan betik çalıştırma ve HTTP erişimi engellenir.
- `admin/portfolio.php`:
  - Proje ekleme/düzenleme formunda **Canlı Demo Sayfası** sekmesi (`Kapalı` / `Dosya / Klasör / ZIP` / `HTML Kodu`), sürükle-bırak dosya yöneticisi ve satır içi kod düzenleyici içerir.
- `index.php`, `project.php`, `includes/llms_generator.php`:
  - Aktif demosu bulunan projelerde kart üzerinde **Demo**, proje detayında **Canlı Önizleme** butonu ve `llms.txt` / `llms-full.txt` çıktılarında **Live Demo** bağlantısı yer alır.

## Veritabanı Alanları (`portfolio`)

- `demo_slug VARCHAR(191) DEFAULT NULL`
- `demo_type VARCHAR(20) DEFAULT 'none'` (`none` | `html` | `files`)
- `demo_html TEXT DEFAULT NULL`
