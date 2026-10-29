<?php
// 文件路径: app/database/migrations/001_create_settings_table.php
// 描述: V10 - 单一 SQLite 方言书写（MySQL 经 sql_dialect 翻译器转换）
function migrate_create_settings_table(PDO $pdo, string $driver): bool {
    // [关键修复] 添加 IF NOT EXISTS
    $sql = "
    CREATE TABLE IF NOT EXISTS settings (
        id " . "INTEGER PRIMARY KEY AUTOINCREMENT" . ",
        hospital_name " . "TEXT NOT NULL" . ",
        hospital_secondary_name " . "TEXT NULLABLE" . ",
        hospital_logo_path " . "TEXT NULLABLE" . ",
        timezone " . "TEXT NOT NULL DEFAULT 'Asia/Shanghai'" . ",
        admin_username " . "TEXT NOT NULL DEFAULT 'admin'" . ",
        admin_password_hash " . "TEXT NULLABLE" . ",
        initial_setup_complete " . "INTEGER DEFAULT 0" . ",
        copyright_text " . "TEXT NULLABLE" . ",
        created_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . ",
        updated_at " . "TEXT DEFAULT CURRENT_TIMESTAMP" . "
    ) " . "" . ";
    ";
    
    migration_exec($pdo, $driver, $sql);
    // 检查是否已有数据，避免重复插入
    $stmt = $pdo->query("SELECT COUNT(*) FROM settings");
    if ($stmt->fetchColumn() == 0) {
        migration_exec($pdo, $driver, "INSERT INTO settings (hospital_name, copyright_text, admin_username, initial_setup_complete) VALUES ('中心医院', '中心医院 版权所有', 'admin', 0)");
    }
    
    migration_exec($pdo, $driver, "CREATE TRIGGER IF NOT EXISTS trigger_update_settings_updated_at AFTER UPDATE ON settings FOR EACH ROW BEGIN UPDATE settings SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    return true;
}

// 备注:
// id: 主键，MySQL使用INT自增，SQLite使用INTEGER自增。
// hospital_name: 医院名称。
// hospital_secondary_name: 医院副标题，用于显示在主标题下方。
// hospital_logo_path: Logo图片的文件名，存储在特定目录。
// timezone: PHP时区设置，如 'Asia/Shanghai'。
// admin_username, admin_password_hash: 用于首次系统设置的管理员账号。
// initial_setup_complete: 标记系统是否已完成基本配置，用于引导至设置页面。
// copyright_text: 显示在页面底部的版权信息。
// created_at, updated_at: 记录创建和最后更新时间。MySQL可自动更新updated_at，SQLite需要触发器。