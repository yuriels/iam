<?php
$auditTone = static fn (string $action): string => \Iam\Audit::tone($action);
?>
<div class="users-page">
    <section class="overview-strip" aria-label="身份中心概览">
        <div class="overview-cell">
            <span class="overview-label">用户总数</span>
            <strong class="overview-value"><?= e(number_format((int) $userStats['total'])) ?></strong>
            <span class="overview-note"><?= e(number_format((int) $userStats['active'])) ?> 个正常 · <?= e(number_format((int) $userStats['disabled'])) ?> 个停用 · 近 7 天 +<?= e(number_format($newUsers7)) ?></span>
        </div>
        <div class="overview-cell">
            <span class="overview-label">接入应用</span>
            <strong class="overview-value"><?= e(number_format((int) $clientStats['enabled'])) ?> <small>/ <?= e(number_format((int) $clientStats['total'])) ?></small></strong>
            <span class="overview-note"><?= e(number_format($consents)) ?> 条用户授权 · <?= $registrationOpen ? '自助注册已开放' : '自助注册已关闭' ?></span>
        </div>
        <div class="overview-cell">
            <span class="overview-label">有效访问令牌</span>
            <strong class="overview-value"><?= e(number_format($activeTokens)) ?></strong>
            <span class="overview-note"><?= e(number_format($onlineSessions)) ?> 位用户在线 · 近 7 天签发/刷新 <?= e(number_format($tokensIssued7)) ?> 次</span>
        </div>
        <div class="overview-cell overview-cell-accent">
            <span class="overview-label">近 24 小时登录</span>
            <strong class="overview-value"><?= e(number_format($logins24)) ?></strong>
            <span class="overview-note">今日 <?= e(number_format($loginsToday)) ?> 次 · 失败 <?= e(number_format($failed24)) ?> 次 · 可疑 <?= e(number_format($suspicious24)) ?> 次</span>
        </div>
    </section>

    <div class="dash-grid">
        <div class="dash-main">
            <section class="panel">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('activity') ?></span>
                    <div>
                        <h2>登录趋势</h2>
                        <p>最近 7 天成功登录次数，峰值 <?= e((string) $trendMax) ?> 次 / 天</p>
                    </div>
                </header>
                <div class="trend-chart" role="img" aria-label="最近 7 天登录趋势">
                    <?php foreach ($trend as $item): ?>
                        <div class="trend-col" title="<?= e($item['day']) ?>：<?= e((string) $item['count']) ?> 次登录">
                            <span class="trend-value"><?= e((string) $item['count']) ?></span>
                            <div class="trend-track">
                                <div class="trend-bar" style="height: <?= (int) $item['height'] ?>%"></div>
                            </div>
                            <span class="trend-day"><?= e($item['label']) ?></span>
                            <span class="trend-week">周<?= e($item['weekday']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('code') ?></span>
                    <div>
                        <h2>应用接入概览</h2>
                        <p>按当前有效令牌数排序，点击可查看接入配置与集成代码</p>
                    </div>
                    <?php if (\Iam\Auth::can('clients.view')): ?>
                        <a class="text-link panel-head-link" href="<?= e(route_url('/app/clients')) ?>">全部应用 <?= icon('arrow-right') ?></a>
                    <?php endif; ?>
                </header>
                <?php if ($clients === []): ?>
                    <div class="empty-state">
                        <span class="empty-glyph"><?= icon('code') ?></span>
                        <h2>还没有接入应用</h2>
                        <p>把你的第一个子站登记为 OAuth 应用，即可使用统一登录。</p>
                        <a class="btn btn-primary" href="<?= e(route_url('/app/clients/edit')) ?>"><?= icon('plus') ?>接入新应用</a>
                    </div>
                <?php else: ?>
                    <div class="app-list">
                        <?php foreach ($clients as $c): ?>
                            <div class="app-row">
                                <span class="app-mark<?= !empty($c['is_first_party']) ? ' is-first' : '' ?>"><?= icon('code') ?></span>
                                <div class="app-row-main">
                                    <strong><?= e($c['name']) ?>
                                        <?php if (!empty($c['enabled'])): ?><span class="mini-status is-on"><i></i>启用</span><?php else: ?><span class="mini-status"><i></i>停用</span><?php endif; ?>
                                    </strong>
                                    <span class="mono-line"><?= e($c['client_id']) ?></span>
                                </div>
                                <div class="app-row-stats">
                                    <span><strong><?= e((string) $c['token_count']) ?></strong> 令牌</span>
                                    <span><strong><?= e((string) $c['consent_count']) ?></strong> 授权用户</span>
                                </div>
                                <?php if (\Iam\Auth::can('clients.view')): ?>
                                    <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/app/clients/view', ['id' => (int) $c['id']])) ?>">查看 <?= icon('arrow-right') ?></a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="panel">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('file-text') ?></span>
                    <div>
                        <h2>最近动态</h2>
                        <p>登录、授权与后台操作的实时记录</p>
                    </div>
                    <?php if (\Iam\Auth::can('audit.view')): ?>
                        <a class="text-link panel-head-link" href="<?= e(route_url('/app/audit')) ?>">完整日志 <?= icon('arrow-right') ?></a>
                    <?php endif; ?>
                </header>
                <?php if ($recentAudit === []): ?>
                    <p class="muted">暂无操作记录。</p>
                <?php else: ?>
                    <ul class="activity-list">
                        <?php foreach ($recentAudit as $log): ?>
                            <li class="activity-item">
                                <span class="event-dot event-<?= e($auditTone((string) $log['action'])) ?>"></span>
                                <div class="activity-main">
                                    <div class="activity-head">
                                        <span class="event-badge event-<?= e($auditTone((string) $log['action'])) ?>"><?= e(\Iam\Audit::actionLabel((string) $log['action'])) ?></span>
                                        <strong><?= e(($log['actor_name'] ?? '') !== '' ? $log['actor_name'] : '系统 / 访客') ?></strong>
                                        <span class="activity-time"><?= e(relative_time($log['created_at'])) ?></span>
                                    </div>
                                    <p><?= e($log['summary']) ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>

        <aside class="dash-side">
            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('zap') ?></span>
                    <div><h2>快捷操作</h2></div>
                </header>
                <div class="quick-grid">
                    <?php if (\Iam\Auth::can('users.create')): ?>
                        <a class="quick-tile" href="<?= e(route_url('/app/users/new')) ?>"><span><?= icon('user') ?></span><strong>新建用户</strong><small>创建账号并分配角色</small></a>
                    <?php endif; ?>
                    <?php if (\Iam\Auth::can('clients.manage')): ?>
                        <a class="quick-tile" href="<?= e(route_url('/app/clients/edit')) ?>"><span><?= icon('code') ?></span><strong>接入应用</strong><small>登记新的子站</small></a>
                    <?php endif; ?>
                    <?php if (\Iam\Auth::can('clients.view')): ?>
                        <a class="quick-tile" href="<?= e(route_url('/app/systems')) ?>"><span><?= icon('layers') ?></span><strong>已接入系统</strong><small>查看子站与访问范围</small></a>
                    <?php endif; ?>
                    <a class="quick-tile" href="<?= e(route_url('/demo')) ?>"><span><?= icon('fingerprint') ?></span><strong>示例应用</strong><small>查看统一登录流程</small></a>
                    <?php if (\Iam\Auth::can('security.view')): ?>
                        <a class="quick-tile" href="<?= e(route_url('/app/security')) ?>"><span><?= icon('shield') ?></span><strong>安全检测</strong><small><?= $lockedCount > 0 ? '锁定 ' . (int) $lockedCount . ' 个账号待处理' : '登录风险与失败记录' ?></small></a>
                    <?php endif; ?>
                    <a class="quick-tile" href="<?= e(route_url('/docs')) ?>"><span><?= icon('book') ?></span><strong>接入文档</strong><small>端点与 SDK 用法</small></a>
                </div>
            </section>

            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('globe') ?></span>
                    <div><h2>身份中心地址</h2><p>OIDC Issuer，任何子站都通过它发现端点</p></div>
                </header>
                <div class="copy-row">
                    <code><?= e($issuer) ?></code>
                    <button type="button" class="icon-btn" data-copy-text="<?= e($issuer) ?>" data-copy-label="已复制 Issuer 地址" aria-label="复制 Issuer 地址" title="复制"><?= icon('copy') ?></button>
                </div>
                <div class="endpoint-mini">
                    <a href="<?= e(route_url('/.well-known/openid-configuration')) ?>" target="_blank" rel="noopener"><span>Discovery</span><code>/.well-known/openid-configuration</code></a>
                    <a href="<?= e(route_url('/oauth/jwks.json')) ?>" target="_blank" rel="noopener"><span>JWKS</span><code>/oauth/jwks.json</code></a>
                </div>
            </section>

            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('shield') ?></span>
                    <div><h2>角色分布</h2><p>按已分配的用户数统计</p></div>
                </header>
                <div class="role-bars">
                    <?php foreach ($roleDist as $role): ?>
                        <div class="role-bar-row">
                            <div class="role-bar-head"><span><?= e($role['name']) ?></span><strong><?= (int) $role['user_count'] ?></strong></div>
                            <div class="role-bar-track"><div class="role-bar-fill" style="width: <?= max(4, min(100, (int) $role['percent'])) ?>%"></div></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('users') ?></span>
                    <div><h2>最近注册</h2><p>最新加入身份中心的用户</p></div>
                </header>
                <ul class="mini-user-list">
                    <?php foreach ($recentUsers as $u): ?>
                        <li>
                            <?= avatar_html($u) ?>
                            <div>
                                <strong><?= e(user_display_name($u)) ?></strong>
                                <span>@<?= e($u['username']) ?> · <?= e(relative_time($u['created_at'])) ?></span>
                            </div>
                            <?php if (\Iam\Auth::can('users.view')): ?>
                                <a class="icon-btn" href="<?= e(route_url('/app/users/edit', ['id' => (int) $u['id']])) ?>" aria-label="查看 <?= e($u['username']) ?>" title="查看用户"><?= icon('chevron-right') ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        </aside>
    </div>
</div>
