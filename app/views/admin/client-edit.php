<?php
$isNew = !empty($isNew);
$errors = $errors ?? [];
$old = $old ?? [];
$selectedScopes = array_map('strval', (array) ($old['scopes'] ?? []));
$selectedRoles = array_map('intval', (array) ($old['access_roles'] ?? []));
$selectedUsers = array_map('intval', (array) ($old['access_users'] ?? []));
$accessMode = (string) ($old['access_mode'] ?? 'all');
$scopeIcons = ['openid' => 'fingerprint', 'profile' => 'user', 'email' => 'mail', 'phone' => 'phone', 'roles' => 'shield', 'permissions' => 'key', 'offline_access' => 'refresh'];
?>
<form method="post" action="<?= e(route_url('/app/clients/edit', $isNew ? [] : ['id' => (int) $client['id']])) ?>" class="settings-layout" novalidate>
    <?= \Iam\Csrf::field() ?>

    <div class="settings-main">
        <?php if ($errors !== []): ?>
            <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>还有内容需要修正。</strong><ul class="error-list"><?php foreach ($errors as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div></div>
        <?php endif; ?>

        <section class="panel form-stack">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('code') ?></span>
                <div>
                    <h2>基本信息</h2>
                    <p>应用名称会出现在统一登录的授权确认页与用户的已授权应用列表中。</p>
                </div>
            </header>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">应用名称 <em>1–40 个字符</em></span>
                    <span class="input-wrap">
                        <?= icon('code') ?>
                        <input type="text" name="name" value="<?= e($old['name'] ?? '') ?>" required maxlength="40" autocomplete="off" placeholder="例如：示例博客">
                    </span>
                </label>
                <label class="field">
                    <span class="field-label">应用标识 <em>用于识别与内置演示</em></span>
                    <span class="input-wrap">
                        <?= icon('link') ?>
                        <input type="text" name="slug" value="<?= e($old['slug'] ?? '') ?>" maxlength="30" pattern="[a-z0-9][a-z0-9\-]{1,29}" autocomplete="off" spellcheck="false" placeholder="example-blog"<?= !empty($isDemo) ? ' readonly' : '' ?>>
                    </span>
                    <span class="field-help"><?= !empty($isDemo) ? '内置示例应用的标识固定为 demo。' : '2–30 位小写字母、数字或连字符；留空会自动生成。' ?></span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">应用描述 <em>选填，最多 200 字</em></span>
                <span class="input-wrap">
                    <textarea name="description" rows="2" maxlength="200" placeholder="简单说明这个应用为用户提供什么服务"><?= e($old['description'] ?? '') ?></textarea>
                </span>
            </label>
            <label class="field">
                <span class="field-label">应用主页 <em>选填</em></span>
                <span class="input-wrap">
                    <?= icon('globe') ?>
                    <input type="url" name="homepage_url" value="<?= e($old['homepage_url'] ?? '') ?>" maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://sub.example.com">
                </span>
                <span class="field-help">显示在授权确认页，方便用户确认应用身份；必须是 http(s) 地址。</span>
            </label>
        </section>

        <section class="panel form-stack">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('link') ?></span>
                <div>
                    <h2>回调地址（Redirect URIs）</h2>
                    <p>授权成功后跳转回子站的地址，必须与子站发起请求时携带的 redirect_uri 完全一致。</p>
                </div>
            </header>
            <label class="field">
                <span class="field-label">每行一个回调地址 <em>最多 10 个</em></span>
                <textarea class="code-textarea" name="redirect_uris" rows="5" required spellcheck="false" placeholder="https://sub.example.com/auth/callback&#10;http://localhost:3000/auth/callback"><?= e($old['redirect_uris'] ?? '') ?></textarea>
                <span class="field-help">必须包含协议与主机名，不能带 # 锚点，不支持通配符；生产环境请使用 HTTPS，HTTP 仅允许 localhost / 127.0.0.1。授权码只会跳转到这里登记的地址。</span>
            </label>
        </section>

        <section class="panel form-stack">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('key') ?></span>
                <div>
                    <h2>授权范围（Scopes）</h2>
                    <p>应用最多可以申请这些范围；发起授权时申请的 scope 必须是这里的子集。</p>
                </div>
            </header>
            <div class="scope-pick-grid">
                <?php foreach ($allScopes as $scope): ?>
                    <?php [$label, $desc] = $scopeLabels[$scope]; $checked = in_array($scope, $selectedScopes, true); ?>
                    <label class="scope-pick<?= $checked ? ' is-checked' : '' ?>">
                        <input type="checkbox" name="scopes[]" value="<?= e($scope) ?>"<?= $checked ? ' checked' : '' ?>>
                        <span class="scope-pick-icon"><?= icon($scopeIcons[$scope] ?? 'check') ?></span>
                        <div>
                            <strong><?= e($label) ?> <code><?= e($scope) ?></code></strong>
                            <span><?= e($desc) ?></span>
                        </div>
                        <span class="role-pick-ui"><?= icon('check') ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel form-stack">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('server') ?></span>
                <div>
                    <h2>客户端类型与状态</h2>
                    <p>有服务端安全保存密钥的子站使用机密客户端；纯前端、SPA、移动端使用公共客户端 + PKCE。</p>
                </div>
            </header>
            <div class="toggle-list">
                <label class="switch-row">
                    <span class="switch-copy">
                        <strong>公共客户端（Public Client + PKCE）</strong>
                        <span>不签发客户端密钥，换取令牌时必须携带 PKCE code_verifier。适用于纯前端单页应用、移动端或无法安全保存密钥的场景。</span>
                    </span>
                    <span class="switch"><input type="checkbox" name="is_public" value="1"<?= (string) ($old['is_public'] ?? '0') === '1' ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                </label>
                <label class="switch-row">
                    <span class="switch-copy">
                        <strong>可信应用（第一方）</strong>
                        <span>同属一个站点群的可信子站。已登录用户发起授权时跳过确认页（首次请求新的 scope 或应用主动要求时仍可确认）。</span>
                    </span>
                    <span class="switch"><input type="checkbox" name="is_first_party" value="1"<?= (string) ($old['is_first_party'] ?? '0') === '1' ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                </label>
                <label class="switch-row">
                    <span class="switch-copy">
                        <strong>启用应用</strong>
                        <span>停用后无法发起新授权，已签发令牌与刷新操作立即失效，但历史授权记录会保留。</span>
                    </span>
                    <span class="switch"><input type="checkbox" name="enabled" value="1"<?= (string) ($old['enabled'] ?? '1') === '1' ? ' checked' : '' ?>><span class="switch-ui"></span></span>
                </label>
            </div>
        </section>

        <section class="panel form-stack">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('users') ?></span>
                <div>
                    <h2>访问控制</h2>
                    <p>决定哪些用户允许登录这个应用。不在范围内的用户会在授权时看到“应用尚未向你开放”。</p>
                </div>
            </header>
            <div class="access-mode-grid">
                <label class="access-mode-pick">
                    <input type="radio" name="access_mode" value="all"<?= $accessMode === 'all' ? ' checked' : '' ?> data-access-mode>
                    <span class="access-mode-ui"><strong>全部正常用户</strong><small>任何状态正常的用户都可以授权登录</small></span>
                </label>
                <label class="access-mode-pick">
                    <input type="radio" name="access_mode" value="roles"<?= $accessMode === 'roles' ? ' checked' : '' ?> data-access-mode>
                    <span class="access-mode-ui"><strong>仅指定角色</strong><small>拥有任一所选角色的用户可访问</small></span>
                </label>
                <label class="access-mode-pick">
                    <input type="radio" name="access_mode" value="users"<?= $accessMode === 'users' ? ' checked' : '' ?> data-access-mode>
                    <span class="access-mode-ui"><strong>仅指定用户</strong><small>只有白名单中的用户可以访问</small></span>
                </label>
            </div>
            <div class="access-panel" data-access-panel="roles"<?= $accessMode === 'roles' ? '' : ' hidden' ?>>
                <span class="field-label">允许访问的角色</span>
                <div class="role-pick-grid">
                    <?php foreach ($roles as $role): ?>
                        <label class="role-pick role-pick-sm">
                            <input type="checkbox" name="access_roles[]" value="<?= (int) $role['id'] ?>"<?= in_array((int) $role['id'], $selectedRoles, true) ? ' checked' : '' ?>>
                            <span class="role-pick-ui"><?= icon('check') ?></span>
                            <div><strong><?= e($role['name']) ?> <code><?= e($role['slug']) ?></code></strong></div>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="access-panel" data-access-panel="users"<?= $accessMode === 'users' ? '' : ' hidden' ?>>
                <span class="field-label">允许访问的用户 <em>可按住 Ctrl / Command 多选</em></span>
                <select name="access_users[]" multiple size="8" class="multi-select">
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u['id'] ?>"<?= in_array((int) $u['id'], $selectedUsers, true) ? ' selected' : '' ?>><?= e(user_display_name($u)) ?> (@<?= e($u['username']) ?>) · <?= e($u['email']) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="field-help">仅列出状态正常的用户；停用用户无法登录任何应用。</span>
            </div>
            <label class="field">
                <span class="field-label">访问说明 <em>选填，显示给被拒绝的用户</em></span>
                <span class="input-wrap">
                    <input type="text" name="access_note" value="<?= e($old['access_note'] ?? '') ?>" maxlength="200" placeholder="例如：仅限内部编辑团队成员使用" autocomplete="off">
                </span>
            </label>
        </section>

        <section class="panel form-stack">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('clock') ?></span>
                <div>
                    <h2>令牌策略</h2>
                    <p>控制该应用签发令牌的有效期；刷新令牌仅在申请了 offline_access 时颁发。</p>
                </div>
            </header>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">访问令牌有效期 <em>秒</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="token_ttl" value="<?= e($old['token_ttl'] ?? '3600') ?>" min="60" max="86400" required inputmode="numeric">
                        <span>秒</span>
                    </span>
                    <span class="field-help">60–86400 秒，默认 3600 秒（1 小时）。</span>
                </label>
                <label class="field">
                    <span class="field-label">刷新令牌有效期 <em>天</em></span>
                    <span class="input-wrap input-suffix">
                        <input type="number" name="refresh_days" value="<?= e($old['refresh_days'] ?? '30') ?>" min="1" max="365" required inputmode="numeric">
                        <span>天</span>
                    </span>
                    <span class="field-help">1–365 天，默认 30 天；每次刷新都会轮换为新令牌。</span>
                </label>
            </div>
        </section>

        <div class="form-actions form-actions-bar">
            <a class="btn btn-ghost" href="<?= e($isNew ? route_url('/app/clients') : route_url('/app/clients/view', ['id' => (int) $client['id']])) ?>">取消</a>
            <button type="submit" class="btn btn-primary btn-lg"><?= icon('check') ?><?= $isNew ? '创建应用并获取凭据' : '保存应用配置' ?></button>
        </div>
    </div>

    <aside class="settings-side">
        <section class="panel panel-compact side-tip">
            <span class="panel-icon"><?= icon('info') ?></span>
            <h2>回调地址必须完全一致</h2>
            <p>例如登记了 <code>https://sub.example.com/auth/callback</code>，子站发起授权时也必须传这个完整地址；多一个斜杠、换域名或换端口都会导致授权失败。这样可以避免授权码被劫持到其他站点。</p>
        </section>
        <section class="panel panel-compact side-tip">
            <span class="panel-icon"><?= icon('shield') ?></span>
            <h2>选公共还是机密？</h2>
            <p>PHP / Node.js 等服务端渲染的子站可以用<strong>机密客户端</strong>，密钥只保存在服务端环境变量中；纯浏览器应用请选<strong>公共客户端</strong>，系统会强制使用 PKCE S256 校验。</p>
        </section>
        <?php if (!$isNew && !empty($client['client_id'])): ?>
            <section class="panel panel-compact">
                <header class="panel-head"><span class="panel-icon"><?= icon('code') ?></span><div><h2>Client ID</h2></div></header>
                <div class="copy-row"><code><?= e($client['client_id']) ?></code><button type="button" class="icon-btn" data-copy-text="<?= e($client['client_id']) ?>" data-copy-label="已复制 Client ID" aria-label="复制 Client ID"><?= icon('copy') ?></button></div>
            </section>
        <?php endif; ?>
    </aside>
</form>
