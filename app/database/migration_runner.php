<?php
// 文件路径: app/database/migration_runner.php
// 描述: 数据库迁移执行器 (V6 - 迁移代码单一方言：SQLite 书写，MySQL 经翻译器转换)

require_once __DIR__ . '/sql_dialect.php';

/**
 * 运行数据库迁移
 *
 * @param PDO $pdo 数据库连接实例
 * @param string $driver 当前使用的数据库驱动 ('sqlite' 或 'mysql')
 * @throws Exception 如果迁移过程失败，则抛出包含根本原因的异常。
 */
function run_migrations(PDO $pdo, string $driver): void
{
    // 步骤 1: 检查并创建 migrations 表 (此部分逻辑正确，保持不变)
    try {
        $check_sql = $driver === 'mysql'
            ? "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'migrations' LIMIT 1"
            : "SELECT name FROM sqlite_master WHERE type='table' AND name='migrations'";
        
        $stmt = $pdo->query($check_sql);
        if ($stmt->fetch() === false) {
            $create_table_sql = "
                CREATE TABLE migrations (
                    id " . ($driver === 'mysql' ? "INT AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT") . ",
                    migration " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL UNIQUE COMMENT '迁移文件名'" : "TEXT NOT NULL UNIQUE") . ",
                    created_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '执行时间'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . "
                ) " . ($driver === 'mysql' ? "ENGINE=InnoDB COMMENT='数据库迁移记录表'" : "") . ";
            ";
            $pdo->exec($create_table_sql);
        }
    } catch (PDOException $e) {
        throw new Exception("无法检查或创建 migrations 表: " . $e->getMessage());
    }

    $ran_migrations = $pdo->query("SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN);
    $migration_files = glob(DB_MIGRATIONS_PATH . '/*.php');
    sort($migration_files);

    foreach ($migration_files as $file) {
        $migration_name = basename($file, '.php');

        if (!in_array($migration_name, $ran_migrations)) {
            
            // [最终架构修复] 仅在 SQLite 模式下使用事务包裹 DDL
            if ($driver === 'sqlite') {
                $pdo->beginTransaction();
            }

            try {
                require_once $file;
                $function_name = 'migrate_' . substr($migration_name, 4);

                if (function_exists($function_name)) {
                    // 直接调用迁移函数。如果内部SQL出错，会抛出PDOException。
                    call_user_func($function_name, $pdo, $driver);
                    
                    // 只有在没有异常抛出的情况下，代码才会执行到这里
                    // 将成功记录写入 migrations 表
                    $insert_stmt = $pdo->prepare("INSERT INTO migrations (migration) VALUES (?)");
                    $insert_stmt->execute([$migration_name]);
                    
                    // 如果是 SQLite 模式，提交事务
                    if ($driver === 'sqlite') {
                        $pdo->commit();
                    }
                    // [最终清理] 移除了这行代码: error_log("迁移成功: " . $migration_name);

                } else {
                    throw new Exception("代码错误：迁移函数 {$function_name} 未在文件 {$file} 中定义。");
                }
            } catch (Exception $e) {
                // 如果是 SQLite 模式且事务仍存在，则回滚
                if ($driver === 'sqlite' && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // 将原始的、真正的错误信息包装后再次抛出
                throw new Exception("执行迁移 {$migration_name} 失败: " . $e->getMessage());
            }
        }
    }
}
