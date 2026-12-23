<section class="panel forbidden-card">
    <span class="forbidden-icon"><?= icon('lock') ?></span>
    <p class="forbidden-code">403 · 权限不足</p>
    <h2>你当前的账号没有访问这个页面的权限。</h2>
    <p>需要权限 <code><?= e($permission ?? '') ?></code>。请联系超级管理员为你的角色补充相应权限，或返回你有权访问的页面。</p>
    <div class="forbidden-actions">
        <a class="btn btn-primary" href="<?= e(\Iam\Auth::homeUrl()) ?>"><?= icon('arrow-left') ?>返回我的首页</a>
        <a class="btn btn-ghost" href="<?= e(route_url('/account')) ?>"><?= icon('user') ?>账户中心</a>
    </div>
</section>
