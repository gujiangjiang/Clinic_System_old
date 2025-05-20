<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本5 - 医生多科室支持)

require_once __DIR__ . '/../../config/database.php';

function get_pdo_connection() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            if (!is_dir(DATA_DIR)) {
                if (!mkdir(DATA_DIR, 0755, true)) {
                    error_log("错误：无法创建 'data' 目录。");
                    die("系统错误：无法初始化数据存储目录。");
                }
            }
            $db_exists = file_exists(DB_FILE_PATH);
            $pdo_instance = new PDO('sqlite:' . DB_FILE_PATH);
            $pdo_instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo_instance->exec('PRAGMA foreign_keys = ON;');
            
            if (!$db_exists) {
                initialize_database_schema($pdo_instance);
            } else {
                $stmt_settings_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='settings'");
                if ($stmt_settings_check->fetch() === false) {
                    initialize_database_schema($pdo_instance);
                } else {
                    // 检查 settings 表的列
                    $columns_stmt = $pdo_instance->query("PRAGMA table_info(settings)");
                    $columns = $columns_stmt->fetchAll(PDO::FETCH_COLUMN, 1);
                    $missing_settings_columns = [];
                    if (!in_array('updated_at', $columns)) {
                        $missing_settings_columns[] = "ALTER TABLE settings ADD COLUMN updated_at TEXT DEFAULT CURRENT_TIMESTAMP";
                    }
                    if (!in_array('copyright_text', $columns)) {
                        $missing_settings_columns[] = "ALTER TABLE settings ADD COLUMN copyright_text TEXT NULLABLE DEFAULT '版权所有'";
                    }
                    if (!empty($missing_settings_columns)) {
                        try {
                            $pdo_instance->beginTransaction();
                            foreach ($missing_settings_columns as $alter_sql) {
                                $pdo_instance->exec($alter_sql);
                                error_log("数据库迁移：已执行 (settings): " . $alter_sql);
                            }
                            $pdo_instance->commit();
                        } catch (PDOException $e_alter) {
                            $pdo_instance->rollBack();
                            error_log("尝试向 settings 表添加缺失字段失败: " . $e_alter->getMessage());
                        }
                    }

                    // 检查 doctor_departments 表是否存在
                    $stmt_doc_dept_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='doctor_departments'");
                    if ($stmt_doc_dept_check->fetch() === false) {
                        // 如果不存在，尝试创建它 (更安全的迁移)
                        try {
                            $pdo_instance->exec("
                                CREATE TABLE doctor_departments (
                                    user_id INTEGER NOT NULL,
                                    department_id INTEGER NOT NULL,
                                    PRIMARY KEY (user_id, department_id),
                                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                                    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
                                )
                            ");
                            error_log("数据库迁移：已创建 doctor_departments 表。");
                        } catch (PDOException $e_create_dd) {
                             error_log("尝试创建 doctor_departments 表失败: " . $e_create_dd->getMessage());
                        }
                    }
                }
            }
            $pdo = $pdo_instance;
        } catch (PDOException $e) {
            error_log("数据库连接或初始化失败: " . $e->getMessage());
            die("数据库连接失败。");
        }
    }
    return $pdo;
}

function initialize_database_schema(PDO $pdo) {
    try {
        $pdo->beginTransaction();

        // 1. settings
        $pdo->exec("DROP TABLE IF EXISTS settings");
        $pdo->exec("
            CREATE TABLE settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                hospital_name TEXT NOT NULL DEFAULT '中心医院',
                hospital_secondary_name TEXT NULLABLE,
                hospital_logo_path TEXT NULLABLE,
                timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai',
                admin_username TEXT NOT NULL DEFAULT 'admin',
                admin_password_hash TEXT NULLABLE,
                initial_setup_complete INTEGER DEFAULT 0,
                copyright_text TEXT NULLABLE DEFAULT '版权所有，翻版必究。',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $insert_stmt = $pdo->prepare("INSERT INTO settings (hospital_name, admin_username, initial_setup_complete, copyright_text) VALUES (?, ?, ?, ?)");
        $insert_stmt->execute(['中心医院', 'admin', 0, '版权所有，翻版必究。']);
        
        // 2. departments
        $pdo->exec("DROP TABLE IF EXISTS departments");
        $pdo->exec("
            CREATE TABLE departments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // 3. users
        $pdo->exec("DROP TABLE IF EXISTS users");
        $pdo->exec("
            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                full_name TEXT NOT NULL,
                role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')),
                department_id INTEGER NULLABLE, -- 保留用于非医生角色或医生的主/默认科室
                title TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')),
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
            )
        ");
        
        // 新增: doctor_departments (医生-科室关联表)
        $pdo->exec("DROP TABLE IF EXISTS doctor_departments");
        $pdo->exec("
            CREATE TABLE doctor_departments (
                user_id INTEGER NOT NULL,
                department_id INTEGER NOT NULL,
                PRIMARY KEY (user_id, department_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
            )
        ");

        // 4. patients ... (其他表结构保持不变，此处省略)
        $pdo->exec("DROP TABLE IF EXISTS patients");
        $pdo->exec("
            CREATE TABLE patients (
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
        $pdo->exec("DROP TABLE IF EXISTS appointments");
        $pdo->exec("
            CREATE TABLE appointments (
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
        $pdo->exec("DROP TABLE IF EXISTS medical_records");
        $pdo->exec("
            CREATE TABLE medical_records (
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
        $pdo->exec("DROP TABLE IF EXISTS lab_test_categories");
        $pdo->exec("
            CREATE TABLE lab_test_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("DROP TABLE IF EXISTS lab_test_items");
        $pdo->exec("
            CREATE TABLE lab_test_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                category_id INTEGER NULLABLE,
                unit TEXT NULLABLE,
                reference_range TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_by_user_id INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL
            )
        ");
        $pdo->exec("DROP TABLE IF EXISTS imaging_exam_categories");
        $pdo->exec("
            CREATE TABLE imaging_exam_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("DROP TABLE IF EXISTS imaging_exam_items");
        $pdo->exec("
            CREATE TABLE imaging_exam_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,
                category_id INTEGER NULLABLE,
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_by_user_id INTEGER NOT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL
            )
        ");
        $pdo->exec("DROP TABLE IF EXISTS ordered_lab_tests");
        $pdo->exec("
            CREATE TABLE ordered_lab_tests (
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
        $pdo->exec("DROP TABLE IF EXISTS ordered_imaging_exams");
        $pdo->exec("
            CREATE TABLE ordered_imaging_exams (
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
        $pdo->exec("DROP TABLE IF EXISTS prescriptions");
        $pdo->exec("
            CREATE TABLE prescriptions (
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
        $pdo->exec("DROP TABLE IF EXISTS notifications");
        $pdo->exec("
            CREATE TABLE notifications (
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


        $tables_with_updated_at = [
            'users', 'departments', 'patients', 'appointments',
            'medical_records', 'lab_test_items', 'imaging_exam_items',
            'ordered_lab_tests', 'ordered_imaging_exams', 'prescriptions',
            'lab_test_categories', 'imaging_exam_categories', 'settings'
            // doctor_departments 不需要 updated_at，因为它只是关联表
        ];

        foreach ($tables_with_updated_at as $table) {
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at");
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
