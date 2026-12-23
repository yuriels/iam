<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Auth;
use Iam\Database;
use Iam\Rbac;
use Iam\SecurityService;

final class AdminController
{
    public function dashboard(): void
    {
        Auth::requirePermission('dashboard.view', '/app');
        $now = time();
        $today = date('Y-m-d 00:00:00');
        $weekAgo = date('Y-m-d H:i:s', $now - 7 * 86400);

        $userStats = Database::fetch(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN status != 'active' THEN 1 ELSE 0 END) AS disabled
             FROM users"
        ) ?: ['total' => 0, 'active' => 0, 'disabled' => 0];
        $clientStats = Database::fetch(
            'SELECT COUNT(*) AS total, SUM(CASE WHEN enabled = 1 THEN 1 ELSE 0 END) AS enabled FROM oauth_clients'
        ) ?: ['total' => 0, 'enabled' => 0];
        $activeTokens = (int) Database::value(
            "SELECT COUNT(*) FROM oauth_tokens WHERE token_type = 'access' AND revoked_at IS NULL AND expires_at > ?",
            [$now]
        );
        $onlineSessions = (int) Database::value('SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE expires_at > ?', [$now]);
        $consents = (int) Database::value('SELECT COUNT(*) FROM user_consents');
        $logins24 = (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login' AND created_at >= ?", [date('Y-m-d H:i:s', $now - 86400)]);
        $loginsToday = (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login' AND created_at >= ?", [$today]);
        $newUsers7 = (int) Database::value('SELECT COUNT(*) FROM users WHERE created_at >= ?', [$weekAgo]);
        $failed24 = (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login_failed' AND created_at >= ?", [date('Y-m-d H:i:s', $now - 86400)]);
        $suspicious24 = (int) Database::value(
            "SELECT COUNT(*) FROM login_records WHERE status = 'success' AND risk_level IN ('medium', 'high') AND created_at >= ?",
            [date('Y-m-d H:i:s', $now - 86400)]
        );
        $lockedCount = count(SecurityService::lockedAccounts());
        $tokensIssued7 = (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action IN ('oauth.token', 'oauth.refresh') AND created_at >= ?", [$weekAgo]);

        // 最近 7 天登录趋势
        $start = date('Y-m-d', strtotime('-6 days'));
        $rows = Database::fetchAll(
            "SELECT substr(created_at, 1, 10) AS day, COUNT(*) AS total FROM audit_logs
             WHERE action = 'auth.login' AND created_at >= ? GROUP BY substr(created_at, 1, 10)",
            [$start . ' 00:00:00']
        );
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['day']] = (int) $row['total'];
        }
        $trend = [];
        $max = 1;
        for ($i = 6; $i >= 0; $i--) {
            $ts = strtotime('-' . $i . ' days');
            $day = date('Y-m-d', $ts);
            $count = $counts[$day] ?? 0;
            $max = max($max, $count);
            $trend[] = [
                'day' => $day,
                'label' => date('m/d', $ts),
                'weekday' => ['日', '一', '二', '三', '四', '五', '六'][(int) date('w', $ts)],
                'count' => $count,
                'height' => max(6, (int) round($count / $max * 100)),
            ];
        }

        $clients = Database::fetchAll(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM user_consents uc WHERE uc.client_ref = c.id) AS consent_count,
                    (SELECT COUNT(*) FROM oauth_tokens t WHERE t.client_ref = c.id AND t.token_type = 'access' AND t.revoked_at IS NULL AND t.expires_at > ?) AS token_count
             FROM oauth_clients c ORDER BY token_count DESC, c.id ASC LIMIT 6",
            [$now]
        );
        $recentAudit = Database::fetchAll('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 8');
        $recentUsers = Database::fetchAll('SELECT * FROM users ORDER BY id DESC LIMIT 5');
        foreach ($recentUsers as &$u) {
            $u['roles'] = Rbac::userRoles((int) $u['id']);
        }
        unset($u);

        $roleDist = Database::fetchAll(
            'SELECT r.id, r.name, r.slug, COUNT(ur.user_id) AS user_count
             FROM roles r LEFT JOIN user_roles ur ON ur.role_id = r.id
             GROUP BY r.id ORDER BY user_count DESC, r.id ASC'
        );
        $totalRoleAssignments = max(1, array_sum(array_map(static fn (array $r): int => (int) $r['user_count'], $roleDist)));
        foreach ($roleDist as &$role) {
            $role['percent'] = (int) round((int) $role['user_count'] / $totalRoleAssignments * 100);
        }
        unset($role);

        render('admin/dashboard', [
            'pageTitle' => '概览 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'dashboard',
            'topbarTitle' => '控制台概览',
            'topbarSubtitle' => '统一身份中心的用户、应用与登录动态',
            'topbarAction' => Auth::can('clients.manage') ? ['label' => '接入新应用', 'href' => route_url('/app/clients/edit'), 'icon' => 'plus', 'style' => 'primary'] : null,
            'userStats' => $userStats,
            'clientStats' => $clientStats,
            'activeTokens' => $activeTokens,
            'onlineSessions' => $onlineSessions,
            'consents' => $consents,
            'logins24' => $logins24,
            'loginsToday' => $loginsToday,
            'newUsers7' => $newUsers7,
            'failed24' => $failed24,
            'suspicious24' => $suspicious24,
            'lockedCount' => $lockedCount,
            'tokensIssued7' => $tokensIssued7,
            'trend' => $trend,
            'trendMax' => $max,
            'clients' => $clients,
            'recentAudit' => $recentAudit,
            'recentUsers' => $recentUsers,
            'roleDist' => $roleDist,
            'issuer' => base_url(),
            'registrationOpen' => setting_on('registration_open'),
        ], 'layouts/app');
    }
}
