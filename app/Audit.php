<?php
declare(strict_types=1);

namespace Iam;

final class Audit
{
    public static function log(
        string $action,
        string $summary,
        ?array $actor = null,
        string $targetType = '',
        string|int $targetId = '',
        array $meta = []
    ): void {
        try {
            Database::insert('audit_logs', [
                'actor_id' => $actor !== null ? (int) $actor['id'] : null,
                'actor_name' => $actor !== null ? (string) $actor['username'] : '',
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => (string) $targetId,
                'summary' => mb_substr($summary, 0, 500, 'UTF-8'),
                'ip' => client_ip(),
                'user_agent' => user_agent(),
                'meta' => $meta ? (string) json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            app_log('audit log failed', ['message' => $e->getMessage(), 'action' => $action]);
        }
    }

    public static function actionLabel(string $action): string
    {
        $labels = [
            'auth.login' => '登录成功',
            'auth.login_failed' => '登录失败',
            'auth.login_suspicious' => '可疑登录',
            'auth.login_blocked' => '登录拦截',
            'auth.account_locked' => '账号锁定',
            'security.account_unlocked' => '解锁账号',
            'security.ip_blocked' => '封禁 IP',
            'security.ip_unblocked' => '解封 IP',
            'security.ip_limit_cleared' => '清除 IP 限流',
            'auth.logout' => '退出登录',
            'auth.register' => '用户注册',
            'auth.password_changed' => '修改密码',
            'user.create' => '创建用户',
            'user.update' => '更新用户',
            'user.delete' => '删除用户',
            'user.status' => '变更用户状态',
            'user.sessions_revoked' => '强制下线',
            'role.create' => '创建角色',
            'role.update' => '更新角色',
            'role.delete' => '删除角色',
            'client.create' => '创建应用',
            'client.update' => '更新应用',
            'client.delete' => '删除应用',
            'client.status' => '变更应用状态',
            'client.secret_rotated' => '轮换应用密钥',
            'oauth.authorize' => '授权应用',
            'oauth.deny' => '拒绝授权',
            'oauth.token' => '签发令牌',
            'oauth.refresh' => '刷新令牌',
            'oauth.revoke' => '吊销令牌',
            'oauth.client_credentials' => '签发应用令牌',
            'grant.revoke' => '撤销授权',
            'session.revoke' => '下线会话',
            'social.bind' => '绑定社交账号',
            'social.unbind' => '解绑社交账号',
            'social.login_failed' => '第三方登录失败',
            'account.email_update' => '更换绑定邮箱',
            'update.settings' => '更新更新源配置',
            'update.apply' => '应用版本更新',
            'settings.update' => '更新系统设置',
        ];
        return $labels[$action] ?? $action;
    }

    public static function tone(string $action): string
    {
        if (str_contains($action, 'failed') || str_contains($action, 'delete') || str_contains($action, 'revoke') || str_contains($action, 'deny')
            || str_contains($action, 'blocked') || str_contains($action, 'locked') || str_contains($action, 'suspicious') || str_contains($action, 'unbind')) {
            return 'danger';
        }
        if (str_contains($action, 'unlocked') || str_contains($action, 'unblocked')) {
            return 'ok';
        }
        if (str_starts_with($action, 'oauth.') || str_starts_with($action, 'auth.') || str_starts_with($action, 'security.')) {
            return 'accent';
        }
        if (str_contains($action, 'create') || str_contains($action, 'update') || str_contains($action, 'rotate') || str_contains($action, 'apply')) {
            return 'ok';
        }
        return 'muted';
    }
}
