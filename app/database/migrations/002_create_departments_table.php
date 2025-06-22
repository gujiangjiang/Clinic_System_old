<?php
// 文件路径: app/database/migrations/002_create_departments_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_departments_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS departments (
        id " . ($driver === 'mysql' ? "INT AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT") . ",
        name " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL UNIQUE COMMENT '科室名称'" : "TEXT NOT NULL UNIQUE") . ",
        description " . ($driver === 'mysql' ? "TEXT NULL COMMENT '科室描述'" : "TEXT NULLABLE") . ",
        type " . ($driver === 'mysql' ? "VARCHAR(50) NOT NULL DEFAULT 'outpatient' COMMENT '科室类型: outpatient=门诊, emergency=急诊'" : "TEXT NOT NULL DEFAULT 'outpatient' CHECK(type IN ('outpatient', 'emergency'))") . ",
        registration_fee " . ($driver === 'mysql' ? "DECIMAL(10, 2) NOT NULL DEFAULT 0.00 COMMENT '挂号费'" : "REAL NOT NULL DEFAULT 0.00") . ",
        is_active " . ($driver === 'mysql' ? "TINYINT(1) NOT NULL DEFAULT 1 COMMENT '是否激活 1:是 0:否'" : "INTEGER NOT NULL DEFAULT 1") . ",
        created_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        updated_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . "
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='科室信息表'" : "") . ";
    ";

    $pdo->exec($sql);

    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS trigger_update_departments_updated_at AFTER UPDATE ON departments FOR EACH ROW BEGIN UPDATE departments SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    }
    return true;
}
// 备注:
// id: 主键。
// name: 科室名称，唯一。
// description: 科室的详细描述。
// type: 科室类型，目前支持 'outpatient' (门诊) 和 'emergency' (急诊)。
// registration_fee: 在该科室挂号需要支付的费用。
// is_active: 标记该科室是否可用。