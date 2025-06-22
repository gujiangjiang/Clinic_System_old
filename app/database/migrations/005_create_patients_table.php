<?php
// 文件路径: app/database/migrations/005_create_patients_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_patients_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS patients (
        id " . ($driver === 'mysql' ? "INT AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT") . ",
        patient_uid " . ($driver === 'mysql' ? "VARCHAR(255) NULL UNIQUE COMMENT '患者唯一标识ID'" : "TEXT NULLABLE UNIQUE") . ",
        id_card_number " . ($driver === 'mysql' ? "VARCHAR(255) NULL UNIQUE COMMENT '身份证号'" : "TEXT NULLABLE UNIQUE") . ",
        name " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL COMMENT '姓名'" : "TEXT NOT NULL") . ",
        date_of_birth " . ($driver === 'mysql' ? "DATE NULL COMMENT '出生日期'" : "TEXT NULLABLE") . ",
        age " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '年龄'" : "INTEGER NOT NULL") . ",
        gender " . ($driver === 'mysql' ? "VARCHAR(10) NOT NULL COMMENT '性别'" : "TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other'))") . ",
        ethnicity " . ($driver === 'mysql' ? "VARCHAR(50) NULL COMMENT '民族'" : "TEXT NULLABLE") . ",
        fee_category " . ($driver === 'mysql' ? "VARCHAR(50) NULL COMMENT '费别'" : "TEXT NULLABLE") . ",
        address " . ($driver === 'mysql' ? "TEXT NULL COMMENT '联系地址'" : "TEXT NULLABLE") . ",
        marital_status " . ($driver === 'mysql' ? "VARCHAR(20) NULL COMMENT '婚姻状况'" : "TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown'))") . ",
        phone_number " . ($driver === 'mysql' ? "VARCHAR(50) NULL COMMENT '电话号码'" : "TEXT NULLABLE") . ",
        occupation " . ($driver === 'mysql' ? "VARCHAR(100) NULL COMMENT '职业'" : "TEXT NULLABLE") . ",
        work_unit " . ($driver === 'mysql' ? "VARCHAR(255) NULL COMMENT '工作单位'" : "TEXT NULLABLE") . ",
        first_visit_date " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '初诊日期'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        last_visit_date " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '最后就诊日期'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        created_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        updated_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP" : "TEXT DEFAULT CURRENT_TIMESTAMP") . "
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='患者基本信息表'" : "") . ";
    ";
    
    $pdo->exec($sql);

    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS trigger_update_patients_updated_at AFTER UPDATE ON patients FOR EACH ROW BEGIN UPDATE patients SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    }
    return true;
}
// 备注:
// patient_uid: 系统生成的唯一患者ID，用于内部识别。
// id_card_number: 患者的身份证号，唯一。
// ...其他为患者的基本人口统计学信息。