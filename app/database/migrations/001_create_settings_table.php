<?php
// 文件路径: app/database/migrations/001_create_settings_table.php
// 描述: V8 - 增加 IF NOT EXISTS 使迁移可重跑
function migrate_create_settings_table(PDO $pdo, string $driver): bool {
    // [关键修复] 添加 IF NOT EXISTS
    $sql = "
    CREATE TABLE IF NOT EXISTS settings (
        id " . ($driver === 'mysql' ? "INT AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT") . ",
        hospital_name " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL COMMENT '医院名称'" : "TEXT NOT NULL") . ",
        hospital_secondary_name " . ($driver === 'mysql' ? "VARCHAR(255) NULL COMMENT '医院副标题'" : "TEXT NULLABLE") . ",
        hospital_logo_path " . ($driver === 'mysql' ? "VARCHAR(255) NULL COMMENT '医院Logo文件路径'" : "TEXT NULLABLE") . ",
        timezone " . ($driver === 'mysql' ? "VARCHAR(100) NOT NULL DEFAULT 'Asia/Shanghai' COMMENT '系统时区'" : "TEXT NOT NULL DEFAULT 'Asia/Shanghai'") . ",
        admin_username " . ($driver === 'mysql' ? "VARCHAR(255) NOT NULL DEFAULT 'admin' COMMENT '初始管理员用户名'" : "TEXT NOT NULL DEFAULT 'admin'") . ",
        admin_password_hash " . ($driver === 'mysql' ? "VARCHAR(255) NULL COMMENT '初始管理员密码哈希'" : "TEXT NULLABLE") . ",
        initial_setup_complete " . ($driver === 'mysql' ? "TINYINT(1) DEFAULT 0 COMMENT '是否完成初始化设置 0:否 1:是'" : "INTEGER DEFAULT 0") . ",
        copyright_text " . ($driver === 'mysql' ? "VARCHAR(255) NULL COMMENT '页脚版权信息'" : "TEXT NULLABLE") . ",
        created_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . ",
        updated_at " . ($driver === 'mysql' ? "DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间'" : "TEXT DEFAULT CURRENT_TIMESTAMP") . "
    ) " . ($driver === 'mysql' ? "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='系统设置表'" : "") . ";
    ";
    
    $pdo->exec($sql);

    // 检查是否已有数据，避免重复插入
    $stmt = $pdo->query("SELECT COUNT(*) FROM settings");
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("INSERT INTO settings (hospital_name, copyright_text, admin_username, initial_setup_complete) VALUES ('中心医院', '中心医院 版权所有', 'admin', 0)");
    }
    
    if ($driver === 'sqlite') {
        $pdo->exec("CREATE TRIGGER IF NOT EXISTS trigger_update_settings_updated_at AFTER UPDATE ON settings FOR EACH ROW BEGIN UPDATE settings SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
    }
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