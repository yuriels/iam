<?php
$pageScript = $pageScript ?? null;
$jsConfig = array_merge([
    'csrf' => \Iam\Csrf::token(),
], $jsConfig ?? []);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? '登录 · Origir IAM', 'metaDescription' => $metaDescription ?? '登录 Origir IAM 统一身份中心']) ?>
</head>
<body class="entry-body">
<?= partial('partials/icons') ?>
<?= $content ?>
<div id="toast-stack" class="toast-stack" aria-live="polite" aria-atomic="false"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.IAM = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
<?php if ($pageScript): ?>
    <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
<?php endif; ?>
</body>
</html>
