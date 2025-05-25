<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本23 - 向appointments表添加initial_department_name和initial_department_type)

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
                $pdo_instance->beginTransaction();
                try {
                    // 检查 settings 表的列
                    $columns_settings = $pdo_instance->query("PRAGMA table_info(settings)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('updated_at', $columns_settings)) $pdo_instance->exec("ALTER TABLE settings ADD COLUMN updated_at TEXT DEFAULT CURRENT_TIMESTAMP");
                    if (!in_array('copyright_text', $columns_settings)) {
                        $current_hospital_name_stmt = $pdo_instance->query("SELECT hospital_name FROM settings WHERE id = 1 LIMIT 1");
                        $current_hospital_name_row = $current_hospital_name_stmt->fetch(PDO::FETCH_ASSOC);
                        $default_copyright = ($current_hospital_name_row && !empty($current_hospital_name_row['hospital_name'])) ? SQLite3::escapeString($current_hospital_name_row['hospital_name'] . ' 版权所有') : '版权所有，翻版必究。';
                        $pdo_instance->exec("ALTER TABLE settings ADD COLUMN copyright_text TEXT NULLABLE DEFAULT '" . $default_copyright . "'");
                    }
                    if (!in_array('last_no_id_patient_date', $columns_settings)) {
                        $pdo_instance->exec("ALTER TABLE settings ADD COLUMN last_no_id_patient_date TEXT NULLABLE");
                    }
                    if (!in_array('last_no_id_patient_sequence', $columns_settings)) {
                        $pdo_instance->exec("ALTER TABLE settings ADD COLUMN last_no_id_patient_sequence INTEGER DEFAULT 0");
                    }
                    // 新增：为 settings 表添加有身份证患者全局ID序列字段
                    if (!in_array('last_patient_uid_sequence', $columns_settings)) {
                        $pdo_instance->exec("ALTER TABLE settings ADD COLUMN last_patient_uid_sequence INTEGER DEFAULT 0");
                        error_log("数据库迁移：已向 settings 表添加 last_patient_uid_sequence 字段。");
                    }

                    // 检查 departments 表是否包含 type 和 registration_fee 字段
                    $columns_departments = $pdo_instance->query("PRAGMA table_info(departments)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('type', $columns_departments)) {
                        $pdo_instance->exec("ALTER TABLE departments ADD COLUMN type TEXT NOT NULL DEFAULT 'outpatient' CHECK(type IN ('outpatient', 'emergency'))");
                    }
                    if (!in_array('registration_fee', $columns_departments)) {
                        $pdo_instance->exec("ALTER TABLE departments ADD COLUMN registration_fee REAL DEFAULT 0.00 NOT NULL");
                        error_log("数据库迁移：已向 departments 表添加 registration_fee 字段。");
                    }

                    // 检查 doctor_departments 表
                    $stmt_doc_dept_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='doctor_departments'");
                    if ($stmt_doc_dept_check->fetch() === false) {
                        $pdo_instance->exec(" CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
                    }
                    
                    // 检查 appointments 表是否包含 initial_department_name 和 initial_department_type 字段
                    $columns_appointments = $pdo_instance->query("PRAGMA table_info(appointments)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('registration_fee_at_order', $columns_appointments)) {
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN registration_fee_at_order REAL DEFAULT 0.00");
                    }
                    if (!in_array('department_visit_sequence', $columns_appointments)) { 
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN department_visit_sequence TEXT NULLABLE");
                    }
                    if (!in_array('initial_department_name', $columns_appointments)) { // 新增检查
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN initial_department_name TEXT NULLABLE");
                        error_log("数据库迁移：已向 appointments 表添加 initial_department_name 字段。");
                    }
                    if (!in_array('initial_department_type', $columns_appointments)) { // 新增检查
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN initial_department_type TEXT NULLABLE CHECK(initial_department_type IN ('outpatient', 'emergency'))");
                        error_log("数据库迁移：已向 appointments 表添加 initial_department_type 字段。");
                    }

                    // 检查项目价格字段
                    $columns_lab_items = $pdo_instance->query("PRAGMA table_info(lab_test_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price', $columns_lab_items)) $pdo_instance->exec("ALTER TABLE lab_test_items ADD COLUMN price REAL DEFAULT 0.00");
                    $columns_img_items = $pdo_instance->query("PRAGMA table_info(imaging_exam_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price', $columns_img_items)) $pdo_instance->exec("ALTER TABLE imaging_exam_items ADD COLUMN price REAL DEFAULT 0.00");
                    $cols_ordered_lab = $pdo_instance->query("PRAGMA table_info(ordered_lab_tests)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price_at_order', $cols_ordered_lab)) $pdo_instance->exec("ALTER TABLE ordered_lab_tests ADD COLUMN price_at_order REAL DEFAULT 0.00");
                    $cols_ordered_img = $pdo_instance->query("PRAGMA table_info(ordered_imaging_exams)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price_at_order', $cols_ordered_img)) $pdo_instance->exec("ALTER TABLE ordered_imaging_exams ADD COLUMN price_at_order REAL DEFAULT 0.00");

                    // 检查药品相关表
                    $stmt_drug_cat_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drug_categories'");
                    if ($stmt_drug_cat_check->fetch() === false) {
                         $pdo_instance->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
                    }
                    $stmt_drugs_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drugs'");
                    if ($stmt_drugs_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(name) )");
                    }
                    
                    // 检查处方明细表
                    $stmt_presc_details_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='prescription_details'");
                    if ($stmt_presc_details_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE prescription_details (id INTEGER PRIMARY KEY AUTOINCREMENT, prescription_id INTEGER NOT NULL, drug_id INTEGER NOT NULL, drug_name_at_order TEXT NOT NULL, strength_at_order TEXT NULLABLE, quantity INTEGER NOT NULL, unit_at_order TEXT NULLABLE, price_at_order REAL NOT NULL, dosage TEXT NULLABLE, frequency TEXT NULLABLE, route TEXT NULLABLE, notes TEXT NULLABLE, FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE, FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE RESTRICT )");
                    }

                    // 检查生命体征表
                    $stmt_vitals_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='vital_signs'");
                    if ($stmt_vitals_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE vital_signs (id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, recorded_by_nurse_id INTEGER NOT NULL, recorded_at TEXT DEFAULT CURRENT_TIMESTAMP, temperature REAL NULLABLE, bp_systolic INTEGER NULLABLE, bp_diastolic INTEGER NULLABLE, heart_rate INTEGER NULLABLE, respiratory_rate INTEGER NULLABLE, height REAL NULLABLE, weight REAL NULLABLE, oxygen_saturation REAL NULLABLE, notes TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (recorded_by_nurse_id) REFERENCES users(id) ON DELETE RESTRICT)");
                    }

                    // 检查 patients 表是否包含 date_of_birth 字段
                    $columns_patients = $pdo_instance->query("PRAGMA table_info(patients)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('ethnicity', $columns_patients)) $pdo_instance->exec("ALTER TABLE patients ADD COLUMN ethnicity TEXT NULLABLE");
                    if (!in_array('fee_category', $columns_patients)) $pdo_instance->exec("ALTER TABLE patients ADD COLUMN fee_category TEXT NULLABLE");
                    if (!in_array('patient_uid', $columns_patients)) $pdo_instance->exec("ALTER TABLE patients ADD COLUMN patient_uid TEXT NULLABLE UNIQUE");
                    if (!in_array('date_of_birth', $columns_patients)) { // 新增检查
                        $pdo_instance->exec("ALTER TABLE patients ADD COLUMN date_of_birth TEXT NULLABLE");
                        error_log("数据库迁移：已向 patients 表添加 date_of_birth 字段。");
                    }
                    
                    // 检查并创建 disposal_items 表
                    $stmt_disposal_items_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='disposal_items'");
                    if ($stmt_disposal_items_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE disposal_items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, price REAL DEFAULT 0.00 NOT NULL, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT)");
                    }

                    // 检查并创建 ordered_disposal_items 表
                    $stmt_ordered_disposals_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='ordered_disposal_items'");
                    if ($stmt_ordered_disposals_check->fetch() === false) {
                        $pdo_instance->exec("
                            CREATE TABLE ordered_disposal_items (
                                id INTEGER PRIMARY KEY AUTOINCREMENT,
                                medical_record_id INTEGER NOT NULL,
                                appointment_id INTEGER NOT NULL,
                                patient_id INTEGER NOT NULL,
                                disposal_item_id INTEGER NOT NULL, -- 外键关联到 disposal_items 表
                                price_at_order REAL NOT NULL,     -- 开具时的价格
                                quantity INTEGER DEFAULT 1 NOT NULL, -- 数量 (通常为1，但可扩展)
                                notes TEXT NULLABLE,              -- 医生备注
                                ordered_by_doctor_id INTEGER NOT NULL,
                                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_execution', 'completed', 'cancelled')), -- pending:待收费, awaiting_execution:待执行(已收费), completed:已执行
                                executed_at TEXT NULLABLE,
                                executed_by_nurse_id INTEGER NULLABLE,
                                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                                FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
                                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                                FOREIGN KEY (disposal_item_id) REFERENCES disposal_items(id) ON DELETE RESTRICT,
                                FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT,
                                FOREIGN KEY (executed_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL
                            )
                        ");
                        error_log("数据库迁移：已创建 ordered_disposal_items 表。");
                    }
                    
                    $pdo_instance->commit();
                } catch (PDOException $e_alter_all) {
                    $pdo_instance->rollBack();
                    error_log("尝试向现有表添加字段或创建新表失败: " . $e_alter_all->getMessage() . " 可能需要重新初始化数据库。");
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
        $tables_to_drop = ['notifications', 'prescription_details', 'prescriptions', 
                           'ordered_imaging_exams', 'ordered_lab_tests', 
                           'ordered_disposal_items', // 新增
                           'imaging_exam_items', 'imaging_exam_categories', 
                           'lab_test_items', 'lab_test_categories',
                           'disposal_items', // 新增
                           'vital_signs', 'medical_records', 'appointments', 
                           'patients', 'doctor_departments', 'users', 
                           'departments', 'settings', 'drugs', 'drug_categories'];
        foreach($tables_to_drop as $table){
            $pdo->exec("DROP TABLE IF EXISTS {$table}");
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at");
        }

        // Settings (添加 last_no_id_patient_date, last_no_id_patient_sequence, last_patient_uid_sequence)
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
                last_no_id_patient_date TEXT NULLABLE,      
                last_no_id_patient_sequence INTEGER DEFAULT 0, 
                last_patient_uid_sequence INTEGER DEFAULT 0, -- 新增：有身份证患者全局序列
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP 
            )
        ");
        $insert_stmt = $pdo->prepare("INSERT INTO settings (admin_username, initial_setup_complete) VALUES (?, ?)");
        $insert_stmt->execute(['admin', 0]);

        // Departments (添加 type 和 registration_fee 字段)
        $pdo->exec("
            CREATE TABLE departments ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                name TEXT UNIQUE NOT NULL, 
                description TEXT NULLABLE, 
                type TEXT NOT NULL DEFAULT 'outpatient' CHECK(type IN ('outpatient', 'emergency')), 
                registration_fee REAL DEFAULT 0.00 NOT NULL, -- 新增挂号费字段
                is_active INTEGER DEFAULT 1, 
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP 
            ) 
        ");
        
        $pdo->exec("CREATE TABLE users ( id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, full_name TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')), department_id INTEGER NULLABLE, title TEXT NULLABLE, is_active INTEGER DEFAULT 1, theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
        
        // Patients (添加 date_of_birth 字段)
        $pdo->exec("
            CREATE TABLE patients ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                patient_uid TEXT NULLABLE UNIQUE, 
                id_card_number TEXT NULLABLE UNIQUE, 
                name TEXT NOT NULL, 
                date_of_birth TEXT NULLABLE, -- 新增出生日期
                age INTEGER NOT NULL, -- 年龄仍然保留，根据出生日期计算
                gender TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other')), 
                ethnicity TEXT NULLABLE, 
                fee_category TEXT NULLABLE, 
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

        // Appointments (添加 initial_department_name 和 initial_department_type 字段)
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
                department_visit_sequence TEXT NULLABLE, 
                initial_department_name TEXT NULLABLE,      -- 新增：首次挂号时的科室名称
                initial_department_type TEXT NULLABLE CHECK(initial_department_type IN ('outpatient', 'emergency')), -- 新增：首次挂号时的科室类型
                status TEXT DEFAULT 'pending_payment' CHECK(status IN ('pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded')), 
                payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded', 'not_applicable')), 
                payment_confirmed_at TEXT NULLABLE, 
                registration_fee_at_order REAL DEFAULT 0.00, 
                registered_by_user_id INTEGER NOT NULL, 
                refunded_at TEXT NULLABLE, 
                refunded_by_user_id INTEGER NULLABLE, 
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT, 
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL, 
                FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, 
                FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL 
            )
        ");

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

        // 新增：处置项目表 (disposal_items)
        $pdo->exec("
            CREATE TABLE disposal_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL,          -- 处置项目名称，如“石膏固定”，“清创缝合”
                description TEXT NULLABLE,        -- 描述
                price REAL DEFAULT 0.00 NOT NULL, -- 价格
                is_active INTEGER DEFAULT 1,      -- 是否激活
                created_by_user_id INTEGER NOT NULL, -- 创建人ID
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT
            )
        ");
        // 新增：已开具处置项目表 (ordered_disposal_items)
        $pdo->exec("
            CREATE TABLE ordered_disposal_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                medical_record_id INTEGER NOT NULL,
                appointment_id INTEGER NOT NULL,
                patient_id INTEGER NOT NULL,
                disposal_item_id INTEGER NOT NULL, 
                price_at_order REAL NOT NULL,     
                quantity INTEGER DEFAULT 1 NOT NULL, 
                notes TEXT NULLABLE,              
                ordered_by_doctor_id INTEGER NOT NULL,
                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_execution', 'completed', 'cancelled')), 
                executed_at TEXT NULLABLE,
                executed_by_nurse_id INTEGER NULLABLE,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE,
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (disposal_item_id) REFERENCES disposal_items(id) ON DELETE RESTRICT,
                FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (executed_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL
            )
        ");

        // 重新添加 updated_at 触发器
        $tables_with_updated_at = [
            'settings', 'departments', 'users', 'patients', 'appointments', 'medical_records', 
            'lab_test_categories', 'lab_test_items', 'imaging_exam_categories', 'imaging_exam_items',
            'drug_categories', 'drugs', 'ordered_lab_tests', 'ordered_imaging_exams', 
            'prescriptions', 
            'vital_signs', 'disposal_items', 'ordered_disposal_items'
        ];
        foreach ($tables_with_updated_at as $table) {
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at"); 
            $pdo->exec("
                CREATE TRIGGER trigger_update_{$table}_updated_at
                AFTER UPDATE ON {$table}
                FOR EACH ROW
                WHEN OLD.updated_at = NEW.updated_at OR NEW.updated_at IS NULL OR NEW.updated_at = '' 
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
