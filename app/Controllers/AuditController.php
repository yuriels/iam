<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Database;

final class AuditController
{
    public function index(): void
    {
        Auth::requirePermission('audit.view', '/app/audit');
        $action = trim((string) ($_GET['action'] ?? ''));
        $q = trim((string) ($_GET['q'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 30;

        $where = [];
        $params = [];
        if ($action !== '') {
            if (str_ends_with($action, '.*')) {
                $where[] = 'action LIKE ?';
                $params[] = substr($action, 0, -1) . '%';
            } else {
                $where[] = 'action = ?';
                $params[] = $action;
            }
        }
        if ($q !== '') {
            $where[] = '(actor_name LIKE ? OR summary LIKE ? OR ip LIKE ? OR target_id LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) Database::value('SELECT COUNT(*) FROM audit_logs' . $whereSql, $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $logs = Database::fetchAll('SELECT * FROM audit_logs' . $whereSql . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset, $params);

        $summary = [
            'total' => (int) Database::value('SELECT COUNT(*) FROM audit_logs'),
            'logins_24' => (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login' AND created_at >= ?", [date('Y-m-d H:i:s', time() - 86400)]),
            'failed_24' => (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login_failed' AND created_at >= ?", [date('Y-m-d H:i:s', time() - 86400)]),
            'oauth_24' => (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'oauth.%' AND created_at >= ?", [date('Y-m-d H:i:s', time() - 86400)]),
        ];
        $actions = [
            '' => '全部事件',
            'auth.login' => '登录成功',
            'auth.login_failed' => '登录失败',
            'auth.login_suspicious' => '可疑登录',
            'auth.login_blocked' => '登录拦截',
            'auth.account_locked' => '账号锁定',
            'security.*' => '安全防护操作',
            'auth.logout' => '退出登录',
            'auth.register' => '用户注册',
            'auth.password_changed' => '修改密码',
            'user.*' => '用户管理操作',
            'role.*' => '角色管理操作',
            'client.*' => '应用管理操作',
            'oauth.*' => 'OAuth / 令牌操作',
            'grant.revoke' => '撤销授权',
            'session.revoke' => '下线会话',
            'settings.update' => '系统设置',
        ];
        render('admin/audit', [
            'pageTitle' => '审计日志 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'audit',
            'topbarTitle' => '审计日志',
            'topbarSubtitle' => '登录、授权与后台管理操作的全量留痕',
            'logs' => $logs,
            'action' => $action,
            'q' => $q,
            'actions' => $actions,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'perPage' => $perPage,
            'summary' => $summary,
        ], 'layouts/app');
    }
}
