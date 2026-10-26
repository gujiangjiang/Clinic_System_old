<?php
/**
 * ============================================================
 * tools/lint/php-lint.php —— PHP 语法检查辅助脚本
 * ============================================================
 * 说明：本机可能未安装 php CLI，借助 FrankenPHP 的 php-cli 执行本脚本，
 * 使用 PHP 内置 tokenizer 对项目全部 PHP 文件做语法校验（等价于 php -l）。
 *
 * 用法：
 *   ~/.local/bin/frankenphp php-cli tools/lint/php-lint.php
 *   php tools/lint/php-lint.php
 */

// 项目根目录（本文件位于 tools/lint/，上两级）
$ROOT = dirname(dirname(__DIR__));

// 递归收集 app、public、config、tools 目录下的全部 PHP 文件
$files = array();
foreach (array('app', 'public', 'config', 'tools') as $dir) {
    $path = $ROOT . '/' . $dir;
    if (!is_dir($path)) continue;
    $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
    foreach ($rii as $f) {
        if ($f->isFile() && $f->getExtension() === 'php') {
            $files[] = $f->getRealPath();
        }
    }
}
$files = array_unique(array_filter($files, 'is_file'));
sort($files);

$bad = 0;
foreach ($files as $f) {
    $code = file_get_contents($f);
    try {
        token_get_all($code, TOKEN_PARSE);
    } catch (Throwable $e) {
        echo 'Syntax error in ' . str_replace($ROOT . '/', '', $f) . ': ' . $e->getMessage() . "\n";
        $bad++;
    }
}

if ($bad === 0) {
    echo 'All PHP files OK (' . count($files) . " files)\n";
    exit(0);
}
echo "$bad file(s) with errors\n";
exit(1);
