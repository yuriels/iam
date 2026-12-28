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
        'github_enabled' => '0',
        'github_client_id' => '',
        'github_client_secret' => '',
        'qq_enabled' => '0',
        'qq_app_id' => '',
        'qq_app_key' => '',
        'wechat_enabled' => '0',
        'wechat_app_id' => '',
        'wechat_app_secret' => '',
        'oidc_enabled' => '0',
        'oidc_name' => '统一身份登录',
        'oidc_client_id' => '',
        'oidc_client_secret' => '',
        'oidc_authorize_url' => '',
        'oidc_token_url' => '',
        'oidc_userinfo_url' => '',
        'oidc_scopes' => 'openid profile email',
        'oidc_id_field' => 'sub',
        'oidc_email_field' => 'email',
        'oidc_name_field' => 'name',
        'oidc_avatar_field' => 'picture',
        'update_github_repo' => 'yuriels/iam',
        'update_github_branch' => 'main',
        'update_github_token' => '',
        'update_github_proxy' => '',
        'update_last_commit' => '',
        'update_last_sync_at' => '',
        'update_last_version' => '',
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
