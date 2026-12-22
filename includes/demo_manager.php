<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === realpath(__FILE__)) {
    http_response_code(404);
    exit();
}

/**
 * Sandboxed static & inline HTML demo manager ported from balcioglutr.
 * Supports multi-file, folder (webkitdirectory), and ZIP uploads (ZipArchive + pure-PHP fallback).
 */
final class DemoManager
{
    private const RESERVED_SLUGS = [
        'admin', 'api', 'data', 'docs', 'includes', 'uploads', 'demos',
        'proje', 'blog', 'privacy', 'gizlilik-politikasi', 'privacy-policy',
        'assets', 'storage', 'src', 'views', 'tests', 'database', 'scripts', 'dist',
        'www', 'mail', 'cpanel', 'webmail', 'ftp',
        'sitemap.xml', 'sitemap.php', 'robots.txt', 'rss.xml',
        'llms.txt', 'llms-full.txt', 'llms.php', 'llms-full.php',
        'security.txt', 'humans.txt', 'manifest.webmanifest',
        'index.php', 'cv.php', 'project.php', 'blog.php', 'privacy.php', 'privacy.html',
        '404.php', 'demo.php', 'favicon.ico', 'config.php',
    ];

    /** @var array<string, string> */
    private const ALLOWED_MIME_BY_EXT = [
        'html' => 'text/html; charset=utf-8',
        'htm' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'mjs' => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'webmanifest' => 'application/manifest+json; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'txt' => 'text/plain; charset=utf-8',
        'md' => 'text/markdown; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8',
        'xml' => 'application/xml; charset=utf-8',
        'map' => 'application/json; charset=utf-8',
        'pdf' => 'application/pdf',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mp3' => 'audio/mpeg',
        'ogg' => 'audio/ogg',
        'wav' => 'audio/wav',
        'wasm' => 'application/wasm',
        'glb' => 'model/gltf-binary',
        'gltf' => 'model/gltf+json',
        'bin' => 'application/octet-stream',
        'obj' => 'text/plain; charset=utf-8',
        'mtl' => 'text/plain; charset=utf-8',
        'glsl' => 'text/plain; charset=utf-8',
        'vert' => 'text/plain; charset=utf-8',
        'frag' => 'text/plain; charset=utf-8',
        'data' => 'application/octet-stream',
        'pck' => 'application/octet-stream',
    ];

    private const MAX_TOTAL_BYTES = 50 * 1024 * 1024;
    private const MAX_ZIP_FILES = 1000;
    private string $demosDir;

    public function __construct(?string $rootDir = null)
    {
        $base = $rootDir ?? dirname(__DIR__);
        $this->demosDir = rtrim($base, '/\\') . '/demos';
    }

    public static function normalizeSlug(string $raw): string
    {
        $find = ['Ç', 'Ş', 'Ğ', 'Ü', 'İ', 'Ö', 'ç', 'ş', 'ğ', 'ü', 'ı', 'ö', 'â', 'î', 'û', 'Â', 'Î', 'Û'];
        $replace = ['c', 's', 'g', 'u', 'i', 'o', 'c', 's', 'g', 'u', 'i', 'o', 'a', 'i', 'u', 'a', 'i', 'u'];
        $s = str_replace($find, $replace, trim($raw));
        $s = strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $s));
        return trim($s, '-');
    }

    public static function isValidSlug(string $slug): bool
    {
        if (preg_match('/^[a-z0-9](?:[a-z0-9\-]{0,58}[a-z0-9])?$/', $slug) !== 1) {
            return false;
        }
        return !in_array($slug, self::RESERVED_SLUGS, true);
    }

    public static function isEditableTextExtension(string $ext): bool
    {
        return in_array(
            strtolower($ext),
            ['html', 'htm', 'css', 'js', 'mjs', 'json', 'svg', 'txt', 'md', 'csv', 'xml', 'webmanifest', 'glsl', 'vert', 'frag'],
            true
        );
    }

    /**
     * Normalize PHP $_FILES multi-upload array structure into list of single-file entries.
     *
     * @param array<string, mixed>|null $field
     * @return list<array<string, mixed>>
     */
    public static function normalizeMultiple(?array $field): array
    {
        if ($field === null || !isset($field['name'])) {
            return [];
        }
        if (!is_array($field['name'])) {
            return (int)($field['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$field];
        }
        $out = [];
        $count = count($field['name']);
        for ($i = 0; $i < $count; $i++) {
            $err = (int)($field['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name' => (string)($field['name'][$i] ?? ''),
                'type' => (string)($field['type'][$i] ?? ''),
                'tmp_name' => (string)($field['tmp_name'][$i] ?? ''),
                'error' => $err,
                'size' => (int)($field['size'][$i] ?? 0),
            ];
        }
        return $out;
    }

    public function demoDir(string $slug): string
    {
        return $this->demosDir . '/' . $slug;
    }

    public function normalizeSubDir(string $subDir): string
    {
        $trimmed = trim(str_replace('\\', '/', $subDir), '/');
        if ($trimmed === '') {
            return '';
        }
        return $this->sanitizeRelativePath($trimmed) ?? '';
    }

    /**
     * @param array<int, array<string, mixed>> $files
     * @param array<int, string> $relativePaths
     * @return array<int, string>
     */
    public function saveUploadedFiles(
        string $demoSlug,
        array $files,
        array $relativePaths = [],
        bool $allowNonUploadedForTesting = false,
        string $targetSubDir = ''
    ): array {
        if (!self::isValidSlug($demoSlug)) {
            throw new RuntimeException('Geçersiz veya ayrılmış demo adresi: ' . $demoSlug);
        }
        if ($files === []) {
            return [];
        }

        $demoRoot = $this->demoDir($demoSlug);
        if (!is_dir($demoRoot) && !@mkdir($demoRoot, 0755, true) && !is_dir($demoRoot)) {
            throw new RuntimeException('Demo klasörü oluşturulamadı.');
        }

        $cleanSub = $this->normalizeSubDir($targetSubDir);
        $targetRoot = $cleanSub !== '' ? ($demoRoot . '/' . $cleanSub) : $demoRoot;
        if (!is_dir($targetRoot) && !@mkdir($targetRoot, 0755, true) && !is_dir($targetRoot)) {
            throw new RuntimeException('Hedef alt klasör oluşturulamadı.');
        }

        $saved = [];
        $totalBytes = $this->directorySize($demoRoot);

        $cleanRelPaths = [];
        $topDirs = [];
        foreach ($files as $idx => $file) {
            $rawRel = ltrim(str_replace('\\', '/', trim((string)($relativePaths[$idx] ?? ''))), '/');
            $cleanRelPaths[$idx] = $rawRel;
            if ($rawRel !== '' && str_contains($rawRel, '/')) {
                $topDirs[explode('/', $rawRel, 2)[0]] = true;
            } elseif ($rawRel !== '') {
                $topDirs[''] = true;
            }
        }
        $stripRootPrefix = (count($topDirs) === 1 && !isset($topDirs['']))
            ? ((string)array_key_first($topDirs)) . '/'
            : '';

        foreach ($files as $idx => $file) {
            $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($err !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Demo dosyası yüklenirken hata oluştu (Kod: ' . $err . ').');
            }

            $tmpPath = (string)($file['tmp_name'] ?? '');
            if ($tmpPath === '' || !is_file($tmpPath)) {
                throw new RuntimeException('Geçici demo dosyası bulunamadı.');
            }
            if (!$allowNonUploadedForTesting && !is_uploaded_file($tmpPath)) {
                throw new RuntimeException('Geçersiz demo yükleme kaynağı.');
            }

            $baseName = basename(str_replace('\\', '/', (string)($file['name'] ?? '')));
            $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));

            if ($ext === 'zip') {
                foreach ($this->extractZipArchive($tmpPath, $targetRoot, $totalBytes) as $rel) {
                    $saved[] = $rel;
                }
                continue;
            }

            $rawRel = $cleanRelPaths[$idx] ?? '';
            if ($rawRel !== '' && $stripRootPrefix !== '' && str_starts_with($rawRel, $stripRootPrefix)) {
                $rawRel = substr($rawRel, strlen($stripRootPrefix));
            }
            $candidateRel = $rawRel !== '' ? $rawRel : $baseName;
            $safeRel = $this->sanitizeRelativePath($candidateRel);

            if ($safeRel === null || !isset(self::ALLOWED_MIME_BY_EXT[$ext])) {
                if (str_starts_with($baseName, '.')) {
                    continue;
                }
                throw new RuntimeException('İzin verilmeyen dosya türü: ' . $baseName . '. PHP/sunucu betikleri yüklenemez.');
            }

            $fileSize = (int)($file['size'] ?? @filesize($tmpPath));
            if ($totalBytes + $fileSize > self::MAX_TOTAL_BYTES) {
                throw new RuntimeException('Demo toplam boyutu 50 MB sınırını aşıyor.');
            }

            $dest = $targetRoot . '/' . $safeRel;
            $destDir = dirname($dest);
            if (!is_dir($destDir) && !@mkdir($destDir, 0755, true) && !is_dir($destDir)) {
                throw new RuntimeException('Demo alt klasörü oluşturulamadı.');
            }

            $ok = $allowNonUploadedForTesting ? @copy($tmpPath, $dest) : @move_uploaded_file($tmpPath, $dest);
            if (!$ok) {
                throw new RuntimeException('Demo dosyası kaydedilemedi: ' . $safeRel);
            }
            @chmod($dest, 0644);
            $totalBytes += $fileSize;
            $saved[] = $safeRel;
        }

        return $saved;
    }

    /**
     * @return array<int, string>
     */
    public function extractZipArchive(string $zipPath, string $targetRoot, int &$totalBytes, bool $forcePurePhp = false): array
    {
        if (!$forcePurePhp && class_exists(ZipArchive::class)) {
            return $this->extractWithZipArchive($zipPath, $targetRoot, $totalBytes);
        }
        return $this->extractWithPurePhpZip($zipPath, $targetRoot, $totalBytes);
    }

    /**
     * @return array<int, string>
     */
    private function extractWithZipArchive(string $zipPath, string $targetRoot, int &$totalBytes): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('ZIP arşivi açılamadı.');
        }

        try {
            if ($zip->numFiles > self::MAX_ZIP_FILES) {
                throw new RuntimeException('ZIP arşivi maksimum dosya sayısını (1000) aşıyor.');
            }
            $rawEntries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $rawName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
                if ($rawName === '' || str_ends_with($rawName, '/')) {
                    continue;
                }
                $rawEntries[] = [$i, $rawName];
            }

            $stripPrefix = $this->detectSingleTopFolder(array_map(static fn(array $e): string => $e[1], $rawEntries));
            $extracted = [];

            foreach ($rawEntries as [$idx, $rawName]) {
                $rel = ($stripPrefix !== '' && str_starts_with($rawName, $stripPrefix))
                    ? substr($rawName, strlen($stripPrefix))
                    : $rawName;
                $safeRel = $this->sanitizeRelativePath($rel);
                if ($safeRel === null) {
                    continue;
                }
                $ext = strtolower(pathinfo($safeRel, PATHINFO_EXTENSION));
                if (!isset(self::ALLOWED_MIME_BY_EXT[$ext])) {
                    continue;
                }

                $stat = $zip->statIndex($idx);
                $entrySize = is_array($stat) ? (int)($stat['size'] ?? 0) : 0;
                if ($totalBytes + $entrySize > self::MAX_TOTAL_BYTES) {
                    throw new RuntimeException('ZIP içindeki dosyalar 50 MB toplam demo boyutunu aşıyor.');
                }

                $content = $zip->getFromIndex($idx);
                if ($content === false) {
                    continue;
                }
                $this->writeDemoFileBytes($targetRoot, $safeRel, $content);
                $totalBytes += strlen($content);
                $extracted[] = $safeRel;
            }

            if ($extracted === []) {
                throw new RuntimeException('ZIP arşivinde geçerli statik demo dosyası bulunamadı.');
            }
            return $extracted;
        } finally {
            $zip->close();
        }
    }

    /**
     * Pure-PHP ZIP reader supporting Stored (0) and Deflate (8) entries.
     *
     * @return array<int, string>
     */
    private function extractWithPurePhpZip(string $zipPath, string $targetRoot, int &$totalBytes): array
    {
        $data = @file_get_contents($zipPath);
        if (!is_string($data) || strlen($data) < 22) {
            throw new RuntimeException('ZIP arşivi okunamadı.');
        }

        $len = strlen($data);
        $searchStart = max(0, $len - 65557);
        $eocdRel = strrpos(substr($data, $searchStart), "\x50\x4b\x05\x06");
        if ($eocdRel === false) {
            throw new RuntimeException('Geçerli bir ZIP merkez dizini bulunamadı.');
        }
        $eocdPos = $searchStart + $eocdRel;
        $eocd = unpack('ventries/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 10));
        if (!is_array($eocd)) {
            throw new RuntimeException('ZIP başlığı çözümlenemedi.');
        }

        $entries = [];
        $pos = (int)$eocd['cdOffset'];
        $cdEnd = $pos + (int)$eocd['cdSize'];

        while ($pos + 46 <= $cdEnd && $pos + 46 <= $len) {
            if (substr($data, $pos, 4) !== "\x50\x4b\x01\x02") {
                break;
            }
            $hdr = unpack('vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen', substr($data, $pos + 10, 24));
            $localOffArr = unpack('Voffset', substr($data, $pos + 42, 4));
            if (!is_array($hdr) || !is_array($localOffArr)) {
                break;
            }

            $nameLen = (int)$hdr['nameLen'];
            $extraLen = (int)$hdr['extraLen'];
            $commentLen = (int)$hdr['commentLen'];
            $rawName = str_replace('\\', '/', substr($data, $pos + 46, $nameLen));
            $pos += 46 + $nameLen + $extraLen + $commentLen;
            if ($rawName === '' || str_ends_with($rawName, '/')) {
                continue;
            }

            $entries[] = [
                'name' => $rawName,
                'method' => (int)$hdr['method'],
                'compSize' => (int)$hdr['compSize'],
                'uncompSize' => (int)$hdr['uncompSize'],
                'localOffset' => (int)$localOffArr['offset'],
            ];
        }

        if (count($entries) > self::MAX_ZIP_FILES) {
            throw new RuntimeException('ZIP arşivi maksimum dosya sayısını (1000) aşıyor.');
        }
        $stripPrefix = $this->detectSingleTopFolder(array_map(static fn(array $e): string => $e['name'], $entries));
        $extracted = [];

        foreach ($entries as $entry) {
            $rawName = $entry['name'];
            $rel = ($stripPrefix !== '' && str_starts_with($rawName, $stripPrefix))
                ? substr($rawName, strlen($stripPrefix))
                : $rawName;
            $safeRel = $this->sanitizeRelativePath($rel);
            if ($safeRel === null) {
                continue;
            }
            $ext = strtolower(pathinfo($safeRel, PATHINFO_EXTENSION));
            if (!isset(self::ALLOWED_MIME_BY_EXT[$ext])) {
                continue;
            }
            if ($totalBytes + $entry['uncompSize'] > self::MAX_TOTAL_BYTES) {
                throw new RuntimeException('ZIP içindeki dosyalar 50 MB toplam demo boyutunu aşıyor.');
            }

            $lOff = $entry['localOffset'];
            if ($lOff + 30 > $len || substr($data, $lOff, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }
            $lLens = unpack('vnameLen/vextraLen', substr($data, $lOff + 26, 4));
            if (!is_array($lLens)) {
                continue;
            }
            $dataStart = $lOff + 30 + (int)$lLens['nameLen'] + (int)$lLens['extraLen'];
            if ($dataStart + $entry['compSize'] > $len) {
                continue;
            }

            $payload = substr($data, $dataStart, $entry['compSize']);
            if ($entry['method'] === 0) {
                $content = $payload;
            } elseif ($entry['method'] === 8) {
                $remaining = max(1, (self::MAX_TOTAL_BYTES - $totalBytes) + 1);
                $content = @gzinflate($payload, $remaining);
                if ($content === false) {
                    continue;
                }
            } else {
                continue;
            }

            if ($totalBytes + strlen($content) > self::MAX_TOTAL_BYTES) {
                throw new RuntimeException('ZIP içindeki dosyalar 50 MB toplam demo boyutunu aşıyor.');
            }

            $this->writeDemoFileBytes($targetRoot, $safeRel, $content);
            $totalBytes += strlen($content);
            $extracted[] = $safeRel;
        }

        if ($extracted === []) {
            throw new RuntimeException('ZIP arşivinde geçerli statik demo dosyası bulunamadı.');
        }
        return $extracted;
    }

    /**
     * @param array<int, string> $rawNames
     */
    private function detectSingleTopFolder(array $rawNames): string
    {
        $topFolders = [];
        foreach ($rawNames as $rawName) {
            if (str_starts_with($rawName, '__MACOSX/') || str_contains($rawName, '../') || str_starts_with($rawName, '/')) {
                continue;
            }
            if (str_contains($rawName, '/')) {
                $topFolders[explode('/', $rawName, 2)[0]] = true;
            } else {
                $topFolders[''] = true;
            }
        }
        if (count($topFolders) === 1 && !isset($topFolders[''])) {
            return ((string)array_key_first($topFolders)) . '/';
        }
        return '';
    }

    private function sanitizeRelativePath(string $rawRel): ?string
    {
        $rel = ltrim(str_replace('\\', '/', trim($rawRel)), '/');
        if ($rel === '' || str_starts_with($rel, '__MACOSX/') || str_contains($rel, '..') || str_contains($rel, "\0")) {
            return null;
        }
        $cleanSegs = [];
        foreach (explode('/', $rel) as $seg) {
            if ($seg === '' || $seg === '.' || str_starts_with($seg, '.')) {
                return null;
            }
            $clean = preg_replace('/[^a-zA-Z0-9._\-]/', '-', $seg) ?: '';
            if ($clean === '' || str_starts_with($clean, '.')) {
                return null;
            }
            $cleanSegs[] = $clean;
        }
        return implode('/', $cleanSegs);
    }

    private function writeDemoFileBytes(string $targetRoot, string $safeRel, string $content): void
    {
        $dest = $targetRoot . '/' . $safeRel;
        $destDir = dirname($dest);
        if (!is_dir($destDir) && !@mkdir($destDir, 0755, true) && !is_dir($destDir)) {
            throw new RuntimeException('Demo alt klasörü oluşturulamadı.');
        }
        if (@file_put_contents($dest, $content) === false) {
            throw new RuntimeException('Demo dosyası yazılamadı: ' . $safeRel);
        }
        @chmod($dest, 0644);
    }

    /**
     * @return array{
     *   current_dir: string,
     *   parent_dir: string|null,
     *   breadcrumbs: array<int, array{name: string, path: string}>,
     *   folders: array<int, array{name: string, path: string, items: int}>,
     *   files: array<int, array{name: string, path: string, size: int, editable: bool}>
     * }
     */
    public function listDirectory(string $demoSlug, string $subDir = ''): array
    {
        $empty = [
            'current_dir' => '',
            'parent_dir' => null,
            'breadcrumbs' => [['name' => 'Kök Klasör', 'path' => '']],
            'folders' => [],
            'files' => [],
        ];

        if (!self::isValidSlug($demoSlug)) {
            return $empty;
        }

        $rootDir = $this->demoDir($demoSlug);
        if (!is_dir($rootDir)) {
            return $empty;
        }

        $cleanSub = $this->normalizeSubDir($subDir);
        $targetDir = $cleanSub !== '' ? ($rootDir . '/' . $cleanSub) : $rootDir;
        $rootReal = realpath($rootDir);
        $targetReal = realpath($targetDir);

        if ($rootReal === false || $targetReal === false || !is_dir($targetReal)) {
            $cleanSub = '';
            $targetReal = $rootReal;
        } elseif ($targetReal !== $rootReal && !str_starts_with($targetReal, $rootReal . DIRECTORY_SEPARATOR)) {
            $cleanSub = '';
            $targetReal = $rootReal;
        }

        if ($targetReal === false) {
            return $empty;
        }

        $breadcrumbs = [['name' => 'Kök Klasör', 'path' => '']];
        if ($cleanSub !== '') {
            $acc = '';
            foreach (explode('/', $cleanSub) as $seg) {
                $acc = $acc === '' ? $seg : ($acc . '/' . $seg);
                $breadcrumbs[] = ['name' => $seg, 'path' => $acc];
            }
        }

        $parentDir = null;
        if ($cleanSub !== '') {
            $pos = strrpos($cleanSub, '/');
            $parentDir = $pos === false ? '' : substr($cleanSub, 0, $pos);
        }

        $folders = [];
        $files = [];
        foreach (@scandir($targetReal) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $full = $targetReal . DIRECTORY_SEPARATOR . $entry;
            $relPath = $cleanSub !== '' ? ($cleanSub . '/' . $entry) : $entry;

            if (is_dir($full)) {
                $itemCount = 0;
                foreach (@scandir($full) ?: [] as $ce) {
                    if ($ce !== '.' && $ce !== '..' && !str_starts_with($ce, '.')) {
                        $itemCount++;
                    }
                }
                $folders[] = ['name' => $entry, 'path' => $relPath, 'items' => $itemCount];
            } elseif (is_file($full)) {
                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                $files[] = [
                    'name' => $entry,
                    'path' => $relPath,
                    'size' => (int)(@filesize($full) ?: 0),
                    'editable' => self::isEditableTextExtension($ext),
                ];
            }
        }

        usort($folders, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        usort($files, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return [
            'current_dir' => $cleanSub,
            'parent_dir' => $parentDir,
            'breadcrumbs' => $breadcrumbs,
            'folders' => $folders,
            'files' => $files,
        ];
    }

    public function createFolder(string $demoSlug, string $parentSubDir, string $folderName): string
    {
        if (!self::isValidSlug($demoSlug)) {
            throw new RuntimeException('Geçersiz demo adresi.');
        }
        $cleanParent = $this->normalizeSubDir($parentSubDir);
        $cleanName = $this->sanitizeRelativePath($folderName);
        if ($cleanName === null) {
            throw new RuntimeException('Geçersiz klasör adı.');
        }
        $rel = $cleanParent !== '' ? ($cleanParent . '/' . $cleanName) : $cleanName;
        $full = $this->demoDir($demoSlug) . '/' . $rel;
        if (!is_dir($full) && !@mkdir($full, 0755, true) && !is_dir($full)) {
            throw new RuntimeException('Klasör oluşturulamadı.');
        }
        return $rel;
    }

    public function readTextFile(string $demoSlug, string $relativePath): ?string
    {
        if (!self::isValidSlug($demoSlug)) {
            return null;
        }
        $safeRel = $this->sanitizeRelativePath($relativePath);
        if ($safeRel === null || !self::isEditableTextExtension(pathinfo($safeRel, PATHINFO_EXTENSION))) {
            return null;
        }
        $root = realpath($this->demoDir($demoSlug));
        if ($root === false) {
            return null;
        }
        $full = realpath($root . '/' . $safeRel);
        if ($full === false || !is_file($full) || !str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        $data = @file_get_contents($full);
        return is_string($data) ? $data : null;
    }

    public function writeTextFile(string $demoSlug, string $relativePath, string $content): string
    {
        if (!self::isValidSlug($demoSlug)) {
            throw new RuntimeException('Geçersiz demo adresi.');
        }
        $safeRel = $this->sanitizeRelativePath($relativePath);
        if ($safeRel === null) {
            throw new RuntimeException('Geçersiz dosya adı.');
        }
        if (!self::isEditableTextExtension(pathinfo($safeRel, PATHINFO_EXTENSION))) {
            throw new RuntimeException('Bu dosya uzantısı tarayıcıdan metin olarak düzenlenemez.');
        }
        $demoRoot = $this->demoDir($demoSlug);
        if (!is_dir($demoRoot) && !@mkdir($demoRoot, 0755, true) && !is_dir($demoRoot)) {
            throw new RuntimeException('Demo klasörü oluşturulamadı.');
        }
        if ($this->directorySize($demoRoot) + strlen($content) > self::MAX_TOTAL_BYTES) {
            throw new RuntimeException('Demo toplam boyutu 50 MB sınırını aşıyor.');
        }
        $this->writeDemoFileBytes($demoRoot, $safeRel, $content);
        return $safeRel;
    }

    public function deleteEntry(string $demoSlug, string $relativePath): bool
    {
        if (!self::isValidSlug($demoSlug)) {
            return false;
        }
        $root = realpath($this->demoDir($demoSlug));
        if ($root === false || !is_dir($root)) {
            return false;
        }
        $safeRel = $this->sanitizeRelativePath($relativePath);
        if ($safeRel === null) {
            return false;
        }
        $target = realpath($root . '/' . $safeRel);
        if ($target === false || $target === $root || is_link($root . '/' . $safeRel) || !str_starts_with($target, $root . DIRECTORY_SEPARATOR)) {
            return false;
        }
        if (is_file($target)) {
            return @unlink($target);
        }
        if (is_dir($target)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            return @rmdir($target);
        }
        return false;
    }

    /**
     * @return array{path: string, mime: string, is_html: bool}|null
     */
    public function resolveFile(string $demoSlug, string $relativePath): ?array
    {
        if (!self::isValidSlug($demoSlug)) {
            return null;
        }
        $root = realpath($this->demoDir($demoSlug));
        if ($root === false || !is_dir($root)) {
            return null;
        }

        $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($clean === '') {
            $candidates = ['index.html', 'index.htm'];
        } elseif (str_contains($clean, '..') || str_contains($clean, "\0")) {
            return null;
        } else {
            $candidates = [$clean, rtrim($clean, '/') . '/index.html'];
        }

        foreach ($candidates as $cand) {
            $rawCand = $root . '/' . $cand;
            if (is_link($rawCand)) {
                continue;
            }
            $full = realpath($rawCand);
            if ($full === false || !is_file($full)) {
                continue;
            }
            if (!str_starts_with($full, $root . DIRECTORY_SEPARATOR) && $full !== $root) {
                continue;
            }
            $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
            if (!isset(self::ALLOWED_MIME_BY_EXT[$ext])) {
                return null;
            }
            return [
                'path' => $full,
                'mime' => self::ALLOWED_MIME_BY_EXT[$ext],
                'is_html' => $ext === 'html' || $ext === 'htm',
            ];
        }
        return null;
    }

    public function hasActiveDemo(array $project): bool
    {
        $type = (string)($project['demo_type'] ?? 'none');
        $slug = (string)($project['demo_slug'] ?? '');
        if ($slug === '' || $type === 'none' || !self::isValidSlug($slug)) {
            return false;
        }
        if ($type === 'html') {
            return trim((string)($project['demo_html'] ?? '')) !== '';
        }
        if ($type === 'files') {
            return $this->resolveFile($slug, '') !== null;
        }
        return false;
    }

    public function renameDemoDir(string $oldSlug, string $newSlug): void
    {
        if ($oldSlug === '' || $newSlug === '' || $oldSlug === $newSlug) {
            return;
        }
        if (!self::isValidSlug($oldSlug) || !self::isValidSlug($newSlug)) {
            return;
        }
        $src = $this->demoDir($oldSlug);
        $dst = $this->demoDir($newSlug);
        if (is_dir($src) && !is_dir($dst)) {
            @rename($src, $dst);
        }
    }

    public function deleteDemoDir(string $demoSlug): void
    {
        if (!self::isValidSlug($demoSlug)) {
            return;
        }
        $dir = $this->demoDir($demoSlug);
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function directorySize(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $total = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($it as $item) {
            if ($item->isFile()) {
                $total += $item->getSize();
            }
        }
        return $total;
    }
}
