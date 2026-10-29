<?php
// 文件路径: app/database/migrations/002_create_departments_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_departments_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS departments (
        id " . "INTEGER PRIMARY KEY AUTOINCREMENT" . ",
        name " . "TEXT NOT NULL UNIQUE" . ",
        description " . "TEXT NULLABLE" . ",
        type " . "TEXT NOT NULL DEFAULT 'outpatient' CHECK(type IN ('outpatient', 'emergency'))" . ",
        registration_fee " . "REAL NOT NULL DEFAULT 0.00" . ",
        is_active " . "INTEGER NOT NULL DEFAULT 1" . ",
        created_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        updated_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . "
    ) " . "" . ";
    ";

    migration_exec($pdo, $driver, $sql);
    migration_exec($pdo, $driver, "CREATE TRIGGER IF NOT EXISTS trigger_update_departments_updated_at AFTER UPDATE ON departments FOR EACH ROW BEGIN UPDATE departments SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    return true;
}
// 备注:
// id: 主键。
// name: 科室名称，唯一。
// description: 科室的详细描述。
// type: 科室类型，目前支持 'outpatient' (门诊) 和 'emergency' (急诊)。
// registration_fee: 在该科室挂号需要支付的费用。
// is_active: 标记该科室是否可用。