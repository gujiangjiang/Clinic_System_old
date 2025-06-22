<?php
// 文件路径: app/database/migrations/007_create_daily_sequences_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_daily_sequences_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS daily_sequences (
        prefix " . ($driver === 'mysql' ? "VARCHAR(10) PRIMARY KEY NOT NULL COMMENT '单号前缀，如 YYMMDD+类型码'" : "TEXT PRIMARY KEY NOT NULL") . ",
        last_sequence " . ($driver === 'mysql' ? "INT NOT NULL DEFAULT 0 COMMENT '当天该类型的最后一个序列号'" : "INTEGER NOT NULL DEFAULT 0") . ",
        updated_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . "
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='各类单据日流水号生成表'" : "") . ";
    ";
    
    $pdo->exec($sql);
    return true;
}
// 备注:
// 用于生成所有需要“按日流水”的单号，如门诊号、处方号、检验申请单号等。
// prefix: 唯一前缀，通常由 年月日(6位) + 单据类型码(2位) 组成，例如 `25062101` 代表2025年6月21日的门诊号。
// last_sequence: 记录了该前缀下的当日最大流水号。