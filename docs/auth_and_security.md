# Yetkilendirme ve Guvenlik Dokumantasyonu (Authentication & Security)

Bu dokuman, kisisel portfoy web sitesinin yonetim paneli ve genel guvenligini saglayan mekanizmalari, fonksiyon detaylarini, parametreleri, donus degerlerini ve sinir durumlarini (edge cases) icerir.

---

## Oturum Guvenligi ve Yetkilendirme (includes/auth.php)

### 1. Oturum Baslatma ve Cerez Yapilandirmasi (`init_session()`)
PHP oturumu baslatilmadan once cerez parametreleri guvenli hale getirilir:
* **session.use_strict_mode = 1**: Sunucu tarafindan baslatilmamis oturum kimliklerini reddeder ve oturum sabitleme (Session Fixation) saldirilarini engeller.
* **session.cookie_httponly = 1**: Cerezlerin Javascript (XSS) ile okunmasini engeller.
* **session.use_only_cookies = 1**: Oturum kimliklerinin (Session ID) yalnizca cerezler uzerinden iletilmesini zorunlu kilar.
* **secure**: HTTPS baglantisi varsa true olarak ayarlanir; cerezler sadece TLS sifreli kanallardan gonderilir.
* **samesite = 'Strict'**: Tarayicilar arasi isteklerde cerez gonderimini engelleyerek CSRF saldirilarini durdurur.

---

### 2. Oturum Guvenligi Fonksiyonlari

#### `is_logged_in(): bool`
Kullanicinin gecerli bir yonetici oturumuna sahip olup olmadigini dogrular.

* Parametreler: Yok.
* Donus Degeri (`bool`):
  * `true`: Kullanici aktif ve dogrulanmis bir admin oturumuna sahip.
  * `false`: Oturum acilmamis veya gecersiz.
* Sinir Durumlari (Edge Cases):
  * `$_SESSION['admin_logged_in']` degeri boolean `true` olmadigi tum durumlarda `false` doner.

#### `require_login(): void`
Yonetim panelindeki dosyalara yetkisiz erisimi engeller. Kullanici oturum acmamis ise login.php sayfasina yonlendirir.

* Parametreler: Yok.
* Donus Degeri (`void`): Deger dondurmez, HTTP 302 yonlendirmesi yaparak script calismasini sonlandirir (`exit`).
* Sinir Durumlari (Edge Cases):
  * `login.php` icerisinde cagrilmamalidir, aksi halde sonsuz dongu olusur.

---

### 3. Session Hijacking (Oturum Calma) Korumasi
Oturum acildiginda, istemcinin IP alt agi (IPv4 /16 veya IPv6 on eki) ve User Agent bilgisi SHA-256 ozeti ile birlestirilerek oturum parmak izi olusturulur:
* Her istekte bu ozet yeniden hesaplanir ve `hash_equals()` fonksiyonu kullanilarak zaman guvenli sekilde karsilastirilir.
* Mobil baglantilarda IP adresinin son hanelerinin degismesi durumunda oturumun haksiz yere dusmesini onlemek icin IP adresi subnet duzeyinde maskelenir.
* Eslesmeme Durumunda: Oturum derhal yok edilir (`session_destroy`), cerezler temizlenir ve kullanici `login.php?error=session_invalid` adresine yonlendirilir.

---

### 4. Oturum Zaman Asimi (Session Expiration)
Kullanicinin son aktivite zamani `$_SESSION['last_activity']` degiskeninde saklanir.
* Limit: 30 Dakika (1800 saniye) boyunca hicbir istek gelmezse oturum sonlandirilir.
* Kullanici `login.php?error=session_timeout` adresine yonlendirilir.

---

### 5. Kalici IP Tabanli Brute Force / Hiz Sinirlamasi

#### `check_login_rate_limit(PDO $pdo, string $ip, int $max_attempts = 5, int $lockout_seconds = 900): array`
Kullanicinin IP adresinden yapilan basarisiz giris denemelerini veritabani tablosu (`login_attempts`) uzerinden denetler. Oturum cerezini silerek yapilan atlatmalari (bypass) onler.

* Parametreler:
  * `$pdo` (`PDO`): Veritabani baglanti nesnesi.
  * `$ip` (`string`): Istemci IP adresi.
  * `$max_attempts` (`int`): Izin verilen maksimum basarisiz deneme sayisi (varsayilan: 5).
  * `$lockout_seconds` (`int`): Askıya alma suresi (varsayilan: 900 saniye / 15 dakika).
* Donus Degeri (`array`):
  * `allowed` (`bool`): Istek izinli ise `true`, engellendi ise `false`.
  * `retry_after` (`int`): Engellemenin kalkmasina kalan saniye.
  * `remaining` (`int`): Kalan deneme hakki.

#### `record_login_attempt(PDO $pdo, string $ip, bool $success, string $username = ''): void`
Yapilan basarili ya da basarisiz giris denemesini veritabanina kaydeder. Giris basarili oldugunda o IP adresine ait onceki basarisiz deneme kayitlarini temizler.

* Parametreler:
  * `$pdo` (`PDO`): Veritabani baglanti nesnesi.
  * `$ip` (`string`): Istemci IP adresi.
  * `$success` (`bool`): Giris basarili mi?
  * `$username` (`string`): Denenen kullanici adi.

---

## CSRF Korumasi (Cross-Site Request Forgery)

#### `generate_csrf_token(): string`
Kriptografik olarak guvenli rastgele baytlar (`random_bytes(32)`) ureterek oturuma ozel 64 karakterli hexadecimal CSRF dogrulama anahtari olusturur.

* Parametreler: Yok.
* Donus Degeri (`string`): 64 karakterli CSRF belirteci.

#### `verify_csrf_token(mixed $token): bool`
Form veya API istekleri ile gonderilen CSRF belirtecini oturumdaki anahtarla zaman guvenli sekilde dogrular.

* Parametreler:
  * `$token` (`mixed`): Dogrulanacak belirtec.
* Donus Degeri (`bool`):
  * `true`: Belirtec gecerli ve eslesiyor.
  * `false`: Belirtec hatali, bos veya gecersiz tipte.
* Guvenlik Onlemi: PHP 8 tip hatasi olusmamasi icin `is_string()` kontrolu yapilir ve `hash_equals()` ile timing attack korumasi saglanir.

---

## Guvenli Cikis Korumasi (Logout CSRF)
`admin/logout.php` adresi artik korumasiz GET istekleriyle oturum sonlandirmaz. Gecerli bir CSRF belirteci (`$_POST['csrf_token']` veya `$_GET['csrf']`) gerektirir. Boylece harici sitelere gomulen gorsel veya baglantilarla yoneticinin oturumunun zorla kapatilmasi engellenir.
