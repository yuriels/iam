<?php
declare(strict_types=1);

namespace Iam;

use PDO;
use RuntimeException;
use Throwable;

final class Installer
{
    public static function install(array $site, string $username, string $password): array
    {
        $configFile = CONFIG_PATH . '/config.php';
        $lockFile = CONFIG_PATH . '/install.lock';
        if (is_file($configFile) || is_file($lockFile)) {
            throw new RuntimeException('系统已经安装，或存在未清理的安装文件。');
        }

        self::ensureDirectories();

        $dbFile = DATA_PATH . '/iam.sqlite';
        $suffix = bin2hex(random_bytes(6));
        $tmpDb = DATA_PATH . '/.install-' . $suffix . '.sqlite';
        $tmpConfig = CONFIG_PATH . '/.config-' . $suffix . '.php';
        $tmpKeys = CONFIG_PATH . '/.keys-' . $suffix;
        $keysDir = CONFIG_PATH . '/keys';
        $backup = null;

        try {
            OidcKeys::generateInto($tmpKeys);

            $pretty = !empty($site['pretty_urls']);
            $siteUrl = rtrim((string) $site['site_url'], '/');
            $demoRedirect = route_url_with_base($siteUrl, '/demo/callback', [], $pretty);

            $adminId = (static function () use ($tmpDb, $site, $username, $password, $pretty, $demoRedirect, $siteUrl): int {
                $pdo = Database::connect($tmpDb, false);
                Schema::migrate($pdo);

                $now = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare(
                    "INSERT INTO users (username, email, password_hash, display_name, status, created_at, updated_at)
                     VALUES (?, ?, ?, ?, 'active', ?, ?)"
                );
                $stmt->execute([$username, $site['admin_email'], password_hash($password, PASSWORD_DEFAULT), $username, $now, $now]);
                $adminId = (int) $pdo->lastInsertId();

                $superId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'super_admin'")->fetchColumn();
                $pdo->prepare('INSERT OR IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$adminId, $superId]);
                $memberId = (int) $pdo->query("SELECT id FROM roles WHERE slug = 'member'")->fetchColumn();

                $settings = array_merge(Settings::DEFAULTS, [
                    'site_name' => $site['site_name'],
                    'site_url' => $siteUrl,
                    'site_description' => $site['site_description'],
                    'default_role_id' => (string) $memberId,
                ]);
                $stmt = $pdo->prepare('INSERT INTO settings (key, value) VALUES (?, ?)');
                foreach ($settings as $key => $value) {
                    $stmt->execute([$key, (string) $value]);
                }

                // 内置示例子站（公开客户端，PKCE，无需密钥），用于开箱验证统一登录。
                $clientStmt = $pdo->prepare(
                    "INSERT INTO oauth_clients
                        (client_id, client_secret_hash, name, slug, description, homepage_url, redirect_uris, allowed_scopes,
                         is_first_party, is_public, enabled, access_mode, token_ttl, refresh_ttl, created_at, updated_at)
                     VALUES (?, '', ?, 'demo', ?, ?, ?, ?, 1, 1, 1, 'all', 3600, 2592000, ?, ?)"
                );
                $clientStmt->execute([
                    'app_' . bin2hex(random_bytes(12)),
                    '示例应用 · Origir Notes',
                    '内置示例应用，用于演示 OAuth 2.0 授权码登录流程。',
                    $siteUrl . '/demo',
                    (string) json_encode([$demoRedirect], JSON_UNESCAPED_SLASHES),
                    (string) implode(',', OAuthService::ALL_SCOPES),
                    $now,
                    $now,
                ]);

                return $adminId;
            })();

            if (is_file($dbFile)) {
                $backup = $dbFile . '.bak-' . date('YmdHis');
                if (!@rename($dbFile, $backup)) {
                    throw new RuntimeException('无法备份旧数据库文件，请检查 data/ 目录权限。');
                }
            }
            foreach (['-wal', '-shm'] as $ext) {
                @unlink($dbFile . $ext);
            }
            if (!@rename($tmpDb, $dbFile)) {
                throw new RuntimeException('无法写入数据库文件，请检查 data/ 目录权限。');
            }

            if (is_dir($keysDir)) {
                $oldKeys = CONFIG_PATH . '/.keys-old-' . $suffix;
                if (!@rename($keysDir, $oldKeys)) {
                    throw new RuntimeException('无法替换旧的 OIDC 密钥目录。');
                }
            }
            if (!@rename($tmpKeys, $keysDir)) {
                throw new RuntimeException('无法写入 OIDC 密钥目录，请检查 config/ 目录权限。');
            }

            $config = [
                'app_key' => bin2hex(random_bytes(32)),
                'debug' => false,
                'timezone' => 'Asia/Shanghai',
                'base_path' => app_base_path(),
                'pretty_urls' => $pretty,
                'db_path' => 'data/iam.sqlite',
                'site_url' => $siteUrl,
                'oidc_private_key' => 'config/keys/private.pem',
                'oidc_public_key' => 'config/keys/public.pem',
            ];
            $content = "<?php\n// 由 Origir IAM 安装向导自动生成于 " . date('Y-m-d H:i:s') . "\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($tmpConfig, $content, LOCK_EX) === false) {
                throw new RuntimeException('无法写入配置文件，请检查 config/ 目录权限。');
            }
            @chmod($tmpConfig, 0640);
            if (!@rename($tmpConfig, $configFile)) {
                throw new RuntimeException('无法保存配置文件，请检查 config/ 目录权限。');
            }
            if (@file_put_contents($lockFile, date('c') . PHP_EOL, LOCK_EX) === false) {
                @unlink($configFile);
                throw new RuntimeException('无法写入安装锁文件，请检查 config/ 目录权限。');
            }
            @chmod($lockFile, 0640);
            @chmod($dbFile, 0660);
            // 清理安装前遗留的旧密钥备份目录
            foreach (glob(CONFIG_PATH . '/.keys-old-*') ?: [] as $oldDir) {
                if (is_dir($oldDir)) {
                    self::removeDir($oldDir);
                }
            }

            return ['admin_id' => $adminId];
        } catch (Throwable $e) {
            foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpConfig] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            if (is_dir($tmpKeys)) {
                self::removeDir($tmpKeys);
            }
            if ($backup !== null && is_file($backup) && !is_file($dbFile)) {
                @rename($backup, $dbFile);
            }
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('安装失败：' . $e->getMessage(), 0, $e);
        }
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    public static function ensureDirectories(): void
    {
        foreach ([CONFIG_PATH, DATA_PATH, DATA_PATH . '/logs', PUBLIC_PATH . '/uploads', PUBLIC_PATH . '/uploads/avatars'] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('无法创建目录：' . $dir);
            }
            if (!is_writable($dir)) {
                throw new RuntimeException('目录不可写：' . $dir);
            }
        }
        foreach ([PUBLIC_PATH . '/uploads', PUBLIC_PATH . '/uploads/avatars'] as $dir) {
            if (!is_file($dir . '/index.html')) {
                @file_put_contents($dir . '/index.html', '');
            }
        }
        $htaccess = PUBLIC_PATH . '/uploads/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, implode("\n", [
                'Options -Indexes -ExecCGI',
                '<FilesMatch "\.(php|phtml|phar|pl|py|cgi|sh)$">',
                '    Require all denied',
                '</FilesMatch>',
                '',
            ]));
        }
        if (!is_file(PUBLIC_PATH . '/.htaccess')) {
            @file_put_contents(PUBLIC_PATH . '/.htaccess', implode("\n", [
                'DirectoryIndex index.php',
                '<IfModule mod_rewrite.c>',
                '    RewriteEngine On',
                '    RewriteCond %{REQUEST_FILENAME} !-f',
                '    RewriteCond %{REQUEST_FILENAME} !-d',
                '    RewriteRule ^ index.php [L,QSA]',
                '</IfModule>',
                '',
            ]));
        }
    }
}
