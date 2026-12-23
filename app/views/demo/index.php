<?php
$client = $client ?? [];
$roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];
$permissions = is_array($user['permissions'] ?? null) ? $user['permissions'] : [];
$hasPicture = !empty($user['picture']);
$initial = $user ? mb_strtoupper(mb_substr((string) ($user['name'] ?? $user['preferred_username'] ?? 'U'), 0, 1, 'UTF-8'), 'UTF-8') : 'N';
?>
<div class="demo-shell">
    <header class="demo-appbar">
        <div class="demo-appbar-brand">
            <span class="demo-app-mark"><?= icon('file-text') ?></span>
            <div>
                <strong>Origir Notes</strong>
                <span>示例子站 · 接入 Origir IAM</span>
            </div>
        </div>
        <div class="demo-appbar-meta">
            <span class="mini-status"><i></i>OAuth 2.0 授权码 + PKCE</span>
            <a class="text-link" href="<?= e($docsUrl) ?>">接入说明 <?= icon('arrow-right') ?></a>
        </div>
    </header>

    <?php if (!$loggedIn): ?>
        <section class="demo-guest">
            <div class="demo-guest-copy">
                <p class="entry-kicker docs-kicker"><i></i> SUB-SITE DEMO</p>
                <h1>Origir Notes<br><span>示例应用</span></h1>
                <p>Origir Notes 是一个接入 Origir IAM 的示例子站。点击下方按钮会跳转到身份中心完成登录，授权后携带授权码返回本应用。</p>
                <div class="demo-guest-actions">
                    <a class="btn btn-primary btn-lg" href="<?= e(route_url('/demo/login')) ?>">
                        <?= icon('fingerprint') ?>
                        <span>使用身份中心账号登录</span>
                        <?= icon('arrow-right') ?>
                    </a>
                    <?php if ($iamLoggedIn): ?>
                        <span class="demo-sso-hint"><i></i>检测到身份中心已登录<?= $iamUser ? '（' . e(user_display_name($iamUser)) . '）' : '' ?>，点击即可一步完成授权</span>
                    <?php else: ?>
                        <span class="demo-sso-hint demo-sso-hint-muted">还没有统一账号？跳转后可先注册，再自动回到这里</span>
                    <?php endif; ?>
                </div>
                <div class="demo-flow">
                    <div><span>1</span><strong>跳转授权</strong><small>GET /oauth/authorize</small></div>
                    <i><?= icon('arrow-right') ?></i>
                    <div><span>2</span><strong>回调换取令牌</strong><small>POST /oauth/token</small></div>
                    <i><?= icon('arrow-right') ?></i>
                    <div><span>3</span><strong>读取用户信息</strong><small>GET /oauth/userinfo</small></div>
                </div>
            </div>
            <aside class="demo-guest-card">
                <div class="demo-pass">
                    <div class="demo-pass-top"><span>ORIGIR IAM</span><span>示例子站</span></div>
                    <div class="demo-pass-chip" aria-hidden="true"></div>
                    <p class="demo-pass-name">OAuth 2.0 授权码流程</p>
                    <div class="demo-pass-foot"><span>OIDC · RS256 · PKCE</span><span>IAM</span></div>
                </div>
                <ul class="demo-feature-list">
                    <li><?= icon('key') ?><span>使用授权码 + PKCE 完成登录</span></li>
                    <li><?= icon('users') ?><span>通过 UserInfo 读取用户资料与权限</span></li>
                    <li><?= icon('refresh') ?><span>支持刷新令牌与退出登录</span></li>
                </ul>
            </aside>
        </section>
    <?php else: ?>
        <section class="demo-signed">
            <div class="demo-signed-banner">
                <div class="demo-signed-hello">
                    <?php if ($hasPicture): ?>
                        <span class="avatar avatar-xl avatar-has-image" aria-hidden="true"><img src="<?= e($user['picture']) ?>" alt=""></span>
                    <?php else: ?>
                        <span class="avatar avatar-xl" aria-hidden="true"><?= e($initial) ?></span>
                    <?php endif; ?>
                    <div>
                        <p class="entry-kicker docs-kicker"><i></i> 已通过身份中心登录</p>
                        <h1>欢迎回来，<?= e($user['name'] ?? $user['preferred_username'] ?? '用户') ?>。</h1>
                        <p>你正在以 <code>@<?= e($user['preferred_username'] ?? '') ?></code> 的身份使用示例子站「Origir Notes」。以下信息由身份中心返回。</p>
                    </div>
                </div>
                <div class="demo-signed-actions">
                    <form method="post" action="<?= e(route_url('/demo/profile')) ?>">
                        <?= \Iam\Csrf::field() ?>
                        <button type="submit" class="btn btn-ghost btn-sm"><?= icon('refresh') ?>重新获取用户信息</button>
                    </form>
                    <?php if ($hasRefresh): ?>
                        <form method="post" action="<?= e(route_url('/demo/refresh')) ?>">
                            <?= \Iam\Csrf::field() ?>
                            <button type="submit" class="btn btn-ghost btn-sm"><?= icon('key') ?>用刷新令牌换新令牌</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" action="<?= e(route_url('/demo/logout')) ?>">
                        <?= \Iam\Csrf::field() ?>
                        <button type="submit" class="btn btn-quiet btn-sm"><?= icon('logout') ?>退出示例应用</button>
                    </form>
                    <a class="btn btn-primary btn-sm" href="<?= e($logoutUrl) ?>"><?= icon('external') ?>退出 IAM 并返回</a>
                </div>
            </div>

            <?php if (!$iamLoggedIn): ?>
                <div class="callout callout-warn"><?= icon('info') ?><span>你已退出身份中心的主会话，但示例子站仍持有尚未过期的令牌。可点击“退出示例应用”清除本应用的登录状态；如需同时退出身份中心，请重新登录后再使用“退出 IAM 并返回”。</span></div>
            <?php endif; ?>

            <div class="demo-grid">
                <div class="demo-main">
                    <section class="panel">
                        <header class="panel-head">
                            <span class="panel-icon"><?= icon('user') ?></span>
                            <div>
                                <h2>身份信息</h2>
                                <p>来自 <code>GET /oauth/userinfo</code>，按授权的 scope 返回</p>
                            </div>
                        </header>
                        <dl class="demo-profile">
                            <div><dt>唯一标识 sub</dt><dd><code><?= e((string) ($user['sub'] ?? '')) ?></code></dd></div>
                            <div><dt>用户名</dt><dd><?= e((string) ($user['preferred_username'] ?? '—')) ?></dd></div>
                            <div><dt>昵称</dt><dd><?= e((string) ($user['name'] ?? '—')) ?></dd></div>
                            <div><dt>邮箱</dt><dd><?= e((string) ($user['email'] ?? '未授权')) ?><?php if (!empty($user['email_verified'])): ?> <span class="self-tag self-tag-trusted">已验证</span><?php endif; ?></dd></div>
                            <div><dt>个人简介</dt><dd><?= e((string) ($user['bio'] ?? '') ?: '—') ?></dd></div>
                            <div><dt>资料更新时间</dt><dd><?= e(isset($user['updated_at']) ? date('Y-m-d H:i', strtotime((string) $user['updated_at']) ?: time()) : '—') ?></dd></div>
                        </dl>
                        <div class="demo-claim-block">
                            <h3 class="subsection-title"><?= icon('shield') ?>角色（roles）</h3>
                            <div class="role-chip-row">
                                <?php if ($roles === []): ?><span class="table-note">未返回角色（未授权 roles scope 或用户没有角色）</span><?php endif; ?>
                                <?php foreach ($roles as $role): ?><span class="role-badge<?= $role === 'super_admin' ? ' role-admin' : '' ?>"><?= e((string) $role) ?></span><?php endforeach; ?>
                            </div>
                        </div>
                        <div class="demo-claim-block">
                            <h3 class="subsection-title"><?= icon('key') ?>权限（permissions）</h3>
                            <div class="perm-chip-wrap">
                                <?php if ($permissions === []): ?><span class="table-note">未返回权限（未授权 permissions scope 或用户没有后台权限）</span><?php endif; ?>
                                <?php foreach ($permissions as $perm): ?><span class="perm-chip"><?= e((string) $perm) ?></span><?php endforeach; ?>
                            </div>
                        </div>
                    </section>

                    <section class="panel">
                        <header class="panel-head">
                            <span class="panel-icon"><?= icon('code') ?></span>
                            <div>
                                <h2>UserInfo 原始响应</h2>
                                <p>子站服务端拿到的完整声明，可直接用于本地账号映射与权限判断</p>
                            </div>
                            <button type="button" class="btn btn-quiet btn-sm panel-head-action" data-copy-text="<?= e($claimsJson) ?>" data-copy-label="已复制 UserInfo JSON"><?= icon('copy') ?>复制 JSON</button>
                        </header>
                        <div class="code-block">
                            <div class="code-block-head"><span>JSON</span><span class="code-lang">/oauth/userinfo</span></div>
                            <pre><code><?= e($claimsJson) ?></code></pre>
                        </div>
                    </section>
                </div>

                <aside class="demo-side">
                    <section class="panel panel-compact demo-token-card">
                        <header class="panel-head">
                            <span class="panel-icon"><?= icon('key') ?></span>
                            <div><h2>令牌与授权</h2></div>
                        </header>
                        <dl class="fact-list">
                            <div><dt>Client ID</dt><dd><code><?= e($client['client_id'] ?? '') ?></code></dd></div>
                            <div><dt>授权范围 scope</dt><dd><code><?= e($scopes ?: '—') ?></code></dd></div>
                            <div><dt>访问令牌</dt><dd><code><?= e($accessTokenMasked) ?></code></dd></div>
                            <div><dt>访问令牌到期</dt><dd><?= e(date('Y-m-d H:i:s', $accessExpiresAt)) ?>（<?= e(relative_time(date('Y-m-d H:i:s', $accessExpiresAt))) ?>到期）</dd></div>
                            <div><dt>ID Token（RS256）</dt><dd><?= $idTokenPresent ? '已签发，可用 JWKS 公钥离线验签' : '未申请 openid scope' ?></dd></div>
                            <div><dt>刷新令牌</dt><dd><?= $hasRefresh ? '已颁发，每次刷新都会轮换' : '未申请 offline_access scope' ?></dd></div>
                        </dl>
                    </section>
                    <section class="panel panel-compact side-tip">
                        <span class="panel-icon"><?= icon('info') ?></span>
                        <h2>这个示例验证了什么？</h2>
                        <p>内置示例应用是<strong>公共客户端 + PKCE</strong>，在授权时跳过确认页。你可以刷新令牌观察轮换、刷新用户信息，或到控制台“授权与会话”中查看并吊销它的令牌。</p>
                        <?php if ($homeUrl): ?><a class="text-link side-link" href="<?= e($homeUrl) ?>">回到身份中心控制台 <?= icon('arrow-right') ?></a><?php endif; ?>
                    </section>
                </aside>
            </div>
        </section>
    <?php endif; ?>
</div>
