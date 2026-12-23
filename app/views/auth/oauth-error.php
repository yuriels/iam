<section class="plain-card error-card oauth-error-card">
    <p class="error-code"><?= e((string) ($errorCode ?? 400)) ?></p>
    <h1><?= e($errorTitle ?? '授权请求无法继续') ?></h1>
    <p><?= e($errorMessage ?? '') ?></p>
    <?php if (!empty($client)): ?>
        <div class="oauth-error-client">
            <span><?= icon('code') ?></span>
            <div>
                <strong><?= e($client['name']) ?></strong>
                <small><?= e($client['client_id']) ?></small>
            </div>
        </div>
    <?php endif; ?>
    <div class="forbidden-actions">
        <?php if (\Iam\Auth::check()): ?>
            <a class="btn btn-primary" href="<?= e(\Iam\Auth::homeUrl()) ?>"><?= icon('arrow-left') ?>返回我的首页</a>
            <a class="btn btn-ghost" href="<?= e(route_url('/account')) ?>"><?= icon('user') ?>账户中心</a>
        <?php else: ?>
            <a class="btn btn-primary" href="<?= e(route_url('/login')) ?>"><?= icon('key') ?>前往登录</a>
            <a class="btn btn-ghost" href="<?= e(route_url('/docs')) ?>"><?= icon('book') ?>接入文档</a>
        <?php endif; ?>
    </div>
</section>
