<?php
$scopeIcons = [
    'openid' => 'fingerprint',
    'profile' => 'user',
    'email' => 'mail',
    'phone' => 'phone',
    'roles' => 'shield',
    'permissions' => 'key',
    'offline_access' => 'refresh',
];
$user = $user ?? \Iam\Auth::user();
?>
<div class="entry-shell">
    <?= partial('auth/partials/showcase') ?>

    <section class="entry-panel">
        <div class="entry-panel-top">
            <span class="entry-panel-site"><?= e($siteName) ?> <em>/ 授权确认</em></span>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                <span class="theme-icon-sun"><?= icon('sun') ?></span>
                <span class="theme-icon-moon"><?= icon('moon') ?></span>
            </button>
        </div>

        <div class="entry-card consent-card">
            <p class="entry-kicker entry-kicker-sm"><i></i> 授权确认</p>
            <h2 class="entry-title">「<?= e($client['name']) ?>」请求访问你的账号</h2>
            <p class="entry-lead-sm">确认后将跳转回该应用。你可以随时在「账户中心 → 已授权应用」中撤销授权。</p>

            <div class="consent-app">
                <span class="consent-app-mark"><?= icon('code') ?></span>
                <div>
                    <strong><?= e($client['name']) ?></strong>
                    <span><?= e($client['homepage_url'] ?: $client['client_id']) ?></span>
                </div>
                <span class="consent-app-tag"><?= !empty($client['is_first_party']) ? '可信应用' : '第三方应用' ?></span>
            </div>

            <div class="consent-user">
                <?= avatar_html($user) ?>
                <div>
                    <span>当前登录账号</span>
                    <strong><?= e(user_display_name($user)) ?> <em>@<?= e($user['username'] ?? '') ?></em></strong>
                </div>
            </div>

            <ul class="consent-scopes">
                <?php foreach ($scopes as $scope): ?>
                    <?php [$label, $desc] = $scopeLabels[$scope] ?? [$scope, '']; ?>
                    <li>
                        <span class="consent-scope-icon"><?= icon($scopeIcons[$scope] ?? 'check') ?></span>
                        <div>
                            <strong><?= e($label) ?> <code><?= e($scope) ?></code></strong>
                            <span><?= e($desc) ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="consent-note">
                <?= icon('info') ?>
                <span>授权后，该应用可以在你同意的范围内读取上述信息。</span>
            </div>

            <form method="post" action="<?= e(route_url('/oauth/authorize/decision')) ?>" class="consent-actions">
                <?= \Iam\Csrf::field() ?>
                <input type="hidden" name="_consent_token" value="<?= e($consentToken) ?>">
                <button type="submit" name="decision" value="deny" class="btn btn-ghost btn-lg">拒绝</button>
                <button type="submit" name="decision" value="approve" class="btn btn-primary btn-lg"><?= icon('check') ?>同意授权</button>
            </form>
        </div>

        <footer class="entry-foot">
            <span><?= e($siteName) ?> 统一身份中心</span>
            <span>OAuth 2.0 授权码流程 · PKCE</span>
        </footer>
    </section>
</div>
