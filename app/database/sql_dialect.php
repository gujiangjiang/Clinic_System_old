<?php
// 文件路径: app/database/sql_dialect.php
// 描述: SQL 方言翻译器 —— 让数据库迁移代码「只用一种方言书写」。
//
// 约定（单一书写方言 = SQLite 方言）：
//   * 迁移文件只写 SQLite 风格的 DDL（与历史 SQLite 分支完全一致）；
//   * 执行时统一经 migration_exec() 处理：
//       - SQLite 驱动：原样执行；
//       - MySQL 驱动：先经 translate_sqlite_to_mysql() 翻译，再执行。
//
// 翻译规则（覆盖本项目迁移使用的全部构造）：
//   1. INTEGER PRIMARY KEY AUTOINCREMENT  → INT AUTO_INCREMENT PRIMARY KEY
//   2. INTEGER [NULLABLE]                 → INT [NULL]
//   3. *_at TEXT NULLABLE                 → *_at DATETIME NULL
//   4. TEXT NULLABLE                      → TEXT NULL；其余 NULLABLE 一律 → NULL
//   5. TEXT [NULL] UNIQUE                 → VARCHAR(255) [NULL] UNIQUE（MySQL 的 TEXT 唯一键必须带键长）
//   6. TEXT 字面量默认值                   → VARCHAR(255) 默认值（兼容 MySQL 8.0.13 以下）
//   7. TEXT DEFAULT CURRENT_TIMESTAMP     → DATETIME DEFAULT CURRENT_TIMESTAMP
//      （updated_at 列额外补 ON UPDATE CURRENT_TIMESTAMP，替代 SQLite 触发器）
//   8. INTEGER → INT；REAL → DECIMAL(12,2)（金额/度量定点表示）
//   9. CREATE TABLE 尾部补全 ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
//
// updated_at 自动更新：
//   SQLite 以触发器（CREATE TRIGGER ... AFTER UPDATE）实现，迁移中以普通语句书写；
//   MySQL 无触发器（翻译时把 updated_at 列改写为 ON UPDATE CURRENT_TIMESTAMP，并丢弃 CREATE TRIGGER 语句）。

/**
 * 判断给定 SQL 是否为「SQLite 更新触发器」（MySQL 下应忽略，改用 ON UPDATE 列属性）。
 */
function is_sqlite_updated_at_trigger(string $sql): bool
{
    return (bool)preg_match('/^\s*CREATE\s+TRIGGER\b/i', $sql);
}

/**
 * 将 SQLite 方言 SQL 翻译为 MySQL 方言。
 * 若该语句在 MySQL 下无需执行（如 SQLite 触发器），返回空字符串。
 */
function translate_sqlite_to_mysql(string $sql): string
{
    // SQLite 触发器：MySQL 用 ON UPDATE CURRENT_TIMESTAMP 列属性替代，直接忽略
    if (is_sqlite_updated_at_trigger($sql)) {
        return '';
    }

    $translated = $sql;

    // 1. 主键自增
    $translated = preg_replace(
        '/\bINTEGER\s+PRIMARY\s+KEY\s+AUTOINCREMENT\b/i',
        'INT AUTO_INCREMENT PRIMARY KEY',
        $translated
    );

    // 2. INTEGER NULLABLE -> INT NULL
    $translated = preg_replace('/\bINTEGER\s+NULLABLE\b/i', 'INT NULL', $translated);

    // 2b. *_at 时间列（可空）：TEXT NULLABLE -> DATETIME NULL（与历史 MySQL 分支语义一致）
    $translated = preg_replace('/\b(\w+_at)\s+TEXT\s+NULLABLE\b/i', '$1 DATETIME NULL', $translated);

    // 3. TEXT NULLABLE -> TEXT NULL
    $translated = preg_replace('/\bTEXT\s+NULLABLE\b/i', 'TEXT NULL', $translated);

    // 3a. 兜底：任何剩余 NULLABLE（如 REAL NULLABLE / DECIMAL NULLABLE）统一为 NULL
    $translated = preg_replace('/\bNULLABLE\b/i', 'NULL', $translated);

    // 3b. MySQL 的 TEXT 参与唯一约束必须带键长：TEXT [NULL] UNIQUE -> VARCHAR(255) [NULL] UNIQUE
    $translated = preg_replace('/\bTEXT(\s+(?:NULL\s+)?UNIQUE\b)/i', 'VARCHAR(255)$1', $translated);

    // 3c. TEXT 携带字面量默认值：MySQL 8.0.13 以下不支持，统一映射为 VARCHAR(255)
    $translated = preg_replace(
        "/\\bTEXT(\\s+(?:NOT\\s+NULL\\s+)?DEFAULT\\s+'[^']*')/i",
        'VARCHAR(255)$1',
        $translated
    );

    // 4. updated_at 的时间列：TEXT DEFAULT CURRENT_TIMESTAMP -> DATETIME ... ON UPDATE CURRENT_TIMESTAMP
    //    （仅针对列名以 _at 结尾且名为 updated_at 的列；先于通用规则处理）
    $translated = preg_replace(
        '/\b(updated_at)\s+TEXT\s+DEFAULT\s+CURRENT_TIMESTAMP\b/i',
        '$1 DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
        $translated
    );

    // 5. 其它 TEXT DEFAULT CURRENT_TIMESTAMP（如 created_at）-> DATETIME DEFAULT CURRENT_TIMESTAMP
    $translated = preg_replace(
        '/\bTEXT\s+DEFAULT\s+CURRENT_TIMESTAMP\b/i',
        'DATETIME DEFAULT CURRENT_TIMESTAMP',
        $translated
    );

    // 6. 剩余裸 INTEGER -> INT（含 INTEGER NOT NULL / INTEGER DEFAULT 0 等）
    $translated = preg_replace('/\bINTEGER\b/i', 'INT', $translated);

    // 7. REAL -> DECIMAL(12,2)（金额/度量统一定点表示，避免浮点误差，与历史 MySQL 分支的 DECIMAL 语义一致）
    $translated = preg_replace('/\bREAL\b/i', 'DECIMAL(12,2)', $translated);

    // 8. CREATE TABLE 补全存储引擎（若语句为建表且尚无 ENGINE 子句）
    if (preg_match('/^\s*CREATE\s+TABLE\b/i', $translated) && stripos($translated, 'ENGINE') === false) {
        $translated = preg_replace(
            '/\)\s*;?\s*$/',
            ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            rtrim($translated)
        );
    }

    return $translated;
}

/**
 * 统一迁移 SQL 执行入口：按驱动自动翻译并执行。
 * @param PDO    $pdo    数据库连接
 * @param string $driver 当前驱动（'sqlite' / 'mysql'）
 * @param string $sql    SQLite 方言 SQL
 * @return void
 */
function migration_exec(PDO $pdo, string $driver, string $sql): void
{
    if ($driver === 'mysql') {
        $sql = translate_sqlite_to_mysql($sql);
        if (trim($sql) === '') {
            return; // 该语句在 MySQL 下无需执行（如 SQLite 触发器）
        }
    }
    $pdo->exec($sql);
}

/**
 * 判断常规列是否存在（迁移中的幂等保护，兼容两种驱动）。
 */
function migration_column_exists(PDO $pdo, string $driver, string $table, string $column): bool
{
    if ($driver === 'mysql') {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
        $stmt->execute([$table, $column]);
        return (int)$stmt->fetchColumn() > 0;
    }
    // SQLite
    $stmt = $pdo->query("PRAGMA table_info(" . $table . ")");
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (isset($row['name']) && strcasecmp($row['name'], $column) === 0) {
            return true;
        }
    }
    return false;
}
