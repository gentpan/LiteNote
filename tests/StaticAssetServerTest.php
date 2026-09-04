<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\StaticAssetServer;
use PHPUnit\Framework\TestCase;

final class StaticAssetServerTest extends TestCase
{
    private string $base;
    /** @var list<string> */
    private array $cleanupPaths = [];

    protected function setUp(): void
    {
        Config::set('app.debug', false);
        $this->base = sys_get_temp_dir() . '/litenote-static-assets-' . bin2hex(random_bytes(6));
        $this->cleanupPaths = [$this->base];

        $this->write('admin/assets/css/admin.min.css', 'admin');
        $this->write('admin/pages/private.json', 'private');
        $this->write('themes/demo/assets/main.min.css', 'theme');
        $this->write('themes/demo/assets/my cover.webp', 'cover');
        $this->write('themes/demo/theme.json', '{"name":"Demo"}');
        $this->write('themes/demo/screenshot.json', '{}');
        $this->write('themes/bad.key/assets/main.css', 'unsafe key');
        $this->write('plugins/demo/assets/front.min.css', 'plugin');
        $this->write('plugins/demo/assets/module.mjs', 'module');
        $this->write('plugins/demo/assets/image.avif', 'avif');
        $this->write('plugins/demo/assets/legacy.eot', 'font');
        $this->write('plugins/demo/plugin.json', '{"name":"Demo"}');
        $this->write('plugins/demo/screenshot.json', '{}');
        $this->write('uploads/2026/cover.webp', 'upload');
        $this->write('uploads/2026/my cover.webp', 'upload with space');
        $this->write('uploads/favicon/favicon.ico', 'ico');
        $this->write('uploads/favicon/favicon.svg', '<svg/>');
        $this->write('uploads/favicon/site.webmanifest', '{}');
        $this->write('runtime/storage/imports/ul_posts.json', 'secret');

        foreach (['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'] as $extension) {
            $this->write('themes/demo/screenshot.' . $extension, $extension);
            $this->write('plugins/demo/screenshot.' . $extension, $extension);
        }
    }

    protected function tearDown(): void
    {
        Config::set('app.debug', false);
        foreach ($this->cleanupPaths as $path) {
            $this->removeTree($path);
        }
    }

    public function testResolvesOnlyKnownPublicAssets(): void
    {
        $allowed = [
            '/admin/assets/css/admin.min.css' => 'admin/assets/css/admin.min.css',
            '/themes/demo/assets/main.min.css' => 'themes/demo/assets/main.min.css',
            '/themes/demo/assets/my%20cover.webp' => 'themes/demo/assets/my cover.webp',
            '/themes/%64emo/assets/main.min.css' => 'themes/demo/assets/main.min.css',
            '/plugins/demo/assets/front.min.css' => 'plugins/demo/assets/front.min.css',
            '/plugins/demo/assets/module.mjs' => 'plugins/demo/assets/module.mjs',
            '/plugins/demo/assets/image.avif' => 'plugins/demo/assets/image.avif',
            '/plugins/demo/assets/legacy.eot' => 'plugins/demo/assets/legacy.eot',
            '/uploads/2026/cover.webp' => 'uploads/2026/cover.webp',
            '/uploads/2026/my%20cover.webp' => 'uploads/2026/my cover.webp',
            '/favicon.ico' => 'uploads/favicon/favicon.ico',
            '/favicon.svg' => 'uploads/favicon/favicon.svg',
            '/site.webmanifest' => 'uploads/favicon/site.webmanifest',
        ];

        foreach ($allowed as $requestPath => $relativeFile) {
            self::assertSame(
                realpath($this->base . '/' . $relativeFile),
                StaticAssetServer::resolveFile($this->base, $requestPath),
                $requestPath
            );
        }

        foreach (['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg'] as $extension) {
            foreach (['themes', 'plugins'] as $root) {
                $requestPath = '/' . $root . '/demo/screenshot.' . $extension;
                self::assertSame(
                    realpath($this->base . $requestPath),
                    StaticAssetServer::resolveFile($this->base, $requestPath),
                    $requestPath
                );
            }
        }
    }

    public function testNormalizationDecodesOnceAndPreservesRoot(): void
    {
        self::assertSame('/', StaticAssetServer::normalizePath('/'));
        self::assertSame(
            '/themes/demo/assets/my cover.webp',
            StaticAssetServer::normalizePath('/themes/demo/assets/my%20cover.webp')
        );
        self::assertNull(StaticAssetServer::normalizePath('/themes/%252e%252e/runtime/secret.json'));
    }

    public function testRejectsFilesOutsideExplicitPublicSubdirectories(): void
    {
        $blocked = [
            '/admin/pages/private.json',
            '/themes/demo/theme.json',
            '/themes/demo/screenshot.json',
            '/plugins/demo/plugin.json',
            '/plugins/demo/screenshot.json',
            '/themes/bad.key/assets/main.css',
            '/runtime/storage/imports/ul_posts.json',
        ];

        foreach ($blocked as $requestPath) {
            self::assertNull(StaticAssetServer::resolveFile($this->base, $requestPath), $requestPath);
        }
    }

    public function testUploadExtensionPolicyMatchesConfiguredSafeFormats(): void
    {
        foreach ((array) Config::get('upload.allowed_ext', []) as $extension) {
            $relative = 'uploads/2026/file.' . $extension;
            $this->write($relative, $extension);
            self::assertSame(
                realpath($this->base . '/' . $relative),
                StaticAssetServer::resolveFile($this->base, '/' . $relative),
                $extension
            );
        }

        foreach (['php', 'php.jpg', 'phtml', 'phar', 'html', 'htm', 'svg', 'xml', 'json', 'ini'] as $extension) {
            $relative = 'uploads/2026/blocked.' . $extension;
            $this->write($relative, 'blocked');
            self::assertNull(StaticAssetServer::resolveFile($this->base, '/' . $relative), $extension);
        }
    }

    public function testRejectsSingleAndDoubleEncodedTraversalPaths(): void
    {
        $blocked = [
            '/themes/../runtime/storage/imports/ul_posts.json',
            '/themes/%2e%2e/runtime/storage/imports/ul_posts.json',
            '/themes/%252e%252e/runtime/storage/imports/ul_posts.json',
            '/themes/%2E%2E/runtime/storage/imports/ul_posts.json',
            '/themes%2f%2e%2e%2fruntime/storage/imports/ul_posts.json',
            '/themes%252f%252e%252e%252fruntime/storage/imports/ul_posts.json',
            '/themes/demo/assets/../../../runtime/storage/imports/ul_posts.json',
            '/themes/demo/assets/%2e%2e/%2e%2e/%2e%2e/runtime/storage/imports/ul_posts.json',
            '/themes/demo/assets/%252e%252e/secret.json',
            '/uploads/2026/my%2520cover.webp',
        ];

        foreach ($blocked as $requestPath) {
            self::assertNull(StaticAssetServer::resolveFile($this->base, $requestPath), $requestPath);
        }
    }

    public function testRejectsBackslashesNulAndMalformedEncoding(): void
    {
        $blocked = [
            "/themes\\..\\runtime/storage/imports/ul_posts.json",
            '/themes/%5c../runtime/storage/imports/ul_posts.json',
            '/themes/demo/assets/main.min.css%00.json',
            '/themes/demo/assets/main.min.css%0a.json',
            '/themes/demo/assets/main.min.css%2',
            '/themes/demo/assets/main.min.css%zz',
            '/admin/assets/.secrets.json',
            '/themes/demo/assets/.hidden.css',
            '/uploads/.htaccess',
        ];

        foreach ($blocked as $requestPath) {
            self::assertNull(StaticAssetServer::resolveFile($this->base, $requestPath), $requestPath);
        }
    }

    public function testPrivateRequestsAreHardBlockedInsteadOfFallingThrough(): void
    {
        foreach ([
            '/.env',
            '/%2eenv',
            '/%252eenv',
            '/config.php',
            '/index.php',
            '/Caddyfile',
            '/composer.json',
            '/runtime/storage/database.sqlite',
            '/themes/demo/theme.json',
            '/plugins/demo/plugin.json',
            '/admin/assets/.secrets.json',
            '/uploads/2026/payload.php.jpg',
        ] as $requestPath) {
            self::assertTrue(
                StaticAssetServer::mustBlockRequest($this->base, $requestPath),
                $requestPath
            );
        }

        foreach (['/', '/admin', '/post/welcome.html'] as $requestPath) {
            self::assertFalse(
                StaticAssetServer::mustBlockRequest($this->base, $requestPath),
                $requestPath
            );
        }
        self::assertFalse(
            StaticAssetServer::mustBlockRequest($this->base, '/admin/assets/css/admin.min.css')
        );
    }

    public function testRejectsSymlinksEscapingTheMatchedPublicDirectory(): void
    {
        $secret = $this->base . '/runtime/storage/imports/ul_posts.json';
        $fileLink = $this->base . '/themes/demo/assets/leak.json';
        $directoryLink = $this->base . '/uploads/escape';

        if (!@symlink($secret, $fileLink) || !@symlink(dirname($secret), $directoryLink)) {
            self::markTestSkipped('The filesystem does not permit symlink fixtures.');
        }

        self::assertNull(StaticAssetServer::resolveFile($this->base, '/themes/demo/assets/leak.json'));
        self::assertNull(StaticAssetServer::resolveFile($this->base, '/uploads/escape/ul_posts.json'));
    }

    public function testRejectsAnAllowedRootThatIsItselfASymlink(): void
    {
        $linkedBase = sys_get_temp_dir() . '/litenote-static-root-link-' . bin2hex(random_bytes(6));
        $this->cleanupPaths[] = $linkedBase;
        mkdir($linkedBase . '/runtime', 0775, true);
        file_put_contents($linkedBase . '/runtime/secret.json', 'secret');

        if (!@symlink($linkedBase . '/runtime', $linkedBase . '/uploads')) {
            self::markTestSkipped('The filesystem does not permit symlink fixtures.');
        }

        self::assertNull(StaticAssetServer::resolveFile($linkedBase, '/uploads/secret.json'));
    }

    private function write(string $relativePath, string $contents): void
    {
        $file = $this->base . '/' . $relativePath;
        $directory = dirname($file);
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        file_put_contents($file, $contents);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isLink() || $item->isFile()) {
                unlink($item->getPathname());
            } else {
                rmdir($item->getPathname());
            }
        }
        rmdir($path);
    }
}
