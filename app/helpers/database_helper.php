<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数

// 引入数据库配置文件，这样我们就可以使用其中定义的常量
require_once __DIR__ . '/../../config/database.php';

/**
 * 获取 PDO 数据库连接实例。
 * 如果数据库文件或表不存在，则会自动尝试创建。
 *
 * @return PDO|null 返回 PDO 连接对象，如果失败则返回 null 或抛出异常。
 */
function get_pdo_connection() {
    static $pdo = null; // 使用静态变量保存连接，避免重复连接

    if ($pdo === null) {
        try {
            // 检查 data 目录是否存在，不存在则尝试创建
            if (!is_dir(DATA_DIR)) {
                if (!mkdir(DATA_DIR, 0755, true)) {
                    // 如果无法创建目录，则记录错误并可能抛出异常或返回null
                    error_log("错误：无法创建 'data' 目录。请检查权限。");
                    // 根据您的错误处理策略，这里可以 die, throw new Exception, 或者返回 null
                    // 为了简化，我们这里直接 die
                    die("系统错误：无法初始化数据存储目录，请联系管理员。");
                }
                // echo "调试信息： 'data' 目录已创建。\n"; // 生产环境应移除或记录到日志
            }

            $db_exists = file_exists(DB_FILE_PATH);

            // 连接到 SQLite 数据库。如果文件不存在，PDO 会自动创建它。
            $pdo_instance = new PDO('sqlite:' . DB_FILE_PATH);
            // 设置 PDO 错误模式为异常，这样可以捕获 SQL 错误
            $pdo_instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // 开启外键约束 (SQLite 默认是关闭的)，对于每个连接都需要设置
            $pdo_instance->exec('PRAGMA foreign_keys = ON;');

            // 如果数据库文件是新创建的 (即之前不存在)，则初始化表结构
            if (!$db_exists) {
                // echo "调试信息：数据库文件不存在，正在初始化...\n"; // 生产环境应移除
                initialize_database_schema($pdo_instance);
            } else {
                // 即使数据库文件存在，也检查核心表（如settings）是否存在，以防文件损坏或手动删除表
                $stmt = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='settings'");
                if ($stmt->fetch() === false) {
                    // echo "调试信息：'settings' 表不存在，正在重新初始化...\n"; // 生产环境应移除
                    initialize_database_schema($pdo_instance); // settings 表不存在，可能需要重新初始化
                }
            }
            $pdo = $pdo_instance; // 将创建的 PDO 实例赋给静态变量
        } catch (PDOException $e) {
            // 记录详细错误到服务器日志，而不是直接显示给用户
            error_log("数据库连接或初始化失败: " . $e->getMessage());
            // 向用户显示一个通用的错误消息
            die("数据库连接失败，请稍后重试或联系管理员。");
            // return null; // 或者返回 null，让调用者处理
        }
    }
    return $pdo;
}

/**
 * 初始化数据库表结构和必要的初始数据。
 * 此函数包含所有 CREATE TABLE 语句和初始的 settings 记录。
 *
 * @param PDO $pdo PDO 数据库连接对象。
 * @return void
 */
function initialize_database_schema(PDO $pdo) {
    // echo "调试信息：进入 initialize_database_schema 函数。\n"; // 生产环境应移除
    try {
        $pdo->beginTransaction(); // 开始事务，确保所有表要么都创建成功，要么都不创建

        // --- 表创建语句 ---
        // (这里的 SQL 语句与之前 init_db.php 中的相同)

        // 1. settings (系统设置表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                hospital_name TEXT NOT NULL DEFAULT '中心医院',
                hospital_secondary_name TEXT NULLABLE,
                hospital_logo_path TEXT NULLABLE,
                timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai',
                admin_username TEXT NOT NULL DEFAULT 'admin',
                admin_password_hash TEXT NULLABLE,
                initial_setup_complete INTEGER DEFAULT 0 -- 0: 未完成, 1: 已完成
            )
        ");
        // echo "调试信息：表 'settings' 创建语句已执行。\n";

        // 检查 settings 表是否已有记录，避免重复插入
        $stmt = $pdo->query("SELECT COUNT(*) FROM settings");
        if ($stmt->fetchColumn() == 0) {
            $insert_stmt = $pdo->prepare("INSERT INTO settings (hospital_name, admin_username, initial_setup_complete) VALUES (?, ?, ?)");
            $insert_stmt->execute(['中心医院', 'admin', 0]);
            // echo "调试信息：默认设置已插入 'settings' 表。\n";
        }

        // 2. departments (科室表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS departments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // 3. users (系统用户表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                full_name TEXT NOT NULL,
                role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')),
                department_id INTEGER NULLABLE,
                title TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')),
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
            )
        ");

        // 4. patients (患者信息表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS patients (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                id_card_number TEXT NULLABLE UNIQUE,
                name TEXT NOT NULL,
                age INTEGER NOT NULL,
                gender TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other')),
                address TEXT NULLABLE,
                marital_status TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown')),
                phone_number TEXT NULLABLE,
                occupation TEXT NULLABLE,
                work_unit TEXT NULLABLE,
                first_visit_date TEXT DEFAULT CURRENT_TIMESTAMP,
                last_visit_date TEXT DEFAULT CURRENT_TIMESTAMP,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // 5. appointments (挂号/就诊记录表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS appointments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                patient_id INTEGER NOT NULL,
                department_id INTEGER NOT NULL,
                doctor_id INTEGER NULLABLE,
                appointment_date TEXT NOT NULL,
                outpatient_id_prefix TEXT NOT NULL,
                outpatient_id_sequence INTEGER NOT NULL,
                full_outpatient_id TEXT UNIQUE NOT NULL,
                status TEXT DEFAULT 'pending_payment' CHECK(status IN ('pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled')),
                payment_confirmed_at TEXT NULLABLE,
                registered_by_user_id INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT
            )
        ");

        // 6. medical_records (门急诊病历表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS medical_records (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                appointment_id INTEGER NOT NULL UNIQUE,
                patient_id INTEGER NOT NULL,
                doctor_id INTEGER NOT NULL,
                chief_complaint TEXT,
                history_present_illness TEXT,
                past_medical_history TEXT,
                physical_examination TEXT,
                preliminary_diagnosis_icd_code TEXT NULLABLE,
                preliminary_diagnosis_text TEXT,
                doctor_signature TEXT,
                status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized')),
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT
            )
        ");

        // 7. lab_test_items (检验项目字典表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS lab_test_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                category TEXT NULLABLE,
                unit TEXT NULLABLE,
                reference_range TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_by_user_id INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT
            )
        ");

        // 8. imaging_exam_items (检查项目字典表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS imaging_exam_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                category TEXT NULLABLE,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_by_user_id INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT
            )
        ");

        // 9. ordered_lab_tests (已开具检验申请表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ordered_lab_tests (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                medical_record_id INTEGER NOT NULL,
                appointment_id INTEGER NOT NULL,
                patient_id INTEGER NOT NULL,
                lab_test_item_id INTEGER NOT NULL,
                ordered_by_doctor_id INTEGER NOT NULL,
                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'sampled', 'processing', 'completed', 'cancelled')),
                result_text TEXT NULLABLE,
                result_attachment_path TEXT NULLABLE,
                completed_at TEXT NULLABLE,
                completed_by_user_id INTEGER NULLABLE,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (lab_test_item_id) REFERENCES lab_test_items(id) ON DELETE RESTRICT,
                FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ");

        // 10. ordered_imaging_exams (已开具检查申请表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ordered_imaging_exams (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                medical_record_id INTEGER NOT NULL,
                appointment_id INTEGER NOT NULL,
                patient_id INTEGER NOT NULL,
                imaging_exam_item_id INTEGER NOT NULL,
                ordered_by_doctor_id INTEGER NOT NULL,
                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'processing', 'completed', 'cancelled')),
                report_text TEXT NULLABLE,
                image_attachment_path TEXT NULLABLE,
                completed_at TEXT NULLABLE,
                completed_by_user_id INTEGER NULLABLE,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (imaging_exam_item_id) REFERENCES imaging_exam_items(id) ON DELETE RESTRICT,
                FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ");

        // 11. prescriptions (处方表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS prescriptions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                medical_record_id INTEGER NOT NULL,
                appointment_id INTEGER NOT NULL,
                patient_id INTEGER NOT NULL,
                doctor_id INTEGER NOT NULL,
                prescription_text TEXT NOT NULL,
                status TEXT DEFAULT 'pending_pharmacy' CHECK(status IN ('pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled')),
                dispensed_at TEXT NULLABLE,
                dispensed_by_pharmacist_id INTEGER NULLABLE,
                administered_at TEXT NULLABLE,
                administered_by_nurse_id INTEGER NULLABLE,
                nurse_signature TEXT NULLABLE,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (dispensed_by_pharmacist_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (administered_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ");

        // 12. notifications (系统通知表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id_receiver INTEGER NOT NULL,
                message TEXT NOT NULL,
                related_entity_type TEXT NULLABLE,
                related_entity_id INTEGER NULLABLE,
                is_read INTEGER DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE
            )
        ");

        // --- 创建触发器用于自动更新 updated_at 时间戳 ---
        $tables_with_updated_at = [
            'users', 'departments', 'patients', 'appointments',
            'medical_records', 'lab_test_items', 'imaging_exam_items',
            'ordered_lab_tests', 'ordered_imaging_exams', 'prescriptions'
        ];

        foreach ($tables_with_updated_at as $table) {
            $pdo->exec("
                CREATE TRIGGER IF NOT EXISTS trigger_update_{$table}_updated_at
                AFTER UPDATE ON {$table}
                FOR EACH ROW
                BEGIN
                    UPDATE {$table}
                    SET updated_at = CURRENT_TIMESTAMP
                    WHERE id = OLD.id;
                END;
            ");
        }
        // echo "调试信息：所有表和触发器创建完毕。\n"; // 生产环境应移除
        $pdo->commit(); // 提交事务
        // echo "调试信息：数据库架构初始化成功。\n"; // 生产环境应移除

    } catch (PDOException $e) {
        $pdo->rollBack(); // 如果发生错误，回滚事务
        // 记录详细错误到服务器日志
        error_log("数据库表结构初始化失败: " . $e->getMessage());
        // 向用户显示一个通用的错误消息
        die("数据库初始化过程中发生严重错误，请联系管理员。");
    }
}

?>
