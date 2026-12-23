<?php
declare(strict_types=1);

/**
 * 生成干净的发布包（不包含本地配置、数据库、密钥、上传文件与日志）。
 *
 * 用法：
 *   php iam/dev/package.php [输出目录]
 * 默认输出到 iam/dist/iam-<version>.zip
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "仅限命令行运行。\n");
    exit(1);
}

$root = dirname(__DIR__);
$version = '1.0.0';
$bootstrap = (string) file_get_contents($root . '/app/bootstrap.php');
if (preg_match("/IAM_VERSION',\s*'([^']+)'/", $bootstrap, $m)) {
    $version = $m[1];
}
$outDir = $argv[1] ?? ($root . '/dist');
if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
    fwrite(STDERR, "无法创建输出目录：{$outDir}\n");
    exit(1);
}
$outFile = rtrim($outDir, '/\\') . '/iam-' . $version . '.zip';
if (is_file($outFile)) {
    unlink($outFile);
}

$excludeDirs = ['.git', '.idea', '.vscode', 'dist', 'node_modules', 'vendor'];
$excludeFiles = [
    'config/config.php',
    'config/install.lock',
    '.gitignore',
    'public/assets/app.css.map',
];
$excludePrefixes = [
    'config/.config-',
    'config/.keys-',
    'data/',
    'public/uploads/avatars/',
    'config/keys/',
];
// 需要保留的目录占位与示例文件
$keep = [
    'data/logs/.gitkeep',
    'data/.gitkeep',
    'config/keys/.gitkeep',
    'config/keys/.htaccess',
    'public/uploads/avatars/.gitkeep',
    'public/uploads/index.html',
];

$zip = new ZipArchive();
if ($zip->open($outFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "无法创建压缩包：{$outFile}\n");
    exit(1);
}

$rootPrefix = 'iam/';
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
$count = 0;
foreach ($iterator as $item) {
    /** @var SplFileInfo $item */
    $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($root) + 1));
    if ($item->isDir()) {
        continue;
    }
    foreach ($excludeDirs as $dir) {
        if (str_starts_with($relative, $dir . '/')) {
            continue 2;
        }
    }
    if (in_array($relative, $excludeFiles, true)) {
        continue;
    }
    if (str_ends_with($relative, '.pem') || str_ends_with($relative, '.sqlite') || str_ends_with($relative, '.sqlite-wal') || str_ends_with($relative, '.sqlite-shm') || str_ends_with($relative, '.sqlite-journal')) {
        continue;
    }
    $skip = false;
    foreach ($excludePrefixes as $prefix) {
        if (str_starts_with($relative, $prefix)) {
            $skip = !in_array($relative, $keep, true);
            break;
        }
    }
    if ($skip) {
        continue;
    }
    $zip->addFile($item->getPathname(), $rootPrefix . $relative);
    $count++;
}

// 确保空目录结构在解压后存在
foreach (['config/keys', 'data/logs', 'public/uploads/avatars'] as $dir) {
    $zip->addEmptyDir($rootPrefix . $dir);
}

$zip->close();
printf("已生成发布包：%s（%d 个文件，%.1f KB）\n", $outFile, $count, filesize($outFile) / 1024);
