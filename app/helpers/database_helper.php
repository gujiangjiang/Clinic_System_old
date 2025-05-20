<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (版本8 - 添加药品管理和价格相关表/字段)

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
                    initialize_database_schema($pdo_instance); 
                } else {
                    // 尝试为现有表添加新列 (简化迁移)
                    $pdo_instance->beginTransaction();
                    try {
                        $columns_settings = $pdo_instance->query("PRAGMA table_info(settings)")->fetchAll(PDO::FETCH_COLUMN, 1);
                        if (!in_array('updated_at', $columns_settings)) $pdo_instance->exec("ALTER TABLE settings ADD COLUMN updated_at TEXT DEFAULT CURRENT_TIMESTAMP");
                        if (!in_array('copyright_text', $columns_settings)) {
                            $current_hospital_name_stmt = $pdo_instance->query("SELECT hospital_name FROM settings WHERE id = 1 LIMIT 1");
                            $current_hospital_name_row = $current_hospital_name_stmt->fetch(PDO::FETCH_ASSOC);
                            $default_copyright = ($current_hospital_name_row && !empty($current_hospital_name_row['hospital_name'])) ? SQLite3::escapeString($current_hospital_name_row['hospital_name'] . ' 版权所有') : '版权所有，翻版必究。';
                            $pdo_instance->exec("ALTER TABLE settings ADD COLUMN copyright_text TEXT NULLABLE DEFAULT '" . $default_copyright . "'");
                        }

                        $stmt_doc_dept_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='doctor_departments'");
                        if ($stmt_doc_dept_check->fetch() === false) {
                            $pdo_instance->exec(" CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
                        }
                        
                        $columns_appt = $pdo_instance->query("PRAGMA table_info(appointments)")->fetchAll(PDO::FETCH_COLUMN, 1);
                        if (!in_array('payment_status', $columns_appt)) $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN payment_status TEXT DEFAULT 'pending'");
                        if (!in_array('refunded_at', $columns_appt)) $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN refunded_at TEXT NULLABLE");
                        if (!in_array('refunded_by_user_id', $columns_appt)) $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN refunded_by_user_id INTEGER NULLABLE REFERENCES users(id) ON DELETE SET NULL");

                        // 为检查检验项目添加价格字段
                        $columns_lab_items = $pdo_instance->query("PRAGMA table_info(lab_test_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                        if (!in_array('price', $columns_lab_items)) $pdo_instance->exec("ALTER TABLE lab_test_items ADD COLUMN price REAL DEFAULT 0.00");
                        
                        $columns_img_items = $pdo_instance->query("PRAGMA table_info(imaging_exam_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                        if (!in_array('price', $columns_img_items)) $pdo_instance->exec("ALTER TABLE imaging_exam_items ADD COLUMN price REAL DEFAULT 0.00");

                        // 检查药品相关表是否存在，不存在则创建
                        $stmt_drug_cat_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drug_categories'");
                        if ($stmt_drug_cat_check->fetch() === false) {
                             $pdo->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
                        }
                        $stmt_drugs_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drugs'");
                        if ($stmt_drugs_check->fetch() === false) {
                            $pdo->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT)");
                        }
                        
                        $pdo_instance->commit();
                        error_log("数据库迁移检查完成。");
                    } catch (PDOException $e_alter_all) {
                        $pdo_instance->rollBack();
                        error_log("尝试向现有表添加字段或创建新表失败: " . $e_alter_all->getMessage() . " 可能需要重新初始化数据库。");
                        // initialize_database_schema($pdo_instance); // 极度谨慎使用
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

        // Drop all tables to ensure a clean slate for new structure
        $tables_to_drop = ['notifications', 'prescriptions', 'ordered_imaging_exams', 'ordered_lab_tests', 
                           'imaging_exam_items', 'imaging_exam_categories', 'lab_test_items', 'lab_test_categories',
                           'medical_records', 'appointments', 'patients', 'doctor_departments', 'users', 
                           'departments', 'settings', 'drugs', 'drug_categories'];
        foreach($tables_to_drop as $table){
            $pdo->exec("DROP TABLE IF EXISTS {$table}");
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at"); // 也删除旧触发器
        }

        // 1. settings
        $default_hospital_name_for_init = '中心医院';
        $default_copyright_for_init = $default_hospital_name_for_init . ' 版权所有';
        $pdo->exec("
            CREATE TABLE settings (
                id INTEGER PRIMARY KEY AUTOINCREMENT, hospital_name TEXT NOT NULL DEFAULT '" . SQLite3::escapeString($default_hospital_name_for_init) . "',
                hospital_secondary_name TEXT NULLABLE, hospital_logo_path TEXT NULLABLE, timezone TEXT NOT NULL DEFAULT 'Asia/Shanghai',
                admin_username TEXT NOT NULL DEFAULT 'admin', admin_password_hash TEXT NULLABLE, initial_setup_complete INTEGER DEFAULT 0,
                copyright_text TEXT NULLABLE DEFAULT '" . SQLite3::escapeString($default_copyright_for_init) . "',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP )");
        $insert_stmt = $pdo->prepare("INSERT INTO settings (admin_username, initial_setup_complete) VALUES (?, ?)");
        $insert_stmt->execute(['admin', 0]);
        
        // 2. departments
        $pdo->exec("CREATE TABLE departments ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        // 3. users
        $pdo->exec("CREATE TABLE users ( id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, full_name TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')), department_id INTEGER NULLABLE, title TEXT NULLABLE, is_active INTEGER DEFAULT 1, theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ) ");
        // doctor_departments
        $pdo->exec("CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
        // 4. patients
        $pdo->exec("CREATE TABLE patients ( id INTEGER PRIMARY KEY AUTOINCREMENT, id_card_number TEXT NULLABLE UNIQUE, name TEXT NOT NULL, age INTEGER NOT NULL, gender TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other')), address TEXT NULLABLE, marital_status TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown')), phone_number TEXT NULLABLE, occupation TEXT NULLABLE, work_unit TEXT NULLABLE, first_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, last_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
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
        $pdo->exec("CREATE TABLE medical_records ( id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL UNIQUE, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, chief_complaint TEXT, history_present_illness TEXT, past_medical_history TEXT, physical_examination TEXT, preliminary_diagnosis_icd_code TEXT NULLABLE, preliminary_diagnosis_text TEXT, doctor_signature TEXT, status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT ) ");
        // 7. lab_test_categories
        $pdo->exec("CREATE TABLE lab_test_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        // 8. lab_test_items
        $pdo->exec("CREATE TABLE lab_test_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, unit TEXT NULLABLE, reference_range TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL ) ");
        // 9. imaging_exam_categories
        $pdo->exec("CREATE TABLE imaging_exam_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        // 10. imaging_exam_items
        $pdo->exec("CREATE TABLE imaging_exam_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, description TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL ) ");
        
        // 新增：药品分类表 (drug_categories)
        $pdo->exec("
            CREATE TABLE drug_categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT UNIQUE NOT NULL, -- 例如：中药, 中成药, 西药
                description TEXT NULLABLE,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // 新增：药品信息表 (drugs)
        $pdo->exec("
            CREATE TABLE drugs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL, -- 药品商品名/常用名
                generic_name TEXT NULLABLE, -- 通用名/化学名
                manufacturer TEXT NULLABLE, -- 生产厂商
                dosage_form TEXT NULLABLE, -- 剂型 (片剂, 胶囊, 注射液, 颗粒等)
                strength TEXT NULLABLE, -- 规格/含量 (如 0.25g, 10mg/ml)
                unit TEXT NULLABLE, -- 包装单位 (如 盒, 瓶, 支)
                route_of_administration TEXT NULLABLE, -- 给药途径 (口服, 注射, 外用等)
                frequency TEXT NULLABLE, -- 用药频次建议 (如: 一日三次, 遵医嘱)
                category_id INTEGER NULLABLE, -- 外键，关联到 drug_categories
                price REAL DEFAULT 0.00, -- 单价 (例如每盒/每瓶的价格)
                is_prescription INTEGER DEFAULT 1, -- 是否处方药 (1=是, 0=否)
                is_restricted INTEGER DEFAULT 0, -- 是否限制药品/特殊管理药品 (如麻醉药品, 1=是, 0=否)
                stock INTEGER DEFAULT 0, -- 库存数量 (简单库存管理)
                notes TEXT NULLABLE, -- 备注，如用法用量特殊说明、存储条件等
                is_active INTEGER DEFAULT 1,
                created_by_user_id INTEGER NOT NULL, -- 创建人
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT
            )
        ");
        // 为 drugs 表的 name 和 manufacturer 组合添加唯一约束，防止同一厂商的同名药品重复
        // 或者仅对 name 做 UNIQUE，如果药品名本身应该是唯一的
        // $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_drug_name_manufacturer ON drugs (name, manufacturer)");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_drug_name ON drugs (name)");


        // 11. ordered_lab_tests (结构不变)
        $pdo->exec("CREATE TABLE ordered_lab_tests ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, lab_test_item_id INTEGER NOT NULL, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'sampled', 'processing', 'completed', 'cancelled')), result_text TEXT NULLABLE, result_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (lab_test_item_id) REFERENCES lab_test_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        // 12. ordered_imaging_exams (结构不变)
        $pdo->exec("CREATE TABLE ordered_imaging_exams ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, imaging_exam_item_id INTEGER NOT NULL, ordered_by_doctor_id INTEGER NOT NULL, status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'processing', 'completed', 'cancelled')), report_text TEXT NULLABLE, image_attachment_path TEXT NULLABLE, completed_at TEXT NULLABLE, completed_by_user_id INTEGER NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (imaging_exam_item_id) REFERENCES imaging_exam_items(id) ON DELETE RESTRICT, FOREIGN KEY (ordered_by_doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (completed_by_user_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        // 13. prescriptions (结构不变，但后续会与drugs表关联)
        $pdo->exec("CREATE TABLE prescriptions ( id INTEGER PRIMARY KEY AUTOINCREMENT, medical_record_id INTEGER NOT NULL, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, doctor_id INTEGER NOT NULL, prescription_text TEXT NOT NULL, status TEXT DEFAULT 'pending_pharmacy' CHECK(status IN ('pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled')), dispensed_at TEXT NULLABLE, dispensed_by_pharmacist_id INTEGER NULLABLE, administered_at TEXT NULLABLE, administered_by_nurse_id INTEGER NULLABLE, nurse_signature TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (dispensed_by_pharmacist_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY (administered_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL ) ");
        // 14. notifications (结构不变)
        $pdo->exec("CREATE TABLE notifications ( id INTEGER PRIMARY KEY AUTOINCREMENT, user_id_receiver INTEGER NOT NULL, message TEXT NOT NULL, related_entity_type TEXT NULLABLE, related_entity_id INTEGER NULLABLE, is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE ) ");

        $tables_with_updated_at = [
            'users', 'departments', 'patients', 'appointments',
            'medical_records', 'lab_test_items', 'imaging_exam_items',
            'ordered_lab_tests', 'ordered_imaging_exams', 'prescriptions',
            'lab_test_categories', 'imaging_exam_categories', 'settings',
            'drug_categories', 'drugs' // 新增表也加入触发器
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
