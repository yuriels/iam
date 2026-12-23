<?php
$stateOptions = [
    '' => '全部状态',
    'enabled' => '已启用',
    'disabled' => '已停用',
    'restricted' => '受限开放',
    'first' => '官方自营',
];
$queryBase = array_filter(['q' => $q, 'state' => $state], static fn ($v): bool => $v !== null && $v !== '');
?>
<div class="users-page systems-admin-page">
    <section class="user-summary-grid" aria-label="已接入系统概览">
        <div class="summary-cell">
            <span>已接入系统</span>
            <strong><?= e(number_format((int) $summary['total'])) ?></strong>
        </div>
        <div class="summary-cell">
            <span>已启用</span>
            <strong><?= e(number_format((int) $summary['enabled'])) ?> <small class="summary-small">/ 停用 <?= e(number_format((int) $summary['disabled'])) ?></small></strong>
        </div>
        <div class="summary-cell">
            <span>官方自营</span>
            <strong><?= e(number_format((int) $summary['first_party'])) ?></strong>
        </div>
        <div class="summary-cell">
            <span>受限开放</span>
            <strong><?= e(number_format((int) $summary['restricted'])) ?></strong>
        </div>
        <div class="summary-cell">
            <span>有效访问令牌</span>
            <strong><?= e(number_format((int) $summary['tokens'])) ?></strong>
        </div>
    </section>

    <div class="access-status-row">
        <span class="mini-status is-on"><i></i>OIDC Issuer：<?= e($siteUrl) ?></span>
        <span class="mini-status"><i></i><?= e(number_format((int) $summary['authorized_users'])) ?> 位用户已授权应用</span>
        <a class="text-link" href="<?= e(route_url('/app/clients')) ?>">应用接入管理 <?= icon('arrow-right') ?></a>
    </div>

    <form method="get" action="<?= e(route_url('/app/systems')) ?>" class="filter-bar">
        <label class="search-box">
            <?= icon('search') ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索系统名称、域名、Client ID 或访问范围" aria-label="搜索已接入系统">
        </label>
        <div class="select-wrap">
            <select name="state" aria-label="系统状态">
                <?php foreach ($stateOptions as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $state === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('search') ?>筛选</button>
        <?php if ($queryBase !== []): ?>
            <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/systems')) ?>">清除条件</a>
        <?php endif; ?>
        <span class="filter-result">
            <?php if ($queryBase !== []): ?>
                匹配 <?= e(number_format(count($systems))) ?> 个系统，共 <?= e(number_format((int) $summary['total'])) ?> 个
            <?php else: ?>
                共 <?= e(number_format((int) $summary['total'])) ?> 个已接入系统
            <?php endif; ?>
        </span>
    </form>

    <section class="panel users-panel systems-admin-panel">
        <?php if ($systems === []): ?>
            <div class="empty-state empty-state-flat">
                <span class="empty-glyph"><?= icon('layers') ?></span>
                <?php if ($queryBase !== []): ?>
                    <h2>没有匹配的已接入系统</h2>
                    <p>试试更换关键词或状态筛选条件，查看全部已接入的子站。</p>
                    <a class="btn btn-primary" href="<?= e(route_url('/app/systems')) ?>">清除筛选条件</a>
                <?php else: ?>
                    <h2>还没有接入任何子站</h2>
                    <p>登记一个应用并配置回调地址后，子站就会出现在这里，同时可使用统一账号登录。</p>
                    <?php if ($canManage): ?>
                        <a class="btn btn-primary" href="<?= e(route_url('/app/clients/edit')) ?>"><?= icon('plus') ?>接入新应用</a>
                    <?php else: ?>
                        <a class="btn btn-primary" href="<?= e(route_url('/docs')) ?>"><?= icon('book') ?>查看接入文档</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="systems-admin-grid">
                <?php foreach ($systems as $system): ?>
                    <article class="system-card admin-system-card<?= $system['is_first_party'] ? ' is-first' : '' ?><?= $system['enabled'] ? '' : ' is-disabled' ?>">
                        <div class="system-card-head">
                            <span class="system-mark"><?= icon((string) $system['icon']) ?></span>
                            <div class="system-card-title">
                                <h3><span class="admin-system-name"><?= e($system['name']) ?></span><?php if ($system['slug'] === 'demo'): ?><span class="self-tag">示例</span><?php endif; ?></h3>
                                <?php if ($system['host'] !== ''): ?>
                                    <span class="system-host"><?= icon('globe') ?><?= e($system['host']) ?></span>
                                <?php else: ?>
                                    <span class="system-host"><?= icon('link') ?>未配置主页地址</span>
                                <?php endif; ?>
                            </div>
                            <div class="admin-system-flags">
                                <?php if ($system['is_first_party']): ?>
                                    <span class="system-flag"><?= icon('shield') ?>官方自营</span>
                                <?php endif; ?>
                                <span class="system-flag <?= $system['enabled'] ? 'system-flag-ok' : 'system-flag-off' ?>"><?= icon($system['enabled'] ? 'check' : 'x') ?><?= $system['enabled'] ? '已启用' : '已停用' ?></span>
                            </div>
                        </div>

                        <p class="system-desc"><?= e($system['description'] !== '' ? $system['description'] : '已接入统一身份中心的系统。') ?></p>

                        <dl class="system-stats">
                            <div>
                                <dt>授权用户</dt>
                                <dd><?= e(number_format((int) $system['consent_count'])) ?> <small>位</small></dd>
                            </div>
                            <div>
                                <dt>有效令牌</dt>
                                <dd><?= e(number_format((int) $system['token_count'])) ?> <small>枚</small></dd>
                            </div>
                            <div>
                                <?php
                                $lastUsedAt = !empty($system['last_used_at']) ? date('Y-m-d H:i:s', (int) $system['last_used_at']) : '';
                                ?>
                                <dt>最近使用</dt>
                                <dd title="<?= $lastUsedAt !== '' ? e(format_datetime($lastUsedAt)) : '' ?>"><?= $lastUsedAt !== '' ? e(relative_time($lastUsedAt)) : '尚未使用' ?></dd>
                            </div>
                        </dl>

                        <div class="system-access">
                            <div class="system-access-head">
                                <span>访问范围</span>
                                <span class="scope-chip <?= $system['restricted'] ? 'scope-chip-warn' : 'scope-chip-ok' ?>"><?= $system['restricted'] ? '受限开放' : '全员可用' ?></span>
                            </div>
                            <strong><?= e($system['access_summary']) ?></strong>
                            <?php if ($system['access_note'] !== ''): ?>
                                <p><?= e($system['access_note']) ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="system-tags">
                            <span class="scope-chip"><?= $system['is_public_client'] ? '公共 · PKCE' : '机密 · 密钥' ?></span>
                            <?php foreach (array_slice($system['scope_labels'], 0, 4) as $scopeLabel): ?>
                                <span class="scope-chip"><?= e($scopeLabel) ?></span>
                            <?php endforeach; ?>
                            <?php if (count($system['scope_labels']) > 4): ?>
                                <span class="scope-chip">+<?= count($system['scope_labels']) - 4 ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="system-card-foot">
                            <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/app/clients/view', ['id' => (int) $system['id']])) ?>"><?= icon('eye') ?>查看详情</a>
                            <?php if ($canManage): ?>
                                <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/clients/edit', ['id' => (int) $system['id']])) ?>"><?= icon('settings') ?>配置</a>
                            <?php endif; ?>
                            <?php if ($system['url'] !== ''): ?>
                                <a class="btn btn-quiet btn-sm admin-system-open" href="<?= e($system['url']) ?>" target="_blank" rel="noopener"><?= icon('external') ?>打开系统</a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
