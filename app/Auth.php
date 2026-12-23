<?php
declare(strict_types=1);

namespace Iam;

final class Auth
{
    private const REMEMBER_COOKIE = 'iam_remember';

    private static ?array $user = null;
    private static bool $loaded = false;
    private static array $roles = [];
    private static array $permissions = [];
    private static bool $booted = false;

    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
        if (!is_installed()) {
            return;
        }
        $uid = (int) ($_SESSION['iam_uid'] ?? 0);
        if ($uid > 0) {
            $ok = self::validateSession($uid);
            if ($ok) {
                self::load($uid);
                return;
            }
            unset($_SESSION['iam_uid']);
            self::resetCache();
        }
        if (isset($_COOKIE[self::REMEMBER_COOKIE]) && is_string($_COOKIE[self::REMEMBER_COOKIE])) {
            self::attemptRemember();
        }
    }

    private static function validateSession(int $uid): bool
    {
        $hash = self::currentSessionHash();
        $row = Database::fetch('SELECT id, user_id, expires_at, last_seen_at, remember FROM user_sessions WHERE session_hash = ?', [$hash]);
        if (!$row || (int) $row['user_id'] !== $uid || (int) $row['expires_at'] <= time()) {
            if ($row) {
                Database::run('DELETE FROM user_sessions WHERE id = ?', [$row['id']]);
            }
            return false;
        }
        // 无操作自动退出：只作用于普通会话，勾选“记住登录”的会话不受空闲时限影响。
        $idleMinutes = (int) setting('session_idle_minutes', 120);
        if ($idleMinutes > 0 && (int) $row['remember'] !== 1 && time() - (int) $row['last_seen_at'] > $idleMinutes * 60) {
            Database::run('DELETE FROM user_sessions WHERE id = ?', [$row['id']]);
            return false;
        }
        $user = Database::fetch('SELECT id, status FROM users WHERE id = ?', [$uid]);
        if (!$user || ($user['status'] ?? '') !== 'active') {
            Database::run('DELETE FROM user_sessions WHERE id = ?', [$row['id']]);
            return false;
        }
        if (time() - (int) $row['last_seen_at'] > 300) {
            Database::run('UPDATE user_sessions SET last_seen_at = ? WHERE id = ?', [time(), $row['id']]);
        }
        return true;
    }

    private static function attemptRemember(): void
    {
        $raw = (string) $_COOKIE[self::REMEMBER_COOKIE];
        $parts = explode(':', $raw, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            self::clearRememberCookie();
            return;
        }
        [$selector, $validator] = $parts;
        $row = Database::fetch('SELECT * FROM remember_tokens WHERE selector = ?', [$selector]);
        if (!$row || (int) $row['expires_at'] <= time() || !hash_equals((string) $row['validator_hash'], hash('sha256', $validator))) {
            self::clearRememberCookie();
            return;
        }
        $user = Database::fetch('SELECT id, status FROM users WHERE id = ?', [(int) $row['user_id']]);
        if (!$user || ($user['status'] ?? '') !== 'active') {
            Database::run('DELETE FROM remember_tokens WHERE id = ?', [$row['id']]);
            self::clearRememberCookie();
            return;
        }
        Database::run('DELETE FROM remember_tokens WHERE id = ?', [$row['id']]);
        self::login((int) $user['id'], true);
    }

    private static function load(int $uid): void
    {
        $user = Database::fetch(
            'SELECT id, username, email, email_verified, display_name, phone, bio, avatar, status, must_change_password,
                    last_login_at, last_login_ip, login_count, created_at, updated_at
             FROM users WHERE id = ? AND status = ?',
            [$uid, 'active']
        );
        if (!$user) {
            self::$user = null;
            self::$roles = [];
            self::$permissions = [];
            return;
        }
        self::$user = $user;
        self::$roles = Rbac::userRoles($uid);
        self::$permissions = Rbac::userPermissionSlugs($uid);
    }

    public static function resetCache(): void
    {
        self::$loaded = false;
        self::$user = null;
        self::$roles = [];
        self::$permissions = [];
    }

    public static function refresh(): void
    {
        $uid = self::$user ? (int) self::$user['id'] : (int) ($_SESSION['iam_uid'] ?? 0);
        self::resetCache();
        if ($uid > 0) {
            self::load($uid);
            self::$loaded = true;
        }
    }

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $uid = (int) ($_SESSION['iam_uid'] ?? 0);
            if ($uid > 0) {
                self::load($uid);
            }
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : 0;
    }

    /**
     * 管理员是否要求该用户在下次登录后修改密码。
     */
    public static function mustChangePassword(): bool
    {
        $user = self::user();
        return $user !== null && (int) ($user['must_change_password'] ?? 0) === 1;
    }

    public static function roles(): array
    {
        self::user();
        return self::$roles;
    }

    public static function roleSlugs(): array
    {
        return array_map(static fn (array $r): string => (string) $r['slug'], self::roles());
    }

    public static function permissions(): array
    {
        self::user();
        return self::$permissions;
    }

    public static function isSuperAdmin(): bool
    {
        return in_array(Rbac::SUPER_ADMIN, self::roleSlugs(), true);
    }

    public static function can(string $permission): bool
    {
        if (!self::check()) {
            return false;
        }
        if (self::isSuperAdmin()) {
            return true;
        }
        return in_array($permission, self::$permissions, true);
    }

    public static function canAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if (self::can($permission)) {
                return true;
            }
        }
        return false;
    }

    public static function homeUrl(?array $user = null): string
    {
        if (self::can('dashboard.view')) {
            return route_url('/app');
        }
        return route_url('/account');
    }

    public static function currentSessionHash(): string
    {
        return hash('sha256', session_id());
    }

    public static function login(int $userId, bool $remember = false): void
    {
        session_regenerate_id(true);
        $_SESSION['iam_uid'] = $userId;
        self::resetCache();

        $now = time();
        $hours = max(1, (int) setting('session_lifetime_hours', 24));
        $days = max(1, (int) setting('remember_days', 30));
        $expires = $now + ($remember ? $days * 86400 : $hours * 3600);

        Database::run('DELETE FROM user_sessions WHERE session_hash = ?', [self::currentSessionHash()]);
        Database::insert('user_sessions', [
            'user_id' => $userId,
            'session_hash' => self::currentSessionHash(),
            'ip' => client_ip(),
            'user_agent' => user_agent(),
            'remember' => $remember ? 1 : 0,
            'created_at' => $now,
            'last_seen_at' => $now,
            'expires_at' => $expires,
        ]);

        if ($remember) {
            self::clearRememberCookie();
            $selector = bin2hex(random_bytes(9));
            $validator = bin2hex(random_bytes(32));
            Database::insert('remember_tokens', [
                'user_id' => $userId,
                'selector' => $selector,
                'validator_hash' => hash('sha256', $validator),
                'ip' => client_ip(),
                'user_agent' => user_agent(),
                'expires_at' => $now + $days * 86400,
                'created_at' => $now,
            ]);
            self::setRememberCookie($selector . ':' . $validator, $now + $days * 86400);
        } else {
            self::clearRememberCookie();
        }
    }

    private static function setRememberCookie(string $value, int $expires): void
    {
        $params = [
            'expires' => $expires,
            'path' => app_base_path() ?: '/',
            'secure' => is_https_request(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
        $domain = cookie_domain();
        if ($domain !== '') {
            $params['domain'] = $domain;
        }
        setcookie(self::REMEMBER_COOKIE, $value, $params);
        $_COOKIE[self::REMEMBER_COOKIE] = $value;
    }

    private static function clearRememberCookie(): void
    {
        if (isset($_COOKIE[self::REMEMBER_COOKIE]) && is_string($_COOKIE[self::REMEMBER_COOKIE])) {
            $parts = explode(':', $_COOKIE[self::REMEMBER_COOKIE], 2);
            if (count($parts) === 2 && $parts[0] !== '') {
                Database::run('DELETE FROM remember_tokens WHERE selector = ?', [$parts[0]]);
            }
        }
        if (isset($_COOKIE[self::REMEMBER_COOKIE])) {
            $params = [
                'expires' => time() - 3600,
                'path' => app_base_path() ?: '/',
                'secure' => is_https_request(),
                'httponly' => true,
                'samesite' => 'Lax',
            ];
            $domain = cookie_domain();
            if ($domain !== '') {
                $params['domain'] = $domain;
            }
            setcookie(self::REMEMBER_COOKIE, '', $params);
            unset($_COOKIE[self::REMEMBER_COOKIE]);
        }
    }

    public static function logout(): void
    {
        $uid = (int) ($_SESSION['iam_uid'] ?? 0);
        Database::run('DELETE FROM user_sessions WHERE session_hash = ?', [self::currentSessionHash()]);
        self::clearRememberCookie();
        if ($uid > 0) {
            // 退出时同时清理该账号已过期或残留的记住登录凭据。
            Database::run('DELETE FROM remember_tokens WHERE user_id = ? AND expires_at <= ?', [$uid, time()]);
        }
        unset($_SESSION['iam_uid']);
        self::resetCache();
        session_regenerate_id(true);
    }

    public static function revokeOtherSessions(int $userId, ?string $keepHash = null): int
    {
        if ($keepHash !== null) {
            $stmt = Database::run('DELETE FROM user_sessions WHERE user_id = ? AND session_hash != ?', [$userId, $keepHash]);
            Database::run('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
            return $stmt->rowCount();
        }
        $stmt = Database::run('DELETE FROM user_sessions WHERE user_id = ?', [$userId]);
        Database::run('DELETE FROM remember_tokens WHERE user_id = ?', [$userId]);
        return $stmt->rowCount();
    }

    public static function currentSessionRow(): ?array
    {
        return Database::fetch(
            'SELECT s.*, u.username, u.display_name, u.avatar FROM user_sessions s INNER JOIN users u ON u.id = s.user_id WHERE s.session_hash = ?',
            [self::currentSessionHash()]
        );
    }

    public static function requireLogin(?string $returnPath = null, array $returnQuery = []): void
    {
        if (self::check()) {
            return;
        }
        if ($returnPath !== null) {
            $_SESSION['_return_to'] = ['path' => $returnPath, 'query' => $returnQuery];
        }
        flash('info', '请先登录后再继续。');
        redirect(route_url('/login'));
    }

    public static function requirePermission(string $permission, string $returnPath = '/app'): void
    {
        self::requireLogin($returnPath);
        if (self::can($permission)) {
            return;
        }
        http_response_code(403);
        render('errors/403', [
            'pageTitle' => '没有访问权限 · ' . (string) setting('site_name', 'Origir IAM'),
            'permission' => $permission,
        ], 'layouts/app');
        exit;
    }

    public static function pullReturnUrl(?string $fallback = null): string
    {
        $target = $_SESSION['_return_to'] ?? null;
        unset($_SESSION['_return_to']);
        if (is_array($target) && isset($target['path']) && is_string($target['path'])) {
            $query = is_array($target['query'] ?? null) ? $target['query'] : [];
            $path = '/' . ltrim($target['path'], '/');
            if (!str_starts_with($path, '//')) {
                return route_url($path, $query);
            }
        }
        return $fallback ?? self::homeUrl();
    }
}
