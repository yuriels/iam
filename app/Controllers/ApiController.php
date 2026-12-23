<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Auth;
use Iam\OAuthException;
use Iam\OAuthService;
use Iam\Rbac;

final class ApiController
{
    /**
     * GET /api/v1/me：登录会话或 Bearer 访问令牌均可访问。
     */
    public function me(): void
    {
        $token = bearer_token();
        if ($token !== null && $token !== '') {
            $row = OAuthService::findAccessToken($token);
            if (!$row) {
                header('WWW-Authenticate: Bearer realm="Origir IAM", error="invalid_token"');
                json_error('访问令牌无效、已过期或已被吊销。', 401);
            }
            try {
                $claims = OAuthService::userInfo($row);
            } catch (OAuthException $e) {
                header('WWW-Authenticate: Bearer realm="Origir IAM", error="invalid_token"');
                json_error($e->getMessage(), 401);
            }
            json_ok([
                'user' => $claims,
                'client_id' => (string) $row['oauth_client_id'],
                'scopes' => OAuthService::normalizeScopes((string) $row['scopes']),
                'expires_at' => (int) $row['expires_at'],
            ]);
        }

        if (Auth::check()) {
            $user = Auth::user();
            $uid = (int) $user['id'];
            $permissions = Rbac::isSuperAdmin($uid)
                ? array_map(static fn (array $r): string => (string) $r['slug'], \Iam\Database::fetchAll('SELECT slug FROM permissions ORDER BY slug'))
                : Rbac::userPermissionSlugs($uid);
            json_ok([
                'user' => [
                    'sub' => (string) $uid,
                    'preferred_username' => $user['username'],
                    'name' => user_display_name($user),
                    'email' => $user['email'],
                    'email_verified' => (bool) $user['email_verified'],
                    'picture' => $user['avatar'] !== '' ? rtrim(base_url(), '/') . '/uploads/' . $user['avatar'] : null,
                    'roles' => Rbac::userRoleSlugs($uid),
                    'permissions' => $permissions,
                ],
                'client_id' => 'iam_console',
                'scopes' => ['openid', 'profile', 'email', 'roles', 'permissions'],
            ]);
        }

        header('WWW-Authenticate: Bearer realm="Origir IAM"');
        json_error('未登录或未提供有效的访问令牌。', 401);
    }
}
