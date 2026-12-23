<?php
$err = static function (string $key) use ($errors): string {
    return isset($errors[$key]) ? '<span class="field-error">' . icon('alert') . e($errors[$key]) . '</span>' : '';
};
$selectedRoles = array_map('intval', (array) ($old['role_ids'] ?? []));
$reqMixed = setting_on('password_require_mixed', true);
?>
<div class="settings-layout">
    <div class="settings-main">
        <form method="post" action="<?= e(route_url('/app/users/new')) ?>" id="new-user-roles" class="form-stack-lg" novalidate>
            <?= \Iam\Csrf::field() ?>
            <section class="panel form-stack">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('user') ?></span>
                    <div>
                        <h2>账号信息</h2>
                        <p>由管理员直接创建的账号默认立即生效，可要求用户首次登录后修改密码。</p>
                    </div>
                </header>

                <div class="field-row">
                    <label class="field">
                        <span class="field-label">用户名 <em>3–20 位字母、数字或下划线</em></span>
                        <span class="input-wrap<?= isset($errors['username']) ? ' has-error' : '' ?>">
                            <?= icon('user') ?>
                            <input type="text" name="username" value="<?= e($old['username'] ?? '') ?>" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}" autocomplete="off" spellcheck="false" placeholder="例如：alice">
                        </span>
                        <?= $err('username') ?>
                    </label>
                    <label class="field">
                        <span class="field-label">昵称 <em>选填</em></span>
                        <span class="input-wrap<?= isset($errors['display_name']) ? ' has-error' : '' ?>">
                            <?= icon('fingerprint') ?>
                            <input type="text" name="display_name" value="<?= e($old['display_name'] ?? '') ?>" maxlength="40" autocomplete="off" placeholder="默认与用户名相同">
                        </span>
                        <?= $err('display_name') ?>
                    </label>
                </div>

                <label class="field">
                    <span class="field-label">邮箱地址</span>
                    <span class="input-wrap<?= isset($errors['email']) ? ' has-error' : '' ?>">
                        <?= icon('mail') ?>
                        <input type="email" name="email" value="<?= e($old['email'] ?? '') ?>" required maxlength="190" autocomplete="off" placeholder="user@example.com" spellcheck="false">
                    </span>
                    <?= $err('email') ?>
                </label>

                <div class="field-row">
                    <label class="field">
                        <span class="field-label">初始密码 <em>至少 <?= (int) $minPasswordLength ?> 位<?= $reqMixed ? '，至少 3 类字符' : '' ?></em></span>
                        <span class="input-wrap<?= isset($errors['password']) ? ' has-error' : '' ?>">
                            <?= icon('lock') ?>
                            <input type="password" name="password" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" autocomplete="new-password" placeholder="设置初始密码" data-password-input data-strength-source="<?= (int) $minPasswordLength ?>">
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                        </span>
                        <div class="password-meter" data-password-meter hidden>
                            <div class="password-meter-head"><span>密码强度</span><strong data-password-meter-label>—</strong></div>
                            <div class="password-meter-track"><i data-password-meter-bar></i></div>
                            <p class="password-meter-hint" data-password-meter-hint></p>
                        </div>
                        <?= $err('password') ?>
                    </label>
                    <label class="field">
                        <span class="field-label">确认密码</span>
                        <span class="input-wrap<?= isset($errors['password_confirm']) ? ' has-error' : '' ?>">
                            <?= icon('lock') ?>
                            <input type="password" name="password_confirm" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" autocomplete="new-password" placeholder="再输入一次" data-password-input>
                        </span>
                        <?= $err('password_confirm') ?>
                    </label>
                </div>

                <div class="field-row">
                    <label class="field">
                        <span class="field-label">账号状态</span>
                        <span class="select-wrap select-wrap-block">
                            <select name="status">
                                <option value="active"<?= ($old['status'] ?? 'active') === 'active' ? ' selected' : '' ?>>正常 — 可以登录并授权应用</option>
                                <option value="disabled"<?= ($old['status'] ?? '') === 'disabled' ? ' selected' : '' ?>>停用 — 禁止登录，已签发令牌立即失效</option>
                            </select>
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">首次登录 <em>安全选项</em></span>
                        <span class="remember-row remember-row-boxed" style="min-height:46px">
                            <input type="checkbox" name="must_change_password" value="1"<?= (string) ($old['must_change_password'] ?? '0') === '1' ? ' checked' : '' ?>>
                            <span class="remember-ui"><?= icon('check') ?></span>
                            要求用户下次登录后修改密码
                        </span>
                    </label>
                </div>
            </section>

            <section class="panel form-stack">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('shield') ?></span>
                    <div>
                        <h2>分配角色</h2>
                        <p>角色决定用户在管理台与子站中拥有的权限，可稍后在用户详情页继续调整。</p>
                    </div>
                </header>
                <div class="role-pick-grid">
                    <?php foreach ($roles as $role): ?>
                        <label class="role-pick<?= in_array((int) $role['id'], $selectedRoles, true) ? ' is-checked' : '' ?>">
                            <input type="checkbox" name="role_ids[]" value="<?= (int) $role['id'] ?>"<?= in_array((int) $role['id'], $selectedRoles, true) ? ' checked' : '' ?>>
                            <span class="role-pick-ui"><?= icon('check') ?></span>
                            <div>
                                <strong><?= e($role['name']) ?> <code><?= e($role['slug']) ?></code></strong>
                                <span><?= e($role['description'] ?? '') ?></span>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="field-help role-pick-help">勾选后随上方表单一起提交；建议至少保留一个角色。</p>

                <div class="form-actions">
                    <a class="btn btn-ghost" href="<?= e(route_url('/app/users')) ?>">取消</a>
                    <button type="submit" class="btn btn-primary"><?= icon('plus') ?>创建用户</button>
                </div>
            </section>
        </form>
    </div>

    <aside class="settings-side">
        <section class="panel panel-compact side-tip">
            <span class="panel-icon"><?= icon('info') ?></span>
            <h2>没找到合适角色？</h2>
            <p>可以前往“角色权限”新建角色，把用户管理、应用接入等权限自由组合，再回来分配给新用户。</p>
            <?php if (\Iam\Auth::can('roles.view')): ?>
                <a class="text-link" href="<?= e(route_url('/app/roles')) ?>">管理角色权限 <?= icon('arrow-right') ?></a>
            <?php endif; ?>
        </section>
    </aside>
</div>
