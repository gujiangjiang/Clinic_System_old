<?php
// 文件路径: app/helpers/database_helper.php
// 描述: 数据库连接和初始化辅助函数 (已集成新的患者ID流水号表)

require_once __DIR__ . '/../../config/database.php';

function get_pdo_connection() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            // 确保数据目录存在
            if (!is_dir(DATA_DIR)) {
                if (!mkdir(DATA_DIR, 0755, true)) {
                    error_log("错误：无法创建 'data' 目录。");
                    die("系统错误：无法初始化数据存储目录。");
                }
            }
            $db_exists = file_exists(DB_FILE_PATH);
            $pdo_instance = new PDO('sqlite:' . DB_FILE_PATH);
            $pdo_instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo_instance->exec('PRAGMA foreign_keys = ON;'); // 开启外键约束
            
            if (!$db_exists) {
                // 如果数据库文件不存在，则初始化表结构
                initialize_database_schema($pdo_instance);
            } else {
                // 如果数据库已存在，则执行结构迁移逻辑
                $pdo_instance->beginTransaction();
                try {
                    // =================================================================
                    // [核心修改] 检查并创建新的 patient_id_sequences 表
                    // =================================================================
                    $stmt_pid_seq_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='patient_id_sequences'");
                    if ($stmt_pid_seq_check->fetch() === false) {
                        // [修复] 移除SQLite不支持的COMMENT语法
                        $pdo_instance->exec("
                            CREATE TABLE `patient_id_sequences` (
                                `sequence_year` INT(4) NOT NULL,                -- 年份，例如 2025
                                `patient_type` TINYINT(1) NOT NULL,             -- 患者类型: 1=有身份证, 2=无身份证
                                `last_sequence` INT(11) NOT NULL DEFAULT 0,     -- 该年度该类型的最后一个流水号
                                PRIMARY KEY (`sequence_year`, `patient_type`)
                            )
                        ");
                        error_log("数据库迁移：已创建新的 patient_id_sequences 表用于生成患者ID。");
                    }
                    // 检查 medical_records 表, 新增 doctor_advice 字段
                    $cols_medical_records = $pdo_instance->query("PRAGMA table_info(medical_records)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('doctor_advice', $cols_medical_records)) {
                        $pdo_instance->exec("ALTER TABLE medical_records ADD COLUMN doctor_advice TEXT NULLABLE");
                        error_log("数据库迁移：已向 medical_records 表添加 doctor_advice 字段。");
                    }
                    // 检查 settings 表的列
                    $columns_settings = $pdo_instance->query("PRAGMA table_info(settings)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('updated_at', $columns_settings)) $pdo_instance->exec("ALTER TABLE settings ADD COLUMN updated_at TEXT DEFAULT CURRENT_TIMESTAMP");
                    if (!in_array('copyright_text', $columns_settings)) {
                        $current_hospital_name_stmt = $pdo_instance->query("SELECT hospital_name FROM settings WHERE id = 1 LIMIT 1");
                        $current_hospital_name_row = $current_hospital_name_stmt->fetch(PDO::FETCH_ASSOC);
                        $default_copyright = ($current_hospital_name_row && !empty($current_hospital_name_row['hospital_name'])) ? SQLite3::escapeString($current_hospital_name_row['hospital_name'] . ' 版权所有') : '版权所有，翻版必究。';
                        $pdo_instance->exec("ALTER TABLE settings ADD COLUMN copyright_text TEXT NULLABLE DEFAULT '" . $default_copyright . "'");
                    }

                    // 检查 departments 表的列
                    $columns_departments = $pdo_instance->query("PRAGMA table_info(departments)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('type', $columns_departments)) {
                        $pdo_instance->exec("ALTER TABLE departments ADD COLUMN type TEXT NOT NULL DEFAULT 'outpatient' CHECK(type IN ('outpatient', 'emergency'))");
                    }
                    if (!in_array('registration_fee', $columns_departments)) {
                        $pdo_instance->exec("ALTER TABLE departments ADD COLUMN registration_fee REAL DEFAULT 0.00 NOT NULL");
                        error_log("数据库迁移：已向 departments 表添加 registration_fee 字段。");
                    }

                    // 检查 doctor_departments 表是否存在
                    $stmt_doc_dept_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='doctor_departments'");
                    if ($stmt_doc_dept_check->fetch() === false) {
                        $pdo_instance->exec(" CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
                    }
                    
                    // 检查 appointments 表的列
                    $columns_appointments = $pdo_instance->query("PRAGMA table_info(appointments)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('initial_department_name', $columns_appointments)) { 
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN initial_department_name TEXT NULLABLE");
                    }
                    if (!in_array('initial_department_type', $columns_appointments)) { 
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN initial_department_type TEXT NULLABLE CHECK(initial_department_type IN ('outpatient', 'emergency'))");
                    }
                    if (!in_array('initial_department_id', $columns_appointments)) {
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN initial_department_id INTEGER NULLABLE REFERENCES departments(id) ON DELETE SET NULL");
                        error_log("数据库迁移：已向 appointments 表添加 initial_department_id 字段。");
                    }

                     // 检查 appointments 表中是否存在 refunded_at 和 refunded_by_user_id 列
                    if (!in_array('refunded_at', $columns_appointments)) {
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN refunded_at TEXT NULLABLE");
                        error_log("数据库迁移：已向 appointments 表添加 refunded_at 字段。");
                    }
                    if (!in_array('refunded_by_user_id', $columns_appointments)) {
                        $pdo_instance->exec("ALTER TABLE appointments ADD COLUMN refunded_by_user_id INTEGER NULLABLE REFERENCES users(id) ON DELETE SET NULL");
                        error_log("数据库迁移：已向 appointments 表添加 refunded_by_user_id 字段。");
                    }

                    // [修复] 为 ordered_lab_tests 添加 order_no 字段
                    $cols_ordered_lab = $pdo_instance->query("PRAGMA table_info(ordered_lab_tests)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('order_no', $cols_ordered_lab)) {
                        $pdo_instance->exec("ALTER TABLE ordered_lab_tests ADD COLUMN order_no VARCHAR(20) NULL");
                        $pdo_instance->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_ordered_lab_tests_order_no ON ordered_lab_tests(order_no)");
                        error_log("数据库迁移：已向 ordered_lab_tests 表添加 order_no 字段和唯一索引。");
                    }

                    // [修复] 为 ordered_imaging_exams 添加 order_no 字段
                    $cols_ordered_img = $pdo_instance->query("PRAGMA table_info(ordered_imaging_exams)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('order_no', $cols_ordered_img)) {
                        $pdo_instance->exec("ALTER TABLE ordered_imaging_exams ADD COLUMN order_no VARCHAR(20) NULL");
                        $pdo_instance->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_ordered_imaging_exams_order_no ON ordered_imaging_exams(order_no)");
                        error_log("数据库迁移：已向 ordered_imaging_exams 表添加 order_no 字段和唯一索引。");
                    }

                    // [修复] 为 prescriptions 添加 prescription_no 字段
                    $columns_prescriptions = $pdo_instance->query("PRAGMA table_info(prescriptions)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('prescription_no', $columns_prescriptions)) {
                        $pdo_instance->exec("ALTER TABLE prescriptions ADD COLUMN prescription_no VARCHAR(20) NULL");
                        $pdo_instance->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_prescriptions_prescription_no ON prescriptions(prescription_no)");
                        error_log("数据库迁移：已向 prescriptions 表添加 prescription_no 字段和唯一索引。");
                    }

                    // 检查项目价格相关的列
                    $columns_lab_items = $pdo_instance->query("PRAGMA table_info(lab_test_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price', $columns_lab_items)) $pdo_instance->exec("ALTER TABLE lab_test_items ADD COLUMN price REAL DEFAULT 0.00");
                    $columns_img_items = $pdo_instance->query("PRAGMA table_info(imaging_exam_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price', $columns_img_items)) $pdo_instance->exec("ALTER TABLE imaging_exam_items ADD COLUMN price REAL DEFAULT 0.00");
                    $cols_ordered_lab = $pdo_instance->query("PRAGMA table_info(ordered_lab_tests)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price_at_order', $cols_ordered_lab)) $pdo_instance->exec("ALTER TABLE ordered_lab_tests ADD COLUMN price_at_order REAL DEFAULT 0.00");
                    $cols_ordered_img = $pdo_instance->query("PRAGMA table_info(ordered_imaging_exams)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('price_at_order', $cols_ordered_img)) $pdo_instance->exec("ALTER TABLE ordered_imaging_exams ADD COLUMN price_at_order REAL DEFAULT 0.00");

                    // 检查药品相关的表
                    $stmt_drug_cat_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drug_categories'");
                    if ($stmt_drug_cat_check->fetch() === false) {
                         $pdo_instance->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
                    }
                    $stmt_drugs_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='drugs'");
                    if ($stmt_drugs_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(name) )");
                    }
                    
                    // 检查 prescriptions 和 prescription_details 表
                    $columns_prescriptions = $pdo_instance->query("PRAGMA table_info(prescriptions)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('refunded_at', $columns_prescriptions)) {
                        $pdo_instance->exec("ALTER TABLE prescriptions ADD COLUMN refunded_at TEXT NULLABLE");
                        error_log("数据库迁移：已向 prescriptions 表添加 refunded_at 字段。");
                    }
                    if (!in_array('refunded_by_user_id', $columns_prescriptions)) {
                        $pdo_instance->exec("ALTER TABLE prescriptions ADD COLUMN refunded_by_user_id INTEGER NULLABLE REFERENCES users(id) ON DELETE SET NULL");
                        error_log("数据库迁移：已向 prescriptions 表添加 refunded_by_user_id 字段。");
                    }
                    
                    // [修复] 为 ordered_disposal_items 添加 order_no 字段
                    $stmt_ordered_disposals_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='ordered_disposal_items'");
                    if ($stmt_ordered_disposals_check->fetch() !== false) {
                        $cols_ordered_disposal = $pdo_instance->query("PRAGMA table_info(ordered_disposal_items)")->fetchAll(PDO::FETCH_COLUMN, 1);
                        if (!in_array('order_no', $cols_ordered_disposal)) {
                            $pdo_instance->exec("ALTER TABLE ordered_disposal_items ADD COLUMN order_no VARCHAR(20) NULL");
                            $pdo_instance->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_ordered_disposal_items_order_no ON ordered_disposal_items(order_no)");
                            error_log("数据库迁移：已向 ordered_disposal_items 表添加 order_no 字段和唯一索引。");
                        }
                    }

                    $stmt_presc_details_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='prescription_details'");
                    if ($stmt_presc_details_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE prescription_details (id INTEGER PRIMARY KEY AUTOINCREMENT, prescription_id INTEGER NOT NULL, drug_id INTEGER NOT NULL, drug_name_at_order TEXT NOT NULL, strength_at_order TEXT NULLABLE, quantity INTEGER NOT NULL, unit_at_order TEXT NULLABLE, price_at_order REAL NOT NULL, dosage TEXT NULLABLE, frequency TEXT NULLABLE, route TEXT NULLABLE, notes TEXT NULLABLE, FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE, FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE RESTRICT )");
                    }

                    // 检查 vital_signs 表
                    $stmt_vitals_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='vital_signs'");
                    if ($stmt_vitals_check->fetch() === false) {
                        $pdo_instance->exec("CREATE TABLE vital_signs (id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, recorded_by_nurse_id INTEGER NOT NULL, recorded_at TEXT DEFAULT CURRENT_TIMESTAMP, temperature REAL NULLABLE, bp_systolic INTEGER NULLABLE, bp_diastolic INTEGER NULLABLE, heart_rate INTEGER NULLABLE, respiratory_rate INTEGER NULLABLE, height REAL NULLABLE, weight REAL NULLABLE, oxygen_saturation REAL NULLABLE, notes TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (recorded_by_nurse_id) REFERENCES users(id) ON DELETE RESTRICT)");
                    }

                    // 检查 patients 表的列
                    $columns_patients = $pdo_instance->query("PRAGMA table_info(patients)")->fetchAll(PDO::FETCH_COLUMN, 1);
                    if (!in_array('ethnicity', $columns_patients)) $pdo_instance->exec("ALTER TABLE patients ADD COLUMN ethnicity TEXT NULLABLE");
                    if (!in_array('fee_category', $columns_patients)) $pdo_instance->exec("ALTER TABLE patients ADD COLUMN fee_category TEXT NULLABLE");
                    if (!in_array('patient_uid', $columns_patients)) $pdo_instance->exec("ALTER TABLE patients ADD COLUMN patient_uid TEXT NULLABLE UNIQUE");
                    if (!in_array('date_of_birth', $columns_patients)) {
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
                                disposal_item_id INTEGER NOT NULL,          -- 外键关联到 disposal_items 表
                                price_at_order REAL NOT NULL,               -- 开具时的价格
                                quantity INTEGER DEFAULT 1 NOT NULL,        -- 数量
                                notes TEXT NULLABLE,                        -- 医生备注
                                ordered_by_doctor_id INTEGER NOT NULL,
                                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_execution', 'completed', 'cancelled')), -- 状态：待收费, 待执行, 已完成, 已取消
                                executed_at TEXT NULLABLE,                  -- 执行时间
                                executed_by_nurse_id INTEGER NULLABLE,      -- 执行护士ID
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

                    // [新增] 检查并创建 daily_sequences 表以确保单号唯一
                    $stmt_sequences_check = $pdo_instance->query("SELECT name FROM sqlite_master WHERE type='table' AND name='daily_sequences'");
                    if ($stmt_sequences_check->fetch() === false) {
                        $pdo_instance->exec("
                            CREATE TABLE daily_sequences (
                                prefix VARCHAR(10) PRIMARY KEY NOT NULL,
                                last_sequence INTEGER NOT NULL DEFAULT 0,
                                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                            )
                        ");
                        error_log("数据库迁移：已创建 daily_sequences 表用于确保单号唯一性。");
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

// ===============================================================
// [新增] 获取独立ICD数据库的PDO连接
// ===============================================================
/**
 * 获取独立的ICD-10编码数据库的PDO连接。
 * @return PDO|null
 */
function get_icd_db_connection() {
    static $icd_pdo = null;
    if ($icd_pdo === null) {
        // [修改] 定义ICD数据库文件路径为config目录
        // __DIR__ 是当前文件所在目录 (app/helpers), 所以需要向上两级到项目根目录，再进入config
        $icd_db_path = __DIR__ . '/../../config/icd10.db';
        
        // 检查数据库文件是否存在
        if (!file_exists($icd_db_path)) {
            error_log("CRITICAL: ICD数据库文件 '{$icd_db_path}' 未找到。请先运行导入脚本。");
            // 在API请求中，我们不应该die，而是返回一个可处理的错误
            // 对于前端来说，这将导致一个500错误，可以在JS中捕获
            return null;
        }

        try {
            $icd_pdo_instance = new PDO('sqlite:' . $icd_db_path);
            $icd_pdo_instance->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $icd_pdo = $icd_pdo_instance;
        } catch (PDOException $e) {
            error_log("ICD数据库连接失败: " . $e->getMessage());
            return null;
        }
    }
    return $icd_pdo;
}

function initialize_database_schema(PDO $pdo) {
    try {
        $pdo->beginTransaction();
        // 如果是重新初始化，按依赖反向顺序删除现有表
        // [核心修改] 将 patient_id_sequences 加入删除列表
        $tables_to_drop = [
            'notifications', 'prescription_details', 'prescriptions', 
            'ordered_imaging_exams', 'ordered_lab_tests', 
            'ordered_disposal_items', 
            'imaging_exam_items', 'imaging_exam_categories', 
            'lab_test_items', 'lab_test_categories',
            'disposal_items', 
            'vital_signs', 'medical_records', 'appointments', 
            'patients', 'doctor_departments', 'users', 
            'departments', 'settings', 'drugs', 'drug_categories',
            'patient_id_sequences', 'daily_sequences'
        ];
        foreach($tables_to_drop as $table){
            $pdo->exec("DROP TABLE IF EXISTS {$table}");
            $pdo->exec("DROP TRIGGER IF EXISTS trigger_update_{$table}_updated_at");
        }

        // Settings 表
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
        // [核心修改] 移除了 settings 表中的 last_..._sequence 等废弃字段
        $insert_stmt = $pdo->prepare("INSERT INTO settings (admin_username, initial_setup_complete) VALUES (?, ?)");
        $insert_stmt->execute(['admin', 0]);
        
        // =================================================================
        // [核心修改] 在初始化时直接创建 patient_id_sequences 表
        // =================================================================
        // [修复] 移除SQLite不支持的COMMENT语法
        $pdo->exec("
            CREATE TABLE `patient_id_sequences` (
                `sequence_year` INT(4) NOT NULL,                  -- 年份，例如 2025
                `patient_type` TINYINT(1) NOT NULL,               -- 患者类型: 1=有身份证, 2=无身份证
                `last_sequence` INT(11) NOT NULL DEFAULT 0,       -- 该年度该类型的最后一个流水号
                PRIMARY KEY (`sequence_year`, `patient_type`) 
            )
        ");
        // Departments 表 (科室表)
        $pdo->exec("
            CREATE TABLE departments ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                name TEXT UNIQUE NOT NULL,                  -- 科室名称
                description TEXT NULLABLE,                -- 描述
                type TEXT NOT NULL DEFAULT 'outpatient' CHECK(type IN ('outpatient', 'emergency')), -- 科室类型：门诊/急诊
                registration_fee REAL DEFAULT 0.00 NOT NULL, -- 挂号费
                is_active INTEGER DEFAULT 1,                -- 是否激活
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP 
            ) 
        ");
        
        // Users 表 (用户表)
        $pdo->exec("CREATE TABLE users ( id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, full_name TEXT NOT NULL, role TEXT NOT NULL CHECK(role IN ('admin', 'receptionist', 'doctor', 'nurse', 'lab_technician', 'radiology_technician', 'pharmacist')), department_id INTEGER NULLABLE, title TEXT NULLABLE, is_active INTEGER DEFAULT 1, theme_preference TEXT DEFAULT 'auto' CHECK(theme_preference IN ('light', 'dark', 'auto')), created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL ) ");
        // doctor_departments 表 (医生所属科室关联表)
        $pdo->exec("CREATE TABLE doctor_departments ( user_id INTEGER NOT NULL, department_id INTEGER NOT NULL, PRIMARY KEY (user_id, department_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE ) ");
        
        // Patients 表 (患者表)
        $pdo->exec("
            CREATE TABLE patients ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                patient_uid TEXT NULLABLE UNIQUE,           -- 患者唯一标识 (有身份证号时生成)
                id_card_number TEXT NULLABLE UNIQUE,        -- 身份证号
                name TEXT NOT NULL,                         -- 姓名
                date_of_birth TEXT NULLABLE,                -- 出生日期
                age INTEGER NOT NULL,                       -- 年龄 (依然保留，可由出生日期计算)
                gender TEXT NOT NULL CHECK(gender IN ('male', 'female', 'other')), -- 性别
                ethnicity TEXT NULLABLE,                    -- 民族
                fee_category TEXT NULLABLE,                 -- 费别
                address TEXT NULLABLE,                      -- 地址
                marital_status TEXT NULLABLE CHECK(marital_status IN ('single', 'married', 'divorced', 'widowed', 'unknown')), -- 婚姻状况
                phone_number TEXT NULLABLE,                 -- 电话号码
                occupation TEXT NULLABLE,                   -- 职业
                work_unit TEXT NULLABLE,                    -- 工作单位
                first_visit_date TEXT DEFAULT CURRENT_TIMESTAMP, -- 初诊日期
                last_visit_date TEXT DEFAULT CURRENT_TIMESTAMP,  -- 最后就诊日期
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP 
            ) 
        ");

        // Appointments 表 (挂号/就诊记录表)
        $pdo->exec("
            CREATE TABLE appointments (
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                patient_id INTEGER NOT NULL,                            -- 患者ID
                department_id INTEGER NOT NULL,                         -- 当前科室ID
                initial_department_id INTEGER NULLABLE,                 -- 首次挂号时的科室ID
                doctor_id INTEGER NULLABLE,                             -- 接诊医生ID
                appointment_date TEXT NOT NULL,                         -- 就诊日期
                outpatient_id_prefix TEXT NOT NULL,                     -- 门诊号前缀 (年月日)
                outpatient_id_sequence INTEGER NOT NULL,                -- 门诊号序列 (当日流水)
                full_outpatient_id TEXT UNIQUE NOT NULL,                -- 完整门诊号
                department_visit_sequence TEXT NULLABLE,                -- 科室就诊序号
                initial_department_name TEXT NULLABLE,                  -- 首次挂号科室名称
                initial_department_type TEXT NULLABLE CHECK(initial_department_type IN ('outpatient', 'emergency')), -- 首次挂号科室类型
                status TEXT DEFAULT 'pending_payment' CHECK(status IN ('pending_payment', 'awaiting_consultation', 'in_consultation', 'consultation_completed', 'treatment_completed', 'cancelled', 'refund_requested', 'refunded')), -- 挂号状态
                payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded', 'not_applicable')), -- 支付状态
                payment_confirmed_at TEXT NULLABLE,                     -- 支付确认时间
                registration_fee_at_order REAL DEFAULT 0.00,            -- 下单时挂号费
                registered_by_user_id INTEGER NOT NULL,                 -- 挂号员ID
                refunded_at TEXT NULLABLE,                              -- 退费时间
                refunded_by_user_id INTEGER NULLABLE,                   -- 退费操作员ID
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
                FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE RESTRICT, 
                FOREIGN KEY (initial_department_id) REFERENCES departments(id) ON DELETE SET NULL, 
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE SET NULL, 
                FOREIGN KEY (registered_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, 
                FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL 
            )
        ");

        // medical_records 表 (病历记录表)
        $pdo->exec("
            CREATE TABLE medical_records ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                appointment_id INTEGER NOT NULL UNIQUE,         -- 关联的就诊ID
                patient_id INTEGER NOT NULL,                    -- 患者ID
                doctor_id INTEGER NOT NULL,                     -- 开立医生ID
                chief_complaint TEXT,                           -- 主诉
                history_present_illness TEXT,                   -- 现病史
                past_medical_history TEXT,                      -- 既往史
                physical_examination TEXT,                      -- 体格检查
                preliminary_diagnosis_icd_code TEXT NULLABLE,   -- 初步诊断ICD编码
                preliminary_diagnosis_text TEXT,                -- 初步诊断文本
                doctor_advice TEXT NULLABLE,                    -- [新增] 嘱托
                doctor_signature TEXT,                          -- 医生签名 (路径或Base64)
                status TEXT DEFAULT 'draft' CHECK(status IN ('draft', 'finalized')), -- 病历状态：草稿/已完成
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, 
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT 
            ) ");

        // [新增] Daily Sequences 表 (确保证所有单号的绝对唯一性)
        $pdo->exec("
            CREATE TABLE daily_sequences (
                prefix VARCHAR(10) PRIMARY KEY NOT NULL, -- 例如 '25061601' (YYMMDD+类型码)
                last_sequence INTEGER NOT NULL DEFAULT 0,  -- 当天该类型的最后一个序列号
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP  -- 最后更新时间
            )
        ");
        
        // lab_test_categories (检验项目分类表) & lab_test_items (检验项目表)
        $pdo->exec("CREATE TABLE lab_test_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE lab_test_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, unit TEXT NULLABLE, reference_range TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES lab_test_categories(id) ON DELETE SET NULL ) ");
        
        // imaging_exam_categories (影像检查分类表) & imaging_exam_items (影像检查项目表)
        $pdo->exec("CREATE TABLE imaging_exam_categories ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP ) ");
        $pdo->exec("CREATE TABLE imaging_exam_items ( id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, category_id INTEGER NULLABLE, description TEXT NULLABLE, price REAL DEFAULT 0.00, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (category_id) REFERENCES imaging_exam_categories(id) ON DELETE SET NULL ) ");
        
        // Drug Categories (药品分类表) & Drugs (药品表)
        $pdo->exec("CREATE TABLE drug_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE NOT NULL, description TEXT NULLABLE, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)");
        $pdo->exec("CREATE TABLE drugs (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, generic_name TEXT, manufacturer TEXT, dosage_form TEXT, strength TEXT, unit TEXT, route_of_administration TEXT, frequency TEXT, category_id INTEGER, price REAL DEFAULT 0.00, is_prescription INTEGER DEFAULT 1, is_restricted INTEGER DEFAULT 0, stock INTEGER DEFAULT 0, notes TEXT, is_active INTEGER DEFAULT 1, created_by_user_id INTEGER NOT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (category_id) REFERENCES drug_categories(id) ON DELETE SET NULL, FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE RESTRICT, UNIQUE(name) )");
        
        // Ordered Lab Tests (已开检验单)
        $pdo->exec("
            CREATE TABLE ordered_lab_tests (
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                order_no VARCHAR(20) NULL UNIQUE, -- [新增] 检验申请单号
                medical_record_id INTEGER NOT NULL, 
                appointment_id INTEGER NOT NULL, 
                patient_id INTEGER NOT NULL, 
                lab_test_item_id INTEGER NOT NULL, 
                price_at_order REAL DEFAULT 0.00, 
                ordered_by_doctor_id INTEGER NOT NULL, 
                /* 关键修改：在status的CHECK约束中添加 'refunded' */
                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_sample', 'sampled', 'processing', 'completed', 'cancelled', 'refunded')), 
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

        // Ordered Imaging Exams (已开影像检查单)
        $pdo->exec("
            CREATE TABLE ordered_imaging_exams (
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                order_no VARCHAR(20) NULL UNIQUE, -- [新增] 检查申请单号
                medical_record_id INTEGER NOT NULL, 
                appointment_id INTEGER NOT NULL, 
                patient_id INTEGER NOT NULL, 
                imaging_exam_item_id INTEGER NOT NULL, 
                price_at_order REAL DEFAULT 0.00, 
                ordered_by_doctor_id INTEGER NOT NULL, 
                /* 关键修改：在status的CHECK约束中添加 'refunded' */
                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_exam', 'processing', 'completed', 'cancelled', 'refunded')), 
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
        
        // Prescriptions (处方主表) & Prescription Details (处方明细表)
        $pdo->exec("
            CREATE TABLE prescriptions ( 
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                prescription_no VARCHAR(20) NULL UNIQUE, -- [新增] 处方号
                medical_record_id INTEGER NOT NULL, 
                appointment_id INTEGER NOT NULL, 
                patient_id INTEGER NOT NULL, 
                doctor_id INTEGER NOT NULL, 
                prescription_text TEXT NULLABLE,                    -- 处方文本/备注
                /* 关键修改：在status的CHECK约束中添加 'refunded' */
                status TEXT DEFAULT 'pending_pharmacy' CHECK(status IN ('pending_pharmacy', 'dispensed', 'pending_nursing', 'administered', 'cancelled', 'refunded')), -- 处方状态: 待药房处理,已发药,待护理执行,已执行,已取消，已退费
                payment_status TEXT DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'refund_requested', 'refunded')), -- 支付状态: 待支付,已支付,申请退费中,已退费
                total_price REAL DEFAULT 0.00,                      -- 总价
                dispensed_at TEXT NULLABLE,                         -- 发药时间
                dispensed_by_pharmacist_id INTEGER NULLABLE,        -- 发药药师ID
                administered_at TEXT NULLABLE,                      -- 执行时间 (如注射类药物)
                administered_by_nurse_id INTEGER NULLABLE,          -- 执行护士ID
                refunded_at TEXT NULLABLE,                          -- 退费时间 (针对处方退费)
                refunded_by_user_id INTEGER NULLABLE,               -- 退费操作员ID (针对处方退费)
                nurse_signature TEXT NULLABLE,                      -- 护士签名 (路径或Base64)
                created_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP, 
                FOREIGN KEY (medical_record_id) REFERENCES medical_records(id) ON DELETE CASCADE, 
                FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, 
                FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, 
                FOREIGN KEY (doctor_id) REFERENCES users(id) ON DELETE RESTRICT, 
                FOREIGN KEY (dispensed_by_pharmacist_id) REFERENCES users(id) ON DELETE SET NULL, 
                FOREIGN KEY (administered_by_nurse_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (refunded_by_user_id) REFERENCES users(id) ON DELETE SET NULL -- 退费操作员外键
            )
        ");
        $pdo->exec("CREATE TABLE prescription_details ( id INTEGER PRIMARY KEY AUTOINCREMENT, prescription_id INTEGER NOT NULL, drug_id INTEGER NOT NULL, drug_name_at_order TEXT NOT NULL, strength_at_order TEXT NULLABLE, quantity INTEGER NOT NULL, unit_at_order TEXT NULLABLE, price_at_order REAL NOT NULL, dosage TEXT NULLABLE, frequency TEXT NULLABLE, route TEXT NULLABLE, notes TEXT NULLABLE, FOREIGN KEY (prescription_id) REFERENCES prescriptions(id) ON DELETE CASCADE, FOREIGN KEY (drug_id) REFERENCES drugs(id) ON DELETE RESTRICT )");
        
        // Notifications 表 (通知表)
        $pdo->exec("CREATE TABLE notifications ( id INTEGER PRIMARY KEY AUTOINCREMENT, user_id_receiver INTEGER NOT NULL, message TEXT NOT NULL, related_entity_type TEXT NULLABLE, related_entity_id INTEGER NULLABLE, is_read INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id_receiver) REFERENCES users(id) ON DELETE CASCADE ) ");
        
        // Vital Signs 表 (生命体征表)
        $pdo->exec("CREATE TABLE vital_signs ( id INTEGER PRIMARY KEY AUTOINCREMENT, appointment_id INTEGER NOT NULL, patient_id INTEGER NOT NULL, recorded_by_nurse_id INTEGER NOT NULL, recorded_at TEXT DEFAULT CURRENT_TIMESTAMP, temperature REAL NULLABLE, bp_systolic INTEGER NULLABLE, bp_diastolic INTEGER NULLABLE, heart_rate INTEGER NULLABLE, respiratory_rate INTEGER NULLABLE, height REAL NULLABLE, weight REAL NULLABLE, oxygen_saturation REAL NULLABLE, notes TEXT NULLABLE, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE, FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE, FOREIGN KEY (recorded_by_nurse_id) REFERENCES users(id) ON DELETE RESTRICT )");

        // Disposal Items 表 (处置项目字典表)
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
        
        // Ordered Disposal Items 表 (已开处置项目表)
        $pdo->exec("
            CREATE TABLE ordered_disposal_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_no VARCHAR(20) NULL UNIQUE, -- [新增] 处置申请单号
                medical_record_id INTEGER NOT NULL,
                appointment_id INTEGER NOT NULL,
                patient_id INTEGER NOT NULL,
                disposal_item_id INTEGER NOT NULL, 
                price_at_order REAL NOT NULL,     
                quantity INTEGER DEFAULT 1 NOT NULL, 
                notes TEXT NULLABLE,              
                ordered_by_doctor_id INTEGER NOT NULL,
                /* 关键修改：在status的CHECK约束中添加 'refunded' */
                status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'awaiting_execution', 'completed', 'cancelled', 'refunded')), 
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

        // 添加 updated_at 触发器，用于在记录更新时自动更新 updated_at 字段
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
                WHEN OLD.updated_at = NEW.updated_at OR NEW.updated_at IS NULL OR NEW.updated_at = '' -- 仅当updated_at未被显式设置时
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
