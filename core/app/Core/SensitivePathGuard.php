<?php
declare(strict_types=1);

namespace App\Core;

/**
 * 在应用入口拦截不可公开的路径，避免把 SQLite / .env / 源码当成静态文件或短链接文章。
 * 只要请求进到 PHP（php -S、FrankenPHP php_server、Apache/Nginx rewrite），即可生效，部署者不必再写一层 Web 服务器拒绝规则。
 */
final class SensitivePathGuard
{
    private const BLOCKED_PREFIXES = [
        '/runtime',
        '/core',
        '/vendor',
        '/tests',
        '/scripts',
        '/deploy',
        '/.git',
        '/.github',
        '/node_modules',
    ];

    private const BLOCKED_PATHS = [
        '/.env',
        '/.env.example',
        '/.gitignore',
        '/.htaccess',
        '/config.php',
        '/config.local.php',
        '/composer.json',
        '/composer.lock',
        '/package.json',
        '/package-lock.json',
        '/phpunit.xml',
        '/caddyfile',
        '/license',
        '/readme.md',
        '/changelog.md',
    ];

    private const BLOCKED_EXTENSIONS = [
        'sqlite',
        'sqlite3',
        'sql',
        'log',
        'env',
        'ini',
        'sh',
        'bak',
        'pem',
        'key',
    ];

    private const BLOCKED_BASENAMES = [
        '.env',
        '.htaccess',
        '.initial-admin-password',
        'database.sqlite',
        'database.default.sqlite',
        'activity.sqlite',
    ];

    public static function isBlocked(string $requestPath): bool
    {
        $path = self::normalize($requestPath);
        if ($path === '/' || $path === '') {
            return false;
        }

        if (str_contains($requestPath, "\0") || str_contains($path, "\0")) {
            return true;
        }

        $lower = strtolower($path);
        if (in_array($lower, self::BLOCKED_PATHS, true)) {
            return true;
        }

        foreach (self::BLOCKED_PREFIXES as $prefix) {
            if ($lower === $prefix || str_starts_with($lower, $prefix . '/')) {
                return true;
            }
        }

        $basename = strtolower(basename($lower));
        if (in_array($basename, self::BLOCKED_BASENAMES, true)) {
            return true;
        }

        $ext = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
        if (in_array($ext, self::BLOCKED_EXTENSIONS, true)) {
            return true;
        }

        return false;
    }

    public static function denyIfBlocked(string $requestPath): void
    {
        if (!self::isBlocked($requestPath)) {
            return;
        }

        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo 'Not Found';
        exit;
    }

    public static function normalize(string $requestPath): string
    {
        $path = rawurldecode($requestPath);
        $path = str_replace('\\', '/', $path);
        $path = explode('?', $path, 2)[0];
        $path = explode('#', $path, 2)[0];

        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $segment;
        }

        return '/' . implode('/', $parts);
    }
}
