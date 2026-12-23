<?php
declare(strict_types=1);

namespace Iam;

/**
 * 已接入系统目录：统一整理 OAuth 应用的展示信息、访问范围与后台统计。
 */
final class AppDirectory
{
    public static function url(array $client): string
    {
        $home = trim((string) ($client['homepage_url'] ?? ''));
        if ($home !== '' && preg_match('~^https?://~i', $home)) {
            return $home;
        }
        if (($client['slug'] ?? '') === 'demo') {
            return route_url('/demo');
        }
        return '';
    }

    public static function host(string $url): string
    {
        if ($url === '') {
            return '';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        $host = (string) $parts['host'];
        if (!empty($parts['port'])) {
            $host .= ':' . (int) $parts['port'];
        }
        $path = trim((string) ($parts['path'] ?? ''), '/');
        return $host . ($path !== '' ? '/' . $path : '');
    }

    /**
     * @param array<string,mixed>|null $consent
     * @return array<string,mixed>
     */
    public static function present(array $client, ?array $consent = null): array
    {
        $url = self::url($client);
        $scopes = OAuthService::clientScopes($client);
        $scopeLabels = [];
        foreach ($scopes as $scope) {
            $scopeLabels[] = OAuthService::SCOPE_LABELS[$scope][0] ?? $scope;
        }
        return [
            'id' => (int) $client['id'],
            'name' => (string) $client['name'],
            'slug' => (string) $client['slug'],
            'description' => (string) ($client['description'] ?? ''),
            'url' => $url,
            'host' => self::host($url),
            'icon' => !empty($client['is_first_party']) ? 'fingerprint' : 'layers',
            'is_first_party' => !empty($client['is_first_party']),
            'is_public' => !empty($client['is_public']),
            'access_mode' => (string) ($client['access_mode'] ?? 'all'),
            'restricted' => ($client['access_mode'] ?? 'all') !== 'all',
            'authorized' => $consent !== null,
            'scopes' => $scopes,
            'scope_labels' => $scopeLabels,
        ];
    }

    /**
     * 管理台使用的完整已接入系统列表：包含停用应用、访问范围与授权统计。
     *
     * @return array<int,array<string,mixed>>
     */
    public static function adminSystems(): array
    {
        $rows = Database::fetchAll(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM user_consents uc WHERE uc.client_ref = c.id) AS consent_count,
                    (SELECT COUNT(*) FROM oauth_tokens t WHERE t.client_ref = c.id AND t.token_type = 'access' AND t.revoked_at IS NULL AND t.expires_at > ?) AS token_count,
                    (SELECT MAX(t.last_used_at) FROM oauth_tokens t WHERE t.client_ref = c.id) AS last_used_at
             FROM oauth_clients c
             ORDER BY c.enabled DESC, c.is_first_party DESC, c.id ASC",
            [time()]
        );
        if ($rows === []) {
            return [];
        }

        $roleNames = [];
        foreach (Database::fetchAll('SELECT id, name FROM roles') as $role) {
            $roleNames[(int) $role['id']] = (string) $role['name'];
        }
        $userNames = [];
        foreach (Database::fetchAll('SELECT id, username, display_name FROM users') as $user) {
            $display = trim((string) ($user['display_name'] ?? ''));
            $userNames[(int) $user['id']] = $display !== '' ? $display : (string) $user['username'];
        }

        $items = [];
        foreach ($rows as $row) {
            $item = self::present($row);
            $mode = (string) ($row['access_mode'] ?? 'all');
            $names = [];
            if ($mode === 'roles') {
                foreach (Rbac::decodeIds((string) ($row['access_roles'] ?? '[]')) as $roleId) {
                    $names[] = $roleNames[$roleId] ?? ('角色 #' . $roleId);
                }
                $accessSummary = $names !== []
                    ? '指定角色：' . implode('、', array_slice($names, 0, 3)) . (count($names) > 3 ? ' 等 ' . count($names) . ' 个' : '')
                    : '未指定角色';
            } elseif ($mode === 'users') {
                foreach (Rbac::decodeIds((string) ($row['access_users'] ?? '[]')) as $userId) {
                    $names[] = $userNames[$userId] ?? ('用户 #' . $userId);
                }
                $accessSummary = $names !== []
                    ? '指定用户：' . implode('、', array_slice($names, 0, 3)) . (count($names) > 3 ? ' 等 ' . count($names) . ' 人' : '')
                    : '未指定用户';
            } else {
                $accessSummary = '全部正常用户';
            }

            $item['client_id'] = (string) $row['client_id'];
            $item['enabled'] = !empty($row['enabled']);
            $item['is_public_client'] = !empty($row['is_public']);
            $item['access_summary'] = $accessSummary;
            $item['access_count'] = count($names);
            $item['access_note'] = trim((string) ($row['access_note'] ?? ''));
            $item['consent_count'] = (int) ($row['consent_count'] ?? 0);
            $item['token_count'] = (int) ($row['token_count'] ?? 0);
            $item['last_used_at'] = $row['last_used_at'] ?? null;
            $item['created_at'] = (string) ($row['created_at'] ?? '');
            $items[] = $item;
        }
        return $items;
    }
}
