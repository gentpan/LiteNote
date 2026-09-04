<?php
declare(strict_types=1);

namespace Tests;

use App\Services\ExtensionManifest;
use PHPUnit\Framework\TestCase;

final class ExtensionManifestTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/litenote-extension-manifest-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/demo/assets/previews', 0775, true);
        file_put_contents($this->directory . '/demo/assets/previews/custom.png', 'custom');
        file_put_contents($this->directory . '/demo/preview.png', 'legacy');
        file_put_contents($this->directory . '/demo/screenshot.webp', 'fallback');
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($this->directory);
    }

    public function testDeclaredScreenshotInsideAssetsIsPublic(): void
    {
        self::assertSame(
            '/themes/demo/assets/previews/custom.png',
            ExtensionManifest::screenshotUrl(
                $this->directory,
                '/themes',
                'demo',
                ['screenshot' => 'assets/previews/custom.png']
            )
        );
    }

    public function testNonPublicDeclaredScreenshotFallsBackToCanonicalName(): void
    {
        self::assertSame(
            '/themes/demo/screenshot.webp',
            ExtensionManifest::screenshotUrl(
                $this->directory,
                '/themes',
                'demo',
                ['screenshot' => 'preview.png']
            )
        );
    }

    public function testTraversalOrHiddenScreenshotCannotBePublished(): void
    {
        self::assertSame(
            '/themes/demo/screenshot.webp',
            ExtensionManifest::screenshotUrl(
                $this->directory,
                '/themes',
                'demo',
                ['screenshot' => 'assets/../preview.png']
            )
        );
        self::assertSame(
            '/themes/demo/screenshot.webp',
            ExtensionManifest::screenshotUrl(
                $this->directory,
                '/themes',
                'demo',
                ['screenshot' => 'assets/.private.png']
            )
        );
    }
}
