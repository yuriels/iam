<?php
$accessLabel = static function (array $c): string {
    $mode = (string) ($c['access_mode'] ?? 'all');
    if ($mode === 'roles') {
        return '仅指定角色（' . count(\Iam\Rbac::decodeIds((string) $c['access_roles'])) . ' 个）';
    }
    if ($mode === 'users') {
        return '仅指定用户（' . count(\Iam\Rbac::decodeIds((string) $c['access_users'])) . ' 个）';
    }
    return '全部正常用户';
};
?>
<div class="users-page">
    <section class="user-summary-grid user-summary-grid-4" aria-label="应用概览">
        <div class="summary-cell"><span>接入应用</span><strong><?= e((string) $summary['total']) ?></strong></div>
        <div class="summary-cell"><span>已启用</span><strong><?= e((string) $summary['enabled']) ?></strong></div>
        <div class="summary-cell"><span>公共客户端（PKCE）</span><strong><?= e((string) $summary['public']) ?></strong></div>
        <div class="summary-cell"><span>有效访问令牌</span><strong><?= e(number_format($summary['tokens'])) ?></strong></div>
    </section>

    <div class="access-status-row">
        <span class="mini-status is-on"><i></i>OIDC Issuer：<?= e($siteUrl) ?></span>
        <a class="text-link" href="<?= e(route_url('/docs')) ?>">查看接入文档 <?= icon('arrow-right') ?></a>
    </div>

    <section class="panel users-panel">
        <?php if ($clients === []): ?>
            <div class="empty-state empty-state-flat">
                <span class="empty-glyph"><?= icon('code') ?></span>
                <h2>还没有接入任何子站</h2>
                <p>登记一个应用，设置回调地址与授权范围，子站就能使用统一账号登录。</p>
                <?php if ($canManage): ?>
                    <a class="btn btn-primary" href="<?= e(route_url('/app/clients/edit')) ?>"><?= icon('plus') ?>接入新应用</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>应用</th>
                            <th>类型</th>
                            <th>授权范围</th>
                            <th>访问范围</th>
                            <th>令牌 / 授权</th>
                            <th>状态</th>
                            <th class="th-actions">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clients as $c): ?>
                            <?php $cid = (int) $c['id']; $enabled = !empty($c['enabled']); ?>
                            <tr class="<?= $enabled ? '' : 'is-disabled' ?>">
                                <td data-label="应用">
                                    <div class="user-cell app-cell">
                                        <span class="app-mark<?= !empty($c['is_first_party']) ? ' is-first' : '' ?>"><?= icon('code') ?></span>
                                        <div>
                                            <strong><?= e($c['name']) ?><?php if ($c['slug'] === 'demo'): ?> <span class="self-tag">示例</span><?php endif; ?><?php if (!empty($c['is_first_party'])): ?> <span class="self-tag self-tag-trusted">可信</span><?php endif; ?></strong>
                                            <span class="mono-line"><?= e($c['client_id']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="类型">
                                    <?php if (!empty($c['is_public'])): ?>
                                        <span class="role-badge">公共 · PKCE</span>
                                    <?php else: ?>
                                        <span class="role-badge role-admin">机密 · 密钥</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="授权范围">
                                    <div class="scope-chip-row">
                                        <?php foreach ($c['scopes'] as $scope): ?>
                                            <span class="scope-chip"><?= e($scope) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td data-label="访问范围"><?= e($accessLabel($c)) ?></td>
                                <td data-label="令牌 / 授权">
                                    <span class="token-count"><strong><?= (int) $c['token_count'] ?></strong> 令牌</span>
                                    <span class="table-note"><?= (int) $c['consent_count'] ?> 位用户授权</span>
                                </td>
                                <td data-label="状态">
                                    <span class="status-badge <?= $enabled ? 'status-active' : 'status-disabled' ?>"><i></i><?= $enabled ? '已启用' : '已停用' ?></span>
                                </td>
                                <td data-label="操作" class="td-actions">
                                    <div class="row-actions">
                                        <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/clients/view', ['id' => $cid])) ?>"><?= icon('eye') ?>详情</a>
                                        <?php if ($canManage): ?>
                                            <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/clients/edit', ['id' => $cid])) ?>"><?= icon('settings') ?>配置</a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
