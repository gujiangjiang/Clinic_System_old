<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和辅助函数 (V3 - 迁移执行器已分离)
// 【本次优化修复】: 
// - 增加了在MySQL连接后，立即查询数据库中的'timezone'设置的功能。
// - 使用查询到的时区来动态设置当前PHP脚本和MySQL会话的时区。
// - 这确保了整个应用程序（PHP和DB）都使用管理员在后台设定的同一个时区，
//   从而根本上解决了所有潜在的时间计算不一致问题。

require_once __DIR__ . '/../../config/database.php';
// 引入独立配置库（底层配置：驱动/凭据/密钥，config.db 优先，回退 database.php 默认值）
require_once __DIR__ . '/config_store.php';
// 引入分离出的迁移执行器
require_once __DIR__ . '/../database/migration_runner.php';

/**
 * [错误分类助手] 判断是否为唯一约束冲突（同时兼容 SQLite 与 MySQL 的错误文案）。
 */
function is_db_unique_violation(PDOException $e): bool {
    if ($e->getCode() != 23000) return false;
    $msg = strtolower($e->getMessage());
    return strpos($msg, 'unique constraint failed') !== false   // SQLite
        || strpos($msg, 'duplicate entry') !== false;           // MySQL
}

/**
 * [错误分类助手] 判断是否为外键约束冲突（同时兼容 SQLite 与 MySQL）。
 */
function is_db_fk_violation(PDOException $e): bool {
    if ($e->getCode() != 23000) return false;
    $msg = strtolower($e->getMessage());
    return strpos($msg, 'foreign key constraint failed') !== false  // SQLite
        || strpos($msg, 'foreign key constraint fails') !== false;  // MySQL
}

/**
 * [错误分类助手] 判断是否为 CHECK 约束冲突（同时兼容 SQLite 与 MySQL）。
 */
function is_db_check_violation(PDOException $e): bool {
    if ($e->getCode() != 23000) return false;
    return strpos(strtolower($e->getMessage()), 'check constraint') !== false;
}

/**
 * 获取主数据库的PDO连接实例
 *
 * 这是整个应用程序获取数据库连接的唯一入口。
 * 它会根据 config/database.php 中的 DB_DRIVER 设置，自动连接到 SQLite 或 MySQL。
 * 连接成功后，它会自动调用迁移执行器。
 *
 * @return PDO|null 返回一个 PDO 连接对象，如果失败则返回 null。
 */
function get_pdo_connection(): ?PDO
{
    // 使用静态变量确保在单次请求中只建立一次连接
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    // 运行期配置以独立配置库 config.db 为准，缺省回退 config/database.php 的默认值
    $driver = (string)app_config('db_driver', DB_DRIVER);

    try {
        switch ($driver) {
            case 'mysql':
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    app_config('db_mysql_host', MYSQL_HOST),
                    app_config('db_mysql_port', MYSQL_PORT),
                    app_config('db_mysql_dbname', MYSQL_DBNAME),
                    app_config('db_mysql_charset', MYSQL_CHARSET)
                );
                $pdo_instance = new PDO($dsn, app_config('db_mysql_user', MYSQL_USER), app_config('db_mysql_password', MYSQL_PASSWORD), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, // 结果集默认为关联数组
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);

                // ======================= 优化后的时区同步代码开始 =======================
                try {
                    // 不再查询本地时区设置，直接将MySQL会话时区设置为UTC (+00:00)
                    $pdo_instance->exec("SET time_zone = '+00:00'");
                    
                    // 同时，确保PHP脚本的默认时区与管理员在后台设定的时区一致
                    $stmt = $pdo_instance->query("SELECT timezone FROM settings WHERE id = 1 LIMIT 1");
                    $setting_timezone = $stmt->fetchColumn();
                    $app_timezone = $setting_timezone ?: date_default_timezone_get();
                    if (date_default_timezone_get() !== $app_timezone) {
                        date_default_timezone_set($app_timezone);
                    }
                } catch (Exception $tz_e) {
                    error_log("Database Timezone Sync Error: " . $tz_e->getMessage());
                }
                break;

            case 'sqlite':
                // 自动创建目录
                if (!is_dir(SQLITE_DATA_DIR)) {
                    mkdir(SQLITE_DATA_DIR, 0775, true);
                }
                $dsn = 'sqlite:' . SQLITE_DB_FILE_PATH;
                $pdo_instance = new PDO($dsn, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                // SQLite 必须开启外键约束
                $pdo_instance->exec('PRAGMA foreign_keys = ON;');
                break;

            default:
                throw new Exception("不支持的数据库驱动: {$driver}");
        }

        // 连接成功后，运行数据库迁移
        // run_migrations 函数现在位于 migration_runner.php
        run_migrations($pdo_instance, $driver);

        $pdo = $pdo_instance;
        return $pdo;

    } catch (Exception $e) {
        // 记录严重错误日志，但不暴露给最终用户
        error_log("数据库连接或迁移失败: " . $e->getMessage());
        // 向用户显示一个通用的错误信息
        die("发生严重的数据库错误，无法连接或初始化数据库。请联系系统管理员。");
    }
}


/**
 * 获取独立的 ICD-10 数据库 PDO 连接
 *
 * @return PDO|null
 */
function get_icd_db_connection(): ?PDO
{
    static $icd_pdo = null;
    if ($icd_pdo === null) {
        $icd_db_path = ICD10_DB_PATH;
        if (!file_exists($icd_db_path)) {
            error_log("CRITICAL: ICD 数据库文件 '{$icd_db_path}' 未找到。");
            return null;
        }
        try {
            $icd_pdo_instance = new PDO('sqlite:' . $icd_db_path);
            $icd_pdo_instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $icd_pdo = $icd_pdo_instance;
        } catch (PDOException $e) {
            error_log("ICD数据库连接失败: " . $e->getMessage());
            return null;
        }
    }
    return $icd_pdo;
}

?>
