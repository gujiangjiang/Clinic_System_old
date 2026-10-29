<?php
// 文件路径: app/database/migrations/008_create_appointments_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_appointments_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS appointments (
        id " . "INTEGER PRIMARY KEY AUTOINCREMENT" . ",
        patient_id " . "INTEGER NOT NULL" . ",
        department_id " . "INTEGER NOT NULL" . ",
        initial_department_id " . "INTEGER NULLABLE" . ",
        initial_department_name " . "TEXT NULLABLE" . ",
        initial_department_type " . "TEXT NULLABLE CHECK(initial_department_type IN ('outpatient', 'emergency'))" . ",
        outpatient_id_prefix " . "TEXT NOT NULL" . ",
        outpatient_id_sequence " . "INTEGER NOT NULL" . ",
        department_visit_sequence " . "TEXT NULLABLE" . ",
        doctor_id " . "INTEGER NULLABLE" . ",
        appointment_date " . "TEXT NOT NULL" . ",
        full_outpatient_id " . "TEXT UNIQUE NOT NULL" . ",
        status " . "TEXT DEFAULT 'pending_payment'" . ",
        payment_status " . "TEXT DEFAULT 'pending'" . ",
        payment_confirmed_at " . "TEXT NULLABLE" . ",
        registration_fee_at_order " . "REAL DEFAULT 0.00" . ",
        registered_by_user_id " . "INTEGER NOT NULL" . ",
        refunded_at " . "TEXT NULLABLE" . ",
        refunded_by_user_id " . "INTEGER NULLABLE" . ",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
        FOREIGN KEY (initial_department_id) REFERENCES departments(id) ON DELETE SET NULL,
        FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
        FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) " . "" . ";
    ";
    
    migration_exec($pdo, $driver, $sql);
    migration_exec($pdo, $driver, "CREATE TRIGGER IF NOT EXISTS trigger_update_appointments_updated_at AFTER UPDATE ON appointments FOR EACH ROW BEGIN UPDATE appointments SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    return true;
}
// 备注:
// 这是核心业务表之一，记录了每一次的患者就诊。
// full_outpatient_id: 唯一的门诊号，是患者当次就诊的“身份证”。
// status: 描述了整个就诊流程的状态，如 'awaiting_consultation' (待就诊), 'in_consultation' (就诊中) 等。
// payment_status: 描述了挂号费的支付状态。
// ... 其他字段关联了患者、科室、医生等信息，并记录了操作员和时间。