<?php
// 文件路径: app/database/migrations/009_create_medical_records_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_medical_records_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS medical_records (
        id " . "INTEGER PRIMARY KEY AUTOINCREMENT" . ",
        appointment_id " . "INTEGER NOT NULL UNIQUE" . ",
        patient_id " . "INTEGER NOT NULL" . ",
        doctor_id " . "INTEGER NOT NULL" . ",
        chief_complaint " . "TEXT NULLABLE" . ",
        history_present_illness " . "TEXT NULLABLE" . ",
        past_medical_history " . "TEXT NULLABLE" . ",
        physical_examination " . "TEXT NULLABLE" . ",
        preliminary_diagnosis_icd_code " . "TEXT NULLABLE" . ",
        preliminary_diagnosis_text " . "TEXT NULLABLE" . ",
        doctor_advice " . "TEXT NULLABLE" . ",
        doctor_signature " . "TEXT NULLABLE" . ",
        status " . "TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized'))" . ",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
        FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT
    ) " . "" . ";
    ";
    
    migration_exec($pdo, $driver, $sql);
    migration_exec($pdo, $driver, "CREATE TRIGGER IF NOT EXISTS trigger_update_medical_records_updated_at AFTER UPDATE ON medical_records FOR EACH ROW BEGIN UPDATE medical_records SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    return true;
}
// 备注:
// appointment_id: 与 `appointments` 表一对一关联，确保一次就诊只有一份主病历。
// chief_complaint, history_present_illness, ...: 标准的病历书写内容。
// preliminary_diagnosis_...: 记录医生对病情的初步判断。
// doctor_advice: 医生给患者的建议和嘱托。