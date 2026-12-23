<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Audit;
use Iam\Auth;
use Iam\Csrf;
use Iam\Database;
use Iam\OAuthService;
use Iam\Rbac;

final class ClientController
{
    public function index(): void
    {
        Auth::requirePermission('clients.view', '/app/clients');
        $now = time();
        $clients = Database::fetchAll(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM user_consents uc WHERE uc.client_ref = c.id) AS consent_count,
                    (SELECT COUNT(*) FROM oauth_tokens t WHERE t.client_ref = c.id AND t.token_type = 'access' AND t.revoked_at IS NULL AND t.expires_at > ?) AS token_count,
                    (SELECT MAX(t.last_used_at) FROM oauth_tokens t WHERE t.client_ref = c.id) AS last_used_at
             FROM oauth_clients c ORDER BY c.is_first_party DESC, c.id ASC",
            [$now]
        );
        foreach ($clients as &$client) {
            $client['scopes'] = OAuthService::clientScopes($client);
            $client['redirect_uris_list'] = OAuthService::clientRedirectUris($client);
        }
        unset($client);
        $summary = [
            'total' => count($clients),
            'enabled' => count(array_filter($clients, static fn (array $c): bool => !empty($c['enabled']))),
            'public' => count(array_filter($clients, static fn (array $c): bool => !empty($c['is_public']))),
            'tokens' => (int) Database::value("SELECT COUNT(*) FROM oauth_tokens WHERE token_type = 'access' AND revoked_at IS NULL AND expires_at > ?", [$now]),
        ];
        render('admin/clients', [
            'pageTitle' => '应用接入 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'clients',
            'topbarTitle' => '应用接入',
            'topbarSubtitle' => '每个子站都是一个 OAuth 2.0 / OIDC 应用，登记后即可统一登录',
            'topbarAction' => Auth::can('clients.manage') ? ['label' => '接入新应用', 'href' => route_url('/app/clients/edit'), 'icon' => 'plus', 'style' => 'primary'] : null,
            'clients' => $clients,
            'summary' => $summary,
            'canManage' => Auth::can('clients.manage'),
            'siteUrl' => base_url(),
        ], 'layouts/app');
    }

    public function edit(): void
    {
        Auth::requirePermission('clients.manage', '/app/clients');
        $id = (int) ($_GET['id'] ?? 0);
        $client = null;
        if ($id > 0) {
            $client = OAuthService::findClientById($id);
            if (!$client) {
                flash('error', '应用不存在。');
                redirect(route_url('/app/clients'));
            }
        }
        $roles = Database::fetchAll('SELECT id, name, slug FROM roles ORDER BY id');
        $users = Database::fetchAll("SELECT id, username, display_name, email FROM users WHERE status = 'active' ORDER BY username COLLATE NOCASE");
        $errors = [];
        $submittedOld = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::requireValid(false);
            $old = $this->formInput($client);
            $old['name'] = trim((string) ($_POST['name'] ?? ''));
            $old['slug'] = trim((string) ($_POST['slug'] ?? ''));
            $old['description'] = trim((string) ($_POST['description'] ?? ''));
            $old['homepage_url'] = trim((string) ($_POST['homepage_url'] ?? ''));
            $old['redirect_uris'] = trim((string) ($_POST['redirect_uris'] ?? ''));
            $old['scopes'] = array_values(array_intersect(OAuthService::ALL_SCOPES, array_map('strval', (array) ($_POST['scopes'] ?? []))));
            $old['is_public'] = (string) ($_POST['is_public'] ?? '') === '1' ? '1' : '0';
            $old['is_first_party'] = (string) ($_POST['is_first_party'] ?? '') === '1' ? '1' : '0';
            $old['enabled'] = (string) ($_POST['enabled'] ?? '') === '1' ? '1' : '0';
            $old['access_mode'] = in_array((string) ($_POST['access_mode'] ?? ''), ['all', 'roles', 'users'], true) ? (string) $_POST['access_mode'] : 'all';
            $old['access_roles'] = array_map('intval', (array) ($_POST['access_roles'] ?? []));
            $old['access_users'] = array_map('intval', (array) ($_POST['access_users'] ?? []));
            $old['access_note'] = trim((string) ($_POST['access_note'] ?? ''));
            $old['token_ttl'] = trim((string) ($_POST['token_ttl'] ?? '3600'));
            $old['refresh_days'] = trim((string) ($_POST['refresh_days'] ?? '30'));

            [$data, $errors] = $this->validate($old, $client, $roles, $users);
            if ($errors === []) {
                $now = date('Y-m-d H:i:s');
                $revealedSecret = null;
                if ($client === null) {
                    $clientId = 'app_' . bin2hex(random_bytes(12));
                    $secretHash = '';
                    if (!$data['is_public']) {
                        $secret = 'ics_' . bin2hex(random_bytes(24));
                        $secretHash = hash('sha256', $secret);
                        $revealedSecret = $secret;
                    }
                    $newId = Database::insert('oauth_clients', array_merge($data, [
                        'client_id' => $clientId,
                        'client_secret_hash' => $secretHash,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
                    if ($revealedSecret !== null) {
                        $_SESSION['_new_client_secret'] = ['client_id' => $clientId, 'secret' => $revealedSecret, 'name' => $data['name'], 'kind' => 'create'];
                    }
                    Audit::log('client.create', '创建接入应用「' . $data['name'] . '」', Auth::user(), 'client', $newId, ['client_id' => $clientId, 'is_public' => $data['is_public'], 'scopes' => $data['allowed_scopes']]);
                    flash('success', '应用「' . $data['name'] . '」已创建。');
                    redirect(route_url('/app/clients/view', ['id' => $newId]));
                }

                $update = $data;
                $update['updated_at'] = $now;
                if ($data['is_public']) {
                    $update['client_secret_hash'] = '';
                } elseif ((string) ($client['client_secret_hash'] ?? '') === '') {
                    $secret = 'ics_' . bin2hex(random_bytes(24));
                    $update['client_secret_hash'] = hash('sha256', $secret);
                    $_SESSION['_new_client_secret'] = ['client_id' => $client['client_id'], 'secret' => $secret, 'name' => $data['name'], 'kind' => 'confidential'];
                }
                $set = implode(', ', array_map(static fn (string $col): string => $col . ' = ?', array_keys($update)));
                $params = array_values($update);
                $params[] = $id;
                Database::run('UPDATE oauth_clients SET ' . $set . ' WHERE id = ?', $params);
                Audit::log('client.update', '更新接入应用「' . $data['name'] . '」', Auth::user(), 'client', $id, ['is_public' => $data['is_public'], 'scopes' => $data['allowed_scopes'], 'redirect_count' => count(json_decode($data['redirect_uris'], true) ?: [])]);
                flash('success', '应用配置已保存。');
                redirect(route_url('/app/clients/view', ['id' => $id]));
            }
            http_response_code(422);
            $submittedOld = $old;
            $client = array_merge($client ?? [], [
                'id' => $id,
                'client_id' => $client['client_id'] ?? '',
                'name' => $old['name'],
                'slug' => $old['slug'],
                'description' => $old['description'],
                'homepage_url' => $old['homepage_url'],
                'redirect_uris' => $old['redirect_uris'],
                'allowed_scopes' => $old['scopes'],
                'is_public' => $old['is_public'],
                'is_first_party' => $old['is_first_party'],
                'enabled' => $old['enabled'],
                'access_mode' => $old['access_mode'],
                'access_roles' => $old['access_roles'],
                'access_users' => $old['access_users'],
                'access_note' => $old['access_note'],
                'token_ttl' => $old['token_ttl'],
                'refresh_days' => $old['refresh_days'],
            ]);
        }

        if ($submittedOld !== null) {
            $old = $submittedOld;
        } else {
            $old = $client !== null ? $this->formInput($client) : $this->defaults();
            if ($id > 0) {
                $old['slug'] = (string) $client['slug'];
            }
        }
        render('admin/client-edit', [
            'pageTitle' => ($id > 0 ? '编辑应用' : '接入新应用') . ' · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'clients',
            'topbarTitle' => $id > 0 ? '编辑应用 · ' . ($client['name'] ?? '') : '接入新应用',
            'topbarSubtitle' => $id > 0 ? '调整回调地址、授权范围与访问控制' : '登记一个子站，获取 Client ID 与接入配置',
            'topbarAction' => ['label' => '返回应用列表', 'href' => route_url('/app/clients'), 'icon' => 'code', 'style' => 'ghost'],
            'client' => $client,
            'isNew' => $id === 0,
            'old' => $old,
            'errors' => $errors,
            'roles' => $roles,
            'users' => $users,
            'allScopes' => OAuthService::ALL_SCOPES,
            'scopeLabels' => OAuthService::SCOPE_LABELS,
            'isDemo' => ($client['slug'] ?? '') === 'demo',
        ], 'layouts/app');
    }

    public function view(): void
    {
        Auth::requirePermission('clients.view', '/app/clients');
        $id = (int) ($_GET['id'] ?? 0);
        $client = OAuthService::findClientById($id);
        if (!$client) {
            http_response_code(404);
            render('errors/404', ['pageTitle' => '应用不存在 · ' . setting('site_name', 'Origir IAM')], 'layouts/app');
            return;
        }
        $revealed = null;
        if (isset($_SESSION['_new_client_secret']) && is_array($_SESSION['_new_client_secret'])) {
            if (($_SESSION['_new_client_secret']['client_id'] ?? '') === $client['client_id']) {
                $revealed = $_SESSION['_new_client_secret'];
            }
            unset($_SESSION['_new_client_secret']);
        }
        $now = time();
        $stats = [
            'active_tokens' => (int) Database::value("SELECT COUNT(*) FROM oauth_tokens WHERE client_ref = ? AND token_type = 'access' AND revoked_at IS NULL AND expires_at > ?", [$id, $now]),
            'refresh_tokens' => (int) Database::value("SELECT COUNT(*) FROM oauth_tokens WHERE client_ref = ? AND token_type = 'refresh' AND revoked_at IS NULL AND expires_at > ?", [$id, $now]),
            'consents' => (int) Database::value('SELECT COUNT(*) FROM user_consents WHERE client_ref = ?', [$id]),
            'last_used_at' => Database::value('SELECT MAX(last_used_at) FROM oauth_tokens WHERE client_ref = ?', [$id]),
        ];
        $grants = Database::fetchAll(
            'SELECT uc.*, u.username, u.display_name, u.avatar FROM user_consents uc INNER JOIN users u ON u.id = uc.user_id WHERE uc.client_ref = ? ORDER BY uc.updated_at DESC LIMIT 8',
            [$id]
        );
        $client['scopes'] = OAuthService::clientScopes($client);
        $client['redirect_uris_list'] = OAuthService::clientRedirectUris($client);
        $client['access_role_ids'] = Rbac::decodeIds((string) $client['access_roles']);
        $client['access_user_ids'] = Rbac::decodeIds((string) $client['access_users']);
        $scopeRoles = [];
        if ($client['access_mode'] === 'roles' && $client['access_role_ids'] !== []) {
            $in = implode(',', array_fill(0, count($client['access_role_ids']), '?'));
            $scopeRoles = Database::fetchAll('SELECT id, name FROM roles WHERE id IN (' . $in . ')', $client['access_role_ids']);
        }
        $scopeUsers = [];
        if ($client['access_mode'] === 'users' && $client['access_user_ids'] !== []) {
            $in = implode(',', array_fill(0, count($client['access_user_ids']), '?'));
            $scopeUsers = Database::fetchAll('SELECT id, username, display_name FROM users WHERE id IN (' . $in . ')', $client['access_user_ids']);
        }

        render('admin/client-view', [
            'pageTitle' => $client['name'] . ' · 应用 · ' . setting('site_name', 'Origir IAM'),
            'activeNav' => 'clients',
            'topbarTitle' => $client['name'],
            'topbarSubtitle' => 'Client ID：' . $client['client_id'],
            'topbarAction' => Auth::can('clients.manage') ? ['label' => '编辑配置', 'href' => route_url('/app/clients/edit', ['id' => $id]), 'icon' => 'settings', 'style' => 'ghost'] : null,
            'client' => $client,
            'revealed' => $revealed,
            'stats' => $stats,
            'grants' => $grants,
            'scopeRoles' => $scopeRoles,
            'scopeUsers' => $scopeUsers,
            'discovery' => OAuthService::discovery(),
            'authorizeEndpoint' => route_url('/oauth/authorize'),
            'demoUrl' => $client['slug'] === 'demo' ? route_url('/demo') : null,
            'canManage' => Auth::can('clients.manage'),
            'issuer' => base_url(),
        ], 'layouts/app');
    }

    public function action(): void
    {
        Auth::requirePermission('clients.manage', '/app/clients');
        Csrf::requireValid(false);
        $action = (string) ($_POST['action'] ?? '');
        $id = (int) ($_POST['client_id_ref'] ?? 0);
        $client = OAuthService::findClientById($id);
        if (!$client) {
            flash('error', '应用不存在。');
            redirect(route_url('/app/clients'));
        }

        if ($action === 'toggle') {
            $new = empty($client['enabled']) ? 1 : 0;
            Database::run('UPDATE oauth_clients SET enabled = ?, updated_at = ? WHERE id = ?', [$new, date('Y-m-d H:i:s'), $id]);
            Audit::log('client.status', ($new ? '启用' : '停用') . '应用「' . $client['name'] . '」', Auth::user(), 'client', $id);
            flash('success', '应用「' . $client['name'] . '」已' . ($new ? '启用' : '停用') . '。' . ($new ? '' : '停用后无法发起新授权，已签发的令牌也不再可用。'));
            redirect(route_url('/app/clients/view', ['id' => $id]));
        }

        if ($action === 'rotate_secret') {
            if (!empty($client['is_public'])) {
                flash('error', '公共客户端使用 PKCE，不持有客户端密钥。');
                redirect(route_url('/app/clients/view', ['id' => $id]));
            }
            $secret = 'ics_' . bin2hex(random_bytes(24));
            Database::run('UPDATE oauth_clients SET client_secret_hash = ?, updated_at = ? WHERE id = ?', [hash('sha256', $secret), date('Y-m-d H:i:s'), $id]);
            $_SESSION['_new_client_secret'] = ['client_id' => $client['client_id'], 'secret' => $secret, 'name' => $client['name'], 'kind' => 'rotate'];
            Audit::log('client.secret_rotated', '轮换应用「' . $client['name'] . '」的客户端密钥', Auth::user(), 'client', $id);
            flash('success', '客户端密钥已重新生成，旧密钥立即失效，请尽快更新子站配置。');
            redirect(route_url('/app/clients/view', ['id' => $id]));
        }

        if ($action === 'delete') {
            if ($client['slug'] === 'demo') {
                flash('error', '内置示例子站不能删除，可以停用或修改访问范围。');
                redirect(route_url('/app/clients/view', ['id' => $id]));
            }
            Database::run('DELETE FROM oauth_clients WHERE id = ?', [$id]);
            Audit::log('client.delete', '删除应用「' . $client['name'] . '」', Auth::user(), 'client', $id, ['client_id' => $client['client_id']]);
            flash('success', '应用「' . $client['name'] . '」已删除，相关授权与令牌同时失效。');
            redirect(route_url('/app/clients'));
        }

        flash('error', '未知操作。');
        redirect(route_url('/app/clients'));
    }

    private function defaults(): array
    {
        return [
            'name' => '',
            'slug' => '',
            'description' => '',
            'homepage_url' => '',
            'redirect_uris' => '',
            'scopes' => ['openid', 'profile', 'email', 'roles', 'permissions', 'offline_access'],
            'is_public' => '0',
            'is_first_party' => '0',
            'enabled' => '1',
            'access_mode' => 'all',
            'access_roles' => [],
            'access_users' => [],
            'access_note' => '',
            'token_ttl' => '3600',
            'refresh_days' => '30',
        ];
    }

    private function formInput(?array $client): array
    {
        if ($client === null) {
            return $this->defaults();
        }
        $ttl = (int) ($client['token_ttl'] ?? 3600);
        $refreshDays = max(1, (int) round(((int) ($client['refresh_ttl'] ?? 2592000)) / 86400));
        return [
            'name' => (string) $client['name'],
            'slug' => (string) $client['slug'],
            'description' => (string) $client['description'],
            'homepage_url' => (string) $client['homepage_url'],
            'redirect_uris' => implode("\n", OAuthService::clientRedirectUris($client)),
            'scopes' => OAuthService::clientScopes($client),
            'is_public' => !empty($client['is_public']) ? '1' : '0',
            'is_first_party' => !empty($client['is_first_party']) ? '1' : '0',
            'enabled' => !empty($client['enabled']) ? '1' : '0',
            'access_mode' => (string) ($client['access_mode'] ?? 'all'),
            'access_roles' => Rbac::decodeIds((string) ($client['access_roles'] ?? '[]')),
            'access_users' => Rbac::decodeIds((string) ($client['access_users'] ?? '[]')),
            'access_note' => (string) ($client['access_note'] ?? ''),
            'token_ttl' => (string) $ttl,
            'refresh_days' => (string) $refreshDays,
        ];
    }

    /**
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    private function validate(array $old, ?array $client, array $roles, array $users): array
    {
        $errors = [];
        $name = (string) $old['name'];
        if ($name === '' || mb_strlen($name, 'UTF-8') > 40) {
            $errors['name'] = '应用名称需为 1–40 个字符。';
        }
        if (mb_strlen((string) $old['description'], 'UTF-8') > 200) {
            $errors['description'] = '应用描述不能超过 200 个字符。';
        }
        $slug = (string) $old['slug'];
        if ($client !== null && $client['slug'] === 'demo') {
            $slug = 'demo';
        } else {
            if ($slug === '') {
                $slug = 'app-' . strtolower(bin2hex(random_bytes(3)));
            }
            if (!preg_match('/^[a-z0-9][a-z0-9\-]{1,29}$/', $slug)) {
                $errors['slug'] = '应用标识需为 2–30 位小写字母、数字或连字符，并以字母或数字开头。';
            } elseif (Database::value('SELECT id FROM oauth_clients WHERE slug = ? AND id != ?', [$slug, (int) ($client['id'] ?? 0)]) !== null) {
                $errors['slug'] = '该应用标识已被使用。';
            }
        }
        $homepage = (string) $old['homepage_url'];
        if ($homepage !== '' && (strlen($homepage) > 500 || !OAuthService::validateHomepage($homepage))) {
            $errors['homepage_url'] = '应用主页需为有效的 http:// 或 https:// 地址。';
        }

        $lines = preg_split('/\r\n|\r|\n/', (string) $old['redirect_uris']) ?: [];
        $uris = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (!OAuthService::validateRedirectUri($line)) {
                $errors['redirect_uris'] = '回调地址无效：' . $line . '。需要完整的 http(s) 地址，不能包含锚点，也不支持通配符；HTTP 仅允许 localhost / 127.0.0.1。';
                break;
            }
            $uris[] = $line;
        }
        $uris = array_values(array_unique($uris));
        if (!isset($errors['redirect_uris'])) {
            if ($uris === []) {
                $errors['redirect_uris'] = '请至少填写一个回调地址（redirect_uri）。';
            } elseif (count($uris) > 10) {
                $errors['redirect_uris'] = '回调地址最多填写 10 个。';
            }
        }

        $scopes = array_values(array_intersect(OAuthService::ALL_SCOPES, (array) $old['scopes']));
        if ($scopes === []) {
            $errors['scopes'] = '请至少允许一个授权范围（scope）。';
        }

        $mode = (string) $old['access_mode'];
        if (!in_array($mode, ['all', 'roles', 'users'], true)) {
            $mode = 'all';
        }
        $validRoleIds = array_map('intval', array_column($roles, 'id'));
        $validUserIds = array_map('intval', array_column($users, 'id'));
        $accessRoles = array_values(array_intersect(array_unique(array_map('intval', (array) $old['access_roles'])), $validRoleIds));
        $accessUsers = array_values(array_intersect(array_unique(array_map('intval', (array) $old['access_users'])), $validUserIds));
        if ($mode === 'roles' && $accessRoles === []) {
            $errors['access_roles'] = '选择“仅指定角色可用”时，请至少勾选一个角色。';
        }
        if ($mode === 'users' && $accessUsers === []) {
            $errors['access_users'] = '选择“仅指定用户可用”时，请至少选择一个用户。';
        }
        $note = (string) $old['access_note'];
        if (mb_strlen($note, 'UTF-8') > 200) {
            $errors['access_note'] = '访问说明不能超过 200 个字符。';
        }
        $ttl = filter_var($old['token_ttl'], FILTER_VALIDATE_INT);
        if ($ttl === false || $ttl < 60 || $ttl > 86400) {
            $errors['token_ttl'] = '访问令牌有效期需为 60–86400 秒之间的整数。';
        }
        $refreshDays = filter_var($old['refresh_days'], FILTER_VALIDATE_INT);
        if ($refreshDays === false || $refreshDays < 1 || $refreshDays > 365) {
            $errors['refresh_days'] = '刷新令牌有效期需为 1–365 天之间的整数。';
        }
        $isPublic = ((string) $old['is_public'] === '1') ? 1 : 0;
        $isFirstParty = ((string) $old['is_first_party'] === '1') ? 1 : 0;
        $enabled = ((string) $old['enabled'] === '1') ? 1 : 0;

        $data = [
            'name' => $name,
            'slug' => $slug,
            'description' => (string) $old['description'],
            'homepage_url' => $homepage,
            'redirect_uris' => (string) json_encode($uris, JSON_UNESCAPED_SLASHES),
            'allowed_scopes' => implode(',', $scopes),
            'is_first_party' => $isFirstParty,
            'is_public' => $isPublic,
            'enabled' => $enabled,
            'access_mode' => $mode,
            'access_roles' => (string) json_encode($mode === 'roles' ? $accessRoles : []),
            'access_users' => (string) json_encode($mode === 'users' ? $accessUsers : []),
            'access_note' => $note,
            'token_ttl' => (int) $ttl,
            'refresh_ttl' => (int) $refreshDays * 86400,
        ];
        return [$data, $errors];
    }
}
