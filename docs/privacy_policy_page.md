# Privacy Policy Architecture and Project-Level Compliance Specification

## Overview

This document specifies the technical architecture, legal disclosures, database schema, and admin controls for the Privacy Policy system supporting both universal and project-specific privacy policies.

---

## 1. Compliance Background

Google Play Console and App Store policies require that every distributed application provides a publicly accessible, valid, non-editable, and active privacy policy URL:

- **Target Universal URL:** `https://muhammeteminbalcioglu.com/privacy.html`
- **Clean Project URLs:** `https://muhammeteminbalcioglu.com/privacy/<slug>`
- **Dynamic Endpoint:** `https://muhammeteminbalcioglu.com/privacy.php?project=<slug>`

---

## 2. Database Schema Extensions

The `portfolio` table has been extended with the following columns to support project-level privacy policy toggling and custom text management:

```sql
ALTER TABLE portfolio ADD COLUMN has_privacy_policy INTEGER DEFAULT 0;
ALTER TABLE portfolio ADD COLUMN privacy_policy TEXT DEFAULT NULL;
ALTER TABLE portfolio ADD COLUMN privacy_policy_en TEXT DEFAULT NULL;
```

### Column Definitions
- `has_privacy_policy` (INTEGER): `1` if privacy policy page is enabled/active for this project; `0` if disabled.
- `privacy_policy` (TEXT): Custom Turkish privacy policy text or markdown for the project. If empty, the compliant default template is applied.
- `privacy_policy_en` (TEXT): Custom English privacy policy text or markdown for the project. If empty, automatically translated from Turkish or falls back to default template.

---

## 3. Administrative Controls (`admin/portfolio.php`)

1. **Project Editor Toggle:**
   - Checkbox: `[x] Bu Proje Icin Gizlilik Politikasi Sayfasi Aktif Olsun (Google Play / Web)`
   - Dynamically reveals/collapses custom Turkish and English policy textareas.
   - Shows live preview link (`/privacy.php?project=<slug>`).
2. **Projects List Table Integration:**
   - Status badge: `Gizlilik: Acik` (green) or `Gizlilik: Kapali` (gray).
   - Direct live link to `/privacy.php?project=<slug>`.
   - 1-click quick toggle button (`action=toggle_privacy`) with CSRF protection to activate or deactivate without full form submission.

---

## 4. Front-End Architecture

### 4.1 Universal & Project-Specific Routing (`privacy.php`)
- **Query Parameter Handling:**
  - `?project=<slug>`: Queries `portfolio` for the matching slug or ID.
  - If `has_privacy_policy == 1`: Renders project-specific policy with project metadata, custom text or compliant standard clauses, and breadcrumbs.
  - If `has_privacy_policy == 0`: Displays notification indicating the page is not activated, with button to view the general policy.
  - If no project is passed: Renders universal policy covering all applications, with project badges and interactive dropdown selector.
- **Interactive Project Selector:**
  - Dropdown toolbar allows switching between "General Policy (All Applications)" and any active application (`Bal Gamepad`, `Bal Tarifler`, etc.).

### 4.2 Clean Apache Rewrites (`.htaccess`)
```apache
# Route project-specific privacy policy URLs (e.g., /privacy/bal-gamepad)
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^privacy/([^/]+)/?$ privacy.php?project=$1 [L,QSA]

RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^gizlilik-politikasi/([^/]+)/?$ privacy.php?project=$1 [L,QSA]

# Route clean general privacy policy URLs
RewriteRule ^privacy/?$ privacy.php [L]
RewriteRule ^gizlilik-politikasi/?$ privacy.php [L]
RewriteRule ^privacy-policy/?$ privacy.php [L]
```

### 4.3 Dynamic Google Play Entrypoint (`privacy.html`)
- Positioned at web root matching Google Play Console URL requirement (`https://muhammeteminbalcioglu.com/privacy.html`).
- Fully dynamic with live SQLite settings integration (`admin_name`, `site_url`, `theme_color`, `canonical_url`, Open Graph tags).
- `.htaccess` rule routes `^privacy\.html$` directly to `privacy.php`, with direct PHP file execution fallback enabled via `<Files "privacy.html">`.

### 4.4 Project Detail Page Integration (`project.php`)
- If a project has `has_privacy_policy == 1`, a direct `Gizlilik Politikasi` button is automatically displayed in the project action toolbar.

---

## 5. SEO and Discoverability

- **`sitemap.php`:** Dynamically queries all projects with `has_privacy_policy = 1` and outputs clean XML URLs (`/privacy/<slug>`) with priority `0.6`.
- **`robots.txt`:** Explicitly allows `/privacy.html` and `/privacy`.

---

## 6. Security Hardening and Verification

1. **SQL Injection Prevention:**
   - Parameterized PDO prepared statements used for all project slug and ID lookups (`SELECT ... WHERE slug = :slug OR id = :id_alt LIMIT 1`).
   - Active project listings strictly use parameterized or static sanitized queries.
2. **Cross-Site Scripting (XSS) Prevention:**
   - Dynamic titles and meta descriptions escaped with `escape($page_title)` and `escape($meta_desc)`.
   - Custom privacy text formatted safely using `nl2br(escape($custom_policy))`.
   - Hex colors validated using `sanitize_hex_color()`.
   - Host header validated via regex `^[a-zA-Z0-9.:-]+$` preventing Host header injection.
3. **CSRF & Access Controls in Admin Module:**
   - Quick toggle action (`toggle_privacy`) requires valid cryptographic CSRF token.
   - Positive integer casting (`intval($_POST['id']) > 0`) prevents malformed input.
   - Database errors scrubbed and logged to server error log without leaking internal paths or database structures.
4. **Server & Directory Protection:**
   - Root `.htaccess` enforces `Options -Indexes` disabling directory listing globally.
   - Modern security headers enabled: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-XSS-Protection: 1; mode=block`, `Permissions-Policy: geolocation=(), microphone=(), camera=()`, and `X-Permitted-Cross-Domain-Policies: none`.
   - Hidden files and sensitive files (`.git`, `.env`, `.db`, `.sqlite`, `.lock`, `.yml`, etc.) strictly blocked with `Require all denied`.
   - Direct execution in `uploads/` blocked with script engines disabled (`php_flag engine off`) and executable file extension blocking.

