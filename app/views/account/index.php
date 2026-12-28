<?php
$hasAvatar = avatar_url($user) !== '';
$accountUrl = route_url('/account');
$scopeText = static fn (string $scopes): array => \Iam\OAuthService::normalizeScopes($scopes);
$scopeLabels = \Iam\OAuthService::SCOPE_LABELS;
$loginRecords = $loginRecords ?? [];
$accountSecurity = $accountSecurity ?? ['suspicious_7d' => 0, 'failed_24h' => 0, 'last_suspicious' => null];
$passwordRequireMixed = $passwordRequireMixed ?? true;
$socialBindings = is_array($socialBindings ?? null) ? $socialBindings : [];
$socialProviders = is_array($socialProviders ?? null) ? $socialProviders : [];
$socialCatalog = is_array($socialCatalog ?? null) ? $socialCatalog : \Iam\SocialAuthService::catalog();
?>
<div class="account-layout">
    <div class="account-main">
        <section class="panel account-identity">
            <div class="account-identity-head">
                <?= avatar_html($user, 'account-avatar') ?>
                <div>
                    <h2><?= e(user_display_name($user)) ?>
                        <?php foreach ($roles as $role): ?>
                            <span class="role-badge<?= $role['slug'] === 'super_admin' ? ' role-admin' : '' ?>"><?= e($role['name']) ?></span>
                        <?php endforeach; ?>
                    </h2>
                    <p>@<?= e($user['username']) ?> · <?= e($user['email']) ?> · 加入于 <?= e(format_datetime($user['created_at'])) ?></p>
                </div>
            </div>
            <dl class="account-facts account-facts-row">
                <div><dt>最近登录</dt><dd><?= !empty($user['last_login_at']) ? e(relative_time($user['last_login_at'])) : '—' ?></dd></div>
                <div><dt>累计登录</dt><dd><?= e(number_format((int) $user['login_count'])) ?> 次</dd></div>
                <div><dt>有效令牌</dt><dd><?= e(number_format($activeTokenCount)) ?> 枚 · <?= e((string) $activeTokenApps) ?> 个应用</dd></div>
                <div><dt>已授权应用</dt><dd><?= e((string) count($grants)) ?> 个</dd></div>
            </dl>
        </section>

        <?php if ((int) ($user['must_change_password'] ?? 0) === 1): ?>
            <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>管理员要求你更新密码后才能继续使用其他功能。</strong><p>请立即在下方 <a href="#password">登录密码</a> 中设置新密码，完成后即可访问控制台与已接入系统。</p></div></div>
        <?php endif; ?>

        <section class="panel" id="profile">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('user') ?></span>
                <div>
                    <h2>个人资料</h2>
                    <p>这些信息会通过 OIDC 的 <code>profile</code> scope 提供给已授权的子站。</p>
                </div>
            </header>
            <form method="post" action="<?= e($accountUrl) ?>" class="form-stack" novalidate>
                <?= \Iam\Csrf::field() ?>
                <input type="hidden" name="action" value="profile">
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">用户名 <em>登录标识，3–20 位字母、数字或下划线</em></span>
                        <span class="input-wrap">
                            <?= icon('user') ?>
                            <input type="text" name="username" value="<?= e($user['username']) ?>" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}" autocomplete="username" spellcheck="false">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">昵称 <em>显示给子站的名称</em></span>
                        <span class="input-wrap">
                            <?= icon('fingerprint') ?>
                            <input type="text" name="display_name" value="<?= e($user['display_name']) ?>" maxlength="40" autocomplete="nickname" placeholder="不填则使用用户名">
                        </span>
                    </label>
                </div>
                <div class="field-row">
                    <div class="field">
                        <span class="field-label">绑定邮箱 <em>用于登录与账号通知</em></span>
                        <span class="input-wrap input-wrap-static">
                            <?= icon('mail') ?>
                            <span class="input-static" title="<?= e($user['email']) ?>"><?= e($user['email']) ?></span>
                            <a class="input-action-text" href="#bindings">更换邮箱</a>
                        </span>
                        <span class="field-help">邮箱属于账号绑定信息，请前往 <a href="#bindings">账号绑定</a> 验证当前登录密码后更换。</span>
                    </div>
                    <label class="field">
                        <span class="field-label">手机号 <em>选填，用于 phone scope</em></span>
                        <span class="input-wrap">
                            <?= icon('phone') ?>
                            <input type="text" name="phone" value="<?= e($user['phone']) ?>" maxlength="30" autocomplete="tel" placeholder="+86 138 0000 0000">
                        </span>
                    </label>
                </div>
                <label class="field">
                    <span class="field-label">个人简介 <em>选填，最多 200 字</em></span>
                    <span class="input-wrap">
                        <textarea name="bio" rows="3" maxlength="200" placeholder="介绍一下你自己，会通过 userinfo 返回给子站"><?= e($user['bio']) ?></textarea>
                    </span>
                </label>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= icon('check') ?>保存个人资料</button>
                </div>
            </form>
        </section>

        <section class="panel" id="bindings">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('link') ?></span>
                <div>
                    <h2>账号绑定</h2>
                    <p>绑定邮箱与第三方账号后，可以使用对应方式快速登录身份中心；第三方账号仅保存公开昵称与唯一标识。</p>
                </div>
            </header>

            <ul class="binding-list">
                <li class="binding-item is-bound">
                    <span class="binding-mark binding-mark-email"><?= icon('mail') ?></span>
                    <div class="binding-copy">
                        <strong>邮箱 <span class="binding-status is-on">已绑定</span></strong>
                        <span class="binding-detail"><?= e($user['email']) ?></span>
                        <span class="binding-note">用于账号登录与账户通知；更换邮箱需要验证当前登录密码。</span>
                    </div>
                    <details class="binding-email-edit">
                        <summary class="btn btn-ghost btn-sm"><?= icon('refresh') ?>更换邮箱</summary>
                        <form method="post" action="<?= e($accountUrl) ?>" class="binding-email-form form-stack" novalidate>
                            <?= \Iam\Csrf::field() ?>
                            <input type="hidden" name="action" value="email">
                            <label class="field">
                                <span class="field-label">新邮箱地址</span>
                                <span class="input-wrap">
                                    <?= icon('mail') ?>
                                    <input type="email" name="email" required maxlength="190" autocomplete="email" placeholder="you@example.com" spellcheck="false">
                                </span>
                            </label>
                            <label class="field">
                                <span class="field-label">当前登录密码 <em>验证身份</em></span>
                                <span class="input-wrap">
                                    <?= icon('key') ?>
                                    <input type="password" name="current_password" required autocomplete="current-password" placeholder="输入当前密码" data-password-input>
                                    <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                                </span>
                            </label>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary btn-sm"><?= icon('check') ?>确认更换邮箱</button>
                            </div>
                        </form>
                    </details>
                </li>

                <?php foreach ($socialProviders as $providerKey => $providerMeta): ?>
                    <?php
                    $binding = $socialBindings[$providerKey] ?? null;
                    $providerEnabled = !empty($providerMeta['enabled']);
                    $providerLabel = (string) $providerMeta['label'];
                    $bindingNickname = $binding !== null ? trim((string) $binding['nickname']) : '';
                    $bindingEmail = $binding !== null ? trim((string) $binding['email']) : '';
                    ?>
                    <li class="binding-item<?= $binding !== null ? ' is-bound' : '' ?>">
                        <span class="binding-mark" style="--provider-color: <?= e((string) $providerMeta['color']) ?>"><?= icon((string) $providerMeta['icon']) ?></span>
                        <div class="binding-copy">
                            <strong><?= e($providerLabel) ?>
                                <span class="binding-status <?= $binding !== null ? 'is-on' : '' ?>"><?= $binding !== null ? '已绑定' : '未绑定' ?></span>
                                <?php if (!$providerEnabled): ?><span class="binding-status">已停用</span><?php endif; ?>
                            </strong>
                            <?php if ($binding !== null): ?>
                                <span class="binding-detail"><?= e($bindingNickname !== '' ? $bindingNickname : $providerLabel . ' 账号') ?><?= $bindingEmail !== '' ? ' · ' . e($bindingEmail) : '' ?></span>
                                <span class="binding-note">绑定于 <?= e(format_datetime((string) $binding['created_at'])) ?><?= $providerEnabled ? ' · 可用于登录身份中心' : ' · 管理员已停用该登录方式，仍可解绑' ?></span>
                            <?php else: ?>
                                <span class="binding-detail">尚未绑定 <?= e($providerLabel) ?> 账号</span>
                                <span class="binding-note"><?= $providerEnabled ? '绑定后可使用 ' . e($providerLabel) . ' 一键登录身份中心。' : '管理员尚未启用此绑定方式。' ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="binding-actions">
                            <?php if ($binding !== null): ?>
                                <form method="post" action="<?= e($accountUrl) ?>">
                                    <?= \Iam\Csrf::field() ?>
                                    <input type="hidden" name="action" value="unbind_social">
                                    <input type="hidden" name="provider" value="<?= e($providerKey) ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm btn-danger-text" data-confirm-submit="解绑后将无法使用该 <?= e($providerLabel) ?> 账号登录，确定解绑吗？">解绑</button>
                                </form>
                            <?php elseif ($providerEnabled): ?>
                                <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/account/social/' . $providerKey)) ?>"><?= icon('plus') ?>绑定</a>
                            <?php else: ?>
                                <span class="binding-disabled">未启用</span>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <?php if ($socialProviders === []): ?>
                <div class="callout"><?= icon('info') ?><span>管理员尚未启用第三方账号绑定。你仍然可以使用邮箱与密码登录，并在上方更换绑定邮箱。</span></div>
            <?php endif; ?>
        </section>

        <section class="panel" id="avatar">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('aperture') ?></span>
                <div>
                    <h2>个人头像</h2>
                    <p>头像会显示在控制台、用户列表，并通过 <code>picture</code> 声明提供给子站。</p>
                </div>
            </header>
            <?php if (!$avatarAvailable): ?>
                <div class="callout"><?= icon('info') ?><span>服务器未启用 GD 或 Fileinfo 扩展，暂时无法上传头像；系统会使用昵称首字母作为头像。</span></div>
            <?php else: ?>
                <div class="avatar-editor">
                    <div class="avatar-preview" data-avatar-preview aria-label="当前头像预览"><?= avatar_html($user, 'avatar-xl') ?></div>
                    <div class="avatar-editor-main">
                        <form method="post" action="<?= e($accountUrl) ?>" enctype="multipart/form-data" class="form-stack avatar-form">
                            <?= \Iam\Csrf::field() ?>
                            <input type="hidden" name="action" value="avatar">
                            <label class="field">
                                <span class="field-label">选择图片 <em>JPG / PNG / WebP / GIF，最大 <?= e((string) $avatarMaxMb) ?> MB</em></span>
                                <input class="avatar-file-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required data-avatar-input data-avatar-max-mb="<?= e((string) $avatarMaxMb) ?>">
                                <span class="field-help">上传后会自动居中裁剪为 256×256 的正方形图片并压缩；保存成功后会替换当前头像，原头像文件将被清理。</span>
                            </label>
                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary"><?= icon('aperture') ?>保存头像</button>
                            </div>
                        </form>
                        <?php if ($hasAvatar): ?>
                            <form method="post" action="<?= e($accountUrl) ?>" class="avatar-remove-form">
                                <?= \Iam\Csrf::field() ?>
                                <input type="hidden" name="action" value="remove_avatar">
                                <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="移除后头像将恢复为昵称首字母，确定移除吗？">移除当前头像</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel" id="password">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('lock') ?></span>
                <div>
                    <h2>登录密码</h2>
                    <p>修改后当前会话保持登录，其他设备上的身份中心会话会被全部下线；已签发给子站的令牌不受影响。</p>
                </div>
            </header>
            <form method="post" action="<?= e($accountUrl) ?>" class="form-stack" novalidate>
                <?= \Iam\Csrf::field() ?>
                <input type="hidden" name="action" value="password">
                <label class="field">
                    <span class="field-label">当前密码</span>
                    <span class="input-wrap">
                        <?= icon('key') ?>
                        <input type="password" name="current_password" required autocomplete="current-password" placeholder="输入当前登录密码" data-password-input>
                        <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                    </span>
                </label>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">新密码 <em>至少 <?= (int) $minPasswordLength ?> 位<?= $passwordRequireMixed ? '，至少 3 类字符' : '' ?></em></span>
                        <span class="input-wrap">
                            <?= icon('lock') ?>
                            <input type="password" name="new_password" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" autocomplete="new-password" placeholder="设置新密码" data-password-input data-strength-source="<?= (int) $minPasswordLength ?>" data-strength-username="<?= e($user['username']) ?>">
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                        </span>
                        <div class="password-meter" data-password-meter hidden>
                            <div class="password-meter-head"><span>密码强度</span><strong data-password-meter-label>—</strong></div>
                            <div class="password-meter-track"><i data-password-meter-bar></i></div>
                            <p class="password-meter-hint" data-password-meter-hint></p>
                        </div>
                    </label>
                    <label class="field">
                        <span class="field-label">确认新密码</span>
                        <span class="input-wrap">
                            <?= icon('lock') ?>
                            <input type="password" name="new_password_confirm" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" autocomplete="new-password" placeholder="再输入一次" data-password-input>
                        </span>
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= icon('check') ?>更新登录密码</button>
                </div>
            </form>
        </section>

        <section class="panel" id="sessions">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('globe') ?></span>
                <div>
                    <h2>登录会话</h2>
                    <p>以下设备当前保持着你的身份中心登录状态。发现不认识的设备时，请立即下线并修改密码。</p>
                </div>
                <?php if (count($sessions) > 1): ?>
                    <form method="post" action="<?= e($accountUrl) ?>" class="panel-head-action">
                        <?= \Iam\Csrf::field() ?>
                        <input type="hidden" name="action" value="revoke_other_sessions">
                        <button type="submit" class="btn btn-ghost btn-sm" data-confirm-submit="将下线除当前设备外的全部登录会话（包括记住登录），确定继续吗？"><?= icon('logout') ?>下线其他设备</button>
                    </form>
                <?php endif; ?>
            </header>
            <?php if ($sessions === []): ?>
                <p class="muted">当前没有有效的登录会话。</p>
            <?php else: ?>
                <ul class="session-list">
                    <?php foreach ($sessions as $s): ?>
                        <?php $isCurrent = hash_equals((string) $s['session_hash'], (string) $currentHash); ?>
                        <li class="session-item<?= $isCurrent ? ' is-current' : '' ?>">
                            <span class="session-icon"><?= icon('globe') ?></span>
                            <div class="session-copy">
                                <strong><?= e(device_label((string) $s['user_agent'])) ?><?php if ($isCurrent): ?> <span class="self-tag">当前设备</span><?php endif; ?><?php if ((int) $s['remember'] === 1): ?> <span class="self-tag self-tag-trusted">记住登录</span><?php endif; ?></strong>
                                <span>IP <?= e($s['ip']) ?> · 登录于 <?= e(format_datetime(date('Y-m-d H:i:s', (int) $s['created_at']))) ?> · 最近活跃 <?= e(relative_time(date('Y-m-d H:i:s', (int) $s['last_seen_at']))) ?></span>
                                <span>有效期至 <?= e(format_datetime(date('Y-m-d H:i:s', (int) $s['expires_at']))) ?></span>
                            </div>
                            <form method="post" action="<?= e($accountUrl) ?>">
                                <?= \Iam\Csrf::field() ?>
                                <input type="hidden" name="action" value="revoke_session">
                                <input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>">
                                <button type="submit" class="btn btn-quiet btn-sm btn-danger-text"<?= $isCurrent ? ' data-confirm-submit="这是你当前正在使用的会话，退出后需要重新登录。确定退出吗？"' : '' ?>><?= $isCurrent ? '退出' : '下线' ?></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel" id="login-security">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('shield') ?></span>
                <div>
                    <h2>登录安全检测</h2>
                    <p>你最近 8 次登录尝试，以及系统识别出的新设备、新 IP、连续失败等风险信号。</p>
                </div>
            </header>
            <?php if ((int) $accountSecurity['suspicious_7d'] > 0 || (int) $accountSecurity['failed_24h'] > 0): ?>
                <div class="callout<?= (int) $accountSecurity['suspicious_7d'] > 0 ? ' callout-warn' : '' ?>">
                    <?= icon('alert') ?>
                    <span>近 7 天检测到 <strong><?= (int) $accountSecurity['suspicious_7d'] ?></strong> 次带风险信号的成功登录，近 24 小时有 <strong><?= (int) $accountSecurity['failed_24h'] ?></strong> 次失败尝试。如果这些操作不是你本人进行的，请立即修改密码并下线其他会话。</span>
                </div>
            <?php endif; ?>
            <?php if ($loginRecords === []): ?>
                <p class="muted">暂无登录记录。</p>
            <?php else: ?>
                <ul class="login-record-list">
                    <?php foreach ($loginRecords as $record): ?>
                        <?php
                        $isOk = $record['status'] === 'success';
                        $riskLevel = (string) $record['risk_level'];
                        $riskTone = \Iam\SecurityService::riskTone($riskLevel);
                        $flags = \Iam\SecurityService::flagLabels(\Iam\SecurityService::flagsFromString((string) $record['risk_flags']));
                        ?>
                        <li class="login-record-item<?= $riskLevel === 'high' ? ' is-high' : '' ?>">
                            <span class="event-dot event-<?= $isOk ? ($riskLevel === 'low' ? 'ok' : $riskTone) : 'danger' ?>"></span>
                            <div class="login-record-copy">
                                <strong>
                                    <span class="event-badge event-<?= $isOk ? ($riskLevel === 'low' ? 'ok' : $riskTone) : 'danger' ?>"><?= e(\Iam\SecurityService::statusLabel((string) $record['status'])) ?></span>
                                    <?= e(device_label((string) $record['user_agent'])) ?>
                                    <?php if ($isOk && $riskLevel !== 'low'): ?>
                                        <span class="event-badge event-<?= e($riskTone) ?>"><?= e(\Iam\SecurityService::riskLabel($riskLevel)) ?></span>
                                    <?php endif; ?>
                                </strong>
                                <span>IP <?= e($record['ip']) ?> · <?= e(format_datetime((string) $record['created_at'])) ?> · <?= e(relative_time((string) $record['created_at'])) ?></span>
                                <?php if ($flags !== []): ?>
                                    <span class="login-record-flags">风险信号：<?= e(implode('、', $flags)) ?></span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel" id="apps">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('code') ?></span>
                <div>
                    <h2>已授权应用</h2>
                    <p>这些应用可以使用你的统一账号登录并读取你授权的信息。撤销后，该应用当前持有的令牌会立即失效。</p>
                </div>
            </header>
            <?php if ($grants === []): ?>
                <div class="empty-inline">
                    <span class="empty-glyph"><?= icon('code') ?></span>
                    <div class="empty-inline-left">
                        <strong>还没有授权任何应用</strong>
                        <p>前往 <a href="<?= e(route_url('/demo')) ?>">示例应用</a> 查看登录流程，授权过的应用会出现在这里。</p>
                    </div>
                </div>
            <?php else: ?>
                <ul class="grant-list">
                    <?php foreach ($grants as $g): ?>
                        <li class="grant-item">
                            <span class="app-mark"><?= icon('code') ?></span>
                            <div class="grant-copy">
                                <strong><?= e($g['client_name']) ?> <code><?= e($g['oauth_client_id']) ?></code></strong>
                                <div class="scope-chip-row">
                                    <?php foreach ($scopeText((string) $g['scopes']) as $scope): ?>
                                        <span class="scope-chip" title="<?= e($scopeLabels[$scope][1] ?? '') ?>"><?= e($scopeLabels[$scope][0] ?? $scope) ?></span>
                                    <?php endforeach; ?>
                                </div>
                                <span class="grant-time">授权于 <?= e(format_datetime($g['created_at'])) ?> · 最近使用/更新 <?= e(format_datetime($g['updated_at'])) ?></span>
                            </div>
                            <form method="post" action="<?= e($accountUrl) ?>">
                                <?= \Iam\Csrf::field() ?>
                                <input type="hidden" name="action" value="revoke_grant">
                                <input type="hidden" name="client_ref" value="<?= (int) $g['client_ref'] ?>">
                                <button type="submit" class="btn btn-ghost btn-sm btn-danger-text" data-confirm-submit="撤销后，「<?= e($g['client_name']) ?>」将无法继续使用你的账号，且其持有的令牌立即失效。确定撤销吗？">撤销授权</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <aside class="account-side">
        <section class="panel panel-compact account-tip">
            <span class="panel-icon"><?= icon('shield') ?></span>
            <h2>账号安全提示</h2>
            <p>一个强密码应当足够长且不复用。若发现异常登录，请先修改密码（会自动下线其他设备），再到“已授权应用”中撤销可疑应用；同时检查“账号绑定”中是否存在不认识的第三方账号。</p>
        </section>
        <section class="panel panel-compact account-links">
            <h2>快捷入口</h2>
            <a class="text-link" href="#bindings"><?= icon('link') ?>账号绑定</a>
            <a class="text-link" href="<?= e(route_url('/demo')) ?>"><?= icon('fingerprint') ?>打开示例子站</a>
            <a class="text-link" href="<?= e(route_url('/docs')) ?>"><?= icon('book') ?>接入文档</a>
            <?php if (\Iam\Auth::can('dashboard.view')): ?>
                <a class="text-link" href="<?= e(route_url('/app')) ?>"><?= icon('dashboard') ?>返回管理台</a>
            <?php endif; ?>
            <a class="text-link" href="<?= e(route_url('/.well-known/openid-configuration')) ?>" target="_blank" rel="noopener"><?= icon('globe') ?>OIDC Discovery</a>
        </section>
        <section class="panel panel-compact">
            <header class="panel-head"><span class="panel-icon"><?= icon('key') ?></span><div><h2>我的令牌概况</h2></div></header>
            <dl class="fact-list">
                <div><dt>有效令牌</dt><dd><?= e(number_format($activeTokenCount)) ?> 枚</dd></div>
                <div><dt>涉及应用</dt><dd><?= e((string) $activeTokenApps) ?> 个</dd></div>
                <div><dt>最近使用令牌</dt><dd><?= !empty($tokenLastUsed) ? e(relative_time(date('Y-m-d H:i:s', (int) $tokenLastUsed))) : '尚未使用' ?></dd></div>
                <div><dt>我的角色</dt><dd><?= e(implode('、', array_map(static fn (array $r): string => (string) $r['name'], $roles)) ?: '未分配') ?></dd></div>
            </dl>
        </section>
    </aside>
</div>
