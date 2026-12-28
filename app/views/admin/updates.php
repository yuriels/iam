<?php
$requirements = is_array($requirements ?? null) ? $requirements : \Iam\UpdateService::requirements();
$github = is_array($github ?? null) ? $github : \Iam\UpdateService::githubConfig();
$githubCheck = is_array($githubCheck ?? null) ? $githubCheck : null;
$backups = is_array($backups ?? null) ? $backups : [];
$currentVersion = (string) ($currentVersion ?? \Iam\UpdateService::currentVersion());
$uploadLimitLabel = (string) ($uploadLimitLabel ?? format_bytes(\Iam\UpdateService::uploadLimitBytes()));
$canApply = !empty($requirements['zip']) && !empty($requirements['writable_app']) && !empty($requirements['writable_public']) && !empty($requirements['writable_data']);
$hasToken = !empty($hasToken);
$updateUrl = route_url('/app/updates');
$latestLabel = $githubCheck !== null
    ? ((string) ($githubCheck['latest_version'] ?? '') !== '' ? (string) $githubCheck['latest_version'] : '未知')
    : '待检测';
$lastSyncAt = (string) ($lastSyncAt ?? '');
$lastVersion = (string) ($lastVersion ?? '');
$lastCommit = (string) ($lastCommit ?? '');
?>
<div class="updates-page">
    <section class="user-summary-grid user-summary-grid-4 update-summary-grid" aria-label="版本信息概览">
        <div class="summary-cell">
            <span>当前版本</span>
            <strong>v<?= e($currentVersion) ?></strong>
            <small class="summary-small">Origir IAM</small>
        </div>
        <div class="summary-cell">
            <span>远端版本</span>
            <strong><?= e($latestLabel) ?></strong>
            <small class="summary-small"><?= $githubCheck !== null ? e($githubCheck['source_type'] === 'release' ? 'GitHub Release' : 'GitHub 分支') : '点击检测获取' ?></small>
        </div>
        <div class="summary-cell">
            <span>上次同步</span>
            <strong><?= $lastSyncAt !== '' ? e(format_datetime($lastSyncAt)) : '尚未同步' ?></strong>
            <small class="summary-small"><?= $lastCommit !== '' ? '提交 ' . e(substr($lastCommit, 0, 7)) : '无同步记录' ?></small>
        </div>
        <div class="summary-cell">
            <span>自动备份</span>
            <strong><?= e((string) count($backups)) ?> <small class="summary-small">份</small></strong>
            <small class="summary-small">保留最近 10 份</small>
        </div>
    </section>

    <?php if (!$canApply): ?>
        <div class="form-alert" role="alert">
            <?= icon('alert') ?>
            <div>
                <strong>当前环境暂不能执行更新</strong>
                <p>
                    <?php $reasons = []; ?>
                    <?php if (empty($requirements['zip'])): ?><?php $reasons[] = '未启用 PHP ZipArchive 扩展'; ?><?php endif; ?>
                    <?php if (empty($requirements['writable_app'])): ?><?php $reasons[] = 'app/ 目录不可写'; ?><?php endif; ?>
                    <?php if (empty($requirements['writable_public'])): ?><?php $reasons[] = 'public/ 目录不可写'; ?><?php endif; ?>
                    <?php if (empty($requirements['writable_data'])): ?><?php $reasons[] = 'data/ 目录不可写'; ?><?php endif; ?>
                    <?= e(implode('；', $reasons)) ?>。请先修复环境或目录权限后再更新。
                </p>
            </div>
        </div>
    <?php endif; ?>

    <div class="updates-grid">
        <section class="panel form-stack" id="upload">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('upload') ?></span>
                <div>
                    <h2>拖拽上传更新包</h2>
                    <p>上传 Origir IAM 官方发布包或 GitHub 源码 ZIP 包，系统会校验目录结构与版本号后覆盖程序文件。</p>
                </div>
            </header>

            <form method="post" action="<?= e($updateUrl) ?>" enctype="multipart/form-data" class="form-stack update-upload-form" data-update-form novalidate>
                <?= \Iam\Csrf::field() ?>
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int) \Iam\UpdateService::uploadLimitBytes() ?>">
                <label class="update-dropzone" data-update-dropzone>
                    <input type="file" name="update_zip" accept=".zip,application/zip,application/x-zip-compressed" required data-update-input<?= !$canApply ? ' disabled' : '' ?>>
                    <span class="update-drop-icon"><?= icon('upload') ?></span>
                    <strong data-update-drop-title>拖拽 ZIP 压缩包到这里，或点击选择文件</strong>
                    <span class="update-drop-hint" data-update-drop-file>支持发布包与 GitHub 源码包，最大 <?= e($uploadLimitLabel) ?></span>
                </label>
                <button type="submit" class="btn btn-primary btn-lg btn-block"<?= !$canApply ? ' disabled' : '' ?> data-confirm-submit="将校验压缩包并覆盖当前程序文件（自动保留 config/、data/ 与上传文件），确定继续吗？">
                    <?= icon('upload') ?>开始上传并更新
                </button>
            </form>

            <div class="callout"><?= icon('shield') ?><span>更新前会自动备份当前程序到 <code>data/updates/backups/</code>；<code>config/</code>、<code>data/</code>、<code>public/uploads/</code> 与隐藏配置文件不会被覆盖；若写入失败会尝试自动回滚。不支持降级到旧版本，同版本可重新覆盖。</span></div>
        </section>

        <section class="panel form-stack" id="github">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('github') ?></span>
                <div>
                    <h2>GitHub 检测与同步更新</h2>
                    <p>填写公开或私有 GitHub 仓库后检测最新 Release 或分支提交，并可直接下载源码包同步更新。</p>
                </div>
            </header>

            <form method="post" action="<?= e($updateUrl) ?>" class="form-stack update-github-form" novalidate>
                <?= \Iam\Csrf::field() ?>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">GitHub 仓库 <em>owner/repo 或仓库地址</em></span>
                        <span class="input-wrap">
                            <?= icon('github') ?>
                            <input type="text" name="github_repo" value="<?= e((string) $github['repo']) ?>" maxlength="200" autocomplete="off" spellcheck="false" placeholder="yuriels/iam 或 https://github.com/yuriels/iam">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">分支 <em>没有 Release 时同步该分支</em></span>
                        <span class="input-wrap">
                            <?= icon('link') ?>
                            <input type="text" name="github_branch" value="<?= e((string) $github['branch']) ?>" maxlength="100" autocomplete="off" spellcheck="false" placeholder="main">
                        </span>
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">GitHub Token <em>选填，私有仓库或提高 API 限额</em></span>
                        <span class="input-wrap">
                            <?= icon('lock') ?>
                            <input type="password" name="github_token" value="" maxlength="500" autocomplete="new-password" placeholder="<?= $hasToken ? '已保存，留空保持不变' : '公开仓库可留空' ?>">
                        </span>
                        <span class="field-help">Token 不会回显；留空保存时保持原有 Token 不变。仅需仓库读取权限（Contents / Metadata）。</span>
                    </label>
                    <label class="field">
                        <span class="field-label">代理地址 <em>选填，网络受限时使用</em></span>
                        <span class="input-wrap">
                            <?= icon('globe') ?>
                            <input type="text" name="github_proxy" value="<?= e((string) $github['proxy']) ?>" maxlength="200" autocomplete="off" spellcheck="false" placeholder="http://127.0.0.1:7890">
                        </span>
                        <span class="field-help">支持 http://、https://、socks5:// 代理；留空表示直连 GitHub。</span>
                    </label>
                </div>
                <div class="form-actions update-github-actions">
                    <button type="submit" name="action" value="check_github" class="btn btn-primary"<?= !$canApply ? ' disabled' : '' ?>><?= icon('search') ?>保存并检测更新</button>
                    <button type="submit" name="action" value="save_github" class="btn btn-ghost"><?= icon('check') ?>仅保存配置</button>
                </div>
            </form>

            <?php if ($githubCheck !== null): ?>
                <?php
                $available = !empty($githubCheck['update_available']);
                $checkVersion = (string) ($githubCheck['latest_version'] ?? '');
                $release = is_array($githubCheck['release'] ?? null) ? $githubCheck['release'] : null;
                ?>
                <div class="update-result<?= $available ? ' is-available' : ' is-current' ?>">
                    <div class="update-result-head">
                        <span class="update-result-dot"></span>
                        <div>
                            <strong><?= e((string) $githubCheck['status_text']) ?></strong>
                            <span>
                                当前 v<?= e((string) $githubCheck['current_version']) ?>
                                · 远端 <?= e($checkVersion !== '' ? 'v' . $checkVersion : '版本未知') ?>
                                · <?= e(($githubCheck['source_type'] ?? 'branch') === 'release' ? 'Release' : '分支') ?> <?= e((string) $githubCheck['branch']) ?>
                            </span>
                        </div>
                        <span class="update-status-badge"><?= $available ? '可更新' : '已是最新' ?></span>
                    </div>

                    <?php if ($release !== null): ?>
                        <div class="update-release-box">
                            <div class="update-release-title">
                                <strong><?= e((string) ($release['name'] !== '' ? $release['name'] : $release['tag'])) ?></strong>
                                <span>
                                    <?= e((string) $release['tag']) ?>
                                    <?php if (!empty($release['published_at'])): ?> · 发布于 <?= e(format_datetime((string) $release['published_at'])) ?><?php endif; ?>
                                </span>
                                <?php if (!empty($release['url'])): ?>
                                    <a class="text-link" href="<?= e((string) $release['url']) ?>" target="_blank" rel="noopener noreferrer">查看 Release <?= icon('external') ?></a>
                                <?php endif; ?>
                            </div>
                            <?php if ((string) ($release['notes'] ?? '') !== ''): ?>
                                <div class="update-release-notes"><?= nl2br(e((string) $release['notes'])) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="update-commit-row">
                        <span class="update-commit-sha"><?= e((string) $githubCheck['commit_short']) ?></span>
                        <span class="update-commit-message"><?= e((string) ($githubCheck['commit_message'] !== '' ? $githubCheck['commit_message'] : '（无提交说明）')) ?></span>
                        <?php if (!empty($githubCheck['commit_date'])): ?><span><?= e(format_datetime((string) $githubCheck['commit_date'])) ?></span><?php endif; ?>
                        <?php if (!empty($githubCheck['commit_url'])): ?>
                            <a class="text-link" href="<?= e((string) $githubCheck['commit_url']) ?>" target="_blank" rel="noopener noreferrer">提交详情 <?= icon('external') ?></a>
                        <?php endif; ?>
                    </div>

                    <p class="update-checked-at">检测时间：<?= e((string) $githubCheck['checked_at']) ?> · 仓库 <?= e((string) $githubCheck['repo']) ?>（<a href="<?= e((string) $githubCheck['repo_url']) ?>" target="_blank" rel="noopener noreferrer">打开 GitHub</a>）</p>

                    <?php if ($available): ?>
                        <form method="post" action="<?= e($updateUrl) ?>" class="update-sync-form">
                            <?= \Iam\Csrf::field() ?>
                            <input type="hidden" name="action" value="sync_github">
                            <button type="submit" class="btn btn-primary"<?= !$canApply ? ' disabled' : '' ?> data-confirm-submit="将下载 GitHub 最新源码并覆盖当前程序文件（自动保留 config/、data/ 与上传文件），确定继续吗？"><?= icon('download') ?>立即同步更新</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="callout"><?= icon('info') ?><span>点击“保存并检测更新”后，系统会读取最新 Release（或分支最新提交）与当前版本对比。检测到新版本或新提交后，可直接同步更新并自动保留配置与数据。</span></div>
            <?php endif; ?>

            <p class="field-help"><?= $lastSyncAt !== '' ? '上次同步：' . e(format_datetime($lastSyncAt)) . ($lastVersion !== '' ? ' · 版本 v' . e($lastVersion) : '') . ($lastCommit !== '' ? ' · 提交 ' . e(substr($lastCommit, 0, 7)) : '') : '尚未通过 GitHub 同步过更新。' ?><?= empty($requirements['curl']) ? ' 当前未启用 cURL 扩展，将使用 allow_url_fopen 且不支持代理。' : '' ?></p>
        </section>
    </div>

    <section class="panel update-backup-panel">
        <header class="panel-head">
            <span class="panel-icon"><?= icon('layers') ?></span>
            <div>
                <h2>更新备份</h2>
                <p>每次应用更新前，系统都会将当前程序文件打包备份到 <code>data/updates/backups/</code>，便于需要时手动恢复。</p>
            </div>
        </header>
        <?php if ($backups === []): ?>
            <div class="empty-inline">
                <span class="empty-glyph"><?= icon('layers') ?></span>
                <div class="empty-inline-left">
                    <strong>还没有更新备份</strong>
                    <p>首次执行上传更新或 GitHub 同步更新时，会自动生成更新前备份。</p>
                </div>
            </div>
        <?php else: ?>
            <ul class="update-backup-list">
                <?php foreach ($backups as $backup): ?>
                    <li class="update-backup-item">
                        <span class="update-backup-icon"><?= icon('layers') ?></span>
                        <div class="update-backup-copy">
                            <strong><?= e((string) $backup['name']) ?></strong>
                            <span><?= $backup['version'] !== '' ? '版本 v' . e((string) $backup['version']) . ' · ' : '' ?>大小 <?= e(format_bytes((int) $backup['size'])) ?> · 备份于 <?= e(date('Y-m-d H:i', (int) $backup['mtime'])) ?></span>
                        </div>
                        <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/app/updates/backup', ['file' => $backup['name']])) ?>"><?= icon('download') ?>下载备份</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <div class="callout"><?= icon('info') ?><span>备份包不包含 <code>config/</code>、<code>data/</code>、<code>public/uploads/</code> 等私有文件，因此不会泄露站点配置、数据库或上传内容。下载备份需要具备系统设置管理权限。</span></div>
    </section>
</div>
