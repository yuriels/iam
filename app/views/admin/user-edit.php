<?php
$editUser = $editUser ?? [];
$uid = (int) ($editUser['id'] ?? 0);
$isActive = ($editUser['status'] ?? 'active') === 'active';
$isSuper = !empty($isSuper);
$actionUrl = route_url('/app/users/action');
$editUrl = route_url('/app/users/edit', ['id' => $uid]);
$reqMixed = setting_on('password_require_mixed', true);
?>
<div class="detail-page">
    <section class="panel user-hero">
        <div class="user-hero-main">
            <?= avatar_html($editUser, 'avatar-xl') ?>
            <div class="user-hero-copy">
                <div class="user-hero-title">
                    <h2><?= e(user_display_name($editUser)) ?></h2>
                    <?php if ($isSuper): ?><span class="role-badge role-admin">超级管理员</span><?php endif; ?>
                    <span class="status-badge <?= $isActive ? 'status-active' : 'status-disabled' ?>"><i></i><?= $isActive ? '正常' : '已停用' ?></span>
                    <?php if ($isSelf): ?><span class="self-tag">当前登录</span><?php endif; ?>
                </div>
                <p class="user-hero-sub">@<?= e($editUser['username']) ?> · <?= e($editUser['email']) ?> · 用户 ID #<?= $uid ?></p>
                <div class="role-chip-row">
                    <?php foreach ($editUser['roles'] as $role): ?>
                        <span class="role-badge<?= $role['slug'] === 'super_admin' ? ' role-admin' : '' ?>"><?= e($role['name']) ?></span>
                    <?php endforeach; ?>
                    <?php if ($editUser['roles'] === []): ?><span class="table-note">尚未分配角色</span><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="user-hero-actions">
            <?php if ($canUpdate): ?>
                <form method="post" action="<?= e($actionUrl) ?>">
                    <?= \Iam\Csrf::field() ?>
                    <input type="hidden" name="action" value="revoke_sessions">
                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                    <button type="submit" class="btn btn-ghost btn-sm" data-confirm-submit="将下线「<?= e($editUser['username']) ?>」的全部登录会话（<?= $isSelf ? '保留当前会话' : '包括记住登录' ?>），确定继续吗？"><?= icon('logout') ?><?= $isSelf ? '下线其他会话' : '强制下线' ?></button>
                </form>
            <?php endif; ?>
            <?php if ($canDelete && !$isSelf): ?>
                <form method="post" action="<?= e($actionUrl) ?>">
                    <?= \Iam\Csrf::field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                    <button type="submit" class="btn btn-ghost btn-sm btn-danger-text" data-confirm-submit="将永久删除用户「<?= e($editUser['username']) ?>」及其会话、授权与令牌，操作无法恢复。确定继续吗？"><?= icon('trash') ?>删除用户</button>
                </form>
            <?php endif; ?>
        </div>
    </section>

    <div class="settings-layout">
        <div class="settings-main">
            <?php if ($canUpdate): ?>
                <form method="post" action="<?= e(route_url('/app/users/update')) ?>" class="panel form-stack" novalidate>
                    <?= \Iam\Csrf::field() ?>
                    <input type="hidden" name="id" value="<?= $uid ?>">
                    <header class="panel-head">
                        <span class="panel-icon"><?= icon('user') ?></span>
                        <div>
                            <h2>基本资料</h2>
                            <p>修改登录标识、联系信息与账号状态；用户名和邮箱在整个身份中心内唯一。</p>
                        </div>
                    </header>

                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">用户名</span>
                            <span class="input-wrap">
                                <?= icon('user') ?>
                                <input type="text" name="username" value="<?= e($editUser['username']) ?>" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}" autocomplete="off" spellcheck="false">
                            </span>
                        </label>
                        <label class="field">
                            <span class="field-label">昵称</span>
                            <span class="input-wrap">
                                <?= icon('fingerprint') ?>
                                <input type="text" name="display_name" value="<?= e($editUser['display_name']) ?>" maxlength="40" autocomplete="off">
                            </span>
                        </label>
                    </div>

                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">邮箱地址</span>
                            <span class="input-wrap">
                                <?= icon('mail') ?>
                                <input type="email" name="email" value="<?= e($editUser['email']) ?>" required maxlength="190" autocomplete="off" spellcheck="false">
                            </span>
                        </label>
                        <label class="field">
                            <span class="field-label">手机号 <em>选填</em></span>
                            <span class="input-wrap">
                                <?= icon('phone') ?>
                                <input type="text" name="phone" value="<?= e($editUser['phone']) ?>" maxlength="30" autocomplete="off" placeholder="+86 138 0000 0000">
                            </span>
                        </label>
                    </div>

                    <label class="field">
                        <span class="field-label">个人简介 <em>选填，最多 200 字</em></span>
                        <span class="input-wrap">
                            <textarea name="bio" rows="3" maxlength="200" placeholder="一句话介绍这位用户"><?= e($editUser['bio']) ?></textarea>
                        </span>
                    </label>

                    <label class="field">
                        <span class="field-label">账号状态</span>
                        <span class="select-wrap select-wrap-block">
                            <select name="status"<?= $isSelf ? ' disabled' : '' ?>>
                                <option value="active"<?= $isActive ? ' selected' : '' ?>>正常 — 可以登录并授权应用</option>
                                <option value="disabled"<?= !$isActive ? ' selected' : '' ?>>停用 — 禁止登录，已签发令牌立即失效</option>
                            </select>
                        </span>
                        <?php if ($isSelf): ?>
                            <input type="hidden" name="status" value="active">
                            <span class="field-help">不能停用当前登录的账号。</span>
                        <?php elseif ($isSuper && $otherActiveSupers === 0): ?>
                            <span class="field-help">这是唯一启用中的超级管理员，无法停用。</span>
                        <?php else: ?>
                            <span class="field-help">停用后该用户无法登录，所有会话会被立即下线，已签发的访问令牌与刷新令牌同时失效。</span>
                        <?php endif; ?>
                    </label>

                    <div class="panel-subsection">
                        <h3 class="subsection-title"><?= icon('key') ?>重置密码</h3>
                        <p class="field-help">不需要重置时请留空。重置后该用户在其他设备上的登录会话会被全部下线。</p>
                        <div class="field-row">
                            <label class="field">
                                <span class="field-label">新密码 <em>至少 <?= (int) $minPasswordLength ?> 位<?= $reqMixed ? '，至少 3 类字符' : '' ?></em></span>
                                <span class="input-wrap">
                                    <?= icon('lock') ?>
                                    <input type="password" name="new_password" minlength="<?= (int) $minPasswordLength ?>" maxlength="72" autocomplete="new-password" placeholder="留空表示不修改" data-password-input data-strength-source="<?= (int) $minPasswordLength ?>" data-strength-username="<?= e($editUser['username']) ?>" data-strength-email="<?= e($editUser['email']) ?>">
                                    <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                                </span>
                                <div class="password-meter" data-password-meter hidden>
                                    <div class="password-meter-head"><span>密码强度</span><strong data-password-meter-label>—</strong></div>
                                    <div class="password-meter-track"><i data-password-meter-bar></i></div>
                                    <p class="password-meter-hint" data-password-meter-hint></p>
                                </div>
                            </label>
                            <label class="remember-row remember-row-boxed">
                                <input type="checkbox" name="must_change_password" value="1"<?= (int) ($editUser['must_change_password'] ?? 0) === 1 ? ' checked' : '' ?>>
                                <span class="remember-ui" aria-hidden="true"><?= icon('check') ?></span>
                                <span>要求用户下次登录后自行修改密码</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><?= icon('check') ?>保存资料</button>
                    </div>
                </form>
            <?php else: ?>
                <section class="panel">
                    <div class="callout"><?= icon('lock') ?><span>你拥有查看用户的权限，但没有编辑用户的权限，因此资料为只读状态。</span></div>
                    <dl class="fact-list fact-list-wide">
                        <div><dt>用户名</dt><dd>@<?= e($editUser['username']) ?></dd></div>
                        <div><dt>昵称</dt><dd><?= e($editUser['display_name'] ?: '—') ?></dd></div>
                        <div><dt>邮箱</dt><dd><?= e($editUser['email']) ?></dd></div>
                        <div><dt>手机号</dt><dd><?= e($editUser['phone'] ?: '—') ?></dd></div>
                        <div><dt>个人简介</dt><dd><?= e($editUser['bio'] ?: '—') ?></dd></div>
                    </dl>
                </section>
            <?php endif; ?>

            <section class="panel">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('shield') ?></span>
                    <div>
                        <h2>角色分配</h2>
                        <p>用户拥有的全部权限来自其角色之和；超级管理员始终拥有全部权限。</p>
                    </div>
                </header>
                <?php if ($canAssign): ?>
                    <form method="post" action="<?= e(route_url('/app/users/roles')) ?>" class="form-stack">
                        <?= \Iam\Csrf::field() ?>
                        <input type="hidden" name="id" value="<?= $uid ?>">
                        <div class="role-pick-grid">
                            <?php foreach ($roles as $role): ?>
                                <label class="role-pick">
                                    <input type="checkbox" name="role_ids[]" value="<?= (int) $role['id'] ?>"<?= in_array((int) $role['id'], $userRoleIds, true) ? ' checked' : '' ?>>
                                    <span class="role-pick-ui"><?= icon('check') ?></span>
                                    <div>
                                        <strong><?= e($role['name']) ?> <code><?= e($role['slug']) ?></code></strong>
                                        <span><?= e($role['description'] ?? '') ?></span>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($isSelf && $isSuper && $otherActiveSupers === 0): ?>
                            <div class="callout callout-warn"><?= icon('alert') ?><span>你是唯一启用中的超级管理员，移除自己的“超级管理员”角色会被系统拒绝。</span></div>
                        <?php endif; ?>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary"><?= icon('check') ?>保存角色</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="role-chip-row">
                        <?php foreach ($editUser['roles'] as $role): ?>
                            <span class="role-badge<?= $role['slug'] === 'super_admin' ? ' role-admin' : '' ?>"><?= e($role['name']) ?></span>
                        <?php endforeach; ?>
                        <?php if ($editUser['roles'] === []): ?><span class="table-note">尚未分配角色</span><?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($canGrants): ?>
                <section class="panel">
                    <header class="panel-head">
                        <span class="panel-icon"><?= icon('key') ?></span>
                        <div>
                            <h2>授权与会话</h2>
                            <p>当前有 <?= (int) $activeTokens ?> 枚有效令牌、<?= count($sessions) ?> 个登录会话、<?= count($grants) ?> 条应用授权记录。</p>
                        </div>
                    </header>
                    <?php if ($sessions === []): ?>
                        <p class="muted">该用户当前没有登录会话。</p>
                    <?php else: ?>
                        <ul class="session-mini-list">
                            <?php foreach ($sessions as $s): ?>
                                <li>
                                    <span class="session-device"><?= icon('globe') ?></span>
                                    <div>
                                        <strong><?= e(device_label((string) $s['user_agent'])) ?></strong>
                                        <span><?= e($s['ip']) ?> · 登录于 <?= e(format_datetime(date('Y-m-d H:i:s', (int) $s['created_at']))) ?> · 最近活跃 <?= e(relative_time(date('Y-m-d H:i:s', (int) $s['last_seen_at']))) ?> · <?= (int) $s['remember'] === 1 ? '记住登录' : '普通会话' ?></span>
                                    </div>
                                    <?php if ($canUpdate): ?>
                                        <form method="post" action="<?= e($actionUrl) ?>">
                                            <?= \Iam\Csrf::field() ?>
                                            <input type="hidden" name="action" value="revoke_session">
                                            <input type="hidden" name="user_id" value="<?= $uid ?>">
                                            <input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>">
                                            <button type="submit" class="btn btn-quiet btn-sm btn-danger-text">下线</button>
                                        </form>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($grants !== []): ?>
                        <h3 class="subsection-title subsection-spaced"><?= icon('code') ?>已授权应用</h3>
                        <div class="grant-chip-list">
                            <?php foreach ($grants as $g): ?>
                                <span class="grant-chip"><strong><?= e($g['client_name']) ?></strong><small><?= e(str_replace(' ', ' · ', (string) $g['scopes'])) ?></small></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>

        <aside class="settings-side">
            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('activity') ?></span>
                    <div><h2>账号概况</h2></div>
                </header>
                <dl class="fact-list">
                    <div><dt>用户 ID</dt><dd>#<?= $uid ?></dd></div>
                    <div><dt>注册时间</dt><dd><?= e(format_datetime_full($editUser['created_at'])) ?></dd></div>
                    <div><dt>最近登录</dt><dd><?= !empty($editUser['last_login_at']) ? e(format_datetime_full($editUser['last_login_at'])) : '从未登录' ?></dd></div>
                    <div><dt>最近登录 IP</dt><dd><?= e($editUser['last_login_ip'] ?: '—') ?></dd></div>
                    <div><dt>累计登录</dt><dd><?= e(number_format((int) $editUser['login_count'])) ?> 次</dd></div>
                    <div><dt>必须改密</dt><dd><?= (int) ($editUser['must_change_password'] ?? 0) === 1 ? '是' : '否' ?></dd></div>
                </dl>
            </section>
            <section class="panel panel-compact side-tip">
                <span class="panel-icon"><?= icon('shield') ?></span>
                <h2>权限如何生效</h2>
                <p>子站通过访问令牌的 <code>roles</code> 与 <code>permissions</code> 声明拿到该用户的角色与权限，也可以在应用接入里把应用的可用范围限制为指定角色或指定用户。</p>
            </section>
        </aside>
    </div>
</div>
