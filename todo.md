# Todo List

- [x] Audit remaining admin CRUD files (`admin/blog.php`, `admin/portfolio.php`, `admin/skills.php`, `admin/timeline.php`, `admin/certificates.php`, `admin/references.php`, `admin/comments.php`) and `privacy.php`
- [x] Update database schema in `includes/db.php` (`security_logs`, `blocked_ips`, `mail_logs`, `messages` mail status columns) and keep `admin/index.php` migrations in sync
- [x] Implement security hardening module (`includes/security.php`), enhanced headers/CSP, WAF/IP blocklist, form time-trap HMAC, `includes/.htaccess`, `docs/.htaccess`, and hardened root `.htaccess`
- [x] Implement SMTP & PHP mail notification engine (`includes/mailer.php`) with encrypted credential storage, HTML/plain-text templates, auto-reply, header injection protection, and delivery logging
- [x] Wire automatic email notifications and form time-trap protection into `api/contact.php` and `blog.php`
- [x] Add discovery, AI/LLM, and SEO files (`robots.txt`, `llms.php`, `llms-full.php`, `llms.txt`, `llms-full.txt`, `.well-known/security.txt`, `humans.txt`, `manifest.webmanifest`) and JSON-LD structured data, with automatic `sync_llms_files()` regeneration
- [x] Redesign public frontend UI (`style.css`, `app.js`, `index.php`, `project.php`, `blog.php`, `404.php`, `privacy.php`) using `D:\GitHub\balcioglutr` terracotta & warm stone color palette, compact project images, mobile drawer nav, and SVG icons
- [x] Fix TR->EN translation gaps (`translate_date_range()`, `translate_category_label()`, MyMemory fallback in `auto_translate()`, one-click `sync_missing_translations()`)
- [x] Fix `.ico` / raster favicon upload (`handle_favicon_upload()` magic-byte validation, root `/favicon.ico` mirror, cache-busting `?v=mtime`)
- [x] Build shared admin layout partials (`admin/partials/icons.php`, `header.php`, `sidebar.php`, `alerts.php`, `footer.php`) and `balcioglutr`-themed `admin-style.css`
- [x] Redesign `admin/login.php`, `admin/logout.php`, `admin/index.php` (KPI dashboard, 7-day chart, tabbed settings, SEO/translation tools), and `admin/messages.php` (filters, mail status, retry send, unread toggle)
- [x] Create `admin/mail.php` (SMTP settings, triggers, auto-reply, test email, mail logs) and `admin/security.php` (security logs, login attempts, IP blocklist, health check)
- [x] Refactor all remaining admin CRUD pages (`blog.php`, `portfolio.php`, `skills.php`, `timeline.php`, `certificates.php`, `references.php`, `comments.php`) to use shared partials, auto-sync `llms.txt`, and fix all flagged security gaps
- [x] Fix discovered WAF bugs (`urldecode` for `+` in query strings, `realpath` include guard in `includes/security.php`) and verify PHP syntax (`php -l`) + live HTTP smoke tests
- [x] Update `README.md` and create technical documentation in `docs/` (`email_notification_system.md`, `security_hardening_waf.md`, `llm_and_robots_discovery.md`, `ui_redesign_and_admin_partials.md`)
- [x] Build clean Linux/cPanel-safe deployment archive (`kisiselsite_deploy.zip`) preserving live DB/config/uploads
