# Origir IAM SDK 与接入示例

本目录提供三种接入方式，均遵循 **OAuth 2.0 授权码 + PKCE（S256）** 与 **OpenID Connect**：

| 目录 | 语言 / 运行环境 | 适用场景 | 依赖 |
| --- | --- | --- | --- |
| `php/IamClient.php` | PHP 8.0+ | 子站后端（服务端渲染、回调换令牌、UserInfo、内省、吊销、验签） | 无（cURL 或 `allow_url_fopen`） |
| `js/iam-client.js` | 现代浏览器（ES2020+） | 纯前端公共客户端（PKCE，不保存密钥） | 无（`fetch` + Web Crypto） |
| `../examples/node-express/` | Node.js 18.17+ / Express | Node 子站完整示例（会话、回调、刷新、退出） | 仅 `express` |

## 1. 在 IAM 中登记应用

以管理员身份登录 IAM 管理台 → **应用接入 → 接入新应用**：

- **应用类型**：纯前端 / SPA / 移动端请选择“公共客户端（PKCE）”；有后端的 Web 站点建议选择“机密客户端（密钥）”。
- **回调地址**：必须与代码中的 `redirect_uri` 完全一致（协议、域名、端口、路径）。同一应用最多登记 10 个。
- **授权范围**：按需勾选 `openid`、`profile`、`email`、`phone`、`roles`、`permissions`、`offline_access`。仅当需要刷新令牌时勾选 `offline_access`。
- **访问控制**：可选择“全部正常用户”“仅指定角色可用”或“仅指定用户可用”。

保存后即可在应用详情页看到 `client_id`（以及机密客户端的 `client_secret`，只显示一次）和对应语言的接入代码。

## 2. PHP SDK 快速开始

把 `sdk/php/IamClient.php` 复制进子站，不需要 Composer：

```php
<?php
session_start();
require __DIR__ . '/sdk/php/IamClient.php';

$iam = new \OrigirIam\IamClient([
    'issuer'        => 'https://iam.example.com',
    'client_id'     => 'app_xxxxxxxxxxxxxxxxxxxxxxxx',
    'client_secret' => 'ics_xxxxxxxxxxxxxxxxxxxxxxxx', // 公共客户端留空
    'redirect_uri'  => 'https://sub.example.com/auth/callback',
    'scopes'        => ['openid', 'profile', 'email', 'roles', 'permissions', 'offline_access'],
]);
```

### 发起登录（`/auth/login.php`）

```php
$req = $iam->createAuthorizationRequest();
$_SESSION['iam_state'] = $req['state'];
$_SESSION['iam_nonce'] = $req['nonce'];
$_SESSION['iam_verifier'] = $req['code_verifier'];
header('Location: ' . $req['url']);
exit;
```

### 处理回调（`/auth/callback.php`）

```php
if (!$iam->verifyState($_SESSION['iam_state'] ?? '', $_GET['state'] ?? '')) {
    exit('state 校验失败');
}
$tokens = $iam->exchangeCode($_GET['code'] ?? '', $_SESSION['iam_verifier'] ?? null);
$claims = $iam->verifyIdToken($tokens['id_token'] ?? '', $_SESSION['iam_nonce'] ?? null);
$user   = $iam->userInfo($tokens['access_token']);

// 后续请求前：会话里保存 $tokens；过期前用刷新令牌轮换
// $newTokens = $iam->refresh($tokens['refresh_token']);
```

### 其他方法

| 方法 | 说明 |
| --- | --- |
| `createAuthorizationRequest(array $extra = [])` | 生成 `state`、`nonce`、PKCE 与授权地址；可传 `prompt`、`login_hint` 等 |
| `generatePkce()` | 单独生成 `code_verifier` / `code_challenge` |
| `verifyState($expected, $actual)` | 使用 `hash_equals` 校验回调 state |
| `exchangeCode($code, $verifier)` | 授权码换令牌；公共客户端必须传 `code_verifier` |
| `refresh($refreshToken, ?$scope = null)` | 轮换刷新令牌（旧令牌立即失效；重复使用会吊销整个令牌家族） |
| `clientCredentials(?$scope = null)` | 机密客户端获取应用级令牌（不能含 `openid` / `offline_access`） |
| `userInfo($accessToken)` | 调用 `/oauth/userinfo` 获取 `sub`、资料、`roles`、`permissions` |
| `introspect($token, ?$hint = null)` | 令牌内省 |
| `revoke($token, ?$hint = null)` | 吊销访问令牌或刷新令牌 |
| `logoutUrl(?$postLogoutRedirectUri, ?$state, ?$idTokenHint)` | 生成单点退出地址 |
| `discovery(bool $refresh = false)` | 读取并缓存 `.well-known/openid-configuration` |
| `verifyIdToken($idToken, ?$nonce = null)` | 使用 JWKS 校验 RS256 ID Token 的签名、`iss`、`aud`、`exp`、`nonce` |

### 子站如何理解权限

- `roles`：角色标识数组（如 `["member"]`、`["app_manager"]`、`["super_admin"]`）。
- `permissions`：权限标识数组（如 `["dashboard.view", "clients.view"]`），仅当应用被允许 `permissions` scope 且用户授权后返回。
- `super_admin` 拥有全部权限。
- 管理台维护的权限项：`dashboard.view`、`users.view/create/update/delete/assign_roles`、`roles.view/manage`、`clients.view/manage`、`grants.view/revoke`、`audit.view`、`settings.manage`。

## 3. 浏览器 JS SDK 快速开始

```html
<script src="/sdk/js/iam-client.js"></script>
<script>
const iam = new IamClient({
  issuer: 'https://iam.example.com',
  clientId: 'app_xxxxxxxxxxxxxxxxxxxxxxxx', // 必须登记为公共客户端
  redirectUri: location.origin + '/auth/callback.html',
  scopes: ['openid', 'profile', 'email', 'offline_access'],
});

// 登录页
const req = await iam.createAuthorizationRequest();
sessionStorage.setItem('iam_req', JSON.stringify(req));
location.href = req.url;

// 回调页
const req = JSON.parse(sessionStorage.getItem('iam_req') || '{}');
if (!iam.verifyState(req.state, new URLSearchParams(location.search).get('state'))) throw new Error('state 不匹配');
const tokens = await iam.exchangeCode(new URLSearchParams(location.search).get('code'), req.code_verifier);
const claims = await iam.verifyIdToken(tokens.id_token, req.nonce);
const user = await iam.userInfo(tokens.access_token);
</script>
```

注意事项：

- PKCE 依赖 `crypto.subtle`，页面必须运行在 **HTTPS** 或 `localhost` 下。
- 公共客户端不持有 `client_secret`，请勿把密钥写进前端代码；需要 `client_secret` 的操作（内省、客户端凭据）应由后端完成。
- `refresh_token` 只应存放在受控存储中，并注意单页应用 XSS 风险；高安全场景建议使用 BFF（后端换令牌）模式。

## 4. 端点一览（以 `https://iam.example.com` 为例）

| 用途 | 方法与地址 |
| --- | --- |
| Discovery | `GET /.well-known/openid-configuration` |
| 授权 | `GET /oauth/authorize` |
| 令牌 | `POST /oauth/token` |
| 用户信息 | `GET` / `POST /oauth/userinfo` |
| JWKS | `GET /oauth/jwks.json` |
| 内省 | `POST /oauth/introspect` |
| 吊销 | `POST /oauth/revoke` |
| 单点退出 | `GET /oauth/logout` |
| 当前用户（含会话） | `GET /api/v1/me` |

若站点部署在子目录或未开启 URL 重写，端点会带 `index.php?r=...` 形式；请始终通过 Discovery 或 `route_url()` 获取实际地址，不要自行拼接。管理台应用详情页与 `/docs` 会给出当前站点的准确地址。

## 5. Node.js / Express 示例

见 [`examples/node-express/server.mjs`](../examples/node-express/server.mjs)：

```powershell
cd examples/node-express
npm install
$env:IAM_ISSUER = 'http://127.0.0.1:8000'
$env:IAM_CLIENT_ID = 'app_xxxxxxxx'
$env:IAM_CLIENT_SECRET = 'ics_xxxxxxxx'   # 公共客户端留空
$env:IAM_REDIRECT_URI = 'http://localhost:3000/callback'
npm start
```

先把 `http://localhost:3000/callback` 加入 IAM 应用的“回调地址”，再访问 `http://localhost:3000` 即可体验完整登录流程。

## 6. 常见错误

| 错误码 | 常见原因 |
| --- | --- |
| `invalid_client` | `client_id` 不存在、应用已停用，或机密客户端密钥错误 / 缺失 |
| `invalid_redirect_uri` / 授权页错误 | `redirect_uri` 与应用登记的回调地址不完全一致 |
| `invalid_scope` | 申请的 scope 超出应用允许范围，或 `client_credentials` 带了 `openid` / `offline_access` |
| `invalid_grant` | 授权码已使用 / 已过期、PKCE `code_verifier` 不匹配、刷新令牌已轮换或过期、用户被停用或无权访问该应用 |
| `login_required` / `consent_required` | `prompt=none` 时用户尚未登录或尚未授权该应用 |
| `access_denied` | 用户在授权确认页点击了“取消” |

## 7. 安全建议

1. 回调地址务必使用 **HTTPS**（本机开发可用 `http://localhost`）。
2. 始终校验 `state` 与 ID Token 的 `nonce`，不要相信未验签的 JWT 载荷。
3. 刷新令牌会轮换：每次刷新后保存新令牌，旧令牌立即作废；若检测到旧刷新令牌被重复使用，IAM 会吊销整个令牌家族。
4. 子站退出时先清理本地会话，再跳转 `end_session_endpoint` 并携带登记过的 `post_logout_redirect_uri`。
5. 在 IAM 管理台定期查看“授权与会话”和“审计日志”，及时吊销可疑授权或登录会话。
