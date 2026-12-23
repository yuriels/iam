<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\OAuthException;
use Iam\OAuthService;

/**
 * 内置示例子站：模拟一个接入 IAM 的独立应用，完整走授权码 + PKCE 流程。
 */
final class DemoController
{
    public function index(): void
    {
        $client = $this->client();
        if (!$client) {
            $this->renderUnavailable('示例应用尚未配置，请管理员检查应用接入设置。');
            return;
        }
        $redirectUri = $this->redirectUri();
        if (!OAuthService::redirectAllowed($client, $redirectUri)) {
            $this->renderUnavailable('示例应用的回调地址尚未登记：' . $redirectUri . '。请管理员在“应用接入 → 示例应用”中重新保存，或在系统设置中重新保存站点地址。');
            return;
        }

        $demo = $_SESSION['demo'] ?? null;
        if (is_array($demo) && !empty($demo['tokens']['access_token'])) {
            $demo = $this->ensureFresh($demo);
            if ($demo !== null) {
                $this->renderSignedIn($client, $demo);
                return;
            }
            flash('info', '示例应用的登录已过期，请重新授权。');
        }
        $this->renderSignedOut($client);
    }

    public function login(): void
    {
        $client = $this->client();
        if (!$client) {
            flash('error', '示例应用尚未配置。');
            redirect(route_url('/demo'));
        }
        $redirectUri = $this->redirectUri();
        if (!OAuthService::redirectAllowed($client, $redirectUri)) {
            flash('error', '示例应用的回调地址未登记，请联系管理员检查设置。');
            redirect(route_url('/demo'));
        }
        require_once ROOT_PATH . '/sdk/php/IamClient.php';
        $sdk = $this->sdk($client, $redirectUri);
        $request = $sdk->createAuthorizationRequest();
        $_SESSION['demo_oauth'] = [
            'state' => $request['state'],
            'nonce' => $request['nonce'],
            'code_verifier' => $request['code_verifier'],
        ];
        redirect($request['url']);
    }

    public function callback(): void
    {
        $client = $this->client();
        $saved = $_SESSION['demo_oauth'] ?? null;
        unset($_SESSION['demo_oauth']);
        if (!$client || !is_array($saved)) {
            flash('error', '授权会话已过期，请重新发起登录。');
            redirect(route_url('/demo'));
        }
        if (!empty($_GET['error'])) {
            $message = (string) ($_GET['error_description'] ?? $_GET['error']);
            flash('error', '授权未完成：' . $message);
            redirect(route_url('/demo'));
        }
        $state = (string) ($_GET['state'] ?? '');
        if ($state === '' || !hash_equals((string) $saved['state'], $state)) {
            flash('error', 'state 校验失败，已拒绝本次回调。');
            redirect(route_url('/demo'));
        }
        $code = (string) ($_GET['code'] ?? '');
        if ($code === '') {
            flash('error', '回调缺少授权码。');
            redirect(route_url('/demo'));
        }
        try {
            // 与 sdk/php/IamClient.php 的 exchangeCode() 等价的本地调用（内置演示避免 HTTP 自请求）。
            $tokens = OAuthService::exchangeAuthorizationCode([
                'client_id' => $client['client_id'],
                'code' => $code,
                'redirect_uri' => $this->redirectUri(),
                'code_verifier' => (string) $saved['code_verifier'],
            ], client_ip(), user_agent());
            $row = OAuthService::findAccessToken((string) $tokens['access_token'], false);
            if (!$row) {
                throw new OAuthException('invalid_token', '新签发的令牌无法校验。', 400);
            }
            $claims = OAuthService::userInfo($row);
        } catch (OAuthException $e) {
            flash('error', '换取令牌失败：' . $e->getMessage());
            redirect(route_url('/demo'));
        }
        $_SESSION['demo'] = [
            'tokens' => $tokens,
            'user' => $claims,
            'scopes' => (string) ($tokens['scope'] ?? ''),
            'issued_at' => time(),
        ];
        flash('success', '统一登录成功，示例应用已获得你的授权。');
        redirect(route_url('/demo'));
    }

    public function refresh(): void
    {
        Csrf::requireValid(false);
        $client = $this->client();
        $demo = $_SESSION['demo'] ?? null;
        if (!$client || !is_array($demo) || empty($demo['tokens']['refresh_token'])) {
            flash('error', '没有可用的刷新令牌，请重新授权。');
            redirect(route_url('/demo'));
        }
        try {
            $_POST['client_id'] = $client['client_id'];
            $tokens = OAuthService::refresh(['refresh_token' => (string) $demo['tokens']['refresh_token']], client_ip(), user_agent());
            $row = OAuthService::findAccessToken((string) $tokens['access_token'], false);
            if (!$row) {
                throw new OAuthException('invalid_token', '刷新后的令牌无法校验。', 400);
            }
            $demo['tokens'] = $tokens;
            $demo['user'] = OAuthService::userInfo($row);
            $demo['scopes'] = (string) ($tokens['scope'] ?? '');
            $demo['issued_at'] = time();
            $_SESSION['demo'] = $demo;
            flash('success', '已使用刷新令牌换取新的访问令牌，旧刷新令牌已作废。');
        } catch (OAuthException $e) {
            unset($_SESSION['demo']);
            flash('error', '刷新失败：' . $e->getMessage());
        }
        redirect(route_url('/demo'));
    }

    public function profile(): void
    {
        Csrf::requireValid(false);
        $demo = $_SESSION['demo'] ?? null;
        if (!is_array($demo) || empty($demo['tokens']['access_token'])) {
            flash('error', '请先登录示例应用。');
            redirect(route_url('/demo'));
        }
        $row = OAuthService::findAccessToken((string) $demo['tokens']['access_token']);
        if (!$row) {
            unset($_SESSION['demo']);
            flash('error', '访问令牌已失效，请重新授权。');
            redirect(route_url('/demo'));
        }
        try {
            $demo['user'] = OAuthService::userInfo($row);
            $_SESSION['demo'] = $demo;
            flash('success', '已通过 /oauth/userinfo 重新获取最新用户信息。');
        } catch (OAuthException $e) {
            flash('error', $e->getMessage());
        }
        redirect(route_url('/demo'));
    }

    public function logout(): void
    {
        Csrf::requireValid(false);
        unset($_SESSION['demo'], $_SESSION['demo_oauth']);
        flash('success', '已退出示例子站，身份中心的主登录会话仍然保留。');
        redirect(route_url('/demo'));
    }

    private function ensureFresh(array $demo): ?array
    {
        $row = OAuthService::findAccessToken((string) $demo['tokens']['access_token']);
        if ($row) {
            try {
                $demo['user'] = OAuthService::userInfo($row);
                $_SESSION['demo'] = $demo;
                return $demo;
            } catch (OAuthException) {
                // 继续尝试刷新
            }
        }
        if (empty($demo['tokens']['refresh_token'])) {
            unset($_SESSION['demo']);
            return null;
        }
        $client = $this->client();
        if (!$client) {
            unset($_SESSION['demo']);
            return null;
        }
        try {
            $_POST['client_id'] = $client['client_id'];
            $tokens = OAuthService::refresh(['refresh_token' => (string) $demo['tokens']['refresh_token']], client_ip(), user_agent());
            $row = OAuthService::findAccessToken((string) $tokens['access_token'], false);
            if (!$row) {
                throw new OAuthException('invalid_token', '令牌无效。', 400);
            }
            $demo['tokens'] = $tokens;
            $demo['user'] = OAuthService::userInfo($row);
            $demo['scopes'] = (string) ($tokens['scope'] ?? '');
            $demo['issued_at'] = time();
            $_SESSION['demo'] = $demo;
            return $demo;
        } catch (OAuthException) {
            unset($_SESSION['demo']);
            return null;
        }
    }

    private function client(): ?array
    {
        $client = Database::fetch("SELECT * FROM oauth_clients WHERE slug = 'demo'");
        return ($client && !empty($client['enabled'])) ? $client : null;
    }

    private function redirectUri(): string
    {
        return route_url('/demo/callback');
    }

    private function sdk(array $client, string $redirectUri): \OrigirIam\IamClient
    {
        return new \OrigirIam\IamClient([
            'issuer' => base_url(),
            'client_id' => $client['client_id'],
            'redirect_uri' => $redirectUri,
            'scopes' => ['openid', 'profile', 'email', 'roles', 'permissions', 'offline_access'],
            'endpoints' => [
                'authorization_endpoint' => route_url('/oauth/authorize'),
                'token_endpoint' => route_url('/oauth/token'),
                'userinfo_endpoint' => route_url('/oauth/userinfo'),
                'end_session_endpoint' => route_url('/oauth/logout'),
                'revocation_endpoint' => route_url('/oauth/revoke'),
                'introspection_endpoint' => route_url('/oauth/introspect'),
                'jwks_uri' => route_url('/oauth/jwks.json'),
            ],
        ]);
    }

    private function renderSignedIn(array $client, array $demo): void
    {
        $tokens = $demo['tokens'];
        $access = (string) $tokens['access_token'];
        $user = $demo['user'];
        $expiresAt = (int) ($demo['issued_at'] ?? time()) + (int) ($tokens['expires_in'] ?? 0);
        $claims = json_encode($user, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        render('demo/index', [
            'pageTitle' => '示例应用 · ' . setting('site_name', 'Origir IAM'),
            'metaDescription' => '内置示例子站：OAuth 2.0 / OIDC 接入演示',
            'siteName' => (string) setting('site_name', 'Origir IAM'),
            'loggedIn' => true,
            'client' => $client,
            'user' => $user,
            'claimsJson' => (string) $claims,
            'accessTokenMasked' => substr($access, 0, 14) . '…' . substr($access, -6),
            'accessExpiresAt' => $expiresAt,
            'hasRefresh' => !empty($tokens['refresh_token']),
            'idTokenPresent' => !empty($tokens['id_token']),
            'scopes' => $demo['scopes'] ?? '',
            'iamLoggedIn' => Auth::check(),
            'iamUser' => Auth::user(),
            'demoUrl' => route_url('/demo'),
            'docsUrl' => route_url('/docs'),
            'homeUrl' => Auth::check() ? Auth::homeUrl() : null,
            'logoutUrl' => route_url('/oauth/logout', [
                'client_id' => $client['client_id'],
                'post_logout_redirect_uri' => route_url('/demo'),
            ]),
        ], 'layouts/public');
    }

    private function renderSignedOut(array $client): void
    {
        render('demo/index', [
            'pageTitle' => '示例应用 · ' . setting('site_name', 'Origir IAM'),
            'metaDescription' => '内置示例子站：OAuth 2.0 / OIDC 接入演示',
            'siteName' => (string) setting('site_name', 'Origir IAM'),
            'loggedIn' => false,
            'client' => $client,
            'user' => null,
            'claimsJson' => '',
            'accessTokenMasked' => '',
            'accessExpiresAt' => 0,
            'hasRefresh' => false,
            'idTokenPresent' => false,
            'scopes' => '',
            'iamLoggedIn' => Auth::check(),
            'iamUser' => Auth::user(),
            'demoUrl' => route_url('/demo'),
            'docsUrl' => route_url('/docs'),
            'homeUrl' => Auth::check() ? Auth::homeUrl() : null,
            'logoutUrl' => '',
        ], 'layouts/public');
    }

    private function renderUnavailable(string $message): void
    {
        render('demo/unavailable', [
            'pageTitle' => '示例应用 · ' . setting('site_name', 'Origir IAM'),
            'siteName' => (string) setting('site_name', 'Origir IAM'),
            'message' => $message,
            'demoUrl' => route_url('/demo'),
            'docsUrl' => route_url('/docs'),
            'iamLoggedIn' => Auth::check(),
            'homeUrl' => Auth::check() ? Auth::homeUrl() : null,
        ], 'layouts/public');
    }
}
