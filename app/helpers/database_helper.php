<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本7 - 为appointments表添加退费相关字段)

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
                // 检查核心表和关键列是否存在，如果不存在，则可能需要重新初始化或迁移
                $stmt_settings_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='settings'");
                if ($stmt_settings_check->fetch() === false) {
                    initialize_database_schema($pdo_instance); // 核心表不存在，重新初始化
                } else {
                    // 检查 settings 表的列
                    $columns_stmt_settings = $pdo_instance->query("PRAGMA table_info(settings)");
                    $columns_settings = $columns_stmt_settings->fetchAll(PDO::FETCH_COLUMN, 1);
                    $missing_settings_cols = [];
                    if (!in_array('updated_at', $columns_settings)) $missing_settings_cols[] = "ALTER TABLE settings ADD COLUMN updated_at TEXT DEFAULT CURRENT_TIMESTAMP";
                    if (!in_array('copyright_text', $columns_settings)) {
                        $current_hospital_name_stmt = $pdo_instance->query("SELECT hospital_name FROM settings WHERE id = 1 LIMIT 1");
                        $current_hospital_name_row = $current_hospital_name_stmt->fetch(PDO::FETCH_ASSOC);
                        $default_copyright = ($current_hospital_name_row && !empty($current_hospital_name_row['hospital_name'])) ? SQLite3::escapeString($current_hospital_name_row['hospital_name'] . ' 版权所有') : '版权所有，翻版必究。';
                        $missing_settings_cols[] = "ALTER TABLE settings ADD COLUMN copyright_text TEXT NULLABLE DEFAULT '" . $default_copyright . "'";
                    }
                    if (!empty($missing_settings_cols)) {
                        try { $pdo_instance->beginTransaction(); foreach ($missing_settings_cols as $alter_sql) $pdo_instance->exec($alter_sql); $pdo_instance->commit(); error_log("数据库迁移：已向 settings 表添加字段。"); }
                        catch (PDOException $e_alter) { $pdo_instance->rollBack(); error_log("迁移 settings 表失败: " . $e_alter->getMessage());}
                    }

                    // 检查 doctor_departments 表
                    $stmt_doc_dept_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='doctor_departments'");
                    if ($stmt_doc_dept_check->fetch() === false) {
                        try { $pdo_instance->exec(" CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) "); error_log("数据库迁移：已创建 doctor_departments 表。"); }
                        catch (PDOException $e_create_dd) { error_log("创建 doctor_departments 表失败: " . $e_create_dd->getMessage());}
                    }
                    
                    // 检查 appointments 表是否包含新的退费相关字段
                    $columns_stmt_appt = $pdo_instance->query("PRAGMA table_info(appointments)");
                    $columns_appt = $columns_stmt_appt->fetchAll(PDO::FETCH_COLUMN, 1);
                    $missing_appt_cols = [];
                    if (!in_array('payment_status', $columns_appt)) $missing_appt_cols[] = "ALTER TABLE appointments ADD COLUMN payment_status TEXT DEFAULT 'pending'";
                    if (!in_array('refunded_at', $columns_appt)) $missing_appt_cols[] = "ALTER TABLE appointments ADD COLUMN refunded_at TEXT NULLABLE";
                    if (!in_array('refunded_by_user_id', $columns_appt)) $missing_appt_cols[] = "ALTER TABLE appointments ADD COLUMN refunded_by_user_id INTEGER NULLABLE REFERENCES users(id) ON DELETE SET NULL";
                    
                    if (!empty($missing_appt_cols)) {
                        try {
                            $pdo_instance->beginTransaction();
                            foreach ($missing_appt_cols as $alter_sql_appt) {
                                $pdo_instance->exec($alter_sql_appt);
                                error_log("数据库迁移：已执行 (appointments): " . $alter_sql_appt);
                            }
                            $pdo_instance->commit();
                        } catch (PDOException $e_alter_appt) {
                            $pdo_instance->rollBack();
                            error_log("尝试向 appointments 表添加退费字段失败: " . $e_alter_appt->getMessage() . " 可能需要重新初始化数据库。");
                            // initialize_database_schema($pdo_instance); // 谨慎使用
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
        $default_hospital_name_for_init = '中心医院';
        $default_copyright_for_init = $default_hospital_name_for_init . ' 版权所有';
        $pdo->exec("
            CREATE TABLE settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                hospital_name TEXT NOT NULL DEFAULT '" . SQLite3::escapeString($default_hospital_name_for_init) . "',
                hospital_secondary_name TEXT NULLABLE,
                hospital_logo_path TEXT NULLABLE,
                timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai',
                admin_username TEXT NOT NULL DEFAULT 'admin',
                admin_password_hash TEXT NULLABLE,
                initial_setup_complete INTEGER DEFAULT 0,
                copyright_text TEXT NULLABLE DEFAULT '" . SQLite3::escapeString($default_copyright_for_init) . "',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $insert_stmt = $pdo->prepare("INSERT INTO settings (admin_username, initial_setup_complete) VALUES (?, ?)");
        $insert_stmt->execute(['admin', 0]);
        
        // 2. departments (结构不变)
        $pdo->exec("DROP TABLE IF EXISTS departments");
        $pdo->exec(" CREATE TABLE departments ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");

        // 3. users (结构不变)
        $pdo->exec("DROP TABLE IF EXISTS users");
        $pdo->exec(" CREATE TABLE users ( id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, full_name TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')), department_id INTEGER NULLABLE, title TEXT NULLABLE, is_active INTEGER DEFAULT 1, theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ) ");
        
        // doctor_departments (结构不变)
        $pdo->exec("DROP TABLE IF EXISTS doctor_departments");
        $pdo->exec(" CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
        
        // 4. patients (结构不变)
        $pdo->exec("DROP TABLE IF EXISTS patients");
        $pdo->exec(" CREATE TABLE patients ( id INTEGER PRIMARY KEY AUTOINCREMENT, id_card_number TEXT NULLABLE UNIQUE, name TEXT NOT NULL, age INTEGER NOT NULL, gender TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other')), address TEXT NULLABLE, marital_status TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown')), phone_number TEXT NULLABLE, occupation TEXT NULLABLE, work_unit TEXT NULLABLE, first_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, last_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");

        // 5. appointments (结构修改)
        $pdo->exec("DROP TABLE IF EXISTS appointments");
        $pdo->exec("
            CREATE TABLE appointments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                patient_id INTEGER NOT NULL,
                department_id INTEGER NOT NULL,
                doctor_id INTEGER NULLABLE,
                appointment_date TEXT NOT NULL, -- YYYY-MM-DD
                outpatient_id_prefix TEXT NOT NULL, -- YYMMDD
                outpatient_id_sequence INTEGER NOT NULL, -- 当日流水号
                full_outpatient_id TEXT UNIQUE NOT NULL, -- 完整门诊号 YYMMDDXXXX
                status TEXT DEFAULT 'pending_payment' CHECK(status IN ('pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded')), -- 增加了退费相关状态
                payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded', 'not_applicable')), -- 新增支付状态
                payment_confirmed_at TEXT NULLABLE,
                registered_by_user_id INTEGER NOT NULL,
                refunded_at TEXT NULLABLE, -- 新增
                refunded_by_user_id INTEGER NULLABLE, -- 新增
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL -- 新增外键
            )
        ");

        // ... (其他表 medical_records, lab_test_categories, lab_test_items, etc. 结构不变, 此处省略以保持简洁) ...
        $pdo->exec("DROP TABLE IF EXISTS medical_records");
        $pdo->exec(" CREATE TABLE medical_records ( id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL UNIQUE, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, chief_complaint TEXT, history_present_illness TEXT, past_medical_history TEXT, physical_examination TEXT, preliminary_diagnosis_icd_code TEXT NULLABLE, preliminary_diagnosis_text TEXT, doctor_signature TEXT, status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT ) ");
        $pdo->exec("DROP TABLE IF EXISTS lab_test_categories");
        $pdo->exec(" CREATE TABLE lab_test_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("DROP TABLE IF EXISTS lab_test_items");
        $pdo->exec(" CREATE TABLE lab_test_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, unit TEXT NULLABLE, reference_range TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL ) ");
        $pdo->exec("DROP TABLE IF EXISTS imaging_exam_categories");
        $pdo->exec(" CREATE TABLE imaging_exam_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("DROP TABLE IF EXISTS imaging_exam_items");
        $pdo->exec(" CREATE TABLE imaging_exam_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL ) ");
        $pdo->exec("DROP TABLE IF EXISTS ordered_lab_tests");
        $pdo->exec(" CREATE TABLE ordered_lab_tests ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, lab_test_item_id INTEGER NOT NULL, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'sampled', 'processing', 'completed', 'cancelled')), result_text TEXT NULLABLE, result_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (lab_test_item_id) REFERENCES lab_test_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        $pdo->exec("DROP TABLE IF EXISTS ordered_imaging_exams");
        $pdo->exec(" CREATE TABLE ordered_imaging_exams ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, imaging_exam_item_id INTEGER NOT NULL, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'processing', 'completed', 'cancelled')), report_text TEXT NULLABLE, image_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (imaging_exam_item_id) REFERENCES imaging_exam_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        $pdo->exec("DROP TABLE IF EXISTS prescriptions");
        $pdo->exec(" CREATE TABLE prescriptions ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, prescription_text TEXT NOT NULL, status TEXT DEFAULT 'pending_pharmacy' CHECK(status IN ('pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled')), dispensed_at TEXT NULLABLE, dispensed_by_pharmacist_id INTEGER NULLABLE, administered_at TEXT NULLABLE, administered_by_nurse_id INTEGER NULLABLE, nurse_signature TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (dispensed_by_pharmacist_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (administered_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        $pdo->exec("DROP TABLE IF EXISTS notifications");
        $pdo->exec(" CREATE TABLE notifications ( id INTEGER PRIMARY KEY AUTOINCREMENT, user_id_receiver INTEGER NOT NULL, message TEXT NOT NULL, related_entity_type TEXT NULLABLE, related_entity_id INTEGER NULLABLE, is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE ) ");


        $tables_with_updated_at = [
            'users', 'departments', 'patients', 'appointments',
            'medical_records', 'lab_test_items', 'imaging_exam_items',
            'ordered_lab_tests', 'ordered_imaging_exams', 'prescriptions',
            'lab_test_categories', 'imaging_exam_categories', 'settings'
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
