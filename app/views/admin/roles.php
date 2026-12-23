<?php $actionUrl = route_url('/app/roles/action'); ?>
<div class="users-page">
    <section class="user-summary-grid user-summary-grid-4" aria-label="角色概览">
        <div class="summary-cell"><span>角色总数</span><strong><?= e((string) count($roles)) ?></strong></div>
        <div class="summary-cell"><span>权限项</span><strong><?= e((string) $totalPermissions) ?></strong></div>
        <div class="summary-cell"><span>系统内置</span><strong><?= e((string) count(array_filter($roles, static fn ($r): bool => !empty($r['is_system'])))) ?></strong></div>
        <div class="summary-cell"><span>自定义角色</span><strong><?= e((string) count(array_filter($roles, static fn ($r): bool => empty($r['is_system'])))) ?></strong></div>
    </section>

    <div class="role-grid">
        <?php foreach ($roles as $role): ?>
            <article class="panel role-card<?= $role['is_super'] ? ' role-card-super' : '' ?>">
                <header class="role-card-head">
                    <div>
                        <div class="role-card-title">
                            <h2><?= e($role['name']) ?></h2>
                            <?php if (!empty($role['is_system'])): ?><span class="chip">系统内置</span><?php endif; ?>
                            <?php if ($role['is_super']): ?><span class="role-badge role-admin">全部权限</span><?php endif; ?>
                        </div>
                        <code><?= e($role['slug']) ?></code>
                    </div>
                    <div class="role-card-count"><strong><?= e((string) $role['user_count']) ?></strong><span>位用户</span></div>
                </header>
                <p class="role-card-desc"><?= e($role['description'] ?: '暂无说明') ?></p>
                <div class="role-card-perms">
                    <div class="role-card-perms-head"><span>包含权限</span><strong><?= e((string) $role['permission_count']) ?> 项</strong></div>
                    <?php if ($role['is_super']): ?>
                        <p class="role-card-note">超级管理员始终拥有系统内的全部权限（含未来新增的权限项）。</p>
                    <?php elseif ($role['permissions'] === []): ?>
                        <p class="role-card-note">未分配后台权限，只能使用账户中心与统一登录。</p>
                    <?php else: ?>
                        <div class="perm-chip-wrap">
                            <?php foreach (array_slice($role['permissions'], 0, 10) as $perm): ?>
                                <span class="perm-chip" title="<?= e($perm['name']) ?>"><?= e($perm['name']) ?></span>
                            <?php endforeach; ?>
                            <?php if (count($role['permissions']) > 10): ?>
                                <span class="perm-chip perm-chip-more">+<?= count($role['permissions']) - 10 ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <footer class="role-card-foot">
                    <?php if ($canManage): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/app/roles/edit', ['id' => (int) $role['id']])) ?>"><?= icon('settings') ?>编辑角色</a>
                        <?php if (empty($role['is_system'])): ?>
                            <form method="post" action="<?= e($actionUrl) ?>">
                                <?= \Iam\Csrf::field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="role_id" value="<?= (int) $role['id'] ?>">
                                <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="将删除角色「<?= e($role['name']) ?>」。<?= (int) $role['user_count'] > 0 ? '该角色仍分配给用户，删除会被拒绝。' : '操作无法恢复，确定继续吗？' ?>">删除</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="table-note">只读模式</span>
                    <?php endif; ?>
                </footer>
            </article>
        <?php endforeach; ?>
    </div>

    <section class="panel panel-compact">
        <div class="callout"><?= icon('info') ?><span>权限模型：<strong>用户 → 角色 → 权限</strong>。权限用于控制管理台与子站能力，例如 <code>users.view</code> 控制后台访问，<code>roles</code> / <code>permissions</code> scope 会把用户的角色与权限写入 ID Token 并返回给子站。</span></div>
    </section>
</div>
