<?php
declare(strict_types=1);

namespace Iam\Controllers;

use Iam\Auth;
use Iam\OAuthService;

final class DocsController
{
    public function index(): void
    {
        render('docs/index', [
            'pageTitle' => '接入文档 · ' . setting('site_name', 'Origir IAM'),
            'metaDescription' => 'Origir IAM 统一身份中心接入指南、OAuth 2.0 / OIDC 端点与 SDK 用法',
            'siteName' => (string) setting('site_name', 'Origir IAM'),
            'siteDescription' => (string) setting('site_description', '用户信息与统一身份认证服务。'),
            'issuer' => base_url(),
            'discovery' => OAuthService::discovery(),
            'scopes' => OAuthService::SCOPE_LABELS,
            'demoUrl' => route_url('/demo'),
            'isLoggedIn' => Auth::check(),
            'homeUrl' => Auth::check() ? Auth::homeUrl() : null,
            'loginUrl' => route_url('/login'),
        ], 'layouts/public');
    }
}
