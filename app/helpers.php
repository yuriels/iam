<?php
declare(strict_types=1);

use Iam\Csrf;
use Iam\Settings;

function config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = CONFIG_PATH . '/config.php';
        $loaded = is_file($file) ? require $file : [];
        $config = is_array($loaded) ? $loaded : [];
    }
    if ($key === null) {
        return $config;
    }
    return array_key_exists($key, $config) ? $config[$key] : $default;
}

function is_installed(): bool
{
    return is_file(CONFIG_PATH . '/config.php') && is_file(CONFIG_PATH . '/install.lock');
}

function has_partial_install(): bool
{
    return is_file(CONFIG_PATH . '/config.php') && !is_file(CONFIG_PATH . '/install.lock');
}

function setting(string $key, mixed $default = null): mixed
{
    return Settings::get($key, $default);
}

function setting_on(string $key, bool $default = false): bool
{
    $value = setting($key, $default ? '1' : '0');
    return in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes'], true);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_base_path(): string
{
    if (is_installed()) {
        $base = (string) config('base_path', '');
        return $base === '/' ? '' : rtrim($base, '/');
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $slash = strrpos($script, '/');
    $dir = $slash === false ? '' : rtrim(substr($script, 0, $slash), '/');
    return $dir === '' ? '' : '/' . ltrim($dir, '/');
}

function base_url(): string
{
    if (is_installed()) {
        $url = trim((string) Settings::get('site_url', config('site_url', '')));
        if ($url !== '') {
            return rtrim($url, '/');
        }
    }
    return detect_site_url();
}

function detect_site_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';
    return $scheme . '://' . $host . app_base_path();
}

/**
 * 用给定的站点根地址拼接站内 URL（安装过程中也能使用）。
 */
function route_url_with_base(string $siteUrl, string $path, array $query = [], bool $pretty = true): string
{
    $siteUrl = rtrim($siteUrl, '/');
    $path = '/' . ltrim($path, '/');
    if ($pretty) {
        $url = $siteUrl . $path;
        if ($query) {
            $url .= '?' . http_build_query($query);
        }
        return $url;
    }
    $params = array_merge(['r' => $path], $query);
    return $siteUrl . '/index.php?' . http_build_query($params);
}

function route_url(string $path, array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    if (!is_installed()) {
        return install_url($path, $query);
    }
    return route_url_with_base(base_url(), $path, $query, !empty(config('pretty_urls')));
}

function install_url(string $path = '/install', array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    $params = array_merge(['r' => $path], $query);
    return app_base_path() . '/index.php?' . http_build_query($params);
}

function asset_url(string $path): string
{
    return app_base_path() . '/assets/' . ltrim($path, '/');
}

function avatar_url(?array $user): string
{
    $relative = is_array($user) ? (string) ($user['avatar'] ?? '') : '';
    if ($relative === '' || !preg_match('~^avatars/[A-Za-z0-9._-]+$~', $relative)) {
        return '';
    }
    return app_base_path() . '/uploads/' . $relative;
}

function avatar_html(array $user, string $extraClass = ''): string
{
    $classes = trim('avatar ' . $extraClass);
    $url = avatar_url($user);
    if ($url !== '') {
        return '<span class="' . e($classes) . ' avatar-has-image" aria-hidden="true"><img src="' . e($url) . '" alt="" loading="lazy" decoding="async"></span>';
    }
    $name = (string) ($user['display_name'] ?? '') !== '' ? (string) $user['display_name'] : (string) ($user['username'] ?? 'U');
    $initial = mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
    return '<span class="' . e($classes) . '" aria-hidden="true">' . e($initial) . '</span>';
}

function user_display_name(array $user): string
{
    $display = trim((string) ($user['display_name'] ?? ''));
    return $display !== '' ? $display : (string) ($user['username'] ?? '');
}

function redirect(string $url, int $status = 302): never
{
    header('Location: ' . $url, true, $status);
    exit;
}

function json_response(array $payload, int $status = 200, array $headers = []): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok(array $data = [], int $status = 200): never
{
    json_response(['ok' => true, 'data' => $data], $status);
}

function json_error(string $message, int $status = 400, array $extra = []): never
{
    json_response(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function request_wants_json(): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $requested = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    return str_contains($accept, 'application/json')
        || strtolower($requested) === 'xmlhttprequest'
        || str_contains($uri, '/api/');
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function pull_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($flashes) ? $flashes : [];
}

function format_bytes(int|float $bytes): string
{
    $bytes = max(0, (float) $bytes);
    if ($bytes < 1024) {
        return (int) $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $i = -1;
    do {
        $bytes /= 1024;
        $i++;
    } while ($bytes >= 1024 && $i < count($units) - 1);
    return ($bytes >= 100 ? number_format($bytes, 0) : number_format($bytes, 1)) . ' ' . $units[$i];
}

function format_datetime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('Y-m-d H:i', $ts) : $value;
}

function format_datetime_full(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('Y-m-d H:i:s', $ts) : $value;
}

function format_ts(?int $timestamp): string
{
    return $timestamp ? date('Y-m-d H:i', $timestamp) : '—';
}

function relative_time(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    if (!$ts) {
        return $value;
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return '刚刚';
    }
    if ($diff < 3600) {
        return intdiv($diff, 60) . ' 分钟前';
    }
    if ($diff < 86400) {
        return intdiv($diff, 3600) . ' 小时前';
    }
    if ($diff < 86400 * 30) {
        return intdiv($diff, 86400) . ' 天前';
    }
    return date('Y-m-d', $ts);
}

function csp_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

function send_security_headers(array $formActionOrigins = []): void
{
    $nonce = csp_nonce();
    $formAction = "'self'";
    foreach ($formActionOrigins as $origin) {
        $origin = trim((string) $origin);
        if ($origin !== '' && preg_match('~^https?://[A-Za-z0-9.\-:\[\]]+$~', $origin)) {
            $formAction .= ' ' . $origin;
        }
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-" . $nonce . "'; connect-src 'self'; font-src 'self'; form-action " . $formAction . "; frame-ancestors 'self'; base-uri 'self'");
}

function cookie_domain(): string
{
    if (!is_installed()) {
        return '';
    }
    $domain = trim((string) setting('cookie_domain', ''));
    if ($domain === '' || !preg_match('/^\.?[A-Za-z0-9.-]+$/', $domain)) {
        return '';
    }
    return $domain;
}

function is_https_request(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $path = is_installed() ? (app_base_path() ?: '/') : '/';
    session_name('iam_session');
    $params = [
        'lifetime' => 0,
        'path' => $path,
        'secure' => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
    $domain = cookie_domain();
    if ($domain !== '') {
        $params['domain'] = $domain;
    }
    session_set_cookie_params($params);
    session_start();
}

function icon(string $name, string $class = ''): string
{
    $cls = trim('icon ' . $class);
    return '<svg class="' . e($cls) . '" aria-hidden="true" focusable="false"><use href="#i-' . e($name) . '"></use></svg>';
}

function brand_mark(string $class = 'brand-mark'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 40 40" aria-hidden="true" focusable="false">'
        . '<rect width="40" height="40" rx="12" fill="#2B46F0"/>'
        . '<circle cx="20" cy="15" r="5.2" fill="none" stroke="#fff" stroke-width="2.8"/>'
        . '<path d="M10.5 30.5c1.6-5.2 5.2-8 9.5-8s7.9 2.8 9.5 8" fill="none" stroke="#fff" stroke-width="2.8" stroke-linecap="round"/>'
        . '<circle cx="30.5" cy="9.5" r="3.2" fill="#FFB21A"/>'
        . '</svg>';
}

function brand_html(string $class = 'brand', bool $showTag = true): string
{
    $name = is_installed() ? (string) setting('site_name', 'Origir IAM') : 'Origir IAM';
    $html = '<span class="' . e($class) . '">' . brand_mark()
        . '<span class="brand-text"><span class="brand-name">' . e($name) . '</span>';
    if ($showTag) {
        $html .= '<span class="brand-tag">统一身份中心</span>';
    }
    return $html . '</span></span>';
}

function partial(string $template, array $data = []): string
{
    $file = VIEW_PATH . '/' . $template . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('View not found: ' . $template);
    }
    extract($data, EXTR_SKIP);
    ob_start();
    require $file;
    return (string) ob_get_clean();
}

function render(string $template, array $data = [], ?string $layout = 'layouts/app'): void
{
    $content = partial($template, $data);
    if ($layout === null) {
        echo $content;
        return;
    }
    $vars = $data;
    $vars['content'] = $content;
    echo partial($layout, $vars);
}

function old(array $data, string $key, string $default = ''): string
{
    $value = $data[$key] ?? $default;
    return is_scalar($value) ? (string) $value : $default;
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function user_agent(): string
{
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

function authorization_header(): string
{
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
        if (!empty($_SERVER[$key]) && is_string($_SERVER[$key])) {
            return trim($_SERVER[$key]);
        }
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strtolower((string) $name) === 'authorization' && is_string($value)) {
                return trim($value);
            }
        }
    }
    return '';
}

/**
 * 提取 Bearer 令牌：返回 null 表示未携带，返回空字符串表示格式错误。
 */
function bearer_token(): ?string
{
    $header = authorization_header();
    if ($header === '') {
        return null;
    }
    if (preg_match('/^Bearer\s+([A-Za-z0-9._~+\/-]+=*)$/i', $header, $matches)) {
        return $matches[1];
    }
    return '';
}

function app_log(string $message, array $context = []): void
{
    $dir = DATA_PATH . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message;
    if ($context) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    @file_put_contents($dir . '/app.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function device_label(string $userAgent): string
{
    $ua = strtolower($userAgent);
    $browser = '未知浏览器';
    foreach ([
        'edg/' => 'Edge',
        'opr/' => 'Opera',
        'chrome/' => 'Chrome',
        'firefox/' => 'Firefox',
        'safari/' => 'Safari',
        'curl/' => 'cURL',
        'powershell/' => 'PowerShell',
        'python-requests/' => 'Python',
    ] as $needle => $label) {
        if (str_contains($ua, $needle)) {
            $browser = $label;
            break;
        }
    }
    $os = '未知系统';
    foreach ([
        'windows' => 'Windows',
        'android' => 'Android',
        'iphone' => 'iPhone',
        'ipad' => 'iPad',
        'mac os' => 'macOS',
        'linux' => 'Linux',
    ] as $needle => $label) {
        if (str_contains($ua, $needle)) {
            $os = $label;
            break;
        }
    }
    return $os . ' · ' . $browser;
}

/**
 * 将内部页面路径转换为可用于登录后跳转的站内地址。
 */
function internal_return_url(string $path, array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    return route_url($path, $query);
}
