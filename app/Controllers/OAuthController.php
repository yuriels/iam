<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\OAuthException;
use Iam\OAuthService;
use Iam\OidcKeys;
use Iam\RateLimiter;
use Iam\Rbac;

final class OAuthController
{
    public function authorize(): void
    {
        $clientId = trim((string) ($_GET['client_id'] ?? ''));
        $client = OAuthService::findClientByClientId($clientId);
        if (!$client || empty($client['enabled'])) {
            $this->renderError('应用不存在或已停用', '请确认 client_id 是否正确，或联系应用管理员确认接入状态。', 400);
            return;
        }

        $redirectUri = trim((string) ($_GET['redirect_uri'] ?? ''));
        if (!OAuthService::redirectAllowed($client, $redirectUri)) {
            $this->renderError('回调地址未登记', 'redirect_uri 必须与应用后台登记的回调地址完全一致，且不能携带未登记的参数或路径。', 400);
            return;
        }

        $state = (string) ($_GET['state'] ?? '');
        if (strlen($state) > 1500) {
            $this->redirectError($redirectUri, 'invalid_request', 'state 参数过长。', '');
            return;
        }
        $responseType = (string) ($_GET['response_type'] ?? '');
        if ($responseType !== 'code') {
            $this->redirectError($redirectUri, 'unsupported_response_type', '仅支持 response_type=code。', $state);
            return;
        }

        $rawScope = trim((string) ($_GET['scope'] ?? ''));
        $allowedScopes = OAuthService::clientScopes($client);
        if ($rawScope === '') {
            $scopes = array_values(array_intersect(['openid', 'profile', 'email'], $allowedScopes));
            if ($scopes === []) {
                $scopes = $allowedScopes;
            }
        } else {
            $requested = preg_split('/\s+/', $rawScope) ?: [];
            $requested = array_values(array_unique(array_filter($requested, static fn ($s): bool => $s !== '')));
            $unknown = array_diff($requested, OAuthService::ALL_SCOPES);
            if ($unknown !== []) {
                $this->redirectError($redirectUri, 'invalid_scope', '包含不支持的 scope：' . implode(', ', $unknown), $state);
                return;
            }
            $notAllowed = array_diff($requested, $allowedScopes);
            if ($notAllowed !== []) {
                $this->redirectError($redirectUri, 'invalid_scope', '应用未被允许申请 scope：' . implode(', ', $notAllowed), $state);
                return;
            }
            $scopes = OAuthService::normalizeScopes($requested);
        }
        if ($scopes === []) {
            $this->redirectError($redirectUri, 'invalid_scope', '没有可用的授权范围。', $state);
            return;
        }

        $nonce = trim((string) ($_GET['nonce'] ?? ''));
        if (strlen($nonce) > 255 || preg_match('/[\x00-\x20]/', $nonce)) {
            $this->redirectError($redirectUri, 'invalid_request', 'nonce 格式不正确。', $state);
            return;
        }

        $codeChallenge = trim((string) ($_GET['code_challenge'] ?? ''));
        $codeChallengeMethod = trim((string) ($_GET['code_challenge_method'] ?? ''));
        if ($codeChallenge !== '') {
            if ($codeChallengeMethod !== 'S256') {
                $this->redirectError($redirectUri, 'invalid_request', '仅支持 code_challenge_method=S256。', $state);
                return;
            }
            if (!preg_match('/^[A-Za-z0-9\-_]{43,128}$/', $codeChallenge)) {
                $this->redirectError($redirectUri, 'invalid_request', 'code_challenge 格式不正确。', $state);
                return;
            }
        } elseif (!empty($client['is_public']) || $codeChallengeMethod !== '') {
            $this->redirectError($redirectUri, 'invalid_request', '该应用必须使用 PKCE（S256）发起授权。', $state);
            return;
        }

        $promptRaw = trim((string) ($_GET['prompt'] ?? ''));
        $prompts = $promptRaw === '' ? [] : (preg_split('/\s+/', $promptRaw) ?: []);
        foreach ($prompts as $p) {
            if (!in_array($p, ['none', 'login', 'consent'], true)) {
                $this->redirectError($redirectUri, 'invalid_request', '不支持的 prompt 值。', $state);
                return;
            }
        }
        if (in_array('none', $prompts, true) && count($prompts) > 1) {
            $this->redirectError($redirectUri, 'invalid_request', 'prompt=none 不能与其他值同时使用。', $state);
            return;
        }
        $promptNone = in_array('none', $prompts, true);
        $promptLogin = in_array('login', $prompts, true);
        $promptConsent = in_array('consent', $prompts, true);

        $normalizedQuery = array_filter([
            'client_id' => $client['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', $scopes),
            'state' => $state !== '' ? $state : null,
            'nonce' => $nonce !== '' ? $nonce : null,
            'code_challenge' => $codeChallenge !== '' ? $codeChallenge : null,
            'code_challenge_method' => $codeChallenge !== '' ? $codeChallengeMethod : null,
        ], static fn ($v): bool => $v !== null);

        $pending = [
            'client_ref' => (int) $client['id'],
            'redirect_uri' => $redirectUri,
            'scopes' => $scopes,
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => $codeChallenge !== '' ? $codeChallengeMethod : '',
            'created_at' => time(),
        ];

        if (!Auth::check()) {
            if ($promptNone) {
                $this->redirectError($redirectUri, 'login_required', '用户尚未登录。', $state);
                return;
            }
            $_SESSION['oauth_pending'] = $pending;
            $_SESSION['_return_to'] = ['path' => '/oauth/authorize', 'query' => $normalizedQuery];
            redirect(route_url('/login'));
        }

        if ($promptLogin) {
            // 强制重新认证：退出当前身份中心会话后回到授权端点，由用户重新登录。
            Auth::logout();
            $_SESSION['oauth_pending'] = $pending;
            $_SESSION['_return_to'] = ['path' => '/oauth/authorize', 'query' => $normalizedQuery];
            flash('info', '应用请求重新确认身份，请再次登录。');
            redirect(route_url('/login'));
        }

        $uid = Auth::id();
        if (!Rbac::clientAllowsUser($client, $uid)) {
            $this->renderError('该应用尚未向你开放', '你的账号目前不在「' . $client['name'] . '」的允许访问范围内。请联系身份中心管理员为你的角色或账号开通权限。', 403, $client);
            return;
        }

        $consent = $this->existingConsent($uid, (int) $client['id']);
        $consentedScopes = $consent ? OAuthService::normalizeScopes((string) $consent['scopes']) : [];
        $needsConsent = $promptConsent || (empty($client['is_first_party']) && array_diff($scopes, $consentedScopes) !== []);
        if ($needsConsent) {
            if ($promptNone) {
                $this->redirectError($redirectUri, 'consent_required', '需要用户确认授权。', $state);
                return;
            }
            $_SESSION['oauth_pending'] = $pending;
            $token = bin2hex(random_bytes(24));
            $_SESSION['oauth_consent_token'] = hash('sha256', $token);
            // 同意授权后需要 302 跳回子站回调地址；Chrome 会按 form-action 检查重定向目标，
            // 因此把已登记并校验过的回调来源加入本页 CSP，避免首次授权被浏览器拦截。
            $redirectParts = parse_url($redirectUri);
            if (is_array($redirectParts) && !empty($redirectParts['scheme']) && !empty($redirectParts['host'])) {
                $origin = strtolower((string) $redirectParts['scheme']) . '://' . strtolower((string) $redirectParts['host']);
                if (isset($redirectParts['port'])) {
                    $origin .= ':' . (int) $redirectParts['port'];
                }
                send_security_headers([$origin]);
            }
            render('auth/consent', [
                'pageTitle' => '授权确认 · ' . setting('site_name', 'Origir IAM'),
                'client' => $client,
                'scopes' => $scopes,
                'scopeLabels' => OAuthService::SCOPE_LABELS,
                'consentToken' => $token,
                'user' => Auth::user(),
                'siteName' => (string) setting('site_name', 'Origir IAM'),
            ], 'layouts/entry');
            return;
        }

        // 无需弹出确认时也记录授权关系，方便用户在账户中心查看与撤销。
        $this->saveConsent($uid, (int) $client['id'], $scopes);
        $this->completeAuthorize($pending, $client);
    }

    public function decision(): void
    {
        Csrf::requireValid(false);
        Auth::requireLogin();
        $pending = $_SESSION['oauth_pending'] ?? null;
        $expected = (string) ($_SESSION['oauth_consent_token'] ?? '');
        $provided = (string) ($_POST['_consent_token'] ?? '');
        if (!is_array($pending) || $expected === '' || !hash_equals($expected, hash('sha256', $provided))) {
            flash('error', '授权请求已过期，请重新从应用发起登录。');
            redirect(Auth::homeUrl());
        }
        $client = OAuthService::findClientById((int) ($pending['client_ref'] ?? 0));
        if (!$client || empty($client['enabled'])) {
            unset($_SESSION['oauth_pending'], $_SESSION['oauth_consent_token']);
            flash('error', '应用不存在或已停用。');
            redirect(Auth::homeUrl());
        }
        $decision = (string) ($_POST['decision'] ?? '');
        if ($decision !== 'approve') {
            Audit::log('oauth.deny', '拒绝向应用「' . $client['name'] . '」授权', Auth::user(), 'client', $client['id'], ['scopes' => $pending['scopes']]);
            unset($_SESSION['oauth_pending'], $_SESSION['oauth_consent_token']);
            $params = ['error' => 'access_denied', 'error_description' => '用户拒绝了授权请求。', 'iss' => base_url()];
            if (($pending['state'] ?? '') !== '') {
                $params['state'] = $pending['state'];
            }
            redirect(OAuthService::appendQuery((string) $pending['redirect_uri'], $params));
        }
        $uid = Auth::id();
        if (!Rbac::clientAllowsUser($client, $uid)) {
            unset($_SESSION['oauth_pending'], $_SESSION['oauth_consent_token']);
            $this->redirectError((string) $pending['redirect_uri'], 'access_denied', '账号无权使用该应用。', (string) ($pending['state'] ?? ''));
        }
        $this->saveConsent($uid, (int) $client['id'], OAuthService::normalizeScopes((array) $pending['scopes']));
        $this->completeAuthorize($pending, $client);
    }

    public function token(): void
    {
        OAuthService::applyCors();
        header('Pragma: no-cache');
        $bucket = 'oauth:token:' . client_ip();
        if (RateLimiter::tooMany($bucket, 600)) {
            header('Retry-After: 60');
            json_response(['error' => 'slow_down', 'error_description' => '请求过于频繁，请稍后再试。'], 429, ['Pragma' => 'no-cache']);
        }
        RateLimiter::hit($bucket, 60);

        $grantType = (string) ($_POST['grant_type'] ?? '');
        try {
            $response = match ($grantType) {
                'authorization_code' => OAuthService::exchangeAuthorizationCode($_POST, client_ip(), user_agent()),
                'refresh_token' => OAuthService::refresh($_POST, client_ip(), user_agent()),
                'client_credentials' => OAuthService::clientCredentials($_POST, client_ip(), user_agent()),
                '' => throw new OAuthException('invalid_request', '缺少 grant_type。'),
                default => throw new OAuthException('unsupported_grant_type', '不支持的 grant_type：' . $grantType),
            };
            json_response($response, 200, ['Pragma' => 'no-cache']);
        } catch (OAuthException $e) {
            $this->oauthError($e, true);
        } catch (\Throwable $e) {
            app_log('token endpoint error', ['message' => $e->getMessage(), 'file' => $e->getFile() . ':' . $e->getLine()]);
            json_response(['error' => 'server_error', 'error_description' => '服务器暂时无法处理令牌请求。'], 500, ['Pragma' => 'no-cache']);
        }
    }

    public function userinfo(): void
    {
        OAuthService::applyCors();
        header('Pragma: no-cache');
        $token = bearer_token();
        if ($token === null || $token === '') {
            header('WWW-Authenticate: Bearer realm="Origir IAM"');
            json_response(['error' => 'invalid_token', 'error_description' => '缺少 Bearer 访问令牌。'], 401);
        }
        $row = OAuthService::findAccessToken($token);
        if (!$row) {
            header('WWW-Authenticate: Bearer realm="Origir IAM", error="invalid_token", error_description="The access token is invalid or expired"');
            json_response(['error' => 'invalid_token', 'error_description' => '访问令牌无效、已过期或已被吊销。'], 401);
        }
        try {
            $claims = OAuthService::userInfo($row);
        } catch (OAuthException $e) {
            header('WWW-Authenticate: Bearer realm="Origir IAM", error="invalid_token"');
            json_response(['error' => 'invalid_token', 'error_description' => $e->getMessage()], 401);
        }
        json_response($claims, 200, ['Pragma' => 'no-cache']);
    }

    public function introspect(): void
    {
        OAuthService::applyCors();
        try {
            $result = OAuthService::introspect((string) ($_POST['token'] ?? ''));
            json_response($result, 200, ['Pragma' => 'no-cache']);
        } catch (OAuthException $e) {
            $this->oauthError($e, true);
        }
    }

    public function revoke(): void
    {
        OAuthService::applyCors();
        try {
            OAuthService::revoke((string) ($_POST['token'] ?? ''));
        } catch (OAuthException $e) {
            $this->oauthError($e, true);
        }
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        exit;
    }

    public function jwks(): void
    {
        OAuthService::applyCors();
        try {
            $payload = OidcKeys::jwks();
        } catch (\Throwable $e) {
            app_log('jwks error', ['message' => $e->getMessage()]);
            json_response(['error' => 'server_error', 'error_description' => '无法读取签名公钥。'], 500);
        }
        $this->jsonCached($payload, 'public, max-age=3600');
    }

    public function discovery(): void
    {
        OAuthService::applyCors();
        $this->jsonCached(OAuthService::discovery(), 'public, max-age=300');
    }

    /**
     * RP-Initiated Logout：退出身份中心会话并回到已登记的子站地址。
     */
    public function logout(): void
    {
        $clientId = trim((string) ($_GET['client_id'] ?? $_POST['client_id'] ?? ''));
        $postLogout = trim((string) ($_GET['post_logout_redirect_uri'] ?? $_POST['post_logout_redirect_uri'] ?? ''));
        $state = (string) ($_GET['state'] ?? $_POST['state'] ?? '');
        $redirectTo = '';
        if ($clientId !== '' && $postLogout !== '') {
            $client = OAuthService::findClientByClientId($clientId);
            if ($client && OAuthService::redirectAllowed($client, $postLogout)) {
                $redirectTo = $postLogout;
            }
        }
        $user = Auth::user();
        if ($user) {
            Audit::log('auth.logout', '通过应用发起退出登录', $user, 'user', $user['id']);
        }
        Auth::logout();
        unset($_SESSION['oauth_pending'], $_SESSION['oauth_consent_token']);
        if ($redirectTo !== '') {
            $params = $state !== '' ? ['state' => $state] : [];
            redirect(OAuthService::appendQuery($redirectTo, $params));
        }
        flash('success', '已安全退出。');
        redirect(route_url('/login'));
    }

    private function completeAuthorize(array $pending, array $client): void
    {
        $uid = Auth::id();
        $user = Auth::user();
        $code = OAuthService::issueAuthorizationCode(
            $client,
            $uid,
            (string) $pending['redirect_uri'],
            (array) $pending['scopes'],
            (string) $pending['nonce'],
            (string) $pending['code_challenge'],
            (string) $pending['code_challenge_method'],
            (int) ($_SESSION['iam_auth_time'] ?? time()),
            Auth::currentSessionHash(),
            client_ip()
        );
        Audit::log('oauth.authorize', '授权应用「' . $client['name'] . '」', $user, 'client', $client['id'], ['scopes' => $pending['scopes']]);
        unset($_SESSION['oauth_pending'], $_SESSION['oauth_consent_token']);
        $params = ['code' => $code];
        if (($pending['state'] ?? '') !== '') {
            $params['state'] = $pending['state'];
        }
        $params['iss'] = base_url();
        redirect(OAuthService::appendQuery((string) $pending['redirect_uri'], $params));
    }

    private function existingConsent(int $userId, int $clientRef): ?array
    {
        return Database::fetch('SELECT * FROM user_consents WHERE user_id = ? AND client_ref = ?', [$userId, $clientRef]);
    }

    private function saveConsent(int $userId, int $clientRef, array $scopes): void
    {
        $existing = $this->existingConsent($userId, $clientRef);
        $now = date('Y-m-d H:i:s');
        if ($existing) {
            $merged = array_values(array_unique(array_merge(OAuthService::normalizeScopes((string) $existing['scopes']), $scopes)));
            Database::run('UPDATE user_consents SET scopes = ?, updated_at = ? WHERE id = ?', [implode(' ', $merged), $now, (int) $existing['id']]);
            return;
        }
        Database::insert('user_consents', [
            'user_id' => $userId,
            'client_ref' => $clientRef,
            'scopes' => implode(' ', $scopes),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function redirectError(string $redirectUri, string $error, string $description, string $state): never
    {
        $params = ['error' => $error, 'error_description' => $description, 'iss' => base_url()];
        if ($state !== '') {
            $params['state'] = $state;
        }
        redirect(OAuthService::appendQuery($redirectUri, $params));
    }

    private function oauthError(OAuthException $e, bool $isClientAuthEndpoint = false): never
    {
        $headers = ['Pragma' => 'no-cache'];
        if ($e->oauthError === 'invalid_client' && $isClientAuthEndpoint) {
            $headers['WWW-Authenticate'] = 'Basic realm="Origir IAM"';
        }
        json_response(['error' => $e->oauthError, 'error_description' => $e->getMessage()], $e->httpStatus, $headers);
    }

    private function renderError(string $title, string $message, int $status, ?array $client = null): void
    {
        http_response_code($status);
        render('auth/oauth-error', [
            'pageTitle' => $title . ' · ' . setting('site_name', 'Origir IAM'),
            'errorTitle' => $title,
            'errorMessage' => $message,
            'errorCode' => $status,
            'client' => $client,
            'user' => Auth::user(),
        ], 'layouts/plain');
    }

    private function jsonCached(array $payload, string $cacheControl): never
    {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: ' . $cacheControl);
        header('Pragma: public');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
