<?php
declare(strict_types=1);

namespace Iam;

final class Requirements
{
    public static function checks(): array
    {
        $https = is_https_request();

        $dirs = [];
        foreach ([
            'config' => CONFIG_PATH,
            'data' => DATA_PATH,
            'data/logs' => DATA_PATH . '/logs',
            'public/uploads' => PUBLIC_PATH . '/uploads',
        ] as $label => $dir) {
            $writable = is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir));
            $dirs[] = [
                'group' => '目录权限',
                'label' => $label . '/ 可写',
                'detail' => $dir,
                'ok' => $writable,
                'required' => true,
                'hint' => '请给该目录写权限（Linux 下通常为 chown 给 PHP 运行用户，或 chmod 755/775）。',
            ];
        }

        return [
            [
                'group' => '运行环境',
                'label' => 'PHP 8.2 或更高版本',
                'detail' => '当前 ' . PHP_VERSION,
                'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
                'required' => true,
                'hint' => '请在主机面板或 php-fpm 配置中切换到 PHP 8.2 / 8.3 / 8.4。',
            ],
            [
                'group' => '运行环境',
                'label' => 'PDO SQLite 扩展',
                'detail' => extension_loaded('pdo_sqlite') ? '已启用' : '未启用',
                'ok' => extension_loaded('pdo_sqlite'),
                'required' => true,
                'hint' => '用于保存用户、应用与令牌数据，安装 php-sqlite3 / pdo_sqlite 扩展即可。',
            ],
            [
                'group' => '运行环境',
                'label' => 'OpenSSL 扩展',
                'detail' => extension_loaded('openssl') ? '已启用' : '未启用',
                'ok' => extension_loaded('openssl') && function_exists('openssl_pkey_new'),
                'required' => true,
                'hint' => '用于生成 OIDC 签名密钥、签发 ID Token 与加密会话。',
            ],
            [
                'group' => '运行环境',
                'label' => 'Mbstring 扩展',
                'detail' => extension_loaded('mbstring') ? '已启用' : '未启用',
                'ok' => extension_loaded('mbstring'),
                'required' => true,
                'hint' => '用于正确处理中文昵称与字符长度。',
            ],
            [
                'group' => '推荐能力',
                'label' => 'GD 图像处理扩展（头像上传）',
                'detail' => extension_loaded('gd') ? '已启用' : '未启用，仍可运行，但无法上传头像',
                'ok' => extension_loaded('gd'),
                'required' => false,
                'hint' => '非必需。启用后支持上传并裁剪个人头像。',
            ],
            [
                'group' => '推荐能力',
                'label' => 'Fileinfo 扩展（头像类型校验）',
                'detail' => extension_loaded('fileinfo') ? '已启用' : '未启用',
                'ok' => extension_loaded('fileinfo'),
                'required' => false,
                'hint' => '非必需。与 GD 一起用于安全校验头像文件类型。',
            ],
            [
                'group' => '推荐能力',
                'label' => 'cURL 扩展',
                'detail' => function_exists('curl_init') ? '已启用' : '未启用，SDK 可改用 allow_url_fopen',
                'ok' => function_exists('curl_init'),
                'required' => false,
                'hint' => '非必需。用于 PHP SDK 与子站服务端通信；未启用时部分示例不可用。',
            ],
            [
                'group' => '推荐能力',
                'label' => 'ZipArchive 扩展（后台版本更新）',
                'detail' => class_exists('\ZipArchive') ? '已启用' : '未启用，后台版本更新不可用',
                'ok' => class_exists('\ZipArchive'),
                'required' => false,
                'hint' => '非必需。启用后可在管理台“版本更新”上传 ZIP 更新包或从 GitHub 同步更新。',
            ],
            [
                'group' => '安全',
                'label' => 'HTTPS',
                'detail' => $https ? '当前连接已加密' : '当前为 HTTP 连接',
                'ok' => $https,
                'required' => false,
                'hint' => '强烈建议为站点启用 HTTPS，登录密码、授权码与访问令牌才不会以明文传输。',
            ],
            ...$dirs,
        ];
    }

    public static function failures(array $checks): array
    {
        return array_values(array_filter($checks, static fn (array $c): bool => !$c['ok'] && $c['required']));
    }

    public static function hasFailures(): bool
    {
        return self::failures(self::checks()) !== [];
    }
}
