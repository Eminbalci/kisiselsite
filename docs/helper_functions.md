# Yardimci Fonksiyonlar Dokumantasyonu (Helper Functions)

Bu dokuman, [`includes/functions.php`](file:///D:/GitHub/kisiselsite/includes/functions.php) dosyasinda tanimlanan ve sistem genelinde kullanilan yardimci (helper) fonksiyonlarin tip bildirimlerini (`declare(strict_types=1);`), parametrelerini, donus tiplerini, guvenlik mekanizmalarini ve istisnalarini belgeler.

---

## Coklu Dil ve Metin Fonksiyonlari

### `get_lang(): string`
Kullanicinin secili dil kodunu dondurur ve oturumda saklar.

* **Parametreler:** Yok.
* **Donus Tipi:** `string` (`'tr'` veya `'en'`).
* **Calisma Mantigi:** `$_GET['lang']` degeri `'tr'` veya `'en'` ise `$_SESSION['lang']` guncellenir. Belirtilmemisse oturumdaki deger veya varsayilan olarak `'tr'` doner.

---

### `__(string $tr_text, string $en_text): string`
Aktif dile bagli olarak dinamik dildeki metni secer.

* **Parametreler:**
  * `$tr_text` (`string`): Turkce metin icerigi.
  * `$en_text` (`string`): Ingilizce metin icerigi.
* **Donus Tipi:** `string` (Aktif dil `'en'` ve `$en_text` bos degilse `$en_text`, aksi halde `$tr_text`).

---

### `get_setting_lang(array $settings, string $key): string`
Dinamik ayarlar dizisi (`$settings`) icinden aktif dile uygun olan degeri ceker.

* **Parametreler:**
  * `$settings` (`array<string, mixed>`): Ayarlar dizisi.
  * `$key` (`string`): Ayar anahtari (orn: `'about_text'`).
* **Donus Tipi:** `string` (Ingilizce aktif ve `$settings[$key . '_en']` dolu ise o deger, aksi halde `$settings[$key]` degeri).

---

### `auto_translate(string $text, string $source = 'tr', string $target = 'en'): string`
Google Translate ucretsiz web uc noktasini kullanarak metni otomatik cevirir.

* **Parametreler:**
  * `$text` (`string`): Cevrilecek ham metin.
  * `$source` (`string`): Kaynak dil kodu (Varsayilan: `'tr'`).
  * `$target` (`string`): Hedef dil kodu (Varsayilan: `'en'`).
* **Donus Tipi:** `string` (Cevrilmis metin. Hata veya bosluk durumunda `''`).
* **Guvenlik ve TLS:** cURL uzerinde `CURLOPT_SSL_VERIFYPEER = true` ve `CURLOPT_SSL_VERIFYHOST = 2` zorunlu tutulur; akis baglami (stream context) uzerinde de eş sertifika dogrulamasi aciktir.
* **Edge Cases:** API ag kesintisi veya erisim engeli yasadiginda bos string dondurur; istisna firlatmaz.

---

## Guvenlik ve Sanitizasyon Fonksiyonlari

### `escape(?string $text): string`
HTML cikti kodlamasi yaparak XSS (Cross-Site Scripting) saldirilarini onler.

* **Parametreler:**
  * `$text` (`?string`): Ekrana basilacak ham metin. `null` kabul edilir.
* **Donus Tipi:** `string` (`htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
* **Edge Cases:** `$text` null ise dogrudan `''` dondurur.

---

### `sanitize_url(?string $url): string`
Dis baglanti URL adreslerini dogrular; `javascript:`, `data:`, `vbscript:` protokol tabanli XSS saldirilarini engeller.

* **Parametreler:**
  * `$url` (`?string`): Dogrulanacak URL adresi.
* **Donus Tipi:** `string` (Sadece gecerli bir `http` veya `https` protokolu tasiyan URL ise metni dondurur; aksi halde `''`).
* **Edge Cases:** Bos veya gecersiz URI semalarinda guvenlik amaciyla bos metin doner.

---

### `sanitize_hex_color(?string $color, string $default = '#2563eb'): string`
Kullanici tarafindan yonetim panelinden belirlenen CSS renk kodunu dogrulayarak CSS enjeksiyonu ve XSS saldirilarini engeller.

* **Parametreler:**
  * `$color` (`?string`): Dogrulanacak hex renk degeri (orn: `#2563eb` veya `#fff`).
  * `$default` (`string`): Gecersizlik durumunda donulecek guvenli renk (Varsayilan: `'#2563eb'`).
* **Donus Tipi:** `string` (`^#[0-9a-fA-F]{3,6}$` regex kontrolunden gecen hex degeri veya `$default`).

---

### `sanitize_filename(string $filename): string`
Yuklenen dosya adlarindaki Turkce karakterleri normalize eder, tehlikeli karakterleri temizler ve dizin atlama (directory traversal) saldirilarini onler.

* **Parametreler:**
  * `$filename` (`string`): Orijinal dosya adi.
* **Donus Tipi:** `string` (Alfanumerik, tire ve alt cizgiden olusan guvenli dosya adi).
* **Edge Cases:** Dosya adi gecersiz karakterlerden dolayi tamamen bosalirsa `file_[rastgele_hex].[uzanti]` uretir.

---

### `get_unique_filename(string $target_dir, string $filename): string`
Hedef yukleme dizininde ayni isimde dosya varsa sonuna otomatik sayac ekleyerek benzersiz bir dosya yolu olusturur.

* **Parametreler:**
  * `$target_dir` (`string`): Hedef klasor yolu.
  * `$filename` (`string`): Dosya adi.
* **Donus Tipi:** `string` (Cakismayan dosya adi, orn: `proje-1.jpg`).

---

### `safe_delete_upload(?string $filename, string $base_dir = '../uploads/'): bool`
Yuklenmis dosyalari sunucudan silerken dizin atlama (path traversal) saldirilarini engeller.

* **Parametreler:**
  * `$filename` (`?string`): Silinmek istenen dosya adi (veritabanindan gelen deger).
  * `$base_dir` (`string`): Kok yukleme dizini (Varsayilan: `'../uploads/'`).
* **Donus Tipi:** `bool` (Dosya basariyla dogrulanip silindiyse `true`, aksi halde `false`).
* **Guvenlik Mekanizmasi:** `basename()` ile girdi yalitim yapildiktan sonra `realpath()` ile mutlak hedef dizin cozulur ve `strpos()` ile hedefin kok `$base_dir` icinde kaldigi matematiksel olarak dogrulanir. Kok dizin disina cikma girisimleri aninda `false` doner.

---

## Dosya ve Medya Yukleme Yonetimi

### `handle_image_upload(array $file, string $target_dir = '../uploads/'): string`
Resim yuklemelerini guvenli sekilde MIME tipi dogrulamasi yaparak gerceklestirir.

* **Parametreler:**
  * `$file` (`array<string, mixed>`): `$_FILES['input_name']` dizisi.
  * `$target_dir` (`string`): Hedef dizin.
* **Donus Tipi:** `string` (Kaydedilen dosya adi).
* **Istisnalar (Exceptions):** `finfo` yuklu degilse, yukleme hatasi olustuysa veya MIME tipi `image/jpeg`, `image/png`, `image/gif`, `image/webp` disindaysa `Exception` firlatir.

---

### `handle_file_upload(array $file, string $target_dir = '../uploads/'): string`
Proje ek dosyalari (dokuman, arsiv vb.) yuklemelerini siki izin listesi (strict allowlist) ile yonetir.

* **Parametreler:**
  * `$file` (`array<string, mixed>`): `$_FILES['input_name']` dizisi.
  * `$target_dir` (`string`): Hedef dizin.
* **Donus Tipi:** `string` (Kaydedilen dosya adi).
* **Izin Verilen Uzantilar (Allowlist):** `pdf`, `zip`, `rar`, `7z`, `tar`, `gz`, `doc`, `docx`, `xls`, `xlsx`, `ppt`, `pptx`, `txt`, `csv`, `apk`, `exe`, `dmg`, `deb`, `rpm`, `jpg`, `jpeg`, `png`, `webp`, `mp4`, `mp3`.
* **Yasakli Uzantilar (Denylist):** `php*`, `phtml`, `phar`, `shtml`, `cgi`, `pl`, `py`, `sh`, `bash`, `cmd`, `bat`, `js`, `html`, `htm`, `svg`, `svgz`, `htaccess`, `ini`, `env` vb.
* **Istisnalar (Exceptions):** Izin listesi disindaki tum dosyalarda veya calistirilabilir script yukleme denemelerinde `Exception` firlatir.

---

### `handle_favicon_upload(array $file, string $target_dir = '../uploads/'): string`
Site favicon guncellemelerini yonetir; eski faviconlari temizler.

* **Parametreler:**
  * `$file` (`array<string, mixed>`): `$_FILES['favicon']` dizisi.
  * `$target_dir` (`string`): Hedef dizin.
* **Donus Tipi:** `string` (`'favicon.ico'`, `'favicon.png'` vb.).
* **Guvenlik:** SVG dosyalari icerdikleri JavaScript ve XML enjeksiyon riskleri (Stored XSS) sebebiyle engellenmistir; yalnizca raster formatlara (`ico`, `png`, `jpg`, `webp`) izin verilir.

---

## Veritabani ve Sistem Yardimcilari

### `get_settings(PDO $pdo): array`
Sistem genel ayarlarini veritabanindan tek sorguda okuyup iliskisel diziye yukler.

* **Parametreler:**
  * `$pdo` (`PDO`): Aktif veritabani baglantisi.
* **Donus Tipi:** `array<string, string>` (Ayar anahtari => degeri ciftleri).

---

### `log_page_view(PDO $pdo): void`
Gunluk toplam ve tekil sayfa goruntulenme istatistiklerini parameterized sorgularla kaydeder.

* **Parametreler:**
  * `$pdo` (`PDO`): Aktif veritabani baglantisi.
* **Donus Tipi:** `void`.

---

### `slugify(string $text): string`
Metinleri URL dostu benzersiz slug haline donusturur.

* **Parametreler:**
  * `$text` (`string`): Girdi metni.
* **Donus Tipi:** `string` (Kucuk harfli, Turkce karakterlerden arindirilmis slug metni).

---

### `hex2rgba(string $hex, float $opacity): string`
Hex renk kodunu CSS uyumlu `rgba(...)` formatina donusturur.

* **Parametreler:**
  * `$hex` (`string`): Hex renk kodu.
  * `$opacity` (`float`): Opaklik katsayisi (`0.0` - `1.0`).
* **Donus Tipi:** `string` (`rgba(r, g, b, a)`).

---

### `mb_strimwidth(string $str, int $start, int $width, string $trimmarker = '', ?string $encoding = 'UTF-8'): string`
Sunucuda `mbstring` eklentisi bulunmadigi durumlarda sistemin calismasini surduren polyfill fonksiyonudur. Metni cok baytli karakter guvenligi ile belirtilen genislige kirpar.
