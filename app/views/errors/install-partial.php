<section class="plain-card error-card">
    <p class="error-code">安装未完成</p>
    <h1>检测到不完整的安装文件。</h1>
    <p>存在 <code>config/config.php</code> 但缺少 <code>config/install.lock</code>。请删除 <code>config/config.php</code>（以及可能残留的 <code>config/keys/</code>），然后重新访问安装向导。</p>
    <a class="btn btn-primary" href="<?= e(install_url('/install')) ?>"><?= icon('refresh') ?>重新检测</a>
</section>
