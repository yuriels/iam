<section class="plain-card error-card">
    <p class="error-code">500</p>
    <h1>服务器发生错误。</h1>
    <p>请稍后重试；如果问题持续出现，请检查 <code>data/logs/app.log</code>。</p>
    <?php if (!empty($detail)): ?><pre class="error-detail"><?= e($detail) ?></pre><?php endif; ?>
    <a class="btn btn-primary" href="<?= e(is_installed() ? route_url('/') : install_url('/install')) ?>"><?= icon('refresh') ?>重新加载</a>
</section>
