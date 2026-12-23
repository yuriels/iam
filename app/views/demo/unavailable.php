<section class="plain-card error-card oauth-error-card">
    <p class="error-code">示例应用不可用</p>
    <h1>示例应用当前无法发起登录。</h1>
    <p><?= e($message) ?></p>
    <div class="forbidden-actions">
        <?php if ($homeUrl): ?>
            <a class="btn btn-primary" href="<?= e($homeUrl) ?>"><?= icon('dashboard') ?>进入控制台</a>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e($docsUrl) ?>"><?= icon('book') ?>查看接入文档</a>
    </div>
</section>
