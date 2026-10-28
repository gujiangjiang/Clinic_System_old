<?php
// 文件路径: app/database/migrations/013_add_refund_audit_columns.php
// 描述: 为检验/检查/处置单据表增加退费审计字段（退费时间与操作人），
//       与处方表（prescriptions.refunded_at / refunded_by_user_id）保持一致。

function migrate_add_refund_audit_columns(PDO $pdo, string $driver): bool {
    $tables = ['ordered_lab_tests', 'ordered_imaging_exams', 'ordered_disposal_items'];

    foreach ($tables as $table) {
        $existing_columns = [];

        if ($driver === 'mysql') {
            $stmt = $pdo->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?");
            $stmt->execute([$table]);
            $existing_columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $stmt = $pdo->query("PRAGMA table_info({$table})");
            $existing_columns = $stmt->fetchAll(PDO::FETCH_COLUMN, 1); // 第 1 列是列名
        }

        if (!in_array('refunded_at', $existing_columns, true)) {
            $sql_type = ($driver === 'mysql')
                ? "DATETIME NULL COMMENT '退费时间'"
                : "TEXT NULLABLE";
            $pdo->exec("ALTER TABLE {$table} ADD COLUMN refunded_at {$sql_type}");
        }
        if (!in_array('refunded_by_user_id', $existing_columns, true)) {
            $sql_type = ($driver === 'mysql')
                ? "INT NULL COMMENT '退费操作员用户ID'"
                : "INTEGER NULLABLE";
            $pdo->exec("ALTER TABLE {$table} ADD COLUMN refunded_by_user_id {$sql_type}");
        }
    }
    return true;
}
