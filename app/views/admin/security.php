<?php
$queryBase = array_filter(['status' => $status, 'risk' => $risk, 'q' => $q], static fn ($v): bool => $v !== null && $v !== '');
$pageUrl = static function (int $p) use ($queryBase): string {
    return route_url('/app/security', array_merge($queryBase, $p > 1 ? ['page' => $p] : []));
};
$rangeStart = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
$rangeEnd = min($total, $page * $perPage);
$statusOptions = ['' => '全部结果', 'success' => '登录成功', 'failed' => '密码错误', 'blocked' => '已拦截', 'locked' => '已锁定'];
$riskOptions = ['' => '全部风险', 'low' => '正常', 'medium' => '需关注', 'high' => '高风险'];
$blockedIpList = array_column($blocks, 'ip');
$actionUrl = route_url('/app/security/action');
?>
<div class="users-page security-page">
    <section class="user-summary-grid user-summary-grid-4" aria-label="登录安全概览">
        <div class="summary-cell"><span>近 24 小时登录尝试</span><strong><?= e(number_format((int) $summary['total_24'])) ?></strong></div>
        <div class="summary-cell"><span>近 24 小时失败尝试</span><strong><?= e(number_format((int) $summary['failed_24'])) ?></strong></div>
        <div class="summary-cell"><span>可疑 / 高风险事件</span><strong><?= e(number_format((int) $summary['suspicious_24'])) ?> <small class="summary-small">/ <?= e(number_format((int) $summary['high_24'])) ?></small></strong></div>
        <div class="summary-cell"><span>锁定账号 / 黑名单 IP</span><strong><?= e(number_format((int) $summary['locked_count'])) ?> <small class="summary-small">/ <?= e(number_format((int) $summary['blocked_ips'])) ?></small></strong></div>
    </section>

    <div class="dash-grid">
        <div class="dash-main">
            <form method="get" action="<?= e(route_url('/app/security')) ?>" class="filter-bar">
                <div class="select-wrap">
                    <select name="status" aria-label="登录结果">
                        <?php foreach ($statusOptions as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $status === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="select-wrap">
                    <select name="risk" aria-label="风险等级">
                        <?php foreach ($riskOptions as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $risk === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="search-box">
                    <?= icon('search') ?>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索账号、IP、设备或原因" aria-label="搜索登录记录">
                </label>
                <button type="submit" class="btn btn-primary btn-sm"><?= icon('search') ?>筛选</button>
                <?php if ($queryBase !== []): ?>
                    <a class="btn btn-quiet btn-sm" href="<?= e(route_url('/app/security')) ?>">清除条件</a>
                <?php endif; ?>
                <span class="filter-result"><?php if ($total > 0): ?>显示第 <?= e((string) $rangeStart) ?>–<?= e((string) $rangeEnd) ?> 条，共 <?= e(number_format($total)) ?> 条<?php else: ?>没有匹配的登录记录<?php endif; ?></span>
            </form>

            <section class="panel users-panel">
                <header class="panel-embed-head">
                    <div>
                        <h2>登录检测记录</h2>
                        <p>记录每次登录尝试的结果、风险等级与识别到的异常信号；保留最近 90 天。</p>
                    </div>
                    <?php if (\Iam\Auth::can('audit.view')): ?>
                        <a class="text-link" href="<?= e(route_url('/app/audit')) ?>">审计日志 <?= icon('arrow-right') ?></a>
                    <?php endif; ?>
                </header>
                <?php if ($logs === []): ?>
                    <div class="empty-state empty-state-flat">
                        <span class="empty-glyph"><?= icon('activity') ?></span>
                        <h2>没有找到登录检测记录</h2>
                        <p>换一个筛选条件或关键词再试试。</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table audit-table security-table">
                            <thead>
                                <tr>
                                    <th>时间</th>
                                    <th>账号</th>
                                    <th>结果</th>
                                    <th>风险信号</th>
                                    <th>来源</th>
                                    <th>操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                    <?php
                                    $isSuccess = $log['status'] === 'success';
                                    $riskLevel = (string) $log['risk_level'];
                                    $flags = \Iam\SecurityService::flagLabels(\Iam\SecurityService::flagsFromString((string) $log['risk_flags']));
                                    $statusTone = $isSuccess ? 'ok' : 'danger';
                                    ?>
                                    <tr>
                                        <td data-label="时间">
                                            <div class="source-cell">
                                                <span><?= e(format_datetime((string) $log['created_at'])) ?></span>
                                                <span class="source-note"><?= e(relative_time((string) $log['created_at'])) ?></span>
                                            </div>
                                        </td>
                                        <td data-label="账号">
                                            <strong><?= e($log['identifier'] !== '' ? $log['identifier'] : '—') ?></strong>
                                            <?php if (!empty($log['username'])): ?>
                                                <span class="audit-action">@<?= e($log['username']) ?></span>
                                            <?php elseif (!empty($log['user_id'])): ?>
                                                <span class="audit-action">user #<?= (int) $log['user_id'] ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="结果">
                                            <span class="event-badge event-<?= e($statusTone) ?>"><?= e(\Iam\SecurityService::statusLabel((string) $log['status'])) ?></span>
                                            <?php if ($riskLevel !== 'low'): ?>
                                                <span class="event-badge event-<?= e(\Iam\SecurityService::riskTone($riskLevel)) ?>"><?= e(\Iam\SecurityService::riskLabel($riskLevel)) ?></span>
                                            <?php endif; ?>
                                            <?php if ($log['reason'] === 'ip_blocked'): ?><span class="audit-action">黑名单拦截</span><?php elseif ($log['reason'] === 'ip_rate_limited'): ?><span class="audit-action">IP 限流</span><?php elseif ($log['reason'] === 'pair_rate_limited'): ?><span class="audit-action">频率限制</span><?php elseif ($log['reason'] === 'account_locked'): ?><span class="audit-action">账号锁定</span><?php endif; ?>
                                        </td>
                                        <td data-label="风险信号">
                                            <?php if ($flags === []): ?>
                                                <span class="table-note">—</span>
                                            <?php else: ?>
                                                <div class="perm-chip-wrap">
                                                    <?php foreach ($flags as $flag): ?><span class="perm-chip"><?= e($flag) ?></span><?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td data-label="来源">
                                            <div class="source-cell">
                                                <code><?= e($log['ip']) ?></code>
                                                <span class="source-note"><?= e(device_label((string) $log['user_agent'])) ?></span>
                                            </div>
                                        </td>
                                        <td data-label="操作">
                                            <?php if ($canManage && !$isSuccess && $log['ip'] !== ''): ?>
                                                <?php if (in_array($log['ip'], $blockedIpList, true)): ?>
                                                    <span class="table-note">已封禁</span>
                                                <?php else: ?>
                                                    <form method="post" action="<?= e($actionUrl) ?>" class="inline-action-form">
                                                        <?= \Iam\Csrf::field() ?>
                                                        <input type="hidden" name="action" value="block_ip">
                                                        <input type="hidden" name="ip" value="<?= e($log['ip']) ?>">
                                                        <input type="hidden" name="minutes" value="60">
                                                        <input type="hidden" name="reason" value="安全检测页快捷封禁：<?= e($log['identifier']) ?>">
                                                        <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="将封禁 IP <?= e($log['ip']) ?> 1 小时，期间该地址无法登录，确定继续吗？">封禁 1 小时</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="table-note">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($pages > 1): ?>
                <nav class="pagination" aria-label="登录记录分页">
                    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageUrl($page - 1)) ?>"><?= icon('arrow-left') ?>上一页</a><?php endif; ?>
                    <span class="pagination-info">第 <?= (int) $page ?> / <?= (int) $pages ?> 页</span>
                    <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= e($pageUrl($page + 1)) ?>">下一页<?= icon('arrow-right') ?></a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>

        <aside class="dash-side security-side">
            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('shield') ?></span>
                    <div><h2>当前检测规则</h2><p>登录保护与密码策略</p></div>
                </header>
                <dl class="fact-list">
                    <div><dt>账号失败上限</dt><dd><?= (int) $policy['max_attempts'] ?> 次</dd></div>
                    <div><dt>登录锁定时长</dt><dd><?= (int) $policy['lock_minutes'] ?> 分钟</dd></div>
                    <div><dt>单 IP 失败上限</dt><dd><?= (int) $policy['ip_max_attempts'] ?> 次</dd></div>
                    <div><dt>无操作自动退出</dt><dd><?= (int) $policy['idle_minutes'] > 0 ? (int) $policy['idle_minutes'] . ' 分钟' : '已关闭' ?></dd></div>
                    <div><dt>新设备登录提醒</dt><dd><?= $policy['new_device_alert'] ? '已开启' : '已关闭' ?></dd></div>
                    <div><dt>密码复杂度</dt><dd><?= $policy['password_require_mixed'] ? '至少 3 类字符' : '仅校正常见弱密码' ?></dd></div>
                </dl>
                <?php if (\Iam\Auth::can('settings.manage')): ?>
                    <a class="text-link side-link" href="<?= e(route_url('/app/settings')) ?>#security">调整安全策略 <?= icon('arrow-right') ?></a>
                <?php endif; ?>
            </section>

            <section class="panel panel-compact" id="locked">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('lock') ?></span>
                    <div><h2>当前锁定账号</h2><p>连续失败达到上限的账号</p></div>
                </header>
                <?php if ($locked === []): ?>
                    <p class="muted">当前没有被锁定的账号。</p>
                <?php else: ?>
                    <ul class="security-list">
                        <?php foreach ($locked as $item): ?>
                            <li>
                                <div class="security-copy">
                                    <strong><?= e($item['display_name'] !== '' ? $item['display_name'] : $item['username']) ?> <code>@<?= e($item['username']) ?></code></strong>
                                    <span>失败 <?= (int) $item['hits'] ?> 次 · 约 <?= (int) $item['retry_minutes'] ?> 分钟后自动解锁</span>
                                </div>
                                <?php if ($canManage): ?>
                                    <form method="post" action="<?= e($actionUrl) ?>" class="inline-action-form">
                                        <?= \Iam\Csrf::field() ?>
                                        <input type="hidden" name="action" value="unlock_account">
                                        <input type="hidden" name="user_id" value="<?= (int) $item['user_id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">解锁</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="panel panel-compact" id="blocked">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('globe') ?></span>
                    <div><h2>IP 黑名单</h2><p>命中的 IP 无法登录与注册</p></div>
                </header>
                <?php if ($blocks === []): ?>
                    <p class="muted">黑名单为空。</p>
                <?php else: ?>
                    <ul class="security-list">
                        <?php foreach ($blocks as $block): ?>
                            <?php $remain = max(1, (int) ceil(((int) $block['expires_at'] - time()) / 60)); ?>
                            <li>
                                <div class="security-copy">
                                    <strong><code><?= e($block['ip']) ?></code></strong>
                                    <span><?= e($block['reason']) ?> · 剩余 <?= $remain ?> 分钟<?= $block['created_by'] !== '' ? ' · 操作者 ' . e($block['created_by']) : '' ?></span>
                                </div>
                                <?php if ($canManage): ?>
                                    <form method="post" action="<?= e($actionUrl) ?>" class="inline-action-form">
                                        <?= \Iam\Csrf::field() ?>
                                        <input type="hidden" name="action" value="unblock_ip">
                                        <input type="hidden" name="block_id" value="<?= (int) $block['id'] ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">解封</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($canManage): ?>
                    <form method="post" action="<?= e($actionUrl) ?>" class="form-stack security-block-form">
                        <?= \Iam\Csrf::field() ?>
                        <input type="hidden" name="action" value="block_ip">
                        <label class="field">
                            <span class="field-label">手动封禁 IP</span>
                            <span class="input-wrap">
                                <?= icon('globe') ?>
                                <input type="text" name="ip" required placeholder="例如 203.0.113.7" autocomplete="off" spellcheck="false">
                            </span>
                        </label>
                        <div class="field-row">
                            <label class="field">
                                <span class="field-label">时长</span>
                                <span class="select-wrap select-wrap-block">
                                    <select name="minutes">
                                        <option value="60">1 小时</option>
                                        <option value="360">6 小时</option>
                                        <option value="1440">24 小时</option>
                                        <option value="10080">7 天</option>
                                    </select>
                                </span>
                            </label>
                            <label class="field">
                                <span class="field-label">原因</span>
                                <span class="input-wrap">
                                    <input type="text" name="reason" maxlength="200" placeholder="选填" autocomplete="off">
                                </span>
                            </label>
                        </div>
                        <button type="submit" class="btn btn-danger btn-sm"><?= icon('shield') ?>加入黑名单</button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="panel panel-compact">
                <header class="panel-head">
                    <span class="panel-icon"><?= icon('activity') ?></span>
                    <div><h2>近 24 小时失败来源</h2><p>按失败次数排序的 IP</p></div>
                </header>
                <?php if ($summary['top_ips'] === []): ?>
                    <p class="muted">近 24 小时没有失败登录。</p>
                <?php else: ?>
                    <ul class="security-list">
                        <?php foreach ($summary['top_ips'] as $row): ?>
                            <li>
                                <div class="security-copy">
                                    <strong><code><?= e($row['ip']) ?></code></strong>
                                    <span>失败 <?= (int) $row['total'] ?> 次 · 涉及 <?= (int) $row['accounts'] ?> 个账号</span>
                                </div>
                                <?php if ($canManage && !in_array($row['ip'], $blockedIpList, true)): ?>
                                    <form method="post" action="<?= e($actionUrl) ?>" class="inline-action-form">
                                        <?= \Iam\Csrf::field() ?>
                                        <input type="hidden" name="action" value="clear_ip_limit">
                                        <input type="hidden" name="ip" value="<?= e($row['ip']) ?>">
                                        <button type="submit" class="btn btn-quiet btn-sm">清除限流</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</div>
