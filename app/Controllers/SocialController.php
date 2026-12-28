<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Database;
use Iam\LoginService;
use Iam\SecurityService;
use Iam\SocialAuthService;
use RuntimeException;
use Throwable;

final class SocialController
{
    /**
     * 登录页发起第三方登录。
     */
    public function start(string $provider): void
    {
        if (!SocialAuthService::hasProvider($provider) || !SocialAuthService::isEnabled($provider)) {
            flash('error', '该第三方登录方式未启用或配置不完整。');
            redirect(route_url('/login'));
        }
        if (Auth::check()) {
            redirect(Auth::pullReturnUrl(Auth::homeUrl()));
        }
        if (SecurityService::blockedForIp(client_ip()) !== null) {
            flash('error', '当前网络地址已被限制登录，请联系管理员。');
            redirect(route_url('/login'));
        }
        $state = SocialAuthService::createState($provider, 'login');
        redirect(SocialAuthService::authorizeUrl($provider, $state));
    }

    /**
     * 账户中心发起第三方账号绑定。
     */
    public function bind(string $provider): void
    {
        Auth::requireLogin('/account');
        if (!SocialAuthService::hasProvider($provider) || !SocialAuthService::isEnabled($provider)) {
            flash('error', '该第三方账号绑定方式未启用或配置不完整。');
            redirect(route_url('/account') . '#bindings');
        }
        $state = SocialAuthService::createState($provider, 'bind', Auth::id());
        redirect(SocialAuthService::authorizeUrl($provider, $state));
    }

    /**
     * 第三方服务统一回调：根据 state 中记录的模式完成登录或绑定。
     */
    public function callback(string $provider): void
    {
        $state = trim((string) ($_GET['state'] ?? ''));
        $entry = SocialAuthService::hasProvider($provider) && $state !== ''
            ? SocialAuthService::consumeState($state, $provider)
            : null;

        if (!SocialAuthService::hasProvider($provider) || !SocialAuthService::isEnabled($provider)) {
            flash('error', '该第三方登录方式未启用或配置不完整。');
            redirect(Auth::check() ? route_url('/account') . '#bindings' : route_url('/login'));
        }

        $loggedIn = Auth::check();
        if ($entry === null) {
            flash('error', '授权请求已过期或状态校验失败，请重新发起。');
            redirect($loggedIn ? route_url('/account') . '#bindings' : route_url('/login'));
        }

        $mode = (string) ($entry['mode'] ?? 'login') === 'bind' ? 'bind' : 'login';
        $target = $mode === 'bind' ? route_url('/account') . '#bindings' : route_url('/login');

        if ($mode === 'bind') {
            if (!$loggedIn || (int) ($entry['user_id'] ?? 0) !== Auth::id()) {
                flash('error', '当前登录状态已变化，请重新登录后再绑定账号。');
                redirect(route_url('/login'));
            }
        }

        if (SecurityService::blockedForIp(client_ip()) !== null) {
            flash('error', '当前网络地址已被限制，无法完成第三方账号操作。');
            redirect($target);
        }

        $error = trim((string) ($_GET['error'] ?? ''));
        if ($error !== '') {
            if ($error === 'access_denied') {
                flash('info', '已取消第三方账号授权。');
            } else {
                $message = mb_substr(trim(strip_tags((string) ($_GET['error_description'] ?? $error))), 0, 120, 'UTF-8');
                flash('error', '第三方账号授权未完成' . ($message !== '' ? '：' . $message : '。'));
            }
            redirect($target);
        }

        $code = trim((string) ($_GET['code'] ?? ''));
        if ($code === '') {
            flash('error', '第三方服务未返回授权码，请重试。');
            redirect($target);
        }

        $label = SocialAuthService::providerLabel($provider);
        try {
            $profile = SocialAuthService::fetchProfile($provider, $code);
        } catch (Throwable $e) {
            app_log('social oauth failed', [
                'provider' => $provider,
                'mode' => $mode,
                'error' => $e->getMessage(),
            ]);
            flash('error', $e instanceof RuntimeException ? $e->getMessage() : '第三方账号授权失败，请稍后重试。');
            redirect($target);
        }

        if ($mode === 'bind') {
            $this->finishBind($provider, $profile);
            return;
        }
        $this->finishLogin($provider, $profile);
    }

    private function finishBind(string $provider, array $profile): void
    {
        $user = Auth::user();
        if ($user === null) {
            flash('error', '请先登录后再绑定账号。');
            redirect(route_url('/login'));
        }
        $label = SocialAuthService::providerLabel($provider);
        try {
            $result = SocialAuthService::bind((int) $user['id'], $provider, $profile);
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirect(route_url('/account') . '#bindings');
        } catch (Throwable $e) {
            app_log('social bind failed', ['provider' => $provider, 'error' => $e->getMessage()]);
            flash('error', '绑定失败，请稍后重试。');
            redirect(route_url('/account') . '#bindings');
        }
        Audit::log(
            'social.bind',
            ($result['updated'] ? '更新了已绑定的 ' : '绑定了 ') . $label . ' 账号',
            $user,
            'user',
            $user['id'],
            ['provider' => $provider]
        );
        flash('success', $result['updated'] ? $label . ' 账号资料已更新。' : '已成功绑定 ' . $label . ' 账号。');
        redirect(route_url('/account') . '#bindings');
    }

    private function finishLogin(string $provider, array $profile): void
    {
        $label = SocialAuthService::providerLabel($provider);
        $identity = SocialAuthService::findIdentity($provider, (string) ($profile['id'] ?? ''));
        if ($identity === null) {
            Audit::log(
                'social.login_failed',
                '尝试使用未绑定的 ' . $label . ' 账号登录',
                null,
                'social',
                $provider,
                ['provider' => $provider]
            );
            flash('info', '该 ' . $label . ' 账号尚未绑定本站账号。请先使用账号密码登录，再到“账户中心 → 账号绑定”中完成绑定。');
            redirect(route_url('/login'));
        }

        $user = Database::fetch('SELECT * FROM users WHERE id = ?', [(int) $identity['user_id']]);
        if ($user === null || ($user['status'] ?? '') !== 'active') {
            flash('error', '该 ' . $label . ' 账号绑定的用户不存在或已被停用，请联系管理员。');
            redirect(route_url('/login'));
        }

        if (isset($profile['id']) && (string) $profile['id'] !== '') {
            SocialAuthService::touchBinding($identity, $profile);
        }

        $result = LoginService::complete($user, (string) $user['username'], false, [
            'summary' => '通过 ' . $label . ' 登录成功',
            'reason' => 'social_login',
            'audit_meta' => ['provider' => $provider],
        ]);
        if ($result['must_change_password']) {
            redirect(route_url('/account') . '#password');
        }
        redirect(Auth::pullReturnUrl(Auth::homeUrl()));
    }
}
