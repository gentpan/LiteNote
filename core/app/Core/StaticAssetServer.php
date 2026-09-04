<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\PublishedAsset;

final class StaticAssetServer
{
    private const ALLOWED_ROOTS = ['admin', 'themes', 'plugins', 'uploads'];
    private const SCREENSHOT_NAMES = [
        'screenshot.png', 'screenshot.jpg', 'screenshot.jpeg',
        'screenshot.webp', 'screenshot.gif', 'screenshot.svg',
    ];
    private const APP_ASSET_EXTENSIONS = [
        'css', 'js', 'mjs', 'map',
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg', 'ico',
        'xml', 'json', 'webmanifest', 'txt', 'lrc',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
    ];
    // Keep this fixed and in parity with config.php plus the web-server rules.
    // Never derive it from mutable runtime configuration.
    private const UPLOAD_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'mp3', 'm4a', 'wav', 'ogg', 'flac', 'aac', 'lrc',
        'mp4', 'webm', 'mov', 'm4v', 'avi', 'mkv',
        'pdf', 'zip', 'txt', 'md',
    ];
    private const FAVICON_FILES = [
        'favicon.ico', 'favicon.svg', 'favicon-16x16.png',
        'favicon-32x32.png', 'favicon-48x48.png', 'favicon-96x96.png',
        'apple-touch-icon.png', 'android-chrome-192x192.png',
        'android-chrome-512x512.png', 'mstile-150x150.png',
        'site.webmanifest',
    ];
    private const MIME_MAP = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'mjs' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'avif' => 'image/avif',
        'ico' => 'image/x-icon',
        'xml' => 'application/xml; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'webmanifest' => 'application/manifest+json; charset=utf-8',
        'txt' => 'text/plain; charset=utf-8',
        'lrc' => 'text/plain; charset=utf-8',
        'map' => 'application/json; charset=utf-8',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'eot' => 'application/vnd.ms-fontobject',
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'wav' => 'audio/wav',
        'ogg' => 'audio/ogg',
        'flac' => 'audio/flac',
        'aac' => 'audio/aac',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mov' => 'video/quicktime',
        'm4v' => 'video/x-m4v',
        'avi' => 'video/x-msvideo',
        'mkv' => 'video/x-matroska',
        'pdf' => 'application/pdf',
        'zip' => 'application/zip',
        'md' => 'text/markdown; charset=utf-8',
    ];

    public static function normalizePath(string $requestPath): ?string
    {
        // Decode URL paths exactly once here. A remaining encoded octet means the
        // request was double-encoded; accepting it would let another layer turn
        // an apparently harmless path into a traversal path later.
        if (preg_match('/%(?![0-9a-fA-F]{2})/', $requestPath)) {
            return null;
        }

        $decoded = rawurldecode($requestPath);
        if (
            str_contains($decoded, "\0")
            || str_contains($decoded, '\\')
            || preg_match('/[\x01-\x1F\x7F]/', $decoded)
            || preg_match('/%[0-9a-fA-F]{2}/', $decoded)
        ) {
            return null;
        }

        $path = '/' . ltrim($decoded, '/');
        if ($path === '/') {
            return '/';
        }
        $segments = explode('/', ltrim($path, '/'));
        foreach ($segments as $segment) {
            if ($segment === ''
                || str_starts_with($segment, '.')
                || preg_match('/\.(?:php[0-9]*|phtml|phar|inc|pl|py|jsp|asp|aspx|cgi|sh|bash)(?:\.|$)/i', $segment)
            ) {
                return null;
            }
        }

        $rootFavicons = [
            '/favicon.ico' => '/uploads/favicon/favicon.ico',
            '/favicon.svg' => '/uploads/favicon/favicon.svg',
            '/favicon-16x16.png' => '/uploads/favicon/favicon-16x16.png',
            '/favicon-32x32.png' => '/uploads/favicon/favicon-32x32.png',
            '/favicon-48x48.png' => '/uploads/favicon/favicon-48x48.png',
            '/favicon-96x96.png' => '/uploads/favicon/favicon-96x96.png',
            '/apple-touch-icon.png' => '/uploads/favicon/apple-touch-icon.png',
            '/android-chrome-192x192.png' => '/uploads/favicon/android-chrome-192x192.png',
            '/android-chrome-512x512.png' => '/uploads/favicon/android-chrome-512x512.png',
            '/mstile-150x150.png' => '/uploads/favicon/mstile-150x150.png',
            '/site.webmanifest' => '/uploads/favicon/site.webmanifest',
        ];
        if (isset($rootFavicons[$path])) {
            return $rootFavicons[$path];
        }
        return $path;
    }

    public static function isAllowedPath(string $path): bool
    {
        return self::publicRootSegments($path) !== null;
    }

    public static function resolveFile(string $basePath, string $requestPath): ?string
    {
        $path = self::normalizePath($requestPath);
        if ($path === null) {
            return null;
        }

        $publicRootSegments = self::publicRootSegments($path);
        if ($publicRootSegments === null) {
            return null;
        }

        $base = realpath($basePath);
        if (!is_string($base) || !is_dir($base)) {
            return null;
        }

        $publicRoot = $base;
        foreach ($publicRootSegments as $segment) {
            $nextRootPath = $publicRoot . DIRECTORY_SEPARATOR . $segment;
            if (is_link($nextRootPath)) {
                return null;
            }
            $nextRoot = realpath($nextRootPath);
            if (!is_string($nextRoot) || !is_dir($nextRoot) || !self::isWithin($nextRoot, $publicRoot)) {
                return null;
            }
            $publicRoot = $nextRoot;
        }

        $relativePath = str_replace('/', DIRECTORY_SEPARATOR, ltrim($path, '/'));
        $file = realpath($base . DIRECTORY_SEPARATOR . $relativePath);
        if (!is_string($file) || !is_file($file) || !self::isWithin($file, $publicRoot)) {
            return null;
        }

        if (PublishedAsset::isUncompressedBlocked($path, $file)) {
            return null;
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        return self::isAllowedExtension($path, $ext) ? $file : null;
    }

    public static function serve(string $basePath, string $requestPath): bool
    {
        $file = self::resolveFile($basePath, $requestPath);
        if ($file === null) {
            return false;
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = self::MIME_MAP[$ext] ?? (mime_content_type($file) ?: 'application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($file));
        header('Cache-Control: public, max-age=31536000');
        readfile($file);
        return true;
    }

    /**
     * Return true when a request must be a hard 404 instead of falling through
     * to a dynamic route. This gives the PHP development server the same
     * private-path behavior as the production Caddy and Apache policies.
     */
    public static function mustBlockRequest(string $basePath, string $requestPath): bool
    {
        $path = self::normalizePath($requestPath);
        if ($path === null) {
            return true;
        }
        if ($path === '/') {
            return false;
        }

        $lowerPath = strtolower($path);
        if (preg_match('~^/(?:core|runtime|tests|scripts|vendor|node_modules)(?:/|$)~', $lowerPath)) {
            return true;
        }
        if (preg_match(
            '~^/(?:config\.php|caddyfile|composer\.(?:json|lock)|package(?:-lock)?\.json|phpunit\.xml|readme\.md|changelog\.md|license)$~',
            $lowerPath
        )) {
            return true;
        }
        if (preg_match(
            '~(?:^|/)[^/]*\.(?:php[0-9]*|phtml|phar|inc|sqlite3?|db|sql|log|ini|pem|key|bak|backup|old|orig|swp)(?:\.|/|$)~',
            $lowerPath
        )) {
            return true;
        }

        if (str_starts_with($lowerPath, '/admin/assets/')
            || $lowerPath === '/admin/assets'
            || preg_match('~^/(?:themes|plugins|uploads)(?:/|$)~', $lowerPath)
        ) {
            return self::resolveFile($basePath, $requestPath) === null;
        }

        return false;
    }

    /**
     * Return the physical directory which is allowed to contain this public
     * path. Only asset directories, controlled screenshots and uploads are
     * web-readable; application source and extension manifests are not.
     *
     * @return list<string>|null
     */
    private static function publicRootSegments(string $path): ?array
    {
        $segments = explode('/', ltrim($path, '/'));
        if ($segments === [] || !in_array($segments[0], self::ALLOWED_ROOTS, true)) {
            return null;
        }

        if ($segments[0] === 'uploads' && count($segments) >= 2) {
            return ['uploads'];
        }

        if ($segments[0] === 'admin' && count($segments) >= 3 && $segments[1] === 'assets') {
            return ['admin', 'assets'];
        }

        if (!in_array($segments[0], ['themes', 'plugins'], true)) {
            return null;
        }
        if (count($segments) < 3 || !preg_match('/^[a-z0-9_-]+$/', $segments[1])) {
            return null;
        }

        if ($segments[2] === 'assets' && count($segments) >= 4) {
            return [$segments[0], $segments[1], 'assets'];
        }
        if (count($segments) === 3 && in_array($segments[2], self::SCREENSHOT_NAMES, true)) {
            return [$segments[0], $segments[1]];
        }

        return null;
    }

    private static function isWithin(string $path, string $root): bool
    {
        return str_starts_with($path, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }

    private static function isAllowedExtension(string $path, string $extension): bool
    {
        if (str_starts_with($path, '/uploads/favicon/')) {
            $relative = substr($path, strlen('/uploads/favicon/'));
            return !str_contains($relative, '/') && in_array($relative, self::FAVICON_FILES, true);
        }

        if (str_starts_with($path, '/uploads/')) {
            return in_array($extension, self::UPLOAD_EXTENSIONS, true);
        }

        return in_array($extension, self::APP_ASSET_EXTENSIONS, true);
    }
}
