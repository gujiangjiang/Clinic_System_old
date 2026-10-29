<?php
// 文件路径: app/database/migrations/013_add_refund_audit_columns.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
//       为检验/检查/处置单据表增加退费审计字段（退费时间与操作人），
//       与处方表（prescriptions.refunded_at / refunded_by_user_id）保持一致。

function migrate_add_refund_audit_columns(PDO $pdo, string $driver): bool {
    $tables = ['ordered_lab_tests', 'ordered_imaging_exams', 'ordered_disposal_items'];

    foreach ($tables as $table) {
        if (!migration_column_exists($pdo, $driver, $table, 'refunded_at')) {
            migration_exec($pdo, $driver, "ALTER TABLE {$table} ADD COLUMN refunded_at TEXT NULLABLE");
        }
        if (!migration_column_exists($pdo, $driver, $table, 'refunded_by_user_id')) {
            migration_exec($pdo, $driver, "ALTER TABLE {$table} ADD COLUMN refunded_by_user_id INTEGER NULLABLE");
        }
    }
    return true;
}
