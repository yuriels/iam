<?php
$publicNav = $publicNav ?? false;
$siteName = is_installed() ? (string) setting('site_name', 'Origir IAM') : 'Origir IAM';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? $siteName, 'metaDescription' => $metaDescription ?? $siteName]) ?>
</head>
<body class="plain-body public-body">
<?= partial('partials/icons') ?>
<header class="plain-top public-top">
    <a class="brand" href="<?= e(is_installed() ? route_url('/') : install_url('/install')) ?>"><?= brand_html('brand') ?></a>
    <div class="public-top-actions">
        <?php if ($publicNav): ?>
            <nav class="public-nav" aria-label="站点导航">
                <a href="<?= e(route_url('/demo')) ?>">示例应用</a>
                <a href="<?= e(route_url('/docs')) ?>">接入文档</a>
                <?php if (\Iam\Auth::check()): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(\Iam\Auth::homeUrl()) ?>"><?= icon('dashboard') ?><span>进入控制台</span></a>
                <?php else: ?>
                    <a class="btn btn-primary btn-sm" href="<?= e(route_url('/login')) ?>"><?= icon('key') ?><span>登录</span></a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
        <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
            <span class="theme-icon-sun"><?= icon('sun') ?></span>
            <span class="theme-icon-moon"><?= icon('moon') ?></span>
        </button>
    </div>
</header>
<main class="plain-main<?= $publicNav ? ' public-main' : '' ?>">
    <div class="flash-stack plain-flashes" aria-live="polite"><?= partial('partials/flashes') ?></div>
    <?= $content ?>
</main>
<footer class="public-foot">
    <span><?= e($siteName) ?> · 统一身份与权限中心</span>
    <span>OAuth 2.0 · OpenID Connect · RBAC · Origir IAM <?= e(IAM_VERSION) ?></span>
</footer>
<div id="toast-stack" class="toast-stack" aria-live="polite"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.IAM = { csrf: <?= json_encode(\Iam\Csrf::token()) ?> };</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
</body>
</html>
