<?php
declare(strict_types=1);

namespace Iam;

use PDO;

final class Schema
{
    public const VERSION = 3;

    public const PERMISSIONS = [
        ['dashboard.view', '查看概览', '控制台', '查看管理台首页的统计与动态'],
        ['users.view', '查看用户', '用户管理', '浏览用户列表与用户资料'],
        ['users.create', '创建用户', '用户管理', '在后台新建用户账号'],
        ['users.update', '编辑用户', '用户管理', '修改用户资料、状态与密码'],
        ['users.delete', '删除用户', '用户管理', '永久删除用户账号'],
        ['users.assign_roles', '分配角色', '用户管理', '为用户分配或移除角色'],
        ['roles.view', '查看角色', '角色权限', '浏览角色与权限清单'],
        ['roles.manage', '管理角色', '角色权限', '新建、编辑与删除角色，配置权限'],
        ['clients.view', '查看应用', '应用接入', '查看接入应用及配置'],
        ['clients.manage', '管理应用', '应用接入', '创建、编辑、停用应用与轮换密钥'],
        ['grants.view', '查看授权', '授权与会话', '查看用户授权、令牌与登录会话'],
        ['grants.revoke', '撤销授权', '授权与会话', '撤销授权、吊销令牌与强制下线'],
        ['audit.view', '查看审计日志', '安全审计', '查看登录、授权与管理操作记录'],
        ['security.view', '查看安全检测', '安全审计', '查看登录检测记录、风险信号、锁定账号与 IP 黑名单'],
        ['security.manage', '管理安全防护', '安全审计', '解锁账号、封禁或解封 IP、清除登录限流'],
        ['settings.manage', '管理系统设置', '系统设置', '修改站点、注册与安全相关设置'],
    ];

    public const ROLES = [
        ['super_admin', '超级管理员', '拥有全部权限，负责系统配置与全局管理', 1],
        ['app_manager', '应用管理员', '管理接入应用、授权与安全审计，不可修改用户与系统设置', 1],
        ['member', '普通成员', '默认注册角色，可使用统一登录接入已开放的应用', 1],
    ];

    public static function migrate(PDO $pdo): void
    {
        $statements = [
            "CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL,
                email_verified INTEGER NOT NULL DEFAULT 0,
                password_hash TEXT NOT NULL,
                display_name TEXT NOT NULL DEFAULT '',
                phone TEXT NOT NULL DEFAULT '',
                bio TEXT NOT NULL DEFAULT '',
                avatar TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'active',
                must_change_password INTEGER NOT NULL DEFAULT 0,
                last_login_at TEXT,
                last_login_ip TEXT,
                login_count INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS roles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                description TEXT NOT NULL DEFAULT '',
                is_system INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS permissions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                group_name TEXT NOT NULL DEFAULT '通用',
                description TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS role_permissions (
                role_id INTEGER NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
                permission_id INTEGER NOT NULL REFERENCES permissions(id) ON DELETE CASCADE,
                PRIMARY KEY (role_id, permission_id)
            )",
            "CREATE TABLE IF NOT EXISTS user_roles (
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                role_id INTEGER NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
                PRIMARY KEY (user_id, role_id)
            )",
            "CREATE TABLE IF NOT EXISTS oauth_clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_id TEXT NOT NULL UNIQUE,
                client_secret_hash TEXT NOT NULL DEFAULT '',
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                description TEXT NOT NULL DEFAULT '',
                homepage_url TEXT NOT NULL DEFAULT '',
                redirect_uris TEXT NOT NULL DEFAULT '[]',
                allowed_scopes TEXT NOT NULL DEFAULT 'openid,profile,email,roles,permissions,offline_access',
                is_first_party INTEGER NOT NULL DEFAULT 0,
                is_public INTEGER NOT NULL DEFAULT 0,
                enabled INTEGER NOT NULL DEFAULT 1,
                access_mode TEXT NOT NULL DEFAULT 'all',
                access_roles TEXT NOT NULL DEFAULT '[]',
                access_users TEXT NOT NULL DEFAULT '[]',
                access_note TEXT NOT NULL DEFAULT '',
                token_ttl INTEGER NOT NULL DEFAULT 3600,
                refresh_ttl INTEGER NOT NULL DEFAULT 2592000,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS user_consents (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                client_ref INTEGER NOT NULL REFERENCES oauth_clients(id) ON DELETE CASCADE,
                scopes TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                UNIQUE (user_id, client_ref)
            )",
            "CREATE TABLE IF NOT EXISTS auth_codes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code_hash TEXT NOT NULL UNIQUE,
                client_ref INTEGER NOT NULL REFERENCES oauth_clients(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                redirect_uri TEXT NOT NULL,
                scopes TEXT NOT NULL DEFAULT '',
                nonce TEXT NOT NULL DEFAULT '',
                code_challenge TEXT NOT NULL DEFAULT '',
                code_challenge_method TEXT NOT NULL DEFAULT '',
                auth_time INTEGER NOT NULL DEFAULT 0,
                session_id TEXT NOT NULL DEFAULT '',
                expires_at INTEGER NOT NULL,
                used_at INTEGER,
                created_at INTEGER NOT NULL,
                ip TEXT NOT NULL DEFAULT ''
            )",
            "CREATE TABLE IF NOT EXISTS oauth_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                token_hash TEXT NOT NULL UNIQUE,
                token_type TEXT NOT NULL,
                family_id TEXT NOT NULL,
                client_ref INTEGER NOT NULL REFERENCES oauth_clients(id) ON DELETE CASCADE,
                user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
                scopes TEXT NOT NULL DEFAULT '',
                auth_time INTEGER NOT NULL DEFAULT 0,
                session_id TEXT NOT NULL DEFAULT '',
                nonce TEXT NOT NULL DEFAULT '',
                expires_at INTEGER NOT NULL,
                revoked_at INTEGER,
                rotated_at INTEGER,
                created_at INTEGER NOT NULL,
                last_used_at INTEGER,
                ip TEXT NOT NULL DEFAULT '',
                user_agent TEXT NOT NULL DEFAULT ''
            )",
            "CREATE TABLE IF NOT EXISTS user_sessions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                session_hash TEXT NOT NULL UNIQUE,
                ip TEXT NOT NULL DEFAULT '',
                user_agent TEXT NOT NULL DEFAULT '',
                remember INTEGER NOT NULL DEFAULT 0,
                created_at INTEGER NOT NULL,
                last_seen_at INTEGER NOT NULL,
                expires_at INTEGER NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS remember_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                selector TEXT NOT NULL UNIQUE,
                validator_hash TEXT NOT NULL,
                ip TEXT NOT NULL DEFAULT '',
                user_agent TEXT NOT NULL DEFAULT '',
                expires_at INTEGER NOT NULL,
                created_at INTEGER NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                actor_id INTEGER,
                actor_name TEXT NOT NULL DEFAULT '',
                action TEXT NOT NULL,
                target_type TEXT NOT NULL DEFAULT '',
                target_id TEXT NOT NULL DEFAULT '',
                summary TEXT NOT NULL DEFAULT '',
                ip TEXT NOT NULL DEFAULT '',
                user_agent TEXT NOT NULL DEFAULT '',
                meta TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS rate_limits (
                bucket TEXT PRIMARY KEY,
                hits INTEGER NOT NULL DEFAULT 0,
                reset_at INTEGER NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS login_records (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
                identifier TEXT NOT NULL DEFAULT '',
                ip TEXT NOT NULL DEFAULT '',
                user_agent TEXT NOT NULL DEFAULT '',
                device_hash TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'failed',
                risk_level TEXT NOT NULL DEFAULT 'low',
                risk_flags TEXT NOT NULL DEFAULT '',
                reason TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS blocked_ips (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip TEXT NOT NULL UNIQUE,
                reason TEXT NOT NULL DEFAULT '',
                expires_at INTEGER NOT NULL,
                created_by TEXT NOT NULL DEFAULT '',
                created_at INTEGER NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS social_accounts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                provider TEXT NOT NULL,
                provider_user_id TEXT NOT NULL,
                union_id TEXT NOT NULL DEFAULT '',
                email TEXT NOT NULL DEFAULT '',
                nickname TEXT NOT NULL DEFAULT '',
                avatar_url TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                UNIQUE (provider, provider_user_id),
                UNIQUE (user_id, provider)
            )",
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }

        $indexes = [
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username_nocase ON users (username COLLATE NOCASE)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email_nocase ON users (email COLLATE NOCASE)",
            "CREATE INDEX IF NOT EXISTS idx_user_roles_user ON user_roles (user_id)",
            "CREATE INDEX IF NOT EXISTS idx_role_permissions_role ON role_permissions (role_id)",
            "CREATE INDEX IF NOT EXISTS idx_consents_user ON user_consents (user_id)",
            "CREATE INDEX IF NOT EXISTS idx_codes_expires ON auth_codes (expires_at)",
            "CREATE INDEX IF NOT EXISTS idx_tokens_hash ON oauth_tokens (token_hash)",
            "CREATE INDEX IF NOT EXISTS idx_tokens_family ON oauth_tokens (family_id)",
            "CREATE INDEX IF NOT EXISTS idx_tokens_client ON oauth_tokens (client_ref, token_type)",
            "CREATE INDEX IF NOT EXISTS idx_tokens_user ON oauth_tokens (user_id, token_type)",
            "CREATE INDEX IF NOT EXISTS idx_sessions_user ON user_sessions (user_id)",
            "CREATE INDEX IF NOT EXISTS idx_remember_user ON remember_tokens (user_id)",
            "CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_logs (created_at DESC, id DESC)",
            "CREATE INDEX IF NOT EXISTS idx_audit_action ON audit_logs (action)",
            "CREATE INDEX IF NOT EXISTS idx_audit_actor ON audit_logs (actor_id)",
            "CREATE INDEX IF NOT EXISTS idx_login_records_created ON login_records (created_at DESC, id DESC)",
            "CREATE INDEX IF NOT EXISTS idx_login_records_user ON login_records (user_id, status, created_at)",
            "CREATE INDEX IF NOT EXISTS idx_login_records_identifier ON login_records (identifier, created_at)",
            "CREATE INDEX IF NOT EXISTS idx_login_records_ip ON login_records (ip, status, created_at)",
            "CREATE INDEX IF NOT EXISTS idx_login_records_status ON login_records (status, created_at)",
            "CREATE INDEX IF NOT EXISTS idx_social_accounts_user ON social_accounts (user_id)",
            "CREATE INDEX IF NOT EXISTS idx_social_accounts_provider ON social_accounts (provider, provider_user_id)",
        ];
        foreach ($indexes as $sql) {
            $pdo->exec($sql);
        }

        self::seed($pdo);
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }

    public static function seed(PDO $pdo): void
    {
        $now = date('Y-m-d H:i:s');

        $permStmt = $pdo->prepare('INSERT OR IGNORE INTO permissions (slug, name, group_name, description, created_at) VALUES (?, ?, ?, ?, ?)');
        foreach (self::PERMISSIONS as [$slug, $name, $group, $description]) {
            $permStmt->execute([$slug, $name, $group, $description, $now]);
            $existing = $pdo->prepare('SELECT id FROM permissions WHERE slug = ?');
            $existing->execute([$slug]);
            $id = (int) $existing->fetchColumn();
            if ($id > 0) {
                $upd = $pdo->prepare('UPDATE permissions SET name = ?, group_name = ?, description = ? WHERE id = ?');
                $upd->execute([$name, $group, $description, $id]);
            }
        }

        $roleStmt = $pdo->prepare('INSERT OR IGNORE INTO roles (slug, name, description, is_system, created_at) VALUES (?, ?, ?, ?, ?)');
        foreach (self::ROLES as [$slug, $name, $description, $system]) {
            $roleStmt->execute([$slug, $name, $description, $system, $now]);
        }

        $superId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'super_admin'")->fetchColumn();
        if ($superId > 0) {
            $pdo->prepare(
                'INSERT OR IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions'
            )->execute([$superId]);
        }

        $appManagerId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'app_manager'")->fetchColumn();
        if ($appManagerId > 0) {
            $wanted = ['dashboard.view', 'clients.view', 'clients.manage', 'grants.view', 'grants.revoke', 'audit.view', 'security.view'];
            $ins = $pdo->prepare(
                'INSERT OR IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE slug = ?'
            );
            foreach ($wanted as $slug) {
                $ins->execute([$appManagerId, $slug]);
            }
        }
    }
}
