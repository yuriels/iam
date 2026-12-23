<?php
$cid = (int) $client['id'];
$enabled = !empty($client['enabled']);
$firstRedirect = $client['redirect_uris_list'][0] ?? 'https://sub.example.com/auth/callback';
$issuer = $issuer ?? base_url();
$authorizeExample = \Iam\OAuthService::appendQuery($client['client_id'] ? $authorizeEndpoint : $authorizeEndpoint, [
    'client_id' => $client['client_id'],
    'redirect_uri' => $firstRedirect,
    'response_type' => 'code',
    'scope' => implode(' ', array_values(array_intersect(['openid', 'profile', 'email', 'roles', 'permissions', 'offline_access'], $client['scopes']))),
    'state' => 'random-state',
    'nonce' => 'random-nonce',
    'code_challenge' => 'BASE64URL_SHA256(code_verifier)',
    'code_challenge_method' => 'S256',
]);
$phpSnippet = <<<'CODE'
require __DIR__ . '/sdk/php/IamClient.php';

$iam = new \OrigirIam\IamClient([
    'issuer'       => '{{ISSUER}}',
    'client_id'    => '{{CLIENT_ID}}',
    'client_secret'=> '{{CLIENT_SECRET}}', // 公共客户端不需要
    'redirect_uri' => '{{REDIRECT_URI}}',
    'scopes'       => ['openid', 'profile', 'email', 'roles', 'offline_access'],
]);

// 1. 跳转统一登录（自动生成 state / nonce / PKCE）
$req = $iam->createAuthorizationRequest();
$_SESSION['iam_state'] = $req['state'];
$_SESSION['iam_verifier'] = $req['code_verifier'];
header('Location: ' . $req['url']);

// 2. 回调页：校验 state 后用授权码换取令牌
$tokens = $iam->exchangeCode($_GET['code'], $_SESSION['iam_verifier']);
$user = $iam->userInfo($tokens['access_token']);
// $user['sub']、$user['name']、$user['roles']、$user['permissions'] ...
// 需要长期访问时保存 $tokens['refresh_token']，用 $iam->refresh() 轮换。
CODE;
$phpSnippet = str_replace(
    ['{{ISSUER}}', '{{CLIENT_ID}}', '{{CLIENT_SECRET}}', '{{REDIRECT_URI}}'],
    [$issuer, (string) $client['client_id'], !empty($client['is_public']) ? '' : '你的客户端密钥', $firstRedirect],
    $phpSnippet
);
$jsSnippet = <<<'CODE'
// 浏览器端使用 sdk/js/iam-client.js（公共客户端 + PKCE，无需密钥）
const iam = new IamClient({
  issuer: '{{ISSUER}}',
  clientId: '{{CLIENT_ID}}',
  redirectUri: '{{REDIRECT_URI}}',
  scopes: ['openid', 'profile', 'email', 'offline_access'],
});

// 发起登录
const req = await iam.createAuthorizationRequest();
sessionStorage.setItem('iam_req', JSON.stringify(req));
location.href = req.url;

// 回调页：换取令牌并读取用户信息
const tokens = await iam.exchangeCode(code, saved.code_verifier);
const user = await iam.userInfo(tokens.access_token);
CODE;
$jsSnippet = str_replace(
    ['{{ISSUER}}', '{{CLIENT_ID}}', '{{REDIRECT_URI}}'],
    [$issuer, (string) $client['client_id'], $firstRedirect],
    $jsSnippet
);
$accessLabel = $client['access_mode'] === 'roles' ? '仅指定角色' : ($client['access_mode'] === 'users' ? '仅指定用户' : '全部正常用户');
?>
<div class="detail-page">
    <section class="panel client-hero">
        <div class="client-hero-main">
            <span class="app-mark app-mark-lg<?= !empty($client['is_first_party']) ? ' is-first' : '' ?>"><?= icon('code') ?></span>
            <div class="client-hero-copy">
                <div class="user-hero-title">
                    <h2><?= e($client['name']) ?></h2>
                    <span class="status-badge <?= $enabled ? 'status-active' : 'status-disabled' ?>"><i></i><?= $enabled ? '已启用' : '已停用' ?></span>
                    <?php if (!empty($client['is_public'])): ?><span class="role-badge">公共 · PKCE</span><?php else: ?><span class="role-badge role-admin">机密 · 密钥</span><?php endif; ?>
                    <?php if (!empty($client['is_first_party'])): ?><span class="chip"><?= icon('shield') ?>可信应用</span><?php endif; ?>
                </div>
                <p class="client-hero-desc"><?= e($client['description'] ?: '暂无描述') ?></p>
                <div class="client-id-line">
                    <span>Client ID</span>
                    <code><?= e($client['client_id']) ?></code>
                    <button type="button" class="icon-btn" data-copy-text="<?= e($client['client_id']) ?>" data-copy-label="已复制 Client ID" aria-label="复制 Client ID" title="复制 Client ID"><?= icon('copy') ?></button>
                    <?php if (!empty($client['homepage_url'])): ?>
                        <a class="text-link" href="<?= e($client['homepage_url']) ?>" target="_blank" rel="noopener">应用主页 <?= icon('external') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="user-hero-actions">
            <?php if (!empty($demoUrl)): ?>
                <a class="btn btn-primary btn-sm" href="<?= e($demoUrl) ?>"><?= icon('fingerprint') ?>打开示例应用</a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/app/clients/edit', ['id' => $cid])) ?>"><?= icon('settings') ?>编辑配置</a>
                <form method="post" action="<?= e(route_url('/app/clients/action')) ?>">
                    <?= \Iam\Csrf::field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="client_id_ref" value="<?= $cid ?>">
                    <button type="submit" class="btn btn-ghost btn-sm"<?= $enabled ? ' data-confirm-submit="停用后，该应用将无法发起授权，已签发令牌也会立即失效。确定停用吗？"' : '' ?>><?= icon($enabled ? 'x' : 'check') ?><?= $enabled ? '停用应用' : '启用应用' ?></button>
                </form>
                <?php if (empty($client['is_public'])): ?>
                    <form method="post" action="<?= e(route_url('/app/clients/action')) ?>">
                        <?= \Iam\Csrf::field() ?>
                        <input type="hidden" name="action" value="rotate_secret">
                        <input type="hidden" name="client_id_ref" value="<?= $cid ?>">
                        <button type="submit" class="btn btn-ghost btn-sm" data-confirm-submit="轮换后旧密钥立即失效，所有使用旧密钥的子站需要同步更新。确定轮换客户端密钥吗？"><?= icon('refresh') ?>轮换密钥</button>
                    </form>
                <?php endif; ?>
                <?php if ($client['slug'] !== 'demo'): ?>
                    <form method="post" action="<?= e(route_url('/app/clients/action')) ?>">
                        <?= \Iam\Csrf::field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="client_id_ref" value="<?= $cid ?>">
                        <button type="submit" class="btn btn-ghost btn-sm btn-danger-text" data-confirm-submit="将删除应用「<?= e($client['name']) ?>」及其全部授权、令牌与授权码，操作无法恢复。确定删除吗？"><?= icon('trash') ?>删除应用</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>

    <?php if (is_array($revealed)): ?>
        <section class="token-reveal">
            <div class="token-reveal-head">
                <span class="token-reveal-icon"><?= icon('key') ?></span>
                <div>
                    <strong>客户端密钥<?= ($revealed['kind'] ?? '') === 'rotate' ? '已重新生成' : '已生成' ?>，请立即保存</strong>
                    <p>出于安全考虑，密钥只显示这一次；离开页面后无法再次查看，只能重新生成。请把它放进子站的服务端环境变量，不要提交到代码仓库或暴露给浏览器。</p>
                </div>
            </div>
            <div class="token-copy-row">
                <code><?= e($revealed['secret']) ?></code>
                <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e($revealed['secret']) ?>" data-copy-label="已复制客户端密钥"><?= icon('copy') ?>复制密钥</button>
            </div>
        </section>
    <?php elseif (empty($client['is_public'])): ?>
        <div class="callout callout-inline"><?= icon('shield') ?><span>这是一个机密客户端。客户端密钥只在创建或轮换时显示一次，系统仅保存它的哈希值；如果遗失，请点击“轮换密钥”重新生成。</span></div>
    <?php endif; ?>

    <section class="user-summary-grid user-summary-grid-4" aria-label="应用统计">
        <div class="summary-cell"><span>有效访问令牌</span><strong><?= (int) $stats['active_tokens'] ?></strong></div>
        <div class="summary-cell"><span>有效刷新令牌</span><strong><?= (int) $stats['refresh_tokens'] ?></strong></div>
        <div class="summary-cell"><span>已授权用户</span><strong><?= (int) $stats['consents'] ?></strong></div>
        <div class="summary-cell"><span>最近使用令牌</span><strong class="summary-small"><?= !empty($stats['last_used_at']) ? e(format_datetime(date('Y-m-d H:i:s', (int) $stats['last_used_at']))) : '尚未使用' ?></strong></div>
    </section>

    <div class="settings-layout">
        <div class="settings-main">
            <section class="panel">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('link') ?></span>
                    <div>
                        <h2>接入配置</h2>
                        <p>授权回调、授权范围、访问控制与令牌策略</p>
                    </div>
                </header>
                <dl class="config-list">
                    <div>
                        <dt>回调地址（Redirect URIs）</dt>
                        <dd>
                            <ul class="uri-list">
                                <?php foreach ($client['redirect_uris_list'] as $uri): ?>
                                    <li><code><?= e($uri) ?></code><button type="button" class="icon-btn icon-btn-sm" data-copy-text="<?= e($uri) ?>" data-copy-label="已复制回调地址" aria-label="复制回调地址"><?= icon('copy') ?></button></li>
                                <?php endforeach; ?>
                            </ul>
                        </dd>
                    </div>
                    <div>
                        <dt>授权范围（Scopes）</dt>
                        <dd>
                            <div class="scope-chip-row">
                                <?php foreach ($client['scopes'] as $scope): ?>
                                    <span class="scope-chip"><?= e($scope) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </dd>
                    </div>
                    <div>
                        <dt>访问控制</dt>
                        <dd>
                            <strong><?= e($accessLabel) ?></strong>
                            <?php if ($client['access_note'] !== ''): ?><span class="config-note">「<?= e($client['access_note']) ?>」</span><?php endif; ?>
                            <?php if ($scopeRoles !== []): ?>
                                <div class="role-chip-row role-chip-row-tight"><?php foreach ($scopeRoles as $r): ?><span class="role-badge"><?= e($r['name']) ?></span><?php endforeach; ?></div>
                            <?php endif; ?>
                            <?php if ($scopeUsers !== []): ?>
                                <div class="role-chip-row role-chip-row-tight"><?php foreach ($scopeUsers as $u): ?><span class="role-badge"><?= e(user_display_name($u)) ?> <em>@<?= e($u['username']) ?></em></span><?php endforeach; ?></div>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div>
                        <dt>令牌策略</dt>
                        <dd>访问令牌 <strong><?= (int) $client['token_ttl'] ?> 秒</strong>（<?= e((string) round((int) $client['token_ttl'] / 60)) ?> 分钟） · 刷新令牌 <strong><?= (int) round((int) $client['refresh_ttl'] / 86400) ?> 天</strong> · 仅在申请 <code>offline_access</code> 时颁发刷新令牌</dd>
                    </div>
                    <div>
                        <dt>应用标识 / 创建时间</dt>
                        <dd><code><?= e($client['slug']) ?></code> · <?= e(format_datetime_full($client['created_at'])) ?></dd>
                    </div>
                </dl>
            </section>

            <section class="panel">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('globe') ?></span>
                    <div>
                        <h2>OIDC 端点</h2>
                        <p>子站 SDK 可以直接读取 Discovery 文档，也可以手动填写下面的端点</p>
                    </div>
                    <a class="text-link panel-head-link" href="<?= e(route_url('/.well-known/openid-configuration')) ?>" target="_blank" rel="noopener">Discovery <?= icon('external') ?></a>
                </header>
                <div class="endpoint-list">
                    <?php foreach ([
                        'Issuer' => $issuer,
                        'Discovery' => route_url('/.well-known/openid-configuration'),
                        'Authorization' => $discovery['authorization_endpoint'],
                        'Token' => $discovery['token_endpoint'],
                        'UserInfo' => $discovery['userinfo_endpoint'],
                        'JWKS' => $discovery['jwks_uri'],
                        'Introspection' => $discovery['introspection_endpoint'],
                        'Revocation' => $discovery['revocation_endpoint'],
                        'End Session' => $discovery['end_session_endpoint'],
                    ] as $label => $url): ?>
                        <div class="endpoint-row">
                            <span><?= e($label) ?></span>
                            <code><?= e($url) ?></code>
                            <button type="button" class="icon-btn icon-btn-sm" data-copy-text="<?= e($url) ?>" data-copy-label="已复制 <?= e($label) ?> 地址" aria-label="复制 <?= e($label) ?> 地址"><?= icon('copy') ?></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('terminal') ?></span>
                    <div>
                        <h2>接入示例</h2>
                        <p>把 SDK 目录复制到子站即可使用，零第三方依赖</p>
                    </div>
                    <a class="text-link panel-head-link" href="<?= e(route_url('/docs')) ?>">完整文档 <?= icon('arrow-right') ?></a>
                </header>
                <h3 class="subsection-title"><?= icon('code') ?>PHP（服务端）</h3>
                <div class="code-block">
                    <div class="code-block-head"><span>auth.php</span><button type="button" class="btn btn-quiet btn-sm" data-copy-text="<?= e($phpSnippet) ?>" data-copy-label="已复制 PHP 示例"><?= icon('copy') ?>复制</button></div>
                    <pre><code><?= e($phpSnippet) ?></code></pre>
                </div>
                <h3 class="subsection-title subsection-spaced"><?= icon('globe') ?>浏览器 JavaScript（公共客户端）</h3>
                <div class="code-block">
                    <div class="code-block-head"><span>auth.js</span><button type="button" class="btn btn-quiet btn-sm" data-copy-text="<?= e($jsSnippet) ?>" data-copy-label="已复制 JS 示例"><?= icon('copy') ?>复制</button></div>
                    <pre><code><?= e($jsSnippet) ?></code></pre>
                </div>
                <h3 class="subsection-title subsection-spaced"><?= icon('link') ?>生成授权测试地址</h3>
                <div class="copy-row copy-row-multiline"><code><?= e($authorizeExample) ?></code><button type="button" class="icon-btn" data-copy-text="<?= e($authorizeExample) ?>" data-copy-label="已复制授权地址" aria-label="复制授权地址"><?= icon('copy') ?></button></div>
                <p class="field-help">真实请求需要把 <code>code_challenge</code> 替换为你的 <code>code_verifier</code> 的 SHA-256 Base64URL 值（SDK 会自动完成）。</p>
            </section>
        </div>

        <aside class="settings-side">
            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('users') ?></span>
                    <div><h2>最近授权的用户</h2></div>
                </header>
                <?php if ($grants === []): ?>
                    <p class="muted">还没有用户授权这个应用。可以在示例或子站发起一次登录进行测试。</p>
                <?php else: ?>
                    <ul class="mini-user-list">
                        <?php foreach ($grants as $g): ?>
                            <li>
                                <?= avatar_html($g) ?>
                                <div>
                                    <strong><?= e(user_display_name($g)) ?></strong>
                                    <span>@<?= e($g['username']) ?> · <?= e(relative_time($g['updated_at'])) ?></span>
                                </div>
                                <?php if (\Iam\Auth::can('users.view')): ?>
                                    <a class="icon-btn" href="<?= e(route_url('/app/users/edit', ['id' => (int) $g['user_id']])) ?>" aria-label="查看用户" title="查看用户"><?= icon('chevron-right') ?></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (\Iam\Auth::can('grants.view')): ?>
                    <a class="text-link side-link" href="<?= e(route_url('/app/grants')) ?>#consents">管理全部授权 <?= icon('arrow-right') ?></a>
                <?php endif; ?>
            </section>
            <section class="panel panel-compact side-tip">
                <span class="panel-icon"><?= icon('info') ?></span>
                <h2>子站如何校验登录态？</h2>
                <p>子站服务端拿到 <code>access_token</code> 后调用 <code>/oauth/userinfo</code>（或本地内省 <code>/oauth/introspect</code>）获取用户身份、角色与权限；也可以直接验证 RS256 签名的 <code>id_token</code>（公钥在 JWKS）。</p>
            </section>
        </aside>
    </div>
</div>
