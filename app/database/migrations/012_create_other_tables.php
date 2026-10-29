<?php
// 文件路径: app/database/migrations/012_create_other_tables.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_other_tables(PDO $pdo, string $driver): bool {
    migration_exec($pdo, $driver, "CREATE TABLE IF NOT EXISTS vital_signs (id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, recorded_by_nurse_id INTEGER NOT NULL, recorded_at TEXT DEFAULT CURRENT_TIMESTAMP, temperature REAL NULLABLE, bp_systolic INTEGER NULLABLE, bp_diastolic INTEGER NULLABLE, heart_rate INTEGER NULLABLE, respiratory_rate INTEGER NULLABLE, height REAL NULLABLE, weight REAL NULLABLE, oxygen_saturation REAL NULLABLE, notes TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (recorded_by_nurse_id) REFERENCES users(id) ON DELETE RESTRICT)");
    migration_exec($pdo, $driver, "CREATE TRIGGER IF NOT EXISTS trigger_update_vital_signs_updated_at AFTER UPDATE ON vital_signs FOR EACH ROW BEGIN UPDATE vital_signs SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    migration_exec($pdo, $driver, "CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id_receiver INTEGER NOT NULL, message TEXT NOT NULL, related_entity_type TEXT NULLABLE, related_entity_id INTEGER NULLABLE, is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE)");
    return true;
}
// 备注:
// vital_signs: 由护士记录的患者生命体征信息，如体温、血压、心率等。
// notifications: 系统内部的通知系统，用于向特定用户发送消息提醒，例如“有新的检验报告已完成”。