<?php
// 文件路径: app/database/migrations/005_create_patients_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_patients_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS patients (
        id " . "INTEGER PRIMARY KEY AUTOINCREMENT" . ",
        patient_uid " . "TEXT NULLABLE UNIQUE" . ",
        id_card_number " . "TEXT NULLABLE UNIQUE" . ",
        name " . "TEXT NOT NULL" . ",
        date_of_birth " . "TEXT NULLABLE" . ",
        age " . "INTEGER NOT NULL" . ",
        gender " . "TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other'))" . ",
        ethnicity " . "TEXT NULLABLE" . ",
        fee_category " . "TEXT NULLABLE" . ",
        address " . "TEXT NULLABLE" . ",
        marital_status " . "TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown'))" . ",
        phone_number " . "TEXT NULLABLE" . ",
        occupation " . "TEXT NULLABLE" . ",
        work_unit " . "TEXT NULLABLE" . ",
        first_visit_date " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        last_visit_date " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        created_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        updated_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . "
    ) " . "" . ";
    ";
    
    migration_exec($pdo, $driver, $sql);
    migration_exec($pdo, $driver, "CREATE TRIGGER IF NOT EXISTS trigger_update_patients_updated_at AFTER UPDATE ON patients FOR EACH ROW BEGIN UPDATE patients SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    return true;
}
// 备注:
// patient_uid: 系统生成的唯一患者ID，用于内部识别。
// id_card_number: 患者的身份证号，唯一。
// ...其他为患者的基本人口统计学信息。