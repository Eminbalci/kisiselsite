# Otomatik E-posta Bildirim Sistemi (`includes/mailer.php`, `admin/mail.php`)

## Genel Bakış

İletişim formundan (`api/contact.php`) ve blog yorumlarından (`blog.php`) gelen kayıtları veritabanına güvenli şekilde yazdıktan sonra, sıfır harici bağımlılığa sahip RFC 5321/5322 uyumlu SMTP istemcisi (`PortfolioSmtpClient`) veya PHP `mail()` üzerinden otomatik e-posta olarak ileten sistemdir.

## Bileşenler

- `includes/mailer.php`
  - `sanitize_mail_header(string $value): string` — CR/LF/NULL karakterlerini temizleyerek e-posta başlık enjeksiyonunu (Header Injection) önler.
  - `encode_mime_header(string $value): string` — UTF-8 başlıklarını RFC 2047 Base64 formatına kodlar.
  - `PortfolioSmtpClient::send(...)` — `tcp://` + `STARTTLS` (port 587), `ssl://` (port 465) veya şifresiz bağlantı üzerinden `AUTH LOGIN`, nokta doldurma (dot-stuffing) ve `multipart/alternative` (düz metin + HTML) destekli gönderim.
  - `render_email_template(...)` — Siteyle uyumlu `balcioglutr` sıcak taş/terracotta paletinde responsive HTML e-posta şablonu (`htmlspecialchars` korumalı).
  - `dispatch_site_email(...)` — `settings` tablosundan yapılandırmayı okur, SMTP parolasını `decrypt_secret()` ile çözer ve tüm denemeleri `mail_logs` tablosuna yazar.
  - `send_contact_notification(...)` — Yöneticiye bildirim gönderir, sonucu `messages.email_status`, `messages.email_error`, `messages.email_sent_at` alanlarına işler; `mail_auto_reply = '1'` ise göndericiye otomatik onay yanıtı iletir.
  - `send_comment_notification(...)` — Onay bekleyen blog yorumlarında yöneticiye bildirim gönderir.
- `admin/mail.php`
  - SMTP/PHP `mail()` yapılandırma ekranı, iletişim/yorum/otomatik yanıt tetikleyicileri, anlık test e-postası gönderici ve `mail_logs` tablosu görüntüleme/temizleme.
- `admin/messages.php`
  - Her mesaj kartında teslimat durumu rozeti (`Mail Gönderildi`, `Mail Hatası`, `Mail Bekliyor`, `Mail Kapalı`), hata detayı ve CSRF korumalı **E-postayı Tekrar Gönder** aksiyonu.

## Veritabanı Alanları

- `messages`: `email_status VARCHAR(20) DEFAULT 'pending'`, `email_error TEXT DEFAULT NULL`, `email_sent_at DATETIME DEFAULT NULL`
- `mail_logs`: `id`, `message_id`, `mail_type`, `recipient`, `subject`, `status`, `error_message`, `created_at`
- `settings` anahtarları: `mail_enabled`, `mail_transport`, `smtp_host`, `smtp_port`, `smtp_encryption`, `smtp_username`, `smtp_password` (AES-256-CBC şifreli), `mail_from_address`, `mail_from_name`, `mail_to_address`, `mail_subject_prefix`, `mail_notify_contact`, `mail_notify_comments`, `mail_auto_reply`, `mail_auto_reply_subject`, `mail_auto_reply_body`

## Hata Yönetimi ve Sınır Durumları

- Mesaj gönderimi başarısız e-posta nedeniyle asla bozulmaz; kayıt önce veritabanına yazılır, hata `mail_logs` ve `messages.email_error` içine kaydedilir ve ziyaretçiye HTTP 200 başarı yanıtı döner.
- SMTP parolası formda boş bırakıldığında mevcut kayıtlı şifre korunur; silmek için `clear_smtp_password` kutusu işaretlenmelidir.
- TLS sertifika doğrulaması (`verify_peer`, `verify_peer_name`) varsayılan olarak açıktır.
