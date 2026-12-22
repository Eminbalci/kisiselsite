# Arayüz Yenileme, Admin Parçalı Şablon Mimarisi ve Çeviri Düzeltmeleri

## Tema ve Renk Paleti (`D:\GitHub\balcioglutr` uyumu)

- **Aydınlık Mod:** Canvas `#F8F7F4`, Surface `#FFFFFF`, Subtle `#EFECE6`, Primary `#C2572B`, Hover `#A34520`, Metin `#141413` / `#57534E` / `#78716C`.
- **Karanlık Mod:** Canvas `#0E0E0D`, Surface `#171715`, Subtle `#20201D`, Primary `#E07A4F`, Hover `#EE8C62`, Metin `#F2EFE9` / `#B5AFA7` / `#8A847D`.
- **Tipografi:** `Instrument Serif` (editoryal başlıklar), `Plus Jakarta Sans` (arayüz ve gövde metni), `JetBrains Mono` (etiketler, tarihler, `tabular-nums` sayaçlar).
- `privacy.php` içindeki dinamik renkleri ezen sabit CSS değişkenleri temizlendi ve `<head>` içine tema yükleyici eklendi.

## Medya Ölçeklendirme (Kompakt Görsel Oranları)

- Ana sayfa proje kartları: `height: 150px` çerçeve içinde `object-fit: contain` (ekran görüntüleri kırpılmaz ve aşırı büyümez).
- Proje detay slider: `max-width: 600px`, slayt yüksekliği `290px` (`220px` mobil).
- Blog kart kapağı: `145px`; detay kapağı: `max-height: 320px`.
- Admin proje küçük resimleri: `84px x 60px`.

## Admin Parçalı Şablonlar (`admin/partials/`)

- `admin/partials/icons.php` — Emojisiz satır içi SVG ikon kütüphanesi (`admin_icon()`).
- `admin/partials/header.php` — HTML başlık, tema anahtarı, mobil menü tetikleyicisi, canlı okunmamış mesaj/yorum sayaçları.
- `admin/partials/sidebar.php` — Sabit/açılır yan menü (`E-posta (SMTP)` ve `Güvenlik` bağlantıları dahil).
- `admin/partials/alerts.php` — Standart başarı, hata ve veritabanı uyarı kutuları.
- `admin/partials/footer.php` — Kapanış etiketleri, mobil çekmece ve karanlık/aydınlık admin tema JS'i.

## Çeviri Sistemi İyileştirmeleri (`includes/functions.php`)

- `translate_date_range(string $date_str, string $lang): string` — Akademik ve tarih ifadelerini (`Eğitim Yılı`, `Güz Dönemi`, `Bahar Dönemi`, `Yaz Dönemi`, `Devam Ediyor`, `Yatay Geçiş`, 12 Türkçe ay) API çağrısına ihtiyaç duymadan İngilizceye çevirir.
- `translate_category_label(string $category, string $lang): string` — Kategori etiketlerini (`Mobil`, `Veri Tabanı`, `Dil`, `3d Modelleme`, vb.) İngilizceye çevirir.
- `auto_translate()` — Google Translate başarısız olduğunda `error_log()` ile log tutar ve MyMemory API yedeğine düşer.
- `sync_missing_translations(PDO $pdo): array` — Admin **Çeviri & SEO** sekmesinden tek tıkla boş kalmış tüm `*_en` sütunlarını tamamlar.
