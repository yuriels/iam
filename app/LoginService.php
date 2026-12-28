<?php
declare(strict_types=1);

namespace Iam;

/**
 * 统一的登录完成流程：风险检测、会话建立、登录记录与审计。
 * 供账号密码登录与第三方账号登录共用。
 */
final class LoginService
{
    /**
     * @param array{summary?:string,reason?:string,audit_meta?:array<string,mixed>} $options
     * @return array{must_change_password:bool,risk:array{level:string,flags:array<int,string>}}
     */
    public static function complete(array $user, string $identifier, bool $remember = false, array $options = []): array
    {
        $ip = client_ip();
        $ua = user_agent();
        $risk = SecurityService::detectRisk($user, $identifier, $ip, $ua);

        $now = date('Y-m-d H:i:s');
        Database::run(
            'UPDATE users SET last_login_at = ?, last_login_ip = ?, login_count = login_count + 1, updated_at = ? WHERE id = ?',
            [$now, $ip, $now, (int) $user['id']]
        );
        Auth::login((int) $user['id'], $remember);
        $_SESSION['iam_auth_time'] = time();

        SecurityService::recordLogin([
            'user_id' => (int) $user['id'],
            'identifier' => $identifier,
            'ip' => $ip,
            'user_agent' => $ua,
            'status' => 'success',
            'risk_level' => $risk['level'],
            'flags' => $risk['flags'],
            'reason' => (string) ($options['reason'] ?? 'ok'),
        ]);

        $summary = (string) ($options['summary'] ?? '登录成功');
        $flagText = $risk['flags'] !== [] ? ' · 风险信号：' . implode('、', SecurityService::flagLabels($risk['flags'])) : '';
        $auditMeta = array_merge(['risk' => $risk['level'], 'flags' => $risk['flags']], (array) ($options['audit_meta'] ?? []));
        Audit::log('auth.login', $summary . ($remember ? '（记住登录）' : '') . $flagText, $user, 'user', $user['id'], $auditMeta);
        if ($risk['level'] !== 'low') {
            Audit::log(
                'auth.login_suspicious',
                '检测到' . SecurityService::riskLabel($risk['level']) . '登录：' . $identifier . '（' . implode('、', SecurityService::flagLabels($risk['flags'])) . '）',
                $user,
                'user',
                $user['id'],
                ['risk' => $risk['level'], 'flags' => $risk['flags'], 'ip' => $ip]
            );
        }

        if ((int) ($user['must_change_password'] ?? 0) === 1) {
            flash('info', '管理员要求你先更新密码，完成后即可继续使用其他功能。');
            return ['must_change_password' => true, 'risk' => $risk];
        }

        flash('success', '欢迎回来，' . user_display_name($user) . '。');
        if ($risk['level'] !== 'low' && (setting_on('new_device_alert', true) || $risk['level'] === 'high')) {
            $labels = implode('、', SecurityService::flagLabels($risk['flags']));
            flash('error', '安全提醒：本次登录检测到异常信号（' . $labels . '）。如果不是你本人操作，请立即修改密码并下线可疑会话。');
        }

        return ['must_change_password' => false, 'risk' => $risk];
    }
}
