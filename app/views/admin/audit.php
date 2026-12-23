<?php
$queryBase = array_filter(['action' => $action, 'q' => $q], static fn ($v): bool => $v !== null && $v !== '');
$pageUrl = static function (int $p) use ($queryBase): string {
    return route_url('/app/audit', array_merge($queryBase, $p > 1 ? ['page' => $p] : []));
};
$rangeStart = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
$rangeEnd = min($total, $page * $perPage);
?>
<div class="users-page">
    <section class="user-summary-grid user-summary-grid-4" aria-label="审计概览">
        <div class="summary-cell"><span>累计事件</span><strong><?= e(number_format($summary['total'])) ?></strong></div>
        <div class="summary-cell"><span>近 24 小时登录</span><strong><?= e(number_format($summary['logins_24'])) ?></strong></div>
        <div class="summary-cell"><span>近 24 小时失败</span><strong><?= e(number_format($summary['failed_24'])) ?></strong></div>
        <div class="summary-cell"><span>近 24 小时授权事件</span><strong><?= e(number_format($summary['oauth_24'])) ?></strong></div>
    </section>

    <form method="get" action="<?= e(route_url('/app/audit')) ?>" class="filter-bar">
        <div class="select-wrap">
            <select name="action" aria-label="事件类型">
                <?php foreach ($actions as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $action === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <label class="search-box">
            <?= icon('search') ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索操作者、摘要、IP 或对象 ID" aria-label="搜索日志">
        </label>
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('search') ?>筛选</button>
        <?php if ($queryBase !== []): ?>
            <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/audit')) ?>">清除条件</a>
        <?php endif; ?>
        <span class="filter-result"><?php if ($total > 0): ?>显示第 <?= e((string) $rangeStart) ?>–<?= e((string) $rangeEnd) ?> 条，共 <?= e(number_format($total)) ?> 条<?php else: ?>没有匹配的日志<?php endif; ?></span>
    </form>

    <section class="panel users-panel">
        <?php if ($logs === []): ?>
            <div class="empty-state empty-state-flat">
                <span class="empty-glyph"><?= icon('file-text') ?></span>
                <h2>没有找到审计记录</h2>
                <p>换一个事件类型或关键词再试试。</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table audit-table">
                    <thead>
                        <tr>
                            <th>时间</th>
                            <th>事件</th>
                            <th>操作者</th>
                            <th>摘要</th>
                            <th>来源</th>
                            <th>对象</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <?php $tone = \Iam\Audit::tone((string) $log['action']); ?>
                            <tr>
                                <td data-label="时间">
                                    <div class="source-cell">
                                        <span><?= e(format_datetime($log['created_at'])) ?></span>
                                        <span class="source-note"><?= e(relative_time($log['created_at'])) ?></span>
                                    </div>
                                </td>
                                <td data-label="事件">
                                    <span class="event-badge event-<?= e($tone) ?>"><?= e(\Iam\Audit::actionLabel((string) $log['action'])) ?></span>
                                    <span class="audit-action"><?= e($log['action']) ?></span>
                                </td>
                                <td data-label="操作者">
                                    <?php if (!empty($log['actor_name'])): ?>
                                        <strong><?= e($log['actor_name']) ?></strong>
                                    <?php else: ?>
                                        <span class="table-note">系统 / 访客</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="摘要"><span class="audit-summary"><?= e($log['summary']) ?></span></td>
                                <td data-label="来源">
                                    <div class="source-cell">
                                        <code><?= e($log['ip']) ?></code>
                                        <span class="source-note"><?= e(device_label((string) $log['user_agent'])) ?></span>
                                    </div>
                                </td>
                                <td data-label="对象">
                                    <?php if ($log['target_type'] !== ''): ?>
                                        <span class="audit-target"><?= e($log['target_type']) ?> #<?= e($log['target_id']) ?></span>
                                    <?php else: ?>
                                        <span class="table-note">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="日志分页">
            <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageUrl($page - 1)) ?>"><?= icon('arrow-left') ?>上一页</a><?php endif; ?>
            <span class="pagination-info">第 <?= (int) $page ?> / <?= (int) $pages ?> 页</span>
            <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageUrl($page + 1)) ?>">下一页<?= icon('arrow-right') ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
