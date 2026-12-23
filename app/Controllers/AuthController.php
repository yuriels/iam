<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\RateLimiter;
use Iam\Rbac;
use Iam\SecurityService;

final class AuthController
{
    /** 用户不存在时也执行一次 password_verify，避免通过响应时间枚举账号。 */
    private const DUMMY_HASH = '$2y$10$F.lJotmNWep3bVmsPIrIHOOCs3BrJZrX1FOVMuGVoDP5frUgQnzs.';

    public function showLogin(): void
    {
        if (Auth::check()) {
            redirect(Auth::pullReturnUrl(Auth::homeUrl()));
        }
        $prefill = $_SESSION['_auth_prefill'] ?? [];
        unset($_SESSION['_auth_prefill']);
        if (!is_array($prefill)) {
            $prefill = [];
        }
        render('auth/login', [
            'pageTitle' => '登录 · ' . setting('site_name', 'Origir IAM'),
            'metaDescription' => '登录 ' . setting('site_name', 'Origir IAM') . ' 统一身份中心',
            'prefill' => ['username' => (string) ($prefill['username'] ?? '')],
            'registerOpen' => setting_on('registration_open'),
        ], 'layouts/entry');
    }

    public function login(): void
    {
        Csrf::requireValid(false);
        $identifier = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $remember = (string) ($_POST['remember'] ?? '') === '1';
        $ip = client_ip();
        $ua = user_agent();
        $lower = strtolower($identifier);

        if ($identifier === '' || $password === '') {
            $_SESSION['_auth_prefill'] = ['username' => $identifier];
            flash('error', '请输入账号和密码。');
            redirect(route_url('/login'));
        }

        $maxAttempts = SecurityService::loginMaxAttempts();
        $lockMinutes = SecurityService::loginLockMinutes();
        $window = $lockMinutes * 60;
        $ipBucket = 'login:ip:' . $ip;
        $pairBucket = 'login:' . $ip . ':' . $lower;

        // 1) IP 黑名单：管理员封禁或自动封禁的地址直接拒绝。
        $block = SecurityService::blockedForIp($ip);
        if ($block !== null) {
            $minutes = max(1, (int) ceil(((int) $block['expires_at'] - time()) / 60));
            SecurityService::recordLogin([
                'identifier' => $identifier, 'ip' => $ip, 'user_agent' => $ua,
                'status' => 'blocked', 'risk_level' => 'high', 'flags' => ['ip_blocked'], 'reason' => 'ip_blocked',
            ]);
            Audit::log('auth.login_blocked', '已拦截黑名单 IP 的登录尝试（' . $identifier . '）', null, 'user', $identifier);
            $_SESSION['_auth_prefill'] = ['username' => $identifier];
            flash('error', '当前网络地址已被限制登录，请在 ' . $minutes . ' 分钟后再试或联系管理员。');
            redirect(route_url('/login'));
        }

        // 2) 单 IP 失败上限：防止同一来源对多个账号进行撞库。
        if (RateLimiter::tooMany($ipBucket, SecurityService::loginIpMaxAttempts())) {
            $minutes = max(1, (int) ceil(RateLimiter::retryAfter($ipBucket) / 60));
            SecurityService::recordLogin([
                'identifier' => $identifier, 'ip' => $ip, 'user_agent' => $ua,
                'status' => 'blocked', 'risk_level' => 'high', 'flags' => ['rate_limited'], 'reason' => 'ip_rate_limited',
            ]);
            Audit::log('auth.login_blocked', 'IP 登录失败次数过多，已暂时拦截：' . $identifier, null, 'user', $identifier);
            $_SESSION['_auth_prefill'] = ['username' => $identifier];
            flash('error', '当前网络登录尝试过于频繁，请在 ' . $minutes . ' 分钟后再试。');
            redirect(route_url('/login'));
        }

        // 3) 同一 IP + 账号组合限流。
        if (RateLimiter::tooMany($pairBucket, $maxAttempts)) {
            $minutes = max(1, (int) ceil(RateLimiter::retryAfter($pairBucket) / 60));
            SecurityService::recordLogin([
                'identifier' => $identifier, 'ip' => $ip, 'user_agent' => $ua,
                'status' => 'blocked', 'risk_level' => 'medium', 'flags' => ['rate_limited'], 'reason' => 'pair_rate_limited',
            ]);
            Audit::log('auth.login_failed', '登录被限流（同一 IP 与账号失败次数过多）：' . $identifier, null, 'user', $identifier);
            $_SESSION['_auth_prefill'] = ['username' => $identifier];
            flash('error', '尝试次数过多，请在 ' . $minutes . ' 分钟后再试。');
            redirect(route_url('/login'));
        }

        $user = Database::fetch(
            'SELECT * FROM users WHERE LOWER(username) = ? OR LOWER(email) = ? LIMIT 1',
            [$lower, $lower]
        );

        // 4) 账号级锁定：即使攻击者更换 IP，也不能继续猜解被锁定的账号。
        if ($user !== null) {
            $acctBucket = 'login:acct:' . (int) $user['id'];
            if (RateLimiter::tooMany($acctBucket, $maxAttempts)) {
                $minutes = max(1, (int) ceil(RateLimiter::retryAfter($acctBucket) / 60));
                SecurityService::recordLogin([
                    'user_id' => (int) $user['id'], 'identifier' => $identifier, 'ip' => $ip, 'user_agent' => $ua,
                    'status' => 'locked', 'risk_level' => 'high', 'flags' => ['account_locked'], 'reason' => 'account_locked',
                ]);
                Audit::log('auth.login_blocked', '账号处于登录锁定期：' . $identifier, null, 'user', $user['id']);
                $_SESSION['_auth_prefill'] = ['username' => $identifier];
                flash('error', '该账号因连续登录失败已被临时锁定，请在 ' . $minutes . ' 分钟后再试。');
                redirect(route_url('/login'));
            }
        }

        // 5) 校验密码：账号不存在或已停用时也走一次哈希校验，统一报错与耗时。
        $hash = $user !== null ? (string) $user['password_hash'] : self::DUMMY_HASH;
        $passwordOk = password_verify($password, $hash);
        $ok = $user !== null && ($user['status'] ?? 'active') === 'active' && $passwordOk;
        if (!$ok) {
            $userId = $user !== null ? (int) $user['id'] : null;
            RateLimiter::hit($pairBucket, $window);
            RateLimiter::hit($ipBucket, $window);
            if ($userId !== null) {
                RateLimiter::hit('login:acct:' . $userId, $window);
            }
            SecurityService::recordLogin([
                'user_id' => $userId, 'identifier' => $identifier, 'ip' => $ip, 'user_agent' => $ua,
                'status' => 'failed', 'risk_level' => 'low', 'flags' => [], 'reason' => 'bad_credentials',
            ]);
            $_SESSION['_auth_prefill'] = ['username' => $identifier];
            if ($userId !== null && RateLimiter::tooMany('login:acct:' . $userId, $maxAttempts)) {
                SecurityService::recordLogin([
                    'user_id' => $userId, 'identifier' => $identifier, 'ip' => $ip, 'user_agent' => $ua,
                    'status' => 'locked', 'risk_level' => 'high', 'flags' => ['account_locked'], 'reason' => 'account_locked',
                ]);
                Audit::log('auth.account_locked', '账号因连续登录失败被临时锁定：' . $identifier, $user, 'user', $userId, ['minutes' => $lockMinutes]);
                flash('error', '账号或密码不正确。连续失败次数过多，该账号已临时锁定 ' . $lockMinutes . ' 分钟。');
            } else {
                Audit::log('auth.login_failed', '登录失败：账号或密码不正确（' . $identifier . '）', $user, 'user', $userId ?? $identifier);
                flash('error', '账号或密码不正确。');
            }
            redirect(route_url('/login'));
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]);
        }
        RateLimiter::clear($pairBucket);
        RateLimiter::clear('login:acct:' . (int) $user['id']);

        // 登录成功前进行风险检测（基于历史成功登录与近期失败记录）。
        $risk = SecurityService::detectRisk($user, $identifier, $ip, $ua);

        $now = date('Y-m-d H:i:s');
        Database::run(
            'UPDATE users SET last_login_at = ?, last_login_ip = ?, login_count = login_count + 1, updated_at = ? WHERE id = ?',
            [$now, $ip, $now, (int) $user['id']]
        );
        Auth::login((int) $user['id'], $remember);
        $_SESSION['iam_auth_time'] = time();

        SecurityService::recordLogin([
            'user_id' => (int) $user['id'], 'identifier' => $identifier, 'ip' => $ip, 'user_agent' => $ua,
            'status' => 'success', 'risk_level' => $risk['level'], 'flags' => $risk['flags'], 'reason' => 'ok',
        ]);
        $flagText = $risk['flags'] !== [] ? ' · 风险信号：' . implode('、', SecurityService::flagLabels($risk['flags'])) : '';
        Audit::log('auth.login', '登录成功' . ($remember ? '（记住登录）' : '') . $flagText, $user, 'user', $user['id'], ['risk' => $risk['level'], 'flags' => $risk['flags']]);
        if ($risk['level'] !== 'low') {
            Audit::log('auth.login_suspicious', '检测到' . SecurityService::riskLabel($risk['level']) . '登录：' . $identifier . '（' . implode('、', SecurityService::flagLabels($risk['flags'])) . '）', $user, 'user', $user['id'], ['risk' => $risk['level'], 'flags' => $risk['flags'], 'ip' => $ip]);
        }

        if ((int) ($user['must_change_password'] ?? 0) === 1) {
            flash('info', '管理员要求你先更新密码，完成后即可继续使用其他功能。');
            redirect(route_url('/account') . '#password');
        }

        flash('success', '欢迎回来，' . user_display_name($user) . '。');
        if ($risk['level'] !== 'low' && (setting_on('new_device_alert', true) || $risk['level'] === 'high')) {
            $labels = implode('、', SecurityService::flagLabels($risk['flags']));
            flash('error', '安全提醒：本次登录检测到异常信号（' . $labels . '）。如果不是你本人操作，请立即修改密码并下线可疑会话。');
        }
        redirect(Auth::pullReturnUrl(Auth::homeUrl()));
    }

    public function showRegister(): void
    {
        if (Auth::check()) {
            redirect(Auth::pullReturnUrl(Auth::homeUrl()));
        }
        $this->renderRegister([], ['username' => '', 'email' => '', 'display_name' => '', 'invite_code' => '']);
    }

    public function register(): void
    {
        Csrf::requireValid(false);
        if (!setting_on('registration_open')) {
            flash('error', '站点当前未开放注册。');
            redirect(route_url('/register'));
        }
        $ip = client_ip();
        if (SecurityService::blockedForIp($ip) !== null) {
            flash('error', '当前网络地址已被限制注册，请联系管理员。');
            redirect(route_url('/register'));
        }
        $bucket = 'register:ip:' . $ip;
        if (RateLimiter::tooMany($bucket, 10)) {
            $minutes = max(1, (int) ceil(RateLimiter::retryAfter($bucket) / 60));
            flash('error', '注册请求过于频繁，请在 ' . $minutes . ' 分钟后再试。');
            redirect(route_url('/register'));
        }

        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $displayName = trim((string) ($_POST['display_name'] ?? ''));
        $inviteCode = trim((string) ($_POST['invite_code'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $old = ['username' => $username, 'email' => $email, 'display_name' => $displayName, 'invite_code' => $inviteCode];
        $minLen = max(8, (int) setting('min_password_length', 8));
        $errors = [];

        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            $errors['username'] = '用户名需为 3–20 位字母、数字或下划线。';
        } elseif (Database::value('SELECT id FROM users WHERE LOWER(username) = ?', [strtolower($username)]) !== null) {
            $errors['username'] = '该用户名已被使用，换一个试试。';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['email'] = '请输入有效的邮箱地址。';
        } elseif (Database::value('SELECT id FROM users WHERE LOWER(email) = ?', [$email]) !== null) {
            $errors['email'] = '该邮箱已被注册，可直接登录或更换邮箱。';
        }
        if (mb_strlen($displayName, 'UTF-8') > 40) {
            $errors['display_name'] = '昵称不能超过 40 个字符。';
        }
        if (setting_on('invite_required')) {
            $expected = (string) setting('invite_code', '');
            if ($expected === '' || !hash_equals($expected, $inviteCode)) {
                $errors['invite_code'] = '邀请码不正确。';
            }
        }
        if (strlen($password) < $minLen) {
            $errors['password'] = '密码至少需要 ' . $minLen . ' 位字符。';
        } elseif (strlen($password) > 72) {
            $errors['password'] = '密码不能超过 72 个字节。';
        } else {
            $issues = SecurityService::passwordIssues($password, ['username' => $username, 'email' => $email], setting_on('password_require_mixed', true));
            if ($issues !== []) {
                $errors['password'] = $issues[0];
            }
        }
        if ($password !== $confirm) {
            $errors['password_confirm'] = '两次输入的密码不一致。';
        }
        if ($errors !== []) {
            http_response_code(422);
            $this->renderRegister($errors, $old);
            return;
        }

        RateLimiter::hit($bucket, 3600);
        $now = date('Y-m-d H:i:s');
        try {
            $id = Database::transaction(static function () use ($username, $email, $displayName, $password, $now, $ip): int {
                $id = Database::insert('users', [
                    'username' => $username,
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'display_name' => $displayName !== '' ? $displayName : $username,
                    'status' => 'active',
                    'last_login_at' => $now,
                    'last_login_ip' => $ip,
                    'login_count' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $roleId = Rbac::defaultRoleId();
                if ($roleId > 0) {
                    Rbac::assignRole($id, $roleId);
                }
                return $id;
            });
        } catch (\Throwable $e) {
            app_log('register failed', ['error' => $e->getMessage()]);
            http_response_code(422);
            $errors['form'] = '注册失败，用户名或邮箱可能已被占用，请更换后重试。';
            $this->renderRegister($errors, $old);
            return;
        }

        $user = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
        Auth::login($id, false);
        $_SESSION['iam_auth_time'] = time();
        SecurityService::recordLogin([
            'user_id' => $id, 'identifier' => $username, 'ip' => $ip, 'user_agent' => user_agent(),
            'status' => 'success', 'risk_level' => 'low', 'flags' => ['register'], 'reason' => 'register',
        ]);
        Audit::log('auth.register', '新用户注册：' . $username, $user, 'user', $id);
        Audit::log('auth.login', '注册后自动登录', $user, 'user', $id);
        flash('success', '注册成功，欢迎加入 ' . (string) setting('site_name', 'Origir IAM') . '。');
        redirect(Auth::pullReturnUrl(Auth::homeUrl()));
    }

    private function renderRegister(array $errors, array $old): void
    {
        render('auth/register', [
            'pageTitle' => '注册 · ' . setting('site_name', 'Origir IAM'),
            'metaDescription' => '注册 ' . setting('site_name', 'Origir IAM') . ' 统一账号',
            'errors' => $errors,
            'old' => $old,
            'registrationOpen' => setting_on('registration_open'),
            'inviteRequired' => setting_on('invite_required'),
            'minPasswordLength' => max(8, (int) setting('min_password_length', 8)),
            'passwordRequireMixed' => setting_on('password_require_mixed', true),
        ], 'layouts/entry');
    }

    public function logout(): void
    {
        Csrf::requireValid(false);
        $user = Auth::user();
        if ($user) {
            Audit::log('auth.logout', '退出登录', $user, 'user', $user['id']);
        }
        Auth::logout();
        flash('success', '已安全退出。');
        redirect(route_url('/login'));
    }
}
