<?php
// 文件路径: app/database/migrations/003_create_users_table.php
// 描述: V8 - 增加 IF NOT EXISTS
function migrate_create_users_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS users (
        id " . ($driver === 'mysql' ? "INT AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT") . ",
        username " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL UNIQUE COMMENT '用户名'" : "TEXT NOT NULL UNIQUE") . ",
        password_hash " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL COMMENT '密码哈希值'" : "TEXT NOT NULL") . ",
        full_name " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL COMMENT '用户全名'" : "TEXT NOT NULL") . ",
        role " . ($driver === 'mysql' ? "VARCHAR(50) NOT NULL COMMENT '用户角色'" : "TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist'))") . ",
        department_id " . ($driver === 'mysql' ? "INT NULL COMMENT '所属主科室ID'" : "INTEGER NULLABLE") . ",
        title " . ($driver === 'mysql' ? "VARCHAR(255) NULL COMMENT '职称'" : "TEXT NULLABLE") . ",
        is_active " . ($driver === 'mysql' ? "TINYINT(1) NOT NULL DEFAULT 1 COMMENT '是否激活 1:是 0:否'" : "INTEGER NOT NULL DEFAULT 1") . ",
        theme_preference " . ($driver === 'mysql' ? "VARCHAR(10) DEFAULT 'auto' COMMENT '主题偏好'" : "TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto'))") . ",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        " . ($driver === 'mysql' ? "FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL" : "FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL") . "
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='系统用户表'" : "") . ";
    ";
    
    $pdo->exec($sql);

    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS trigger_update_users_updated_at AFTER UPDATE ON users FOR EACH ROW BEGIN UPDATE users SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    }
    return true;
}
// 备注:
// username: 登录用户名，唯一。
// password_hash: 存储加密后的密码。
// full_name: 用户的真实姓名。
// role: 用户角色，决定其权限和操作界面。
// department_id: 用户主要归属的科室，外键关联到 `departments` 表。
// title: 用户的职称，如“主治医师”。
// is_active: 标记账户是否可用。
// theme_preference: 用户个性化的界面主题选择。