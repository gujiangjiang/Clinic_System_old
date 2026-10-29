<?php
// 文件路径: app/database/migrations/007_create_daily_sequences_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_daily_sequences_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS daily_sequences (
        prefix " . "TEXT PRIMARY KEY NOT NULL" . ",
        last_sequence " . "INTEGER NOT NULL DEFAULT 0" . ",
        updated_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . "
    ) " . "" . ";
    ";
    
    migration_exec($pdo, $driver, $sql);
    return true;
}
// 备注:
// 用于生成所有需要“按日流水”的单号，如门诊号、处方号、检验申请单号等。
// prefix: 唯一前缀，通常由 年月日(6位) + 单据类型码(2位) 组成，例如 `25062101` 代表2025年6月21日的门诊号。
// last_sequence: 记录了该前缀下的当日最大流水号。