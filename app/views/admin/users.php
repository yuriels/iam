<?php
$queryBase = array_filter(['q' => $q, 'status' => $status, 'role' => $roleId > 0 ? $roleId : null], static fn ($v): bool => $v !== null && $v !== '');
$pageUrl = static function (int $p) use ($queryBase): string {
    return route_url('/app/users', array_merge($queryBase, $p > 1 ? ['page' => $p] : []));
};
$rangeStart = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
$rangeEnd = min($total, $page * $perPage);
?>
<div class="users-page">
    <section class="user-summary-grid" aria-label="用户概览">
        <div class="summary-cell"><span>总用户</span><strong><?= e(number_format($summary['total'])) ?></strong></div>
        <div class="summary-cell"><span>正常账号</span><strong><?= e(number_format($summary['active'])) ?></strong></div>
        <div class="summary-cell"><span>已停用</span><strong><?= e(number_format($summary['disabled'])) ?></strong></div>
        <div class="summary-cell"><span>在线用户</span><strong><?= e(number_format($summary['online'])) ?></strong></div>
        <div class="summary-cell"><span>近 7 天新增</span><strong><?= e(number_format($summary['new7'])) ?></strong></div>
    </section>

    <div class="access-status-row">
        <span class="mini-status<?= $registrationOpen ? ' is-on' : '' ?>"><i></i>自助注册：<?= $registrationOpen ? '已开放' : '已关闭' ?></span>
        <span class="mini-status"><i></i>共 <?= e(number_format($total)) ?> 条<?= ($q !== '' || $status !== '' || $roleId > 0) ? '匹配结果' : '用户记录' ?></span>
        <?php if (\Iam\Auth::can('settings.manage')): ?>
            <a class="text-link" href="<?= e(route_url('/app/settings')) ?>#registration">调整注册策略 <?= icon('arrow-right') ?></a>
        <?php endif; ?>
    </div>

    <form method="get" action="<?= e(route_url('/app/users')) ?>" class="filter-bar">
        <label class="search-box">
            <?= icon('search') ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索用户名、昵称、邮箱或手机号" aria-label="搜索用户">
        </label>
        <div class="select-wrap">
            <select name="status" aria-label="账号状态">
                <option value="">全部状态</option>
                <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>正常</option>
                <option value="disabled"<?= $status === 'disabled' ? ' selected' : '' ?>>已停用</option>
            </select>
        </div>
        <div class="select-wrap">
            <select name="role" aria-label="角色">
                <option value="">全部角色</option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= (int) $role['id'] ?>"<?= $roleId === (int) $role['id'] ? ' selected' : '' ?>><?= e($role['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm"><?= icon('search') ?>筛选</button>
        <?php if ($queryBase !== []): ?>
            <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/users')) ?>">清除条件</a>
        <?php endif; ?>
        <span class="filter-result"><?php if ($total > 0): ?>显示第 <?= e((string) $rangeStart) ?>–<?= e((string) $rangeEnd) ?> 条，共 <?= e(number_format($total)) ?> 条<?php else: ?>没有匹配的用户<?php endif; ?></span>
    </form>

    <section class="panel users-panel">
        <?php if ($users === []): ?>
            <div class="empty-state empty-state-flat">
                <span class="empty-glyph"><?= icon('users') ?></span>
                <h2>没有找到用户</h2>
                <p><?= $queryBase !== [] ? '换一个关键词或清除筛选条件再试试。' : '还没有任何用户，先创建一个管理员或等待用户注册。' ?></p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>用户</th>
                            <th>角色</th>
                            <th>状态</th>
                            <th>会话</th>
                            <th>最近登录</th>
                            <th>注册时间</th>
                            <th class="th-actions">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $row): ?>
                            <?php
                            $rowId = (int) $row['id'];
                            $isSelf = $rowId === \Iam\Auth::id();
                            $isActive = ($row['status'] ?? 'active') === 'active';
                            ?>
                            <tr class="<?= $isActive ? '' : 'is-disabled' ?>">
                                <td data-label="用户">
                                    <div class="user-cell">
                                        <?= avatar_html($row) ?>
                                        <div>
                                            <strong><?= e(user_display_name($row)) ?><?php if ($isSelf): ?> <span class="self-tag">当前</span><?php endif; ?></strong>
                                            <span class="user-email">@<?= e($row['username']) ?> · <?= e($row['email']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="角色">
                                    <div class="role-chip-row">
                                        <?php if ($row['roles'] === []): ?>
                                            <span class="table-note">未分配角色</span>
                                        <?php else: ?>
                                            <?php foreach ($row['roles'] as $role): ?>
                                                <span class="role-badge<?= $role['slug'] === 'super_admin' ? ' role-admin' : '' ?>"><?= e($role['name']) ?></span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td data-label="状态">
                                    <span class="status-badge <?= $isActive ? 'status-active' : 'status-disabled' ?>"><i></i><?= $isActive ? '正常' : '已停用' ?></span>
                                </td>
                                <td data-label="会话">
                                    <?php if ($row['session_count'] > 0): ?>
                                        <span class="mini-status is-on"><i></i><?= (int) $row['session_count'] ?> 个在线</span>
                                    <?php else: ?>
                                        <span class="table-note">离线</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="最近登录">
                                    <span title="<?= e(format_datetime_full($row['last_login_at'])) ?>"><?= !empty($row['last_login_at']) ? e(relative_time($row['last_login_at'])) : '从未登录' ?></span>
                                </td>
                                <td data-label="注册时间"><?= e(format_datetime($row['created_at'])) ?></td>
                                <td data-label="操作" class="td-actions">
                                    <div class="row-actions">
                                        <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/users/edit', ['id' => $rowId])) ?>"><?= icon('user') ?><?= $canEdit ? '管理' : '查看' ?></a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="用户分页">
            <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageUrl($page - 1)) ?>"><?= icon('arrow-left') ?>上一页</a><?php endif; ?>
            <span class="pagination-info">第 <?= (int) $page ?> / <?= (int) $pages ?> 页</span>
            <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageUrl($page + 1)) ?>">下一页<?= icon('arrow-right') ?></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
