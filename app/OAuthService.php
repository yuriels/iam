<?php
declare(strict_types=1);

namespace Iam;

/**
 * OAuth 2.0 / OpenID Connect 核心协议实现：
 * 授权码 + PKCE、刷新令牌轮换与重放检测、客户端凭据、UserInfo、Introspection、Revocation。
 */
final class OAuthService
{
    public const ALL_SCOPES = ['openid', 'profile', 'email', 'phone', 'roles', 'permissions', 'offline_access'];

    public const SCOPE_LABELS = [
        'openid' => ['确认身份', '用于登录并在 ID Token 中确认你的唯一身份标识。'],
        'profile' => ['基本资料', '读取昵称、用户名、头像与个人简介。'],
        'email' => ['邮箱地址', '读取你的邮箱地址与验证状态。'],
        'phone' => ['手机号', '读取你绑定的手机号。'],
        'roles' => ['角色信息', '读取你在身份中心的角色列表。'],
        'permissions' => ['权限清单', '读取你拥有的权限标识，用于子站细粒度鉴权。'],
        'offline_access' => ['保持访问', '颁发刷新令牌，使应用在你离线时仍可刷新登录状态。'],
    ];

    public static function normalizeScopes(string|array $scopes): array
    {
        if (is_string($scopes)) {
            $scopes = preg_split('/[\s,]+/', trim($scopes)) ?: [];
        }
        $out = [];
        foreach ($scopes as $scope) {
            $scope = (string) $scope;
            if ($scope !== '' && in_array($scope, self::ALL_SCOPES, true) && !in_array($scope, $out, true)) {
                $out[] = $scope;
            }
        }
        return $out;
    }

    public static function clientScopes(array $client): array
    {
        return self::normalizeScopes((string) ($client['allowed_scopes'] ?? ''));
    }

    public static function findClientByClientId(string $clientId): ?array
    {
        if ($clientId === '') {
            return null;
        }
        return Database::fetch('SELECT * FROM oauth_clients WHERE client_id = ?', [$clientId]);
    }

    public static function findClientById(int $id): ?array
    {
        return Database::fetch('SELECT * FROM oauth_clients WHERE id = ?', [$id]);
    }

    public static function clientRedirectUris(array $client): array
    {
        return Rbac::decodeStrings((string) ($client['redirect_uris'] ?? '[]'));
    }

    public static function redirectAllowed(array $client, string $uri): bool
    {
        return $uri !== '' && in_array($uri, self::clientRedirectUris($client), true);
    }

    /**
     * 从请求中提取客户端凭据，支持 client_secret_basic 与 client_secret_post。
     *
     * @return array{0:string,1:?string}
     */
    public static function extractClientCredentials(): array
    {
        $clientId = '';
        $clientSecret = null;

        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (is_string($header) && preg_match('/^Basic\s+(\S+)$/i', trim($header), $m)) {
            $decoded = base64_decode($m[1], true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                [$rawId, $rawSecret] = explode(':', $decoded, 2);
                $clientId = urldecode($rawId);
                $clientSecret = urldecode($rawSecret);
            }
        } elseif (!empty($_SERVER['PHP_AUTH_USER'])) {
            $clientId = (string) $_SERVER['PHP_AUTH_USER'];
            $clientSecret = isset($_SERVER['PHP_AUTH_PW']) ? (string) $_SERVER['PHP_AUTH_PW'] : null;
        }

        if ($clientId === '') {
            $clientId = trim((string) ($_POST['client_id'] ?? ''));
            if (isset($_POST['client_secret']) && $_POST['client_secret'] !== '') {
                $clientSecret = (string) $_POST['client_secret'];
            }
        }
        return [$clientId, $clientSecret];
    }

    public static function authenticateClient(array $client, ?string $secret): void
    {
        if (!empty($client['is_public'])) {
            return;
        }
        if ($secret === null || $secret === '') {
            throw new OAuthException('invalid_client', '缺少客户端密钥。', 401);
        }
        $stored = (string) ($client['client_secret_hash'] ?? '');
        if ($stored === '' || !hash_equals($stored, hash('sha256', $secret))) {
            throw new OAuthException('invalid_client', '客户端 ID 或密钥不正确。', 401);
        }
    }

    public static function appendQuery(string $uri, array $params): string
    {
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        if ($query === '') {
            return $uri;
        }
        return $uri . (str_contains($uri, '?') ? '&' : '?') . $query;
    }

    public static function issueAuthorizationCode(
        array $client,
        int $userId,
        string $redirectUri,
        array $scopes,
        string $nonce,
        string $codeChallenge,
        string $codeChallengeMethod,
        int $authTime,
        string $sessionId,
        string $ip
    ): string {
        $now = time();
        Database::run('DELETE FROM auth_codes WHERE expires_at < ?', [$now - 86400]);
        $ttl = max(60, min((int) setting('auth_code_ttl', 300), 900));
        $code = 'iac_' . bin2hex(random_bytes(24));
        Database::insert('auth_codes', [
            'code_hash' => hash('sha256', $code),
            'client_ref' => (int) $client['id'],
            'user_id' => $userId,
            'redirect_uri' => $redirectUri,
            'scopes' => implode(' ', $scopes),
            'nonce' => mb_substr($nonce, 0, 255, 'UTF-8'),
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => $codeChallengeMethod,
            'auth_time' => $authTime,
            'session_id' => $sessionId,
            'expires_at' => $now + $ttl,
            'created_at' => $now,
            'ip' => $ip,
        ]);
        return $code;
    }

    public static function exchangeAuthorizationCode(array $input, string $ip, string $ua): array
    {
        [$clientId, $clientSecret] = self::extractClientCredentials();
        if ($clientId === '') {
            $clientId = trim((string) ($input['client_id'] ?? ''));
            if (isset($input['client_secret'])) {
                $clientSecret = (string) $input['client_secret'];
            }
        }
        $client = self::findClientByClientId($clientId);
        if (!$client || empty($client['enabled'])) {
            throw new OAuthException('invalid_client', '应用不存在或已停用。', 401);
        }
        self::authenticateClient($client, $clientSecret);

        $code = trim((string) ($input['code'] ?? ''));
        if ($code === '') {
            throw new OAuthException('invalid_request', '缺少授权码 code。');
        }
        $redirectUri = trim((string) ($input['redirect_uri'] ?? ''));
        $row = Database::fetch('SELECT * FROM auth_codes WHERE code_hash = ?', [hash('sha256', $code)]);
        if (!$row || (int) $row['client_ref'] !== (int) $client['id']) {
            throw new OAuthException('invalid_grant', '授权码无效。');
        }
        if ($row['used_at'] !== null) {
            throw new OAuthException('invalid_grant', '授权码已使用，请重新发起登录。');
        }
        if ((int) $row['expires_at'] <= time()) {
            throw new OAuthException('invalid_grant', '授权码已过期，请重新发起登录。');
        }
        if ($redirectUri === '' || !hash_equals((string) $row['redirect_uri'], $redirectUri)) {
            throw new OAuthException('invalid_grant', 'redirect_uri 与授权请求不一致。');
        }
        $challenge = (string) $row['code_challenge'];
        if ($challenge !== '') {
            $verifier = (string) ($input['code_verifier'] ?? '');
            if ((string) $row['code_challenge_method'] !== 'S256') {
                throw new OAuthException('invalid_grant', '仅支持 S256 的 PKCE 校验方式。');
            }
            if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier)) {
                throw new OAuthException('invalid_grant', 'code_verifier 缺失或格式不正确。');
            }
            $computed = OidcKeys::base64url(hash('sha256', $verifier, true));
            if (!hash_equals($challenge, $computed)) {
                throw new OAuthException('invalid_grant', 'PKCE 校验失败。');
            }
        } elseif (!empty($client['is_public'])) {
            throw new OAuthException('invalid_grant', '公共客户端必须使用 PKCE（S256）。');
        }

        $consumed = Database::run('UPDATE auth_codes SET used_at = ? WHERE id = ? AND used_at IS NULL', [time(), $row['id']]);
        if ($consumed->rowCount() !== 1) {
            throw new OAuthException('invalid_grant', '授权码已使用，请重新发起登录。');
        }

        $userId = (int) $row['user_id'];
        $user = Database::fetch('SELECT * FROM users WHERE id = ?', [$userId]);
        if (!$user || ($user['status'] ?? '') !== 'active') {
            throw new OAuthException('invalid_grant', '账号已被停用。');
        }
        if (!Rbac::clientAllowsUser($client, $userId)) {
            throw new OAuthException('invalid_grant', '你没有被授权使用该应用。');
        }

        $scopes = self::normalizeScopes((string) $row['scopes']);
        $response = self::issuePair(
            $client,
            $user,
            $scopes,
            bin2hex(random_bytes(16)),
            (int) $row['auth_time'],
            (string) $row['session_id'],
            (string) $row['nonce'],
            $ip,
            $ua,
            in_array('offline_access', $scopes, true)
        );
        Audit::log('oauth.token', '为应用「' . $client['name'] . '」签发令牌', $user, 'client', $client['id'], ['scopes' => $scopes, 'grant' => 'authorization_code']);
        return $response;
    }

    public static function refresh(array $input, string $ip, string $ua): array
    {
        [$clientId, $clientSecret] = self::extractClientCredentials();
        $client = self::findClientByClientId($clientId);
        if (!$client || empty($client['enabled'])) {
            throw new OAuthException('invalid_client', '应用不存在或已停用。', 401);
        }
        self::authenticateClient($client, $clientSecret);

        $refreshToken = trim((string) ($input['refresh_token'] ?? ''));
        if ($refreshToken === '') {
            throw new OAuthException('invalid_request', '缺少 refresh_token。');
        }
        $row = Database::fetch('SELECT * FROM oauth_tokens WHERE token_hash = ? AND token_type = ?', [hash('sha256', $refreshToken), 'refresh']);
        if (!$row || (int) $row['client_ref'] !== (int) $client['id']) {
            throw new OAuthException('invalid_grant', '刷新令牌无效。');
        }
        if ($row['revoked_at'] !== null || $row['rotated_at'] !== null) {
            // 已轮换或已吊销的刷新令牌被再次使用：视为泄露，吊销整个令牌家族。
            self::revokeFamily((string) $row['family_id']);
            app_log('refresh token reuse detected', ['client' => $clientId, 'family' => $row['family_id']]);
            throw new OAuthException('invalid_grant', '刷新令牌已失效，请重新登录授权。');
        }
        if ((int) $row['expires_at'] <= time()) {
            throw new OAuthException('invalid_grant', '刷新令牌已过期，请重新登录授权。');
        }
        $userId = (int) $row['user_id'];
        $user = Database::fetch('SELECT * FROM users WHERE id = ?', [$userId]);
        if (!$user || ($user['status'] ?? '') !== 'active' || !Rbac::clientAllowsUser($client, $userId)) {
            self::revokeFamily((string) $row['family_id']);
            throw new OAuthException('invalid_grant', '账号不可用或无权使用该应用。');
        }

        $scopes = self::normalizeScopes((string) $row['scopes']);
        if (!empty($input['scope'])) {
            $requested = self::normalizeScopes((string) $input['scope']);
            if ($requested === [] || array_diff($requested, $scopes) !== []) {
                throw new OAuthException('invalid_scope', '请求的 scope 超出原授权范围。');
            }
            $scopes = $requested;
        }

        $rotated = Database::run(
            'UPDATE oauth_tokens SET revoked_at = ?, rotated_at = ? WHERE id = ? AND revoked_at IS NULL AND rotated_at IS NULL',
            [time(), time(), $row['id']]
        );
        if ($rotated->rowCount() !== 1) {
            self::revokeFamily((string) $row['family_id']);
            throw new OAuthException('invalid_grant', '刷新令牌已失效，请重新登录授权。');
        }

        $response = self::issuePair(
            $client,
            $user,
            $scopes,
            (string) $row['family_id'],
            (int) $row['auth_time'],
            (string) $row['session_id'],
            '',
            $ip,
            $ua,
            true
        );
        Audit::log('oauth.refresh', '为应用「' . $client['name'] . '」刷新令牌', $user, 'client', $client['id'], ['scopes' => $scopes]);
        return $response;
    }

    public static function clientCredentials(array $input, string $ip, string $ua): array
    {
        [$clientId, $clientSecret] = self::extractClientCredentials();
        $client = self::findClientByClientId($clientId);
        if (!$client || empty($client['enabled'])) {
            throw new OAuthException('invalid_client', '应用不存在或已停用。', 401);
        }
        if (!empty($client['is_public'])) {
            throw new OAuthException('unauthorized_client', '公共客户端不支持 client_credentials 模式。');
        }
        self::authenticateClient($client, $clientSecret);

        $allowed = array_values(array_diff(self::clientScopes($client), ['openid', 'offline_access']));
        if (!empty($input['scope'])) {
            $scopes = self::normalizeScopes((string) $input['scope']);
            if (in_array('openid', $scopes, true) || in_array('offline_access', $scopes, true)) {
                throw new OAuthException('invalid_scope', 'client_credentials 不能申请 openid 或 offline_access。');
            }
            if (array_diff($scopes, $allowed) !== []) {
                throw new OAuthException('invalid_scope', '请求的 scope 超出应用允许范围。');
            }
        } else {
            $scopes = $allowed;
        }

        $response = self::issuePair(
            $client,
            null,
            $scopes,
            bin2hex(random_bytes(16)),
            time(),
            '',
            '',
            $ip,
            $ua,
            false
        );
        Audit::log('oauth.client_credentials', '应用「' . $client['name'] . '」获取客户端凭据令牌', null, 'client', $client['id'], ['scopes' => $scopes]);
        return $response;
    }

    private static function accessTtl(array $client): int
    {
        return max(60, min((int) ($client['token_ttl'] ?? 3600), 86400));
    }

    private static function refreshTtl(array $client): int
    {
        return max(3600, min((int) ($client['refresh_ttl'] ?? 2592000), 86400 * 365));
    }

    private static function issuePair(
        array $client,
        ?array $user,
        array $scopes,
        string $familyId,
        int $authTime,
        string $sessionId,
        string $nonce,
        string $ip,
        string $ua,
        bool $withRefresh
    ): array {
        $now = time();
        $accessTtl = self::accessTtl($client);
        $accessToken = 'iat_' . bin2hex(random_bytes(32));
        $clientRef = (int) $client['id'];
        $userId = $user !== null ? (int) $user['id'] : null;
        $scopeString = implode(' ', $scopes);

        Database::insert('oauth_tokens', [
            'token_hash' => hash('sha256', $accessToken),
            'token_type' => 'access',
            'family_id' => $familyId,
            'client_ref' => $clientRef,
            'user_id' => $userId,
            'scopes' => $scopeString,
            'auth_time' => $authTime,
            'session_id' => $sessionId,
            'expires_at' => $now + $accessTtl,
            'created_at' => $now,
            'ip' => $ip,
            'user_agent' => $ua,
        ]);

        $response = [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $accessTtl,
            'scope' => $scopeString,
        ];

        if ($withRefresh && $userId !== null) {
            $refreshToken = 'irt_' . bin2hex(random_bytes(40));
            $refreshTtl = self::refreshTtl($client);
            Database::insert('oauth_tokens', [
                'token_hash' => hash('sha256', $refreshToken),
                'token_type' => 'refresh',
                'family_id' => $familyId,
                'client_ref' => $clientRef,
                'user_id' => $userId,
                'scopes' => $scopeString,
                'auth_time' => $authTime,
                'session_id' => $sessionId,
                'expires_at' => $now + $refreshTtl,
                'created_at' => $now,
                'ip' => $ip,
                'user_agent' => $ua,
            ]);
            $response['refresh_token'] = $refreshToken;
            $response['refresh_expires_in'] = $refreshTtl;
        }

        if ($user !== null && in_array('openid', $scopes, true)) {
            $response['id_token'] = self::issueIdToken($client, $user, $scopes, $nonce, $authTime, $accessToken, $sessionId, $accessTtl);
        }
        return $response;
    }

    public static function issueIdToken(
        array $client,
        array $user,
        array $scopes,
        string $nonce,
        int $authTime,
        string $accessToken,
        string $sessionId,
        int $accessTtl
    ): string {
        $now = time();
        $claims = [
            'iss' => base_url(),
            'sub' => (string) $user['id'],
            'aud' => (string) $client['client_id'],
            'azp' => (string) $client['client_id'],
            'iat' => $now,
            'exp' => $now + min($accessTtl, 3600),
            'auth_time' => $authTime,
            'at_hash' => Jwt::atHash($accessToken),
            'sid' => substr($sessionId, 0, 24),
        ];
        if ($nonce !== '') {
            $claims['nonce'] = $nonce;
        }
        $claims = array_merge($claims, self::userClaims($user, $scopes));
        return Jwt::encode($claims);
    }

    public static function userClaims(array $user, array $scopes): array
    {
        $userId = (int) $user['id'];
        $claims = ['sub' => (string) $userId];
        if (in_array('profile', $scopes, true)) {
            $avatar = (string) ($user['avatar'] ?? '');
            $claims['name'] = user_display_name($user);
            $claims['preferred_username'] = (string) $user['username'];
            $claims['picture'] = $avatar !== '' ? rtrim(base_url(), '/') . '/uploads/' . $avatar : null;
            $claims['bio'] = (string) ($user['bio'] ?? '');
            $claims['updated_at'] = date('c', strtotime((string) ($user['updated_at'] ?? $user['created_at'] ?? 'now')) ?: time());
        }
        if (in_array('email', $scopes, true)) {
            $claims['email'] = (string) $user['email'];
            $claims['email_verified'] = (bool) ($user['email_verified'] ?? false);
        }
        if (in_array('phone', $scopes, true)) {
            $claims['phone_number'] = (string) ($user['phone'] ?? '');
            $claims['phone_number_verified'] = ((string) ($user['phone'] ?? '')) !== '';
        }
        if (in_array('roles', $scopes, true)) {
            $claims['roles'] = Rbac::userRoleSlugs($userId);
        }
        if (in_array('permissions', $scopes, true)) {
            if (Rbac::isSuperAdmin($userId)) {
                $claims['permissions'] = array_map(
                    static fn (array $r): string => (string) $r['slug'],
                    Database::fetchAll('SELECT slug FROM permissions ORDER BY slug')
                );
            } else {
                $claims['permissions'] = Rbac::userPermissionSlugs($userId);
            }
        }
        return $claims;
    }

    /**
     * 校验 Bearer 访问令牌并返回令牌、应用与用户信息。
     */
    public static function findAccessToken(string $token, bool $touch = true): ?array
    {
        if ($token === '') {
            return null;
        }
        $row = Database::fetch(
            'SELECT t.*, c.client_id AS oauth_client_id, c.name AS client_name, c.enabled AS client_enabled,
                    c.is_public AS client_is_public,
                    u.username, u.email, u.email_verified, u.display_name, u.phone, u.bio, u.avatar,
                    u.status AS user_status, u.updated_at AS user_updated_at, u.created_at AS user_created_at
             FROM oauth_tokens t
             INNER JOIN oauth_clients c ON c.id = t.client_ref
             LEFT JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.token_type = ?',
            [hash('sha256', $token), 'access']
        );
        if (!$row) {
            return null;
        }
        if ($row['revoked_at'] !== null || (int) $row['expires_at'] <= time() || !(int) $row['client_enabled']) {
            return null;
        }
        if ($row['user_id'] !== null && ($row['user_status'] ?? '') !== 'active') {
            return null;
        }
        if ($touch && ($row['last_used_at'] === null || time() - (int) $row['last_used_at'] > 60)) {
            Database::run('UPDATE oauth_tokens SET last_used_at = ? WHERE id = ?', [time(), $row['id']]);
        }
        return $row;
    }

    public static function userFromTokenRow(array $row): array
    {
        return [
            'id' => (int) $row['user_id'],
            'username' => (string) $row['username'],
            'email' => (string) $row['email'],
            'email_verified' => (int) $row['email_verified'],
            'display_name' => (string) $row['display_name'],
            'phone' => (string) $row['phone'],
            'bio' => (string) $row['bio'],
            'avatar' => (string) $row['avatar'],
            'updated_at' => (string) ($row['user_updated_at'] ?? ''),
            'created_at' => (string) ($row['user_created_at'] ?? ''),
        ];
    }

    public static function userInfo(array $tokenRow): array
    {
        if ($tokenRow['user_id'] === null) {
            throw new OAuthException('invalid_token', '客户端凭据令牌不包含用户信息。', 401);
        }
        $user = self::userFromTokenRow($tokenRow);
        $scopes = self::normalizeScopes((string) $tokenRow['scopes']);
        $claims = ['sub' => (string) $user['id']];
        return array_merge($claims, self::userClaims($user, $scopes));
    }

    public static function introspect(string $token): array
    {
        [$clientId, $clientSecret] = self::extractClientCredentials();
        $caller = self::findClientByClientId($clientId);
        if (!$caller || empty($caller['enabled'])) {
            throw new OAuthException('invalid_client', '应用不存在或已停用。', 401);
        }
        self::authenticateClient($caller, $clientSecret);

        $row = Database::fetch('SELECT * FROM oauth_tokens WHERE token_hash = ?', [hash('sha256', $token)]);
        if (!$row || (int) $row['client_ref'] !== (int) $caller['id']) {
            return ['active' => false];
        }
        if ($row['revoked_at'] !== null || (int) $row['expires_at'] <= time()) {
            return ['active' => false];
        }
        if ($row['user_id'] !== null) {
            $user = Database::fetch('SELECT status FROM users WHERE id = ?', [(int) $row['user_id']]);
            if (!$user || $user['status'] !== 'active') {
                return ['active' => false];
            }
        }
        $scopes = self::normalizeScopes((string) $row['scopes']);
        $result = [
            'active' => true,
            'scope' => implode(' ', $scopes),
            'client_id' => (string) $caller['client_id'],
            'token_type' => $row['token_type'] === 'refresh' ? 'refresh_token' : 'Bearer',
            'exp' => (int) $row['expires_at'],
            'iat' => (int) $row['created_at'],
            'iss' => base_url(),
            'aud' => (string) $caller['client_id'],
        ];
        if ($row['user_id'] !== null) {
            $result['sub'] = (string) $row['user_id'];
            $result['username'] = (string) Database::value('SELECT username FROM users WHERE id = ?', [(int) $row['user_id']]);
            if (in_array('roles', $scopes, true)) {
                $result['roles'] = Rbac::userRoleSlugs((int) $row['user_id']);
            }
            if (in_array('permissions', $scopes, true)) {
                $uid = (int) $row['user_id'];
                $result['permissions'] = Rbac::isSuperAdmin($uid)
                    ? array_map(static fn (array $r): string => (string) $r['slug'], Database::fetchAll('SELECT slug FROM permissions ORDER BY slug'))
                    : Rbac::userPermissionSlugs($uid);
            }
        }
        return $result;
    }

    public static function revoke(string $token): void
    {
        [$clientId, $clientSecret] = self::extractClientCredentials();
        $client = self::findClientByClientId($clientId);
        if (!$client || empty($client['enabled'])) {
            throw new OAuthException('invalid_client', '应用不存在或已停用。', 401);
        }
        self::authenticateClient($client, $clientSecret);
        if ($token === '') {
            return;
        }
        $row = Database::fetch('SELECT * FROM oauth_tokens WHERE token_hash = ?', [hash('sha256', $token)]);
        if (!$row || (int) $row['client_ref'] !== (int) $client['id']) {
            return;
        }
        if ($row['token_type'] === 'refresh') {
            self::revokeFamily((string) $row['family_id']);
        } elseif ($row['revoked_at'] === null) {
            Database::run('UPDATE oauth_tokens SET revoked_at = ? WHERE id = ?', [time(), $row['id']]);
        }
        Audit::log('oauth.revoke', '应用「' . $client['name'] . '」吊销了一枚令牌', null, 'client', $client['id'], ['type' => $row['token_type']]);
    }

    public static function revokeFamily(string $familyId): void
    {
        Database::run('UPDATE oauth_tokens SET revoked_at = ? WHERE family_id = ? AND revoked_at IS NULL', [time(), $familyId]);
    }

    public static function revokeGrant(int $userId, int $clientRef): int
    {
        Database::run('DELETE FROM user_consents WHERE user_id = ? AND client_ref = ?', [$userId, $clientRef]);
        $stmt = Database::run('UPDATE oauth_tokens SET revoked_at = ? WHERE user_id = ? AND client_ref = ? AND revoked_at IS NULL', [time(), $userId, $clientRef]);
        return $stmt->rowCount();
    }

    public static function clientOrigins(array $client): array
    {
        if (empty($client['enabled'])) {
            return [];
        }
        $origins = [];
        foreach (self::clientRedirectUris($client) as $uri) {
            $parts = parse_url($uri);
            if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
                continue;
            }
            $scheme = strtolower((string) $parts['scheme']);
            $origin = $scheme . '://' . strtolower((string) $parts['host']);
            if (isset($parts['port'])) {
                $origin .= ':' . (int) $parts['port'];
            }
            $origins[$origin] = true;
        }
        return array_keys($origins);
    }

    public static function allowedOrigins(): array
    {
        $origins = [];
        foreach (Database::fetchAll('SELECT * FROM oauth_clients WHERE enabled = 1') as $client) {
            foreach (self::clientOrigins($client) as $origin) {
                $origins[strtolower($origin)] = true;
            }
        }
        return array_keys($origins);
    }

    /**
     * 为 OAuth / API 端点按白名单下发 CORS 响应头；预检请求直接返回 204。
     */
    public static function applyCors(): void
    {
        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            return;
        }
        $originKey = strtolower(rtrim($origin, '/'));
        $allowed = self::allowedOrigins();
        header('Vary: Origin');
        if (!in_array($originKey, $allowed, true)) {
            return;
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');
        header('Access-Control-Max-Age: 600');
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    public static function discovery(): array
    {
        $base = base_url();
        return [
            'issuer' => $base,
            'authorization_endpoint' => route_url('/oauth/authorize'),
            'token_endpoint' => route_url('/oauth/token'),
            'userinfo_endpoint' => route_url('/oauth/userinfo'),
            'jwks_uri' => route_url('/oauth/jwks.json'),
            'revocation_endpoint' => route_url('/oauth/revoke'),
            'introspection_endpoint' => route_url('/oauth/introspect'),
            'end_session_endpoint' => route_url('/oauth/logout'),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token', 'client_credentials'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'scopes_supported' => self::ALL_SCOPES,
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', 'none'],
            'introspection_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', 'none'],
            'revocation_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', 'none'],
            'code_challenge_methods_supported' => ['S256'],
            'claims_supported' => [
                'sub', 'iss', 'aud', 'exp', 'iat', 'auth_time', 'nonce', 'at_hash', 'azp', 'sid',
                'name', 'preferred_username', 'picture', 'bio', 'updated_at', 'email', 'email_verified',
                'phone_number', 'phone_number_verified', 'roles', 'permissions',
            ],
            'service_documentation' => route_url('/docs'),
        ];
    }

    public static function validateRedirectUri(string $uri): bool
    {
        if ($uri === '' || strlen($uri) > 500 || preg_match('/[\s\x00-\x1f]/', $uri)) {
            return false;
        }
        $parts = parse_url($uri);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        if (isset($parts['fragment'])) {
            return false;
        }
        $host = strtolower((string) $parts['host']);
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) {
            return false;
        }
        return true;
    }

    public static function validateHomepage(string $url): bool
    {
        if ($url === '') {
            return true;
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }
}
