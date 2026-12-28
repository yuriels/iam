<?php
declare(strict_types=1);

namespace Iam;

use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * 后台版本更新：
 * - 校验并应用上传的 ZIP 发布包 / GitHub 源码包
 * - 仅覆盖程序文件，保留 config/、data/、public/uploads/
 * - 更新前自动备份，写入失败时尝试回滚
 * - 通过 GitHub API 检测发布版本 / 分支提交并同步更新
 */
final class UpdateService
{
    public const MAX_ARCHIVE_BYTES = 52428800;
    private const MAX_EXTRACTED_BYTES = 157286400;
    private const MAX_ENTRIES = 20000;

    private const PROTECTED_PREFIXES = [
        'config/',
        'data/',
        'public/uploads/',
        '.git/',
        '.claude/',
        'dist/',
        'node_modules/',
        'vendor/',
    ];

    public static function currentVersion(): string
    {
        return defined('IAM_VERSION') ? (string) IAM_VERSION : '0.0.0';
    }

    public static function backupDir(): string
    {
        return DATA_PATH . '/updates/backups';
    }

    public static function tmpDir(): string
    {
        return DATA_PATH . '/tmp';
    }

    /**
     * @return array{zip:bool,curl:bool,writable_app:bool,writable_public:bool,writable_data:bool,upload_limit:int}
     */
    public static function requirements(): array
    {
        return [
            'zip' => class_exists('\ZipArchive'),
            'curl' => function_exists('curl_init'),
            'writable_app' => is_dir(APP_PATH) && is_writable(APP_PATH),
            'writable_public' => is_dir(PUBLIC_PATH) && is_writable(PUBLIC_PATH),
            'writable_data' => is_dir(DATA_PATH) && is_writable(DATA_PATH),
            'upload_limit' => self::uploadLimitBytes(),
        ];
    }

    public static function canApply(): bool
    {
        $req = self::requirements();
        return $req['zip'] && $req['writable_app'] && $req['writable_public'] && $req['writable_data'];
    }

    public static function uploadLimitBytes(): int
    {
        $limit = self::MAX_ARCHIVE_BYTES;
        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $raw = trim((string) ini_get($key));
            if ($raw === '') {
                continue;
            }
            $bytes = self::iniBytes($raw);
            if ($bytes > 0) {
                $limit = min($limit, $bytes);
            }
        }
        return max(0, $limit);
    }

    private static function iniBytes(string $value): int
    {
        if (!preg_match('/^\s*(\d+(?:\.\d+)?)\s*([KMGTP]?)\s*$/i', $value, $m)) {
            return 0;
        }
        $number = (float) $m[1];
        $unit = strtoupper($m[2]);
        $multiplier = match ($unit) {
            'K' => 1024,
            'M' => 1024 ** 2,
            'G' => 1024 ** 3,
            'T' => 1024 ** 4,
            'P' => 1024 ** 5,
            default => 1,
        };
        return (int) round($number * $multiplier);
    }

    /**
     * @return array<int,array{name:string,version:string,size:int,mtime:int}>
     */
    public static function backups(int $limit = 10): array
    {
        $dir = self::backupDir();
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (glob($dir . '/backup-*.zip') ?: [] as $file) {
            $name = basename($file);
            if (!preg_match('/^backup-[A-Za-z0-9._-]+\.zip$/', $name)) {
                continue;
            }
            $version = '';
            if (preg_match('/^backup-([0-9A-Za-z.+_-]+?)-(\d{8}-\d{6})/', $name, $m)) {
                $version = $m[1];
            }
            $out[] = [
                'name' => $name,
                'version' => $version,
                'size' => (int) filesize($file),
                'mtime' => (int) filemtime($file),
            ];
        }
        usort($out, static fn (array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
        return array_slice($out, 0, max(1, $limit));
    }

    public static function findBackup(string $name): ?string
    {
        if (!preg_match('/^backup-[A-Za-z0-9._-]+\.zip$/', $name)) {
            return null;
        }
        $path = self::backupDir() . '/' . $name;
        return is_file($path) ? $path : null;
    }

    // ---------- GitHub 配置 ----------

    /**
     * @return array{repo:string,branch:string,token:string,proxy:string}
     */
    public static function githubConfig(): array
    {
        return [
            'repo' => trim((string) setting('update_github_repo', '')),
            'branch' => trim((string) setting('update_github_branch', 'main')) ?: 'main',
            'token' => trim((string) setting('update_github_token', '')),
            'proxy' => trim((string) setting('update_github_proxy', '')),
        ];
    }

    public static function normalizeRepo(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $value)) {
            $path = trim((string) (parse_url($value, PHP_URL_PATH) ?? ''), '/');
            $value = $path;
        }
        $value = preg_replace('~^(?:www\.)?github\.com/~i', '', $value) ?? $value;
        $value = preg_replace('~\.git$~i', '', rtrim($value, '/')) ?? $value;
        $parts = explode('/', $value);
        if (count($parts) < 2) {
            return '';
        }
        $repo = $parts[0] . '/' . $parts[1];
        return preg_match('/^[A-Za-z0-9_.-]{1,100}\/[A-Za-z0-9_.-]{1,100}$/', $repo) ? $repo : '';
    }

    public static function normalizeBranch(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return 'main';
        }
        $value = preg_replace('~^refs/heads/~', '', $value) ?? $value;
        if (!preg_match('~^[A-Za-z0-9._/-]{1,100}$~', $value)
            || str_starts_with($value, '-')
            || str_starts_with($value, '/')
            || str_ends_with($value, '/')
            || str_contains($value, '..')
            || str_contains($value, '//')) {
            return '';
        }
        return $value;
    }

    public static function isValidProxy(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return true;
        }
        return preg_match('~^(https?|socks5h?)://[A-Za-z0-9.\-:\[\]]+:\d{1,5}$~i', $value) === 1;
    }

    /**
     * @param array{repo:string,branch:string,token:string,proxy:string} $cfg
     * @return array<string,mixed>
     */
    public static function checkGithub(array $cfg): array
    {
        $repo = self::normalizeRepo((string) ($cfg['repo'] ?? ''));
        if ($repo === '') {
            throw new RuntimeException('请填写有效的 GitHub 仓库，例如 yuriels/iam。');
        }
        $branch = self::normalizeBranch((string) ($cfg['branch'] ?? 'main'));
        if ($branch === '') {
            throw new RuntimeException('分支名称格式不正确。');
        }
        $token = trim((string) ($cfg['token'] ?? ''));
        $proxy = trim((string) ($cfg['proxy'] ?? ''));
        if (!self::isValidProxy($proxy)) {
            throw new RuntimeException('代理地址格式不正确，例如 http://127.0.0.1:7890。');
        }
        $apiBase = self::githubApiBase();
        $headers = self::githubHeaders($token);

        $repoRes = self::httpRequest('GET', $apiBase . '/repos/' . $repo, ['headers' => $headers, 'proxy' => $proxy, 'timeout' => 20]);
        $repoData = self::decodeJsonBody($repoRes['body']);
        if ($repoRes['status'] !== 200) {
            throw self::githubError($repoRes['status'], $repoData, '访问 GitHub 仓库');
        }
        $fullName = (string) ($repoData['full_name'] ?? $repo);
        $defaultBranch = (string) ($repoData['default_branch'] ?? 'main');
        $repoUrl = (string) ($repoData['html_url'] ?? ('https://github.com/' . $fullName));

        $release = null;
        $releaseRes = self::httpRequest('GET', $apiBase . '/repos/' . $repo . '/releases/latest', ['headers' => $headers, 'proxy' => $proxy, 'timeout' => 20]);
        if ($releaseRes['status'] === 200) {
            $decodedRelease = self::decodeJsonBody($releaseRes['body']);
            if ($decodedRelease !== []) {
                $release = $decodedRelease;
            }
        } elseif ($releaseRes['status'] !== 404) {
            throw self::githubError($releaseRes['status'], self::decodeJsonBody($releaseRes['body']), '读取 GitHub 发布版本');
        }

        $commitRes = self::httpRequest(
            'GET',
            $apiBase . '/repos/' . $repo . '/commits?sha=' . rawurlencode($branch) . '&per_page=1',
            ['headers' => $headers, 'proxy' => $proxy, 'timeout' => 20]
        );
        $commits = self::decodeJsonBody($commitRes['body']);
        if ($commitRes['status'] !== 200) {
            throw self::githubError($commitRes['status'], is_array($commits) ? $commits : [], '读取分支 ' . $branch . ' 的提交');
        }
        $commit = is_array($commits) && isset($commits[0]) && is_array($commits[0]) ? $commits[0] : null;
        if ($commit === null) {
            throw new RuntimeException('GitHub 分支「' . $branch . '」不存在或没有任何提交。');
        }
        $sha = trim((string) ($commit['sha'] ?? ''));
        if ($sha === '') {
            throw new RuntimeException('GitHub 未返回最新提交信息。');
        }
        $commitInfo = is_array($commit['commit'] ?? null) ? $commit['commit'] : [];
        $commitAuthor = is_array($commitInfo['author'] ?? null) ? $commitInfo['author'] : [];
        $commitMessage = trim((string) ($commitInfo['message'] ?? ''));
        $commitMessageShort = mb_substr($commitMessage !== '' ? strtok($commitMessage, "\n") : '', 0, 180, 'UTF-8');
        $commitDate = (string) ($commitAuthor['date'] ?? '');
        $commitUrl = (string) ($commit['html_url'] ?? '');

        $latestVersion = '';
        $releaseTag = $release !== null ? trim((string) ($release['tag_name'] ?? '')) : '';
        if ($releaseTag !== '') {
            $latestVersion = self::versionFromString($releaseTag);
        }
        if ($latestVersion === '') {
            $latestVersion = self::fetchBootstrapVersion($apiBase, $repo, $releaseTag !== '' ? $releaseTag : $sha, $token, $proxy);
        }

        $currentVersion = self::currentVersion();
        $lastCommit = trim((string) setting('update_last_commit', ''));
        $commitChanged = $lastCommit === '' || !hash_equals($lastCommit, $sha);
        $versionCmp = $latestVersion !== '' ? version_compare($latestVersion, $currentVersion) : 0;

        $available = false;
        if ($versionCmp > 0) {
            $available = true;
        } elseif ($versionCmp < 0) {
            $available = false;
        } else {
            $available = $commitChanged;
        }

        if ($available) {
            $statusText = $versionCmp > 0 ? '发现新版本 ' . $latestVersion : '远端有新的提交，可同步更新';
        } elseif ($versionCmp < 0) {
            $statusText = '远端版本 ' . $latestVersion . ' 低于当前版本';
        } else {
            $statusText = '当前已是最新版本';
        }

        $downloadUrl = '';
        if ($release !== null && !empty($release['zipball_url'])) {
            $downloadUrl = (string) $release['zipball_url'];
        } elseif ($releaseTag !== '') {
            $downloadUrl = $apiBase . '/repos/' . $repo . '/zipball/' . rawurlencode($releaseTag);
        } else {
            $downloadUrl = $apiBase . '/repos/' . $repo . '/zipball/' . rawurlencode($sha);
        }

        return [
            'repo' => $fullName,
            'repo_url' => $repoUrl,
            'branch' => $branch,
            'default_branch' => $defaultBranch,
            'latest_version' => $latestVersion,
            'current_version' => $currentVersion,
            'status_text' => $statusText,
            'update_available' => $available,
            'version_cmp' => $versionCmp,
            'commit_sha' => $sha,
            'commit_short' => substr($sha, 0, 7),
            'commit_message' => $commitMessageShort,
            'commit_date' => $commitDate,
            'commit_url' => $commitUrl,
            'commit_changed' => $commitChanged,
            'last_commit' => $lastCommit,
            'release' => $release === null ? null : [
                'tag' => $releaseTag,
                'name' => trim((string) ($release['name'] ?? $releaseTag)),
                'published_at' => (string) ($release['published_at'] ?? ''),
                'url' => (string) ($release['html_url'] ?? ''),
                'notes' => mb_substr(trim((string) ($release['body'] ?? '')), 0, 2000, 'UTF-8'),
            ],
            'download_url' => $downloadUrl,
            'download_ref' => $releaseTag !== '' ? $releaseTag : $sha,
            'source_type' => $release !== null ? 'release' : 'branch',
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param array{repo:string,branch:string,token:string,proxy:string} $cfg
     * @return array<string,mixed>
     */
    public static function syncGithub(array $cfg): array
    {
        $check = self::checkGithub($cfg);
        if (empty($check['update_available'])) {
            throw new RuntimeException((string) $check['status_text'] . '，无需同步更新。');
        }
        if (!class_exists('\ZipArchive')) {
            throw new RuntimeException('服务器未启用 ZipArchive 扩展，无法解压更新包。');
        }
        $token = trim((string) ($cfg['token'] ?? ''));
        $proxy = trim((string) ($cfg['proxy'] ?? ''));
        $download = self::httpRequest('GET', (string) $check['download_url'], [
            'headers' => self::githubHeaders($token),
            'proxy' => $proxy,
            'timeout' => 120,
            'follow' => true,
            'max_bytes' => self::MAX_ARCHIVE_BYTES,
        ]);
        if ($download['status'] !== 200) {
            $data = self::decodeJsonBody($download['body']);
            throw self::githubError($download['status'], is_array($data) ? $data : [], '下载 GitHub 更新包');
        }
        if ($download['body'] === '' || strlen($download['body']) < 100) {
            throw new RuntimeException('GitHub 返回的更新包为空或不完整。');
        }
        $tmpDir = self::ensureDir(self::tmpDir());
        $zipPath = $tmpDir . '/github-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.zip';
        if (@file_put_contents($zipPath, $download['body'], LOCK_EX) === false) {
            throw new RuntimeException('无法保存下载的更新包，请检查 data/ 目录权限。');
        }

        try {
            $result = self::applyArchive($zipPath, 'github', false);
        } finally {
            if (is_file($zipPath)) {
                @unlink($zipPath);
            }
        }

        Settings::setMany([
            'update_last_commit' => (string) $check['commit_sha'],
            'update_last_sync_at' => date('Y-m-d H:i:s'),
            'update_last_version' => (string) $result['to_version'],
        ]);

        return array_merge($result, ['github' => $check]);
    }

    private static function githubApiBase(): string
    {
        $base = rtrim(trim((string) config('github_api_base', 'https://api.github.com')), '/');
        if (!self::isHttpUrl($base)) {
            return 'https://api.github.com';
        }
        return $base;
    }

    private static function isHttpUrl(string $url): bool
    {
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $scheme = strtolower((string) (parse_url($url, PHP_URL_SCHEME) ?? ''));
        return in_array($scheme, ['http', 'https'], true) && (string) (parse_url($url, PHP_URL_HOST) ?? '') !== '';
    }

    /**
     * @return array<int,string>
     */
    private static function githubHeaders(string $token, string $accept = 'application/vnd.github+json'): array
    {
        $headers = [
            'Accept: ' . $accept,
            'X-GitHub-Api-Version: 2022-11-28',
        ];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        return $headers;
    }

    private static function fetchBootstrapVersion(string $apiBase, string $repo, string $ref, string $token, string $proxy): string
    {
        try {
            $res = self::httpRequest(
                'GET',
                $apiBase . '/repos/' . $repo . '/contents/app/bootstrap.php?ref=' . rawurlencode($ref),
                ['headers' => self::githubHeaders($token, 'application/vnd.github.raw+json'), 'proxy' => $proxy, 'timeout' => 20]
            );
            if ($res['status'] !== 200) {
                return '';
            }
            $body = $res['body'];
            $decoded = json_decode($body, true);
            if (is_array($decoded) && !empty($decoded['content'])) {
                $raw = base64_decode((string) $decoded['content'], true);
                if (is_string($raw)) {
                    $body = $raw;
                }
            }
            return self::versionFromBootstrap($body);
        } catch (\Throwable) {
            return '';
        }
    }

    public static function versionFromBootstrap(string $code): string
    {
        if (preg_match("/IAM_VERSION',\s*'([^']+)'/", $code, $m)) {
            $version = trim($m[1]);
            if (preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $version)) {
                return $version;
            }
        }
        return '';
    }

    public static function versionFromString(string $value): string
    {
        if (preg_match('/(\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?)/', $value, $m)) {
            return $m[1];
        }
        return '';
    }

    private static function decodeJsonBody(string $body): array
    {
        $data = json_decode(trim($body), true);
        return is_array($data) ? $data : [];
    }

    private static function githubError(int $status, array $data, string $action): RuntimeException
    {
        $message = trim((string) ($data['message'] ?? ''));
        $message = mb_substr(strip_tags($message), 0, 160, 'UTF-8');
        if ($status === 401) {
            return new RuntimeException('GitHub Token 无效或已过期，无法' . $action . '。');
        }
        if ($status === 403 || $status === 429) {
            if (stripos($message, 'rate limit') !== false || $status === 429) {
                return new RuntimeException('GitHub API 请求过于频繁或已达到匿名访问上限，请稍后再试或在设置中填写 GitHub Token。');
            }
            return new RuntimeException('GitHub 拒绝' . $action . ($message !== '' ? '：' . $message : '（HTTP ' . $status . '）。'));
        }
        if ($status === 404) {
            return new RuntimeException('GitHub 仓库或分支不存在，请检查仓库地址、分支名称与 Token 权限（无法' . $action . '）。');
        }
        return new RuntimeException($action . '失败（HTTP ' . $status . '）' . ($message !== '' ? '：' . $message : '。'));
    }

    // ---------- 压缩包处理 ----------

    /**
     * @return array<string,mixed>
     */
    public static function applyArchive(string $zipPath, string $source = 'upload', bool $allowDowngrade = false): array
    {
        if (!class_exists('\ZipArchive')) {
            throw new RuntimeException('服务器未启用 ZipArchive 扩展，无法读取更新包。');
        }
        if (!is_file($zipPath) || !is_readable($zipPath)) {
            throw new RuntimeException('更新包文件不存在或无法读取。');
        }
        $size = (int) filesize($zipPath);
        if ($size <= 0) {
            throw new RuntimeException('更新包为空。');
        }
        if ($size > self::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('更新包超过 50 MB 限制。');
        }
        if (!self::canApply()) {
            throw new RuntimeException('服务器缺少 ZipArchive 扩展，或 app/、public/、data/ 目录不可写，无法执行更新。');
        }

        $lockDir = self::ensureDir(DATA_PATH . '/updates');
        $lockHandle = @fopen($lockDir . '/update.lock', 'c');
        if ($lockHandle === false) {
            throw new RuntimeException('无法创建更新锁文件，请检查 data/updates/ 目录权限。');
        }
        if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
            fclose($lockHandle);
            throw new RuntimeException('另一个更新任务正在进行中，请稍后再试。');
        }

        $staged = null;
        try {
            $staged = self::stageArchive($zipPath, $allowDowngrade);
            $stage = (string) $staged['stage'];
            $backup = self::createBackup(self::currentVersion());
            $created = [];
            $written = 0;
            try {
                foreach ($staged['files'] as $relative) {
                    $src = $stage . '/' . $relative;
                    $dest = ROOT_PATH . '/' . $relative;
                    $dir = dirname($dest);
                    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                        throw new RuntimeException('无法创建目录：' . $relative);
                    }
                    $existed = is_file($dest);
                    if (!@copy($src, $dest)) {
                        throw new RuntimeException('无法写入文件：' . $relative);
                    }
                    if (!$existed) {
                        $created[] = $relative;
                    }
                    $written++;
                }
            } catch (\Throwable $e) {
                self::rollback($backup, $created);
                throw new RuntimeException('更新写入失败，已尝试回滚到更新前状态：' . $e->getMessage(), 0, $e);
            }

            clearstatcache();
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            return [
                'from_version' => self::currentVersion(),
                'to_version' => (string) $staged['version'],
                'files_written' => $written,
                'backup' => basename($backup),
                'backup_path' => $backup,
                'source' => $source,
                'applied_at' => date('Y-m-d H:i:s'),
            ];
        } finally {
            if (is_array($staged) && isset($staged['stage']) && is_string($staged['stage'])) {
                self::removeTree($staged['stage']);
            }
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    /**
     * @return array{version:string,stage:string,files:array<int,string>,root_prefix:string}
     */
    private static function stageArchive(string $zipPath, bool $allowDowngrade): array
    {
        $zip = new ZipArchive();
        $open = $zip->open($zipPath);
        if ($open !== true) {
            throw new RuntimeException('无法打开压缩包，请确认文件是有效的 ZIP 格式。');
        }
        $stage = '';
        try {
            $entries = [];
            $nameSet = [];
            $totalSize = 0;
            $numFiles = $zip->numFiles;
            if ($numFiles <= 0) {
                throw new RuntimeException('压缩包内没有任何文件。');
            }
            if ($numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('压缩包内文件数量过多，已拒绝处理。');
            }

            for ($i = 0; $i < $numFiles; $i++) {
                $rawName = $zip->getNameIndex($i);
                if ($rawName === false) {
                    continue;
                }
                $name = str_replace('\\', '/', $rawName);
                while (str_starts_with($name, './')) {
                    $name = substr($name, 2);
                }
                if ($name === '' || str_ends_with($name, '/')) {
                    continue;
                }
                if (str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('~^[A-Za-z]:/~', $name)) {
                    throw new RuntimeException('压缩包包含不安全的绝对路径，已拒绝处理。');
                }
                if (str_contains($name, ':')) {
                    throw new RuntimeException('压缩包包含不安全的路径字符（:），已拒绝处理。');
                }
                $segments = explode('/', $name);
                if (in_array('..', $segments, true) || in_array('.', $segments, true) || in_array('', $segments, true)) {
                    throw new RuntimeException('压缩包包含不安全的路径（..），已拒绝处理。');
                }
                if (str_starts_with($name, '__MACOSX/') || str_contains($name, '/__MACOSX/')) {
                    continue;
                }
                $stat = $zip->statIndex($i);
                $fileSize = (int) ($stat['size'] ?? 0);
                $totalSize += max(0, $fileSize);
                if ($totalSize > self::MAX_EXTRACTED_BYTES) {
                    throw new RuntimeException('压缩包解压后体积过大，已拒绝处理。');
                }
                $entries[$i] = ['name' => $name, 'size' => $fileSize];
                $nameSet[$name] = true;
            }

            $candidates = [];
            foreach ($entries as $index => $entry) {
                if (!str_ends_with($entry['name'], 'app/bootstrap.php')) {
                    continue;
                }
                $pos = strpos($entry['name'], 'app/bootstrap.php');
                if ($pos === false) {
                    continue;
                }
                $prefix = substr($entry['name'], 0, $pos);
                if ($prefix !== '' && !str_ends_with($prefix, '/')) {
                    continue;
                }
                if (isset($nameSet[$prefix . 'app/Application.php'], $nameSet[$prefix . 'app/Schema.php'], $nameSet[$prefix . 'public/index.php'])) {
                    $candidates[$prefix] = $index;
                }
            }
            if ($candidates === []) {
                throw new RuntimeException('压缩包中未找到有效的 Origir IAM 程序目录（需要包含 app/bootstrap.php、app/Application.php、public/index.php 等文件）。');
            }
            uksort($candidates, static fn (string $a, string $b): int => strlen($a) <=> strlen($b));
            $rootPrefix = (string) array_key_first($candidates);
            $bootstrapIndex = (int) $candidates[$rootPrefix];
            $bootstrap = $zip->getFromIndex($bootstrapIndex);
            if (!is_string($bootstrap)) {
                throw new RuntimeException('无法读取压缩包中的 app/bootstrap.php。');
            }
            $version = self::versionFromBootstrap($bootstrap);
            if ($version === '') {
                throw new RuntimeException('无法从压缩包 app/bootstrap.php 中识别版本号。');
            }
            $current = self::currentVersion();
            if (!$allowDowngrade && version_compare($version, $current, '<')) {
                throw new RuntimeException('压缩包版本 ' . $version . ' 低于当前版本 ' . $current . '，不支持降级更新。');
            }

            $files = [];
            foreach ($entries as $index => $entry) {
                $name = $entry['name'];
                if ($rootPrefix !== '') {
                    if (!str_starts_with($name, $rootPrefix)) {
                        continue;
                    }
                    $relative = substr($name, strlen($rootPrefix));
                } else {
                    $relative = $name;
                }
                if ($relative === '' || self::isProtected($relative)) {
                    continue;
                }
                $files[] = ['index' => $index, 'relative' => $relative];
            }
            if ($files === []) {
                throw new RuntimeException('压缩包中没有可更新的程序文件。');
            }

            $stage = self::ensureDir(self::tmpDir()) . '/stage-' . bin2hex(random_bytes(6));
            if (!@mkdir($stage, 0755, true) && !is_dir($stage)) {
                throw new RuntimeException('无法创建临时解压目录，请检查 data/ 目录权限。');
            }
            foreach ($files as $file) {
                $content = $zip->getFromIndex((int) $file['index']);
                if (!is_string($content)) {
                    throw new RuntimeException('解压失败：无法读取 ' . $file['relative']);
                }
                $dest = $stage . '/' . $file['relative'];
                $dir = dirname($dest);
                if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    throw new RuntimeException('无法创建临时目录：' . $file['relative']);
                }
                if (@file_put_contents($dest, $content) === false) {
                    throw new RuntimeException('无法写入临时文件：' . $file['relative']);
                }
            }

            return [
                'version' => $version,
                'stage' => $stage,
                'files' => array_map(static fn (array $file): string => (string) $file['relative'], $files),
                'root_prefix' => $rootPrefix,
            ];
        } catch (\Throwable $e) {
            if ($stage !== '' && is_dir($stage)) {
                self::removeTree($stage);
            }
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('读取更新包失败：' . $e->getMessage(), 0, $e);
        } finally {
            $zip->close();
        }
    }

    private static function isProtected(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if ($relative === '') {
            return true;
        }
        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return true;
            }
        }
        return false;
    }

    private static function createBackup(string $fromVersion): string
    {
        $dir = self::ensureDir(self::backupDir());
        $safeVersion = preg_replace('/[^A-Za-z0-9._-]/', '_', $fromVersion) ?: 'unknown';
        $base = 'backup-' . $safeVersion . '-' . date('Ymd-His');
        $path = $dir . '/' . $base . '.zip';
        $suffix = 1;
        while (is_file($path)) {
            $path = $dir . '/' . $base . '-' . $suffix++ . '.zip';
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('无法创建更新备份，已中止更新。');
        }
        try {
            $directory = new RecursiveDirectoryIterator(ROOT_PATH, \FilesystemIterator::SKIP_DOTS);
            $filter = new RecursiveCallbackFilterIterator($directory, static function (\SplFileInfo $current): bool {
                $relative = str_replace('\\', '/', substr($current->getPathname(), strlen(ROOT_PATH) + 1));
                if ($current->isDir()) {
                    $baseName = $current->getFilename();
                    if (in_array($baseName, ['.git', '.claude', 'dist', 'config', 'data', 'node_modules', 'vendor'], true)) {
                        return false;
                    }
                    if ($relative === 'public/uploads' || str_starts_with($relative, 'public/uploads/')) {
                        return false;
                    }
                }
                return true;
            });
            $iterator = new RecursiveIteratorIterator($filter);
            foreach ($iterator as $item) {
                /** @var \SplFileInfo $item */
                if (!$item->isFile()) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($item->getPathname(), strlen(ROOT_PATH) + 1));
                if (self::isProtected($relative)) {
                    continue;
                }
                if (preg_match('/^iam-.*\.zip$/i', $relative)) {
                    continue;
                }
                $zip->addFile($item->getPathname(), $relative);
            }
            $zip->close();
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($path);
            throw new RuntimeException('创建更新备份失败，已中止更新：' . $e->getMessage(), 0, $e);
        }
        return $path;
    }

    private static function rollback(string $backupPath, array $createdFiles): void
    {
        try {
            $zip = new ZipArchive();
            if ($zip->open($backupPath) !== true) {
                app_log('update rollback failed', ['reason' => 'cannot open backup', 'backup' => basename($backupPath)]);
                return;
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
                if ($name === '' || str_ends_with($name, '/') || self::isProtected($name)) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if (!is_string($content)) {
                    continue;
                }
                $dest = ROOT_PATH . '/' . $name;
                $dir = dirname($dest);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                @file_put_contents($dest, $content, LOCK_EX);
            }
            $zip->close();
        } catch (\Throwable $e) {
            app_log('update rollback error', ['message' => $e->getMessage()]);
        }
        foreach ($createdFiles as $relative) {
            $dest = ROOT_PATH . '/' . $relative;
            if (is_file($dest)) {
                @unlink($dest);
            }
        }
        clearstatcache();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private static function ensureDir(string $dir): string
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建目录：' . $dir);
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('目录不可写：' . $dir);
        }
        return $dir;
    }

    private static function removeTree(string $dir): void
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

    // ---------- HTTP ----------

    /**
     * @param array{headers?:array<int,string>,proxy?:string,timeout?:int,follow?:bool,max_bytes?:int} $options
     * @return array{status:int,body:string}
     */
    private static function httpRequest(string $method, string $url, array $options = []): array
    {
        $method = strtoupper($method);
        $headers = array_values($options['headers'] ?? []);
        $headers[] = 'User-Agent: Origir-IAM-Updater/' . self::currentVersion();
        $proxy = trim((string) ($options['proxy'] ?? ''));
        $timeout = max(5, (int) ($options['timeout'] ?? 20));
        $follow = !empty($options['follow']);
        $maxBytes = max(1024, (int) ($options['max_bytes'] ?? self::MAX_ARCHIVE_BYTES));

        if (!self::isHttpUrl($url)) {
            throw new RuntimeException('更新地址不是有效的 http:// 或 https:// 地址。');
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('无法初始化更新请求。');
            }
            $curlOptions = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => $follow,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_ENCODING => '',
            ];
            if ($method === 'POST') {
                $curlOptions[CURLOPT_POST] = true;
                $curlOptions[CURLOPT_POSTFIELDS] = (string) ($options['body'] ?? '');
            }
            if ($proxy !== '') {
                $curlOptions[CURLOPT_PROXY] = $proxy;
                if (stripos($proxy, 'socks5h://') === 0 && defined('CURLPROXY_SOCKS5_HOSTNAME')) {
                    $curlOptions[CURLOPT_PROXYTYPE] = CURLPROXY_SOCKS5_HOSTNAME;
                } elseif (stripos($proxy, 'socks5://') === 0 && defined('CURLPROXY_SOCKS5')) {
                    $curlOptions[CURLOPT_PROXYTYPE] = CURLPROXY_SOCKS5;
                } elseif (stripos($proxy, 'socks4://') === 0 && defined('CURLPROXY_SOCKS4')) {
                    $curlOptions[CURLOPT_PROXYTYPE] = CURLPROXY_SOCKS4;
                } elseif (defined('CURLPROXY_HTTP')) {
                    $curlOptions[CURLOPT_PROXYTYPE] = CURLPROXY_HTTP;
                }
            }
            curl_setopt_array($ch, $curlOptions);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if (!is_string($body)) {
                app_log('update http failed', ['host' => parse_url($url, PHP_URL_HOST), 'error' => $error]);
                throw new RuntimeException('无法连接更新服务，请检查网络、HTTPS 证书或代理设置。');
            }
            if (strlen($body) > $maxBytes) {
                throw new RuntimeException('下载内容超过大小限制（' . format_bytes($maxBytes) . '）。');
            }
            return ['status' => $status, 'body' => $body];
        }

        if ($proxy !== '') {
            throw new RuntimeException('服务器未启用 cURL 扩展，无法使用代理，请清空代理设置或启用 cURL。');
        }
        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('服务器未启用 cURL 扩展且禁用了 allow_url_fopen，无法检查或同步 GitHub 更新。');
        }
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $method === 'POST' ? (string) ($options['body'] ?? '') : '',
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => $follow ? 1 : 0,
                'max_redirects' => 5,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $context);
        if (!is_string($body)) {
            throw new RuntimeException('无法连接更新服务，请检查网络或稍后重试。');
        }
        if (strlen($body) > $maxBytes) {
            throw new RuntimeException('下载内容超过大小限制（' . format_bytes($maxBytes) . '）。');
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', (string) $line, $m)) {
                $status = (int) $m[1];
            }
        }
        return ['status' => $status, 'body' => $body];
    }
}
