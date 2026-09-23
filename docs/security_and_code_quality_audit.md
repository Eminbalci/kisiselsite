# Security and Code Quality Audit Report

Audit Date: 2026-09-23
Audited Target: Public-facing endpoints and supporting architecture
Audited Files:
- index.php
- blog.php
- project.php
- cv.php
- 404.php
- sitemap.php
- api/contact.php
- Supporting files: includes/functions.php, includes/db.php, includes/auth.php, app.js, .htaccess

---

## 1. Executive Summary

A comprehensive defensive security and code quality review was conducted on all public-facing pages and API endpoints of the application. 

Key Findings:
1. Critical CSRF vulnerabilities exist in both the public API contact endpoint (api/contact.php) and the blog comment submission handler (blog.php).
2. Stored Cross-Site Scripting (XSS) risks are present due to un-sanitized Markdown rendering via Marked.js without DOMPurify in blog.php and project.php, unvalidated URL schemes in target="_blank" anchor tags, and DOM XSS in app.js via innerHTML assignment.
3. Host Header Injection affects all public pages (index.php, blog.php, project.php, 404.php, sitemap.php), resulting in potential Open Redirects, SEO poisoning, and cache manipulation.
4. Denial of Service (DoS) and Spam Flooding risks exist due to the total absence of rate limiting and honeypot/CAPTCHA controls on contact submissions and blog comments, as well as unthrottled SQLite write queries on every page hit.
5. Insecure Error Handling leaks raw database exception messages directly to end users in blog.php and includes/db.php.
6. SQL Injection vulnerability exists in includes/functions.php within log_page_view() where string concatenation is used in PDO exec statements.
7. Architectural performance defects in includes/db.php trigger 12 DDL CREATE TABLE queries, PRAGMA checks, and table scans on every single HTTP request.

---

## 2. Detailed Vulnerability and Quality Findings

### Finding SEC-01: CSRF Vulnerability on Blog Comment Submission
- File: blog.php
- Lines: 49-72, 475-492
- Category: Security - Cross-Site Request Forgery (CSRF)
- Severity: High
- Issue Explanation:
  The blog comment submission form processes POST requests without checking for a Cross-Site Request Forgery (CSRF) token. An external third-party malicious website can submit unauthorized comments on behalf of any authenticated visitor or automated victim. Additionally, auth.php defines generate_csrf_token() and verify_csrf_token(), but auth.php is only included in the admin directory, leaving public-facing forms completely unprotected.
- Proposed Fix:
  1. Move generate_csrf_token() and verify_csrf_token() into includes/functions.php (or include auth.php).
  2. Embed a hidden CSRF token input field inside the comment form:
     <input type="hidden" name="csrf_token" value="<?php echo escape(generate_csrf_token()); ?>">
  3. Validate the token in blog.php upon receiving POST:
     if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
         $comment_error = __('Guvenlik dogrulamasi basarisiz (CSRF).', 'Security verification failed (CSRF).');
     }

---

### Finding SEC-02: CSRF Vulnerability on Public Contact API
- File: api/contact.php
- Lines: 7-28
- Category: Security - Cross-Site Request Forgery (CSRF)
- Severity: High
- Issue Explanation:
  The api/contact.php endpoint processes application/x-www-form-urlencoded or multipart/form-data POST requests directly without verifying origin, headers, or a session-bound CSRF token. Any external site can trigger POST requests to api/contact.php via browser form submissions or cross-origin requests.
- Proposed Fix:
  Require a valid CSRF token in the request headers (e.g., X-CSRF-Token) or POST body, matching the session token. Alternatively, enforce strict Origin/Referer verification and validate session tokens:
  if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
      http_response_code(403);
      echo json_encode(['success' => false, 'message' => 'CSRF verification failed']);
      exit;
  }

---

### Finding SEC-03: Stored XSS via Marked.js Markdown Parsing
- Files:
  - blog.php (Lines 416-418, 508-522)
  - project.php (Lines 416-421, 461-465)
- Category: Security - Cross-Site Scripting (XSS)
- Severity: High
- Issue Explanation:
  Both project.php and blog.php inject Markdown content into Marked.js:
  renderedDiv.innerHTML = marked.parse(mdSource.textContent);
  Marked.js parses markdown and by default allows inline HTML, data URIs, and JavaScript event vectors (e.g., <img src=x onerror=...>, [click](javascript:...)). Without DOMPurify or equivalent client-side HTML sanitization, any administrative or imported database content containing script injection will execute in the context of the user session.
- Proposed Fix:
  Include DOMPurify (e.g., cdnjs DOMPurify) and sanitize the output of marked.parse before assigning it to innerHTML:
  <script src="https://cdn.jsdelivr.net/npm/dompurify@3.0.6/dist/purify.min.js"></script>
  <script>
      contentDiv.innerHTML = DOMPurify.sanitize(marked.parse(rawText));
  </script>

---

### Finding SEC-04: Stored XSS / JavaScript URI Injection in Anchor Tags
- Files:
  - cv.php (Line 215)
  - project.php (Line 426)
  - index.php (Lines 377, 407, 479, 486, 493)
- Category: Security - Cross-Site Scripting (XSS) / URL Injection
- Severity: Medium
- Issue Explanation:
  Dynamic database fields (project_link, link, linkedin_link, github_link, instagram_link) are rendered inside href attributes using escape():
  <a href="<?php echo escape($cert['link']); ?>" target="_blank">
  The escape() function only converts HTML entities (&, ", ', <, >). It does NOT validate the protocol or URL scheme. If a database record starts with javascript:, clicking the link executes arbitrary JavaScript code. Furthermore, target="_blank" anchors omit rel="noopener noreferrer", presenting reverse tabnabbing risks.
- Proposed Fix:
  Create and use a sanitize_url() helper in includes/functions.php that ensures only http://, https://, or mailto: protocols are allowed:
  function sanitize_url(?string $url): string {
      if (empty($url)) return '#';
      $trimmed = trim($url);
      $allowed_schemes = ['http://', 'https://', 'mailto:'];
      foreach ($allowed_schemes as $scheme) {
          if (str_starts_with(strtolower($trimmed), $scheme)) {
              return htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8');
          }
      }
      return '#';
  }
  Add rel="noopener noreferrer" to all external links:
  <a href="<?php echo sanitize_url($cert['link']); ?>" target="_blank" rel="noopener noreferrer">

---

### Finding SEC-05: DOM-Based XSS in Contact Form Status Display
- File: app.js
- Line: 116
- Category: Security - DOM-Based Cross-Site Scripting
- Severity: Medium
- Issue Explanation:
  In app.js, upon receiving the JSON response from api/contact.php, the message string is assigned to statusDiv.innerHTML:
  statusDiv.innerHTML = result.message;
  If the API returns unsanitized text or an error message containing HTML entities, or if an attacker manipulates the API response via proxy or network injection, arbitrary HTML/script execution occurs in the DOM.
- Proposed Fix:
  Replace innerHTML with textContent in app.js:
  statusDiv.textContent = result.message;

---

### Finding SEC-06: Host Header Injection and Open Redirect Vulnerabilities
- Files:
  - project.php (Lines 12-13, 34-37)
  - blog.php (Lines 12-13, 34-37)
  - 404.php (Lines 10-11)
  - sitemap.php (Lines 7-8)
  - index.php (Lines 78-79)
- Category: Security - Host Header Injection / Open Redirect
- Severity: Medium
- Issue Explanation:
  All public files construct $site_url dynamically using unvalidated $_SERVER['HTTP_HOST']:
  $site_url = $protocol . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
  In project.php and blog.php:
  if (!$post) {
      header("Location: " . $site_url . "/");
      exit();
  }
  An attacker can supply a custom Host header (Host: attacker.com). When accessing an invalid slug or ID, the application issues an HTTP 302 redirect directly to http://attacker.com/. Additionally, this poisons canonical tags, OpenGraph tags, and XML sitemaps.
- Proposed Fix:
  Define a canonical site_url in includes/config.php or validate $_SERVER['HTTP_HOST'] against an allowed list:
  // includes/config.php
  'trusted_hosts' => ['localhost', 'balcioglu.dev', 'www.balcioglu.dev'],
  
  // Validation function:
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  if (!in_array($host, $config['trusted_hosts'] ?? ['localhost'], true)) {
      $host = 'localhost';
  }
  Also, redirect non-existent projects or blog posts to 404.php or return a true 404 status header instead of an unconditional redirect to root:
  if (!$post) {
      http_response_code(404);
      require '404.php';
      exit();
  }

---

### Finding SEC-07: Spam Flooding & Denial of Service via Lack of Rate Limiting
- Files:
  - api/contact.php (Lines 13-37)
  - blog.php (Lines 49-68)
- Category: Security - Abuse Prevention / Rate Limiting
- Severity: Medium
- Issue Explanation:
  Neither api/contact.php nor blog.php comment submissions implement rate limiting, CAPTCHA, or honeypot detection. Automated scripts can submit thousands of records per minute, leading to:
  1. Disk space exhaustion in data/site.db.
  2. Database file lock contention in SQLite (SQLITE_BUSY: database is locked), rendering the entire website unresponsive.
  3. Flooding the admin inbox and comment review dashboard with unsolicited junk.
- Proposed Fix:
  1. Add a hidden honeypot input field (e.g. <input type="text" name="website_url" style="display:none;" tabindex="-1" autocomplete="off">). If populated, silently drop or reject the submission.
  2. Implement session or IP-based rate limiting (e.g. max 3 submissions per IP per 5 minutes):
     $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
     $rate_stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE date_sent > datetime('now', '-5 minutes')");
     $rate_stmt->execute();
     if ($rate_stmt->fetchColumn() > 5) {
         http_response_code(429);
         echo json_encode(['success' => false, 'message' => 'Too many requests. Please try again later.']);
         exit;
     }

---

### Finding SEC-08: Information Disclosure via Internal Database Exception
- Files:
  - blog.php (Line 69)
  - includes/db.php (Lines 60, 316)
- Category: Security - Information Disclosure
- Severity: Medium
- Issue Explanation:
  In blog.php line 69:
  $comment_error = __('Bir veritabani hatasi olustu: ', 'A database error occurred: ') . $e->getMessage();
  In includes/db.php line 60 & 316:
  die("Veritabani baglanti hatasi: ... Detay: " . $e->getMessage());
  die("Database Schema Initialization Error: " . $e->getMessage());
  Outputting $e->getMessage() directly reveals database driver details, SQL dialect, table names, file paths (e.g. D:/GitHub/kisiselsite/data/site.db), and potentially system usernames to public visitors.
- Proposed Fix:
  Log exception messages to the server error log via error_log($e->getMessage()) and show generic user-facing messages:
  $comment_error = __('Yorum kaydedilirken bir hata olustu. Lutfen daha sonra tekrar deneyiniz.', 'An error occurred while saving your comment. Please try again later.');

---

### Finding SEC-09: SQL Injection Vulnerability in Page View Tracking
- File: includes/functions.php
- Lines: 103, 106
- Category: Security - SQL Injection
- Severity: Medium
- Issue Explanation:
  In log_page_view():
  $pdo->exec("UPDATE analytics SET page_views = page_views + 1 WHERE visit_date = '$today'");
  $pdo->exec("UPDATE analytics SET unique_visitors = unique_visitors + 1 WHERE visit_date = '$today'");
  Directly interpolating variables into PDO::exec() bypasses prepared statements. Even though $today is generated by date('Y-m-d'), variable interpolation in SQL queries violates secure coding practices and introduces SQL injection vulnerabilities if parameters are ever refactored or passed externally.
- Proposed Fix:
  Use prepared statements:
  $upd = $pdo->prepare("UPDATE analytics SET page_views = page_views + 1 WHERE visit_date = :today");
  $upd->execute(['today' => $today]);

---

### Finding SEC-10: Insecure Session Cookie Defaults on Public Pages
- File: includes/functions.php
- Lines: 8-10
- Category: Security - Session Security
- Severity: Medium
- Issue Explanation:
  includes/functions.php starts sessions using:
  if (session_status() === PHP_SESSION_NONE) {
      session_start();
  }
  It omits session cookie security configuration. Only includes/auth.php configures session_set_cookie_params with httponly, secure, and samesite: Strict. Because auth.php is only loaded in /admin/, when a user visits any public page first, PHP creates a session cookie using default PHP runtime settings, lacking HttpOnly, Secure, and SameSite attributes.
- Proposed Fix:
  Centralize secure session initialization into a helper function in includes/functions.php or ensure session_set_cookie_params is called prior to session_start() globally:
  if (session_status() === PHP_SESSION_NONE) {
      $is_secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? 0) == 443;
      session_set_cookie_params([
          'lifetime' => 0,
          'path' => '/',
          'domain' => '',
          'secure' => $is_secure,
          'httponly' => true,
          'samesite' => 'Lax'
      ]);
      session_start();
  }

---

### Finding SEC-11: SSL Verification Bypass in Auto-Translate
- File: includes/functions.php
- Line: 57
- Category: Security - Insecure Transport / Man-In-The-Middle (MITM)
- Severity: Medium
- Issue Explanation:
  In auto_translate():
  curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
  Disabling peer certificate verification permits Man-In-The-Middle attacks on outgoing connections to Google Translate API, enabling malicious intermediaries to intercept and alter translation strings.
- Proposed Fix:
  Enable CURLOPT_SSL_VERIFYPEER:
  curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

---

### Finding SEC-12: Missing HTTP 404 Status Code on 404 Page (Soft 404)
- File: 404.php
- Lines: 1-12
- Category: Security / SEO - HTTP Status Handling
- Severity: Low
- Issue Explanation:
  404.php does not invoke http_response_code(404). When accessed directly or redirected to, the web server returns HTTP 200 OK. This causes search engines to treat error pages as valid content (Soft 404), degrading indexation quality.
- Proposed Fix:
  Place http_response_code(404); at line 1 of 404.php:
  <?php
  http_response_code(404);
  require_once 'includes/db.php';
  ...

---

### Finding SEC-13: Unbounded View Counter Forcing SQLite Write Lock DoS
- File: blog.php
- Lines: 40-41
- Category: Security - Concurrency / Resource Exhaustion
- Severity: Medium
- Issue Explanation:
  On every single HTTP GET or POST request to blog.php, the script executes:
  $stmt = $pdo->prepare("UPDATE blog SET views = views + 1 WHERE id = :id");
  $stmt->execute(['id' => $post['id']]);
  A rapid stream of requests locks the SQLite database on each request. Furthermore, submitting comments triggers two view increments (initial hit + POST hit).
- Proposed Fix:
  Only increment the view counter on GET requests once per session:
  if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_SESSION['viewed_blog_' . $post['id']])) {
      $stmt = $pdo->prepare("UPDATE blog SET views = views + 1 WHERE id = :id");
      $stmt->execute(['id' => $post['id']]);
      $_SESSION['viewed_blog_' . $post['id']] = true;
  }

---

### Finding SEC-14: CSS Injection in Dynamic Theme Styling
- Files:
  - index.php (Lines 129-142)
  - blog.php (Lines 129-141)
  - project.php (Lines 102-115)
  - 404.php (Lines 39-51)
- Category: Security - CSS Injection
- Severity: Low
- Issue Explanation:
  Dynamic CSS variables are injected directly into a <style> block using escape():
  --primary: <?php echo escape($settings['theme_color'] ?? '#d97706'); ?>;
  escape() converts HTML special characters, but does not sanitize CSS control characters (curly braces, semicolons, or url() directives). If a setting contains malformed input, it can break out of the :root selector or inject malicious CSS rules.
- Proposed Fix:
  Validate hex color strings strictly using a regex:
  function sanitize_hex_color(?string $color, string $default = '#2563eb'): string {
      if ($color !== null && preg_match('/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', trim($color))) {
          return trim($color);
      }
      return $default;
  }

---

## 3. Code Quality & PHP 8+ Modernization Findings

### Finding QUAL-01: Broken Column References in cv.php (Dead Code / Silent Failure)
- File: cv.php
- Lines: 172-182
- Category: Code Quality - Undefined Data Field / Dead Logic
- Severity: High
- Issue Explanation:
  cv.php references $proj['github_url'] and $proj['live_url']. However, the portfolio table schema defines project_link, and does not have github_url or live_url columns. As a result, portfolio links are never rendered on the CV page.
- Proposed Fix:
  Update cv.php to reference $proj['project_link']:
  <?php if (!empty($proj['project_link'])): ?>
      <div class="cv-item-subtitle" style="font-size: 8.5pt;">
          Link: <?php echo escape(str_replace(['https://', 'http://'], '', $proj['project_link'])); ?>
      </div>
  <?php endif; ?>

---

### Finding QUAL-02: Duplicate Function Declaration and Inconsistent Localization
- File: cv.php
- Lines: 36-39
- Category: Code Quality - Redundant Code / Conflict Risk
- Severity: Medium
- Issue Explanation:
  cv.php defines function t($tr, $en), which duplicates the existing helper __($tr_text, $en_text) in includes/functions.php. Declaring global functions inside template files risks fatal redeclaration errors if the template is loaded multiple times.
- Proposed Fix:
  Remove function t() in cv.php and replace all t($tr, $en) calls with __($tr, $en).

---

### Finding QUAL-03: Duplicate DOCTYPE Declaration
- File: project.php
- Lines: 51-52
- Category: Code Quality - HTML Syntax Error
- Severity: Low
- Issue Explanation:
  Line 51 and Line 52 both output <!DOCTYPE html>.
- Proposed Fix:
  Delete the duplicate line 52.

---

### Finding QUAL-04: High Overhead Database Initialization on Every Request
- File: includes/db.php
- Lines: 76-314
- Category: Code Quality / Architecture - Performance Bottleneck
- Severity: High
- Issue Explanation:
  includes/db.php runs 12 CREATE TABLE IF NOT EXISTS statements, 10 dynamic column alter checks using PRAGMA table_info, slug population loops, and multiple SELECT COUNT(*) statements on every single HTTP request. This causes massive I/O disk contention and locks the SQLite database under moderate concurrent traffic.
- Proposed Fix:
  Extract table creation, column migration, and seeding routines into an explicit installer/migration script (e.g., db_migrate.php), and run it only during setup or version upgrades, rather than in the runtime connection bootstrap.

---

### Finding QUAL-05: Missing Type Hints and Strict Typing
- Files: includes/functions.php, includes/auth.php
- Category: Code Quality - PHP 8+ Modernization
- Severity: Medium
- Issue Explanation:
  Helper functions lack argument and return type declarations (e.g. function escape($text), function get_lang()).
- Proposed Fix:
  Add declare(strict_types=1); and native PHP 8 type declarations:
  function escape(?string $text): string {
      return htmlspecialchars((string)($text ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }
  function get_lang(): string { ... }
  function sanitize_filename(string $filename): string { ... }

---

### Finding QUAL-06: Missing Missing Blog Rewrite Rule in .htaccess
- Files: .htaccess, sitemap.php (Line 44), admin/comments.php (Line 218)
- Category: Code Quality - Architectural Inconsistency
- Severity: Medium
- Issue Explanation:
  .htaccess defines a clean URL rewrite rule for projects:
  RewriteRule ^proje/([^/]+)/?$ project.php?slug=$1 [L,QSA]
  However, it lacks a rewrite rule for blog posts (^blog/([^/]+)/?$). Consequently:
  - sitemap.php outputs /blog.php?slug=... instead of /blog/...
  - admin/comments.php generates broken links to ../blog/{post_slug}, causing HTTP 404 errors when clicked by administrators.
- Proposed Fix:
  Add the rewrite rule to .htaccess:
  RewriteRule ^blog/([^/]+)/?$ blog.php?slug=$1 [L,QSA]
  Update sitemap.php line 44 to use $site_url . '/blog/' . escape($post['slug']).

---

## 4. Remediation Checklist

1. [ ] Implement CSRF token generation and validation in blog.php and api/contact.php.
2. [ ] Integrate DOMPurify for Markdown HTML sanitization in blog.php and project.php.
3. [ ] Replace innerHTML with textContent in app.js for API status messages.
4. [ ] Implement sanitize_url() protocol checks on all external and certificate anchor tags.
5. [ ] Eliminate Host Header Injection by using a trusted hosts whitelist.
6. [ ] Add rate limiting and honeypot field protection against spam on contact and comment forms.
7. [ ] Convert inline SQL execution in log_page_view() to parameterized prepared statements.
8. [ ] Standardize secure session cookies in includes/functions.php.
9. [ ] Add http_response_code(404) at the start of 404.php.
10. [ ] Fix dead column references ($proj['github_url'], $proj['live_url']) in cv.php.
11. [ ] Replace redundant t() function in cv.php with __().
12. [ ] Move heavy DDL and table migration queries out of runtime includes/db.php.
13. [ ] Add blog clean URL rewrite rule to .htaccess.
