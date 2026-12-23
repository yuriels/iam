<?php
$pageTitle = $pageTitle ?? 'Origir IAM';
$metaDescription = $metaDescription ?? '用户信息与统一身份认证服务。';
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($metaDescription) ?>">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="<?= e(\Iam\Theme::current()) ?>">
<link rel="icon" href="<?= e(asset_url('favicon.svg')) ?>" type="image/svg+xml">
<script nonce="<?= e(csp_nonce()) ?>">(function(){try{var t=localStorage.getItem('iam-theme');if(t!=='light'&&t!=='dark'){t=window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';}document.documentElement.dataset.theme=t;}catch(e){document.documentElement.dataset.theme='light';}})();</script>
<link rel="stylesheet" href="<?= e(asset_url('app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset_url('iam.css')) ?>">
<style id="iam-theme-vars" nonce="<?= e(csp_nonce()) ?>"><?= \Iam\Theme::css() ?></style>
