<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\AppDirectory;
use Iam\Auth;
use Iam\Database;

final class SystemsController
{
    public function index(): void
    {
        Auth::requirePermission('clients.view', '/app/systems');

        $all = AppDirectory::adminSystems();
        $summary = [
            'total' => count($all),
            'enabled' => count(array_filter($all, static fn (array $s): bool => $s['enabled'])),
            'disabled' => count(array_filter($all, static fn (array $s): bool => !$s['enabled'])),
            'first_party' => count(array_filter($all, static fn (array $s): bool => $s['is_first_party'])),
            'restricted' => count(array_filter($all, static fn (array $s): bool => $s['restricted'])),
            'tokens' => array_sum(array_column($all, 'token_count')),
            'authorized_users' => (int) Database::value('SELECT COUNT(DISTINCT user_id) FROM user_consents'),
        ];

        $q = trim((string) ($_GET['q'] ?? ''));
        $state = (string) ($_GET['state'] ?? '');
        if (!in_array($state, ['enabled', 'disabled', 'restricted', 'first'], true)) {
            $state = '';
        }

        $systems = array_values(array_filter($all, static function (array $s) use ($q, $state): bool {
            if ($state === 'enabled' && !$s['enabled']) {
                return false;
            }
            if ($state === 'disabled' && $s['enabled']) {
                return false;
            }
            if ($state === 'restricted' && !$s['restricted']) {
                return false;
            }
            if ($state === 'first' && !$s['is_first_party']) {
                return false;
            }
            if ($q === '') {
                return true;
            }
            $haystack = implode(' ', [
                $s['name'],
                $s['slug'],
                $s['description'],
                $s['host'],
                $s['client_id'],
                $s['access_summary'],
                $s['access_note'],
                implode(' ', $s['scope_labels']),
            ]);
            return mb_stripos($haystack, $q) !== false;
        }));

        render('admin/systems', [
            'pageTitle' => '已接入系统 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'systems',
            'topbarTitle' => '已接入系统',
            'topbarSubtitle' => '查看所有已接入统一身份中心的子站、访问范围与授权情况',
            'topbarAction' => Auth::can('clients.manage')
                ? ['label' => '接入新应用', 'href' => route_url('/app/clients/edit'), 'icon' => 'plus', 'style' => 'primary']
                : null,
            'systems' => $systems,
            'summary' => $summary,
            'q' => $q,
            'state' => $state,
            'canManage' => Auth::can('clients.manage'),
            'siteUrl' => base_url(),
        ], 'layouts/app');
    }

    /**
     * 旧版公开 /systems 地址不再展示目录，统一引导回后台或登录页。
     */
    public function legacy(): void
    {
        if (!Auth::check()) {
            redirect(route_url('/login'));
        }
        if (Auth::can('clients.view')) {
            redirect(route_url('/app/systems'));
        }
        redirect(Auth::homeUrl());
    }
}
