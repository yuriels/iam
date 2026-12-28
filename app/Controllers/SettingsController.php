<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\Settings;
use Iam\SocialAuthService;
use Iam\Theme;

final class SettingsController
{
    public function index(): void
    {
        Auth::requirePermission('settings.manage', '/app/settings');
        $roles = Database::fetchAll('SELECT id, slug, name FROM roles ORDER BY id');
        render('admin/settings', [
            'pageTitle' => '系统设置 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'settings',
            'topbarTitle' => '系统设置',
            'topbarSubtitle' => '站点信息、注册策略、会话安全、账号绑定与令牌有效期',
            'roles' => $roles,
            'values' => Settings::all(),
            'socialCatalog' => SocialAuthService::catalog(),
            'socialCallbackDomain' => SocialAuthService::callbackDomain(),
            'isHttps' => is_https_request(),
            'basePath' => app_base_path(),
        ], 'layouts/app');
    }

    public function update(): void
    {
        Auth::requirePermission('settings.manage', '/app/settings');
        Csrf::requireValid(false);
        $errors = [];

        $siteName = trim((string) ($_POST['site_name'] ?? ''));
        if ($siteName === '' || mb_strlen($siteName, 'UTF-8') > 40) {
            $errors[] = '站点名称需为 1–40 个字符。';
        }
        $siteDescription = trim((string) ($_POST['site_description'] ?? ''));
        if (mb_strlen($siteDescription, 'UTF-8') > 120) {
            $errors[] = '站点描述不能超过 120 个字符。';
        }
        $themeColorRaw = trim((string) ($_POST['theme_color'] ?? Theme::DEFAULT_COLOR));
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $themeColorRaw) !== 1) {
            $errors[] = '主题色需为 #RRGGBB 格式的十六进制颜色。';
            $themeColor = Theme::DEFAULT_COLOR;
        } else {
            $themeColor = strtolower($themeColorRaw);
        }
        $surfaceStyle = (string) ($_POST['surface_style'] ?? 'glass');
        if (!in_array($surfaceStyle, ['classic', 'glass'], true)) {
            $errors[] = '后台内容区风格无效，请选择经典原版或玻璃质感。';
            $surfaceStyle = 'glass';
        }
        $siteUrl = rtrim(trim((string) ($_POST['site_url'] ?? '')), '/');
        if ($siteUrl === '' || !filter_var($siteUrl, FILTER_VALIDATE_URL)) {
            $errors[] = '站点地址必须是完整的 http:// 或 https:// 地址。';
        } else {
            $parts = parse_url($siteUrl);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = (string) ($parts['host'] ?? '');
            $path = rtrim((string) ($parts['path'] ?? ''), '/');
            if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                $errors[] = '站点地址必须以 http:// 或 https:// 开头。';
            } elseif (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
                $errors[] = '站点地址不能包含查询参数、锚点或账号信息。';
            } elseif ($path !== app_base_path()) {
                $errors[] = '站点地址的路径与当前部署位置不一致。';
            }
        }

        $minLen = filter_var($_POST['min_password_length'] ?? null, FILTER_VALIDATE_INT);
        if ($minLen === false || $minLen < 8 || $minLen > 32) {
            $errors[] = '最小密码长度需为 8–32 之间的整数。';
        }
        $sessionHours = filter_var($_POST['session_lifetime_hours'] ?? null, FILTER_VALIDATE_INT);
        if ($sessionHours === false || $sessionHours < 1 || $sessionHours > 720) {
            $errors[] = '登录会话有效期需为 1–720 小时之间的整数。';
        }
        $rememberDays = filter_var($_POST['remember_days'] ?? null, FILTER_VALIDATE_INT);
        if ($rememberDays === false || $rememberDays < 1 || $rememberDays > 365) {
            $errors[] = '“记住登录”有效期需为 1–365 天之间的整数。';
        }
        $tokenTtl = filter_var($_POST['access_token_ttl'] ?? null, FILTER_VALIDATE_INT);
        if ($tokenTtl === false || $tokenTtl < 300 || $tokenTtl > 86400) {
            $errors[] = '访问令牌默认有效期需为 300–86400 秒之间的整数。';
        }
        $refreshDays = filter_var($_POST['refresh_token_days'] ?? null, FILTER_VALIDATE_INT);
        if ($refreshDays === false || $refreshDays < 1 || $refreshDays > 365) {
            $errors[] = '刷新令牌默认有效期需为 1–365 天之间的整数。';
        }
        $defaultRoleId = (int) ($_POST['default_role_id'] ?? 0);
        if ($defaultRoleId <= 0 || Database::value('SELECT id FROM roles WHERE id = ?', [$defaultRoleId]) === null) {
            $errors[] = '请选择有效的默认注册角色。';
        }
        $inviteRequired = (string) ($_POST['invite_required'] ?? '') === '1';
        $inviteCode = trim((string) ($_POST['invite_code'] ?? ''));
        if ($inviteRequired && $inviteCode === '') {
            $errors[] = '开启邀请码注册时，必须填写邀请码。';
        } elseif ($inviteCode !== '' && (strlen($inviteCode) < 4 || strlen($inviteCode) > 64)) {
            $errors[] = '邀请码长度需为 4–64 个字符（也可以留空表示不启用）。';
        }
        $cookieDomain = trim((string) ($_POST['cookie_domain'] ?? ''));
        if ($cookieDomain !== '' && !preg_match('/^\.?[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/', $cookieDomain)) {
            $errors[] = 'Cookie 作用域需为类似 .example.com 的域名格式，留空表示仅当前域名。';
        }
        $loginMaxAttempts = filter_var($_POST['login_max_attempts'] ?? null, FILTER_VALIDATE_INT);
        if ($loginMaxAttempts === false || $loginMaxAttempts < 3 || $loginMaxAttempts > 20) {
            $errors[] = '账号登录失败上限需为 3–20 之间的整数。';
        }
        $loginLockMinutes = filter_var($_POST['login_lock_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($loginLockMinutes === false || $loginLockMinutes < 1 || $loginLockMinutes > 1440) {
            $errors[] = '登录锁定时长需为 1–1440 分钟之间的整数。';
        }
        $loginIpMaxAttempts = filter_var($_POST['login_ip_max_attempts'] ?? null, FILTER_VALIDATE_INT);
        if ($loginIpMaxAttempts === false || $loginIpMaxAttempts < 5 || $loginIpMaxAttempts > 200) {
            $errors[] = '单 IP 登录失败上限需为 5–200 之间的整数。';
        }
        $sessionIdleMinutes = filter_var($_POST['session_idle_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($sessionIdleMinutes === false || $sessionIdleMinutes < 0 || $sessionIdleMinutes > 1440) {
            $errors[] = '无操作自动退出时间需为 0–1440 分钟之间的整数（0 表示关闭）。';
        }

        // 第三方账号配置：密钥输入框留空时保持原有密钥不变，且绝不回显。
        $secretInput = static function (string $field, string $settingKey): string {
            $posted = trim((string) ($_POST[$field] ?? ''));
            return $posted !== '' ? $posted : trim((string) setting($settingKey, ''));
        };
        $textInput = static fn (string $field): string => trim((string) ($_POST[$field] ?? ''));

        $githubEnabled = (string) ($_POST['github_enabled'] ?? '') === '1';
        $githubClientId = $textInput('github_client_id');
        $githubClientSecret = $secretInput('github_client_secret', 'github_client_secret');
        if (strlen($githubClientId) > 200 || strlen($githubClientSecret) > 500) {
            $errors[] = 'GitHub 应用凭据长度超出限制。';
        }
        if ($githubEnabled && ($githubClientId === '' || $githubClientSecret === '')) {
            $errors[] = '启用 GitHub 登录时，需要填写 Client ID 与 Client Secret。';
        }

        $qqEnabled = (string) ($_POST['qq_enabled'] ?? '') === '1';
        $qqAppId = $textInput('qq_app_id');
        $qqAppKey = $secretInput('qq_app_key', 'qq_app_key');
        if (strlen($qqAppId) > 200 || strlen($qqAppKey) > 500) {
            $errors[] = 'QQ 应用凭据长度超出限制。';
        }
        if ($qqEnabled && ($qqAppId === '' || $qqAppKey === '')) {
            $errors[] = '启用 QQ 登录时，需要填写 App ID 与 App Key。';
        }

        $wechatEnabled = (string) ($_POST['wechat_enabled'] ?? '') === '1';
        $wechatAppId = $textInput('wechat_app_id');
        $wechatAppSecret = $secretInput('wechat_app_secret', 'wechat_app_secret');
        if (strlen($wechatAppId) > 200 || strlen($wechatAppSecret) > 500) {
            $errors[] = '微信应用凭据长度超出限制。';
        }
        if ($wechatEnabled && ($wechatAppId === '' || $wechatAppSecret === '')) {
            $errors[] = '启用微信登录时，需要填写 App ID 与 App Secret。';
        }

        $oidcEnabled = (string) ($_POST['oidc_enabled'] ?? '') === '1';
        $oidcName = $textInput('oidc_name');
        if ($oidcName === '') {
            $oidcName = trim((string) setting('oidc_name', '统一身份登录')) ?: '统一身份登录';
        }
        if (mb_strlen($oidcName, 'UTF-8') > 40) {
            $errors[] = '通用 OIDC 显示名称不能超过 40 个字符。';
        }
        $oidcClientId = $textInput('oidc_client_id');
        $oidcClientSecret = $secretInput('oidc_client_secret', 'oidc_client_secret');
        $oidcAuthorizeUrl = $textInput('oidc_authorize_url');
        $oidcTokenUrl = $textInput('oidc_token_url');
        $oidcUserinfoUrl = $textInput('oidc_userinfo_url');
        $oidcScopes = $textInput('oidc_scopes');
        if ($oidcScopes === '') {
            $oidcScopes = 'openid profile email';
        }
        if (strlen($oidcScopes) > 300) {
            $errors[] = '通用 OIDC 的 Scope 列表过长。';
        }
        $oidcIdField = $textInput('oidc_id_field') ?: 'sub';
        $oidcEmailField = $textInput('oidc_email_field');
        $oidcNameField = $textInput('oidc_name_field');
        $oidcAvatarField = $textInput('oidc_avatar_field');
        foreach ([
            '用户标识字段' => $oidcIdField,
            '邮箱字段' => $oidcEmailField,
            '昵称字段' => $oidcNameField,
            '头像字段' => $oidcAvatarField,
        ] as $fieldLabel => $fieldValue) {
            if ($fieldValue !== '' && !preg_match('/^[A-Za-z0-9_.-]{1,80}$/', $fieldValue)) {
                $errors[] = '通用 OIDC 的' . $fieldLabel . '格式不正确（仅支持字母、数字、点、下划线与连字符）。';
            }
        }
        if ($oidcIdField === '') {
            $oidcIdField = 'sub';
        }
        foreach ([
            '授权地址' => $oidcAuthorizeUrl,
            '令牌地址' => $oidcTokenUrl,
            '用户信息地址' => $oidcUserinfoUrl,
        ] as $urlLabel => $urlValue) {
            if ($urlValue !== '' && !SocialAuthService::isHttpUrl($urlValue)) {
                $errors[] = '通用 OIDC 的' . $urlLabel . '必须是完整的 http:// 或 https:// 地址。';
            }
            if (strlen($urlValue) > 500) {
                $errors[] = '通用 OIDC 的' . $urlLabel . '过长。';
            }
        }
        if ($oidcEnabled) {
            if ($oidcClientId === '' || $oidcClientSecret === '') {
                $errors[] = '启用通用 OIDC 登录时，需要填写 Client ID 与 Client Secret。';
            }
            if ($oidcAuthorizeUrl === '' || $oidcTokenUrl === '' || $oidcUserinfoUrl === '') {
                $errors[] = '启用通用 OIDC 登录时，需要填写授权地址、令牌地址与用户信息地址。';
            }
        }

        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(route_url('/app/settings'));
        }

        $newValues = [
            'site_name' => $siteName,
            'site_description' => $siteDescription,
            'site_url' => $siteUrl,
            'theme_color' => $themeColor,
            'surface_style' => $surfaceStyle,
            'registration_open' => (string) ($_POST['registration_open'] ?? '') === '1' ? '1' : '0',
            'invite_required' => $inviteRequired ? '1' : '0',
            'invite_code' => $inviteCode,
            'min_password_length' => (string) $minLen,
            'session_lifetime_hours' => (string) $sessionHours,
            'remember_days' => (string) $rememberDays,
            'default_role_id' => (string) $defaultRoleId,
            'cookie_domain' => $cookieDomain,
            'access_token_ttl' => (string) $tokenTtl,
            'refresh_token_days' => (string) $refreshDays,
            'login_max_attempts' => (string) $loginMaxAttempts,
            'login_lock_minutes' => (string) $loginLockMinutes,
            'login_ip_max_attempts' => (string) $loginIpMaxAttempts,
            'session_idle_minutes' => (string) $sessionIdleMinutes,
            'new_device_alert' => (string) ($_POST['new_device_alert'] ?? '') === '1' ? '1' : '0',
            'password_require_mixed' => (string) ($_POST['password_require_mixed'] ?? '') === '1' ? '1' : '0',
            'github_enabled' => $githubEnabled ? '1' : '0',
            'github_client_id' => $githubClientId,
            'github_client_secret' => $githubClientSecret,
            'qq_enabled' => $qqEnabled ? '1' : '0',
            'qq_app_id' => $qqAppId,
            'qq_app_key' => $qqAppKey,
            'wechat_enabled' => $wechatEnabled ? '1' : '0',
            'wechat_app_id' => $wechatAppId,
            'wechat_app_secret' => $wechatAppSecret,
            'oidc_enabled' => $oidcEnabled ? '1' : '0',
            'oidc_name' => $oidcName,
            'oidc_client_id' => $oidcClientId,
            'oidc_client_secret' => $oidcClientSecret,
            'oidc_authorize_url' => $oidcAuthorizeUrl,
            'oidc_token_url' => $oidcTokenUrl,
            'oidc_userinfo_url' => $oidcUserinfoUrl,
            'oidc_scopes' => $oidcScopes,
            'oidc_id_field' => $oidcIdField,
            'oidc_email_field' => $oidcEmailField,
            'oidc_name_field' => $oidcNameField,
            'oidc_avatar_field' => $oidcAvatarField,
        ];
        Settings::setMany($newValues);

        // 站点地址变化后同步内置示例应用的授权回调地址。
        $demo = Database::fetch("SELECT * FROM oauth_clients WHERE slug = 'demo'");
        if ($demo) {
            $newRedirect = route_url_with_base($siteUrl, '/demo/callback', [], !empty(config('pretty_urls')));
            Database::run(
                'UPDATE oauth_clients SET redirect_uris = ?, homepage_url = ?, updated_at = ? WHERE id = ?',
                [(string) json_encode([$newRedirect], JSON_UNESCAPED_SLASHES), $siteUrl . '/demo', date('Y-m-d H:i:s'), (int) $demo['id']]
            );
        }

        Audit::log('settings.update', '更新了系统设置', Auth::user(), 'settings', '1', [
            'registration_open' => $newValues['registration_open'],
            'invite_required' => $newValues['invite_required'],
            'min_password_length' => $minLen,
            'theme_color' => $themeColor,
            'surface_style' => $surfaceStyle,
            'login_max_attempts' => $loginMaxAttempts,
            'login_lock_minutes' => $loginLockMinutes,
            'login_ip_max_attempts' => $loginIpMaxAttempts,
            'session_idle_minutes' => $sessionIdleMinutes,
            'new_device_alert' => $newValues['new_device_alert'],
            'password_require_mixed' => $newValues['password_require_mixed'],
            'social_providers' => array_values(array_filter([
                $githubEnabled ? 'github' : '',
                $qqEnabled ? 'qq' : '',
                $wechatEnabled ? 'wechat' : '',
                $oidcEnabled ? 'oidc' : '',
            ])),
        ]);
        flash('success', '系统设置已保存。');
        redirect(route_url('/app/settings'));
    }
}
