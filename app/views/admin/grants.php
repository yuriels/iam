<?php
$actionUrl = route_url('/app/grants/action');
$scopeText = static fn (string $scopes): string => str_replace(' ', ' · ', trim($scopes));
?>
<div class="users-page">
    <section class="user-summary-grid" aria-label="授权与会话概览">
        <div class="summary-cell"><span>用户授权</span><strong><?= e(number_format($summary['consents'])) ?></strong></div>
        <div class="summary-cell"><span>有效访问令牌</span><strong><?= e(number_format($summary['access_tokens'])) ?></strong></div>
        <div class="summary-cell"><span>有效刷新令牌</span><strong><?= e(number_format($summary['refresh_tokens'])) ?></strong></div>
        <div class="summary-cell"><span>在线会话</span><strong><?= e(number_format($summary['sessions'])) ?></strong></div>
        <div class="summary-cell"><span>累计已吊销令牌</span><strong><?= e(number_format($summary['revoked_total'])) ?></strong></div>
    </section>

    <div class="access-status-row">
        <span class="mini-status is-on"><i></i>撤销授权会同时吊销该用户在该应用下的全部令牌</span>
        <?php if ($canRevoke): ?><span class="mini-status"><i></i>令牌吊销与强制下线即时生效</span><?php endif; ?>
    </div>

    <nav class="settings-tabs" aria-label="页面分区">
        <a href="#consents"><?= icon('shield') ?>应用授权</a>
        <a href="#tokens"><?= icon('key') ?>有效令牌</a>
        <a href="#sessions"><?= icon('globe') ?>登录会话</a>
    </nav>

    <section class="panel users-panel" id="consents">
        <div class="panel-embed-head">
            <div>
                <h2>应用授权</h2>
                <p>用户确认授权后产生的关系。撤销后会删除授权记录，并吊销该用户在该应用下的全部访问令牌与刷新令牌。</p>
            </div>
            <span class="mini-status"><?= e((string) count($consents)) ?> 条</span>
        </div>
        <?php if ($consents === []): ?>
            <div class="empty-state empty-state-flat">
                <span class="empty-glyph"><?= icon('shield') ?></span>
                <h2>还没有用户授权</h2>
                <p>用户通过统一登录授权子站后，会在这里出现对应的授权记录。</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>用户</th>
                            <th>应用</th>
                            <th>授权范围</th>
                            <th>首次授权</th>
                            <th>最近更新</th>
                            <th class="th-actions">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($consents as $g): ?>
                            <tr>
                                <td data-label="用户">
                                    <div class="user-cell">
                                        <?= avatar_html($g) ?>
                                        <div><strong><?= e(user_display_name($g)) ?></strong><span class="user-email">@<?= e($g['username']) ?></span></div>
                                    </div>
                                </td>
                                <td data-label="应用">
                                    <div class="source-cell">
                                        <strong><?= e($g['client_name']) ?></strong>
                                        <span class="mono-line"><?= e($g['oauth_client_id']) ?></span>
                                    </div>
                                </td>
                                <td data-label="授权范围"><span class="scope-text"><?= e($scopeText((string) $g['scopes'])) ?></span></td>
                                <td data-label="首次授权"><?= e(format_datetime($g['created_at'])) ?></td>
                                <td data-label="最近更新"><?= e(format_datetime($g['updated_at'])) ?></td>
                                <td data-label="操作" class="td-actions">
                                    <?php if ($canRevoke): ?>
                                        <form method="post" action="<?= e($actionUrl) ?>" class="inline-action-form">
                                            <?= \Iam\Csrf::field() ?>
                                            <input type="hidden" name="action" value="revoke_consent">
                                            <input type="hidden" name="consent_id" value="<?= (int) $g['id'] ?>">
                                            <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="将撤销「<?= e($g['username']) ?>」对「<?= e($g['client_name']) ?>」的授权，并吊销全部相关令牌。确定继续吗？">撤销授权</button>
                                        </form>
                                    <?php else: ?><span class="table-note">只读</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel users-panel" id="tokens">
        <div class="panel-embed-head">
            <div>
                <h2>有效令牌</h2>
                <p>当前未过期且未吊销的访问令牌与刷新令牌，最多显示最近 100 枚。访问令牌本身仅以哈希形式存储，无法还原明文。</p>
            </div>
            <span class="mini-status is-on"><i></i><?= e((string) count($tokens)) ?> 枚有效</span>
        </div>
        <?php if ($tokens === []): ?>
            <div class="empty-state empty-state-flat">
                <span class="empty-glyph"><?= icon('key') ?></span>
                <h2>当前没有有效令牌</h2>
                <p>用户在子站完成统一登录后，这里会出现应用持有的访问令牌与刷新令牌。</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>类型</th>
                            <th>应用</th>
                            <th>用户</th>
                            <th>授权范围</th>
                            <th>签发时间</th>
                            <th>到期时间</th>
                            <th class="th-actions">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tokens as $t): ?>
                            <?php $isRefresh = $t['token_type'] === 'refresh'; ?>
                            <tr>
                                <td data-label="类型">
                                    <span class="role-badge<?= $isRefresh ? '' : ' role-admin' ?>"><?= $isRefresh ? '刷新令牌' : '访问令牌' ?></span>
                                </td>
                                <td data-label="应用">
                                    <div class="source-cell">
                                        <strong><?= e($t['client_name']) ?></strong>
                                        <span class="mono-line"><?= e($t['oauth_client_id']) ?></span>
                                    </div>
                                </td>
                                <td data-label="用户">
                                    <?php if ($t['user_id'] === null): ?>
                                        <span class="role-badge">客户端凭据</span>
                                    <?php else: ?>
                                        <div class="user-cell">
                                            <?= avatar_html($t) ?>
                                            <div><strong><?= e(user_display_name($t)) ?></strong><span class="user-email">@<?= e($t['username']) ?></span></div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td data-label="授权范围"><span class="scope-text"><?= e($scopeText((string) $t['scopes'])) ?></span></td>
                                <td data-label="签发时间"><?= e(format_datetime(date('Y-m-d H:i:s', (int) $t['created_at']))) ?></td>
                                <td data-label="到期时间"><?= e(format_datetime(date('Y-m-d H:i:s', (int) $t['expires_at']))) ?></td>
                                <td data-label="操作" class="td-actions">
                                    <?php if ($canRevoke): ?>
                                        <form method="post" action="<?= e($actionUrl) ?>" class="inline-action-form">
                                            <?= \Iam\Csrf::field() ?>
                                            <input type="hidden" name="action" value="revoke_token">
                                            <input type="hidden" name="token_id" value="<?= (int) $t['id'] ?>">
                                            <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="<?= $isRefresh ? '吊销刷新令牌会同时吊销同一授权下的全部访问令牌与刷新令牌。确定继续吗？' : '吊销后使用该访问令牌的请求会立即返回 401。确定继续吗？' ?>">吊销</button>
                                        </form>
                                    <?php else: ?><span class="table-note">只读</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel users-panel" id="sessions">
        <div class="panel-embed-head">
            <div>
                <h2>登录会话</h2>
                <p>用户在身份中心的网页登录会话。下线后，该会话对应的浏览器需要重新登录；已签发给子站的令牌不受影响，可在上方单独吊销。</p>
            </div>
            <span class="mini-status is-on"><i></i><?= e((string) count($sessions)) ?> 个在线</span>
        </div>
        <?php if ($sessions === []): ?>
            <div class="empty-state empty-state-flat">
                <span class="empty-glyph"><?= icon('globe') ?></span>
                <h2>当前没有在线会话</h2>
                <p>用户登录身份中心后，会话会显示在这里。</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>用户</th>
                            <th>设备</th>
                            <th>IP 地址</th>
                            <th>登录时间</th>
                            <th>最近活跃</th>
                            <th>过期时间</th>
                            <th class="th-actions">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sessions as $s): ?>
                            <?php $isCurrent = hash_equals((string) $s['session_hash'], (string) $currentSessionHash); ?>
                            <tr>
                                <td data-label="用户">
                                    <div class="user-cell">
                                        <?= avatar_html($s) ?>
                                        <div><strong><?= e(user_display_name($s)) ?><?php if ($isCurrent): ?> <span class="self-tag">当前会话</span><?php endif; ?></strong><span class="user-email">@<?= e($s['username']) ?></span></div>
                                    </div>
                                </td>
                                <td data-label="设备">
                                    <div class="source-cell">
                                        <span><?= e(device_label((string) $s['user_agent'])) ?></span>
                                        <span class="source-note"><?= (int) $s['remember'] === 1 ? '记住登录' : '普通会话' ?></span>
                                    </div>
                                </td>
                                <td data-label="IP 地址"><code><?= e($s['ip']) ?></code></td>
                                <td data-label="登录时间"><?= e(format_datetime(date('Y-m-d H:i:s', (int) $s['created_at']))) ?></td>
                                <td data-label="最近活跃"><?= e(relative_time(date('Y-m-d H:i:s', (int) $s['last_seen_at']))) ?></td>
                                <td data-label="过期时间"><?= e(format_datetime(date('Y-m-d H:i:s', (int) $s['expires_at']))) ?></td>
                                <td data-label="操作" class="td-actions">
                                    <?php if ($canRevoke): ?>
                                        <form method="post" action="<?= e($actionUrl) ?>" class="inline-action-form">
                                            <?= \Iam\Csrf::field() ?>
                                            <input type="hidden" name="action" value="revoke_session">
                                            <input type="hidden" name="session_id" value="<?= (int) $s['id'] ?>">
                                            <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="<?= $isCurrent ? '这是你当前的登录会话，下线后你将被立即退出登录。确定继续吗？' : '下线后该浏览器需要重新登录身份中心。确定继续吗？' ?>">下线</button>
                                        </form>
                                    <?php else: ?><span class="table-note">只读</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
