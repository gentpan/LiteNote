<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Models\User;

/**
 * 管理首次启动时生成的一次性管理员凭据。
 *
 * 文件只在初始密码仍属于同一个管理员账号时才会被删除，避免误删管理员
 * 手工放置的同名文件。文件内容使用 JSON，既便于人工读取，也能可靠校验。
 */
final class InitialAdminCredential
{
    private const FILE_NAME = '.initial-admin-password';

    public static function path(): string
    {
        return dirname((string) Config::get('database.sqlite')) . '/' . self::FILE_NAME;
    }

    public static function write(User $user, string $password): void
    {
        $userId = (int) $user->id;
        $username = trim((string) $user->username);
        if (!$user->isAdmin() || $userId <= 0 || $username === '' || $password === '') {
            throw new \InvalidArgumentException('无法为无效的初始管理员写入凭据');
        }

        $payload = json_encode([
            'version'    => 1,
            'user_id'    => $userId,
            'username'   => $username,
            'password'   => $password,
            'created_at' => date(DATE_ATOM),
            'notice'     => '此文件仅供首次登录使用；成功登录或修改密码后会自动删除。',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        self::atomicWrite(self::path(), $payload . "\n");
    }

    /**
     * 删除与给定管理员及密码哈希严格匹配的初始凭据。
     *
     * $passwordHash 可传入改密前保存的哈希；不传时使用模型当前的密码哈希。
     */
    public static function removeForUser(User $user, ?string $passwordHash = null): bool
    {
        if (!$user->isAdmin()) {
            return false;
        }

        $path = self::path();
        if (!is_file($path) || is_link($path)) {
            return false;
        }

        $before = @lstat($path);
        $contents = @file_get_contents($path);
        if ($before === false || $contents === false) {
            return false;
        }

        $record = self::decode($contents);
        if ($record === null) {
            return false;
        }

        $userId = (int) $user->id;
        if ($record['user_id'] !== null && $record['user_id'] !== $userId) {
            return false;
        }
        if (!hash_equals($record['username'], (string) $user->username)) {
            return false;
        }

        $hash = $passwordHash ?? (string) $user->password;
        if ($hash === '' || !password_verify($record['password'], $hash)) {
            return false;
        }

        // 确认校验后路径仍指向同一个文件，避免在校验与删除之间误删替换文件。
        clearstatcache(true, $path);
        $after = @lstat($path);
        if ($after === false
            || (int) ($before['dev'] ?? -1) !== (int) ($after['dev'] ?? -2)
            || (int) ($before['ino'] ?? -1) !== (int) ($after['ino'] ?? -2)
        ) {
            return false;
        }

        if (!@unlink($path)) {
            error_log('LiteNote: 无法删除已使用的初始管理员凭据文件 ' . $path);
            return false;
        }

        return true;
    }

    /**
     * @return array{user_id:?int, username:string, password:string}|null
     */
    private static function decode(string $contents): ?array
    {
        try {
            $data = json_decode($contents, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }

        if (is_array($data)) {
            $userId = filter_var($data['user_id'] ?? null, FILTER_VALIDATE_INT);
            $username = trim((string) ($data['username'] ?? ''));
            $password = (string) ($data['password'] ?? '');
            if ($userId !== false && $userId > 0 && $username !== '' && $password !== '') {
                return [
                    'user_id' => $userId,
                    'username' => $username,
                    'password' => $password,
                ];
            }
        }

        // 兼容早期版本写出的中文纯文本凭据；仍需密码哈希匹配才会删除。
        if (preg_match('/^用户名:\s*(\S+)\s*$/mu', $contents, $usernameMatch)
            && preg_match('/^密码:\s*(\S+)\s*$/mu', $contents, $passwordMatch)
        ) {
            return [
                'user_id' => null,
                'username' => $usernameMatch[1],
                'password' => $passwordMatch[1],
            ];
        }

        return null;
    }

    private static function atomicWrite(string $path, string $contents): void
    {
        $directory = dirname($path);
        if (!is_dir($directory)) {
            throw new \RuntimeException('初始管理员凭据目录不存在: ' . $directory);
        }

        $temporary = $path . '.tmp.' . bin2hex(random_bytes(8));
        $handle = @fopen($temporary, 'x+b');
        if ($handle === false) {
            throw new \RuntimeException('无法创建初始管理员凭据临时文件');
        }

        try {
            if (!@chmod($temporary, 0600)) {
                throw new \RuntimeException('无法设置初始管理员凭据权限');
            }

            $length = strlen($contents);
            $written = 0;
            while ($written < $length) {
                $bytes = fwrite($handle, substr($contents, $written));
                if ($bytes === false || $bytes === 0) {
                    throw new \RuntimeException('无法完整写入初始管理员凭据');
                }
                $written += $bytes;
            }

            if (!fflush($handle)) {
                throw new \RuntimeException('无法刷新初始管理员凭据');
            }
            if (function_exists('fsync') && !fsync($handle)) {
                throw new \RuntimeException('无法同步初始管理员凭据');
            }
            if (!fclose($handle)) {
                throw new \RuntimeException('无法关闭初始管理员凭据');
            }
            $handle = null;

            if (!@rename($temporary, $path)) {
                throw new \RuntimeException('无法发布初始管理员凭据');
            }
            if (!@chmod($path, 0600)) {
                @unlink($path);
                throw new \RuntimeException('无法保护初始管理员凭据权限');
            }

            clearstatcache(true, $path);
            $mode = @fileperms($path);
            if ($mode === false || ($mode & 0777) !== 0600) {
                @unlink($path);
                throw new \RuntimeException('初始管理员凭据权限不是 0600');
            }

            // The password hash is committed only after this method returns.
            // Persist the renamed directory entry first so a sudden power loss
            // cannot leave the database committed without a retrievable secret.
            if (function_exists('fsync') && DIRECTORY_SEPARATOR === '/') {
                $directoryHandle = @fopen($directory, 'r');
                if ($directoryHandle === false) {
                    @unlink($path);
                    throw new \RuntimeException('无法打开初始管理员凭据目录进行同步');
                }
                try {
                    if (!fsync($directoryHandle)) {
                        @unlink($path);
                        throw new \RuntimeException('无法同步初始管理员凭据目录');
                    }
                } finally {
                    fclose($directoryHandle);
                }
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporary) || is_link($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
