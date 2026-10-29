<?php
// 文件路径: app/database/migrations/003_create_users_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_users_table(PDO $pdo, string $driver): bool {
    $sql = "
    CREATE TABLE IF NOT EXISTS users (
        id " . "INTEGER PRIMARY KEY AUTOINCREMENT" . ",
        username " . "TEXT NOT NULL UNIQUE" . ",
        password_hash " . "TEXT NOT NULL" . ",
        full_name " . "TEXT NOT NULL" . ",
        role " . "TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist'))" . ",
        department_id " . "INTEGER NULLABLE" . ",
        title " . "TEXT NULLABLE" . ",
        is_active " . "INTEGER NOT NULL DEFAULT 1" . ",
        theme_preference " . "TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto'))" . ",
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        " . "FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL" . "
    ) " . "" . ";
    ";
    
    migration_exec($pdo, $driver, $sql);
    migration_exec($pdo, $driver, "CREATE TRIGGER IF NOT EXISTS trigger_update_users_updated_at AFTER UPDATE ON users FOR EACH ROW BEGIN UPDATE users SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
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