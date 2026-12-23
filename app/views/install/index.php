<?php
$err = static function (string $key) use ($errors): string {
    return isset($errors[$key])
        ? '<span class="field-error">' . icon('alert') . e($errors[$key]) . '</span>'
        : '';
};
$groupedChecks = [];
foreach ($checks as $check) {
    $groupedChecks[$check['group']][] = $check;
}
$steps = [1 => '环境检查', 2 => '站点信息', 3 => '管理员'];
$site = is_array($site) ? $site : [];
?>
<div class="install-shell">
    <nav class="stepper" aria-label="安装步骤">
        <?php foreach ($steps as $number => $label): ?>
            <?php $state = $number < $step ? 'is-done' : ($number === $step ? 'is-active' : ''); ?>
            <div class="step <?= $state ?>"<?= $number === $step ? ' aria-current="step"' : '' ?>>
                <span class="step-num"><?= $number < $step ? icon('check') : $number ?></span>
                <span class="step-label"><?= e($label) ?></span>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="flash-stack"><?= partial('partials/flashes') ?></div>

    <?php if ($step === 1): ?>
        <section class="install-card">
            <header class="install-heading">
                <span class="chip"><?= icon('aperture') ?> 第 1 步，共 3 步</span>
                <h1>先确认服务器准备好了。</h1>
                <p>Origir IAM 只需要 PHP 8.2+、SQLite 与 OpenSSL，不用装 Composer，也不用 Node。下面标红的项目必须解决后才能继续。</p>
            </header>

            <?php if ($errors): ?>
                <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>请先处理下面的问题。</strong><?php if (!empty($errors['_form'])): ?><p><?= e($errors['_form']) ?></p><?php endif; ?></div></div>
            <?php endif; ?>

            <div class="check-groups">
                <?php foreach ($groupedChecks as $group => $items): ?>
                    <div class="check-group">
                        <h2 class="check-group-title"><?= e($group) ?></h2>
                        <ul class="check-list">
                            <?php foreach ($items as $check): ?>
                                <?php
                                $stateClass = $check['ok'] ? 'is-ok' : ($check['required'] ? 'is-fail' : 'is-warn');
                                $stateIcon = $check['ok'] ? 'check' : ($check['required'] ? 'x' : 'alert');
                                ?>
                                <li class="check-row <?= $stateClass ?>">
                                    <span class="check-icon"><?= icon($stateIcon) ?></span>
                                    <div class="check-copy">
                                        <span class="check-label"><?= e($check['label']) ?><?php if (!$check['required']): ?><em>建议</em><?php endif; ?></span>
                                        <span class="check-detail"><?= e($check['detail']) ?></span>
                                        <?php if (!$check['ok']): ?><span class="check-hint"><?= e($check['hint']) ?></span><?php endif; ?>
                                    </div>
                                    <span class="check-state"><?= $check['ok'] ? '通过' : ($check['required'] ? '未通过' : '注意') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </div>

            <footer class="install-actions">
                <a class="btn btn-ghost" href="<?= e(install_url('/install')) ?>"><?= icon('refresh') ?>重新检测</a>
                <div class="install-actions-right">
                    <?php if ($failures): ?>
                        <span class="action-note">还有 <?= count($failures) ?> 项必须解决</span>
                        <button type="button" class="btn btn-primary btn-lg" disabled>下一步</button>
                    <?php else: ?>
                        <a class="btn btn-primary btn-lg" href="<?= e(install_url('/install', ['step' => 2])) ?>">下一步：站点信息 <?= icon('arrow-right') ?></a>
                    <?php endif; ?>
                </div>
            </footer>
        </section>

    <?php elseif ($step === 2): ?>
        <form method="post" action="<?= e(install_url('/install/site')) ?>" class="install-card install-grid" novalidate data-install-site-form>
            <?= \Iam\Csrf::field() ?>
            <input type="hidden" name="pretty_urls" value="<?= e($old['pretty_urls'] ?? '0') ?>" data-pretty-input>

            <div class="install-form-col">
                <header class="install-heading">
                    <span class="chip"><?= icon('globe') ?> 第 2 步，共 3 步</span>
                    <h1>你的身份中心叫什么，放在哪里？</h1>
                    <p>站点地址会写入 OIDC Discovery、回调地址与各类接口链接，之后也可以在系统设置里修改。</p>
                </header>

                <?php if ($errors): ?>
                    <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>还有内容需要修正。</strong><?php if (!empty($errors['_form'])): ?><p><?= e($errors['_form']) ?></p><?php endif; ?></div></div>
                <?php endif; ?>

                <div class="form-stack">
                    <label class="field">
                        <span class="field-label">站点名称 <em>显示在浏览器标题和登录页</em></span>
                        <span class="input-wrap">
                            <input type="text" name="site_name" value="<?= e($old['site_name'] ?? '') ?>" maxlength="40" required placeholder="Origir IAM" autocomplete="off">
                        </span>
                        <?= $err('site_name') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">一句话描述 <em>选填，显示在公开展示页</em></span>
                        <span class="input-wrap">
                            <input type="text" name="site_description" value="<?= e($old['site_description'] ?? '') ?>" maxlength="120" placeholder="用户信息与统一身份认证服务。" autocomplete="off">
                        </span>
                        <?= $err('site_description') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">站点地址 <em>末尾不要加斜杠</em></span>
                        <span class="input-wrap">
                            <input type="url" name="site_url" value="<?= e($old['site_url'] ?? '') ?>" required placeholder="https://iam.example.com" autocomplete="url" spellcheck="false">
                        </span>
                        <span class="field-help">如果身份中心装在子目录，请把子目录也写进去，例如 https://example.com/iam。</span>
                        <?= $err('site_url') ?>
                    </label>

                    <div class="rewrite-card" data-rewrite-card>
                        <span class="rewrite-indicator" aria-hidden="true"></span>
                        <div>
                            <strong data-rewrite-title>正在检测链接重写…</strong>
                            <p data-rewrite-desc>如果服务器支持 URL 重写，会生成 https://iam.example.com/oauth/token 这样的简洁地址；否则自动改用 index.php?r=… 兼容地址。两种方式功能完全一致，OIDC Discovery 会返回实际可用的端点。</p>
                        </div>
                    </div>
                </div>

                <footer class="install-actions">
                    <a class="btn btn-ghost" href="<?= e(install_url('/install')) ?>">上一步</a>
                    <button type="submit" class="btn btn-primary btn-lg">下一步：创建管理员 <?= icon('arrow-right') ?></button>
                </footer>
            </div>

            <aside class="install-side">
                <div class="side-note">
                    <h3>安装时会创建</h3>
                    <ul class="plain-list">
                        <li><code>config/config.php</code><span>站点地址、应用密钥与链接模式</span></li>
                        <li><code>config/keys/</code><span>RS256 签名私钥与公钥，用于签发 ID Token</span></li>
                        <li><code>data/iam.sqlite</code><span>用户、角色、应用、授权与审计数据</span></li>
                        <li><code>demo 示例应用</code><span>公开客户端（PKCE），用来验证统一登录</span></li>
                    </ul>
                </div>
                <div class="side-note side-note-accent">
                    <h3>为什么是零依赖？</h3>
                    <p>数据库使用 SQLite，签名使用 PHP 自带的 OpenSSL，页面与字体全部本地分发。上传项目、跑一遍向导，就能得到一个可被所有子站接入的身份中心，不依赖任何外部服务或 CDN。</p>
                </div>
            </aside>
        </form>

    <?php else: ?>
        <form method="post" action="<?= e(install_url('/install/finish')) ?>" class="install-card install-grid" novalidate>
            <?= \Iam\Csrf::field() ?>

            <div class="install-form-col">
                <header class="install-heading">
                    <span class="chip"><?= icon('lock') ?> 第 3 步，共 3 步</span>
                    <h1>最后，创建超级管理员。</h1>
                    <p>这是进入管理台的第一个账号，将自动获得超级管理员角色。密码不少于 10 位，且需包含大写字母、小写字母、数字或符号中的至少 3 类。</p>
                </header>

                <?php if ($errors): ?>
                    <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>还不能完成安装。</strong><?php if (!empty($errors['_form'])): ?><p><?= e($errors['_form']) ?></p><?php endif; ?></div></div>
                <?php endif; ?>

                <div class="form-stack">
                    <label class="field">
                        <span class="field-label">管理员用户名 <em>3–20 位字母、数字或下划线</em></span>
                        <span class="input-wrap">
                            <input type="text" name="username" value="<?= e($old['username'] ?? 'admin') ?>" maxlength="20" required autocomplete="username" spellcheck="false" placeholder="admin">
                        </span>
                        <?= $err('username') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">管理员邮箱 <em>用于登录与接收账号信息</em></span>
                        <span class="input-wrap">
                            <input type="email" name="admin_email" value="<?= e($old['admin_email'] ?? '') ?>" required autocomplete="email" placeholder="admin@example.com" spellcheck="false">
                        </span>
                        <?= $err('admin_email') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">登录密码 <em>至少 10 位，至少 3 类字符</em></span>
                        <span class="input-wrap">
                            <input type="password" name="password" required minlength="10" maxlength="72" autocomplete="new-password" placeholder="设置一个足够长的密码" data-password-input data-strength-source="10">
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                        </span>
                        <div class="password-meter" data-password-meter hidden>
                            <div class="password-meter-head"><span>密码强度</span><strong data-password-meter-label>—</strong></div>
                            <div class="password-meter-track"><i data-password-meter-bar></i></div>
                            <p class="password-meter-hint" data-password-meter-hint></p>
                        </div>
                        <?= $err('password') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">再输入一次密码</span>
                        <span class="input-wrap">
                            <input type="password" name="password_confirm" required minlength="10" maxlength="72" autocomplete="new-password" placeholder="确认密码" data-password-input>
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                        </span>
                        <?= $err('password_confirm') ?>
                    </label>
                </div>

                <footer class="install-actions">
                    <a class="btn btn-ghost" href="<?= e(install_url('/install', ['step' => 2])) ?>">上一步</a>
                    <button type="submit" class="btn btn-primary btn-lg"><?= icon('check') ?>完成安装并进入控制台</button>
                </footer>
            </div>

            <aside class="install-side">
                <div class="side-note">
                    <h3>安装摘要</h3>
                    <dl class="summary-list">
                        <div><dt>站点名称</dt><dd><?= e($site['site_name'] ?? 'Origir IAM') ?></dd></div>
                        <div><dt>站点地址</dt><dd><?= e($site['site_url'] ?? '') ?></dd></div>
                        <div><dt>链接模式</dt><dd><?= !empty($site['pretty_urls']) ? '简洁链接' : '兼容链接（index.php?r=…）' ?></dd></div>
                        <div><dt>初始角色</dt><dd>超级管理员</dd></div>
                        <div><dt>示例应用</dt><dd>已内置，可随时停用</dd></div>
                    </dl>
                </div>
                <div class="side-note side-note-accent">
                    <h3>安装完成后</h3>
                    <p>你将被自动登录并进入控制台。可以先打开“示例应用”查看一次登录流程，再把你的第一个子站登记到“应用接入”，复制 Client ID 与密钥即可开始接入。</p>
                </div>
            </aside>
        </form>
    <?php endif; ?>
</div>
