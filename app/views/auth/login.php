<?php
$siteName = (string) setting('site_name', 'Origir IAM');
$registerOpen = !empty($registerOpen);
$socialProviders = is_array($socialProviders ?? null) ? $socialProviders : [];
?>
<div class="entry-shell">
    <?= partial('auth/partials/showcase') ?>

    <section class="entry-panel">
        <div class="entry-panel-top">
            <span class="entry-panel-site"><?= e($siteName) ?> <em>/ 登录</em></span>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                <span class="theme-icon-sun"><?= icon('sun') ?></span>
                <span class="theme-icon-moon"><?= icon('moon') ?></span>
            </button>
        </div>

        <div class="entry-stack">
        <div class="entry-card">
            <p class="entry-kicker entry-kicker-sm"><i></i> 欢迎回来</p>
            <h2 class="entry-title">登录你的 <?= e($siteName) ?> 账号</h2>
            <p class="entry-lead-sm">使用账号与密码登录身份中心，登录后返回刚才访问的应用。</p>

            <div class="flash-stack entry-flashes" aria-live="polite">
                <?= partial('partials/flashes') ?>
            </div>

            <form method="post" action="<?= e(route_url('/login')) ?>" class="entry-form form-stack" novalidate>
                <?= \Iam\Csrf::field() ?>
                <label class="field">
                    <span class="field-label">用户名或邮箱</span>
                    <span class="input-wrap">
                        <?= icon('user') ?>
                        <input type="text" name="username" value="<?= e($prefill['username'] ?? '') ?>" autocomplete="username" required autofocus placeholder="用户名或 you@example.com" spellcheck="false">
                    </span>
                </label>
                <label class="field">
                    <span class="field-label">密码</span>
                    <span class="input-wrap">
                        <?= icon('key') ?>
                        <input type="password" name="password" autocomplete="current-password" required placeholder="输入登录密码" data-password-input>
                        <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                    </span>
                </label>
                <label class="remember-row">
                    <input type="checkbox" name="remember" value="1">
                    <span class="remember-ui" aria-hidden="true"><?= icon('check') ?></span>
                    <span>在此设备上记住登录状态</span>
                </label>
                <button type="submit" class="btn btn-primary btn-lg btn-block entry-submit">
                    <span>登录</span>
                    <?= icon('arrow-right') ?>
                </button>
            </form>

            <?php if ($socialProviders !== []): ?>
                <div class="social-divider"><span>或使用第三方账号登录</span></div>
                <div class="social-login-grid">
                    <?php foreach ($socialProviders as $providerKey => $providerMeta): ?>
                        <a class="social-login-btn" href="<?= e(route_url('/auth/social/' . $providerKey)) ?>" style="--provider-color: <?= e((string) $providerMeta['color']) ?>">
                            <span class="social-provider-mark"><?= icon((string) $providerMeta['icon']) ?></span>
                            <span>使用 <?= e((string) $providerMeta['label']) ?> 登录</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($registerOpen): ?>
                <p class="entry-switch-link">还没有账号？<a href="<?= e(route_url('/register')) ?>">立即注册</a></p>
            <?php else: ?>
                <p class="entry-switch-link entry-muted">当前未开放自助注册，请联系管理员创建账号。</p>
            <?php endif; ?>
        </div>
        </div>

        <footer class="entry-foot">
            <span><?= e($siteName) ?> 统一身份中心</span>
            <span><a href="<?= e(route_url('/docs')) ?>">接入文档</a> · <a href="<?= e(route_url('/demo')) ?>">示例应用</a></span>
        </footer>
    </section>
</div>
