<?php
// 文件路径: config/database.php
// 描述: 数据库与底层配置【固化默认值】文件 (V3 - 接入独立配置库 ConfigStore)
//
// ============ 重要：配置优先级 ============
// 本文件是「固化的源代码」，其中所有常量仅作为【出厂默认值】。
// 运行期的实际底层配置（数据库驱动、MySQL 连接凭据、应用密钥等）统一存放在
// 本机独立的 SQLite 配置库 data/config.db 中（与主数据库类型无关）：
//   - 配置库存在对应键 → 以配置库为准；
//   - 配置库不存在/缺键 → 回退到本文件默认值；
//   - 配置库损坏 → 自动备份为 config.db.corrupt.<时间戳> 并降级为默认值（绝不 500）。
// 修改运行配置请使用命令（不要改本文件）：
//   ~/.local/bin/frankenphp php-cli tools/config_cli.php init
//   ~/.local/bin/frankenphp php-cli tools/config_cli.php set db_driver mysql
// 详见 app/helpers/config_store.php 与 README。
// =========================================

// 定义项目根目录，方便路径引用
define('PROJECT_ROOT', dirname(__DIR__));

/**
 * 独立配置库（ConfigStore）文件路径
 * -------------------------------------------------------------------
 * 存储底层运行配置（驱动/凭据/密钥），永远为 SQLite，独立于主数据库。
 */
define('APP_CONFIG_DB_FILE_PATH', PROJECT_ROOT . '/data/config.db');

// ===================================================================
// 核心数据库配置（以下均为出厂默认值，可被 data/config.db 覆盖）
// ===================================================================

/**
 * 数据库驱动【默认值】
 * 可选值: 'sqlite' 或 'mysql'（运行期以配置库 db_driver 为准）
 */
define('DB_DRIVER', 'sqlite');

/**
 * SQLite 配置（路径属于代码约定，不做运行期覆盖）
 */
define('SQLITE_DATA_DIR', PROJECT_ROOT . '/data'); // SQLite数据库文件存放目录
define('SQLITE_DB_FILE_PATH', SQLITE_DATA_DIR . '/clinic.sqlite'); // SQLite数据库文件完整路径

/**
 * MySQL 配置【默认值】（运行期以配置库 db_mysql_* 为准）
 * **重要**: 请在使用前确保已在 MySQL 中创建了对应的数据库。
 */
define('MYSQL_HOST', '127.0.0.1');       // 数据库主机地址
define('MYSQL_PORT', '3306');            // 数据库端口
define('MYSQL_DBNAME', 'his_clinic');    // 数据库名称
define('MYSQL_USER', 'root');            // 数据库用户名
define('MYSQL_PASSWORD', 'password');    // 数据库密码
define('MYSQL_CHARSET', 'utf8mb4');      // 数据库字符集

// ===================================================================
// 迁移和辅助数据库配置
// ===================================================================

/**
 * 数据库迁移文件目录
 * -------------------------------------------------------------------
 * 用于存放数据库结构定义文件。
 */
define('DB_MIGRATIONS_PATH', PROJECT_ROOT . '/app/database/migrations');

/**
 * ICD-10 疾病编码数据库配置
 * -------------------------------------------------------------------
 * 这是一个独立的SQLite数据库，专门用于存储和查询ICD-10编码。
 * 将其路径放在这里，便于统一管理。
 */
define('ICD10_DB_PATH', PROJECT_ROOT . '/config/icd10.db');

?>
