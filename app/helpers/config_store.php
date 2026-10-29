<?php
// 文件路径: app/helpers/config_store.php
// 描述: 独立配置库（ConfigStore）—— 底层运行配置（数据库驱动/连接凭据、应用密钥等）
//       统一存放在本机独立的 SQLite 数据库 data/config.db 中，与主数据库（SQLite/MySQL）完全解耦。
//
// 设计约定（重要）:
//   1. config/database.php 视为「固化的源代码」，其中的常量是【缺省值/出厂默认配置】；
//   2. 运行期的实际配置以 data/config.db 为准（存在即优先），缺省键回退到 database.php 常量；
//   3. config.db 永远是 SQLite（与主库类型无关），删除它仅会恢复默认配置，不影响主业务数据；
//   4. 打开 config.db 前必须校验 SQLite 魔数头，损坏文件自动备份为 config.db.corrupt.<时间戳> 并降级为默认配置，绝不抛 500；
//   5. 修改配置请使用工具：`~/.local/bin/frankenphp php-cli tools/config_cli.php set <key> <value>`。

require_once __DIR__ . '/../../config/database.php';

class ConfigStore
{
    /** SQLite 文件魔数（16 字节） */
    private const MAGIC_HEADER = "SQLite format 3\x00";

    private static ?ConfigStore $instance = null;

    private string $path;
    private ?PDO $pdo = null;
    private bool $degraded = false; // 配置库不可用（损坏/无写权限）时降级为「仅读默认值」
    private static ?array $cache = null;

    public function __construct(string $path)
    {
        $this->path = $path;
    }

    public static function instance(): ConfigStore
    {
        if (self::$instance === null) {
            self::$instance = new self(defined('APP_CONFIG_DB_FILE_PATH') ? APP_CONFIG_DB_FILE_PATH : PROJECT_ROOT . '/data/config.db');
        }
        return self::$instance;
    }

    /**
     * 出厂默认配置映射（键 => 来自 config/database.php 的常量值）。
     * 新增底层配置项时在此登记默认来源。
     */
    public static function defaultMap(): array
    {
        return [
            'db_driver'        => defined('DB_DRIVER') ? DB_DRIVER : 'sqlite',
            'db_mysql_host'    => defined('MYSQL_HOST') ? MYSQL_HOST : '127.0.0.1',
            'db_mysql_port'    => defined('MYSQL_PORT') ? MYSQL_PORT : '3306',
            'db_mysql_dbname'  => defined('MYSQL_DBNAME') ? MYSQL_DBNAME : 'his_clinic',
            'db_mysql_user'    => defined('MYSQL_USER') ? MYSQL_USER : 'root',
            'db_mysql_password'=> defined('MYSQL_PASSWORD') ? MYSQL_PASSWORD : '',
            'db_mysql_charset' => defined('MYSQL_CHARSET') ? MYSQL_CHARSET : 'utf8mb4',
            // 应用密钥（用于未来对接住院系统时的 API 凭据加密等），由 CLI init 生成
            'app_key'          => '',
        ];
    }

    /**
     * 读取配置项：优先 config.db，缺失时回退默认值。
     * 任何打开/查询异常均降级为默认值，保证主流程不受影响。
     */
    public function get(string $key, ?string $default = null): ?string
    {
        if ($default === null) {
            $default = self::defaultMap()[$key] ?? null;
        }
        $pdo = $this->open();
        if ($pdo === null) {
            return $default;
        }
        try {
            if (self::$cache !== null && array_key_exists($key, self::$cache)) {
                $value = self::$cache[$key];
            } else {
                $stmt = $pdo->prepare("SELECT value FROM config WHERE key = ?");
                $stmt->execute([$key]);
                $value = $stmt->fetchColumn();
                $value = ($value === false) ? null : (string)$value;
                self::$cache[$key] = $value;
            }
            return ($value === null || $value === '') ? $default : $value;
        } catch (PDOException $e) {
            error_log("ConfigStore 读取配置失败 ({$key})，回退默认值: " . $e->getMessage());
            return $default;
        }
    }

    /** 写入/更新配置项（自动建库建表）。 */
    public function set(string $key, string $value): bool
    {
        $pdo = $this->open(true);
        if ($pdo === null) {
            return false;
        }
        try {
            $stmt = $pdo->prepare("INSERT INTO config (key, value, updated_at) VALUES (:key, :value, CURRENT_TIMESTAMP)
                                   ON CONFLICT(key) DO UPDATE SET value = :value, updated_at = CURRENT_TIMESTAMP");
            $ok = $stmt->execute([':key' => $key, ':value' => $value]);
            if (self::$cache !== null) {
                self::$cache[$key] = $value;
            }
            return $ok;
        } catch (PDOException $e) {
            error_log("ConfigStore 写入配置失败 ({$key}): " . $e->getMessage());
            return false;
        }
    }

    /** 读取全部配置项（含默认值合并后的快照）。 */
    public function all(): array
    {
        $snapshot = self::defaultMap();
        $pdo = $this->open();
        if ($pdo === null) {
            return $snapshot;
        }
        try {
            foreach ($pdo->query("SELECT key, value FROM config") as $row) {
                if (array_key_exists($row['key'], $snapshot)) {
                    $snapshot[$row['key']] = (string)$row['value'];
                } else {
                    $snapshot[$row['key']] = (string)$row['value']; // 允许扩展键
                }
            }
        } catch (PDOException $e) {
            error_log("ConfigStore 读取全部配置失败: " . $e->getMessage());
        }
        return $snapshot;
    }

    /**
     * 初始化/补全配置库：创建文件与表结构，将缺失键以默认值补齐；
     * 若 app_key 为空则自动生成（64 位十六进制随机密钥）。
     * @return array{0:bool,1:string} [是否成功, 说明信息]
     */
    public function init(): array
    {
        $pdo = $this->open(true);
        if ($pdo === null) {
            return [false, "无法创建或打开配置库: {$this->path}"];
        }
        $seeded = [];
        try {
            foreach (self::defaultMap() as $key => $default_value) {
                $stmt = $pdo->prepare("SELECT value FROM config WHERE key = ?");
                $stmt->execute([$key]);
                $existing = $stmt->fetchColumn();
                if ($existing === false || $existing === '' || $existing === null) {
                    $value = $default_value;
                    if ($key === 'app_key' && $value === '') {
                        $value = bin2hex(random_bytes(32));
                    }
                    if ($value !== '') {
                        $this->set($key, (string)$value);
                        $seeded[] = $key;
                    }
                }
            }
            return [true, $seeded ? ('已补全配置项: ' . implode(', ', $seeded)) : '配置库已是最新，无需要补全的项'];
        } catch (Exception $e) {
            error_log("ConfigStore 初始化失败: " . $e->getMessage());
            return [false, "配置库初始化失败: " . $e->getMessage()];
        }
    }

    /** 重新生成应用密钥。 */
    public function regenerateAppKey(): bool
    {
        return $this->set('app_key', bin2hex(random_bytes(32)));
    }

    public function isDegraded(): bool
    {
        return $this->degraded;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * 打开（必要时创建）配置库连接。返回 null 表示不可用（降级为默认值模式）。
     */
    private function open(bool $allow_create = false): ?PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        if ($this->degraded) {
            return null;
        }

        $exists = is_file($this->path);
        if ($exists && !$this->hasValidMagicHeader()) {
            // 损坏文件：备份并降级，绝不抛 500
            $backup = $this->path . '.corrupt.' . date('YmdHis');
            @rename($this->path, $backup);
            error_log("ConfigStore: 检测到损坏的配置库文件，已备份为 {$backup}，本次降级使用默认配置。");
            if (!$allow_create) {
                $this->degraded = true;
                return null;
            }
        }

        if (!$exists && !$allow_create) {
            return null; // 未创建过配置库：静默回退默认值（不产生副作用）
        }

        try {
            $dir = dirname($this->path);
            if (!is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $pdo = new PDO('sqlite:' . $this->path, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->exec('PRAGMA busy_timeout = 3000;');
            $pdo->exec("CREATE TABLE IF NOT EXISTS config (
                            key TEXT PRIMARY KEY NOT NULL,
                            value TEXT,
                            updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                        );");
            $this->pdo = $pdo;
            self::$cache = self::$cache ?? [];
            return $this->pdo;
        } catch (Exception $e) {
            error_log("ConfigStore: 无法打开配置库 {$this->path}，降级使用默认配置: " . $e->getMessage());
            $this->degraded = true;
            return null;
        }
    }

    /** 校验 SQLite 魔数头（16 字节）。 */
    private function hasValidMagicHeader(): bool
    {
        $fh = @fopen($this->path, 'rb');
        if ($fh === false) {
            return false;
        }
        $header = fread($fh, 16);
        fclose($fh);
        return $header === self::MAGIC_HEADER;
    }
}

/**
 * 便捷函数：读取底层配置项（config.db 优先，回退 database.php 默认值）。
 */
function app_config(string $key, ?string $default = null): ?string
{
    return ConfigStore::instance()->get($key, $default);
}

/**
 * 便捷函数：读取应用密钥（未配置时返回空字符串）。
 */
function app_key(): string
{
    return (string)(app_config('app_key') ?? '');
}
