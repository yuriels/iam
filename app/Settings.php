<?php
declare(strict_types=1);

namespace Iam;

final class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'site_name' => 'Origir IAM',
        'site_url' => '',
        'site_description' => '用户信息与统一身份认证服务。',
        'theme_color' => '#2b46f0',
        'surface_style' => 'glass',
        'registration_open' => '1',
        'invite_code' => '',
        'invite_required' => '0',
        'min_password_length' => '8',
        'session_lifetime_hours' => '24',
        'remember_days' => '30',
        'default_role_id' => '',
        'cookie_domain' => '',
        'allow_password_login' => '1',
        'allow_client_registration' => '0',
        'access_token_ttl' => '3600',
        'refresh_token_days' => '30',
        'auth_code_ttl' => '300',
        'login_max_attempts' => '5',
        'login_lock_minutes' => '15',
        'login_ip_max_attempts' => '20',
        'session_idle_minutes' => '120',
        'new_device_alert' => '1',
        'password_require_mixed' => '1',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = Database::fetchAll('SELECT key, value FROM settings');
            $values = [];
            foreach ($rows as $row) {
                $values[$row['key']] = $row['value'];
            }
            self::$cache = $values;
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        if ($default !== null) {
            return $default;
        }
        return self::DEFAULTS[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        Database::run(
            'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
            [$key, (string) $value]
        );
        self::refresh();
    }

    public static function setMany(array $values): void
    {
        Database::transaction(static function () use ($values): void {
            foreach ($values as $key => $value) {
                Database::run(
                    'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
                    [$key, (string) $value]
                );
            }
        });
        self::refresh();
    }

    public static function refresh(): void
    {
        self::$cache = null;
    }
}
