<?php
/**
 * ============================================================
 * tools/config_cli.php —— 独立配置库（data/config.db）管理命令
 * ============================================================
 * 说明：底层运行配置存放在本机独立 SQLite 库 data/config.db（与主数据库类型无关）。
 *       config/database.php 是固化的默认值文件，修改运行配置请使用本工具，不要改源码。
 *
 * 用法（须经 php-cli 运行）：
 *   ~/.local/bin/frankenphp php-cli tools/config_cli.php init             # 创建/补全配置库（含生成 app_key）
 *   ~/.local/bin/frankenphp php-cli tools/config_cli.php list             # 列出全部配置（敏感项打码）
 *   ~/.local/bin/frankenphp php-cli tools/config_cli.php get <key>        # 查看单项（显示完整值）
 *   ~/.local/bin/frankenphp php-cli tools/config_cli.php set <key> <value># 写入/更新单项
 *   ~/.local/bin/frankenphp php-cli tools/config_cli.php reset-key        # 重新生成应用密钥 app_key
 * 退出码：0 = 成功；1 = 失败 / 参数错误
 * ============================================================
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/helpers/config_store.php';

function cli_out(string $msg): void { fwrite(STDOUT, $msg . "\n"); }
function cli_err(string $msg): void { fwrite(STDERR, $msg . "\n"); }

function mask_value(string $key, string $value): string
{
    $sensitive = ['app_key', 'db_mysql_password'];
    if (in_array($key, $sensitive, true) && $value !== '') {
        if (strlen($value) <= 8) {
            return str_repeat('*', strlen($value));
        }
        return substr($value, 0, 4) . str_repeat('*', 8) . '(' . strlen($value) . '位)';
    }
    return $value;
}

$command = $argv[1] ?? '';
$store = ConfigStore::instance();

switch ($command) {
    case 'init':
        [$ok, $msg] = $store->init();
        cli_out(($ok ? '[OK] ' : '[FAIL] ') . $msg);
        cli_out('配置库: ' . $store->getPath());
        exit($ok ? 0 : 1);

    case 'list':
        cli_out('配置库: ' . $store->getPath() . ($store->isDegraded() ? '（降级模式）' : ''));
        foreach ($store->all() as $key => $value) {
            cli_out(sprintf('  %-20s = %s', $key, mask_value($key, (string)$value)));
        }
        exit(0);

    case 'get':
        $key = $argv[2] ?? '';
        if ($key === '') {
            cli_err('用法: config_cli.php get <key>');
            exit(1);
        }
        $value = $store->get($key);
        if ($value === null) {
            cli_err("配置项 '{$key}' 不存在且无默认值。");
            exit(1);
        }
        cli_out($value);
        exit(0);

    case 'set':
        $key = $argv[2] ?? '';
        $value = $argv[3] ?? null;
        if ($key === '' || $value === null) {
            cli_err('用法: config_cli.php set <key> <value>');
            exit(1);
        }
        if (!preg_match('/^[a-z0-9_]{1,64}$/', $key)) {
            cli_err("非法配置键 '{$key}'（仅允许小写字母、数字与下划线）。");
            exit(1);
        }
        if ($key === 'db_driver' && !in_array($value, ['sqlite', 'mysql'], true)) {
            cli_err("db_driver 仅允许 'sqlite' 或 'mysql'。");
            exit(1);
        }
        if (!array_key_exists($key, ConfigStore::defaultMap())) {
            cli_out("[提示] '{$key}' 不是内置配置项，将以扩展键写入。");
        }
        if (!$store->set($key, $value)) {
            cli_err("写入配置项 '{$key}' 失败，请检查 data/config.db 的权限与完整性。");
            exit(1);
        }
        cli_out("[OK] 已更新 {$key} = " . mask_value($key, $value));
        exit(0);

    case 'reset-key':
        if (!$store->regenerateAppKey()) {
            cli_err('重新生成 app_key 失败，请先执行 init 并检查配置库权限。');
            exit(1);
        }
        cli_out('[OK] 已重新生成 app_key = ' . mask_value('app_key', (string)$store->get('app_key')));
        exit(0);

    default:
        cli_out('独立配置库管理工具（data/config.db）');
        cli_out('可用命令: init | list | get <key> | set <key> <value> | reset-key');
        exit($command === '' ? 1 : 1);
}
