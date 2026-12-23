<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\OAuthService;

final class GrantController
{
    public function index(): void
    {
        Auth::requirePermission('grants.view', '/app/grants');
        $now = time();
        $consents = Database::fetchAll(
            'SELECT uc.*, u.username, u.display_name, u.avatar, u.status AS user_status,
                    c.name AS client_name, c.client_id AS oauth_client_id, c.slug AS client_slug, c.enabled AS client_enabled
             FROM user_consents uc
             INNER JOIN users u ON u.id = uc.user_id
             INNER JOIN oauth_clients c ON c.id = uc.client_ref
             ORDER BY uc.updated_at DESC, uc.id DESC LIMIT 100'
        );
        $tokens = Database::fetchAll(
            'SELECT t.*, u.username, u.display_name, u.avatar, c.name AS client_name, c.client_id AS oauth_client_id, c.slug AS client_slug
             FROM oauth_tokens t
             INNER JOIN oauth_clients c ON c.id = t.client_ref
             LEFT JOIN users u ON u.id = t.user_id
             WHERE t.revoked_at IS NULL AND t.expires_at > ?
             ORDER BY t.created_at DESC, t.id DESC LIMIT 100',
            [$now]
        );
        $sessions = Database::fetchAll(
            'SELECT s.*, u.username, u.display_name, u.avatar, u.status AS user_status
             FROM user_sessions s INNER JOIN users u ON u.id = s.user_id
             WHERE s.expires_at > ?
             ORDER BY s.last_seen_at DESC, s.id DESC LIMIT 100',
            [$now]
        );
        $summary = [
            'consents' => (int) Database::value('SELECT COUNT(*) FROM user_consents'),
            'access_tokens' => (int) Database::value("SELECT COUNT(*) FROM oauth_tokens WHERE token_type = 'access' AND revoked_at IS NULL AND expires_at > ?", [$now]),
            'refresh_tokens' => (int) Database::value("SELECT COUNT(*) FROM oauth_tokens WHERE token_type = 'refresh' AND revoked_at IS NULL AND expires_at > ?", [$now]),
            'sessions' => (int) Database::value('SELECT COUNT(*) FROM user_sessions WHERE expires_at > ?', [$now]),
            'revoked_total' => (int) Database::value('SELECT COUNT(*) FROM oauth_tokens WHERE revoked_at IS NOT NULL'),
        ];
        render('admin/grants', [
            'pageTitle' => '授权与会话 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'grants',
            'topbarTitle' => '授权与会话',
            'topbarSubtitle' => '查看用户授权关系、有效令牌与登录会话，并可即时撤销',
            'consents' => $consents,
            'tokens' => $tokens,
            'sessions' => $sessions,
            'summary' => $summary,
            'canRevoke' => Auth::can('grants.revoke'),
            'currentSessionHash' => Auth::currentSessionHash(),
        ], 'layouts/app');
    }

    public function action(): void
    {
        Auth::requirePermission('grants.revoke', '/app/grants');
        Csrf::requireValid(false);
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'revoke_consent') {
            $id = (int) ($_POST['consent_id'] ?? 0);
            $consent = Database::fetch(
                'SELECT uc.*, u.username, c.name AS client_name FROM user_consents uc INNER JOIN users u ON u.id = uc.user_id INNER JOIN oauth_clients c ON c.id = uc.client_ref WHERE uc.id = ?',
                [$id]
            );
            if (!$consent) {
                flash('error', '授权记录不存在。');
                redirect(route_url('/app/grants') . '#consents');
            }
            $count = OAuthService::revokeGrant((int) $consent['user_id'], (int) $consent['client_ref']);
            Audit::log('grant.revoke', '撤销用户「' . $consent['username'] . '」对「' . $consent['client_name'] . '」的授权，吊销 ' . $count . ' 枚令牌', Auth::user(), 'client', $consent['client_ref'], ['user_id' => $consent['user_id']]);
            flash('success', '已撤销该授权，并吊销相关令牌 ' . $count . ' 枚。');
            redirect(route_url('/app/grants') . '#consents');
        }

        if ($action === 'revoke_token') {
            $id = (int) ($_POST['token_id'] ?? 0);
            $token = Database::fetch(
                'SELECT t.*, c.name AS client_name FROM oauth_tokens t INNER JOIN oauth_clients c ON c.id = t.client_ref WHERE t.id = ?',
                [$id]
            );
            if (!$token || $token['revoked_at'] !== null) {
                flash('error', '令牌不存在或已失效。');
                redirect(route_url('/app/grants') . '#tokens');
            }
            if ($token['token_type'] === 'refresh') {
                OAuthService::revokeFamily((string) $token['family_id']);
                $msg = '已吊销该刷新令牌及其所属的全部令牌。';
            } else {
                Database::run('UPDATE oauth_tokens SET revoked_at = ? WHERE id = ?', [time(), $id]);
                $msg = '已吊销该访问令牌。';
            }
            Audit::log('oauth.revoke', '管理员吊销了应用「' . $token['client_name'] . '」的 ' . ($token['token_type'] === 'refresh' ? '刷新令牌' : '访问令牌'), Auth::user(), 'client', $token['client_ref']);
            flash('success', $msg);
            redirect(route_url('/app/grants') . '#tokens');
        }

        if ($action === 'revoke_session') {
            $id = (int) ($_POST['session_id'] ?? 0);
            $session = Database::fetch('SELECT s.*, u.username FROM user_sessions s INNER JOIN users u ON u.id = s.user_id WHERE s.id = ?', [$id]);
            if (!$session) {
                flash('error', '会话不存在或已下线。');
                redirect(route_url('/app/grants') . '#sessions');
            }
            $isSelf = hash_equals((string) $session['session_hash'], Auth::currentSessionHash());
            Database::run('DELETE FROM user_sessions WHERE id = ?', [$id]);
            Audit::log('session.revoke', '管理员下线用户「' . $session['username'] . '」的登录会话', Auth::user(), 'user', $session['user_id']);
            if ($isSelf) {
                Auth::logout();
                flash('success', '当前登录会话已退出。');
                redirect(route_url('/login'));
            }
            flash('success', '已下线该登录会话。');
            redirect(route_url('/app/grants') . '#sessions');
        }

        if ($action === 'revoke_user_sessions') {
            $userId = (int) ($_POST['user_id'] ?? 0);
            $target = Database::fetch('SELECT id, username FROM users WHERE id = ?', [$userId]);
            if (!$target) {
                flash('error', '用户不存在。');
                redirect(route_url('/app/grants') . '#sessions');
            }
            $self = $userId === Auth::id();
            $count = $self
                ? Auth::revokeOtherSessions($userId, Auth::currentSessionHash())
                : Auth::revokeOtherSessions($userId, null);
            Audit::log('session.revoke', '管理员强制下线用户「' . $target['username'] . '」的 ' . $count . ' 个会话', Auth::user(), 'user', $userId);
            flash('success', $count > 0 ? '已下线「' . $target['username'] . '」的 ' . $count . ' 个登录会话。' : '该用户当前没有可下线的会话。');
            redirect(route_url('/app/grants') . '#sessions');
        }

        flash('error', '未知操作。');
        redirect(route_url('/app/grants'));
    }
}
