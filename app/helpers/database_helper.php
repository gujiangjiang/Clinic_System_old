<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本12 - 添加 vital_signs 表)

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

                    // 检查 doctor_departments 表
                    $stmt_doc_dept_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='doctor_departments'");
                    if ($stmt_doc_dept_check->fetch() === false) {
                        $pdo_instance->exec(" CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
                    }
                    
                    // 检查 appointments 表的退费相关字段
                    $columns_appt = $pdo_instance->query("PRAGMA table_info(appointments)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('payment_status', $columns_appt)) $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN payment_status TEXT DEFAULT 'pending'");
                    if (!in_array('refunded_at', $columns_appt)) $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN refunded_at TEXT NULLABLE");
                    if (!in_array('refunded_by_user_id', $columns_appt)) $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN refunded_by_user_id INTEGER NULLABLE REFERENCES users(id) ON DELETE SET NULL");

                    // 为检查检验项目添加价格字段 (如果不存在)
                    $columns_lab_items = $pdo_instance->query("PRAGMA table_info(lab_test_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price', $columns_lab_items)) $pdo_instance->exec("ALTER TABLE lab_test_items ADD COLUMN price REAL DEFAULT 0.00");
                    
                    $columns_img_items = $pdo_instance->query("PRAGMA table_info(imaging_exam_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price', $columns_img_items)) $pdo_instance->exec("ALTER TABLE imaging_exam_items ADD COLUMN price REAL DEFAULT 0.00");
                    
                    $cols_ordered_lab = $pdo_instance->query("PRAGMA table_info(ordered_lab_tests)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price_at_order', $cols_ordered_lab)) $pdo_instance->exec("ALTER TABLE ordered_lab_tests ADD COLUMN price_at_order REAL DEFAULT 0.00");
                    
                    $cols_ordered_img = $pdo_instance->query("PRAGMA table_info(ordered_imaging_exams)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price_at_order', $cols_ordered_img)) $pdo_instance->exec("ALTER TABLE ordered_imaging_exams ADD COLUMN price_at_order REAL DEFAULT 0.00");

                    // 检查药品相关表是否存在，不存在则创建
                    $stmt_drug_cat_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drug_categories'");
                    if ($stmt_drug_cat_check->fetch() === false) {
                         $pdo_instance->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
                    }
                    $stmt_drugs_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drugs'");
                    if ($stmt_drugs_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(name) )");
                    }
                    
                    // 检查并创建 prescription_details 表
                    $stmt_presc_details_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='prescription_details'");
                    if ($stmt_presc_details_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE prescription_details (id INTEGER PRIMARY KEY AUTOINCREMENT, prescription_id INTEGER NOT NULL, drug_id INTEGER NOT NULL, drug_name_at_order TEXT NOT NULL, strength_at_order TEXT NULLABLE, quantity INTEGER NOT NULL, unit_at_order TEXT NULLABLE, price_at_order REAL NOT NULL, dosage TEXT NULLABLE, frequency TEXT NULLABLE, route TEXT NULLABLE, notes TEXT NULLABLE, FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE, FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE RESTRICT )");
                    }

                    // 检查并创建 vital_signs 表
                    $stmt_vitals_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='vital_signs'");
                    if ($stmt_vitals_check->fetch() === false) {
                        $pdo_instance->exec("
                            CREATE TABLE vital_signs (
                                id INTEGER PRIMARY KEY AUTOINCREMENT,
                                appointment_id INTEGER NOT NULL,
                                patient_id INTEGER NOT NULL,
                                recorded_by_nurse_id INTEGER NOT NULL,
                                recorded_at TEXT DEFAULT CURRENT_TIMESTAMP,
                                temperature REAL NULLABLE,      -- 体温 (摄氏度)
                                bp_systolic INTEGER NULLABLE,   -- 收缩压 (mmHg)
                                bp_diastolic INTEGER NULLABLE,  -- 舒张压 (mmHg)
                                heart_rate INTEGER NULLABLE,    -- 心率 (次/分钟)
                                respiratory_rate INTEGER NULLABLE, -- 呼吸频率 (次/分钟)
                                height REAL NULLABLE,           -- 身高 (cm)
                                weight REAL NULLABLE,           -- 体重 (kg)
                                oxygen_saturation REAL NULLABLE, -- 血氧饱和度 (%)
                                notes TEXT NULLABLE,            -- 备注
                                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                                FOREIGN KEY (recorded_by_nurse_id) REFERENCES users(id) ON DELETE RESTRICT
                            )
                        ");
                        error_log("数据库迁移：已创建 vital_signs 表。");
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
        $tables_to_drop = ['notifications', 'prescription_details', 'prescriptions', 'ordered_imaging_exams', 'ordered_lab_tests', 
                           'imaging_exam_items', 'imaging_exam_categories', 'lab_test_items', 'lab_test_categories',
                           'medical_records', 'appointments', 'patients', 'doctor_departments', 'users', 
                           'departments', 'settings', 'drugs', 'drug_categories', 'vital_signs' /* 新增 */];
        foreach($tables_to_drop as $table){
            $pdo->exec("DROP TABLE IF EXISTS {$table}");
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at");
        }

        // Settings, Departments, Users, Doctor_Departments, Patients, Appointments, Medical_Records
        // LabTestCategories, LabTestItems, ImagingExamCategories, ImagingExamItems
        // DrugCategories, Drugs (这些表的CREATE语句与之前版本相同，此处省略以保持简洁)
        $default_hospital_name_for_init = '中心医院';
        $default_copyright_for_init = $default_hospital_name_for_init . ' 版权所有';
        $pdo->exec("CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, hospital_name TEXT NOT NULL DEFAULT '" . SQLite3::escapeString($default_hospital_name_for_init) . "', hospital_secondary_name TEXT NULLABLE, hospital_logo_path TEXT NULLABLE, timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai', admin_username TEXT NOT NULL DEFAULT 'admin', admin_password_hash TEXT NULLABLE, initial_setup_complete INTEGER DEFAULT 0, copyright_text TEXT NULLABLE DEFAULT '" . SQLite3::escapeString($default_copyright_for_init) . "', created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP )");
        $insert_stmt = $pdo->prepare("INSERT INTO settings (admin_username, initial_setup_complete) VALUES (?, ?)");
        $insert_stmt->execute(['admin', 0]);
        $pdo->exec("CREATE TABLE departments ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE users ( id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, full_name TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')), department_id INTEGER NULLABLE, title TEXT NULLABLE, is_active INTEGER DEFAULT 1, theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
        $pdo->exec("CREATE TABLE patients ( id INTEGER PRIMARY KEY AUTOINCREMENT, id_card_number TEXT NULLABLE UNIQUE, name TEXT NOT NULL, age INTEGER NOT NULL, gender TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other')), address TEXT NULLABLE, marital_status TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown')), phone_number TEXT NULLABLE, occupation TEXT NULLABLE, work_unit TEXT NULLABLE, first_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, last_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE appointments (id INTEGER PRIMARY KEY AUTOINCREMENT, patient_id INTEGER NOT NULL, department_id INTEGER NOT NULL, doctor_id INTEGER NULLABLE, appointment_date TEXT NOT NULL, outpatient_id_prefix TEXT NOT NULL, outpatient_id_sequence INTEGER NOT NULL, full_outpatient_id TEXT UNIQUE NOT NULL, status TEXT DEFAULT 'pending_payment' CHECK(status IN ('pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded')), payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded', 'not_applicable')), payment_confirmed_at TEXT NULLABLE, registered_by_user_id INTEGER NOT NULL, refunded_at TEXT NULLABLE, refunded_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL )");
        $pdo->exec("CREATE TABLE medical_records ( id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL UNIQUE, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, chief_complaint TEXT, history_present_illness TEXT, past_medical_history TEXT, physical_examination TEXT, preliminary_diagnosis_icd_code TEXT NULLABLE, preliminary_diagnosis_text TEXT, doctor_signature TEXT, status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT ) ");
        $pdo->exec("CREATE TABLE lab_test_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE lab_test_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, unit TEXT NULLABLE, reference_range TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE imaging_exam_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE imaging_exam_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, description TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(name) )");
        
        // Ordered Lab Tests & Imaging Exams (已更新status CHECK约束)
        $pdo->exec("CREATE TABLE ordered_lab_tests ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, lab_test_item_id INTEGER NOT NULL, price_at_order REAL DEFAULT 0.00, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_sample', 'sampled', 'processing', 'completed', 'cancelled')), result_text TEXT NULLABLE, result_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (lab_test_item_id) REFERENCES lab_test_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        $pdo->exec("CREATE TABLE ordered_imaging_exams ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, imaging_exam_item_id INTEGER NOT NULL, price_at_order REAL DEFAULT 0.00, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_exam', 'processing', 'completed', 'cancelled')), report_text TEXT NULLABLE, image_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (imaging_exam_item_id) REFERENCES imaging_exam_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        
        // Prescriptions (主表)
        $pdo->exec("CREATE TABLE prescriptions ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, 
            prescription_text TEXT NULLABLE, -- 这个字段可以保留用于医生手写处方或备注，或者移除
            status TEXT DEFAULT 'pending_pharmacy' CHECK(status IN ('pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled')), 
            payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded')), -- 新增药品支付状态
            total_price REAL DEFAULT 0.00, -- 处方总价 (冗余，但方便查询)
            dispensed_at TEXT NULLABLE, dispensed_by_pharmacist_id INTEGER NULLABLE, 
            administered_at TEXT NULLABLE, administered_by_nurse_id INTEGER NULLABLE, nurse_signature TEXT NULLABLE, 
            created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
            FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, 
            FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, 
            FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
            FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT, 
            FOREIGN KEY (dispensed_by_pharmacist_id) REFERENCES users(id) ON DELETE SET NULL, 
            FOREIGN KEY (administered_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL ) ");

        // 新增：处方明细表 (prescription_details)
        $pdo->exec("
            CREATE TABLE prescription_details (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                prescription_id INTEGER NOT NULL, -- 外键关联到 prescriptions 表
                drug_id INTEGER NOT NULL,         -- 外键关联到 drugs 表
                drug_name_at_order TEXT NOT NULL, -- 开具时的药品名 (冗余，但方便显示历史)
                strength_at_order TEXT NULLABLE,  -- 开具时的规格 (冗余)
                quantity INTEGER NOT NULL,        -- 数量 (例如 2盒, 10片)
                unit_at_order TEXT NULLABLE,      -- 单位 (如 盒、瓶、片，对应药品主数据中的包装单位)
                price_at_order REAL NOT NULL,     -- 开具时的单价 (单个包装单位的价格)
                dosage TEXT NULLABLE,             -- 用法：单次剂量 (如 1片, 10mg)
                frequency TEXT NULLABLE,          -- 频次 (如 Tid, Bid)
                route TEXT NULLABLE,              -- 给药途径 (如 口服)
                notes TEXT NULLABLE,              -- 医嘱备注 (针对此药品的特殊说明)
                FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE,
                FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE RESTRICT 
            )
        ");
        
        // Notifications
        $pdo->exec("CREATE TABLE notifications ( id INTEGER PRIMARY KEY AUTOINCREMENT, user_id_receiver INTEGER NOT NULL, message TEXT NOT NULL, related_entity_type TEXT NULLABLE, related_entity_id INTEGER NULLABLE, is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE ) ");

        // 新增：生命体征表 (vital_signs)
        $pdo->exec("
            CREATE TABLE vital_signs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                appointment_id INTEGER NOT NULL,      -- 关联到某次就诊
                patient_id INTEGER NOT NULL,          -- 关联到患者
                recorded_by_nurse_id INTEGER NOT NULL, -- 记录的护士ID
                recorded_at TEXT DEFAULT CURRENT_TIMESTAMP, -- 记录时间
                temperature REAL NULLABLE,            -- 体温 (摄氏度)
                bp_systolic INTEGER NULLABLE,         -- 收缩压 (mmHg)
                bp_diastolic INTEGER NULLABLE,        -- 舒张压 (mmHg)
                heart_rate INTEGER NULLABLE,          -- 心率 (次/分钟)
                respiratory_rate INTEGER NULLABLE,    -- 呼吸频率 (次/分钟)
                height REAL NULLABLE,                 -- 身高 (cm)
                weight REAL NULLABLE,                 -- 体重 (kg)
                oxygen_saturation REAL NULLABLE,      -- 血氧饱和度 (%)
                notes TEXT NULLABLE,                  -- 备注
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, -- 记录创建时间 (与recorded_at可能相同或略有差异)
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP, -- 记录更新时间 (如果允许修改)
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
                FOREIGN KEY (recorded_by_nurse_id) REFERENCES users(id) ON DELETE RESTRICT
            )
        ");

        $tables_with_updated_at = [
            'users', 'departments', 'patients', 'appointments',
            'medical_records', 'lab_test_items', 'imaging_exam_items',
            'ordered_lab_tests', 'ordered_imaging_exams', 'prescriptions', 'prescription_details',
            'lab_test_categories', 'imaging_exam_categories', 'settings',
            'drug_categories', 'drugs', 'vital_signs' // 新增表也加入触发器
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
