<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本13 - 恢复数据库默认时间戳和触发器)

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
                // 对于本次回滚，我们主要关注时间戳字段的默认值和触发器是否正确
                // 如果之前的迁移导致了这些变化，重新初始化可能是最干净的方式
                // 但这里我们假设用户可能不想丢失数据，所以不强制重新初始化
                // 注意：如果之前的 schema 修改了时间戳列的 NOT NULL 等约束，这里可能无法完全恢复
                // 最好的做法是，如果时区功能一直有问题，就应该删除 clinic.sqlite 并重新设置。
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
        // 先删除所有表和触发器，确保一个干净的开始
        $tables_to_drop = ['notifications', 'prescription_details', 'prescriptions', 
                           'ordered_imaging_exams', 'ordered_lab_tests', 
                           'imaging_exam_items', 'imaging_exam_categories', 
                           'lab_test_items', 'lab_test_categories',
                           'vital_signs', 'medical_records', 'appointments', 
                           'patients', 'doctor_departments', 'users', 
                           'departments', 'settings', 'drugs', 'drug_categories'];
        foreach($tables_to_drop as $table){
            $pdo->exec("DROP TABLE IF EXISTS {$table}");
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at");
        }

        // 1. settings
        $default_hospital_name_for_init = '中心医院';
        $default_copyright_for_init = $default_hospital_name_for_init . ' 版权所有';
        $pdo->exec("
            CREATE TABLE settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                hospital_name TEXT NOT NULL DEFAULT '" . SQLite3::escapeString($default_hospital_name_for_init) . "',
                hospital_secondary_name TEXT NULLABLE,
                hospital_logo_path TEXT NULLABLE,
                timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai', /* 默认时区 */
                admin_username TEXT NOT NULL DEFAULT 'admin',
                admin_password_hash TEXT NULLABLE,
                initial_setup_complete INTEGER DEFAULT 0,
                copyright_text TEXT NULLABLE DEFAULT '" . SQLite3::escapeString($default_copyright_for_init) . "',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, /* 恢复数据库默认时间戳 */
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP  /* 恢复数据库默认时间戳 */
            )
        ");
        $insert_stmt = $pdo->prepare("INSERT INTO settings (admin_username, initial_setup_complete) VALUES (?, ?)");
        $insert_stmt->execute(['admin', 0]);
        
        // 2. departments
        $pdo->exec("
            CREATE TABLE departments ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                name TEXT UNIQUE NOT NULL, 
                description TEXT NULLABLE, 
                is_active INTEGER DEFAULT 1, 
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP 
            ) ");
        // 3. users
        $pdo->exec("
            CREATE TABLE users ( 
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
            ) ");
        // doctor_departments
        $pdo->exec("
            CREATE TABLE doctor_departments ( 
                user_id INTEGER NOT NULL, 
                department_id INTEGER NOT NULL, 
                PRIMARY KEY (user_id, department_id), 
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, 
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE 
            ) ");
        // 4. patients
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
            ) ");
        // 5. appointments
        $pdo->exec("
            CREATE TABLE appointments (
                id INTEGER PRIMARY KEY AUTOINCREMENT, patient_id INTEGER NOT NULL, department_id INTEGER NOT NULL, doctor_id INTEGER NULLABLE, 
                appointment_date TEXT NOT NULL, outpatient_id_prefix TEXT NOT NULL, outpatient_id_sequence INTEGER NOT NULL, full_outpatient_id TEXT UNIQUE NOT NULL, 
                status TEXT DEFAULT 'pending_payment' CHECK(status IN ('pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded')), 
                payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded', 'not_applicable')), 
                payment_confirmed_at TEXT NULLABLE, registered_by_user_id INTEGER NOT NULL, 
                refunded_at TEXT NULLABLE, refunded_by_user_id INTEGER NULLABLE, 
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT,
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL )");
        // 6. medical_records
        $pdo->exec("
            CREATE TABLE medical_records ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL UNIQUE, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, 
                chief_complaint TEXT, history_present_illness TEXT, past_medical_history TEXT, physical_examination TEXT, 
                preliminary_diagnosis_icd_code TEXT NULLABLE, preliminary_diagnosis_text TEXT, doctor_signature TEXT, 
                status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized')), 
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, 
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT 
            ) ");
        // 7. lab_test_categories & items
        $pdo->exec("CREATE TABLE lab_test_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE lab_test_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, unit TEXT NULLABLE, reference_range TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL ) ");
        // 8. imaging_exam_categories & items
        $pdo->exec("CREATE TABLE imaging_exam_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE imaging_exam_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, description TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL ) ");
        // 9. Drug Categories & Drugs
        $pdo->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(name) )");
        // 10. Ordered Lab Tests & Imaging Exams
        $pdo->exec("CREATE TABLE ordered_lab_tests ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, lab_test_item_id INTEGER NOT NULL, price_at_order REAL DEFAULT 0.00, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_sample', 'sampled', 'processing', 'completed', 'cancelled')), result_text TEXT NULLABLE, result_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (lab_test_item_id) REFERENCES lab_test_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE ordered_imaging_exams ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, imaging_exam_item_id INTEGER NOT NULL, price_at_order REAL DEFAULT 0.00, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_exam', 'processing', 'completed', 'cancelled')), report_text TEXT NULLABLE, image_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (imaging_exam_item_id) REFERENCES imaging_exam_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        // 11. Prescriptions & Prescription Details
        $pdo->exec("CREATE TABLE prescriptions ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, prescription_text TEXT NULLABLE, status TEXT DEFAULT 'pending_pharmacy' CHECK(status IN ('pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled')), payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded')), total_price REAL DEFAULT 0.00, dispensed_at TEXT NULLABLE, dispensed_by_pharmacist_id INTEGER NULLABLE, administered_at TEXT NULLABLE, administered_by_nurse_id INTEGER NULLABLE, nurse_signature TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (dispensed_by_pharmacist_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (administered_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE prescription_details ( id INTEGER PRIMARY KEY AUTOINCREMENT, prescription_id INTEGER NOT NULL, drug_id INTEGER NOT NULL, drug_name_at_order TEXT NOT NULL, strength_at_order TEXT NULLABLE, quantity INTEGER NOT NULL, unit_at_order TEXT NULLABLE, price_at_order REAL NOT NULL, dosage TEXT NULLABLE, frequency TEXT NULLABLE, route TEXT NULLABLE, notes TEXT NULLABLE, FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE, FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE RESTRICT )");
        // 12. Notifications
        $pdo->exec("CREATE TABLE notifications ( id INTEGER PRIMARY KEY AUTOINCREMENT, user_id_receiver INTEGER NOT NULL, message TEXT NOT NULL, related_entity_type TEXT NULLABLE, related_entity_id INTEGER NULLABLE, is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE ) ");
        // 13. Vital Signs
        $pdo->exec("CREATE TABLE vital_signs ( id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, recorded_by_nurse_id INTEGER NOT NULL, recorded_at TEXT DEFAULT CURRENT_TIMESTAMP, temperature REAL NULLABLE, bp_systolic INTEGER NULLABLE, bp_diastolic INTEGER NULLABLE, heart_rate INTEGER NULLABLE, respiratory_rate INTEGER NULLABLE, height REAL NULLABLE, weight REAL NULLABLE, oxygen_saturation REAL NULLABLE, notes TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (recorded_by_nurse_id) REFERENCES users(id) ON DELETE RESTRICT )");

        // 重新添加 updated_at 触发器
        $tables_with_updated_at = [
            'settings', 'departments', 'users', 'patients', 'appointments', 'medical_records', 
            'lab_test_categories', 'lab_test_items', 'imaging_exam_categories', 'imaging_exam_items',
            'drug_categories', 'drugs', 'ordered_lab_tests', 'ordered_imaging_exams', 
            'prescriptions', /* prescription_details 通常不直接更新，而是随主处方更新或重新创建 */
            'vital_signs'
        ];
        foreach ($tables_with_updated_at as $table) {
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at"); // 以防万一先删除
            $pdo->exec("
                CREATE TRIGGER trigger_update_{$table}_updated_at
                AFTER UPDATE ON {$table}
                FOR EACH ROW
                WHEN OLD.updated_at = NEW.updated_at OR NEW.updated_at IS NULL OR NEW.updated_at = '' 
                -- 只有当 updated_at 没有被显式设置，或者被错误地设置为空/旧值时，才触发更新
                -- 如果PHP代码中已经正确设置了 updated_at 为 get_utc_now_string()，则此触发器可能不需要
                -- 但保留它可以作为一种保险，或如果某些更新操作没有在PHP中设置updated_at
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
