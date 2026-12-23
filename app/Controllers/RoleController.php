<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\Rbac;

final class RoleController
{
    public function index(): void
    {
        Auth::requirePermission('roles.view', '/app/roles');
        $roles = Database::fetchAll(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS user_count,
                    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS permission_count
             FROM roles r ORDER BY r.is_system DESC, r.id ASC'
        );
        foreach ($roles as &$role) {
            $perms = Database::fetchAll(
                'SELECT p.slug, p.name FROM permissions p INNER JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = ? ORDER BY p.id',
                [(int) $role['id']]
            );
            $role['permissions'] = $perms;
            $role['is_super'] = $role['slug'] === Rbac::SUPER_ADMIN;
            if ($role['is_super']) {
                $role['permission_count'] = (int) Database::value('SELECT COUNT(*) FROM permissions');
            }
        }
        unset($role);
        $totalPermissions = (int) Database::value('SELECT COUNT(*) FROM permissions');
        render('admin/roles', [
            'pageTitle' => '角色权限 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'roles',
            'topbarTitle' => '角色与权限',
            'topbarSubtitle' => '通过角色组合权限，再把角色分配给用户',
            'topbarAction' => Auth::can('roles.manage') ? ['label' => '新建角色', 'href' => route_url('/app/roles/edit'), 'icon' => 'plus', 'style' => 'primary'] : null,
            'roles' => $roles,
            'totalPermissions' => $totalPermissions,
            'canManage' => Auth::can('roles.manage'),
        ], 'layouts/app');
    }

    public function edit(): void
    {
        Auth::requirePermission('roles.manage', '/app/roles');
        $id = (int) ($_GET['id'] ?? 0);
        $role = ['id' => 0, 'slug' => '', 'name' => '', 'description' => '', 'is_system' => 0];
        $selected = [];
        if ($id > 0) {
            $found = Database::fetch('SELECT * FROM roles WHERE id = ?', [$id]);
            if (!$found) {
                flash('error', '角色不存在。');
                redirect(route_url('/app/roles'));
            }
            $role = $found;
            $selected = array_map('intval', array_column(
                Database::fetchAll('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$id]),
                'permission_id'
            ));
        }
        $role['is_super'] = $role['slug'] === Rbac::SUPER_ADMIN;
        $isNew = $id === 0;
        if (isset($_SESSION['_role_old']) && is_array($_SESSION['_role_old'])) {
            $old = $_SESSION['_role_old'];
            unset($_SESSION['_role_old']);
            $role['name'] = (string) ($old['name'] ?? $role['name']);
            if (empty($role['is_system'])) {
                $role['slug'] = (string) ($old['slug'] ?? $role['slug']);
            }
            $role['description'] = (string) ($old['description'] ?? $role['description']);
            $selected = array_values(array_intersect(
                array_map('intval', (array) ($old['selected'] ?? [])),
                array_map('intval', array_column(Database::fetchAll('SELECT id FROM permissions'), 'id'))
            ));
        }
        render('admin/role-edit', [
            'pageTitle' => ($isNew ? '新建角色' : '编辑角色') . ' · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'roles',
            'topbarTitle' => $isNew ? '新建角色' : '编辑角色 · ' . $role['name'],
            'topbarSubtitle' => $isNew ? '定义一个可复用的权限集合' : '调整角色信息与包含的权限',
            'topbarAction' => ['label' => '返回角色列表', 'href' => route_url('/app/roles'), 'icon' => 'shield', 'style' => 'ghost'],
            'role' => $role,
            'isNew' => $isNew,
            'permissionGroups' => Rbac::permissionsGrouped(),
            'selected' => $selected,
            'memberCount' => $id > 0 ? (int) Database::value('SELECT COUNT(*) FROM user_roles WHERE role_id = ?', [$id]) : 0,
        ], 'layouts/app');
    }

    public function save(): void
    {
        Auth::requirePermission('roles.manage', '/app/roles');
        Csrf::requireValid(false);
        $id = (int) ($_POST['id'] ?? 0);
        $isNew = $id === 0;
        $existing = $isNew ? null : Database::fetch('SELECT * FROM roles WHERE id = ?', [$id]);
        if (!$isNew && !$existing) {
            flash('error', '角色不存在。');
            redirect(route_url('/app/roles'));
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $slug = trim((string) ($_POST['slug'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $errors = [];

        if ($name === '' || mb_strlen($name, 'UTF-8') > 30) {
            $errors[] = '角色名称需为 1–30 个字符。';
        }
        if (mb_strlen($description, 'UTF-8') > 200) {
            $errors[] = '角色说明不能超过 200 个字符。';
        }
        if ($existing && ((int) $existing['is_system'] === 1)) {
            $slug = (string) $existing['slug'];
        } else {
            if ($slug === '') {
                $slug = 'role_' . strtolower(substr(bin2hex(random_bytes(4)), 0, 8));
            }
            if (!preg_match('/^[a-z][a-z0-9_\-]{1,29}$/', $slug)) {
                $errors[] = '角色标识需为 2–30 位小写字母、数字、下划线或连字符，并以字母开头。';
            } elseif (Database::value('SELECT id FROM roles WHERE slug = ? AND id != ?', [$slug, $id]) !== null) {
                $errors[] = '该角色标识已被使用。';
            }
        }

        $permIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['permissions'] ?? [])), static fn (int $v): bool => $v > 0)));
        $validPermIds = array_map('intval', array_column(Database::fetchAll('SELECT id FROM permissions'), 'id'));
        $permIds = array_values(array_intersect($permIds, $validPermIds));
        if (($existing['slug'] ?? '') === Rbac::SUPER_ADMIN) {
            $permIds = $validPermIds;
        }
        if ($isNew && $permIds === []) {
            $errors[] = '请至少为角色选择一项权限。';
        }
        if ($errors !== []) {
            $_SESSION['_role_old'] = [
                'name' => $name,
                'slug' => $existing && (int) $existing['is_system'] === 1 ? (string) $existing['slug'] : $slug,
                'description' => $description,
                'selected' => $permIds,
            ];
            flash('error', implode(' ', $errors));
            redirect(route_url('/app/roles/edit', $isNew ? [] : ['id' => $id]));
        }

        $now = date('Y-m-d H:i:s');
        Database::transaction(static function () use ($isNew, $id, $slug, $name, $description, $permIds, $now, $existing): void {
            if ($isNew) {
                $roleId = Database::insert('roles', [
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'is_system' => 0,
                    'created_at' => $now,
                ]);
            } else {
                $roleId = $id;
                Database::run('UPDATE roles SET slug = ?, name = ?, description = ? WHERE id = ?', [$slug, $name, $description, $id]);
            }
            Database::run('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
            foreach ($permIds as $permId) {
                Database::run('INSERT OR IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$roleId, $permId]);
            }
        });
        $roleId = $isNew ? (int) Database::value('SELECT id FROM roles WHERE slug = ?', [$slug]) : $id;
        Audit::log($isNew ? 'role.create' : 'role.update', ($isNew ? '创建角色「' : '更新角色「') . $name . '」，包含 ' . count($permIds) . ' 项权限', Auth::user(), 'role', $roleId, ['permissions' => $permIds]);
        flash('success', $isNew ? '角色「' . $name . '」已创建。' : '角色「' . $name . '」已更新。');
        redirect(route_url('/app/roles'));
    }

    public function action(): void
    {
        Auth::requirePermission('roles.manage', '/app/roles');
        Csrf::requireValid(false);
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['role_id'] ?? 0);
        $role = Database::fetch('SELECT * FROM roles WHERE id = ?', [$id]);
        if (!$role) {
            flash('error', '角色不存在。');
            redirect(route_url('/app/roles'));
        }
        if ($action === 'delete') {
            if ((int) $role['is_system'] === 1) {
                flash('error', '系统内置角色不能删除。');
                redirect(route_url('/app/roles'));
            }
            $count = (int) Database::value('SELECT COUNT(*) FROM user_roles WHERE role_id = ?', [$id]);
            if ($count > 0) {
                flash('error', '角色「' . $role['name'] . '」仍分配给 ' . $count . ' 位用户，请先调整这些用户的角色后再删除。');
                redirect(route_url('/app/roles'));
            }
            if ((int) setting('default_role_id', 0) === $id) {
                flash('error', '该角色是默认注册角色，请先在系统设置中更换默认角色。');
                redirect(route_url('/app/roles'));
            }
            Database::run('DELETE FROM roles WHERE id = ?', [$id]);
            Audit::log('role.delete', '删除角色「' . $role['name'] . '」', Auth::user(), 'role', $id);
            flash('success', '角色「' . $role['name'] . '」已删除。');
            redirect(route_url('/app/roles'));
        }
        flash('error', '未知操作。');
        redirect(route_url('/app/roles'));
    }
}
