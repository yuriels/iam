<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Auth;
use Iam\Csrf;
use Iam\Installer;
use Iam\Requirements;
use Iam\SecurityService;
use Throwable;

final class InstallController
{
    public function handle(string $method, string $path): void
    {
        if (has_partial_install()) {
            http_response_code(500);
            render('errors/install-partial', ['pageTitle' => '安装未完成 · Origir IAM'], 'layouts/install');
            return;
        }

        if ($path === '/install' && $method === 'GET') {
            $this->index();
            return;
        }
        if ($path === '/install/site' && $method === 'POST') {
            $this->saveSite();
            return;
        }
        if ($path === '/install/finish' && $method === 'POST') {
            $this->finish();
            return;
        }

        http_response_code(404);
        render('errors/404', ['pageTitle' => '页面不存在 · Origir IAM'], 'layouts/plain');
    }

    private function index(): void
    {
        if (is_installed()) {
            redirect(route_url('/'));
        }
        $checks = Requirements::checks();
        $failures = Requirements::failures($checks);
        $step = (int) ($_GET['step'] ?? 1);
        if ($step < 1 || $step > 3) {
            $step = 1;
        }
        if ($step > 1 && $failures !== []) {
            flash('error', '请先解决环境检查中未通过的项目。');
            redirect(install_url('/install'));
        }
        $site = $_SESSION['install']['site'] ?? null;
        if ($step === 3 && !is_array($site)) {
            redirect(install_url('/install', ['step' => 2]));
        }
        $old = ($step === 2 && is_array($site)) ? $this->siteToOld($site) : $this->defaultSite();
        $this->renderPage($step, $checks, $failures, is_array($site) ? $site : null, [], $old);
    }

    private function saveSite(): void
    {
        $checks = Requirements::checks();
        $failures = Requirements::failures($checks);
        if ($failures !== []) {
            flash('error', '请先解决环境检查中未通过的项目。');
            redirect(install_url('/install'));
        }
        $old = $this->formOld($_POST);
        if (!Csrf::check()) {
            http_response_code(419);
            $this->renderPage(2, $checks, $failures, null, ['_form' => '页面已过期，请重新提交。'], $old);
            return;
        }
        [$site, $errors] = $this->validateSite($_POST);
        if ($errors !== []) {
            http_response_code(422);
            $this->renderPage(2, $checks, $failures, null, $errors, $old);
            return;
        }
        $_SESSION['install']['site'] = $site;
        redirect(install_url('/install', ['step' => 3]));
    }

    private function finish(): void
    {
        $checks = Requirements::checks();
        $failures = Requirements::failures($checks);
        $site = $_SESSION['install']['site'] ?? null;
        if (!is_array($site)) {
            redirect(install_url('/install', ['step' => 2]));
        }
        $old = [
            'username' => trim((string) ($_POST['username'] ?? 'admin')),
            'admin_email' => trim((string) ($_POST['admin_email'] ?? '')),
        ];
        $errors = [];
        if (!Csrf::check()) {
            $errors['_form'] = '页面已过期，请重新提交。';
        }
        $username = $old['username'];
        $email = strtolower($old['admin_email']);
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            $errors['username'] = '用户名需为 3–20 位字母、数字或下划线。';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['admin_email'] = '请输入有效的管理员邮箱地址。';
        }
        if (strlen($password) < 10) {
            $errors['password'] = '管理员密码至少需要 10 位字符。';
        } elseif (strlen($password) > 72) {
            $errors['password'] = '密码不能超过 72 个字节。';
        } else {
            $issues = SecurityService::passwordIssues($password, ['username' => $username, 'email' => $email], true);
            if ($issues !== []) {
                $errors['password'] = $issues[0];
            }
        }
        if ($password !== $confirm) {
            $errors['password_confirm'] = '两次输入的密码不一致。';
        }

        if ($errors === []) {
            $site['admin_email'] = $email;
            try {
                $result = Installer::install($site, $username, $password);
                unset($_SESSION['install']);
                Auth::login((int) $result['admin_id']);
                $_SESSION['iam_auth_time'] = time();
                flash('success', '安装完成，欢迎来到 ' . $site['site_name'] . '。');
                redirect(route_url('/app'));
            } catch (Throwable $e) {
                app_log('install failed', ['message' => $e->getMessage()]);
                $errors['_form'] = $e->getMessage();
            }
        }

        http_response_code(422);
        $this->renderPage(3, $checks, $failures, $site, $errors, $old);
    }

    /**
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    private function validateSite(array $input): array
    {
        $errors = [];
        $name = trim((string) ($input['site_name'] ?? ''));
        $nameLen = mb_strlen($name, 'UTF-8');
        if ($nameLen < 1 || $nameLen > 40) {
            $errors['site_name'] = '站点名称需为 1–40 个字符。';
        }

        $description = trim((string) ($input['site_description'] ?? ''));
        if (mb_strlen($description, 'UTF-8') > 120) {
            $errors['site_description'] = '站点描述不能超过 120 个字符。';
        }

        $url = rtrim(trim((string) ($input['site_url'] ?? '')), '/');
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            $errors['site_url'] = '请填写完整的站点地址，例如 https://iam.example.com。';
        } else {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = (string) ($parts['host'] ?? '');
            $path = rtrim((string) ($parts['path'] ?? ''), '/');
            $expectedBase = app_base_path();
            if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                $errors['site_url'] = '站点地址必须以 http:// 或 https:// 开头。';
            } elseif (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
                $errors['site_url'] = '站点地址不能包含查询参数、锚点或账号信息。';
            } elseif ($path !== $expectedBase) {
                $suffix = $expectedBase === '' ? '域名根目录（末尾不要带路径）' : '需要以 ' . $expectedBase . ' 结尾';
                $errors['site_url'] = '站点地址的路径与当前访问位置不一致，' . $suffix . '。';
            }
        }

        $pretty = (string) ($input['pretty_urls'] ?? '0') === '1';

        return [[
            'site_name' => $name,
            'site_description' => $description !== '' ? $description : '用户信息与统一身份认证服务。',
            'site_url' => $url,
            'pretty_urls' => $pretty,
        ], $errors];
    }

    private function defaultSite(): array
    {
        return [
            'site_name' => 'Origir IAM',
            'site_description' => '用户信息与统一身份认证服务。',
            'site_url' => detect_site_url(),
            'pretty_urls' => '0',
        ];
    }

    private function formOld(array $input): array
    {
        return [
            'site_name' => trim((string) ($input['site_name'] ?? '')),
            'site_description' => trim((string) ($input['site_description'] ?? '')),
            'site_url' => trim((string) ($input['site_url'] ?? '')),
            'pretty_urls' => (string) ($input['pretty_urls'] ?? '0') === '1' ? '1' : '0',
        ];
    }

    private function siteToOld(array $site): array
    {
        return [
            'site_name' => (string) $site['site_name'],
            'site_description' => (string) ($site['site_description'] ?? ''),
            'site_url' => (string) $site['site_url'],
            'pretty_urls' => !empty($site['pretty_urls']) ? '1' : '0',
        ];
    }

    private function renderPage(int $step, array $checks, array $failures, ?array $site, array $errors, array $old): void
    {
        render('install/index', [
            'pageTitle' => '安装向导 · Origir IAM',
            'step' => $step,
            'checks' => $checks,
            'failures' => $failures,
            'site' => $site,
            'errors' => $errors,
            'old' => $old,
            'pageScript' => 'install.js',
            'jsConfig' => [
                'rewriteProbeUrl' => app_base_path() . '/__rewrite_check',
            ],
        ], 'layouts/install');
    }
}
