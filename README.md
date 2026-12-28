# Origir IAM · 用户信息及统一注册登录认证权限管理系统

Origir IAM 是一套**零依赖、开箱即用**的统一身份中心（IAM）：原生 PHP 8.2 + SQLite + 服务端渲染，不需要 Composer、Node.js 或任何外部服务。上传到任意支持 PHP 的空间，打开网页安装向导即可在几分钟内上线；之后所有子站（图床、博客、工具站、后台系统……）都可以通过标准 **OAuth 2.0 / OpenID Connect** 接入，实现不同子站之间的统一登录与授权。

界面采用冷调印样纸浅色主题 / 深墨蓝暗房深色主题、钴蓝主色与琥珀标记、Split-screen 登录页、自定义字体（Smiley Sans、Space Grotesk、JetBrains Mono）、完整响应式与深色模式。

---

## 一、功能总览

### 统一身份与账户
- **用户信息管理**：用户名、昵称、邮箱、手机号、个人简介、头像上传（GD 自动裁剪压缩为 256×256）、账号状态（正常 / 停用）。
- **统一注册与登录**：用户名或邮箱登录、记住登录（selector / validator 轮换）、可开关的公开注册、邀请码、密码最小长度策略、首次登录强制改密（未改密前拦截其他页面与协议端点）。
- **账号绑定与第三方登录**：账户中心支持更换绑定邮箱及绑定 / 解绑 GitHub、QQ、微信、通用 OIDC 账号；登录页在启用后展示对应第三方登录入口。第三方账号需先使用本站账号登录并完成绑定，不会自动创建或合并账号；同一第三方身份只能绑定一个用户，同一用户每个平台仅可绑定一个账号。
- **账户中心**：个人资料、账号绑定（邮箱与第三方账号）、头像、修改密码（自动下线其他会话）、登录会话列表与逐个下线、最近登录安全记录、已授权应用与撤销授权。
- **登录安全与风险检测**：IP 黑名单、单 IP 失败限流、IP + 账号限流、账号级跨 IP 失败锁定、恒定耗时密码校验、新设备 / 新 IP / 近期失败 / 同 IP 多账号 / 近期锁定等风险信号、可疑登录提醒与审计、无操作自动退出、密码复杂度策略（常见弱密码、连续字符、包含用户名/邮箱、至少 3 类字符）与前端强度仪表。
- **已接入系统（仅后台展示）**：统一登录页、公共导航与账户中心不再展示已接入系统；管理员在管理台“已接入系统” `/app/systems` 查看全部已接入子站、访问范围、授权用户数、有效令牌与最近使用时间，并支持按状态筛选与关键词搜索，`clients.view` 权限可见。

### 权限体系（RBAC）
- 用户 → 角色 → 权限三级模型，16 项管理台权限，覆盖仪表盘、用户、角色、应用接入、授权与会话、审计日志、安全检测、系统设置。
- 内置三个角色：
  - `super_admin` 超级管理员：拥有全部权限（含未来新增权限），不可删除、不可移除最后一个启用中的超级管理员；
  - `app_manager` 应用管理员：可管理应用接入、查看授权会话、审计日志与安全检测，不可修改用户与系统设置；
  - `member` 普通成员：仅可访问账户中心与已授权子站。
- 可自由新建角色并组合权限；系统角色标识受保护。
- **应用级访问控制**：每个接入应用可设置为“全部正常用户”“仅指定角色可用”或“仅指定用户可用”。

### OAuth 2.0 / OpenID Connect 身份提供方
- **授权码 + PKCE（仅 S256）**，支持公共客户端与机密客户端（`client_secret_post`）。
- **OIDC Discovery**：`/.well-known/openid-configuration`，自动描述全部端点。
- **RS256 ID Token**：安装时自动生成 RSA 密钥对，公钥通过 `/oauth/jwks.json` 发布。
- **UserInfo**：`/oauth/userinfo` 按 scope 返回 `sub`、`name`、`preferred_username`、`email`、`phone_number`、`roles`、`permissions` 等声明。
- **刷新令牌轮换**：每次刷新签发新令牌并作废旧令牌；检测到旧刷新令牌被重复使用时吊销整个令牌家族。
- **客户端凭据模式**：`client_credentials`（仅机密客户端，不含 `openid` / `offline_access`）。
- **令牌内省与吊销**：`/oauth/introspect`、`/oauth/revoke`。
- **RP-Initiated Logout**：`/oauth/logout`，注销 IAM 主会话并跳回登记过的子站地址。
- **授权确认页**：第三方应用首次授权或 `prompt=consent` 时展示应用信息与逐项 scope 说明。
- **CORS 白名单**：根据应用登记的回调地址来源自动放行跨域请求，供浏览器端 SDK 直接换取令牌。
- **令牌安全**：访问令牌与刷新令牌均为高熵随机串，数据库只保存 SHA-256 哈希；支持按应用设置访问令牌有效期与刷新令牌天数。

### 管理台
- **仪表盘**：用户 / 应用 / 令牌 / 在线会话 / 24 小时登录次数、可疑登录次数、7 天登录趋势、应用概览、最近动态、角色分布、最近注册用户。
- **用户管理**：搜索、状态与角色筛选、分页、新建用户、编辑资料与重置密码、分配角色、单个下线 / 强制下线、删除用户。
- **角色权限**：角色卡片、权限分组勾选、系统角色保护。
- **应用接入**：应用列表、新建 / 编辑、公共 / 机密客户端、回调地址（最多 10 个）、scope 授权范围、访问控制、密钥轮换（只显示一次）、启用 / 停用、删除；应用详情页提供接入代码（PHP / JS）、OIDC 端点、当前授权用户。
- **已接入系统 `/app/systems`**：卡片式展示全部已接入子站（含停用应用），显示官方自营 / 启用状态、访问范围（全员、指定角色或指定用户及名单）、授权用户数、有效访问令牌与最近使用时间；支持关键词与状态筛选，并可直达应用详情、配置与打开系统。
- **授权与会话**：已授权应用、有效令牌（访问 / 刷新）、在线会话，可逐项撤销。
- **安全检测 `/app/security`**：24 小时登录尝试 / 失败 / 可疑事件 / 锁定与黑名单概览；登录检测记录（时间、账号、结果、风险信号、IP 与设备）支持状态、风险与关键词筛选；当前锁定账号一键解锁；IP 黑名单手动封禁 / 解封；近 24 小时失败来源 IP 与清除限流；查看与 `security.view` / `security.manage` 权限区分。
- **审计日志**：记录登录、注册、退出、改密、账号绑定 / 解绑、更换绑定邮箱、版本更新、用户 / 角色 / 应用 / 授权 / 设置以及可疑登录、登录拦截、账号锁定、安全处置等操作，支持动作类型与关键词筛选、分页。
- **系统设置**：站点名称、站点地址、描述、主题色、注册开关、邀请码、密码策略、登录失败上限与锁定时长、单 IP 失败上限、无操作自动退出时长、新设备登录提醒、密码复杂度开关、会话时长、记住登录天数、Cookie Domain、令牌有效期、默认角色、客户端自助注册开关，以及 GitHub / QQ / 微信 / 通用 OIDC 账号绑定的开关、Client ID / Secret 与回调地址提示；密钥保存后不回显，留空保持原值。站点地址变化后自动同步内置示例应用的回调地址。
- **版本更新 `/app/updates`**：支持拖拽上传 ZIP 更新包（官方发布包或 GitHub 源码包），自动识别程序根目录与版本、校验核心文件、拒绝降级和路径穿越；仅覆盖程序文件，保留 `config/`、`data/`、`public/uploads/` 与隐藏配置。更新前自动将当前程序备份到 `data/updates/backups/`（可在后台下载），写入失败时自动回滚；支持填写 GitHub 仓库、分支、Token 与代理，检测最新 Release 或分支提交并一键同步更新。
- **外观与主题色**：管理台采用悬浮圆角浅色侧边栏（深色模式自动切换为深蓝玻璃质感）；可在“系统设置 → 外观主题”选择 8 种预设色或任意自定义颜色，实时预览并全局应用到管理台、登录页、账户中心与公开页面，浅色 / 深色模式分别派生对比度安全的色阶。
- **内容区风格切换**：后台右侧主内容区支持“经典原版”与“玻璃质感”两种风格；玻璃模式下主区域、卡片、筛选栏与设置面板都采用半透明磨砂玻璃，与侧边栏保持一致，并可在 `surface_style` 设置中即时预览、随时切回原版。
- **内置示例子站 `/demo`**：完整体验授权码 + PKCE、UserInfo、刷新令牌、单点退出。
- **公开接入文档 `/docs`**：三步接入指南、端点表、scope 说明、SDK 示例、接入检查清单。
- **API `/api/v1/me`**：支持浏览器会话或 `Authorization: Bearer <access_token>` 读取当前用户。

---

## 二、环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | 8.2 及以上（开发与验证环境：PHP 8.2.37） |
| 必需扩展 | `pdo_sqlite`、`openssl`、`mbstring`、`json` |
| 建议扩展 | `gd`（头像裁剪）、`fileinfo`（上传校验）、`curl`（PHP SDK 优先使用） |
| 目录权限 | `config/`、`data/`、`data/logs/`、`public/uploads/avatars/` 可写 |
| Web 服务器 | Apache（自带 `.htaccess`）、Nginx 或 PHP 内置服务器 |
| 数据库 | 内置 SQLite（`data/iam.sqlite`），无需单独安装 |

> 本地开发与生产环境都只需要 PHP 8.2+；以下命令以系统中已安装的 `php` 为例。

---

## 三、安装（网页向导，约 2 分钟）

1. 将项目上传到站点目录，并把 **Web 根目录指向 `public/`**（推荐）。若只能部署在子目录，请把整个 `iam/` 放到子目录，并确保站点地址中的路径与之一致。
2. 确认 `config/`、`data/`、`public/uploads/avatars/` 可写。
3. 浏览器访问站点根地址，自动进入 `/install` 三步向导：
   - **第 1 步 · 环境检查**：检查 PHP 版本、扩展与目录权限。
   - **第 2 步 · 站点与管理员**：填写站点名称、简介、站点地址（通常自动识别）、管理员用户名、邮箱与密码（至少 10 位）；同时选择 URL 风格（自动探测是否支持伪静态；不支持时使用 `index.php?r=...` 兼容链接）。
   - **第 3 步 · 完成**：自动生成 OIDC RSA 密钥对（`config/keys/`）、写入 `config/config.php`、初始化数据库、创建超级管理员与内置 `demo` 示例应用，随后自动登录并进入管理台。
4. 安装完成后会生成 `config/install.lock`，安装向导随即锁定。如需重新安装，请先删除 `config/install.lock`、`config/config.php`、`config/keys/*.pem` 与 `data/iam.sqlite*`。

### 本地快速体验

```powershell
# 在仓库根目录运行
php -S 127.0.0.1:8000 -t public dev/router.php
```

然后访问 `http://127.0.0.1:8000`，按向导完成安装。

---

## 四、子站接入（OAuth 2.0 / OIDC）

### 1. 登记应用
管理员登录 → **应用接入 → 接入新应用**，填写名称、标识、主页、回调地址、授权范围与访问控制。保存后记下 `client_id`；机密客户端还会一次性显示 `client_secret`。

### 2. 选择接入方式
- **PHP 子站**：复制 [`sdk/php/IamClient.php`](sdk/php/IamClient.php)，数行代码完成登录、回调、刷新与验签。参见 [`sdk/README.md`](sdk/README.md)。
- **浏览器 / SPA**：引入 [`sdk/js/iam-client.js`](sdk/js/iam-client.js)，使用公共客户端 + PKCE，无需后端。
- **Node.js / Express**：完整可运行示例见 [`examples/node-express/server.mjs`](examples/node-express/server.mjs)。
- **其他语言 / 框架**：按标准 OAuth 2.0 / OIDC 协议对接，端点均可从 Discovery 读取。

### 3. 端点

| 用途 | 路径 |
| --- | --- |
| OIDC Discovery | `/.well-known/openid-configuration` |
| 授权 | `/oauth/authorize` |
| 令牌 | `/oauth/token` |
| 用户信息 | `/oauth/userinfo` |
| JWKS 公钥 | `/oauth/jwks.json` |
| 内省 | `/oauth/introspect` |
| 吊销 | `/oauth/revoke` |
| 单点退出 | `/oauth/logout` |
| 当前用户 API | `/api/v1/me` |
| 接入文档 | `/docs` |
| 管理台已接入系统 | `/app/systems` |
| 内置示例子站 | `/demo` |

> 未开启伪静态时，以上地址会以 `index.php?r=/oauth/token` 的形式出现；请以管理台应用详情页和 `/docs` 页面显示的实际地址为准，或直接读取 Discovery。

### 4. Scope 说明

| Scope | 返回内容 |
| --- | --- |
| `openid` | `sub`，并签发 ID Token（必需） |
| `profile` | `name`、`preferred_username`、`picture`、`bio`、`updated_at` |
| `email` | `email`、`email_verified` |
| `phone` | `phone_number`、`phone_number_verified` |
| `roles` | `roles` 角色标识数组 |
| `permissions` | `permissions` 权限标识数组 |
| `offline_access` | 签发刷新令牌 `refresh_token` |

### 5. 权限标识

`dashboard.view`、`users.view`、`users.create`、`users.update`、`users.delete`、`users.assign_roles`、`roles.view`、`roles.manage`、`clients.view`、`clients.manage`、`grants.view`、`grants.revoke`、`audit.view`、`security.view`、`security.manage`、`settings.manage`。

子站只需读取 UserInfo 中的 `roles` / `permissions` 即可做自己的授权判断；`super_admin` 视为拥有全部权限。

---

## 五、目录结构

```
iam/
├── app/
│   ├── Application.php          # 路由分发
│   ├── Auth.php                 # 会话、记住登录、权限校验
│   ├── OAuthService.php         # OAuth 2.0 / OIDC 核心服务
│   ├── OidcKeys.php / Jwt.php   # RSA 密钥管理与 RS256 签名
│   ├── Rbac.php                 # 角色权限
│   ├── Schema.php               # 数据库结构与种子数据
│   ├── Installer.php            # 网页安装器后端
│   ├── UpdateService.php        # 后台版本更新：压缩包校验、备份、回滚与 GitHub 同步
│   ├── Controllers/             # 各页面与 API 控制器
│   └── views/                   # 服务端视图（auth / admin / account / docs / demo / install / errors）
├── config/                      # 安装后生成 config.php、install.lock、keys/*.pem（均不入库）
├── data/                        # SQLite 数据库与日志（不入库）
├── public/
│   ├── index.php                # 唯一入口
│   ├── .htaccess                # Apache 重写规则
│   ├── assets/                  # app.css（基线）、iam.css（扩展）、app.js、install.js、字体、favicon
│   └── uploads/avatars/         # 用户头像
├── sdk/
│   ├── php/IamClient.php        # PHP SDK（零依赖）
│   ├── js/iam-client.js         # 浏览器 JS SDK（零依赖）
│   └── README.md                # SDK 与接入说明
├── examples/node-express/       # Node.js / Express 示例子站
├── dev/
│   ├── router.php               # PHP 内置服务器路由脚本
│   └── package.php              # 生成干净发布包
└── README.md
```

---

## 六、生产部署

### 目录与权限
- Web 根目录指向 `public/`；`app/`、`config/`、`data/`、`sdk/`、`examples/` 不应被直接访问。
- 确保 `config/`、`data/`、`data/logs/`、`public/uploads/avatars/` 对 PHP 进程可写；其余目录建议只读。
- 生产环境请启用 HTTPS，并在系统设置中把站点地址设为 `https://` 地址。

### Apache
- 已包含 `public/.htaccess`（重写全部非静态请求到 `index.php`，并带安全响应头）。需开启 `mod_rewrite` 且允许 `.htaccess`。
- 若不支持重写，安装向导会自动改用 `index.php?r=...` 形式的兼容链接，无需额外配置。

### Nginx 参考配置
```nginx
server {
    listen 443 ssl http2;
    server_name iam.example.com;
    root /var/www/iam/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    location ~ /\.(?!well-known) { deny all; }
    client_max_body_size 8m;
}
```

### 备份
- 需要备份的只有三处：`config/config.php`、`config/keys/`、`data/iam.sqlite`（以及 `public/uploads/avatars/`）。
- 建议定期备份数据库与私钥；`config/config.php` 中的 `app_key` 与 OIDC 私钥一旦泄露，应立即更换并重新签发密钥。

### 升级
- 覆盖除 `config/`、`data/`、`public/uploads/` 之外的文件；数据库结构通过 `PRAGMA user_version` 自动迁移。

---

## 七、安全设计要点

- 密码使用 `password_hash()`（bcrypt）存储；登录使用 `password_verify()`，账号不存在时仍执行一次恒定耗时的虚拟校验，避免通过响应时间枚举账号。
- 所有状态变更表单带 CSRF Token；会话 Cookie 为 `HttpOnly` + `SameSite=Lax`，HTTPS 下自动加 `Secure`。
- 登录防护按 IP 黑名单 → 单 IP 失败上限 → IP + 账号上限 → 账号级上限逐层拦截；默认失败 5 次锁定账号 15 分钟、单 IP 20 次；支持管理员手动封禁 / 解封 IP、解锁账号与清除限流。
- 每次登录尝试写入 `login_records`（保留最近 90 天），识别新设备、新 IP、近期多次失败、同 IP 多账号尝试、近期曾被锁定等风险信号；高风险或开启新设备提醒时向用户展示安全提醒并记录 `auth.login_suspicious` 审计。
- 密码策略：最小长度、常见弱密码、重复或连续字符、包含用户名 / 邮箱、至少 3 类字符（可在设置中关闭混合字符要求）；覆盖注册、改密、管理员创建 / 重置用户与安装向导。
- 连续失败达到上限时锁定账号并记录 `auth.account_locked`；命中黑名单的 IP 无法登录、注册且被记录为 `auth.login_blocked`。
- 无操作自动退出：普通会话超过设定时长未活跃自动失效（默认 120 分钟，设为 0 关闭）；勾选“记住登录”的设备不受空闲超时影响。
- 强制改密：管理员标记用户必须改密后，该用户在修改密码前只能访问账户中心与退出，API / OAuth 请求返回 `password_change_required`。
- 授权码一次性使用、短有效期；PKCE 强制 S256；`redirect_uri` 精确匹配；`post_logout_redirect_uri` 必须已登记。
- 访问令牌 / 刷新令牌 / 授权码仅保存 SHA-256 哈希；刷新令牌轮换 + 重放检测吊销令牌家族。
- 页面启用 CSP（带 nonce）、`X-Frame-Options`、`X-Content-Type-Options`、`Referrer-Policy` 等安全响应头。
- 上传头像校验真实图片类型、限制大小并重新编码。
- 关键操作写入审计日志；停用用户或吊销会话后，其会话与令牌立即失效。
- 第三方账号授权使用一次性 `state`（绑定会话与登录 / 绑定模式、10 分钟过期）防止 CSRF 与重放；第三方 `access_token` 不落库，仅保存身份标识与公开资料；Client Secret 不回显；更换绑定邮箱必须验证当前登录密码；第三方回调失败不会暴露密钥。
- 版本更新仅允许具备 `settings.manage` 权限的管理员操作；上传包必须通过 ZIP 路径安全校验、核心文件检查与版本比较，禁止降级和路径穿越；更新写入前自动备份且失败回滚；`config/`、`data/`、`public/uploads/` 与隐藏文件永不覆盖；GitHub Token 不回显；备份包不包含私有配置、数据库与上传文件；同一时间只允许一个更新任务执行。
- 已接入系统仅在管理台 `/app/systems` 与“应用接入”中向具备 `clients.view` 权限的管理员展示；统一登录页、注册页、公共导航与账户中心不再暴露任何已接入应用名称、域名或访问范围，旧 `/systems` 地址仅跳转回后台或登录页。
- 私有配置、数据库、密钥、日志已加入 `.gitignore`，发布脚本也会自动排除。

---

## 八、常见问题

**Q：忘记管理员密码怎么办？**
A：可在数据库中手动重置，或删除 `config/install.lock`、`config/config.php`、`config/keys/*.pem`、`data/iam.sqlite*` 后重新安装（会清空数据）。

**Q：子站回调提示 `redirect_uri` 不匹配？**
A：登录 IAM 管理台 → 应用接入 → 编辑，确认回调地址与子站代码中的 `redirect_uri` 完全一致（含协议、端口、结尾斜杠）。

**Q：浏览器端 SDK 报“PKCE 需要安全上下文”？**
A：`crypto.subtle` 仅在 HTTPS 或 `http://localhost` 下可用，请为子站启用 HTTPS。

**Q：站点从 http 改为 https 或更换域名后示例应用无法登录？**
A：进入管理台 → 系统设置，把“站点地址”改为新地址并保存；系统会自动更新内置 `demo` 应用的回调地址。其他自建应用请同步检查回调地址。

**Q：如何启用 GitHub / QQ / 微信 / 通用 OIDC 账号绑定和登录？**
A：进入管理台 → 系统设置 → 账号绑定，填写对应平台的 Client ID / Secret（QQ 为 App ID / App Key，微信为 App ID / App Secret）并开启开关；把面板中显示的回调地址登记到第三方平台（微信只需填写“授权回调域”显示的域名），保存后用户即可在账户中心“账号绑定”中绑定并在登录页看到对应登录入口。

**Q：如何更新 Origir IAM 到新版本？**
A：进入管理台 → 版本更新。可以把官方发布包或 GitHub 源码 ZIP 拖到上传区域后点击“开始上传并更新”；也可以在“GitHub 检测与同步更新”中填写仓库（默认 `yuriels/iam`）、分支，必要时填写 Token 与代理，点击“保存并检测更新”，检测到新版本或新提交后点击“立即同步更新”。更新会自动备份旧版程序到 `data/updates/backups/`，保留 `config/`、`data/`、`public/uploads/` 与隐藏配置，不支持降级。

**Q：GitHub 检测或同步更新失败怎么办？**
A：常见原因是服务器无法访问 GitHub 或 API 触发匿名限额。可在版本更新页填写 GitHub Token（公开仓库也可提高限额），或配置 `http://` / `socks5://` 代理地址；若检测到 Release 与分支不同步，系统优先使用最新 Release，没有 Release 时回退到所填分支的最新提交。

**Q：为什么新建的应用没有密钥？**
A：勾选了“公共客户端（PKCE）”的应用不持有密钥，这是设计使然；需要密钥请取消该选项后保存。

**Q：如何重新生成发布包？**
A：在仓库根目录运行 `php dev/package.php`，输出位于 `dist/iam-<版本>.zip`，包内不包含本地配置、数据库、密钥、头像与日志。

---

## 九、版本

- 当前版本：**1.6.0**
- 技术栈：原生 PHP 8.2 + SQLite，零依赖，网页安装向导
