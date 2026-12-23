<?php
declare(strict_types=1);

namespace Iam;

use RuntimeException;

/**
 * OIDC 签名密钥（RS256）。私钥只保存在 config/ 下，公钥以 JWKS 形式对外公开。
 */
final class OidcKeys
{
    public static function privatePath(): string
    {
        return self::resolve((string) config('oidc_private_key', 'config/keys/private.pem'));
    }

    public static function publicPath(): string
    {
        return self::resolve((string) config('oidc_public_key', 'config/keys/public.pem'));
    }

    private static function resolve(string $path): string
    {
        return str_starts_with($path, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $path)
            ? $path
            : ROOT_PATH . '/' . $path;
    }

    /**
     * 把一对 RSA 密钥生成到指定目录，供安装器暂存后整体提交。
     */
    public static function generateInto(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建密钥目录：' . $dir);
        }
        $cnf = self::opensslConfig();
        $options = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        if ($cnf !== null) {
            $options['config'] = $cnf;
        }
        $key = openssl_pkey_new($options);
        if ($key === false) {
            $messages = [];
            while ($e = openssl_error_string()) {
                $messages[] = $e;
            }
            throw new RuntimeException('无法生成 OIDC 签名密钥：' . implode('; ', array_slice($messages, 0, 3)));
        }
        $privatePem = '';
        if (!openssl_pkey_export($key, $privatePem, null, $cnf !== null ? ['config' => $cnf] : [])) {
            throw new RuntimeException('无法导出 OIDC 私钥。');
        }
        $details = openssl_pkey_get_details($key);
        $publicPem = is_array($details) ? (string) ($details['key'] ?? '') : '';
        if ($publicPem === '') {
            throw new RuntimeException('无法导出 OIDC 公钥。');
        }
        if (@file_put_contents($dir . '/private.pem', $privatePem, LOCK_EX) === false) {
            throw new RuntimeException('无法写入 OIDC 私钥文件。');
        }
        @chmod($dir . '/private.pem', 0600);
        if (@file_put_contents($dir . '/public.pem', $publicPem, LOCK_EX) === false) {
            throw new RuntimeException('无法写入 OIDC 公钥文件。');
        }
        @chmod($dir . '/public.pem', 0644);

        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        }
    }

    private static function opensslConfig(): ?string
    {
        $candidates = [];
        $env = getenv('OPENSSL_CONF');
        if (is_string($env) && $env !== '') {
            $candidates[] = $env;
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            $candidates[] = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
            $candidates[] = dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf';
        }
        foreach ($candidates as $file) {
            if (is_file($file)) {
                return $file;
            }
        }
        return null;
    }

    public static function sign(string $data): string
    {
        $private = @openssl_pkey_get_private((string) @file_get_contents(self::privatePath()));
        if ($private === false) {
            throw new RuntimeException('OIDC 私钥不可用，请检查 config/keys/ 是否完整。');
        }
        $signature = '';
        if (!openssl_sign($data, $signature, $private, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('ID Token 签名失败。');
        }
        return $signature;
    }

    public static function kid(): string
    {
        $public = (string) @file_get_contents(self::publicPath());
        return self::base64url(substr(hash('sha256', $public, true), 0, 12));
    }

    public static function jwks(): array
    {
        $public = @file_get_contents(self::publicPath());
        $key = $public !== false ? @openssl_pkey_get_public($public) : false;
        $details = $key !== false ? openssl_pkey_get_details($key) : false;
        if (!is_array($details) || !isset($details['rsa']['n'], $details['rsa']['e'])) {
            throw new RuntimeException('OIDC 公钥不可用，请检查 config/keys/ 是否完整。');
        }
        return [
            'keys' => [[
                'kty' => 'RSA',
                'use' => 'sig',
                'alg' => 'RS256',
                'kid' => self::kid(),
                'n' => self::base64url($details['rsa']['n']),
                'e' => self::base64url($details['rsa']['e']),
            ]],
        ];
    }

    public static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
