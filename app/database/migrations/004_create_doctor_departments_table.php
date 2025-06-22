<?php
// 文件路径: app/database/migrations/004_create_doctor_departments_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_doctor_departments_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS doctor_departments (
        user_id " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '用户ID (医生)'" : "INTEGER NOT NULL") . ",
        department_id " . ($driver === 'mysql' ? "INT NOT NULL COMMENT '科室ID'" : "INTEGER NOT NULL") . ",
        PRIMARY KEY (user_id, department_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='医生与科室多对多关联表'" : "") . ";
    ";
    
    $pdo->exec($sql);
    return true;
}
// 备注:
// 这是一个关联表，用于实现医生和科室之间的“多对多”关系。
// user_id: 关联到 `users` 表的医生ID。
// department_id: 关联到 `departments` 表的科室ID。
// 联合主键 (user_id, department_id) 确保一个医生在一个科室只能关联一次。
// ON DELETE CASCADE: 当医生或科室被删除时，相关的关联记录也会被自动删除。