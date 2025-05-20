<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本2 - 添加检验/检查分类表)

// 引入数据库配置文件，这样我们就可以使用其中定义的常量
require_once __DIR__ . '/../../config/database.php';

/**
 * 获取 PDO 数据库连接实例。
 * 如果数据库文件或表不存在，则会自动尝试创建。
 *
 * @return PDO|null 返回 PDO 连接对象，如果失败则返回 null 或抛出异常。
 */
function get_pdo_connection() {
    static $pdo = null;

    if ($pdo === null) {
        try {
            if (!is_dir(DATA_DIR)) {
                if (!mkdir(DATA_DIR, 0755, true)) {
                    error_log("错误：无法创建 'data' 目录。请检查权限。");
                    die("系统错误：无法初始化数据存储目录，请联系管理员。");
                }
            }

            $db_exists = file_exists(DB_FILE_PATH);
            $pdo_instance = new PDO('sqlite:' . DB_FILE_PATH);
            $pdo_instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo_instance->exec('PRAGMA foreign_keys = ON;');

            if (!$db_exists) {
                initialize_database_schema($pdo_instance);
            } else {
                $stmt = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='settings'");
                if ($stmt->fetch() === false) {
                    initialize_database_schema($pdo_instance);
                }
                // 检查新表是否存在，如果不存在也尝试初始化 (这部分逻辑可以更精细)
                $stmt_lab_cat = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='lab_test_categories'");
                if ($stmt_lab_cat->fetch() === false) {
                    // 可能意味着是旧数据库，需要更复杂的迁移逻辑
                    // 为简化，这里如果核心表存在但分类表不存在，也重新初始化（会丢失数据）
                    // 更好的做法是单独的迁移脚本
                    // error_log("警告: 分类表不存在，可能需要数据库迁移。为确保结构完整，将尝试重新初始化。");
                    // initialize_database_schema($pdo_instance); // 谨慎使用，会重建所有表
                }
            }
            $pdo = $pdo_instance;
        } catch (PDOException $e) {
            error_log("数据库连接或初始化失败: " . $e->getMessage());
            die("数据库连接失败，请稍后重试或联系管理员。");
        }
    }
    return $pdo;
}

/**
 * 初始化数据库表结构和必要的初始数据。
 * @param PDO $pdo PDO 数据库连接对象。
 */
function initialize_database_schema(PDO $pdo) {
    try {
        $pdo->beginTransaction();

        // 1. settings
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                hospital_name TEXT NOT NULL DEFAULT '中心医院',
                hospital_secondary_name TEXT NULLABLE,
                hospital_logo_path TEXT NULLABLE,
                timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai',
                admin_username TEXT NOT NULL DEFAULT 'admin',
                admin_password_hash TEXT NULLABLE,
                initial_setup_complete INTEGER DEFAULT 0
            )
        ");
        $stmt_settings_check = $pdo->query("SELECT COUNT(*) FROM settings");
        if ($stmt_settings_check->fetchColumn() == 0) {
            $insert_stmt = $pdo->prepare("INSERT INTO settings (hospital_name, admin_username, initial_setup_complete) VALUES (?, ?, ?)");
            $insert_stmt->execute(['中心医院', 'admin', 0]);
        }

        // 2. departments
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

        // 3. users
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

        // 4. patients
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

        // 5. appointments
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

        // 6. medical_records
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

        // 7. lab_test_categories (新表: 检验分类表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS lab_test_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // 8. lab_test_items (修改: 检验项目字典表)
        $pdo->exec("DROP TABLE IF EXISTS lab_test_items"); // 先删除旧表以修改结构
        $pdo->exec("
            CREATE TABLE lab_test_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                category_id INTEGER NULLABLE, -- 修改: category -> category_id
                unit TEXT NULLABLE,
                reference_range TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_by_user_id INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL -- 新增外键
            )
        ");

        // 9. imaging_exam_categories (新表: 检查分类表)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS imaging_exam_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // 10. imaging_exam_items (修改: 检查项目字典表)
        $pdo->exec("DROP TABLE IF EXISTS imaging_exam_items"); // 先删除旧表以修改结构
        $pdo->exec("
            CREATE TABLE imaging_exam_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                category_id INTEGER NULLABLE, -- 修改: category -> category_id
                description TEXT NULLABLE, -- 项目本身的描述
                is_active INTEGER DEFAULT 1,
                created_by_user_id INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL -- 新增外键
            )
        ");

        // 11. ordered_lab_tests (已开具检验申请表) - 结构不变，但依赖 lab_test_items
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

        // 12. ordered_imaging_exams (已开具检查申请表) - 结构不变，但依赖 imaging_exam_items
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

        // 13. prescriptions (处方表)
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

        // 14. notifications (系统通知表)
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
            'ordered_lab_tests', 'ordered_imaging_exams', 'prescriptions',
            'lab_test_categories', 'imaging_exam_categories' // 新增分类表
        ];

        foreach ($tables_with_updated_at as $table) {
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at"); // 先删除旧触发器
            $pdo->exec("
                CREATE TRIGGER trigger_update_{$table}_updated_at
                AFTER UPDATE ON {$table}
                FOR EACH ROW
                BEGIN
                    UPDATE {$table}
                    SET updated_at = CURRENT_TIMESTAMP
                    WHERE id = OLD.id;
                END;
            ");
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("数据库表结构初始化失败: " . $e->getMessage());
        die("数据库初始化过程中发生严重错误，请联系管理员。");
    }
}
?>
