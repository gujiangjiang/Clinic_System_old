<?php
// 文件路径: app/database/migrations/009_create_medical_records_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_medical_records_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS medical_records (
        id " . ($driver === 'mysql' ? "INT AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT") . ",
        appointment_id " . ($driver === 'mysql' ? "INT NOT NULL UNIQUE COMMENT '关联的就诊ID'" : "INTEGER NOT NULL UNIQUE") . ",
        patient_id " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '患者ID'" : "INTEGER NOT NULL") . ",
        doctor_id " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '开立医生ID'" : "INTEGER NOT NULL") . ",
        chief_complaint " . ($driver === 'mysql' ? "TEXT NULL COMMENT '主诉'" : "TEXT NULLABLE") . ",
        history_present_illness " . ($driver === 'mysql' ? "TEXT NULL COMMENT '现病史'" : "TEXT NULLABLE") . ",
        past_medical_history " . ($driver === 'mysql' ? "TEXT NULL COMMENT '既往史'" : "TEXT NULLABLE") . ",
        physical_examination " . ($driver === 'mysql' ? "TEXT NULL COMMENT '体格检查'" : "TEXT NULLABLE") . ",
        preliminary_diagnosis_icd_code " . ($driver === 'mysql' ? "TEXT NULL COMMENT '初步诊断ICD编码'" : "TEXT NULLABLE") . ",
        preliminary_diagnosis_text " . ($driver === 'mysql' ? "TEXT NULL COMMENT '初步诊断文本'" : "TEXT NULLABLE") . ",
        doctor_advice " . ($driver === 'mysql' ? "TEXT NULL COMMENT '医嘱'" : "TEXT NULLABLE") . ",
        doctor_signature " . ($driver === 'mysql' ? "TEXT NULL COMMENT '医生签名'" : "TEXT NULLABLE") . ",
        status " . ($driver === 'mysql' ? "VARCHAR(50) DEFAULT 'draft' COMMENT '病历状态'" : "TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized'))") . ",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
        FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='病历主记录表'" : "") . ";
    ";
    
    $pdo->exec($sql);

    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS trigger_update_medical_records_updated_at AFTER UPDATE ON medical_records FOR EACH ROW BEGIN UPDATE medical_records SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    }
    return true;
}
// 备注:
// appointment_id: 与 `appointments` 表一对一关联，确保一次就诊只有一份主病历。
// chief_complaint, history_present_illness, ...: 标准的病历书写内容。
// preliminary_diagnosis_...: 记录医生对病情的初步判断。
// doctor_advice: 医生给患者的建议和嘱托。