# İletişim Formu Kalıcı IP Hız ve Zaman Aşımı Koruması (Contact Form IP Rate Limiting & Cooldown Architecture)

Bu doküman, iletişim formunun ([`api/contact.php`](file:///D:/GitHub/kisiselsite/api/contact.php)) otomatik bot saldırılarına, tekrarlayan flood isteklerine ve spam gönderimlerine karşı korunmasını sağlayan çift katmanlı IP hız sınırlama ve zaman aşımı (cooldown) mimarisini açıklar.

---

## 1. Mimarinin Amacı ve Tehdit Modeli

Geleneksel iletişim formlarında yalnızca PHP oturumlarına (`$_SESSION['last_contact_time']`) veya istemci çerezlerine güvenmek aşağıdaki saldırı vektörlerine karşı yetersiz kalır:
1. **Çerez Temizleme / Bot Saldırıları:** Saldırgan her istekte çerezlerini sıfırlayarak veya cURL / script ile çerez göndermeyerek oturum kısıtlamalarını kolayca aşabilir.
2. **Gizli Pencere / Farklı Tarayıcı Oturumları:** Saldırgan tarayıcısında yeni gizli pencereler açarak farklı oturum ID'leri ile aynı IP üzerinden spam göndermeye devam edebilir.
3. **Başlık Sahteciliği (IP Spoofing):** Gelişigüzel `X-Forwarded-For` veya `Client-IP` başlıkları göndererek IP denetimini yanıltmaya çalışabilir.

Bu zafiyetleri ortadan kaldırmak amacıyla, **kalıcı veritabanı destekli IP kontrolü**, **anti-spoofing IP tespiti** ve **çift katmanlı kısıtlama** mimarisi geliştirilmiştir.

---

## 2. Çift Katmanlı Koruma Mimarisi

```
İstemci (Tarayıcı / Bot)
       │
       ▼
[ Katman 1: Hızlı Oturum (Session) Denetimi ]
       │  ├─ Son mesaj < 60 saniye önce mi?
       │  └─ EVET ──► HTTP 429 (DB sorgusu yapmadan anında yanıt)
       │  └─ HAYIR ─► Devam
       ▼
[ Katman 2: Kalıcı Veritabanı IP Denetimi (messages tablosu) ]
       │  ├─ get_client_ip() ile güvenli IP çıkarımı
       │  ├─ Son 1 saatteki gönderim kayıtlarını çek
       │  ├─ Kontrol A: Ardışık Gönderim Cooldown (60 saniye)
       │  │    └─ İhlal ──► HTTP 429 + Retry-After (kalan saniye)
       │  └─ Kontrol B: Saatlik Tavan Kotası (Maks. 5 mesaj / saat)
       │       └─ İhlal ──► HTTP 429 + Retry-After (kalan dakika)
       ▼
[ Veritabanına Kayıt (ip_address ile birlikte) ]
       ▼
HTTP 200 OK + JSON Başarı Yanıtı
```

---

## 3. Veritabanı Şeması ve İndeksleme

İletişim mesajlarını saklayan `messages` tablosuna `ip_address` sütunu ve birleşik arama indeksi eklenmiştir:

```sql
ALTER TABLE messages ADD COLUMN ip_address VARCHAR(45) DEFAULT NULL;
CREATE INDEX idx_messages_ip_date ON messages(ip_address, date_sent);
```

* **Kolon Boyutu (`VARCHAR(45)`):** Standart IPv4 (örn. `192.168.1.1` - 15 karakter) ve tüm IPv6 gösterimlerini (örn. `2001:0db8:85a3:0000:0000:8a2e:0370:7334` veya IPv4 eşlemeli `::ffff:192.0.2.128` - 45 karakter) kayıpsız tutar.
* **Bileşik İndeks (`idx_messages_ip_date`):** `WHERE ip_address = :ip AND date_sent >= :one_hour_ago` sorgularının tam tablo taraması (full table scan) yapmadan mikrosaniye düzeyinde çalışmasını sağlar.

---

## 4. Çekirdek Fonksiyonlar ([`includes/functions.php`](file:///D:/GitHub/kisiselsite/includes/functions.php))

### 4.1. `get_client_ip(): string`

Sahte HTTP başlıklarıyla IP denetiminin atlatılmasını (header spoofing) engeller ve geçerli bir IP döndürür.

* **İmza:**
  ```php
  function get_client_ip(): string
  ```
* **Dönüş Tipi:** `string` (Doğrulanmış IPv4 veya IPv6 adresi).
* **Güvenlik Mekanizması:**
  `$_SERVER['REMOTE_ADDR']` değeri `FILTER_VALIDATE_IP` ile doğrulanır. Doğrulanamazsa `'127.0.0.1'` güvenli geri çekilme değeri döner. Doğrulanmamış `X-Forwarded-For` başlıklarına doğrudan güvenilmez.

---

### 4.2. `check_contact_rate_limit(PDO $pdo, string $ip, int $cooldown_seconds = 60, int $max_per_hour = 5): array`

Veritabanındaki `messages` tablosunu sorgulayarak belirtilen IP adresinin yeni bir mesaj gönderip gönderemeyeceğini denetler.

* **Parametreler:**
  * `PDO $pdo`: Aktif PDO bağlantısı.
  * `string $ip`: İstemcinin doğrulanmış IP adresi.
  * `int $cooldown_seconds`: Ardışık iki mesaj arasında beklenmesi gereken asgari süre (varsayılan: `60` saniye).
  * `int $max_per_hour`: 1 saatlik kayan pencerede gönderilebilecek azami mesaj sayısı (varsayılan: `5` mesaj).
* **Dönüş Tipi:**
  ```php
  array{
      allowed: bool,      // Gönderime izin veriliyor mu?
      retry_after: int,   // Engellenmişse beklenmesi gereken saniye
      reason: string      // 'cooldown' veya 'hourly_limit' (izin verildiyse '')
  }
  ```
* **İstisna / Hata Yönetimi:**
  Veritabanı bağlantı hatası veya beklenmeyen bir istisna durumunda `try-catch` bloğu devreye girer; hata sunucu loguna yazılır (`error_log`) ve masum ziyaretçilerin form gönderimini engellememek için sistem açık kalarak (`allowed => true`) çalışmayı sürdürür (fail-open).

---

## 5. API Uç Noktası Davranışı ([`api/contact.php`](file:///D:/GitHub/kisiselsite/api/contact.php))

İstek `api/contact.php` uç noktasına ulaştığında:

1. **Katman 1 Hızlı Oturum Denetimi:**
   `$_SESSION['last_contact_time']` son 60 saniye içindeyse veritabanına sorgu göndermeden anında yanıt döner:
   * **HTTP Kodu:** `429 Too Many Requests`
   * **HTTP Başlığı:** `Retry-After: {saniye}`
   * **JSON Yanıtı:**
     ```json
     {
       "success": false,
       "retry_after": 45,
       "message": "Lütfen yeni bir mesaj göndermeden önce 45 saniye bekleyin. / Please wait 45 seconds before sending another message."
     }
     ```

2. **Katman 2 Kalıcı IP Denetimi:**
   Oturum temizlenmiş olsa bile `check_contact_rate_limit($pdo, $ip, 60, 5)` fonksiyonu çalışır:
   * **Cooldown İhlali:**
     * HTTP 429 + `Retry-After: {saniye}`
     * Mesaj: *"Lütfen yeni bir mesaj göndermeden önce {X} saniye bekleyin."*
   * **Saatlik Limit İhlali (5 mesaj/saat):**
     * HTTP 429 + `Retry-After: {saniye}`
     * Mesaj: *"Mesaj gönderme sınırına ulaştınız (1 saatte en fazla 5 mesaj). Lütfen {X} dakika sonra tekrar deneyin."*

3. **Mesaj Kaydı:**
   Gönderim onaylandığında `INSERT INTO messages` sorgusunda `ip_address` kaydedilir ve oturuma `last_contact_time` yazılır.

---

## 6. Ön Yüz Kullanıcı Deneyimi ([`app.js`](file:///D:/GitHub/kisiselsite/app.js))

Kullanıcı formu gönderdiğinde:
* **Başarılı Gönderim:**
  Form sıfırlanır, yeşil başarı mesajı gösterilir ve gönder butonu 60 saniyelik geri sayım ile devre dışı bırakılır (`submitBtn.disabled = true`). Buton üzerinde `Lütfen bekleyin (59s) / Wait (59s)` şeklinde canlı geri sayım çalışır.
* **Hız Sınırına Takılma (HTTP 429):**
  Kırmızı hata uyarısı gösterilir (`#ef4444`). Buton üzerinde sunucunun bildirdiği `retry_after` süresi kadar canlı geri sayım başlatılır. Süre tamamlandığında buton otomatik olarak tekrar aktifleşir.

---

## 7. Yönetim Paneli Entegrasyonu ([`admin/messages.php`](file:///D:/GitHub/kisiselsite/admin/messages.php))

Gelen kutusu ekranında yöneticinin spam gönderenleri tespit edebilmesi amacıyla her mesaj kartının başlığında göndericinin IP adresi gösterilir:
```html
<span style="font-size: 0.8rem; color: var(--text-muted); margin-left: 8px;">
    • IP: <?php echo escape($msg['ip_address']); ?>
</span>
```
