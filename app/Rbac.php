<?php
declare(strict_types=1);

namespace Iam;

final class Rbac
{
    public const SUPER_ADMIN = 'super_admin';
    public const DEFAULT_MEMBER = 'member';

    public static function userRoleIds(int $userId): array
    {
        $rows = Database::fetchAll('SELECT role_id FROM user_roles WHERE user_id = ?', [$userId]);
        return array_map(static fn (array $r): int => (int) $r['role_id'], $rows);
    }

    public static function userRoleSlugs(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT r.slug FROM roles r INNER JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ? ORDER BY r.id',
            [$userId]
        );
        return array_map(static fn (array $r): string => (string) $r['slug'], $rows);
    }

    public static function userRoles(int $userId): array
    {
        return Database::fetchAll(
            'SELECT r.id, r.slug, r.name, r.description, r.is_system
             FROM roles r INNER JOIN user_roles ur ON ur.role_id = r.id
             WHERE ur.user_id = ? ORDER BY r.id',
            [$userId]
        );
    }

    public static function userPermissionSlugs(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT DISTINCT p.slug FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             INNER JOIN user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.user_id = ? ORDER BY p.slug',
            [$userId]
        );
        return array_map(static fn (array $r): string => (string) $r['slug'], $rows);
    }

    public static function isSuperAdmin(int $userId): bool
    {
        return in_array(self::SUPER_ADMIN, self::userRoleSlugs($userId), true);
    }

    public static function permissionsGrouped(): array
    {
        $rows = Database::fetchAll('SELECT id, slug, name, group_name, description FROM permissions ORDER BY id');
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['group_name']][] = $row;
        }
        return $grouped;
    }

    public static function assignRole(int $userId, int $roleId): void
    {
        Database::run('INSERT OR IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, $roleId]);
    }

    public static function syncUserRoles(int $userId, array $roleIds): void
    {
        $roleIds = array_values(array_unique(array_filter(array_map('intval', $roleIds), static fn (int $id): bool => $id > 0)));
        Database::transaction(static function () use ($userId, $roleIds): void {
            Database::run('DELETE FROM user_roles WHERE user_id = ?', [$userId]);
            foreach ($roleIds as $roleId) {
                $exists = Database::value('SELECT id FROM roles WHERE id = ?', [$roleId]);
                if ($exists !== null) {
                    Database::run('INSERT OR IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, $roleId]);
                }
            }
        });
    }

    public static function defaultRoleId(): int
    {
        $configured = (int) setting('default_role_id', 0);
        if ($configured > 0 && Database::value('SELECT id FROM roles WHERE id = ?', [$configured]) !== null) {
            return $configured;
        }
        $id = (int) Database::value('SELECT id FROM roles WHERE slug = ?', [self::DEFAULT_MEMBER]);
        if ($id === 0) {
            $id = (int) Database::value('SELECT id FROM roles ORDER BY id ASC LIMIT 1');
        }
        return $id;
    }

    /**
     * 判断某个用户是否被允许使用指定应用。
     */
    public static function clientAllowsUser(array $client, int $userId): bool
    {
        $mode = (string) ($client['access_mode'] ?? 'all');
        if ($mode === 'all') {
            return true;
        }
        if ($mode === 'roles') {
            $roles = self::decodeIds((string) ($client['access_roles'] ?? '[]'));
            return array_intersect($roles, self::userRoleIds($userId)) !== [];
        }
        if ($mode === 'users') {
            $users = self::decodeIds((string) ($client['access_users'] ?? '[]'));
            return in_array($userId, $users, true);
        }
        return false;
    }

    public static function decodeIds(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $decoded), static fn (int $id): bool => $id > 0)));
    }

    public static function decodeStrings(string $json): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map(static fn ($v): string => trim((string) $v), $decoded), static fn (string $v): bool => $v !== '')));
    }
}
