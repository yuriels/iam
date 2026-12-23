<?php
$siteName = (string) setting('site_name', 'Origir IAM');
$registrationOpen = !empty($registrationOpen);
$inviteRequired = !empty($inviteRequired);
$errors = $errors ?? [];
$old = $old ?? ['username' => '', 'email' => '', 'display_name' => '', 'invite_code' => ''];
$passwordRequireMixed = $passwordRequireMixed ?? true;
?>
<div class="entry-shell">
    <?= partial('auth/partials/showcase') ?>

    <section class="entry-panel">
        <div class="entry-panel-top">
            <span class="entry-panel-site"><?= e($siteName) ?> <em>/ 注册</em></span>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                <span class="theme-icon-sun"><?= icon('sun') ?></span>
                <span class="theme-icon-moon"><?= icon('moon') ?></span>
            </button>
        </div>

        <div class="entry-card">
            <div class="flash-stack entry-flashes" aria-live="polite">
                <?= partial('partials/flashes') ?>
            </div>

            <?php if (!$registrationOpen): ?>
                <p class="entry-kicker entry-kicker-sm"><i></i> 注册已关闭</p>
                <h2 class="entry-title">暂时没有开放注册</h2>
                <p class="entry-lead-sm">站点目前仅限已有账号登录。如果你需要账号，请联系管理员开放注册，或由管理员在后台为你创建。</p>
                <div class="entry-closed">
                    <span class="entry-closed-icon"><?= icon('lock') ?></span>
                    <div>
                        <strong>已有账号？</strong>
                        <p>可以直接返回登录页使用已有账号登录。</p>
                    </div>
                </div>
                <a class="btn btn-primary btn-lg btn-block entry-submit" href="<?= e(route_url('/login')) ?>">
                    <span>返回登录</span>
                    <?= icon('arrow-right') ?>
                </a>
            <?php else: ?>
                <p class="entry-kicker entry-kicker-sm"><i></i> 创建账号</p>
                <h2 class="entry-title">注册 <?= e($siteName) ?> 账号</h2>
                <p class="entry-lead-sm">填写以下信息完成注册，注册后将自动登录。</p>

                <?php if (!empty($errors['form'])): ?>
                    <div class="entry-form-error" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
                <?php endif; ?>

                <form method="post" action="<?= e(route_url('/register')) ?>" class="entry-form form-stack" novalidate>
                    <?= \Iam\Csrf::field() ?>
                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">用户名 <em>3–20 位字母、数字或下划线</em></span>
                            <span class="input-wrap<?= isset($errors['username']) ? ' has-error' : '' ?>">
                                <?= icon('user') ?>
                                <input type="text" name="username" value="<?= e($old['username'] ?? '') ?>" autocomplete="username" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}" autofocus placeholder="例如：alice" spellcheck="false">
                            </span>
                            <?php if (isset($errors['username'])): ?><span class="field-error"><?= e($errors['username']) ?></span><?php endif; ?>
                        </label>
                        <label class="field">
                            <span class="field-label">昵称 <em>选填</em></span>
                            <span class="input-wrap<?= isset($errors['display_name']) ? ' has-error' : '' ?>">
                                <?= icon('fingerprint') ?>
                                <input type="text" name="display_name" value="<?= e($old['display_name'] ?? '') ?>" maxlength="40" autocomplete="nickname" placeholder="显示给子站的名称">
                            </span>
                            <?php if (isset($errors['display_name'])): ?><span class="field-error"><?= e($errors['display_name']) ?></span><?php endif; ?>
                        </label>
                    </div>
                    <label class="field">
                        <span class="field-label">邮箱</span>
                        <span class="input-wrap<?= isset($errors['email']) ? ' has-error' : '' ?>">
                            <?= icon('mail') ?>
                            <input type="email" name="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="email" required placeholder="you@example.com" spellcheck="false">
                        </span>
                        <?php if (isset($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
                    </label>
                    <?php if ($inviteRequired): ?>
                        <label class="field">
                            <span class="field-label">邀请码 <em>本站当前需要邀请码</em></span>
                            <span class="input-wrap<?= isset($errors['invite_code']) ? ' has-error' : '' ?>">
                                <?= icon('key') ?>
                                <input type="text" name="invite_code" value="<?= e($old['invite_code'] ?? '') ?>" autocomplete="off" required placeholder="输入管理员提供的邀请码" spellcheck="false">
                            </span>
                            <?php if (isset($errors['invite_code'])): ?><span class="field-error"><?= e($errors['invite_code']) ?></span><?php endif; ?>
                        </label>
                    <?php endif; ?>
                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">密码 <em>至少 <?= (int) $minPasswordLength ?> 位<?= $passwordRequireMixed ? '，至少 3 类字符' : '' ?></em></span>
                            <span class="input-wrap<?= isset($errors['password']) ? ' has-error' : '' ?>">
                                <?= icon('lock') ?>
                                <input type="password" name="password" autocomplete="new-password" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" placeholder="设置登录密码" data-password-input data-strength-source="<?= (int) $minPasswordLength ?>">
                                <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                            </span>
                            <div class="password-meter" data-password-meter hidden>
                                <div class="password-meter-head"><span>密码强度</span><strong data-password-meter-label>—</strong></div>
                                <div class="password-meter-track"><i data-password-meter-bar></i></div>
                                <p class="password-meter-hint" data-password-meter-hint></p>
                            </div>
                            <?php if (isset($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
                        </label>
                        <label class="field">
                            <span class="field-label">确认密码</span>
                            <span class="input-wrap<?= isset($errors['password_confirm']) ? ' has-error' : '' ?>">
                                <?= icon('lock') ?>
                                <input type="password" name="password_confirm" autocomplete="new-password" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" placeholder="再输入一次" data-password-input>
                            </span>
                            <?php if (isset($errors['password_confirm'])): ?><span class="field-error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg btn-block entry-submit">
                        <span>创建账号并登录</span>
                        <?= icon('arrow-right') ?>
                    </button>
                </form>

                <p class="entry-switch-link">已经有账号了？<a href="<?= e(route_url('/login')) ?>">返回登录</a></p>
            <?php endif; ?>
        </div>

        <footer class="entry-foot">
            <span><?= e($siteName) ?> 统一身份中心</span>
            <span><a href="<?= e(route_url('/docs')) ?>">接入文档</a> · <a href="<?= e(route_url('/demo')) ?>">示例应用</a></span>
        </footer>
    </section>
</div>
