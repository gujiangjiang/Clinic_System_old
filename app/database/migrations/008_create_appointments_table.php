<?php
// 文件路径: app/database/migrations/008_create_appointments_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_appointments_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS appointments (
        id " . ($driver === 'mysql' ? "INT AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT") . ",
        patient_id " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '患者ID'" : "INTEGER NOT NULL") . ",
        department_id " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '当前就诊科室ID'" : "INTEGER NOT NULL") . ",
        initial_department_id " . ($driver === 'mysql' ? "INT NULL COMMENT '首次挂号科室ID'" : "INTEGER NULLABLE") . ",
        initial_department_name " . ($driver === 'mysql' ? "VARCHAR(255) NULL COMMENT '首次挂号科室名称'" : "TEXT NULLABLE") . ",
        initial_department_type " . ($driver === 'mysql' ? "VARCHAR(50) NULL COMMENT '首次挂号科室类型'" : "TEXT NULLABLE CHECK(initial_department_type IN ('outpatient', 'emergency'))") . ",
        outpatient_id_prefix " . ($driver === 'mysql' ? "VARCHAR(20) NOT NULL COMMENT '门诊号前缀 (年月日)'" : "TEXT NOT NULL") . ",
        outpatient_id_sequence " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '门诊号序列 (当日流水)'" : "INTEGER NOT NULL") . ",
        department_visit_sequence " . ($driver === 'mysql' ? "VARCHAR(10) NULL COMMENT '科室就诊序号'" : "TEXT NULLABLE") . ",
        doctor_id " . ($driver === 'mysql' ? "INT NULL COMMENT '接诊医生ID'" : "INTEGER NULLABLE") . ",
        appointment_date " . ($driver === 'mysql' ? "DATE NOT NULL COMMENT '就诊日期'" : "TEXT NOT NULL") . ",
        full_outpatient_id " . ($driver === 'mysql' ? "VARCHAR(255) UNIQUE NOT NULL COMMENT '完整门诊号'" : "TEXT UNIQUE NOT NULL") . ",
        status " . ($driver === 'mysql' ? "VARCHAR(50) DEFAULT 'pending_payment' COMMENT '挂号状态'" : "TEXT DEFAULT 'pending_payment'") . ",
        payment_status " . ($driver === 'mysql' ? "VARCHAR(50) DEFAULT 'pending' COMMENT '支付状态'" : "TEXT DEFAULT 'pending'") . ",
        payment_confirmed_at " . ($driver === 'mysql' ? "DATETIME NULL COMMENT '支付确认时间'" : "TEXT NULLABLE") . ",
        registration_fee_at_order " . ($driver === 'mysql' ? "DECIMAL(10, 2) DEFAULT 0.00 COMMENT '下单时挂号费'" : "REAL DEFAULT 0.00") . ",
        registered_by_user_id " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '挂号员ID'" : "INTEGER NOT NULL") . ",
        refunded_at " . ($driver === 'mysql' ? "DATETIME NULL COMMENT '退费时间'" : "TEXT NULLABLE") . ",
        refunded_by_user_id " . ($driver === 'mysql' ? "INT NULL COMMENT '退费操作员ID'" : "INTEGER NULLABLE") . ",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
        FOREIGN KEY (initial_department_id) REFERENCES departments(id) ON DELETE SET NULL,
        FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
        FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='挂号与就诊记录表'" : "") . ";
    ";
    
    $pdo->exec($sql);

    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS trigger_update_appointments_updated_at AFTER UPDATE ON appointments FOR EACH ROW BEGIN UPDATE appointments SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    }
    return true;
}
// 备注:
// 这是核心业务表之一，记录了每一次的患者就诊。
// full_outpatient_id: 唯一的门诊号，是患者当次就诊的“身份证”。
// status: 描述了整个就诊流程的状态，如 'awaiting_consultation' (待就诊), 'in_consultation' (就诊中) 等。
// payment_status: 描述了挂号费的支付状态。
// ... 其他字段关联了患者、科室、医生等信息，并记录了操作员和时间。