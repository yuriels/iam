<?php
$phpQuick = <<<'CODE'
// 1) 安装：把 sdk/php/IamClient.php 复制到子站，无需 Composer
require __DIR__ . '/sdk/php/IamClient.php';

$iam = new \OrigirIam\IamClient([
    'issuer'        => 'https://iam.example.com',
    'client_id'     => getenv('IAM_CLIENT_ID'),
    'client_secret' => getenv('IAM_CLIENT_SECRET'), // 公共客户端时留空
    'redirect_uri'  => 'https://sub.example.com/auth/callback',
    'scopes'        => ['openid', 'profile', 'email', 'roles', 'permissions', 'offline_access'],
]);

// 2) 登录入口：生成 state / nonce / PKCE 并跳转到身份中心
$req = $iam->createAuthorizationRequest();
$_SESSION['iam_state'] = $req['state'];
$_SESSION['iam_verifier'] = $req['code_verifier'];
header('Location: ' . $req['url']);
exit;

// 3) 回调页 /auth/callback：校验 state，换取令牌并读取用户
if (!hash_equals($_SESSION['iam_state'] ?? '', $_GET['state'] ?? '')) {
    exit('state 校验失败');
}
$tokens = $iam->exchangeCode($_GET['code'], $_SESSION['iam_verifier']);
$user = $iam->userInfo($tokens['access_token']);

// 统一身份：$user['sub'] 是稳定唯一标识，用它关联本地账号
// 权限：$user['roles'] / $user['permissions'] 来自身份中心 RBAC
// 需要长期登录态：保存 refresh_token，过期前调用 $iam->refresh($refreshToken)
CODE;
$jsQuick = <<<'CODE'
<script src="/sdk/js/iam-client.js"></script>
<script>
  const iam = new IamClient({
    issuer: 'https://iam.example.com',
    clientId: 'app_xxxxxxxxxxxx',      // 公共客户端（PKCE），不要放 client_secret
    redirectUri: location.origin + '/auth/callback',
    scopes: ['openid', 'profile', 'email', 'offline_access'],
  });

  // 发起登录
  async function login() {
    const req = await iam.createAuthorizationRequest();
    sessionStorage.setItem('iam_req', JSON.stringify(req));
    location.href = req.url;
  }

  // 回调页
  async function handleCallback() {
    const saved = JSON.parse(sessionStorage.getItem('iam_req') || '{}');
    if (!saved.state || saved.state !== new URLSearchParams(location.search).get('state')) return;
    const tokens = await iam.exchangeCode(
      new URLSearchParams(location.search).get('code'),
      saved.code_verifier
    );
    const user = await iam.userInfo(tokens.access_token);
    console.log('已登录', user);
  }
</script>
CODE;
$nodeQuick = <<<'CODE'
// examples/node-express/server.mjs 已随项目提供，零依赖即可运行
import express from 'express';
import crypto from 'node:crypto';

const ISSUER = 'https://iam.example.com';
const CLIENT_ID = process.env.IAM_CLIENT_ID;
const CLIENT_SECRET = process.env.IAM_CLIENT_SECRET;
const REDIRECT_URI = 'http://localhost:3000/auth/callback';

app.get('/auth/login', (req, res) => {
  const verifier = crypto.randomBytes(48).toString('base64url');
  const challenge = crypto.createHash('sha256').update(verifier).digest('base64url');
  req.session.iam = { verifier, state: crypto.randomBytes(16).toString('hex') };
  const url = new URL(ISSUER + '/oauth/authorize');
  url.search = new URLSearchParams({
    client_id: CLIENT_ID, redirect_uri: REDIRECT_URI, response_type: 'code',
    scope: 'openid profile email roles offline_access',
    state: req.session.iam.state, nonce: crypto.randomBytes(16).toString('hex'),
    code_challenge: challenge, code_challenge_method: 'S256',
  }).toString();
  res.redirect(url.toString());
});

app.get('/auth/callback', async (req, res) => {
  const body = new URLSearchParams({
    grant_type: 'authorization_code', code: req.query.code,
    redirect_uri: REDIRECT_URI, code_verifier: req.session.iam.verifier,
    client_id: CLIENT_ID, client_secret: CLIENT_SECRET,
  });
  const tokenRes = await fetch(ISSUER + '/oauth/token', {
    method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body,
  });
  const tokens = await tokenRes.json();
  const userRes = await fetch(ISSUER + '/oauth/userinfo', {
    headers: { Authorization: 'Bearer ' + tokens.access_token },
  });
  res.json(await userRes.json());
});
CODE;
?>
<div class="docs-page">
    <section class="docs-hero">
        <div>
            <p class="entry-kicker docs-kicker"><i></i> DEVELOPER DOCS</p>
            <h1>子站接入流程<br>与<span>配置示例</span></h1>
            <p>Origir IAM 提供标准 OAuth 2.0 授权码流程与 OpenID Connect 配置。子站可通过以下端点与 SDK 完成登录、读取用户资料、获取角色与权限。</p>
            <div class="docs-hero-actions">
                <a class="btn btn-primary btn-lg" href="<?= e($demoUrl) ?>"><?= icon('fingerprint') ?>打开示例应用</a>
                <?php if ($isLoggedIn && $homeUrl): ?>
                    <a class="btn btn-ghost btn-lg" href="<?= e($homeUrl) ?>"><?= icon('dashboard') ?>进入控制台</a>
                <?php else: ?>
                    <a class="btn btn-ghost btn-lg" href="<?= e($loginUrl) ?>"><?= icon('key') ?>登录控制台</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="docs-issuer-card">
            <span class="docs-issuer-label"><?= icon('globe') ?> 当前身份中心 Issuer</span>
            <code><?= e($issuer) ?></code>
            <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e($issuer) ?>" data-copy-label="已复制 Issuer"><?= icon('copy') ?>复制 Issuer</button>
            <div class="docs-issuer-links">
                <a href="<?= e($discovery['authorization_endpoint']) ?>" target="_blank" rel="noopener">Authorization</a>
                <a href="<?= e($discovery['token_endpoint']) ?>" target="_blank" rel="noopener">Token</a>
                <a href="<?= e($discovery['userinfo_endpoint']) ?>" target="_blank" rel="noopener">UserInfo</a>
                <a href="<?= e($discovery['jwks_uri']) ?>" target="_blank" rel="noopener">JWKS</a>
            </div>
        </div>
    </section>

    <section class="docs-steps">
        <article class="docs-step">
            <span class="docs-step-num">01</span>
            <h2>登记应用</h2>
            <p>管理员在控制台「应用接入 → 接入新应用」填写名称、回调地址、授权范围与访问控制，获得 <code>client_id</code>（机密客户端还会显示一次 <code>client_secret</code>）。</p>
            <ul class="docs-list">
                <li>服务端渲染的子站用<strong>机密客户端</strong>，密钥保存在服务端环境变量。</li>
                <li>纯浏览器 SPA / 移动端用<strong>公共客户端 + PKCE</strong>，不保存密钥。</li>
                <li>回调地址必须与请求中的 <code>redirect_uri</code> 完全一致。</li>
            </ul>
        </article>
        <article class="docs-step">
            <span class="docs-step-num">02</span>
            <h2>发起统一登录</h2>
            <p>把用户引导到 <code>/oauth/authorize</code>，带上 <code>client_id</code>、<code>redirect_uri</code>、<code>scope</code>、<code>state</code> 与 PKCE 的 <code>code_challenge</code>。</p>
            <ul class="docs-list">
                <li>用户未登录时会先进入身份中心登录页，登录后自动继续授权。</li>
                <li>第三方应用首次授权会展示确认页，用户同意后携带授权码跳回。</li>
                <li>已在身份中心登录的用户无需再次输入密码。</li>
            </ul>
        </article>
        <article class="docs-step">
            <span class="docs-step-num">03</span>
            <h2>换取令牌并识别用户</h2>
            <p>子站回调后用授权码调用 <code>/oauth/token</code> 得到 <code>access_token</code>、<code>id_token</code> 与可选 <code>refresh_token</code>，再调用 <code>/oauth/userinfo</code> 获取用户资料、角色与权限。</p>
            <ul class="docs-list">
                <li>使用 <code>sub</code>（IAM 用户 ID 的字符串形式）作为本地账号的稳定唯一标识。</li>
                <li><code>id_token</code> 使用 RS256 签名，可通过 JWKS 公钥在本地离线验证。</li>
                <li>访问令牌不透明、短期有效；刷新令牌每次刷新都会轮换，旧令牌重放会触发整族吊销。</li>
            </ul>
        </article>
    </section>

    <section class="docs-block">
        <div class="docs-block-head">
            <div>
                <p class="entry-kicker docs-kicker"><i></i> PROTOCOL</p>
                <h2>端点一览</h2>
                <p>所有端点均可在 OIDC Discovery 文档中找到，子站 SDK 会自动读取。</p>
            </div>
            <a class="btn btn-ghost btn-sm" href="<?= e($discovery['authorization_endpoint']) ?>" data-copy-text="<?= e($issuer) ?>" data-copy-label="已复制 Issuer"><?= icon('copy') ?>复制 Issuer</a>
        </div>
        <div class="docs-table-wrap">
            <table class="docs-table">
                <thead><tr><th>用途</th><th>方法</th><th>地址</th></tr></thead>
                <tbody>
                    <tr><td><strong>Discovery</strong><span>OIDC 配置文档</span></td><td><span class="method-badge method-get">GET</span></td><td><code><?= e(route_url('/.well-known/openid-configuration')) ?></code></td></tr>
                    <tr><td><strong>Authorization</strong><span>浏览器跳转发起登录</span></td><td><span class="method-badge method-get">GET</span></td><td><code><?= e($discovery['authorization_endpoint']) ?></code></td></tr>
                    <tr><td><strong>Token</strong><span>授权码 / 刷新令牌 / 客户端凭据</span></td><td><span class="method-badge method-post">POST</span></td><td><code><?= e($discovery['token_endpoint']) ?></code></td></tr>
                    <tr><td><strong>UserInfo</strong><span>读取当前用户声明</span></td><td><span class="method-badge method-get">GET</span> <span class="method-badge method-post">POST</span></td><td><code><?= e($discovery['userinfo_endpoint']) ?></code></td></tr>
                    <tr><td><strong>JWKS</strong><span>ID Token 验签公钥</span></td><td><span class="method-badge method-get">GET</span></td><td><code><?= e($discovery['jwks_uri']) ?></code></td></tr>
                    <tr><td><strong>Introspection</strong><span>令牌内省（应用身份认证）</span></td><td><span class="method-badge method-post">POST</span></td><td><code><?= e($discovery['introspection_endpoint']) ?></code></td></tr>
                    <tr><td><strong>Revocation</strong><span>吊销访问令牌 / 刷新令牌</span></td><td><span class="method-badge method-post">POST</span></td><td><code><?= e($discovery['revocation_endpoint']) ?></code></td></tr>
                    <tr><td><strong>End Session</strong><span>退出身份中心并回到子站</span></td><td><span class="method-badge method-get">GET</span></td><td><code><?= e($discovery['end_session_endpoint']) ?></code></td></tr>
                </tbody>
            </table>
        </div>
        <div class="callout"><?= icon('info') ?><span>Token、Introspection、Revocation 接受 <code>client_secret_basic</code> 或 <code>client_secret_post</code> 两种客户端认证方式；公共客户端只需携带 <code>client_id</code> 并完成 PKCE S256 校验。</span></div>
    </section>

    <section class="docs-block">
        <div class="docs-block-head">
            <div>
                <p class="entry-kicker docs-kicker"><i></i> SCOPES</p>
                <h2>授权范围（Scopes）</h2>
                <p>按最小需要申请 scope；应用可使用的范围由管理员在应用配置中限定。</p>
            </div>
        </div>
        <div class="docs-scope-grid">
            <?php foreach ($scopes as $scope => [$label, $desc]): ?>
                <article class="docs-scope-card">
                    <div><strong><?= e($label) ?></strong><code><?= e($scope) ?></code></div>
                    <p><?= e($desc) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="callout"><?= icon('shield') ?><span>RBAC 权限接入：申请 <code>roles</code> 与 <code>permissions</code> 后，UserInfo 与 ID Token 会返回 <code>roles: ["member", ...]</code> 与 <code>permissions: ["users.view", ...]</code>。子站可以据此决定菜单、接口与页面权限；也可以在身份中心把整个应用限制为仅指定角色或用户可访问。</span></div>
    </section>

    <section class="docs-block">
        <div class="docs-block-head">
            <div>
                <p class="entry-kicker docs-kicker"><i></i> PHP SDK</p>
                <h2>服务端接入：PHP（零依赖）</h2>
                <p>复制 <code>sdk/php/IamClient.php</code> 到子站即可使用，基于 cURL 或 allow_url_fopen。</p>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e($phpQuick) ?>" data-copy-label="已复制 PHP 示例"><?= icon('copy') ?>复制代码</button>
        </div>
        <div class="code-block">
            <div class="code-block-head"><span>auth.php</span><span class="code-lang">PHP 8.2+</span></div>
            <pre><code><?= e($phpQuick) ?></code></pre>
        </div>
        <div class="docs-sdk-methods">
            <div><code>createAuthorizationRequest()</code><span>生成 state、nonce、PKCE 与登录地址</span></div>
            <div><code>exchangeCode($code, $verifier)</code><span>授权码换取令牌</span></div>
            <div><code>refresh($refreshToken)</code><span>轮换刷新令牌</span></div>
            <div><code>userInfo($accessToken)</code><span>获取用户资料、角色与权限</span></div>
            <div><code>introspect($token)</code><span>令牌内省</span></div>
            <div><code>revoke($token)</code><span>吊销令牌</span></div>
            <div><code>logoutUrl($postLogoutRedirectUri)</code><span>生成单点退出地址</span></div>
        </div>
    </section>

    <section class="docs-block">
        <div class="docs-block-head">
            <div>
                <p class="entry-kicker docs-kicker"><i></i> JAVASCRIPT SDK</p>
                <h2>浏览器接入：公共客户端 + PKCE</h2>
                <p>复制 <code>sdk/js/iam-client.js</code> 到静态资源目录；不需要任何构建工具，也不需要在浏览器保存密钥。</p>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e($jsQuick) ?>" data-copy-label="已复制 JS 示例"><?= icon('copy') ?>复制代码</button>
        </div>
        <div class="code-block">
            <div class="code-block-head"><span>auth.html</span><span class="code-lang">Browser / ES2020</span></div>
            <pre><code><?= e($jsQuick) ?></code></pre>
        </div>
    </section>

    <section class="docs-block">
        <div class="docs-block-head">
            <div>
                <p class="entry-kicker docs-kicker"><i></i> NODE.JS</p>
                <h2>Node / Express 示例</h2>
                <p>项目附带可直接运行的 <code>examples/node-express/server.mjs</code>，完整演示登录、回调、用户信息与退出。</p>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e($nodeQuick) ?>" data-copy-label="已复制 Node 示例"><?= icon('copy') ?>复制代码</button>
        </div>
        <div class="code-block">
            <div class="code-block-head"><span>server.mjs（节选）</span><span class="code-lang">Node 18+</span></div>
            <pre><code><?= e($nodeQuick) ?></code></pre>
        </div>
    </section>

    <section class="docs-block docs-checklist">
        <div class="docs-block-head">
            <div>
                <p class="entry-kicker docs-kicker"><i></i> CHECKLIST</p>
                <h2>接入检查清单</h2>
            </div>
        </div>
        <div class="docs-check-grid">
            <div><?= icon('check') ?><span><strong>校验 state 与 nonce</strong>：SDK 已生成随机值，子站需与 session 中保存的值比对。</span></div>
            <div><?= icon('check') ?><span><strong>回调地址精确匹配</strong>：redirect_uri 需与登记值一致，不要动态拼接。</span></div>
            <div><?= icon('check') ?><span><strong>服务端保存密钥</strong>：机密客户端的 client_secret 仅放在服务端环境变量，不要写入前端代码或仓库。</span></div>
            <div><?= icon('check') ?><span><strong>以 sub 关联账号</strong>：不要用邮箱或用户名做唯一键，它们可能在身份中心被修改。</span></div>
            <div><?= icon('check') ?><span><strong>令牌保存与更新</strong>：访问令牌短期有效，刷新令牌按需轮换，可在控制台吊销。</span></div>
            <div><?= icon('check') ?><span><strong>使用 HTTPS</strong>：身份中心与子站启用 HTTPS，并配置正确的站点地址。</span></div>
        </div>
    </section>

    <section class="docs-block docs-cta">
        <div>
            <h2>开始接入子站</h2>
            <p>登录控制台，在「应用接入」中登记子站，并参考 PHP 或 JS SDK 示例完成配置。</p>
        </div>
        <div class="forbidden-actions">
            <a class="btn btn-primary btn-lg" href="<?= e($demoUrl) ?>"><?= icon('fingerprint') ?>打开示例应用</a>
            <?php if ($isLoggedIn && $homeUrl): ?>
                <a class="btn btn-ghost btn-lg" href="<?= e($homeUrl) ?>"><?= icon('dashboard') ?>进入控制台</a>
            <?php else: ?>
                <a class="btn btn-ghost btn-lg" href="<?= e($loginUrl) ?>"><?= icon('key') ?>登录控制台</a>
            <?php endif; ?>
        </div>
    </section>
</div>
