<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Config;
use App\Core\Database;
use App\Models\User;
use App\Services\AuthSession;
use App\Services\InitialAdminCredential;
use App\Services\Installer;
use App\Services\SecurityInitializationException;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class InitialAdminCredentialTest extends TestCase
{
    private string $temporaryDirectory;
    private string $databasePath;
    private string $originalDatabasePath;
    private string $originalAppKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabasePath = (string) Config::get('database.sqlite');
        $this->originalAppKey = (string) Config::get('app.key', '');
        $this->temporaryDirectory = sys_get_temp_dir() . '/litenote-initial-admin-' . bin2hex(random_bytes(8));
        $this->databasePath = $this->temporaryDirectory . '/database.sqlite';

        $this->assertTrue(mkdir($this->temporaryDirectory, 0700, true));
        $this->assertTrue(copy(
            dirname(__DIR__) . '/runtime/storage/database.default.sqlite',
            $this->databasePath
        ));

        Config::set('database.sqlite', $this->databasePath);
        Config::set('app.key', 'test-app-key-with-at-least-thirty-two-bytes');
        $_SESSION = [];
        self::resetDatabaseSingleton();
        Installer::ensureUserAuthColumns();
    }

    protected function tearDown(): void
    {
        Config::set('database.sqlite', $this->originalDatabasePath);
        Config::set('app.key', $this->originalAppKey);
        $_SESSION = [];
        self::resetDatabaseSingleton();

        if (isset($this->temporaryDirectory) && is_dir($this->temporaryDirectory)) {
            foreach (new \FilesystemIterator($this->temporaryDirectory) as $item) {
                if ($item->isFile() || $item->isLink()) {
                    @unlink($item->getPathname());
                }
            }
            @rmdir($this->temporaryDirectory);
        }

        parent::tearDown();
    }

    public function testSeedContainsNoKnownAccountAndKeepsDefaultContent(): void
    {
        $seed = new PDO('sqlite:' . dirname(__DIR__) . '/runtime/storage/database.default.sqlite');
        $this->assertSame(0, (int) $seed->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertGreaterThan(0, (int) $seed->query('SELECT COUNT(*) FROM settings')->fetchColumn());
        $this->assertGreaterThan(0, (int) $seed->query('SELECT COUNT(*) FROM posts')->fetchColumn());
        $this->assertSame(
            0,
            (int) $seed->query("SELECT COUNT(*) FROM sqlite_sequence WHERE name = 'users'")->fetchColumn()
        );

        $requiredColumns = [
            'users' => ['email_verified_at', 'verify_token', 'verify_expires_at', 'status'],
            'posts' => ['likes_count', 'allow_comments', 'allow_rss', 'is_private'],
            'comments' => ['x_tweet_id', 'is_author'],
            'talk' => [
                'location_name', 'location_city', 'location_lat', 'location_lng',
                'location_provider', 'location_data', 'weather_label', 'weather_icon',
                'weather_temp', 'weather_code', 'weather_data',
            ],
        ];
        foreach ($requiredColumns as $table => $expected) {
            $actual = $seed->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_COLUMN, 1);
            foreach ($expected as $column) {
                $this->assertContains($column, $actual, "seed 缺少 {$table}.{$column}");
            }
        }
        $this->assertSame(
            1,
            (int) $seed->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'comment_spam_identities'")->fetchColumn()
        );
    }

    public function testFirstBootCreatesStrongRandomAdminCredentialWithPrivateMode(): void
    {
        Installer::ensureDefaultAdmin();

        $user = User::byUsername('admin');
        $this->assertNotNull($user);
        $this->assertSame(1, (int) $user->id, '初始管理员必须保持 id=1，以匹配种子内容的作者引用');
        $this->assertSame(1, (int) $user->status);
        $this->assertTrue($user->isActive());
        $this->assertTrue($user->isEmailVerified());
        $this->assertFalse(password_verify('admin123', (string) $user->password));

        $path = InitialAdminCredential::path();
        $this->assertFileExists($path);
        clearstatcache(true, $path);
        $this->assertSame(0600, fileperms($path) & 0777);

        $record = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $record['version']);
        $this->assertSame(1, $record['user_id']);
        $this->assertSame('admin', $record['username']);
        $this->assertGreaterThanOrEqual(24, strlen((string) $record['password']));
        $this->assertTrue(password_verify((string) $record['password'], (string) $user->password));
        $this->assertSame([], glob($path . '.tmp.*') ?: []);
    }

    public function testCredentialIsNotReplacedWhenAnAccountAlreadyExists(): void
    {
        Installer::ensureDefaultAdmin();
        $path = InitialAdminCredential::path();
        $firstContents = (string) file_get_contents($path);

        Installer::ensureDefaultAdmin();

        $this->assertSame(1, User::count());
        $this->assertSame($firstContents, (string) file_get_contents($path));
    }

    public function testKnownLegacyDefaultAdminIsRotatedWithoutChangingItsIdentity(): void
    {
        $legacyHash = '$2y$12$LEaB9SF99cWAk2jKkNKEXeJK3y.2VnhTQFazeJV4qS2J4ZtRYySXC';
        User::db()->insert('users', [
            'id' => 41,
            'username' => 'renamed-admin',
            'password' => $legacyHash,
            'email' => 'admin@example.com',
            'nickname' => '管理员',
            'role' => 'admin',
            'status' => 1,
        ]);

        Installer::ensureDefaultAdmin();

        $user = User::find(41);
        $this->assertNotNull($user);
        $this->assertSame('renamed-admin', $user->username);
        $this->assertSame(1, User::count());
        $this->assertFalse(password_verify('admin123', (string) $user->password));
        $legacyUser = new User(['id' => 41, 'password' => $legacyHash, 'role' => 'admin']);
        $this->assertNotSame(AuthSession::fingerprint($legacyUser), AuthSession::fingerprint($user));

        $record = json_decode(
            (string) file_get_contents(InitialAdminCredential::path()),
            true,
            16,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame(41, $record['user_id']);
        $this->assertSame('renamed-admin', $record['username']);
        $this->assertTrue(password_verify((string) $record['password'], (string) $user->password));
        $this->assertSame(0600, fileperms(InitialAdminCredential::path()) & 0777);
    }

    public function testExistingUserChosenAdminPasswordIsNeverRotated(): void
    {
        $chosenHash = password_hash('admin123', PASSWORD_DEFAULT);
        User::db()->insert('users', [
            'id' => 1,
            'username' => 'admin',
            'password' => $chosenHash,
            'email' => 'admin@example.com',
            'nickname' => '管理员',
            'role' => 'admin',
            'status' => 1,
        ]);

        Installer::ensureDefaultAdmin();

        $user = User::find(1);
        $this->assertNotNull($user);
        $this->assertSame($chosenHash, $user->password);
        $this->assertFileDoesNotExist(InitialAdminCredential::path());
    }

    public function testAuthenticatedSessionIsBoundToPasswordAndAppKey(): void
    {
        Installer::ensureDefaultAdmin();
        $user = User::find(1);
        $this->assertNotNull($user);

        $_SESSION['admin_user'] = AuthSession::payload($user, 'admin');
        $this->assertSame(1, (int) AuthSession::admin()?->id);

        User::db()->update(
            'users',
            ['password' => password_hash('rotated-password', PASSWORD_DEFAULT)],
            'id = :id',
            [':id' => 1]
        );
        $this->assertNull(AuthSession::admin(), '改密后旧会话必须失效');

        $fresh = User::find(1);
        $this->assertNotNull($fresh);
        $_SESSION['admin_user'] = AuthSession::payload($fresh, 'admin');
        Config::set('app.key', 'a-different-app-key-with-thirty-two-bytes');
        $this->assertNull(AuthSession::admin(), 'APP_KEY 轮换后旧会话必须失效');
    }

    public function testLegacySessionWithoutFingerprintFailsClosed(): void
    {
        Installer::ensureDefaultAdmin();
        $_SESSION['admin_user'] = ['id' => 1, 'role' => 'admin', 'status' => 1];
        $this->assertNull(AuthSession::admin());
    }

    public function testKnownDefaultPasswordProvisioningFailureRaisesFailClosedException(): void
    {
        User::db()->insert('users', [
            'id' => 27,
            'username' => 'migrated-owner',
            'password' => '$2y$12$LEaB9SF99cWAk2jKkNKEXeJK3y.2VnhTQFazeJV4qS2J4ZtRYySXC',
            'email' => 'admin@example.com',
            'nickname' => '管理员',
            'role' => 'admin',
            'status' => 1,
        ]);

        $credentialPath = InitialAdminCredential::path();
        $this->assertTrue(mkdir($credentialPath, 0700));
        try {
            Installer::ensureDefaultAdmin();
            self::fail('凭据无法发布时必须抛出安全初始化异常');
        } catch (SecurityInitializationException $e) {
            self::assertInstanceOf(\RuntimeException::class, $e->getPrevious());
        } finally {
            rmdir($credentialPath);
        }

        $user = User::find(27);
        $this->assertNotNull($user);
        $this->assertTrue(password_verify('admin123', (string) $user->password));
    }

    public function testMultipleKnownDefaultAccountsFailClosed(): void
    {
        $legacyHash = '$2y$12$LEaB9SF99cWAk2jKkNKEXeJK3y.2VnhTQFazeJV4qS2J4ZtRYySXC';
        foreach ([[31, 'owner-one'], [32, 'owner-two']] as [$id, $username]) {
            User::db()->insert('users', [
                'id' => $id,
                'username' => $username,
                'password' => $legacyHash,
                'email' => $username . '@example.com',
                'nickname' => $username,
                'role' => 'admin',
                'status' => 1,
            ]);
        }

        $this->expectException(SecurityInitializationException::class);
        Installer::ensureDefaultAdmin();
    }

    public function testCredentialStateQueryFailureFailsClosed(): void
    {
        Config::set('database.sqlite', $this->temporaryDirectory);
        self::resetDatabaseSingleton();
        try {
            Installer::ensureDefaultAdmin();
            self::fail('管理员凭据状态无法查询时不得继续启动');
        } catch (SecurityInitializationException $e) {
            self::assertNotNull($e->getPrevious());
        } finally {
            Config::set('database.sqlite', $this->databasePath);
            self::resetDatabaseSingleton();
        }
    }

    public function testCredentialProvisioningRejectsAnOuterTransaction(): void
    {
        User::db()->beginTransaction();
        try {
            Installer::ensureDefaultAdmin();
            self::fail('凭据文件与数据库不能安全加入调用者的外层事务');
        } catch (SecurityInitializationException) {
            self::assertTrue(User::db()->pdo()->inTransaction());
        } finally {
            if (User::db()->pdo()->inTransaction()) {
                User::db()->rollBack();
            }
        }
    }

    public function testCredentialRemovalRequiresMatchingInitialAccountAndPassword(): void
    {
        Installer::ensureDefaultAdmin();
        $user = User::byUsername('admin');
        $this->assertNotNull($user);
        $path = InitialAdminCredential::path();

        $otherAdmin = new User([
            'id' => 999,
            'username' => 'admin',
            'password' => $user->password,
            'role' => 'admin',
        ]);
        $this->assertFalse(InitialAdminCredential::removeForUser($otherAdmin));
        $this->assertFileExists($path);

        $this->assertFalse(InitialAdminCredential::removeForUser($user, password_hash('wrong', PASSWORD_DEFAULT)));
        $this->assertFileExists($path);

        $this->assertTrue(InitialAdminCredential::removeForUser($user));
        $this->assertFileDoesNotExist($path);
    }

    public function testPasswordChangeCanRemoveCredentialUsingPreviousHash(): void
    {
        Installer::ensureDefaultAdmin();
        $user = User::byUsername('admin');
        $this->assertNotNull($user);
        $initialHash = (string) $user->password;

        $user->password = password_hash('a-new-secure-password', PASSWORD_DEFAULT);
        $this->assertTrue($user->save());

        $this->assertFalse(InitialAdminCredential::removeForUser($user));
        $this->assertFileExists(InitialAdminCredential::path());
        $this->assertTrue(InitialAdminCredential::removeForUser($user, $initialHash));
        $this->assertFileDoesNotExist(InitialAdminCredential::path());
    }

    private static function resetDatabaseSingleton(): void
    {
        $property = (new ReflectionClass(Database::class))->getProperty('instance');
        $property->setValue(null, null);
    }
}
