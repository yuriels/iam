<?php
declare(strict_types=1);

namespace OrigirIam;

use RuntimeException;

/**
 * Origir IAM 轻量 PHP SDK —— 零依赖（cURL 或 allow_url_fopen 均可）。
 *
 * 用法：
 *   require __DIR__ . '/sdk/php/IamClient.php';
 *   $iam = new \OrigirIam\IamClient([
 *       'issuer'        => 'https://iam.example.com',
 *       'client_id'     => 'app_xxx',
 *       'client_secret' => 'ics_xxx',          // 公共客户端留空
 *       'redirect_uri'  => 'https://sub.example.com/auth/callback',
 *       'scopes'        => ['openid', 'profile', 'email', 'offline_access'],
 *   ]);
 */
final class IamClient
{
    public const VERSION = '1.0.0';

    /** @var array<string,mixed> */
    private array $config;

    /** @var array<string,string>|null */
    private ?array $discovered = null;

    /**
     * @param array<string,mixed> $config issuer、client_id、client_secret、redirect_uri、scopes、endpoints、timeout、http_client
     */
    public function __construct(array $config)
    {
        $issuer = rtrim((string) ($config['issuer'] ?? ''), '/');
        if ($issuer === '' || !preg_match('~^https?://~i', $issuer)) {
            throw new IamException('缺少有效的 issuer（例如 https://iam.example.com）。', 'invalid_config');
        }
        $this->config = array_merge([
            'issuer' => $issuer,
            'client_id' => '',
            'client_secret' => '',
            'redirect_uri' => '',
            'scopes' => ['openid', 'profile', 'email'],
            'endpoints' => [],
            'timeout' => 15,
            'http_client' => null,
        ], $config);
        $this->config['issuer'] = $issuer;
    }

    /**
     * 生成随机 state（防 CSRF）。
     */
    public function generateState(int $bytes = 24): string
    {
        return self::base64url(random_bytes($bytes));
    }

    /**
     * 生成 PKCE code_verifier 与 S256 code_challenge。
     *
     * @return array{code_verifier:string,code_challenge:string,code_challenge_method:string}
     */
    public function generatePkce(): array
    {
        $verifier = self::base64url(random_bytes(48));
        return [
            'code_verifier' => $verifier,
            'code_challenge' => self::base64url(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
        ];
    }

    /**
     * 生成授权请求：保存返回的 state、nonce、code_verifier 到会话，然后跳转 url。
     *
     * @param array<string,string> $extra 额外授权参数，例如 prompt、login_hint
     * @return array{url:string,state:string,nonce:string,code_verifier:string,code_challenge:string}
     */
    public function createAuthorizationRequest(array $extra = []): array
    {
        $state = $extra['state'] ?? $this->generateState();
        $nonce = $extra['nonce'] ?? self::base64url(random_bytes(24));
        $pkce = $this->generatePkce();
        unset($extra['state'], $extra['nonce']);

        $params = array_merge([
            'response_type' => 'code',
            'client_id' => (string) $this->config['client_id'],
            'redirect_uri' => (string) $this->config['redirect_uri'],
            'scope' => implode(' ', (array) $this->config['scopes']),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $pkce['code_challenge'],
            'code_challenge_method' => 'S256',
        ], $extra);

        return [
            'url' => $this->endpoint('authorization_endpoint') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986),
            'state' => $state,
            'nonce' => $nonce,
            'code_verifier' => $pkce['code_verifier'],
            'code_challenge' => $pkce['code_challenge'],
        ];
    }

    /**
     * 校验回调 state 是否一致。
     */
    public function verifyState(string $expected, string $actual): bool
    {
        return $expected !== '' && $actual !== '' && hash_equals($expected, $actual);
    }

    /**
     * 授权码换取令牌。公共客户端必须传 code_verifier。
     *
     * @param array<string,string> $extra
     * @return array<string,mixed> 包含 access_token、token_type、expires_in、id_token?、refresh_token?、scope
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null, array $extra = []): array
    {
        if ($code === '') {
            throw new IamException('缺少授权码 code。', 'invalid_request');
        }
        $params = array_merge([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => (string) $this->config['redirect_uri'],
        ], $extra);
        if ($codeVerifier !== null && $codeVerifier !== '') {
            $params['code_verifier'] = $codeVerifier;
        }
        return $this->tokenRequest($params);
    }

    /**
     * 使用刷新令牌轮换新的令牌对（旧刷新令牌立即失效）。
     *
     * @return array<string,mixed>
     */
    public function refresh(string $refreshToken, ?string $scope = null): array
    {
        if ($refreshToken === '') {
            throw new IamException('缺少 refresh_token。', 'invalid_request');
        }
        $params = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ];
        if ($scope !== null && $scope !== '') {
            $params['scope'] = $scope;
        }
        return $this->tokenRequest($params);
    }

    /**
     * 客户端凭据模式（仅机密客户端，且不能包含 openid / offline_access）。
     *
     * @return array<string,mixed>
     */
    public function clientCredentials(?string $scope = null): array
    {
        if ((string) $this->config['client_secret'] === '') {
            throw new IamException('client_credentials 需要 client_secret。', 'invalid_config');
        }
        $params = ['grant_type' => 'client_credentials'];
        if ($scope !== null && $scope !== '') {
            $params['scope'] = $scope;
        }
        return $this->tokenRequest($params);
    }

    /**
     * 读取当前用户声明（sub、name、email、roles、permissions 等）。
     *
     * @return array<string,mixed>
     */
    public function userInfo(string $accessToken): array
    {
        if ($accessToken === '') {
            throw new IamException('缺少 access_token。', 'invalid_request');
        }
        $response = $this->http('GET', $this->endpoint('userinfo_endpoint'), [
            'Authorization' => 'Bearer ' . $accessToken,
            'Accept' => 'application/json',
        ]);
        return $this->decodeJsonResponse($response, 'userinfo');
    }

    /**
     * 令牌内省（需要应用凭据）。
     *
     * @return array<string,mixed>
     */
    public function introspect(string $token, ?string $tokenTypeHint = null): array
    {
        $params = ['token' => $token];
        if ($tokenTypeHint !== null && $tokenTypeHint !== '') {
            $params['token_type_hint'] = $tokenTypeHint;
        }
        $response = $this->httpForm($this->endpoint('introspection_endpoint'), $params, $this->clientAuthHeaders());
        return $this->decodeJsonResponse($response, 'introspection');
    }

    /**
     * 吊销访问令牌或刷新令牌（撤销刷新令牌会吊销同一令牌家族）。
     */
    public function revoke(string $token, ?string $tokenTypeHint = null): void
    {
        $params = ['token' => $token];
        if ($tokenTypeHint !== null && $tokenTypeHint !== '') {
            $params['token_type_hint'] = $tokenTypeHint;
        }
        $response = $this->httpForm($this->endpoint('revocation_endpoint'), $params, $this->clientAuthHeaders());
        if ($response['status'] >= 400) {
            $this->throwFromResponse($response, 'revocation');
        }
    }

    /**
     * 生成单点退出地址；post_logout_redirect_uri 必须登记在该应用的回调地址中。
     */
    public function logoutUrl(?string $postLogoutRedirectUri = null, ?string $state = null, ?string $idTokenHint = null): string
    {
        $params = ['client_id' => (string) $this->config['client_id']];
        if ($postLogoutRedirectUri !== null && $postLogoutRedirectUri !== '') {
            $params['post_logout_redirect_uri'] = $postLogoutRedirectUri;
        }
        if ($state !== null && $state !== '') {
            $params['state'] = $state;
        }
        if ($idTokenHint !== null && $idTokenHint !== '') {
            $params['id_token_hint'] = $idTokenHint;
        }
        return $this->endpoint('end_session_endpoint') . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * 读取 OIDC Discovery 文档（结果会缓存）。
     *
     * @return array<string,mixed>
     */
    public function discovery(bool $refresh = false): array
    {
        if ($refresh) {
            $this->discovered = null;
        }
        if ($this->discovered === null) {
            $url = (string) $this->config['issuer'] . '/.well-known/openid-configuration';
            $response = $this->http('GET', $url, ['Accept' => 'application/json']);
            $data = $this->decodeJsonResponse($response, 'discovery');
            $endpoints = [];
            foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri', 'revocation_endpoint', 'introspection_endpoint', 'end_session_endpoint'] as $key) {
                if (!empty($data[$key])) {
                    $endpoints[$key] = (string) $data[$key];
                }
            }
            $this->discovered = $endpoints;
        }
        return $this->discovered;
    }

    /**
     * 校验 ID Token 的签名与基本声明（RS256，基于 JWKS）。
     * 返回解码后的声明数组；校验失败抛出 IamException。
     *
     * @return array<string,mixed>
     */
    public function verifyIdToken(string $idToken, ?string $expectedNonce = null): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new IamException('ID Token 格式不正确。', 'invalid_token');
        }
        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $header = json_decode(self::base64urlDecode($headerB64), true);
        $claims = json_decode(self::base64urlDecode($payloadB64), true);
        if (!is_array($header) || !is_array($claims)) {
            throw new IamException('ID Token 无法解析。', 'invalid_token');
        }
        if (($header['alg'] ?? '') !== 'RS256') {
            throw new IamException('仅支持 RS256 签名的 ID Token。', 'invalid_token');
        }

        $jwks = $this->decodeJsonResponse($this->http('GET', $this->endpoint('jwks_uri'), ['Accept' => 'application/json']), 'jwks');
        $keys = $jwks['keys'] ?? [];
        $jwk = null;
        foreach ((array) $keys as $key) {
            if (is_array($key) && (!isset($header['kid']) || ($key['kid'] ?? '') === $header['kid'])) {
                $jwk = $key;
                break;
            }
        }
        if ($jwk === null || empty($jwk['n']) || empty($jwk['e'])) {
            throw new IamException('找不到匹配的签名公钥（kid）。', 'invalid_token');
        }
        $pem = self::rsaPublicKeyToPem((string) $jwk['n'], (string) $jwk['e']);
        $signature = self::base64urlDecode($signatureB64);
        $ok = openssl_verify($headerB64 . '.' . $payloadB64, $signature, $pem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new IamException('ID Token 签名校验失败。', 'invalid_token');
        }

        $now = time();
        $issuer = (string) $this->config['issuer'];
        if (($claims['iss'] ?? '') !== $issuer) {
            throw new IamException('ID Token 的 iss 与配置不一致。', 'invalid_token');
        }
        $aud = $claims['aud'] ?? [];
        $audList = is_array($aud) ? $aud : [$aud];
        if (!in_array((string) $this->config['client_id'], array_map('strval', $audList), true)) {
            throw new IamException('ID Token 的 aud 与 client_id 不匹配。', 'invalid_token');
        }
        if (isset($claims['exp']) && (int) $claims['exp'] + 60 < $now) {
            throw new IamException('ID Token 已过期。', 'invalid_token');
        }
        if (isset($claims['nbf']) && (int) $claims['nbf'] - 60 > $now) {
            throw new IamException('ID Token 尚未生效。', 'invalid_token');
        }
        if ($expectedNonce !== null && $expectedNonce !== '' && !hash_equals($expectedNonce, (string) ($claims['nonce'] ?? ''))) {
            throw new IamException('ID Token 的 nonce 校验失败。', 'invalid_token');
        }
        return $claims;
    }

    /**
     * 解码 JWT 载荷（不校验签名，仅用于调试）。
     *
     * @return array<string,mixed>
     */
    public static function decodeJwtPayload(string $jwt): array
    {
        $parts = explode('.', $jwt);
        $data = isset($parts[1]) ? json_decode(self::base64urlDecode($parts[1]), true) : null;
        return is_array($data) ? $data : [];
    }

    public static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64urlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }

    /**
     * 读取端点地址：优先使用构造时传入的 endpoints，否则按 Discovery 获取。
     */
    public function endpoint(string $name): string
    {
        $custom = $this->config['endpoints'] ?? [];
        if (is_array($custom) && !empty($custom[$name])) {
            return (string) $custom[$name];
        }
        if ($this->discovered === null) {
            $this->discovery();
        }
        $value = $this->discovered[$name] ?? '';
        if ($value === '') {
            throw new IamException('无法解析端点：' . $name, 'invalid_config');
        }
        return $value;
    }

    /**
     * @param array<string,string> $params
     * @return array<string,mixed>
     */
    private function tokenRequest(array $params): array
    {
        $response = $this->httpForm($this->endpoint('token_endpoint'), $params, $this->clientAuthHeaders());
        return $this->decodeJsonResponse($response, 'token');
    }

    /**
     * @return array<string,string>
     */
    private function clientAuthHeaders(): array
    {
        return ['Accept' => 'application/json'];
    }

    /**
     * @param array<string,mixed> $params
     * @param array<string,string> $headers
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    private function httpForm(string $url, array $params, array $headers): array
    {
        $clientId = (string) $this->config['client_id'];
        $secret = (string) $this->config['client_secret'];
        if ($clientId !== '') {
            if ($secret !== '') {
                // 机密客户端：client_secret_post；公共客户端仅提交 client_id。
                $params['client_id'] = $clientId;
                $params['client_secret'] = $secret;
            } else {
                $params['client_id'] = $clientId;
            }
        }
        $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        $headers['Accept'] = 'application/json';
        return $this->http('POST', $url, $headers, http_build_query($params));
    }

    /**
     * @param array<string,string> $headers
     * @return array{status:int,headers:array<string,string>,body:string}
     */
    private function http(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        $timeout = (int) $this->config['timeout'];
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        $headerLines[] = 'User-Agent: Origir-Iam-PHP-SDK/' . self::VERSION;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new IamException('无法初始化 HTTP 请求。', 'http_error');
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headerLines,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new IamException('请求 IAM 失败：' . $error, 'http_error');
            }
            return ['status' => $status, 'headers' => [], 'body' => (string) $raw];
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headerLines),
                'content' => $body ?? '',
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);
        $raw = @file_get_contents($url, false, $context);
        if ($raw === false) {
            throw new IamException('请求 IAM 失败，请检查网络或 allow_url_fopen 设置。', 'http_error');
        }
        $status = 0;
        $responseHeaders = $http_response_header ?? [];
        if (isset($responseHeaders[0]) && preg_match('~\s(\d{3})\s~', $responseHeaders[0] . ' ', $m)) {
            $status = (int) $m[1];
        }
        return ['status' => $status, 'headers' => [], 'body' => (string) $raw];
    }

    /**
     * @param array{status:int,headers:array<string,string>,body:string} $response
     * @return array<string,mixed>
     */
    private function decodeJsonResponse(array $response, string $context): array
    {
        $data = json_decode($response['body'], true);
        if ($response['status'] >= 400) {
            $this->throwFromResponse($response, $context, is_array($data) ? $data : []);
        }
        if (!is_array($data)) {
            throw new IamException('IAM 返回了无法解析的响应（' . $context . '）。', 'invalid_response', $response['status']);
        }
        return $data;
    }

    /**
     * @param array{status:int,headers:array<string,string>,body:string} $response
     * @param array<string,mixed>|null $data
     */
    private function throwFromResponse(array $response, string $context, ?array $data = null): never
    {
        if ($data === null) {
            $decoded = json_decode($response['body'], true);
            $data = is_array($decoded) ? $decoded : [];
        }
        $error = (string) ($data['error'] ?? 'http_error');
        $description = (string) ($data['error_description'] ?? ('IAM 请求失败（HTTP ' . $response['status'] . '）'));
        throw new IamException($description, $error, $response['status']);
    }

    private static function rsaPublicKeyToPem(string $n, string $e): string
    {
        $modulus = self::base64urlDecode($n);
        $exponent = self::base64urlDecode($e);

        $intModulus = self::derInteger($modulus);
        $intExponent = self::derInteger($exponent);
        $rsaPublicKey = "\x30" . self::derLength(strlen($intModulus) + strlen($intExponent)) . $intModulus . $intExponent;
        $bitString = "\x03" . self::derLength(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $algorithmId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $subjectPublicKeyInfo = "\x30" . self::derLength(strlen($algorithmId) + strlen($bitString)) . $algorithmId . $bitString;

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . self::derLength(strlen($bytes)) . $bytes;
    }

    private static function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $encoded = ltrim(pack('N', $length), "\x00");
        return chr(0x80 | strlen($encoded)) . $encoded;
    }
}

/**
 * IAM SDK 异常，携带 OAuth 错误码与 HTTP 状态码。
 */
class IamException extends RuntimeException
{
    private string $oauthError;
    private int $httpStatus;

    public function __construct(string $message, string $oauthError = 'iam_error', int $httpStatus = 0)
    {
        parent::__construct($message, $httpStatus);
        $this->oauthError = $oauthError;
        $this->httpStatus = $httpStatus;
    }

    public function getOAuthError(): string
    {
        return $this->oauthError;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
