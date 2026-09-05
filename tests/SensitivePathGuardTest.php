<?php
declare(strict_types=1);

use App\Core\SensitivePathGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SensitivePathGuardTest extends TestCase
{
    /**
     * @return list<list<string>>
     */
    public static function blockedPathProvider(): array
    {
        return [
            ['/runtime/storage/database.sqlite'],
            ['/runtime/storage/activity.sqlite'],
            ['/runtime/storage/database.default.sqlite'],
            ['/runtime/storage/.initial-admin-password'],
            ['/runtime/storage/posts/welcome.md'],
            ['/core/app/bootstrap.php'],
            ['/.env'],
            ['/config.php'],
            ['/Caddyfile'],
            ['/composer.json'],
            ['/vendor/autoload.php'],
            ['/tests/bootstrap.php'],
            ['/%72untime/storage/database.sqlite'],
            ['/runtime/../runtime/storage/database.sqlite'],
            ['/uploads/backup.sqlite'],
        ];
    }

    /**
     * @return list<list<string>>
     */
    public static function allowedPathProvider(): array
    {
        return [
            ['/'],
            ['/posts'],
            ['/admin'],
            ['/themes/ember/assets/main.css'],
            ['/plugins/x/assets/front.css'],
            ['/uploads/2026/06/cover.webp'],
            ['/admin/assets/css/admin.css'],
        ];
    }

    #[DataProvider('blockedPathProvider')]
    public function testBlocksSensitivePaths(string $path): void
    {
        $this->assertTrue(SensitivePathGuard::isBlocked($path), $path);
    }

    #[DataProvider('allowedPathProvider')]
    public function testAllowsPublicPaths(string $path): void
    {
        $this->assertFalse(SensitivePathGuard::isBlocked($path), $path);
    }
}
