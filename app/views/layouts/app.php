<?php
$siteName = $siteName ?? (string) setting('site_name', 'Origir IAM');
$user = $user ?? \Iam\Auth::user() ?? ['username' => 'admin', 'display_name' => ''];
$activeNav = $activeNav ?? '';
$topbarAction = $topbarAction ?? null;
$pageScript = $pageScript ?? null;
$jsConfig = array_merge([
    'csrf' => \Iam\Csrf::token(),
], $jsConfig ?? []);

$navClients = (int) \Iam\Database::value('SELECT COUNT(*) FROM oauth_clients WHERE enabled = 1');
$navOnlineSessions = (int) \Iam\Database::value('SELECT COUNT(*) FROM user_sessions WHERE expires_at > ?', [time()]);
$navActiveTokens = (int) \Iam\Database::value("SELECT COUNT(*) FROM oauth_tokens WHERE token_type = 'access' AND revoked_at IS NULL AND expires_at > ?", [time()]);
$navUserCount = \Iam\Auth::can('users.view') ? (int) \Iam\Database::value('SELECT COUNT(*) FROM users') : 0;
$navClientTotal = \Iam\Auth::can('clients.view') ? (int) \Iam\Database::value('SELECT COUNT(*) FROM oauth_clients') : 0;

$navItems = [];
if (\Iam\Auth::can('dashboard.view')) {
    $navItems[] = ['key' => 'dashboard', 'label' => '概览', 'href' => route_url('/app'), 'icon' => 'dashboard'];
}
if (\Iam\Auth::can('users.view')) {
    $navItems[] = ['key' => 'users', 'label' => '用户', 'href' => route_url('/app/users'), 'icon' => 'users', 'count' => $navUserCount];
}
if (\Iam\Auth::can('roles.view')) {
    $navItems[] = ['key' => 'roles', 'label' => '角色权限', 'href' => route_url('/app/roles'), 'icon' => 'shield'];
}
if (\Iam\Auth::can('clients.view')) {
    $navItems[] = ['key' => 'clients', 'label' => '应用接入', 'href' => route_url('/app/clients'), 'icon' => 'code', 'count' => $navClientTotal];
    $navItems[] = ['key' => 'systems', 'label' => '已接入系统', 'href' => route_url('/app/systems'), 'icon' => 'layers'];
}
if (\Iam\Auth::can('grants.view')) {
    $navItems[] = ['key' => 'grants', 'label' => '授权与会话', 'href' => route_url('/app/grants'), 'icon' => 'key'];
}
if (\Iam\Auth::can('audit.view')) {
    $navItems[] = ['key' => 'audit', 'label' => '审计日志', 'href' => route_url('/app/audit'), 'icon' => 'file-text'];
}
if (\Iam\Auth::can('security.view')) {
    $navSecurityLocked = count(\Iam\SecurityService::lockedAccounts());
    $navItems[] = ['key' => 'security', 'label' => '安全检测', 'href' => route_url('/app/security'), 'icon' => 'activity', 'count' => $navSecurityLocked > 0 ? $navSecurityLocked : 0];
}
if (\Iam\Auth::can('settings.manage')) {
    $navItems[] = ['key' => 'settings', 'label' => '系统设置', 'href' => route_url('/app/settings'), 'icon' => 'settings'];
    $navItems[] = ['key' => 'updates', 'label' => '版本更新', 'href' => route_url('/app/updates'), 'icon' => 'refresh'];
}
$navItems[] = ['key' => 'account', 'label' => '账户中心', 'href' => route_url('/account'), 'icon' => 'user'];
$surfaceStyle = (string) \Iam\Settings::get('surface_style', 'glass');
if (!in_array($surfaceStyle, ['classic', 'glass'], true)) {
    $surfaceStyle = 'glass';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? $siteName, 'metaDescription' => $siteName . ' 统一身份中心管理台']) ?>
</head>
<body class="app-body app-surface-<?= e($surfaceStyle) ?>">
<?= partial('partials/icons') ?>
<a class="skip-link" href="#main-content">跳到主要内容</a>
<div class="app-shell">
    <aside class="sidebar">
        <a class="sidebar-brand" href="<?= e(\Iam\Auth::homeUrl()) ?>" aria-label="<?= e($siteName) ?> 首页">
            <?= brand_html('brand brand-dark') ?>
        </a>

        <nav class="nav" aria-label="主导航">
            <?php foreach ($navItems as $item): ?>
                <a class="nav-item<?= $activeNav === $item['key'] ? ' is-active' : '' ?>" href="<?= e($item['href']) ?>" aria-label="<?= e($item['label']) ?>"<?= $activeNav === $item['key'] ? ' aria-current="page"' : '' ?>>
                    <?= icon($item['icon']) ?>
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['count'])): ?><span class="nav-count"><?= e((string) $item['count']) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <div class="storage-card">
                <div class="storage-head">
                    <span><?= icon('fingerprint') ?> 身份网络</span>
                    <span class="storage-live"><i></i> <span>运行中</span></span>
                </div>
                <p class="storage-number"><?= e(number_format($navClients)) ?> <small>个应用已启用</small></p>
                <p class="storage-meta">在线会话 <?= e(number_format($navOnlineSessions)) ?> · 有效令牌 <?= e(number_format($navActiveTokens)) ?></p>
            </div>

            <div class="account">
                <a class="account-avatar-link" href="<?= e(route_url('/account')) ?>" title="账户中心" aria-label="账户中心"><?= avatar_html($user) ?></a>
                <a class="account-name" href="<?= e(route_url('/account')) ?>" title="<?= e(user_display_name($user)) ?> · 账户中心"><?= e(user_display_name($user)) ?></a>
                <div class="account-actions">
                    <a class="icon-btn" href="<?= e(route_url('/docs')) ?>" aria-label="接入文档" title="接入文档"><?= icon('book') ?></a>
                    <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                        <span class="theme-icon-sun"><?= icon('sun') ?></span>
                        <span class="theme-icon-moon"><?= icon('moon') ?></span>
                    </button>
                    <form method="post" action="<?= e(route_url('/logout')) ?>" class="logout-form">
                        <?= \Iam\Csrf::field() ?>
                        <button type="submit" class="icon-btn" aria-label="退出登录" title="退出登录"><?= icon('logout') ?></button>
                    </form>
                </div>
            </div>
        </div>
    </aside>

    <main class="main" id="main-content">
        <header class="topbar">
            <div class="topbar-copy">
                <h1 class="topbar-title"><?= e($topbarTitle ?? '') ?></h1>
                <p class="topbar-subtitle"><?= e($topbarSubtitle ?? '') ?></p>
            </div>
            <?php if (is_array($topbarAction)): ?>
                <a class="btn btn-<?= e($topbarAction['style'] ?? 'ghost') ?> btn-sm topbar-action" href="<?= e($topbarAction['href'] ?? '#') ?>">
                    <?= icon($topbarAction['icon'] ?? 'arrow-right') ?>
                    <span><?= e($topbarAction['label'] ?? '') ?></span>
                </a>
            <?php endif; ?>
        </header>

        <div class="flash-stack" aria-live="polite">
            <?= partial('partials/flashes') ?>
        </div>

        <div class="page-content">
            <?= $content ?>
        </div>
    </main>
</div>

<div id="toast-stack" class="toast-stack" aria-live="polite" aria-atomic="false"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.IAM = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
<?php if ($pageScript): ?>
    <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
<?php endif; ?>
</body>
</html>
