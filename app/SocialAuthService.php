<?php
declare(strict_types=1);

namespace Iam;

use RuntimeException;

/**
 * 第三方账号（GitHub / QQ / 微信 / 通用 OIDC）授权、绑定与登录。
 * 仅保存第三方身份标识与公开资料，不保存第三方的 access_token。
 */
final class SocialAuthService
{
    public const PROVIDERS = [
        'github' => [
            'label' => 'GitHub',
            'icon' => 'github',
            'color' => '#24292f',
            'hint' => '在 GitHub → Settings → Developer settings → OAuth Apps 创建应用，回调地址填写下方地址。',
        ],
        'qq' => [
            'label' => 'QQ',
            'icon' => 'qq',
            'color' => '#12b7f5',
            'hint' => '在 QQ 互联创建网站应用，App ID 与 App Key 分别对应 Client ID 与 Client Secret。',
        ],
        'wechat' => [
            'label' => '微信',
            'icon' => 'wechat',
            'color' => '#07c160',
            'hint' => '在微信开放平台创建网站应用；微信要求配置“授权回调域”（仅域名，不含协议和路径）。',
        ],
        'oidc' => [
            'label' => '通用 OIDC',
            'icon' => 'globe',
            'color' => '#2b46f0',
            'hint' => '连接任意支持授权码模式的 OAuth 2.0 / OIDC 服务，UserInfo 需返回唯一用户标识。',
        ],
    ];

    private const STATE_KEY = '_social_oauth_states';
    private const STATE_TTL = 600;

    public static function hasProvider(string $provider): bool
    {
        return isset(self::PROVIDERS[$provider]);
    }

    public static function providerLabel(string $provider): string
    {
        if ($provider === 'oidc') {
            $name = trim((string) setting('oidc_name', ''));
            if ($name !== '') {
                return $name;
            }
        }
        return (string) (self::PROVIDERS[$provider]['label'] ?? $provider);
    }

    public static function providerIcon(string $provider): string
    {
        return (string) (self::PROVIDERS[$provider]['icon'] ?? 'link');
    }

    public static function providerColor(string $provider): string
    {
        return (string) (self::PROVIDERS[$provider]['color'] ?? '#2b46f0');
    }

    public static function callbackUrl(string $provider): string
    {
        return route_url('/auth/social/' . $provider . '/callback');
    }

    public static function callbackDomain(): string
    {
        return (string) (parse_url(base_url(), PHP_URL_HOST) ?? '');
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function catalog(): array
    {
        $out = [];
        foreach (self::PROVIDERS as $key => $meta) {
            $out[$key] = array_merge($meta, [
                'key' => $key,
                'label' => self::providerLabel($key),
                'enabled' => self::isEnabled($key),
                'callback_url' => self::callbackUrl($key),
            ]);
        }
        return $out;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public static function enabledProviders(): array
    {
        return array_filter(self::catalog(), static fn (array $meta): bool => (bool) $meta['enabled']);
    }

    /**
     * @return array<string,string>
     */
    public static function config(string $provider): array
    {
        return match ($provider) {
            'github' => [
                'client_id' => trim((string) setting('github_client_id', '')),
                'client_secret' => trim((string) setting('github_client_secret', '')),
            ],
            'qq' => [
                'client_id' => trim((string) setting('qq_app_id', '')),
                'client_secret' => trim((string) setting('qq_app_key', '')),
            ],
            'wechat' => [
                'client_id' => trim((string) setting('wechat_app_id', '')),
                'client_secret' => trim((string) setting('wechat_app_secret', '')),
            ],
            'oidc' => [
                'name' => self::providerLabel('oidc'),
                'client_id' => trim((string) setting('oidc_client_id', '')),
                'client_secret' => trim((string) setting('oidc_client_secret', '')),
                'authorize_url' => trim((string) setting('oidc_authorize_url', '')),
                'token_url' => trim((string) setting('oidc_token_url', '')),
                'userinfo_url' => trim((string) setting('oidc_userinfo_url', '')),
                'scopes' => trim((string) setting('oidc_scopes', 'openid profile email')) ?: 'openid profile email',
                'id_field' => trim((string) setting('oidc_id_field', 'sub')) ?: 'sub',
                'email_field' => trim((string) setting('oidc_email_field', 'email')),
                'name_field' => trim((string) setting('oidc_name_field', 'name')),
                'avatar_field' => trim((string) setting('oidc_avatar_field', 'picture')),
            ],
            default => [],
        };
    }

    public static function isEnabled(string $provider): bool
    {
        if (!self::hasProvider($provider) || !setting_on($provider . '_enabled')) {
            return false;
        }
        $cfg = self::config($provider);
        if ($cfg['client_id'] === '' || $cfg['client_secret'] === '') {
            return false;
        }
        if ($provider === 'oidc') {
            foreach (['authorize_url', 'token_url', 'userinfo_url'] as $key) {
                if (!self::isHttpUrl((string) ($cfg[$key] ?? ''))) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function isHttpUrl(string $url): bool
    {
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string) (parse_url($url, PHP_URL_SCHEME) ?? ''));
        return in_array($scheme, ['http', 'https'], true) && (string) (parse_url($url, PHP_URL_HOST) ?? '') !== '';
    }

    // ---------- OAuth state ----------

    public static function createState(string $provider, string $mode, ?int $userId = null): string
    {
        $states = is_array($_SESSION[self::STATE_KEY] ?? null) ? $_SESSION[self::STATE_KEY] : [];
        $now = time();
        foreach ($states as $key => $item) {
            if (!is_array($item) || $now - (int) ($item['created_at'] ?? 0) > self::STATE_TTL) {
                unset($states[$key]);
            }
        }
        $state = bin2hex(random_bytes(16));
        $states[$state] = [
            'provider' => $provider,
            'mode' => $mode,
            'user_id' => $userId,
            'created_at' => $now,
        ];
        while (count($states) > 10) {
            array_shift($states);
        }
        $_SESSION[self::STATE_KEY] = $states;
        return $state;
    }

    public static function consumeState(string $state, string $provider): ?array
    {
        $states = is_array($_SESSION[self::STATE_KEY] ?? null) ? $_SESSION[self::STATE_KEY] : [];
        $entry = $states[$state] ?? null;
        unset($states[$state]);
        $_SESSION[self::STATE_KEY] = $states;
        if (!is_array($entry) || !preg_match('/^[a-f0-9]{32}$/', $state)) {
            return null;
        }
        if ((string) ($entry['provider'] ?? '') !== $provider) {
            return null;
        }
        if (time() - (int) ($entry['created_at'] ?? 0) > self::STATE_TTL) {
            return null;
        }
        return $entry;
    }

    public static function authorizeUrl(string $provider, string $state): string
    {
        $cfg = self::config($provider);
        $redirectUri = self::callbackUrl($provider);

        return match ($provider) {
            'github' => 'https://github.com/login/oauth/authorize?' . http_build_query([
                'client_id' => $cfg['client_id'],
                'redirect_uri' => $redirectUri,
                'scope' => 'read:user user:email',
                'state' => $state,
                'allow_signup' => 'true',
            ], '', '&', PHP_QUERY_RFC3986),
            'qq' => 'https://graph.qq.com/oauth2.0/authorize?' . http_build_query([
                'response_type' => 'code',
                'client_id' => $cfg['client_id'],
                'redirect_uri' => $redirectUri,
                'state' => $state,
                'scope' => 'get_user_info',
            ], '', '&', PHP_QUERY_RFC3986),
            'wechat' => 'https://open.weixin.qq.com/connect/qrconnect?' . http_build_query([
                'appid' => $cfg['client_id'],
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'snsapi_login',
                'state' => $state,
            ], '', '&', PHP_QUERY_RFC3986) . '#wechat_redirect',
            'oidc' => OAuthService::appendQuery($cfg['authorize_url'], [
                'response_type' => 'code',
                'client_id' => $cfg['client_id'],
                'redirect_uri' => $redirectUri,
                'scope' => $cfg['scopes'],
                'state' => $state,
            ]),
            default => throw new RuntimeException('不支持的第三方登录方式。'),
        };
    }

    // ---------- 绑定数据 ----------

    public static function bindingsForUser(int $userId): array
    {
        $rows = Database::fetchAll('SELECT * FROM social_accounts WHERE user_id = ? ORDER BY id ASC', [$userId]);
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['provider']] = $row;
        }
        return $out;
    }

    public static function bindingForUser(int $userId, string $provider): ?array
    {
        return Database::fetch('SELECT * FROM social_accounts WHERE user_id = ? AND provider = ?', [$userId, $provider]);
    }

    public static function findIdentity(string $provider, string $subject): ?array
    {
        return Database::fetch(
            'SELECT * FROM social_accounts WHERE provider = ? AND provider_user_id = ?',
            [$provider, $subject]
        );
    }

    /**
     * @param array{id:string,email?:string,nickname?:string,avatar?:string,union_id?:string} $profile
     */
    public static function bind(int $userId, string $provider, array $profile): array
    {
        $label = self::providerLabel($provider);
        $normalized = self::normalizeProfile($profile);
        $subject = $normalized['id'];
        if ($subject === '') {
            throw new RuntimeException($label . ' 未返回有效的用户标识。');
        }
        $now = date('Y-m-d H:i:s');

        $existingSubject = self::findIdentity($provider, $subject);
        if ($existingSubject !== null) {
            if ((int) $existingSubject['user_id'] !== $userId) {
                throw new RuntimeException('该 ' . $label . ' 账号已绑定到其他用户，无法重复绑定。');
            }
            self::updateProfileRow((int) $existingSubject['id'], $normalized);
            return ['binding' => self::bindingForUser($userId, $provider) ?? $existingSubject, 'updated' => true];
        }

        $existingUser = self::bindingForUser($userId, $provider);
        if ($existingUser !== null) {
            throw new RuntimeException('当前账号已绑定其他 ' . $label . ' 账号，请先解绑后再绑定。');
        }

        try {
            $id = Database::insert('social_accounts', [
                'user_id' => $userId,
                'provider' => $provider,
                'provider_user_id' => $normalized['id'],
                'union_id' => $normalized['union_id'],
                'email' => $normalized['email'],
                'nickname' => $normalized['nickname'],
                'avatar_url' => $normalized['avatar'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $e) {
            app_log('social bind failed', ['provider' => $provider, 'error' => $e->getMessage()]);
            throw new RuntimeException('绑定失败，该 ' . $label . ' 账号可能已被其他用户绑定。');
        }
        $binding = Database::fetch('SELECT * FROM social_accounts WHERE id = ?', [$id]);
        if ($binding === null) {
            throw new RuntimeException('绑定失败，请稍后重试。');
        }
        return ['binding' => $binding, 'updated' => false];
    }

    public static function unlink(int $userId, string $provider): bool
    {
        $binding = self::bindingForUser($userId, $provider);
        if ($binding === null) {
            return false;
        }
        Database::run('DELETE FROM social_accounts WHERE id = ?', [(int) $binding['id']]);
        return true;
    }

    public static function touchBinding(array $binding, array $profile): void
    {
        $normalized = self::normalizeProfile($profile);
        if ($normalized['id'] !== '') {
            self::updateProfileRow((int) $binding['id'], $normalized);
        }
    }

    private static function updateProfileRow(int $id, array $profile): void
    {
        Database::run(
            'UPDATE social_accounts SET union_id = ?, email = ?, nickname = ?, avatar_url = ?, updated_at = ? WHERE id = ?',
            [
                $profile['union_id'],
                $profile['email'],
                $profile['nickname'],
                $profile['avatar'],
                date('Y-m-d H:i:s'),
                $id,
            ]
        );
    }

    /**
     * @return array{id:string,email:string,nickname:string,avatar:string,union_id:string}
     */
    private static function normalizeProfile(array $profile): array
    {
        return [
            'id' => mb_substr(trim((string) ($profile['id'] ?? '')), 0, 190, 'UTF-8'),
            'email' => mb_substr(strtolower(trim((string) ($profile['email'] ?? ''))), 0, 190, 'UTF-8'),
            'nickname' => mb_substr(trim((string) ($profile['nickname'] ?? '')), 0, 100, 'UTF-8'),
            'avatar' => mb_substr(trim((string) ($profile['avatar'] ?? '')), 0, 500, 'UTF-8'),
            'union_id' => mb_substr(trim((string) ($profile['union_id'] ?? '')), 0, 190, 'UTF-8'),
        ];
    }

    // ---------- 授权码换取资料 ----------

    /**
     * @return array{id:string,email:string,nickname:string,avatar:string,union_id:string}
     */
    public static function fetchProfile(string $provider, string $code): array
    {
        if (!self::hasProvider($provider)) {
            throw new RuntimeException('不支持的第三方登录方式。');
        }
        if ($code === '') {
            throw new RuntimeException('第三方服务未返回授权码。');
        }
        return match ($provider) {
            'github' => self::fetchGithub($code),
            'qq' => self::fetchQq($code),
            'wechat' => self::fetchWechat($code),
            'oidc' => self::fetchOidc($code),
        };
    }

    private static function fetchGithub(string $code): array
    {
        $cfg = self::config('github');
        $tokenBody = self::http('POST', 'https://github.com/login/oauth/access_token', [
            'headers' => ['Accept: application/json'],
            'form' => [
                'client_id' => $cfg['client_id'],
                'client_secret' => $cfg['client_secret'],
                'code' => $code,
                'redirect_uri' => self::callbackUrl('github'),
            ],
        ]);
        $tokenData = self::decodeJson($tokenBody, 'GitHub');
        if (!empty($tokenData['error'])) {
            throw new RuntimeException('GitHub 授权失败：' . self::safeMessage($tokenData['error_description'] ?? $tokenData['error']));
        }
        $accessToken = trim((string) ($tokenData['access_token'] ?? ''));
        if ($accessToken === '') {
            throw new RuntimeException('GitHub 未返回访问令牌。');
        }

        $headers = [
            'Authorization: Bearer ' . $accessToken,
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        $user = self::decodeJson(self::http('GET', 'https://api.github.com/user', ['headers' => $headers]), 'GitHub');
        $id = (string) ($user['id'] ?? '');
        if ($id === '') {
            throw new RuntimeException('GitHub 未返回用户标识。');
        }

        $email = trim((string) ($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = '';
            try {
                $emails = self::decodeJson(self::http('GET', 'https://api.github.com/user/emails', ['headers' => $headers]), 'GitHub');
                $fallback = '';
                foreach ($emails as $item) {
                    if (!is_array($item) || empty($item['verified']) || empty($item['email'])) {
                        continue;
                    }
                    $candidate = trim((string) $item['email']);
                    if (!filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                        continue;
                    }
                    if (!empty($item['primary'])) {
                        $email = $candidate;
                        break;
                    }
                    if ($fallback === '') {
                        $fallback = $candidate;
                    }
                }
                if ($email === '') {
                    $email = $fallback;
                }
            } catch (\Throwable) {
                // 邮箱 scope 未授权或接口不可用时忽略，绑定仍以 GitHub 用户 ID 为准。
            }
        }

        return self::normalizeProfile([
            'id' => $id,
            'email' => $email,
            'nickname' => (string) ($user['name'] ?? '') !== '' ? (string) $user['name'] : (string) ($user['login'] ?? ''),
            'avatar' => (string) ($user['avatar_url'] ?? ''),
        ]);
    }

    private static function fetchQq(string $code): array
    {
        $cfg = self::config('qq');
        $tokenBody = self::http('GET', OAuthService::appendQuery('https://graph.qq.com/oauth2.0/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'code' => $code,
            'redirect_uri' => self::callbackUrl('qq'),
            'fmt' => 'json',
        ]));
        $tokenData = self::parseQueryOrJson($tokenBody);
        if (!empty($tokenData['error'])) {
            throw new RuntimeException('QQ 授权失败：' . self::safeMessage($tokenData['error_description'] ?? $tokenData['error']));
        }
        $accessToken = trim((string) ($tokenData['access_token'] ?? ''));
        if ($accessToken === '') {
            throw new RuntimeException('QQ 未返回访问令牌。');
        }

        $meBody = self::http('GET', OAuthService::appendQuery('https://graph.qq.com/oauth2.0/me', [
            'access_token' => $accessToken,
            'fmt' => 'json',
        ]));
        $me = self::parseQueryOrJson($meBody);
        if (!empty($me['error'])) {
            throw new RuntimeException('QQ 授权失败：' . self::safeMessage($me['error_description'] ?? $me['error']));
        }
        $openid = trim((string) ($me['openid'] ?? ''));
        if ($openid === '') {
            throw new RuntimeException('QQ 未返回 OpenID。');
        }
        $returnedClientId = trim((string) ($me['client_id'] ?? ''));
        if ($returnedClientId !== '' && !hash_equals($cfg['client_id'], $returnedClientId)) {
            throw new RuntimeException('QQ 返回的应用标识与当前配置不一致。');
        }

        $info = self::decodeJson(self::http('GET', OAuthService::appendQuery('https://graph.qq.com/user/get_user_info', [
            'access_token' => $accessToken,
            'oauth_consumer_key' => $cfg['client_id'],
            'openid' => $openid,
        ])), 'QQ');
        if (isset($info['ret']) && (int) $info['ret'] !== 0) {
            throw new RuntimeException('QQ 获取用户资料失败：' . self::safeMessage($info['msg'] ?? '未知错误'));
        }
        $avatar = (string) ($info['figureurl_qq_2'] ?? '');
        if ($avatar === '') {
            $avatar = (string) ($info['figureurl_qq_1'] ?? ($info['figureurl_2'] ?? ''));
        }

        return self::normalizeProfile([
            'id' => $openid,
            'email' => '',
            'nickname' => (string) ($info['nickname'] ?? ''),
            'avatar' => $avatar,
            'union_id' => (string) ($me['unionid'] ?? ($info['unionid'] ?? '')),
        ]);
    }

    private static function fetchWechat(string $code): array
    {
        $cfg = self::config('wechat');
        $tokenData = self::decodeJson(self::http('GET', OAuthService::appendQuery('https://api.weixin.qq.com/sns/oauth2/access_token', [
            'appid' => $cfg['client_id'],
            'secret' => $cfg['client_secret'],
            'code' => $code,
            'grant_type' => 'authorization_code',
        ])), '微信');
        if (!empty($tokenData['errcode'])) {
            throw new RuntimeException('微信授权失败：' . self::safeMessage($tokenData['errmsg'] ?? ('错误码 ' . $tokenData['errcode'])));
        }
        $accessToken = trim((string) ($tokenData['access_token'] ?? ''));
        $openid = trim((string) ($tokenData['openid'] ?? ''));
        if ($accessToken === '' || $openid === '') {
            throw new RuntimeException('微信未返回访问令牌或 OpenID。');
        }

        $info = self::decodeJson(self::http('GET', OAuthService::appendQuery('https://api.weixin.qq.com/sns/userinfo', [
            'access_token' => $accessToken,
            'openid' => $openid,
            'lang' => 'zh_CN',
        ])), '微信');
        if (!empty($info['errcode'])) {
            throw new RuntimeException('微信获取用户资料失败：' . self::safeMessage($info['errmsg'] ?? ('错误码 ' . $info['errcode'])));
        }

        return self::normalizeProfile([
            'id' => (string) ($info['openid'] ?? $openid),
            'email' => '',
            'nickname' => (string) ($info['nickname'] ?? ''),
            'avatar' => (string) ($info['headimgurl'] ?? ''),
            'union_id' => (string) ($info['unionid'] ?? ($tokenData['unionid'] ?? '')),
        ]);
    }

    private static function fetchOidc(string $code): array
    {
        $cfg = self::config('oidc');
        $tokenBody = self::http('POST', $cfg['token_url'], [
            'headers' => ['Accept: application/json'],
            'form' => [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => self::callbackUrl('oidc'),
                'client_id' => $cfg['client_id'],
                'client_secret' => $cfg['client_secret'],
            ],
        ]);
        $tokenData = self::decodeJson($tokenBody, self::providerLabel('oidc'));
        if (!empty($tokenData['error'])) {
            throw new RuntimeException(self::providerLabel('oidc') . ' 授权失败：' . self::safeMessage($tokenData['error_description'] ?? $tokenData['error']));
        }
        $accessToken = trim((string) ($tokenData['access_token'] ?? ''));
        if ($accessToken === '') {
            throw new RuntimeException(self::providerLabel('oidc') . ' 未返回访问令牌。');
        }

        $userinfo = self::decodeJson(self::http('GET', $cfg['userinfo_url'], [
            'headers' => [
                'Authorization: Bearer ' . $accessToken,
                'Accept: application/json',
            ],
        ]), self::providerLabel('oidc'));

        $id = self::fieldValue($userinfo, $cfg['id_field']);
        if ($id === '') {
            throw new RuntimeException(self::providerLabel('oidc') . ' 的 UserInfo 未返回用户标识字段（' . $cfg['id_field'] . '）。');
        }
        return self::normalizeProfile([
            'id' => $id,
            'email' => self::fieldValue($userinfo, $cfg['email_field']),
            'nickname' => self::fieldValue($userinfo, $cfg['name_field']),
            'avatar' => self::fieldValue($userinfo, $cfg['avatar_field']),
        ]);
    }

    private static function fieldValue(array $data, string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }
        $value = $data;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return '';
            }
            $value = $value[$segment];
        }
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function safeMessage(mixed $message): string
    {
        $text = trim(strip_tags((string) $message));
        return mb_substr($text !== '' ? $text : '未知错误', 0, 160, 'UTF-8');
    }

    // ---------- HTTP ----------

    /**
     * @param array{headers?:array<int,string>,form?:array<string,string>} $options
     */
    private static function http(string $method, string $url, array $options = []): string
    {
        $method = strtoupper($method);
        $headers = $options['headers'] ?? [];
        $headers[] = 'User-Agent: Origir-IAM/' . (defined('IAM_VERSION') ? IAM_VERSION : '1.0');
        $form = $options['form'] ?? null;
        if ($form !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $body = $form !== null ? http_build_query($form, '', '&', PHP_QUERY_RFC3986) : '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('无法初始化第三方登录请求。');
            }
            $curlOptions = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => $headers,
            ];
            if ($method === 'POST') {
                $curlOptions[CURLOPT_POST] = true;
                $curlOptions[CURLOPT_POSTFIELDS] = $body;
            }
            curl_setopt_array($ch, $curlOptions);
            $response = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if (!is_string($response)) {
                app_log('social http failed', ['host' => parse_url($url, PHP_URL_HOST), 'error' => $error]);
                throw new RuntimeException('无法连接第三方登录服务，请稍后重试。');
            }
        } else {
            if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
                throw new RuntimeException('服务器未启用 cURL 扩展且禁用了 allow_url_fopen，无法完成第三方登录。');
            }
            $context = stream_context_create([
                'http' => [
                    'method' => $method,
                    'header' => implode("\r\n", $headers),
                    'content' => $method === 'POST' ? $body : '',
                    'timeout' => 15,
                    'ignore_errors' => true,
                    'follow_location' => 0,
                ],
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                ],
            ]);
            $response = @file_get_contents($url, false, $context);
            $status = 0;
            foreach ($http_response_header ?? [] as $line) {
                if (preg_match('~^HTTP/\S+\s+(\d{3})~', (string) $line, $m)) {
                    $status = (int) $m[1];
                }
            }
            if (!is_string($response)) {
                app_log('social http failed', ['host' => parse_url($url, PHP_URL_HOST), 'error' => 'stream request failed']);
                throw new RuntimeException('无法连接第三方登录服务，请稍后重试。');
            }
        }

        if ($status < 200 || $status >= 300) {
            app_log('social http status', ['host' => parse_url($url, PHP_URL_HOST), 'status' => $status]);
            throw new RuntimeException('第三方登录服务返回异常（HTTP ' . $status . '），请稍后重试。');
        }
        return $response;
    }

    private static function decodeJson(string $body, string $service): array
    {
        $body = trim($body);
        if (str_starts_with($body, "\xEF\xBB\xBF")) {
            $body = substr($body, 3);
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException($service . ' 返回了无法解析的数据。');
        }
        return $data;
    }

    private static function parseQueryOrJson(string $body): array
    {
        $body = trim($body);
        if (str_starts_with($body, "\xEF\xBB\xBF")) {
            $body = substr($body, 3);
        }
        if (str_starts_with($body, '{')) {
            $data = json_decode($body, true);
            return is_array($data) ? $data : [];
        }
        if (preg_match('/^callback\s*\(\s*(\{.*\})\s*\)\s*;?$/s', $body, $m)) {
            $data = json_decode($m[1], true);
            return is_array($data) ? $data : [];
        }
        $data = [];
        parse_str($body, $data);
        return $data;
    }
}
