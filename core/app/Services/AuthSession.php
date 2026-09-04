<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Session;
use App\Models\User;

/**
 * Creates and validates password-version-bound login sessions.
 *
 * Missing fingerprints fail closed. This intentionally signs users out once
 * when upgrading from versions that did not bind sessions to account state.
 */
final class AuthSession
{
    /** @return array{id:mixed,username:mixed,nickname:mixed,role:string,status:int,auth_fingerprint:string} */
    public static function payload(User $user, ?string $role = null): array
    {
        $effectiveRole = $role ?? ($user->isAdmin() ? 'admin' : 'reader');

        return [
            'id' => $user->id,
            'username' => $user->username,
            'nickname' => $user->nickname,
            'role' => $effectiveRole,
            'status' => isset($user->status) ? (int) $user->status : 1,
            'auth_fingerprint' => self::fingerprint($user),
        ];
    }

    public static function fingerprint(User $user): string
    {
        $key = (string) Config::get('app.key', '');
        $message = 'litenote-auth-session:v1|' . (int) $user->id . '|' . (string) $user->password;
        return hash_hmac('sha256', $message, $key);
    }

    public static function user(): ?User
    {
        $session = Session::get('admin_user');
        if (!is_array($session)) {
            return null;
        }

        $id = (int) ($session['id'] ?? 0);
        $fingerprint = (string) ($session['auth_fingerprint'] ?? '');
        if ($id <= 0 || $fingerprint === '') {
            return null;
        }

        $user = User::find($id);
        if ($user === null || !$user->isActive()) {
            return null;
        }

        $databaseRole = $user->isAdmin() ? 'admin' : 'reader';
        $sessionRole = (string) ($session['role'] ?? '');
        if ($sessionRole !== $databaseRole) {
            return null;
        }
        if (!$user->isAdmin() && (!$user->isReader() || !$user->isEmailVerified())) {
            return null;
        }
        if (!hash_equals(self::fingerprint($user), $fingerprint)) {
            return null;
        }

        return $user;
    }

    public static function admin(): ?User
    {
        $user = self::user();
        return $user !== null && $user->isAdmin() ? $user : null;
    }
}
