<?php
$isNew = !empty($isNew);
$role = $role ?? [];
$isSuper = !empty($role['is_super']);
$selected = array_map('intval', (array) ($selected ?? []));
?>
<form method="post" action="<?= e(route_url('/app/roles/save')) ?>" class="settings-layout" novalidate>
    <?= \Iam\Csrf::field() ?>
    <input type="hidden" name="id" value="<?= (int) ($role['id'] ?? 0) ?>">

    <div class="settings-main">
        <section class="panel form-stack">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('shield') ?></span>
                <div>
                    <h2>角色信息</h2>
                    <p>角色标识用于子站与 API 识别角色，创建后仍可修改（系统内置角色除外）。</p>
                </div>
            </header>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">角色名称 <em>1–30 个字符</em></span>
                    <span class="input-wrap">
                        <?= icon('shield') ?>
                        <input type="text" name="name" value="<?= e($role['name'] ?? '') ?>" required maxlength="30" placeholder="例如：内容运营" autocomplete="off">
                    </span>
                </label>
                <label class="field">
                    <span class="field-label">角色标识 <em><?= !empty($role['is_system']) ? '系统内置角色不可修改' : '小写字母、数字、- 或 _' ?></em></span>
                    <span class="input-wrap">
                        <?= icon('code') ?>
                        <input type="text" name="slug" value="<?= e($role['slug'] ?? '') ?>" maxlength="30" pattern="[a-z][a-z0-9_\-]{1,29}" placeholder="content_editor" autocomplete="off" spellcheck="false"<?= !empty($role['is_system']) ? ' readonly' : '' ?>>
                    </span>
                    <span class="field-help"><?= $isNew ? '留空会自动生成随机标识。' : '修改标识后，子站返回的角色值会同步变化。' ?></span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">角色说明 <em>选填，最多 200 字</em></span>
                <span class="input-wrap">
                    <textarea name="description" rows="2" maxlength="200" placeholder="说明这个角色适用于哪类成员"><?= e($role['description'] ?? '') ?></textarea>
                </span>
            </label>
        </section>

        <section class="panel">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('key') ?></span>
                <div>
                    <h2>后台权限</h2>
                    <p>勾选该角色可以访问的管理能力；子站鉴权可使用 <code>roles</code> 与 <code>permissions</code> scope 获取这些标识。</p>
                </div>
            </header>
            <?php if ($isSuper): ?>
                <div class="callout callout-warn"><?= icon('info') ?><span>“超级管理员”是系统保护角色，始终拥有全部权限，无需逐个勾选。</span></div>
            <?php endif; ?>
            <div class="perm-groups">
                <?php foreach ($permissionGroups as $group => $perms): ?>
                    <div class="perm-group">
                        <h3 class="perm-group-title"><?= e($group) ?></h3>
                        <div class="perm-list">
                            <?php foreach ($perms as $perm): ?>
                                <?php $checked = $isSuper || in_array((int) $perm['id'], $selected, true); ?>
                                <label class="perm-item<?= $checked ? ' is-checked' : '' ?>">
                                    <input type="checkbox" name="permissions[]" value="<?= (int) $perm['id'] ?>"<?= $checked ? ' checked' : '' ?><?= $isSuper ? ' disabled' : '' ?>>
                                    <span class="perm-check"><?= icon('check') ?></span>
                                    <div>
                                        <strong><?= e($perm['name']) ?> <code><?= e($perm['slug']) ?></code></strong>
                                        <span><?= e($perm['description']) ?></span>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="form-actions form-actions-spaced">
                <a class="btn btn-ghost" href="<?= e(route_url('/app/roles')) ?>">取消</a>
                <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= $isNew ? '创建角色' : '保存角色' ?></button>
            </div>
        </section>
    </div>

    <aside class="settings-side">
        <section class="panel panel-compact">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('users') ?></span>
                <div><h2><?= $isNew ? '新建角色' : '角色概况' ?></h2></div>
            </header>
            <?php if ($isNew): ?>
                <p class="muted">新角色创建后可以在“用户管理”中分配给任意用户，也可以作为应用接入的访问范围条件。</p>
            <?php else: ?>
                <dl class="fact-list">
                    <div><dt>角色 ID</dt><dd>#<?= (int) $role['id'] ?></dd></div>
                    <div><dt>类型</dt><dd><?= !empty($role['is_system']) ? '系统内置' : '自定义' ?></dd></div>
                    <div><dt>已分配用户</dt><dd><?= (int) $memberCount ?> 位</dd></div>
                    <div><dt>创建时间</dt><dd><?= e(format_datetime($role['created_at'] ?? null)) ?></dd></div>
                </dl>
            <?php endif; ?>
        </section>
        <section class="panel panel-compact side-tip">
            <span class="panel-icon"><?= icon('info') ?></span>
            <h2>最小权限原则</h2>
            <p>只授予完成工作所必需的权限。例如应用管理员只需要“查看/管理应用、查看/撤销授权、查看审计日志”，无需用户管理与系统设置权限。</p>
        </section>
    </aside>
</form>
