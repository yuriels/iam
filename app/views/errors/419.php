<section class="plain-card error-card">
    <p class="error-code">419</p>
    <h1>页面已过期。</h1>
    <p>请返回上一页刷新后重新提交。</p>
    <a class="btn btn-primary" href="<?= e(is_installed() ? route_url('/') : install_url('/install')) ?>"><?= icon('refresh') ?>重新开始</a>
</section>
