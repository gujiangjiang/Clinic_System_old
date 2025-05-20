<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本10 - 更新已开具项目表的状态约束)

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
                // 简化迁移：如果核心表存在，尝试添加新列/表
                // 注意：对于 CHECK constraint 的修改，ALTER TABLE 不直接支持修改约束。
                // 最可靠的方法是重新创建表，这意味着如果不是全新安装，数据会丢失。
                // 或者使用更复杂的 SQLite 迁移步骤（重命名旧表，创建新表，复制数据，删除旧表）。
                // 为确保此开发项目的结构正确性，initialize_database_schema 会 DROP 和 RECREATE。
                // 如果需要保留数据，则需要手动迁移或使用更高级的迁移工具。
                $stmt_settings_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='settings'");
                if ($stmt_settings_check->fetch() === false) {
                    initialize_database_schema($pdo_instance); 
                } else {
                    // 这里可以添加对特定表结构是否符合最新版本的检查，
                    // 如果不符合，可能需要提示用户重新初始化或执行迁移脚本。
                    // 例如，检查 ordered_lab_tests 的 status 约束是否已更新。
                    // 由于 ALTER TABLE 对 CHECK 约束的修改有限，这里我们依赖于 initialize_database_schema 中的 DROP/CREATE。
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
        $tables_to_drop = ['notifications', 'prescriptions', 'ordered_imaging_exams', 'ordered_lab_tests', 
                           'imaging_exam_items', 'imaging_exam_categories', 'lab_test_items', 'lab_test_categories',
                           'medical_records', 'appointments', 'patients', 'doctor_departments', 'users', 
                           'departments', 'settings', 'drugs', 'drug_categories'];
        foreach($tables_to_drop as $table){
            $pdo->exec("DROP TABLE IF EXISTS {$table}");
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at");
        }

        // Settings
        $default_hospital_name_for_init = '中心医院';
        $default_copyright_for_init = $default_hospital_name_for_init . ' 版权所有';
        $pdo->exec("CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, hospital_name TEXT NOT NULL DEFAULT '" . SQLite3::escapeString($default_hospital_name_for_init) . "', hospital_secondary_name TEXT NULLABLE, hospital_logo_path TEXT NULLABLE, timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai', admin_username TEXT NOT NULL DEFAULT 'admin', admin_password_hash TEXT NULLABLE, initial_setup_complete INTEGER DEFAULT 0, copyright_text TEXT NULLABLE DEFAULT '" . SQLite3::escapeString($default_copyright_for_init) . "', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP )");
        $insert_stmt = $pdo->prepare("INSERT INTO settings (admin_username, initial_setup_complete) VALUES (?, ?)");
        $insert_stmt->execute(['admin', 0]);
        
        // Departments, Users, Doctor_Departments, Patients
        $pdo->exec("CREATE TABLE departments ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE users ( id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, full_name TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')), department_id INTEGER NULLABLE, title TEXT NULLABLE, is_active INTEGER DEFAULT 1, theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
        $pdo->exec("CREATE TABLE patients ( id INTEGER PRIMARY KEY AUTOINCREMENT, id_card_number TEXT NULLABLE UNIQUE, name TEXT NOT NULL, age INTEGER NOT NULL, gender TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other')), address TEXT NULLABLE, marital_status TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown')), phone_number TEXT NULLABLE, occupation TEXT NULLABLE, work_unit TEXT NULLABLE, first_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, last_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        
        // Appointments (已包含退费字段)
        $pdo->exec("CREATE TABLE appointments (id INTEGER PRIMARY KEY AUTOINCREMENT, patient_id INTEGER NOT NULL, department_id INTEGER NOT NULL, doctor_id INTEGER NULLABLE, appointment_date TEXT NOT NULL, outpatient_id_prefix TEXT NOT NULL, outpatient_id_sequence INTEGER NOT NULL, full_outpatient_id TEXT UNIQUE NOT NULL, status TEXT DEFAULT 'pending_payment' CHECK(status IN ('pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded')), payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded', 'not_applicable')), payment_confirmed_at TEXT NULLABLE, registered_by_user_id INTEGER NOT NULL, refunded_at TEXT NULLABLE, refunded_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL )");
        
        // Medical Records
        $pdo->exec("CREATE TABLE medical_records ( id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL UNIQUE, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, chief_complaint TEXT, history_present_illness TEXT, past_medical_history TEXT, physical_examination TEXT, preliminary_diagnosis_icd_code TEXT NULLABLE, preliminary_diagnosis_text TEXT, doctor_signature TEXT, status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT ) ");
        
        // Lab Test Categories & Items (Items 包含 price)
        $pdo->exec("CREATE TABLE lab_test_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE lab_test_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, unit TEXT NULLABLE, reference_range TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL ) ");
        
        // Imaging Exam Categories & Items (Items 包含 price)
        $pdo->exec("CREATE TABLE imaging_exam_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE imaging_exam_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, description TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL ) ");
        
        // Drug Categories & Drugs
        $pdo->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(name) )");
        
        // Ordered Lab Tests (更新 status CHECK 约束)
        $pdo->exec("CREATE TABLE ordered_lab_tests ( 
            id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, 
            patient_id INTEGER NOT NULL, lab_test_item_id INTEGER NOT NULL, price_at_order REAL DEFAULT 0.00, 
            ordered_by_doctor_id INTEGER NOT NULL, 
            status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_sample', 'sampled', 'processing', 'completed', 'cancelled')), /* 更新状态 */
            result_text TEXT NULLABLE, result_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, 
            completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
            FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, 
            FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, 
            FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
            FOREIGN KEY (lab_test_item_id) REFERENCES lab_test_items(id) ON DELETE RESTRICT, 
            FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, 
            FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL 
        ) ");
        
        // Ordered Imaging Exams (更新 status CHECK 约束)
        $pdo->exec("CREATE TABLE ordered_imaging_exams ( 
            id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, 
            patient_id INTEGER NOT NULL, imaging_exam_item_id INTEGER NOT NULL, price_at_order REAL DEFAULT 0.00, 
            ordered_by_doctor_id INTEGER NOT NULL, 
            status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_exam', 'processing', 'completed', 'cancelled')), /* 更新状态 */
            report_text TEXT NULLABLE, image_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, 
            completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
            FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, 
            FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, 
            FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
            FOREIGN KEY (imaging_exam_item_id) REFERENCES imaging_exam_items(id) ON DELETE RESTRICT, 
            FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, 
            FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL 
        ) ");
        
        // Prescriptions
        $pdo->exec("CREATE TABLE prescriptions ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, prescription_text TEXT NOT NULL, status TEXT DEFAULT 'pending_pharmacy' CHECK(status IN ('pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled')), dispensed_at TEXT NULLABLE, dispensed_by_pharmacist_id INTEGER NULLABLE, administered_at TEXT NULLABLE, administered_by_nurse_id INTEGER NULLABLE, nurse_signature TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (dispensed_by_pharmacist_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (administered_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        
        // Notifications
        $pdo->exec("CREATE TABLE notifications ( id INTEGER PRIMARY KEY AUTOINCREMENT, user_id_receiver INTEGER NOT NULL, message TEXT NOT NULL, related_entity_type TEXT NULLABLE, related_entity_id INTEGER NULLABLE, is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE ) ");

        $tables_with_updated_at = [
            'users', 'departments', 'patients', 'appointments',
            'medical_records', 'lab_test_items', 'imaging_exam_items',
            'ordered_lab_tests', 'ordered_imaging_exams', 'prescriptions',
            'lab_test_categories', 'imaging_exam_categories', 'settings',
            'drug_categories', 'drugs'
        ];
        foreach ($tables_with_updated_at as $table) {
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at");
            $pdo->exec("CREATE TRIGGER trigger_update_{$table}_updated_at AFTER UPDATE ON {$table} FOR EACH ROW BEGIN UPDATE {$table} SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END;");
        }
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log("数据库表结构初始化失败: " . $e->getMessage());
        die("数据库初始化过程中发生严重错误，请联系管理员。");
    }
}
?>
