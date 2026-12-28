<?php
$val = static function (string $key, string $default = '') use ($values): string {
    return (string) ($values[$key] ?? setting($key, $default));
};
$on = static fn (string $key, bool $default = false): bool => in_array(strtolower($val($key, $default ? '1' : '0')), ['1', 'true', 'on', 'yes'], true);
$defaultRoleId = (int) $val('default_role_id', (string) \Iam\Rbac::defaultRoleId());
$themeColor = \Iam\Theme::normalize($val('theme_color', \Iam\Theme::DEFAULT_COLOR));
$themePresets = \Iam\Theme::PRESETS;
$surfaceStyle = in_array($val('surface_style', 'glass'), ['classic', 'glass'], true) ? $val('surface_style', 'glass') : 'glass';
$socialCatalog = is_array($socialCatalog ?? null) ? $socialCatalog : \Iam\SocialAuthService::catalog();
$socialCallbackDomain = (string) ($socialCallbackDomain ?? \Iam\SocialAuthService::callbackDomain());
$hasSecret = static fn (string $key): bool => trim((string) ($values[$key] ?? setting($key, ''))) !== '';
$secretPlaceholder = static fn (string $key, string $label = '填写密钥'): string => $hasSecret($key) ? '已保存，留空保持不变' : $label;
?>
<form method="post" action="<?= e(route_url('/app/settings')) ?>" class="settings-layout" novalidate>
    <?= \Iam\Csrf::field() ?>

    <div class="settings-main">
        <nav class="settings-tabs settings-tabs-inline" aria-label="设置分区">
            <a href="#site"><?= icon('globe') ?>站点信息</a>
            <a href="#appearance"><?= icon('aperture') ?>外观主题</a>
            <a href="#registration"><?= icon('users') ?>注册策略</a>
            <a href="#social"><?= icon('link') ?>账号绑定</a>
            <a href="#security"><?= icon('shield') ?>会话与安全</a>
            <a href="#oauth"><?= icon('key') ?>令牌与 OAuth</a>
        </nav>

        <section class="panel form-stack" id="site">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('globe') ?></span>
                <div>
                    <h2>站点信息</h2>
                    <p>站点地址会写入 OIDC Discovery、签发者（iss）与内置示例应用的回调地址。</p>
                </div>
            </header>
            <label class="field">
                <span class="field-label">站点名称 <em>1–40 个字符</em></span>
                <span class="input-wrap">
                    <?= icon('fingerprint') ?>
                    <input type="text" name="site_name" value="<?= e($val('site_name')) ?>" required maxlength="40" autocomplete="off">
                </span>
            </label>
            <label class="field">
                <span class="field-label">站点描述 <em>最多 120 字，显示在公开页面</em></span>
                <span class="input-wrap">
                    <input type="text" name="site_description" value="<?= e($val('site_description')) ?>" maxlength="120" autocomplete="off">
                </span>
            </label>
            <label class="field">
                <span class="field-label">站点地址 <em>末尾不要加斜杠</em></span>
                <span class="input-wrap">
                    <?= icon('link') ?>
                    <input type="url" name="site_url" value="<?= e($val('site_url')) ?>" required autocomplete="url" spellcheck="false" placeholder="https://iam.example.com">
                </span>
                <span class="field-help">修改地址后，所有依赖 Issuer 的子站 SDK 需要重新读取 Discovery 或更新配置；已签发的令牌仍会校验当前 Issuer。</span>
            </label>
            <div class="callout"><?= icon('info') ?><span>当前部署方式：<?= $basePath === '' ? '域名根目录' : '子目录 <code>' . e($basePath) . '</code>' ?> · 链接模式：<?= !empty(config('pretty_urls')) ? '简洁链接（伪静态）' : '兼容链接（index.php?r=…）' ?> · <?= $isHttps ? 'HTTPS 已启用' : '当前为 HTTP，请尽快为生产环境启用 HTTPS' ?>。</span></div>
        </section>

        <section class="panel form-stack" id="appearance">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('aperture') ?></span>
                <div>
                    <h2>外观与主题色</h2>
                    <p>自定义主色会应用到管理台侧边栏、按钮、链接、开关，以及登录页、账户中心和公开页面；浅色与深色模式会各自适配对比度。</p>
                </div>
            </header>
            <div class="theme-picker" data-theme-picker>
                <div class="theme-swatches" role="radiogroup" aria-label="主题色预设">
                    <?php foreach ($themePresets as $hex => $presetName): ?>
                        <?php $isActive = $themeColor === $hex; ?>
                        <button type="button" class="theme-swatch<?= $isActive ? ' is-active' : '' ?>" data-theme-preset="<?= e($hex) ?>" role="radio" aria-checked="<?= $isActive ? 'true' : 'false' ?>" title="<?= e($presetName) ?> <?= e(strtoupper($hex)) ?>">
                            <span class="theme-swatch-dot" style="--swatch: <?= e($hex) ?>"></span>
                            <span class="theme-swatch-name"><?= e($presetName) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="theme-custom-row">
                    <label class="theme-color-field">
                        <input type="color" name="theme_color" value="<?= e($themeColor) ?>" data-theme-color-input aria-label="自定义主题色">
                        <span class="theme-color-copy">
                            <strong>自定义主题色</strong>
                            <span>点击色块选择任意颜色，上方预设与右侧色值会同步更新</span>
                        </span>
                    </label>
                    <label class="theme-hex-wrap">
                        <span class="field-label">十六进制</span>
                        <input type="text" class="theme-hex" value="<?= e(strtoupper($themeColor)) ?>" maxlength="7" pattern="#[0-9A-Fa-f]{6}" data-theme-hex spellcheck="false" autocomplete="off" aria-label="十六进制色值">
                    </label>
                </div>
                <div class="theme-preview" aria-hidden="true">
                    <span class="theme-preview-label">实时预览</span>
                    <span class="theme-preview-btn">主要按钮</span>
                    <span class="theme-preview-chip">进行中</span>
                    <span class="theme-preview-dot"></span>
                    <span class="theme-preview-link">文字链接</span>
                </div>
                <div class="theme-picker-foot">
                    <span class="field-help">保存后对所有访客生效；如果当前正在使用深色模式，预览会按深色模式的对比度自动调整。</span>
                    <button type="button" class="btn btn-quiet btn-sm" data-theme-reset="<?= e(\Iam\Theme::DEFAULT_COLOR) ?>"><?= icon('refresh') ?>恢复默认钴蓝</button>
                </div>
            </div>

            <div class="panel-subsection">
                <h3 class="subsection-title"><?= icon('layers') ?>后台内容区风格</h3>
                <p class="field-help">左侧导航已是悬浮面板；这里决定右侧主内容区是保持经典实色卡片，还是同样采用磨砂玻璃质感。切换会立即预览，保存后对所有管理员生效。</p>
                <div class="surface-pick-grid" role="radiogroup" aria-label="后台内容区风格">
                    <label class="surface-pick">
                        <input type="radio" name="surface_style" value="classic"<?= $surfaceStyle === 'classic' ? ' checked' : '' ?> data-surface-input>
                        <span class="surface-pick-ui">
                            <span class="surface-mini surface-mini-classic" aria-hidden="true">
                                <span class="surface-mini-side"></span>
                                <span class="surface-mini-pane"><i></i><b></b></span>
                            </span>
                            <span class="surface-pick-copy">
                                <strong>经典原版</strong>
                                <small>实色卡片与清晰的页面背景层次，对比更强、阅读更直接。</small>
                            </span>
                        </span>
                    </label>
                    <label class="surface-pick">
                        <input type="radio" name="surface_style" value="glass"<?= $surfaceStyle === 'glass' ? ' checked' : '' ?> data-surface-input>
                        <span class="surface-pick-ui">
                            <span class="surface-mini surface-mini-glass" aria-hidden="true">
                                <span class="surface-mini-side"></span>
                                <span class="surface-mini-pane"><i></i><b></b></span>
                            </span>
                            <span class="surface-pick-copy">
                                <strong>玻璃质感 <em>推荐</em></strong>
                                <small>半透明磨砂玻璃与背景光晕自然融合，和侧边栏风格保持一致。</small>
                            </span>
                        </span>
                    </label>
                </div>
            </div>
        </section>

        <section class="panel form-stack" id="registration">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('users') ?></span>
                <div>
                    <h2>注册策略</h2>
                    <p>控制是否允许访客自行注册，以及新用户默认获得的角色。</p>
                </div>
            </header>
            <div class="toggle-list">
                <label class="switch-row">
                    <span class="switch-copy">
                        <strong>开放自助注册</strong>
                        <span>关闭后，登录页与注册页不再允许新用户注册，只能由管理员在后台创建账号。</span>
                    </span>
                    <span class="switch"><input type="checkbox" name="registration_open" value="1"<?= $on('registration_open', true) ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                </label>
                <label class="switch-row">
                    <span class="switch-copy">
                        <strong>注册需要邀请码</strong>
                        <span>开启后，注册时必须填写下方邀请码；适合内测阶段或仅限团队成员加入。</span>
                    </span>
                    <span class="switch"><input type="checkbox" name="invite_required" value="1"<?= $on('invite_required') ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">邀请码 <em>4–64 个字符，不启用时可留空</em></span>
                    <span class="input-wrap">
                        <?= icon('key') ?>
                        <input type="text" name="invite_code" value="<?= e($val('invite_code')) ?>" maxlength="64" autocomplete="off" placeholder="例如：ORIGIR-2026" spellcheck="false">
                    </span>
                    <span class="field-help">开启“注册需要邀请码”时必须填写；邀请码会明文保存在设置中，请勿与管理员密码相同。</span>
                </label>
                <label class="field">
                    <span class="field-label">最小密码长度 <em>8–32 位</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="min_password_length" value="<?= e($val('min_password_length', '8')) ?>" min="8" max="32" required inputmode="numeric">
                        <span>位</span>
                    </span>
                    <span class="field-help">同时作用于注册、修改密码与管理员重置密码。</span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">新用户默认角色</span>
                <span class="select-wrap select-wrap-block">
                    <select name="default_role_id" required>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role['id'] ?>"<?= $defaultRoleId === (int) $role['id'] ? ' selected' : '' ?>><?= e($role['name']) ?>（<?= e($role['slug']) ?>）</option>
                        <?php endforeach; ?>
                    </select>
                </span>
                <span class="field-help">自助注册的用户会自动获得该角色；建议保持低权限角色，例如“普通成员”。</span>
            </label>
        </section>

        <section class="panel form-stack" id="social">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('link') ?></span>
                <div>
                    <h2>账号绑定与第三方登录</h2>
                    <p>启用后，用户可在账户中心绑定对应账号，并在登录页使用第三方账号登录。第三方账号必须先登录本站并在账户中心完成绑定，不会自动创建或合并账号。</p>
                </div>
            </header>
            <div class="callout"><?= icon('info') ?><span>邮箱绑定内置于账户中心，无需在此配置；更换邮箱需要验证当前登录密码。第三方登录使用授权码模式，回调地址必须与下方显示的一致，Client Secret 保存后不会回显，留空表示保持原值。请确保站点地址使用 HTTPS 且可被第三方服务访问。</span></div>

            <div class="social-provider-config">
                <div class="social-provider-head">
                    <span class="social-provider-mark" style="--provider-color: <?= e((string) $socialCatalog['github']['color']) ?>"><?= icon('github') ?></span>
                    <div class="social-provider-title">
                        <h3>GitHub</h3>
                        <p><?= e((string) $socialCatalog['github']['hint']) ?></p>
                    </div>
                    <label class="social-enable">
                        <span>启用</span>
                        <span class="switch"><input type="checkbox" name="github_enabled" value="1"<?= $on('github_enabled') ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">Client ID</span>
                        <span class="input-wrap">
                            <?= icon('key') ?>
                            <input type="text" name="github_client_id" value="<?= e($val('github_client_id')) ?>" maxlength="200" autocomplete="off" spellcheck="false" placeholder="GitHub OAuth App 的 Client ID">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">Client Secret</span>
                        <span class="input-wrap">
                            <?= icon('lock') ?>
                            <input type="password" name="github_client_secret" value="" maxlength="500" autocomplete="new-password" placeholder="<?= e($secretPlaceholder('github_client_secret', '输入 Client Secret')) ?>">
                        </span>
                    </label>
                </div>
                <div class="copy-row copy-row-multiline">
                    <code><?= e((string) $socialCatalog['github']['callback_url']) ?></code>
                    <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e((string) $socialCatalog['github']['callback_url']) ?>" data-copy-label="已复制 GitHub 回调地址"><?= icon('copy') ?>复制回调地址</button>
                </div>
            </div>

            <div class="social-provider-config">
                <div class="social-provider-head">
                    <span class="social-provider-mark" style="--provider-color: <?= e((string) $socialCatalog['qq']['color']) ?>"><?= icon('qq') ?></span>
                    <div class="social-provider-title">
                        <h3>QQ</h3>
                        <p><?= e((string) $socialCatalog['qq']['hint']) ?></p>
                    </div>
                    <label class="social-enable">
                        <span>启用</span>
                        <span class="switch"><input type="checkbox" name="qq_enabled" value="1"<?= $on('qq_enabled') ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">App ID</span>
                        <span class="input-wrap">
                            <?= icon('key') ?>
                            <input type="text" name="qq_app_id" value="<?= e($val('qq_app_id')) ?>" maxlength="200" autocomplete="off" spellcheck="false" placeholder="QQ 互联应用的 App ID">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">App Key <em>Client Secret</em></span>
                        <span class="input-wrap">
                            <?= icon('lock') ?>
                            <input type="password" name="qq_app_key" value="" maxlength="500" autocomplete="new-password" placeholder="<?= e($secretPlaceholder('qq_app_key', '输入 App Key')) ?>">
                        </span>
                    </label>
                </div>
                <div class="copy-row copy-row-multiline">
                    <code><?= e((string) $socialCatalog['qq']['callback_url']) ?></code>
                    <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e((string) $socialCatalog['qq']['callback_url']) ?>" data-copy-label="已复制 QQ 回调地址"><?= icon('copy') ?>复制回调地址</button>
                </div>
            </div>

            <div class="social-provider-config">
                <div class="social-provider-head">
                    <span class="social-provider-mark" style="--provider-color: <?= e((string) $socialCatalog['wechat']['color']) ?>"><?= icon('wechat') ?></span>
                    <div class="social-provider-title">
                        <h3>微信</h3>
                        <p><?= e((string) $socialCatalog['wechat']['hint']) ?></p>
                    </div>
                    <label class="social-enable">
                        <span>启用</span>
                        <span class="switch"><input type="checkbox" name="wechat_enabled" value="1"<?= $on('wechat_enabled') ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">App ID</span>
                        <span class="input-wrap">
                            <?= icon('key') ?>
                            <input type="text" name="wechat_app_id" value="<?= e($val('wechat_app_id')) ?>" maxlength="200" autocomplete="off" spellcheck="false" placeholder="微信开放平台网站应用的 App ID">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">App Secret</span>
                        <span class="input-wrap">
                            <?= icon('lock') ?>
                            <input type="password" name="wechat_app_secret" value="" maxlength="500" autocomplete="new-password" placeholder="<?= e($secretPlaceholder('wechat_app_secret', '输入 App Secret')) ?>">
                        </span>
                    </label>
                </div>
                <div class="copy-row copy-row-multiline">
                    <code><?= e((string) $socialCatalog['wechat']['callback_url']) ?></code>
                    <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e((string) $socialCatalog['wechat']['callback_url']) ?>" data-copy-label="已复制微信回调地址"><?= icon('copy') ?>复制回调地址</button>
                </div>
                <div class="callout"><?= icon('info') ?><span>微信开放平台的“授权回调域”请填写：<code><?= e($socialCallbackDomain) ?></code>（仅域名，不含协议、端口与路径）。</span></div>
            </div>

            <div class="social-provider-config">
                <div class="social-provider-head">
                    <span class="social-provider-mark" style="--provider-color: <?= e((string) $socialCatalog['oidc']['color']) ?>"><?= icon('globe') ?></span>
                    <div class="social-provider-title">
                        <h3>通用 OIDC / OAuth 2.0</h3>
                        <p><?= e((string) $socialCatalog['oidc']['hint']) ?></p>
                    </div>
                    <label class="social-enable">
                        <span>启用</span>
                        <span class="switch"><input type="checkbox" name="oidc_enabled" value="1"<?= $on('oidc_enabled') ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">显示名称 <em>显示在登录页与账户中心</em></span>
                        <span class="input-wrap">
                            <?= icon('fingerprint') ?>
                            <input type="text" name="oidc_name" value="<?= e($val('oidc_name', '统一身份登录')) ?>" maxlength="40" autocomplete="off" placeholder="例如：公司 SSO">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">Scope</span>
                        <span class="input-wrap">
                            <?= icon('shield') ?>
                            <input type="text" name="oidc_scopes" value="<?= e($val('oidc_scopes', 'openid profile email')) ?>" maxlength="300" autocomplete="off" spellcheck="false" placeholder="openid profile email">
                        </span>
                    </label>
                </div>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">Client ID</span>
                        <span class="input-wrap">
                            <?= icon('key') ?>
                            <input type="text" name="oidc_client_id" value="<?= e($val('oidc_client_id')) ?>" maxlength="200" autocomplete="off" spellcheck="false" placeholder="服务商分配的 Client ID">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">Client Secret</span>
                        <span class="input-wrap">
                            <?= icon('lock') ?>
                            <input type="password" name="oidc_client_secret" value="" maxlength="500" autocomplete="new-password" placeholder="<?= e($secretPlaceholder('oidc_client_secret', '输入 Client Secret')) ?>">
                        </span>
                    </label>
                </div>
                <label class="field">
                    <span class="field-label">授权地址 <em>Authorization Endpoint</em></span>
                    <span class="input-wrap">
                        <?= icon('link') ?>
                        <input type="url" name="oidc_authorize_url" value="<?= e($val('oidc_authorize_url')) ?>" maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://id.example.com/oauth/authorize">
                    </span>
                </label>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">令牌地址 <em>Token Endpoint</em></span>
                        <span class="input-wrap">
                            <?= icon('link') ?>
                            <input type="url" name="oidc_token_url" value="<?= e($val('oidc_token_url')) ?>" maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://id.example.com/oauth/token">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">用户信息地址 <em>UserInfo Endpoint</em></span>
                        <span class="input-wrap">
                            <?= icon('link') ?>
                            <input type="url" name="oidc_userinfo_url" value="<?= e($val('oidc_userinfo_url')) ?>" maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://id.example.com/oauth/userinfo">
                        </span>
                    </label>
                </div>
                <div class="field-row social-field-grid">
                    <label class="field">
                        <span class="field-label">用户标识字段 <em>必填，默认 sub</em></span>
                        <span class="input-wrap">
                            <input type="text" name="oidc_id_field" value="<?= e($val('oidc_id_field', 'sub')) ?>" maxlength="80" autocomplete="off" spellcheck="false" placeholder="sub">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">邮箱字段</span>
                        <span class="input-wrap">
                            <input type="text" name="oidc_email_field" value="<?= e($val('oidc_email_field', 'email')) ?>" maxlength="80" autocomplete="off" spellcheck="false" placeholder="email">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">昵称字段</span>
                        <span class="input-wrap">
                            <input type="text" name="oidc_name_field" value="<?= e($val('oidc_name_field', 'name')) ?>" maxlength="80" autocomplete="off" spellcheck="false" placeholder="name">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">头像字段</span>
                        <span class="input-wrap">
                            <input type="text" name="oidc_avatar_field" value="<?= e($val('oidc_avatar_field', 'picture')) ?>" maxlength="80" autocomplete="off" spellcheck="false" placeholder="picture">
                        </span>
                    </label>
                </div>
                <div class="copy-row copy-row-multiline">
                    <code><?= e((string) $socialCatalog['oidc']['callback_url']) ?></code>
                    <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e((string) $socialCatalog['oidc']['callback_url']) ?>" data-copy-label="已复制 OIDC 回调地址"><?= icon('copy') ?>复制回调地址</button>
                </div>
            </div>
        </section>

        <section class="panel form-stack" id="security">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('shield') ?></span>
                <div>
                    <h2>会话与安全</h2>
                    <p>控制登录失败锁定、无操作自动退出、新设备检测、密码复杂度与 Cookie 作用域。</p>
                </div>
            </header>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">普通登录会话有效期 <em>小时</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="session_lifetime_hours" value="<?= e($val('session_lifetime_hours', '24')) ?>" min="1" max="720" required inputmode="numeric">
                        <span>小时</span>
                    </span>
                    <span class="field-help">登录身份中心后未勾选“记住登录”时的会话时长，1–720 小时。</span>
                </label>
                <label class="field">
                    <span class="field-label">“记住登录”有效期 <em>天</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="remember_days" value="<?= e($val('remember_days', '30')) ?>" min="1" max="365" required inputmode="numeric">
                        <span>天</span>
                    </span>
                    <span class="field-help">勾选“记住登录”后，浏览器可在该期限内自动恢复会话，1–365 天。</span>
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">账号连续失败上限 <em>次</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="login_max_attempts" value="<?= e($val('login_max_attempts', '5')) ?>" min="3" max="20" required inputmode="numeric">
                        <span>次</span>
                    </span>
                    <span class="field-help">同一账号连续密码错误达到该次数后锁定，即使更换 IP 也无法继续尝试。</span>
                </label>
                <label class="field">
                    <span class="field-label">登录锁定时长 <em>分钟</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="login_lock_minutes" value="<?= e($val('login_lock_minutes', '15')) ?>" min="1" max="1440" required inputmode="numeric">
                        <span>分钟</span>
                    </span>
                    <span class="field-help">锁定期内该账号无法登录，管理员也可以在“安全检测”中提前解锁。</span>
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">单 IP 失败上限 <em>次</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="login_ip_max_attempts" value="<?= e($val('login_ip_max_attempts', '20')) ?>" min="5" max="200" required inputmode="numeric">
                        <span>次</span>
                    </span>
                    <span class="field-help">同一 IP 在锁定时长内对多个账号失败的累计上限，用于拦截撞库与密码喷洒。</span>
                </label>
                <label class="field">
                    <span class="field-label">无操作自动退出 <em>分钟，0 表示关闭</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="session_idle_minutes" value="<?= e($val('session_idle_minutes', '120')) ?>" min="0" max="1440" required inputmode="numeric">
                        <span>分钟</span>
                    </span>
                    <span class="field-help">普通会话在指定时间内无操作会自动失效；勾选“记住登录”的会话不受此项影响。</span>
                </label>
            </div>
            <div class="toggle-list">
                <label class="switch-row">
                    <span class="switch-copy">
                        <strong>新设备 / 新 IP 登录提醒</strong>
                        <span>登录时检测到新设备或新 IP 会记录风险信号，并在登录后向用户显示安全提醒。</span>
                    </span>
                    <span class="switch"><input type="checkbox" name="new_device_alert" value="1"<?= $on('new_device_alert', true) ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                </label>
                <label class="switch-row">
                    <span class="switch-copy">
                        <strong>启用密码复杂度要求</strong>
                        <span>要求密码至少包含大写字母、小写字母、数字、符号中的 3 类；同时始终拒绝常见弱密码、连续序列与包含账号信息的密码。</span>
                    </span>
                    <span class="switch"><input type="checkbox" name="password_require_mixed" value="1"<?= $on('password_require_mixed', true) ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">Cookie 作用域 <em>选填，例如 .example.com</em></span>
                <span class="input-wrap">
                    <?= icon('globe') ?>
                    <input type="text" name="cookie_domain" value="<?= e($val('cookie_domain')) ?>" maxlength="120" autocomplete="off" spellcheck="false" placeholder="留空表示仅当前域名（推荐）">
                </span>
                <span class="field-help">SSO 通过各子站跳转到身份中心完成，通常无需设置此项。只有当你明确希望会话 Cookie 同时作用于其他子域时才填写顶级域名（带前导点），且身份中心必须部署在该域名或其子域上。修改后现有登录会话 Cookie 可能失效，需要重新登录。</span>
            </label>
            <div class="callout"><?= icon('info') ?><span>登录保护已开启：同一账号连续 <?= (int) $val('login_max_attempts', '5') ?> 次密码错误锁定 <?= (int) $val('login_lock_minutes', '15') ?> 分钟；单 IP 失败达到 <?= (int) $val('login_ip_max_attempts', '20') ?> 次会在锁定时长内被拦截；可在“安全检测”查看风险记录、解锁账号与封禁 IP；所有后台表单均带 CSRF 校验；密码使用 PHP 的 <code>password_hash()</code> 存储；OIDC 私钥位于 <code>config/keys/</code>，不会对外暴露。</span></div>
        </section>

        <section class="panel form-stack" id="oauth">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('key') ?></span>
                <div>
                    <h2>令牌与 OAuth 默认策略</h2>
                    <p>这里设置新接入应用的默认值；每个应用在“应用接入”中仍可单独覆盖有效期。</p>
                </div>
            </header>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">默认访问令牌有效期 <em>秒</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="access_token_ttl" value="<?= e($val('access_token_ttl', '3600')) ?>" min="300" max="86400" required inputmode="numeric">
                        <span>秒</span>
                    </span>
                    <span class="field-help">300–86400 秒，推荐 3600 秒。</span>
                </label>
                <label class="field">
                    <span class="field-label">默认刷新令牌有效期 <em>天</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="refresh_token_days" value="<?= e($val('refresh_token_days', '30')) ?>" min="1" max="365" required inputmode="numeric">
                        <span>天</span>
                    </span>
                    <span class="field-help">1–365 天；刷新令牌每次使用都会轮换，旧令牌被重放时整族吊销。</span>
                </label>
            </div>
            <div class="copy-row copy-row-multiline">
                <code><?= e(route_url('/.well-known/openid-configuration')) ?></code>
                <button type="button" class="btn btn-ghost btn-sm" data-copy-text="<?= e(route_url('/.well-known/openid-configuration')) ?>" data-copy-label="已复制 Discovery 地址"><?= icon('copy') ?>复制 Discovery 地址</button>
            </div>
            <p class="field-help">当前授权码有效期为 <?= (int) setting('auth_code_ttl', 300) ?> 秒（固定策略：一次性使用，绑定客户端、回调地址与 PKCE）。</p>
        </section>

        <div class="form-actions form-actions-bar">
            <a class="btn btn-ghost" href="<?= e(route_url('/app')) ?>">返回概览</a>
            <button type="submit" class="btn btn-primary btn-lg"><?= icon('check') ?>保存全部设置</button>
        </div>
    </div>

    <aside class="settings-side">
        <section class="panel panel-compact side-tip">
            <span class="panel-icon"><?= icon('shield') ?></span>
            <h2>上线前检查清单</h2>
            <p>1. 为身份中心启用 HTTPS；<br>2. 安装后尽快在账户中心修改初始密码；<br>3. 按需关闭自助注册或开启邀请码；<br>4. 定期备份 <code>config/</code> 与 <code>data/</code>；<br>5. 在“审计日志”中关注异常登录失败。</p>
        </section>
        <section class="panel panel-compact">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('code') ?></span>
                <div><h2>当前 OIDC Issuer</h2></div>
            </header>
            <div class="copy-row">
                <code><?= e($val('site_url') ?: base_url()) ?></code>
                <button type="button" class="icon-btn" data-copy-text="<?= e($val('site_url') ?: base_url()) ?>" data-copy-label="已复制 Issuer" aria-label="复制 Issuer"><?= icon('copy') ?></button>
            </div>
        </section>
    </aside>
</form>
