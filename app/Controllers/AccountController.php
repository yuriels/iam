<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\AvatarService;
use Iam\Csrf;
use Iam\Database;
use Iam\OAuthService;
use Iam\SecurityService;
use Iam\SocialAuthService;
use Iam\UploadException;

final class AccountController
{
    public function index(): void
    {
        Auth::requireLogin('/account');
        $uid = Auth::id();
        $user = $this->freshUser($uid);
        $sessions = Database::fetchAll(
            'SELECT * FROM user_sessions WHERE user_id = ? AND expires_at > ? ORDER BY last_seen_at DESC',
            [$uid, time()]
        );
        $currentHash = Auth::currentSessionHash();
        $grants = Database::fetchAll(
            'SELECT uc.*, c.name AS client_name, c.slug AS client_slug, c.client_id AS oauth_client_id
             FROM user_consents uc INNER JOIN oauth_clients c ON c.id = uc.client_ref
             WHERE uc.user_id = ? ORDER BY uc.updated_at DESC',
            [$uid]
        );
        $tokenStats = Database::fetch(
            'SELECT COUNT(*) AS active_count, MAX(last_used_at) AS last_used FROM oauth_tokens
             WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ?',
            [$uid, time()]
        ) ?: ['active_count' => 0, 'last_used' => null];
        $activeTokens = (int) Database::value(
            'SELECT COUNT(DISTINCT client_ref) FROM oauth_tokens WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ?',
            [$uid, time()]
        );
        $loginRecords = SecurityService::recentForUser($uid, 8);
        $since24 = date('Y-m-d H:i:s', time() - 86400);
        $since7 = date('Y-m-d H:i:s', time() - 7 * 86400);
        $accountSecurity = [
            'suspicious_7d' => (int) Database::value(
                "SELECT COUNT(*) FROM login_records WHERE user_id = ? AND status = 'success' AND risk_level IN ('medium', 'high') AND created_at >= ?",
                [$uid, $since7]
            ),
            'failed_24h' => (int) Database::value(
                "SELECT COUNT(*) FROM login_records WHERE user_id = ? AND status IN ('failed', 'locked') AND created_at >= ?",
                [$uid, $since24]
            ),
            'last_suspicious' => Database::fetch(
                "SELECT * FROM login_records WHERE user_id = ? AND status = 'success' AND risk_level IN ('medium', 'high') ORDER BY id DESC LIMIT 1",
                [$uid]
            ),
        ];

        $socialBindings = SocialAuthService::bindingsForUser($uid);
        $socialCatalog = SocialAuthService::catalog();
        $socialProviders = [];
        foreach ($socialCatalog as $key => $meta) {
            if (!empty($meta['enabled']) || isset($socialBindings[$key])) {
                $socialProviders[$key] = $meta;
            }
        }

        render('account/index', [
            'pageTitle' => '账户中心 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'account',
            'topbarTitle' => '账户中心',
            'topbarSubtitle' => '管理个人资料、账号绑定、登录密码、登录会话与已授权的接入应用',
            'user' => $user,
            'socialBindings' => $socialBindings,
            'socialCatalog' => $socialCatalog,
            'socialProviders' => $socialProviders,
            'sessions' => $sessions,
            'currentHash' => $currentHash,
            'grants' => $grants,
            'activeTokenCount' => (int) ($tokenStats['active_count'] ?? 0),
            'activeTokenApps' => $activeTokens,
            'tokenLastUsed' => $tokenStats['last_used'] ?? null,
            'minPasswordLength' => max(8, (int) setting('min_password_length', 8)),
            'passwordRequireMixed' => setting_on('password_require_mixed', true),
            'loginRecords' => $loginRecords,
            'accountSecurity' => $accountSecurity,
            'avatarMaxMb' => AvatarService::maxMb(),
            'avatarAvailable' => AvatarService::available(),
            'roles' => Auth::roles(),
        ], 'layouts/app');
    }

    public function update(): void
    {
        Auth::requireLogin('/account');
        Csrf::requireValid(false);
        $uid = Auth::id();
        $action = (string) ($_POST['action'] ?? '');
        $user = $this->freshUser($uid);

        switch ($action) {
            case 'profile':
                $this->updateProfile($user);
                break;
            case 'email':
                $this->updateEmail($user);
                break;
            case 'unbind_social':
                $this->unbindSocial($user, (string) ($_POST['provider'] ?? ''));
                break;
            case 'password':
                $this->updatePassword($user);
                break;
            case 'avatar':
                $this->updateAvatar($user);
                break;
            case 'remove_avatar':
                if (!empty($user['avatar'])) {
                    AvatarService::delete($user['avatar']);
                }
                Database::run('UPDATE users SET avatar = ?, updated_at = ? WHERE id = ?', ['', date('Y-m-d H:i:s'), $uid]);
                Auth::refresh();
                Audit::log('user.update', '移除个人头像', $user, 'user', $uid);
                flash('success', '头像已移除，已恢复为首字母头像。');
                redirect(route_url('/account') . '#avatar');
            case 'revoke_session':
                $this->revokeSession($user, (int) ($_POST['session_id'] ?? 0));
                break;
            case 'revoke_other_sessions':
                $count = Auth::revokeOtherSessions($uid, Auth::currentSessionHash());
                Audit::log('session.revoke', '下线了其他 ' . $count . ' 个登录会话', $user, 'user', $uid);
                flash('success', $count > 0 ? '已下线其他 ' . $count . ' 个登录会话。' : '没有其他需要下线的会话。');
                redirect(route_url('/account') . '#sessions');
            case 'revoke_grant':
                $this->revokeGrant($user, (int) ($_POST['client_ref'] ?? 0));
                break;
            default:
                flash('error', '未知操作。');
                redirect(route_url('/account'));
        }
    }

    private function freshUser(int $uid): array
    {
        return Database::fetch('SELECT * FROM users WHERE id = ?', [$uid]) ?? [];
    }

    private function updateProfile(array $user): void
    {
        $uid = (int) $user['id'];
        $username = trim((string) ($_POST['username'] ?? ''));
        $displayName = trim((string) ($_POST['display_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $bio = trim((string) ($_POST['bio'] ?? ''));
        $errors = [];

        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            $errors[] = '用户名需为 3–20 位字母、数字或下划线。';
        } elseif (Database::value('SELECT id FROM users WHERE LOWER(username) = ? AND id != ?', [strtolower($username), $uid]) !== null) {
            $errors[] = '该用户名已被使用。';
        }
        if (mb_strlen($displayName, 'UTF-8') > 40) {
            $errors[] = '昵称不能超过 40 个字符。';
        }
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{5,30}$/', $phone)) {
            $errors[] = '手机号格式不正确（仅支持数字、空格、+、- 与括号）。';
        }
        if (mb_strlen($bio, 'UTF-8') > 200) {
            $errors[] = '个人简介不能超过 200 个字符。';
        }
        if ($errors !== []) {
            flash('error', implode(' ', $errors));
            redirect(route_url('/account') . '#profile');
        }
        Database::run(
            'UPDATE users SET username = ?, display_name = ?, phone = ?, bio = ?, updated_at = ? WHERE id = ?',
            [$username, $displayName, $phone, $bio, date('Y-m-d H:i:s'), $uid]
        );
        Auth::refresh();
        Audit::log('user.update', '更新了个人资料', $user, 'user', $uid);
        flash('success', '个人资料已保存。');
        redirect(route_url('/account') . '#profile');
    }

    private function updateEmail(array $user): void
    {
        $uid = (int) $user['id'];
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $current = (string) ($_POST['current_password'] ?? '');

        if ($current === '' || !password_verify($current, (string) $user['password_hash'])) {
            flash('error', '当前密码不正确，无法更换绑定邮箱。');
            redirect(route_url('/account') . '#bindings');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            flash('error', '请输入有效的邮箱地址。');
            redirect(route_url('/account') . '#bindings');
        }
        if (strtolower((string) $user['email']) === $email) {
            flash('info', '新邮箱与当前绑定邮箱相同。');
            redirect(route_url('/account') . '#bindings');
        }
        if (Database::value('SELECT id FROM users WHERE LOWER(email) = ? AND id != ?', [$email, $uid]) !== null) {
            flash('error', '该邮箱已被其他账号绑定。');
            redirect(route_url('/account') . '#bindings');
        }

        Database::run(
            'UPDATE users SET email = ?, email_verified = 0, updated_at = ? WHERE id = ?',
            [$email, date('Y-m-d H:i:s'), $uid]
        );
        Auth::refresh();
        Audit::log('account.email_update', '更换了绑定邮箱', $user, 'user', $uid);
        flash('success', '绑定邮箱已更新，下次登录可以使用新邮箱或用户名。');
        redirect(route_url('/account') . '#bindings');
    }

    private function unbindSocial(array $user, string $provider): void
    {
        $uid = (int) $user['id'];
        if (!SocialAuthService::hasProvider($provider)) {
            flash('error', '未知的账号绑定类型。');
            redirect(route_url('/account') . '#bindings');
        }
        $label = SocialAuthService::providerLabel($provider);
        if (!SocialAuthService::unlink($uid, $provider)) {
            flash('error', '尚未绑定 ' . $label . ' 账号。');
            redirect(route_url('/account') . '#bindings');
        }
        Audit::log('social.unbind', '解绑了 ' . $label . ' 账号', $user, 'user', $uid, ['provider' => $provider]);
        flash('success', '已解绑 ' . $label . ' 账号。');
        redirect(route_url('/account') . '#bindings');
    }

    private function updatePassword(array $user): void
    {
        $uid = (int) $user['id'];
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');
        $minLen = max(8, (int) setting('min_password_length', 8));

        if (!password_verify($current, (string) $user['password_hash'])) {
            flash('error', '当前密码不正确。');
            redirect(route_url('/account') . '#password');
        }
        if (strlen($new) < $minLen) {
            flash('error', '新密码至少需要 ' . $minLen . ' 位字符。');
            redirect(route_url('/account') . '#password');
        }
        if (strlen($new) > 72) {
            flash('error', '新密码不能超过 72 个字节。');
            redirect(route_url('/account') . '#password');
        }
        $issues = SecurityService::passwordIssues($new, ['username' => (string) $user['username'], 'email' => (string) $user['email']], setting_on('password_require_mixed', true));
        if ($issues !== []) {
            flash('error', $issues[0]);
            redirect(route_url('/account') . '#password');
        }
        if ($new !== $confirm) {
            flash('error', '两次输入的新密码不一致。');
            redirect(route_url('/account') . '#password');
        }
        if (hash_equals($current, $new)) {
            flash('error', '新密码不能与当前密码相同。');
            redirect(route_url('/account') . '#password');
        }
        Database::run(
            'UPDATE users SET password_hash = ?, must_change_password = 0, updated_at = ? WHERE id = ?',
            [password_hash($new, PASSWORD_DEFAULT), date('Y-m-d H:i:s'), $uid]
        );
        $revoked = Auth::revokeOtherSessions($uid, Auth::currentSessionHash());
        Auth::refresh();
        Audit::log('auth.password_changed', '修改了登录密码，并下线其他 ' . $revoked . ' 个会话', $user, 'user', $uid);
        flash('success', '登录密码已更新，其他设备上的登录会话已全部下线。');
        redirect(route_url('/account') . '#password');
    }

    private function updateAvatar(array $user): void
    {
        $uid = (int) $user['id'];
        try {
            $relative = AvatarService::upload($_FILES['avatar'] ?? [], $uid);
        } catch (UploadException $e) {
            flash('error', $e->getMessage());
            redirect(route_url('/account') . '#avatar');
        }
        $oldAvatar = (string) ($user['avatar'] ?? '');
        Database::run('UPDATE users SET avatar = ?, updated_at = ? WHERE id = ?', [$relative, date('Y-m-d H:i:s'), $uid]);
        if ($oldAvatar !== '' && $oldAvatar !== $relative) {
            AvatarService::delete($oldAvatar);
        }
        Auth::refresh();
        Audit::log('user.update', '更新了个人头像', $user, 'user', $uid);
        flash('success', '头像已更新。');
        redirect(route_url('/account') . '#avatar');
    }

    private function revokeSession(array $user, int $sessionId): void
    {
        $uid = (int) $user['id'];
        $row = Database::fetch('SELECT * FROM user_sessions WHERE id = ? AND user_id = ?', [$sessionId, $uid]);
        if (!$row) {
            flash('error', '会话不存在或已下线。');
            redirect(route_url('/account') . '#sessions');
        }
        $isCurrent = hash_equals((string) $row['session_hash'], Auth::currentSessionHash());
        Database::run('DELETE FROM user_sessions WHERE id = ?', [$sessionId]);
        Audit::log('session.revoke', $isCurrent ? '退出了当前登录会话' : '下线了一个登录会话', $user, 'user', $uid);
        if ($isCurrent) {
            Auth::logout();
            flash('success', '当前会话已退出。');
            redirect(route_url('/login'));
        }
        flash('success', '已下线所选登录会话。');
        redirect(route_url('/account') . '#sessions');
    }

    private function revokeGrant(array $user, int $clientRef): void
    {
        $client = Database::fetch('SELECT * FROM oauth_clients WHERE id = ?', [$clientRef]);
        if (!$client) {
            flash('error', '应用不存在。');
            redirect(route_url('/account') . '#apps');
        }
        $count = OAuthService::revokeGrant((int) $user['id'], $clientRef);
        Audit::log('grant.revoke', '撤销了对应用「' . $client['name'] . '」的授权', $user, 'client', $clientRef, ['revoked_tokens' => $count]);
        flash('success', '已撤销对「' . $client['name'] . '」的授权，相关令牌同时失效。');
        redirect(route_url('/account') . '#apps');
    }
}
