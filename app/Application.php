<?php
declare(strict_types=1);

namespace Iam;

use Iam\Controllers\AccountController;
use Iam\Controllers\AdminController;
use Iam\Controllers\AdminUserController;
use Iam\Controllers\ApiController;
use Iam\Controllers\AuditController;
use Iam\Controllers\AuthController;
use Iam\Controllers\ClientController;
use Iam\Controllers\DemoController;
use Iam\Controllers\DocsController;
use Iam\Controllers\GrantController;
use Iam\Controllers\InstallController;
use Iam\Controllers\OAuthController;
use Iam\Controllers\RoleController;
use Iam\Controllers\SecurityController;
use Iam\Controllers\SettingsController;
use Iam\Controllers\SocialController;
use Iam\Controllers\SystemsController;
use Iam\Controllers\UpdateController;
use Throwable;

final class Application
{
    public function __construct(private string $nonce)
    {
    }

    public function run(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = $this->resolvePath();

        try {
            if ($path === '/__rewrite_check') {
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                echo 'iam-rewrite-ok';
                return;
            }

            if (!is_installed()) {
                if ($path === '/install' || str_starts_with($path, '/install/')) {
                    (new InstallController())->handle($method, $path);
                    return;
                }
                if (request_wants_json() || str_starts_with($path, '/api/') || str_starts_with($path, '/oauth/') || $path === '/.well-known/openid-configuration') {
                    json_error('系统尚未安装，请先访问安装向导。', 503);
                }
                redirect(install_url('/install'));
            }

            Auth::boot();

            // 被要求修改初始密码的账号，在改密前只能访问账户中心的改密入口。
            if (Auth::check() && Auth::mustChangePassword() && !in_array($path, ['/account', '/logout'], true)) {
                $isProtocol = str_starts_with($path, '/api/')
                    || (str_starts_with($path, '/oauth/') && !in_array($path, ['/oauth/authorize', '/oauth/logout'], true));
                if ($isProtocol || request_wants_json()) {
                    json_error('请先修改初始密码后再继续操作。', 403, ['error' => 'password_change_required']);
                }
                flash('info', '管理员要求你先修改登录密码，完成后即可继续使用其他功能。');
                redirect(route_url('/account') . '#password');
            }

            $this->dispatch($method, $path);
        } catch (Throwable $e) {
            $this->handleException($e, $path);
        }
    }

    private function resolvePath(): string
    {
        $r = $_GET['r'] ?? null;
        if (is_string($r) && $r !== '') {
            $decoded = parse_url($r, PHP_URL_PATH);
            $path = '/' . trim((string) $decoded, '/');
            return $path === '/' ? '/' : $path;
        }

        $uri = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
        $uri = '/' . ltrim($uri, '/');
        $base = app_base_path();
        if ($base !== '' && ($uri === $base || str_starts_with($uri, $base . '/'))) {
            $uri = substr($uri, strlen($base));
        }
        $path = '/' . trim($uri, '/');
        if ($path === '/' || $path === '/index.php') {
            return '/';
        }
        return $path;
    }

    private function dispatch(string $method, string $path): void
    {
        if ($method === 'OPTIONS' && (str_starts_with($path, '/oauth/') || str_starts_with($path, '/api/') || $path === '/.well-known/openid-configuration')) {
            OAuthService::applyCors();
            http_response_code(204);
            return;
        }

        if ($path === '/' && $method === 'GET') {
            redirect(Auth::check() ? Auth::homeUrl() : route_url('/login'));
        }
        if ($path === '/admin' && $method === 'GET') {
            redirect(route_url('/app'));
        }

        // ---------- 认证入口 ----------
        if ($path === '/login') {
            $controller = new AuthController();
            if ($method === 'GET') {
                $controller->showLogin();
                return;
            }
            if ($method === 'POST') {
                $controller->login();
                return;
            }
        }
        if ($path === '/register') {
            $controller = new AuthController();
            if ($method === 'GET') {
                $controller->showRegister();
                return;
            }
            if ($method === 'POST') {
                $controller->register();
                return;
            }
        }
        if ($path === '/logout' && $method === 'POST') {
            (new AuthController())->logout();
            return;
        }

        // ---------- 第三方账号登录 / 绑定 ----------
        if (preg_match('~^/auth/social/([a-z0-9]+)$~', $path, $m) && $method === 'GET') {
            (new SocialController())->start($m[1]);
            return;
        }
        if (preg_match('~^/auth/social/([a-z0-9]+)/callback$~', $path, $m) && $method === 'GET') {
            (new SocialController())->callback($m[1]);
            return;
        }
        if (preg_match('~^/account/social/([a-z0-9]+)$~', $path, $m) && $method === 'GET') {
            (new SocialController())->bind($m[1]);
            return;
        }

        // ---------- OAuth 2.0 / OIDC 协议端点 ----------
        if ($path === '/.well-known/openid-configuration' && $method === 'GET') {
            (new OAuthController())->discovery();
            return;
        }
        if ($path === '/oauth/jwks.json' && $method === 'GET') {
            (new OAuthController())->jwks();
            return;
        }
        if ($path === '/oauth/authorize' && $method === 'GET') {
            (new OAuthController())->authorize();
            return;
        }
        if ($path === '/oauth/authorize/decision' && $method === 'POST') {
            (new OAuthController())->decision();
            return;
        }
        if ($path === '/oauth/token' && $method === 'POST') {
            (new OAuthController())->token();
            return;
        }
        if ($path === '/oauth/userinfo' && in_array($method, ['GET', 'POST'], true)) {
            (new OAuthController())->userinfo();
            return;
        }
        if ($path === '/oauth/introspect' && $method === 'POST') {
            (new OAuthController())->introspect();
            return;
        }
        if ($path === '/oauth/revoke' && $method === 'POST') {
            (new OAuthController())->revoke();
            return;
        }
        if ($path === '/oauth/logout' && in_array($method, ['GET', 'POST'], true)) {
            (new OAuthController())->logout();
            return;
        }

        // ---------- 公开页面与 API ----------
        if ($path === '/api/v1/me' && $method === 'GET') {
            (new ApiController())->me();
            return;
        }
        if ($path === '/docs' && $method === 'GET') {
            (new DocsController())->index();
            return;
        }
        if ($path === '/systems' && $method === 'GET') {
            (new SystemsController())->legacy();
            return;
        }
        if ($path === '/demo' && $method === 'GET') {
            (new DemoController())->index();
            return;
        }
        if ($path === '/demo/login' && $method === 'GET') {
            (new DemoController())->login();
            return;
        }
        if ($path === '/demo/callback' && $method === 'GET') {
            (new DemoController())->callback();
            return;
        }
        if ($path === '/demo/refresh' && $method === 'POST') {
            (new DemoController())->refresh();
            return;
        }
        if ($path === '/demo/profile' && $method === 'POST') {
            (new DemoController())->profile();
            return;
        }
        if ($path === '/demo/logout' && $method === 'POST') {
            (new DemoController())->logout();
            return;
        }

        // ---------- 账户中心 ----------
        if ($path === '/account') {
            $controller = new AccountController();
            if ($method === 'GET') {
                $controller->index();
                return;
            }
            if ($method === 'POST') {
                $controller->update();
                return;
            }
        }

        // ---------- 管理台 ----------
        if ($path === '/app' && $method === 'GET') {
            (new AdminController())->dashboard();
            return;
        }
        if ($path === '/app/users' && $method === 'GET') {
            (new AdminUserController())->index();
            return;
        }
        if ($path === '/app/users/new' && in_array($method, ['GET', 'POST'], true)) {
            (new AdminUserController())->create();
            return;
        }
        if ($path === '/app/users/edit' && $method === 'GET') {
            (new AdminUserController())->edit();
            return;
        }
        if ($path === '/app/users/update' && $method === 'POST') {
            (new AdminUserController())->update();
            return;
        }
        if ($path === '/app/users/roles' && $method === 'POST') {
            (new AdminUserController())->roles();
            return;
        }
        if ($path === '/app/users/action' && $method === 'POST') {
            (new AdminUserController())->action();
            return;
        }
        if ($path === '/app/roles' && $method === 'GET') {
            (new RoleController())->index();
            return;
        }
        if ($path === '/app/roles/edit' && $method === 'GET') {
            (new RoleController())->edit();
            return;
        }
        if ($path === '/app/roles/save' && $method === 'POST') {
            (new RoleController())->save();
            return;
        }
        if ($path === '/app/roles/action' && $method === 'POST') {
            (new RoleController())->action();
            return;
        }
        if ($path === '/app/clients' && $method === 'GET') {
            (new ClientController())->index();
            return;
        }
        if ($path === '/app/clients/edit' && in_array($method, ['GET', 'POST'], true)) {
            (new ClientController())->edit();
            return;
        }
        if ($path === '/app/clients/view' && $method === 'GET') {
            (new ClientController())->view();
            return;
        }
        if ($path === '/app/clients/action' && $method === 'POST') {
            (new ClientController())->action();
            return;
        }
        if ($path === '/app/systems' && $method === 'GET') {
            (new SystemsController())->index();
            return;
        }
        if ($path === '/app/grants' && $method === 'GET') {
            (new GrantController())->index();
            return;
        }
        if ($path === '/app/grants/action' && $method === 'POST') {
            (new GrantController())->action();
            return;
        }
        if ($path === '/app/audit' && $method === 'GET') {
            (new AuditController())->index();
            return;
        }
        if ($path === '/app/security' && $method === 'GET') {
            (new SecurityController())->index();
            return;
        }
        if ($path === '/app/security/action' && $method === 'POST') {
            (new SecurityController())->action();
            return;
        }
        if ($path === '/app/settings') {
            $controller = new SettingsController();
            if ($method === 'GET') {
                $controller->index();
                return;
            }
            if ($method === 'POST') {
                $controller->update();
                return;
            }
        }
        if ($path === '/app/docs' && $method === 'GET') {
            redirect(route_url('/docs'));
        }
        if ($path === '/app/updates') {
            $controller = new UpdateController();
            if ($method === 'GET') {
                $controller->index();
                return;
            }
            if ($method === 'POST') {
                $controller->action();
                return;
            }
        }
        if ($path === '/app/updates/backup' && $method === 'GET') {
            (new UpdateController())->backup();
            return;
        }

        if (str_starts_with($path, '/api/')) {
            json_error('接口不存在。', 404);
        }
        if (str_starts_with($path, '/oauth/')) {
            json_response(['error' => 'invalid_request', 'error_description' => '接口不存在。'], 404);
        }
        if (str_starts_with($path, '/install')) {
            redirect(route_url('/'));
        }

        http_response_code(404);
        render('errors/404', ['pageTitle' => '页面不存在 · ' . setting('site_name', 'Origir IAM')], 'layouts/plain');
    }

    private function handleException(Throwable $e, string $path): void
    {
        app_log('unhandled exception', [
            'message' => $e->getMessage(),
            'file' => $e->getFile() . ':' . $e->getLine(),
            'path' => $path,
        ]);
        if (!headers_sent()) {
            http_response_code(500);
        }
        if (str_starts_with($path, '/api/') || str_starts_with($path, '/oauth/') || $path === '/.well-known/openid-configuration') {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['error' => 'server_error', 'error_description' => '服务器开小差了，请稍后重试。', 'ok' => false], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (request_wants_json()) {
            json_error('服务器开小差了，请稍后重试。', 500);
        }
        if (!headers_sent() && headers_list() === []) {
            header('Content-Type: text/html; charset=utf-8');
        }
        $siteName = is_installed() ? (string) setting('site_name', 'Origir IAM') : 'Origir IAM';
        try {
            render('errors/500', [
                'pageTitle' => '服务器错误 · ' . $siteName,
                'detail' => !empty(config('debug')) ? $e->getMessage() : null,
            ], 'layouts/plain');
        } catch (Throwable) {
            echo '服务器开小差了，请稍后重试。';
        }
    }
}
