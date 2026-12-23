<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\AvatarService;
use Iam\Csrf;
use Iam\Database;
use Iam\Rbac;
use Iam\SecurityService;

final class AdminUserController
{
    public function index(): void
    {
        Auth::requirePermission('users.view', '/app/users');
        $q = trim((string) ($_GET['q'] ?? ''));
        $status = (string) ($_GET['status'] ?? '');
        $roleId = (int) ($_GET['role'] ?? 0);
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 15;

        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(LOWER(u.username) LIKE ? OR LOWER(u.email) LIKE ? OR LOWER(u.display_name) LIKE ? OR u.phone LIKE ?)';
            $like = '%' . strtolower($q) . '%';
            array_push($params, $like, $like, $like, '%' . $q . '%');
        }
        if (in_array($status, ['active', 'disabled'], true)) {
            $where[] = 'u.status = ?';
            $params[] = $status;
        }
        if ($roleId > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM user_roles ur2 WHERE ur2.user_id = u.id AND ur2.role_id = ?)';
            $params[] = $roleId;
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) Database::value('SELECT COUNT(*) FROM users u' . $whereSql, $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $users = Database::fetchAll(
            'SELECT u.* FROM users u' . $whereSql . ' ORDER BY u.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );
        $now = date('Y-m-d H:i:s');
        foreach ($users as &$u) {
            $u['roles'] = Rbac::userRoles((int) $u['id']);
            $u['session_count'] = (int) Database::value('SELECT COUNT(*) FROM user_sessions WHERE user_id = ? AND expires_at > ?', [(int) $u['id'], time()]);
        }
        unset($u);

        $summary = [
            'total' => (int) Database::value('SELECT COUNT(*) FROM users'),
            'active' => (int) Database::value("SELECT COUNT(*) FROM users WHERE status = 'active'"),
            'disabled' => (int) Database::value("SELECT COUNT(*) FROM users WHERE status != 'active'"),
            'online' => (int) Database::value('SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE expires_at > ?', [time()]),
            'new7' => (int) Database::value('SELECT COUNT(*) FROM users WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 7 * 86400)]),
        ];
        $roles = Database::fetchAll('SELECT id, slug, name FROM roles ORDER BY id');

        render('admin/users', [
            'pageTitle' => '用户管理 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'users',
            'topbarTitle' => '用户管理',
            'topbarSubtitle' => '查看与维护统一身份中心的所有用户账号',
            'topbarAction' => Auth::can('users.create') ? ['label' => '新建用户', 'href' => route_url('/app/users/new'), 'icon' => 'plus', 'style' => 'primary'] : null,
            'users' => $users,
            'roles' => $roles,
            'summary' => $summary,
            'q' => $q,
            'status' => $status,
            'roleId' => $roleId,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'perPage' => $perPage,
            'canEdit' => Auth::can('users.update') || Auth::can('users.assign_roles'),
            'registrationOpen' => setting_on('registration_open'),
        ], 'layouts/app');
    }

    public function create(): void
    {
        Auth::requirePermission('users.create', '/app/users/new');
        $roles = Database::fetchAll('SELECT id, slug, name, is_system FROM roles ORDER BY id');
        $errors = [];
        $old = [
            'username' => '',
            'email' => '',
            'display_name' => '',
            'status' => 'active',
            'role_ids' => [Rbac::defaultRoleId()],
        ];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::requireValid(false);
            $old = [
                'username' => trim((string) ($_POST['username'] ?? '')),
                'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
                'display_name' => trim((string) ($_POST['display_name'] ?? '')),
                'status' => (string) ($_POST['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active',
                'role_ids' => array_map('intval', (array) ($_POST['role_ids'] ?? [])),
            ];
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');
            $errors = $this->validateCore($old, true);
            $minLen = max(8, (int) setting('min_password_length', 8));
            if (strlen($password) < $minLen) {
                $errors['password'] = '密码至少需要 ' . $minLen . ' 位字符。';
            } elseif (strlen($password) > 72) {
                $errors['password'] = '密码不能超过 72 个字节。';
            } else {
                $issues = SecurityService::passwordIssues($password, ['username' => $old['username'], 'email' => $old['email']], setting_on('password_require_mixed', true));
                if ($issues !== []) {
                    $errors['password'] = $issues[0];
                }
            }
            if ($password !== $confirm) {
                $errors['password_confirm'] = '两次输入的密码不一致。';
            }
            $old['role_ids'] = $this->validRoleIds($old['role_ids']);
            if ($errors === []) {
                $now = date('Y-m-d H:i:s');
                $id = Database::transaction(static function () use ($old, $password, $now): int {
                    $id = Database::insert('users', [
                        'username' => $old['username'],
                        'email' => $old['email'],
                        'display_name' => $old['display_name'] !== '' ? $old['display_name'] : $old['username'],
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'status' => $old['status'],
                        'must_change_password' => (string) ($_POST['must_change_password'] ?? '') === '1' ? 1 : 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    Rbac::syncUserRoles($id, $old['role_ids']);
                    return $id;
                });
                $created = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
                Audit::log('user.create', '创建用户「' . $old['username'] . '」', Auth::user(), 'user', $id);
                flash('success', '用户「' . $old['username'] . '」已创建。');
                redirect(route_url('/app/users/edit', ['id' => $id]));
            }
            http_response_code(422);
        }
        render('admin/user-new', [
            'pageTitle' => '新建用户 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'users',
            'topbarTitle' => '新建用户',
            'topbarSubtitle' => '由管理员直接创建账号并分配初始角色',
            'roles' => $roles,
            'errors' => $errors,
            'old' => $old,
            'minPasswordLength' => max(8, (int) setting('min_password_length', 8)),
        ], 'layouts/app');
    }

    public function edit(): void
    {
        Auth::requirePermission('users.view', '/app/users');
        $id = (int) ($_GET['id'] ?? 0);
        $user = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$user) {
            http_response_code(404);
            render('errors/404', ['pageTitle' => '用户不存在 · ' . setting('site_name', 'Origir IAM')], 'layouts/app');
            return;
        }
        $roles = Database::fetchAll('SELECT id, slug, name, description, is_system FROM roles ORDER BY id');
        $userRoleIds = Rbac::userRoleIds($id);
        $user['roles'] = Rbac::userRoles($id);
        $sessions = Auth::can('grants.view')
            ? Database::fetchAll('SELECT * FROM user_sessions WHERE user_id = ? ORDER BY last_seen_at DESC', [$id])
            : [];
        $grants = Auth::can('grants.view')
            ? Database::fetchAll(
                'SELECT uc.*, c.name AS client_name, c.client_id AS oauth_client_id
                 FROM user_consents uc INNER JOIN oauth_clients c ON c.id = uc.client_ref
                 WHERE uc.user_id = ? ORDER BY uc.updated_at DESC',
                [$id]
            )
            : [];
        $activeTokens = (int) Database::value(
            'SELECT COUNT(*) FROM oauth_tokens WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ?',
            [$id, time()]
        );
        $isSelf = $id === Auth::id();
        $isSuper = Rbac::isSuperAdmin($id);
        $otherActiveSupers = (int) Database::value(
            "SELECT COUNT(DISTINCT u.id) FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.id
             INNER JOIN roles r ON r.id = ur.role_id
             WHERE r.slug = ? AND u.status = 'active' AND u.id != ?",
            [Rbac::SUPER_ADMIN, $id]
        );
        render('admin/user-edit', [
            'pageTitle' => $user['username'] . ' · 用户 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'users',
            'topbarTitle' => user_display_name($user),
            'topbarSubtitle' => '@' . $user['username'] . ' · ' . $user['email'],
            'topbarAction' => ['label' => '返回用户列表', 'href' => route_url('/app/users'), 'icon' => 'users', 'style' => 'ghost'],
            'editUser' => $user,
            'roles' => $roles,
            'userRoleIds' => $userRoleIds,
            'sessions' => $sessions,
            'grants' => $grants,
            'activeTokens' => $activeTokens,
            'isSelf' => $isSelf,
            'isSuper' => $isSuper,
            'otherActiveSupers' => $otherActiveSupers,
            'canUpdate' => Auth::can('users.update'),
            'canAssign' => Auth::can('users.assign_roles'),
            'canDelete' => Auth::can('users.delete'),
            'canGrants' => Auth::can('grants.view'),
            'minPasswordLength' => max(8, (int) setting('min_password_length', 8)),
        ], 'layouts/app');
    }

    public function update(): void
    {
        Auth::requirePermission('users.update', '/app/users');
        Csrf::requireValid(false);
        $id = (int) ($_POST['id'] ?? 0);
        $target = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$target) {
            flash('error', '用户不存在。');
            redirect(route_url('/app/users'));
        }
        $input = [
            'username' => trim((string) ($_POST['username'] ?? '')),
            'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
            'display_name' => trim((string) ($_POST['display_name'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'bio' => trim((string) ($_POST['bio'] ?? '')),
            'status' => (string) ($_POST['status'] ?? 'active') === 'disabled' ? 'disabled' : 'active',
        ];
        $errors = $this->validateCore($input, false);
        $password = (string) ($_POST['new_password'] ?? '');
        $minLen = max(8, (int) setting('min_password_length', 8));
        if ($password !== '') {
            if (strlen($password) < $minLen) {
                $errors['new_password'] = '新密码至少需要 ' . $minLen . ' 位字符。';
            } elseif (strlen($password) > 72) {
                $errors['new_password'] = '密码不能超过 72 个字节。';
            } else {
                $issues = SecurityService::passwordIssues($password, ['username' => $input['username'], 'email' => $input['email']], setting_on('password_require_mixed', true));
                if ($issues !== []) {
                    $errors['new_password'] = $issues[0];
                }
            }
        }
        $isSelf = $id === Auth::id();
        if ($input['status'] !== 'active' && $isSelf) {
            $errors['status'] = '不能停用当前登录的管理员账号。';
        }
        if ($input['status'] !== 'active' && Rbac::isSuperAdmin($id)) {
            $others = (int) Database::value(
                "SELECT COUNT(DISTINCT u.id) FROM users u INNER JOIN user_roles ur ON ur.user_id = u.id INNER JOIN roles r ON r.id = ur.role_id
                 WHERE r.slug = ? AND u.status = 'active' AND u.id != ?",
                [Rbac::SUPER_ADMIN, $id]
            );
            if ($others === 0) {
                $errors['status'] = '至少需要保留一个启用中的超级管理员。';
            }
        }
        if ($errors !== []) {
            flash('error', implode(' ', array_values($errors)));
            redirect(route_url('/app/users/edit', ['id' => $id]));
        }

        $now = date('Y-m-d H:i:s');
        $data = [
            'username' => $input['username'],
            'email' => $input['email'],
            'display_name' => $input['display_name'] !== '' ? $input['display_name'] : $input['username'],
            'phone' => $input['phone'],
            'bio' => $input['bio'],
            'status' => $input['status'],
            'updated_at' => $now,
        ];
        $passwordChanged = false;
        if ($password !== '') {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $data['must_change_password'] = (string) ($_POST['must_change_password'] ?? '') === '1' ? 1 : 0;
            $passwordChanged = true;
        }
        $set = implode(', ', array_map(static fn (string $col): string => $col . ' = ?', array_keys($data)));
        $params = array_values($data);
        $params[] = $id;
        Database::run('UPDATE users SET ' . $set . ' WHERE id = ?', $params);

        $revoked = 0;
        if ($input['status'] !== 'active') {
            $revoked = Auth::revokeOtherSessions($id, null);
        } elseif ($passwordChanged) {
            $revoked = $isSelf ? Auth::revokeOtherSessions($id, Auth::currentSessionHash()) : Auth::revokeOtherSessions($id, null);
        }
        if ($isSelf) {
            Auth::refresh();
        }
        Audit::log('user.update', '更新用户「' . $input['username'] . '」的资料' . ($passwordChanged ? '并重置了密码' : '') . ($revoked > 0 ? '，下线 ' . $revoked . ' 个会话' : ''), Auth::user(), 'user', $id);
        flash('success', '用户资料已保存。' . ($passwordChanged ? ' 新密码已生效。' : '') . ($revoked > 0 ? ' 已强制下线 ' . $revoked . ' 个会话。' : ''));
        redirect(route_url('/app/users/edit', ['id' => $id]));
    }

    public function roles(): void
    {
        Auth::requirePermission('users.assign_roles', '/app/users');
        Csrf::requireValid(false);
        $id = (int) ($_POST['id'] ?? 0);
        $target = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$target) {
            flash('error', '用户不存在。');
            redirect(route_url('/app/users'));
        }
        $roleIds = $this->validRoleIds(array_map('intval', (array) ($_POST['role_ids'] ?? [])));
        $superId = (int) Database::value('SELECT id FROM roles WHERE slug = ?', [Rbac::SUPER_ADMIN]);
        $hasSuperNow = Rbac::isSuperAdmin($id);
        $willHaveSuper = in_array($superId, $roleIds, true);
        if ($hasSuperNow && !$willHaveSuper) {
            $others = (int) Database::value(
                "SELECT COUNT(DISTINCT u.id) FROM users u INNER JOIN user_roles ur ON ur.user_id = u.id INNER JOIN roles r ON r.id = ur.role_id
                 WHERE r.slug = ? AND u.status = 'active' AND u.id != ?",
                [Rbac::SUPER_ADMIN, $id]
            );
            if ($others === 0) {
                flash('error', '至少需要保留一个启用中的超级管理员，无法移除最后一个超级管理员。');
                redirect(route_url('/app/users/edit', ['id' => $id]));
            }
        }
        Rbac::syncUserRoles($id, $roleIds);
        $isSelf = $id === Auth::id();
        if ($isSelf) {
            Auth::refresh();
        }
        Audit::log('user.update', '调整了用户「' . $target['username'] . '」的角色', Auth::user(), 'user', $id, ['role_ids' => $roleIds]);
        flash('success', '角色分配已更新。');
        redirect($isSelf && !Auth::can('users.view') ? Auth::homeUrl() : route_url('/app/users/edit', ['id' => $id]));
    }

    public function action(): void
    {
        Auth::requireLogin('/app/users');
        Csrf::requireValid(false);
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['user_id'] ?? 0);
        $target = Database::fetch('SELECT * FROM users WHERE id = ?', [$id]);
        if (!$target) {
            flash('error', '用户不存在。');
            redirect(route_url('/app/users'));
        }

        if ($action === 'revoke_session') {
            Auth::requirePermission('users.update', '/app/users');
            $sessionId = (int) ($_POST['session_id'] ?? 0);
            $session = Database::fetch('SELECT * FROM user_sessions WHERE id = ? AND user_id = ?', [$sessionId, $id]);
            if (!$session) {
                flash('error', '该登录会话不存在或已下线。');
                redirect(route_url('/app/users/edit', ['id' => $id]));
            }
            if (hash_equals((string) $session['session_hash'], Auth::currentSessionHash())) {
                flash('error', '不能在这里下线当前登录的会话，请使用“退出登录”。');
                redirect(route_url('/app/users/edit', ['id' => $id]));
            }
            Database::run('DELETE FROM user_sessions WHERE id = ?', [$sessionId]);
            Audit::log('session.revoke', '下线用户「' . $target['username'] . '」的一个登录会话', Auth::user(), 'user', $id);
            flash('success', '已下线该登录会话。');
            redirect(route_url('/app/users/edit', ['id' => $id]));
        }

        if ($action === 'revoke_sessions') {
            Auth::requirePermission('users.update', '/app/users');
            $self = $id === Auth::id();
            $count = $self
                ? Auth::revokeOtherSessions($id, Auth::currentSessionHash())
                : Auth::revokeOtherSessions($id, null);
            Audit::log('user.sessions_revoked', '强制下线用户「' . $target['username'] . '」的 ' . $count . ' 个会话', Auth::user(), 'user', $id);
            flash('success', $count > 0 ? '已下线「' . $target['username'] . '」的 ' . $count . ' 个登录会话。' : '该用户当前没有可下线的会话。');
            redirect(route_url('/app/users/edit', ['id' => $id]));
        }

        if ($action === 'delete') {
            Auth::requirePermission('users.delete', '/app/users');
            if ($id === Auth::id()) {
                flash('error', '不能删除当前登录的账号。');
                redirect(route_url('/app/users/edit', ['id' => $id]));
            }
            if (Rbac::isSuperAdmin($id)) {
                $others = (int) Database::value(
                    "SELECT COUNT(DISTINCT u.id) FROM users u INNER JOIN user_roles ur ON ur.user_id = u.id INNER JOIN roles r ON r.id = ur.role_id
                     WHERE r.slug = ? AND u.status = 'active' AND u.id != ?",
                    [Rbac::SUPER_ADMIN, $id]
                );
                if ($others === 0) {
                    flash('error', '不能删除最后一个超级管理员。');
                    redirect(route_url('/app/users/edit', ['id' => $id]));
                }
            }
            if (!empty($target['avatar'])) {
                AvatarService::delete($target['avatar']);
            }
            Database::run('DELETE FROM users WHERE id = ?', [$id]);
            Audit::log('user.delete', '删除用户「' . $target['username'] . '」', Auth::user(), 'user', $id, ['email' => $target['email']]);
            flash('success', '用户「' . $target['username'] . '」已永久删除。');
            redirect(route_url('/app/users'));
        }

        flash('error', '未知操作。');
        redirect(route_url('/app/users'));
    }

    /**
     * @return array<string,string>
     */
    private function validateCore(array $input, bool $creating): array
    {
        $errors = [];
        $id = (int) ($_POST['id'] ?? 0);
        $username = (string) $input['username'];
        $email = (string) $input['email'];
        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            $errors['username'] = '用户名需为 3–20 位字母、数字或下划线。';
        } elseif (Database::value('SELECT id FROM users WHERE LOWER(username) = ? AND id != ?', [strtolower($username), $id]) !== null) {
            $errors['username'] = '该用户名已被使用。';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $errors['email'] = '请输入有效的邮箱地址。';
        } elseif (Database::value('SELECT id FROM users WHERE LOWER(email) = ? AND id != ?', [$email, $id]) !== null) {
            $errors['email'] = '该邮箱已被其他账号使用。';
        }
        if (mb_strlen((string) $input['display_name'], 'UTF-8') > 40) {
            $errors['display_name'] = '昵称不能超过 40 个字符。';
        }
        $phone = (string) ($input['phone'] ?? '');
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{5,30}$/', $phone)) {
            $errors['phone'] = '手机号格式不正确。';
        }
        if (mb_strlen((string) ($input['bio'] ?? ''), 'UTF-8') > 200) {
            $errors['bio'] = '个人简介不能超过 200 个字符。';
        }
        return $errors;
    }

    private function validRoleIds(array $ids): array
    {
        $valid = array_map('intval', array_column(Database::fetchAll('SELECT id FROM roles'), 'id'));
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $v): bool => $v > 0)));
        return array_values(array_intersect($ids, $valid));
    }
}
