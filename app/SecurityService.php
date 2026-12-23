<?php
declare(strict_types=1);

namespace Iam;

/**
 * 登录安全检测与防护：
 * - 记录每次登录尝试（成功 / 失败 / 拦截 / 锁定）
 * - 识别新设备、新 IP、短时间多次失败、同 IP 多账号尝试、近期锁定等风险信号
 * - IP 黑名单管理、账号锁定列表、管理员解锁
 * - 密码强度与弱密码策略
 */
final class SecurityService
{
    public const STATUS_LABELS = [
        'success' => '登录成功',
        'failed' => '密码错误',
        'blocked' => '已拦截',
        'locked' => '已锁定',
    ];

    public const RISK_LABELS = [
        'low' => '正常',
        'medium' => '需关注',
        'high' => '高风险',
    ];

    public const FLAG_LABELS = [
        'new_device' => '新设备登录',
        'new_ip' => '新 IP 地址',
        'recent_failures' => '近期多次失败',
        'ip_multi_account' => '同 IP 多账号尝试',
        'recent_lockout' => '近期曾被锁定',
        'ip_blocked' => 'IP 在黑名单',
        'account_locked' => '账号已锁定',
        'rate_limited' => '触发频率限制',
        'register' => '注册后自动登录',
    ];

    private const COMMON_PASSWORDS = [
        '123456', '12345678', '123456789', '1234567890', 'password', 'password1', 'password123',
        'qwerty', 'qwerty123', 'qwertyuiop', 'abc123', '11111111', '00000000', '88888888', 'abc12345',
        'abcd1234', 'iloveyou', 'admin123', 'admin888', 'welcome1', 'letmein1',
        'p@ssw0rd', 'passw0rd', '1q2w3e4r', '1qaz2wsx', 'zaq12wsx', 'asdfghjk',
        'q1w2e3r4', 'a1234567', 'aa123456', 'test1234', 'changeme', 'secret123',
        'woaini1314', '5201314520', 'admin@123', 'root1234', 'user1234', '123123', '654321',
    ];

    private const SEQUENCES = [
        '0123456789', 'abcdefghijklmnopqrstuvwxyz', 'qwertyuiop', 'asdfghjkl',
        'zxcvbnm', '1qaz2wsx', 'qazwsxedc',
    ];

    public static function loginMaxAttempts(): int
    {
        return max(3, min(20, (int) setting('login_max_attempts', 5)));
    }

    public static function loginLockMinutes(): int
    {
        return max(1, min(1440, (int) setting('login_lock_minutes', 15)));
    }

    public static function loginIpMaxAttempts(): int
    {
        return max(5, min(200, (int) setting('login_ip_max_attempts', 20)));
    }

    public static function deviceHash(string $userAgent): string
    {
        return hash('sha256', trim($userAgent));
    }

    /**
     * @param array{user_id?:int|null,identifier?:string,ip?:string,user_agent?:string,status?:string,risk_level?:string,flags?:array<int,string>,reason?:string} $data
     */
    public static function recordLogin(array $data): void
    {
        try {
            $ua = (string) ($data['user_agent'] ?? '');
            $flags = array_values(array_unique(array_filter(array_map('strval', (array) ($data['flags'] ?? [])))));
            Database::insert('login_records', [
                'user_id' => isset($data['user_id']) && $data['user_id'] !== null ? (int) $data['user_id'] : null,
                'identifier' => mb_substr(trim((string) ($data['identifier'] ?? '')), 0, 190, 'UTF-8'),
                'ip' => mb_substr((string) ($data['ip'] ?? ''), 0, 64, 'UTF-8'),
                'user_agent' => mb_substr($ua, 0, 255, 'UTF-8'),
                'device_hash' => self::deviceHash($ua),
                'status' => in_array((string) ($data['status'] ?? ''), ['success', 'failed', 'blocked', 'locked'], true) ? (string) $data['status'] : 'failed',
                'risk_level' => in_array((string) ($data['risk_level'] ?? ''), ['low', 'medium', 'high'], true) ? (string) $data['risk_level'] : 'low',
                'risk_flags' => implode(',', $flags),
                'reason' => mb_substr((string) ($data['reason'] ?? ''), 0, 200, 'UTF-8'),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            if (random_int(1, 100) === 1) {
                self::cleanup();
            }
        } catch (\Throwable $e) {
            app_log('login record failed', ['message' => $e->getMessage()]);
        }
    }

    /**
     * 在登录成功前评估风险信号。
     *
     * @return array{level:string,flags:array<int,string>}
     */
    public static function detectRisk(array $user, string $identifier, string $ip, string $ua): array
    {
        $uid = (int) $user['id'];
        $lower = strtolower(trim($identifier));
        $deviceHash = self::deviceHash($ua);
        $flags = [];

        $history = (int) Database::value(
            "SELECT COUNT(*) FROM login_records WHERE user_id = ? AND status = 'success'",
            [$uid]
        );
        if ($history > 0) {
            $knownDevice = Database::value(
                "SELECT 1 FROM login_records WHERE user_id = ? AND status = 'success' AND device_hash = ? LIMIT 1",
                [$uid, $deviceHash]
            );
            if ($knownDevice === null) {
                $flags[] = 'new_device';
            }
            $knownIp = Database::value(
                "SELECT 1 FROM login_records WHERE user_id = ? AND status = 'success' AND ip = ? LIMIT 1",
                [$uid, $ip]
            );
            if ($knownIp === null) {
                $flags[] = 'new_ip';
            }
        }

        $since15 = date('Y-m-d H:i:s', time() - 900);
        $recentFailures = (int) Database::value(
            "SELECT COUNT(*) FROM login_records
             WHERE (user_id = ? OR LOWER(identifier) = ?) AND status IN ('failed', 'locked') AND created_at >= ?",
            [$uid, $lower, $since15]
        );
        if ($recentFailures >= 3) {
            $flags[] = 'recent_failures';
        }

        $since24 = date('Y-m-d H:i:s', time() - 86400);
        $ipAccounts = (int) Database::value(
            "SELECT COUNT(DISTINCT LOWER(identifier)) FROM login_records
             WHERE ip = ? AND status = 'failed' AND identifier != '' AND created_at >= ?",
            [$ip, $since24]
        );
        if ($ipAccounts >= 5) {
            $flags[] = 'ip_multi_account';
        }

        $recentLockout = (int) Database::value(
            "SELECT COUNT(*) FROM login_records
             WHERE (user_id = ? OR LOWER(identifier) = ?) AND status = 'locked' AND created_at >= ?",
            [$uid, $lower, $since24]
        );
        if ($recentLockout > 0) {
            $flags[] = 'recent_lockout';
        }

        $level = 'low';
        if (in_array('ip_multi_account', $flags, true)
            || in_array('recent_lockout', $flags, true)
            || $recentFailures >= self::loginMaxAttempts()
        ) {
            $level = 'high';
        } elseif ($flags !== []) {
            $level = 'medium';
        }

        return ['level' => $level, 'flags' => array_values(array_unique($flags))];
    }

    /**
     * @return array<int,string>
     */
    public static function flagsFromString(string $flags): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $flags)), static fn (string $f): bool => $f !== ''));
    }

    /**
     * @param array<int,string> $flags
     * @return array<int,string>
     */
    public static function flagLabels(array $flags): array
    {
        return array_map(static fn (string $flag): string => self::FLAG_LABELS[$flag] ?? $flag, $flags);
    }

    public static function riskLabel(string $level): string
    {
        return self::RISK_LABELS[$level] ?? $level;
    }

    public static function riskTone(string $level): string
    {
        return match ($level) {
            'high' => 'danger',
            'medium' => 'accent',
            default => 'ok',
        };
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    public static function blockedForIp(string $ip): ?array
    {
        if ($ip === '') {
            return null;
        }
        $row = Database::fetch('SELECT * FROM blocked_ips WHERE ip = ? AND expires_at > ?', [$ip, time()]);
        return $row ?: null;
    }

    public static function blockIp(string $ip, int $minutes, string $reason, string $by = ''): void
    {
        $now = time();
        Database::run(
            'INSERT INTO blocked_ips (ip, reason, expires_at, created_by, created_at) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(ip) DO UPDATE SET reason = excluded.reason, expires_at = excluded.expires_at,
                 created_by = excluded.created_by, created_at = excluded.created_at',
            [$ip, mb_substr(trim($reason), 0, 200, 'UTF-8'), $now + max(1, $minutes) * 60, $by, $now]
        );
    }

    public static function unblockIp(int $id): bool
    {
        return Database::run('DELETE FROM blocked_ips WHERE id = ?', [$id])->rowCount() > 0;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function activeBlocks(): array
    {
        return Database::fetchAll('SELECT * FROM blocked_ips WHERE expires_at > ? ORDER BY expires_at ASC', [time()]);
    }

    /**
     * 当前处于登录锁定状态的账号（来自限流桶 login:acct:<id>）。
     *
     * @return array<int,array<string,mixed>>
     */
    public static function lockedAccounts(): array
    {
        $max = self::loginMaxAttempts();
        $now = time();
        $rows = Database::fetchAll(
            "SELECT bucket, hits, reset_at FROM rate_limits WHERE bucket LIKE 'login:acct:%' AND reset_at > ? ORDER BY reset_at ASC",
            [$now]
        );
        $locked = [];
        foreach ($rows as $row) {
            if ((int) $row['hits'] < $max) {
                continue;
            }
            $uid = (int) substr((string) $row['bucket'], strlen('login:acct:'));
            if ($uid <= 0) {
                continue;
            }
            $user = Database::fetch('SELECT id, username, display_name, email, status FROM users WHERE id = ?', [$uid]);
            if (!$user) {
                continue;
            }
            $locked[] = [
                'user_id' => $uid,
                'username' => (string) $user['username'],
                'display_name' => (string) $user['display_name'],
                'email' => (string) $user['email'],
                'hits' => (int) $row['hits'],
                'reset_at' => (int) $row['reset_at'],
                'retry_minutes' => max(1, (int) ceil(((int) $row['reset_at'] - $now) / 60)),
            ];
        }
        return $locked;
    }

    /**
     * 解除账号级与账号+IP 级登录限制桶，并记录一条人工解锁标记供安全页展示。
     */
    public static function unlockAccount(int $userId): bool
    {
        $user = Database::fetch('SELECT id, username, email FROM users WHERE id = ?', [$userId]);
        if (!$user) {
            return false;
        }
        Database::run('DELETE FROM rate_limits WHERE bucket = ?', ['login:acct:' . $userId]);
        foreach ([(string) $user['username'], (string) $user['email']] as $identifier) {
            $lower = strtolower($identifier);
            if ($lower === '') {
                continue;
            }
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $lower);
            Database::run("DELETE FROM rate_limits WHERE bucket LIKE ? ESCAPE '!'", ['login:%:' . $escaped]);
        }
        return true;
    }

    /**
     * 清除某个 IP 的登录失败计数（不解除黑名单，黑名单需单独解封）。
     */
    public static function clearIpRateLimit(string $ip): void
    {
        Database::run('DELETE FROM rate_limits WHERE bucket = ?', ['login:ip:' . $ip]);
        Database::run("DELETE FROM rate_limits WHERE bucket LIKE ?", ['login:' . $ip . ':%']);
    }

    /**
     * @return array<string,mixed>
     */
    public static function summary(): array
    {
        $now = time();
        $since24 = date('Y-m-d H:i:s', $now - 86400);
        $locked = self::lockedAccounts();
        $blocks = self::activeBlocks();
        $counts = Database::fetch(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END) AS success,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
                    SUM(CASE WHEN status IN ('blocked', 'locked') THEN 1 ELSE 0 END) AS blocked,
                    SUM(CASE WHEN risk_level IN ('medium', 'high') THEN 1 ELSE 0 END) AS suspicious,
                    SUM(CASE WHEN risk_level = 'high' THEN 1 ELSE 0 END) AS high
             FROM login_records WHERE created_at >= ?",
            [$since24]
        ) ?: [];
        $topIps = Database::fetchAll(
            "SELECT ip, COUNT(*) AS total, COUNT(DISTINCT LOWER(identifier)) AS accounts, MAX(created_at) AS last_at
             FROM login_records
             WHERE status IN ('failed', 'locked', 'blocked') AND ip != '' AND created_at >= ?
             GROUP BY ip ORDER BY total DESC LIMIT 6",
            [$since24]
        );
        return [
            'total_24' => (int) ($counts['total'] ?? 0),
            'success_24' => (int) ($counts['success'] ?? 0),
            'failed_24' => (int) ($counts['failed'] ?? 0),
            'blocked_24' => (int) ($counts['blocked'] ?? 0),
            'suspicious_24' => (int) ($counts['suspicious'] ?? 0),
            'high_24' => (int) ($counts['high'] ?? 0),
            'locked_count' => count($locked),
            'blocked_ips' => count($blocks),
            'top_ips' => $topIps,
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public static function recentForUser(int $userId, int $limit = 8): array
    {
        $limit = max(1, min(50, $limit));
        return Database::fetchAll(
            'SELECT * FROM login_records WHERE user_id = ? ORDER BY id DESC LIMIT ' . $limit,
            [$userId]
        );
    }

    public static function cleanup(): void
    {
        try {
            $now = time();
            Database::run('DELETE FROM blocked_ips WHERE expires_at <= ?', [$now]);
            Database::run('DELETE FROM login_records WHERE created_at < ?', [date('Y-m-d H:i:s', $now - 90 * 86400)]);
        } catch (\Throwable $e) {
            app_log('security cleanup failed', ['message' => $e->getMessage()]);
        }
    }

    /**
     * 密码策略校验（长度由调用方单独检查）。
     *
     * @param array{username?:string,email?:string} $context
     * @return array<int,string>
     */
    public static function passwordIssues(string $password, array $context = [], bool $requireMixed = true): array
    {
        $issues = [];
        $lower = strtolower($password);
        if ($lower === '') {
            return ['密码不能为空。'];
        }
        $isCommon = in_array($lower, self::COMMON_PASSWORDS, true);
        if (!$isCommon) {
            // 常见密码前后追加符号或数字（如 password123!）同样视为弱密码。
            $compact = (string) preg_replace('/[^a-z0-9]/', '', $lower);
            foreach (self::COMMON_PASSWORDS as $common) {
                if (strlen($common) >= 6 && (str_contains($lower, $common) || str_contains($compact, $common))) {
                    $isCommon = true;
                    break;
                }
            }
        }
        if ($isCommon) {
            $issues[] = '该密码过于常见，容易被猜中，请换一个更复杂的密码。';
        }
        if (preg_match('/^(.)\1+$/u', $password) === 1) {
            $issues[] = '密码不能全部由相同字符组成。';
        }
        $hasSequence = preg_match('/(0123|1234|2345|3456|4567|5678|6789|abcd|bcde|cdef|qwer|asdf|zxcv)/i', $password) === 1;
        if (!$hasSequence) {
            foreach (self::SEQUENCES as $sequence) {
                if (str_contains($lower, $sequence) || str_contains($lower, strrev($sequence))) {
                    $hasSequence = true;
                    break;
                }
            }
        }
        if ($hasSequence) {
            $issues[] = '密码不能包含连续数字、字母或常见键盘序列。';
        }
        $username = strtolower(trim((string) ($context['username'] ?? '')));
        if (strlen($username) >= 3 && str_contains($lower, $username)) {
            $issues[] = '密码不能包含用户名。';
        }
        $email = strtolower(trim((string) ($context['email'] ?? '')));
        $at = strpos($email, '@');
        if ($at !== false) {
            $local = substr($email, 0, $at);
            if (strlen($local) >= 3 && str_contains($lower, $local)) {
                $issues[] = '密码不能包含邮箱地址。';
            }
        }
        if ($requireMixed) {
            $classes = 0;
            $classes += preg_match('/[a-z]/', $password) === 1 ? 1 : 0;
            $classes += preg_match('/[A-Z]/', $password) === 1 ? 1 : 0;
            $classes += preg_match('/[0-9]/', $password) === 1 ? 1 : 0;
            $classes += preg_match('/[^A-Za-z0-9]/', $password) === 1 ? 1 : 0;
            if ($classes < 3) {
                $issues[] = '密码需包含大写字母、小写字母、数字、符号中的至少 3 类。';
            }
        }
        return array_values(array_unique($issues));
    }
}
