<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\SecurityService;

final class SecurityController
{
    public function index(): void
    {
        Auth::requirePermission('security.view', '/app/security');
        $status = trim((string) ($_GET['status'] ?? ''));
        $risk = trim((string) ($_GET['risk'] ?? ''));
        $q = trim((string) ($_GET['q'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 30;

        $where = [];
        $params = [];
        if (in_array($status, ['success', 'failed', 'blocked', 'locked'], true)) {
            $where[] = 'r.status = ?';
            $params[] = $status;
        } else {
            $status = '';
        }
        if (in_array($risk, ['low', 'medium', 'high'], true)) {
            $where[] = 'r.risk_level = ?';
            $params[] = $risk;
        } else {
            $risk = '';
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(r.identifier LIKE ? OR r.ip LIKE ? OR r.user_agent LIKE ? OR r.reason LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) Database::value('SELECT COUNT(*) FROM login_records r' . $whereSql, $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;
        $logs = Database::fetchAll(
            'SELECT r.*, u.username, u.display_name
             FROM login_records r LEFT JOIN users u ON u.id = r.user_id' . $whereSql . '
             ORDER BY r.id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        $locked = SecurityService::lockedAccounts();
        $blocks = SecurityService::activeBlocks();
        $summary = SecurityService::summary();

        render('admin/security', [
            'pageTitle' => '安全检测 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'security',
            'topbarTitle' => '安全检测',
            'topbarSubtitle' => '登录风险识别、失败尝试、账号锁定与 IP 黑名单',
            'logs' => $logs,
            'status' => $status,
            'risk' => $risk,
            'q' => $q,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'perPage' => $perPage,
            'summary' => $summary,
            'locked' => $locked,
            'blocks' => $blocks,
            'canManage' => Auth::can('security.manage'),
            'policy' => [
                'max_attempts' => SecurityService::loginMaxAttempts(),
                'lock_minutes' => SecurityService::loginLockMinutes(),
                'ip_max_attempts' => SecurityService::loginIpMaxAttempts(),
                'idle_minutes' => max(0, min(1440, (int) setting('session_idle_minutes', 120))),
                'new_device_alert' => setting_on('new_device_alert', true),
                'password_require_mixed' => setting_on('password_require_mixed', true),
            ],
        ], 'layouts/app');
    }

    public function action(): void
    {
        Auth::requirePermission('security.manage', '/app/security');
        Csrf::requireValid(false);
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'unlock_account') {
            $userId = (int) ($_POST['user_id'] ?? 0);
            $user = Database::fetch('SELECT id, username FROM users WHERE id = ?', [$userId]);
            if (!$user) {
                flash('error', '用户不存在。');
                redirect(route_url('/app/security'));
            }
            SecurityService::unlockAccount($userId);
            Audit::log('security.account_unlocked', '解除用户「' . $user['username'] . '」的登录锁定与失败计数', Auth::user(), 'user', $userId);
            flash('success', '已解除「' . $user['username'] . '」的登录锁定，对方可以立即重新登录。');
            redirect(route_url('/app/security'));
        }

        if ($action === 'block_ip') {
            $ip = trim((string) ($_POST['ip'] ?? ''));
            $minutes = (int) ($_POST['minutes'] ?? 60);
            $reason = trim((string) ($_POST['reason'] ?? ''));
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                flash('error', '请输入有效的 IPv4 或 IPv6 地址。');
                redirect(route_url('/app/security'));
            }
            if ($ip === client_ip()) {
                flash('error', '不能封禁当前正在使用的 IP 地址，以免将自己锁在门外。');
                redirect(route_url('/app/security'));
            }
            if ($minutes < 1 || $minutes > 10080) {
                $minutes = 60;
            }
            if ($reason === '') {
                $reason = '管理员手动封禁';
            }
            SecurityService::blockIp($ip, $minutes, $reason, (string) (Auth::user()['username'] ?? 'admin'));
            Audit::log('security.ip_blocked', '封禁 IP ' . $ip . ' ' . $minutes . ' 分钟：' . $reason, Auth::user(), 'ip', $ip, ['minutes' => $minutes]);
            flash('success', '已封禁 IP ' . $ip . '，有效期 ' . $minutes . ' 分钟。');
            redirect(route_url('/app/security'));
        }

        if ($action === 'unblock_ip') {
            $blockId = (int) ($_POST['block_id'] ?? 0);
            $block = Database::fetch('SELECT * FROM blocked_ips WHERE id = ?', [$blockId]);
            if (!$block) {
                flash('error', '该封禁记录不存在或已解除。');
                redirect(route_url('/app/security'));
            }
            SecurityService::unblockIp($blockId);
            Audit::log('security.ip_unblocked', '解除对 IP ' . $block['ip'] . ' 的封禁', Auth::user(), 'ip', (string) $block['ip']);
            flash('success', '已解除对 IP ' . $block['ip'] . ' 的封禁。');
            redirect(route_url('/app/security'));
        }

        if ($action === 'clear_ip_limit') {
            $ip = trim((string) ($_POST['ip'] ?? ''));
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                flash('error', 'IP 地址格式不正确。');
                redirect(route_url('/app/security'));
            }
            SecurityService::clearIpRateLimit($ip);
            Audit::log('security.ip_limit_cleared', '清除 IP ' . $ip . ' 的登录失败计数', Auth::user(), 'ip', $ip);
            flash('success', '已清除 IP ' . $ip . ' 的登录失败限流计数。');
            redirect(route_url('/app/security'));
        }

        flash('error', '未知操作。');
        redirect(route_url('/app/security'));
    }
}
