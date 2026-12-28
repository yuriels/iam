<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Settings;
use Iam\UpdateService;
use RuntimeException;

final class UpdateController
{
    public function index(): void
    {
        Auth::requirePermission('settings.manage', '/app/updates');
        $check = $_SESSION['_update_github_check'] ?? null;
        unset($_SESSION['_update_github_check']);

        render('admin/updates', [
            'pageTitle' => '版本更新 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'updates',
            'topbarTitle' => '版本更新',
            'topbarSubtitle' => '拖拽上传更新包，或填写 GitHub 仓库地址检测并同步更新',
            'currentVersion' => UpdateService::currentVersion(),
            'github' => UpdateService::githubConfig(),
            'hasToken' => trim((string) setting('update_github_token', '')) !== '',
            'githubCheck' => is_array($check) ? $check : null,
            'backups' => UpdateService::backups(),
            'requirements' => UpdateService::requirements(),
            'uploadLimitLabel' => format_bytes(UpdateService::uploadLimitBytes()),
            'lastSyncAt' => (string) setting('update_last_sync_at', ''),
            'lastVersion' => (string) setting('update_last_version', ''),
            'lastCommit' => (string) setting('update_last_commit', ''),
        ], 'layouts/app');
    }

    public function action(): void
    {
        Auth::requirePermission('settings.manage', '/app/updates');
        Csrf::requireValid(false);
        $action = (string) ($_POST['action'] ?? '');

        try {
            switch ($action) {
                case 'save_github':
                    $cfg = $this->saveGithubFromPost();
                    $this->auditSettings($cfg);
                    flash('success', 'GitHub 更新源设置已保存。');
                    redirect(route_url('/app/updates') . '#github');

                case 'check_github':
                    $cfg = $this->saveGithubFromPost();
                    $this->auditSettings($cfg);
                    $check = UpdateService::checkGithub($cfg);
                    $_SESSION['_update_github_check'] = $check;
                    flash(
                        !empty($check['update_available']) ? 'success' : 'info',
                        '检测完成：' . (string) $check['status_text'] . '。'
                    );
                    redirect(route_url('/app/updates') . '#github');

                case 'sync_github':
                    $cfg = UpdateService::githubConfig();
                    if (UpdateService::normalizeRepo($cfg['repo']) === '') {
                        throw new RuntimeException('请先填写并保存有效的 GitHub 仓库地址，再检测并同步更新。');
                    }
                    $result = UpdateService::syncGithub($cfg);
                    $user = Auth::user();
                    Audit::log(
                        'update.apply',
                        '从 GitHub 同步更新到 ' . $result['to_version'],
                        $user,
                        'update',
                        $result['to_version'],
                        [
                            'source' => 'github',
                            'repo' => $cfg['repo'],
                            'branch' => $cfg['branch'],
                            'from' => $result['from_version'],
                            'to' => $result['to_version'],
                            'files' => $result['files_written'],
                            'backup' => $result['backup'],
                        ]
                    );
                    flash(
                        'success',
                        '已从 GitHub 同步更新到 ' . $result['to_version'] . '（写入 ' . $result['files_written'] . ' 个文件）。旧版本已自动备份为 ' . $result['backup'] . '，页面刷新后生效。'
                    );
                    redirect(route_url('/app/updates'));

                case 'upload':
                    $result = $this->applyUpload();
                    $user = Auth::user();
                    Audit::log(
                        'update.apply',
                        '通过上传更新包更新到 ' . $result['to_version'],
                        $user,
                        'update',
                        $result['to_version'],
                        [
                            'source' => 'upload',
                            'from' => $result['from_version'],
                            'to' => $result['to_version'],
                            'files' => $result['files_written'],
                            'backup' => $result['backup'],
                        ]
                    );
                    flash(
                        'success',
                        '更新包已应用：' . $result['from_version'] . ' → ' . $result['to_version'] . '（写入 ' . $result['files_written'] . ' 个文件）。旧版本已自动备份为 ' . $result['backup'] . '，页面刷新后生效。'
                    );
                    redirect(route_url('/app/updates'));

                default:
                    throw new RuntimeException('未知操作。');
            }
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            $anchor = in_array($action, ['save_github', 'check_github', 'sync_github'], true) ? '#github' : '#upload';
            redirect(route_url('/app/updates') . $anchor);
        }
    }

    /**
     * @return array{repo:string,branch:string,token:string,proxy:string}
     */
    private function saveGithubFromPost(): array
    {
        $repo = UpdateService::normalizeRepo((string) ($_POST['github_repo'] ?? ''));
        if ($repo === '') {
            throw new RuntimeException('请填写有效的 GitHub 仓库，例如 yuriels/iam 或完整仓库地址 https://github.com/yuriels/iam。');
        }
        $branch = UpdateService::normalizeBranch((string) ($_POST['github_branch'] ?? 'main'));
        if ($branch === '') {
            throw new RuntimeException('GitHub 分支名称格式不正确。');
        }
        $proxy = trim((string) ($_POST['github_proxy'] ?? ''));
        if (!UpdateService::isValidProxy($proxy)) {
            throw new RuntimeException('代理地址格式不正确，示例：http://127.0.0.1:7890。');
        }
        $postedToken = trim((string) ($_POST['github_token'] ?? ''));
        $token = $postedToken !== '' ? $postedToken : trim((string) setting('update_github_token', ''));
        if (strlen($token) > 500) {
            throw new RuntimeException('GitHub Token 长度超出限制。');
        }
        Settings::setMany([
            'update_github_repo' => $repo,
            'update_github_branch' => $branch,
            'update_github_proxy' => $proxy,
            'update_github_token' => $token,
        ]);
        return ['repo' => $repo, 'branch' => $branch, 'token' => $token, 'proxy' => $proxy];
    }

    /**
     * @param array{repo:string,branch:string,token:string,proxy:string} $cfg
     */
    private function auditSettings(array $cfg): void
    {
        Audit::log(
            'update.settings',
            '更新了 GitHub 更新源配置',
            Auth::user(),
            'settings',
            'update',
            [
                'repo' => $cfg['repo'],
                'branch' => $cfg['branch'],
                'proxy' => $cfg['proxy'],
                'token_set' => $cfg['token'] !== '',
            ]
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function applyUpload(): array
    {
        $file = $_FILES['update_zip'] ?? null;
        if (!is_array($file) || !isset($file['error'])) {
            throw new RuntimeException('请选择要上传的 ZIP 更新包。');
        }
        $error = (int) $file['error'];
        if ($error !== UPLOAD_ERR_OK) {
            $limit = format_bytes(UpdateService::uploadLimitBytes());
            $message = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '更新包超过服务器允许的上传大小（当前限制 ' . $limit . '）。',
                UPLOAD_ERR_PARTIAL => '更新包只上传了一部分，请重新上传。',
                UPLOAD_ERR_NO_FILE => '请选择要上传的 ZIP 更新包。',
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => '服务器临时目录不可用，无法接收上传文件。',
                default => '更新包上传失败，请重试。',
            };
            throw new RuntimeException($message);
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('无效的上传文件。');
        }
        $name = (string) ($file['name'] ?? '');
        if (!preg_match('/\.zip$/i', $name)) {
            throw new RuntimeException('仅支持上传 .zip 格式的更新包。');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            throw new RuntimeException('更新包为空。');
        }
        if ($size > UpdateService::MAX_ARCHIVE_BYTES) {
            throw new RuntimeException('更新包不能超过 ' . format_bytes(UpdateService::MAX_ARCHIVE_BYTES) . '。');
        }
        return UpdateService::applyArchive($tmp, 'upload', false);
    }

    public function backup(): void
    {
        Auth::requirePermission('settings.manage', '/app/updates');
        $name = (string) ($_GET['file'] ?? '');
        $path = UpdateService::findBackup($name);
        if ($path === null) {
            http_response_code(404);
            render('errors/404', ['pageTitle' => '备份不存在 · ' . setting('site_name', 'Origir IAM')], 'layouts/plain');
            return;
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: no-store');
        readfile($path);
        exit;
    }
}
