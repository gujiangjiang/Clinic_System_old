<?php
// 文件路径: app/controllers/ReceptionController.php
// 描述: 挂号收费模块的控制器 (版本35 - 彻底修复退费消息显示问题)

require_once __DIR__ . '/../models/Patient.php';       // 患者模型
require_once __DIR__ . '/../models/Department.php';    // 科室模型
require_once __DIR__ . '/../models/Appointment.php';   // 预约/挂号模型
require_once __DIR__ . '/../helpers/auth_helper.php';  // 认证辅助函数
require_once __DIR__ . '/../helpers/patient_id_helper.php'; // 患者唯一ID辅助函数
require_once __DIR__ . '/../helpers/validation_helper.php'; // 数据验证辅助函数
require_once __DIR__ . '/../helpers/datetime_helper.php';   // 日期时间辅助函数

// 全局加载选项数据，以便在多个函数中使用
$options_data_file = __DIR__ . '/../../config/options_data.php'; // 选项数据文件路径
$all_options = []; // 初始化选项数组
if (file_exists($options_data_file)) {
    $all_options = require $options_data_file; // 加载选项数据
} else {
    // 如果文件不存在，记录严重错误并提供一个最小的回退数组
    error_log("CRITICAL: Options data file not found at " . $options_data_file);
    $all_options = [
        'ethnicities' => [], 
        'occupations' => [], 
        'marital_statuses' => [], 
        'genders' => [], 
        'fee_categories' => []
    ];
}

/**
 * 显示挂号收费主页面 (患者登记表单)。
 * 此函数准备并传递视图所需的数据。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_register_form(PDO $pdo): void {
    global $all_options; // 使用在文件顶部加载的全局选项数据

    $page_title = "患者挂号登记"; // 页面标题
    
    $departments = []; // 初始化科室列表数组
    if (function_exists('getAllDepartments')) {
        // 获取所有激活的科室及其类型，用于科室选择下拉框
        $departments = getAllDepartments($pdo, true); 
    } else { 
        // 如果获取科室的函数不存在，设置错误消息并记录日志
        $_SESSION['error_message'] = "无法加载科室列表，请联系管理员。";
        error_log("ReceptionController: getAllDepartments 函数未找到。");
    }
    
    // 从 $all_options 中提取各个下拉框所需的选项数据
    $ethnicities = $all_options['ethnicities'] ?? [];
    $occupations = $all_options['occupations'] ?? [];
    $marital_statuses = $all_options['marital_statuses'] ?? []; 
    $genders = $all_options['genders'] ?? [];                 
    $fee_categories = $all_options['fee_categories'] ?? []; 
    
    // 准备传递给视图的数据数组
    $page_data_for_view = [
        'departments' => $departments, 
        'page_title' => $page_title,
        'ethnicities' => $ethnicities, 
        'occupations' => $occupations, 
        'marital_statuses_options' => $marital_statuses, // 为避免与表单值变量冲突，重命名
        'gender_options' => $genders,                   // 同上
        'fee_categories' => $fee_categories 
    ];

    extract($page_data_for_view); // 将数组键名转换为变量，供视图使用

    require_once __DIR__ . '/../views/receptionist/register_view.php'; // 加载视图文件
}

/**
 * 处理通过身份证号查询患者信息的请求 (用于挂号登记时自动填充)。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_search_patient(PDO $pdo): void {
    // 仅处理POST请求，并检查是否提交了身份证号搜索字段
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_card_number_search'])) {
        $id_card_number = trim($_POST['id_card_number_search']); // 获取并清理身份证号
        
        // 清理可能存在的旧的会话数据
        unset($_SESSION['searched_patient_data']);
        unset($_SESSION['id_card_to_autofill_on_new']);
        unset($_SESSION['patient_search_message']);
        unset($_SESSION['form_input_data']); 

        if (empty($id_card_number)) {
            $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '请输入身份证号码进行查询。'];
        } elseif (function_exists('isValidChineseIdCard') && !isValidChineseIdCard($id_card_number)) {
            // 如果身份证校验函数存在，则进行校验
            $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '输入的身份证号码格式或校验位不正确。'];
        } else {
            if (!function_exists('getPatientByIdCard')) {
                 error_log("ReceptionController: getPatientByIdCard 函数未找到。");
                 $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '系统错误，无法查询患者。'];
            } else {
                $patient = getPatientByIdCard($pdo, $id_card_number); // 调用模型函数查询患者
                if ($patient) {
                    // 如果找到患者，将患者数据存入会话，并设置成功消息
                    $_SESSION['searched_patient_data'] = $patient; 
                    $_SESSION['patient_search_message'] = ['type' => 'success', 'text' => '已找到患者信息，请核对并继续挂号。'];
                } else {
                    // 如果未找到患者，设置提示信息，并将身份证号存入会话以便在新患者登记时自动填充
                    $_SESSION['patient_search_message'] = ['type' => 'info', 'text' => '未找到该身份证对应的患者信息，请为新患者登记。'];
                    $_SESSION['id_card_to_autofill_on_new'] = $id_card_number; 
                }
            }
        }
    }
    // 操作完成后重定向回挂号登记页面
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}


/**
 * 处理患者登记和创建新挂号记录的逻辑。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_process_registration(PDO $pdo): void {
    // 仅处理POST请求
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }

    // 从POST请求中获取表单数据
    $patient_id = !empty($_POST['patient_id']) ? (int)$_POST['patient_id'] : null; // 已存在患者的ID
    $id_card_number_input = trim($_POST['id_card_number'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $date_of_birth_input = trim($_POST['date_of_birth'] ?? ''); 
    $gender_input = $_POST['gender'] ?? '';
    $department_id_to_register = !empty($_POST['department_id_to_register']) ? (int)$_POST['department_id_to_register'] : null;
    $ethnicity = trim($_POST['ethnicity'] ?? '') ?: null; 
    $occupation = trim($_POST['occupation'] ?? '') ?: null; 
    $fee_category = trim($_POST['fee_category'] ?? '') ?: null; 

    $_SESSION['form_input_data'] = $_POST; // 保存表单数据以便回填

    // 基础字段验证
    if (empty($name) || empty($date_of_birth_input) || empty($gender_input) || empty($fee_category) || $department_id_to_register === null) {
        $_SESSION['appointment_error_message'] = "患者姓名、出生日期、性别、费用类别和挂号科室为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    
    $final_date_of_birth = null;
    $final_gender = $gender_input; 

    // 处理身份证号和出生日期、性别
    if (!empty($id_card_number_input)) {
        if (function_exists('isValidChineseIdCard') && isValidChineseIdCard($id_card_number_input)) {
            if (function_exists('getBirthDateFromIdCard')) {
                $dob_from_id = getBirthDateFromIdCard($id_card_number_input);
                if ($dob_from_id) {
                    $final_date_of_birth = $dob_from_id; // 使用从身份证提取的出生日期
                } else {
                    $_SESSION['appointment_error_message'] = "无法从身份证号码中正确解析出生日期。";
                    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
                    exit;
                }
            }
            if (function_exists('getGenderFromIdCard')) { 
                $gender_from_id = getGenderFromIdCard($id_card_number_input);
                if($gender_from_id) $final_gender = $gender_from_id; // 使用从身份证提取的性别
            }
        } else {
            $_SESSION['appointment_error_message'] = "输入的身份证号码格式或校验位不正确。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
            exit;
        }
    } else { // 如果没有输入身份证号
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_of_birth_input)) {
            $_SESSION['appointment_error_message'] = "出生日期格式无效，应为YYYY-MM-DD。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
            exit;
        }
        $final_date_of_birth = $date_of_birth_input; // 使用手动输入的出生日期
    }
    
    // 再次验证最终的出生日期
    if (empty($final_date_of_birth)) {
         $_SESSION['appointment_error_message'] = "未能确定有效的出生日期。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    // 年龄将由模型根据 $final_date_of_birth 计算，此处不再直接使用表单提交的年龄

    // 获取所选科室的类型和挂号费
    $selected_department_info = null;
    if ($department_id_to_register && function_exists('getDepartmentById')) {
        $selected_department_info = getDepartmentById($pdo, $department_id_to_register);
        if (!$selected_department_info || !isset($selected_department_info['type']) || !isset($selected_department_info['registration_fee'])) {
            $_SESSION['appointment_error_message'] = "无法获取所选科室的详细信息，请重试或联系管理员。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
            exit;
        }
    } else {
        $_SESSION['appointment_error_message'] = "科室选择无效或系统错误。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    
    $selected_department_type = $selected_department_info['type'];
    $department_registration_fee = (float)$selected_department_info['registration_fee'];
    $initial_department_name_for_appt = $selected_department_info['name']; // 获取首次挂号的科室名称
    $initial_department_type_for_appt = $selected_department_info['type']; // 获取首次挂号的科室类型

    // 门诊科室身份证号必填校验
    if ($selected_department_type === 'outpatient' && empty($id_card_number_input)) {
        $_SESSION['appointment_error_message'] = "挂号门诊科室，患者身份证号码为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    // 如果身份证号为空（说明是急诊），强制费用类别为自费
    if (empty($id_card_number_input)) {
        $fee_category = '自费';
    }

    // 重复挂号检测：使用患者的内部ID（如果已知）或身份证号，以及目标科室ID
    $patient_id_for_check = $patient_id_from_form_hidden; // 如果是编辑现有患者后重新挂号
    $id_card_for_check = $id_card_number_input;

    if (empty($patient_id_for_check) && !empty($id_card_for_check)) {
        // 如果表单没有提供 patient_id (通常是新患者或通过身份证搜索到的患者)，尝试通过身份证获取 patient_id
        $temp_patient = getPatientByIdCard($pdo, $id_card_for_check);
        if ($temp_patient) {
            $patient_id_for_check = $temp_patient['id'];
        }
    }

    if (($patient_id_for_check || !empty($id_card_for_check)) && $department_id_to_register !== null) {
        if (function_exists('checkExistingAppointmentToday')) {
            $today_date = date('Y-m-d');
            // 调用 checkExistingAppointmentToday，它现在检查的是 initial_department_id
            if (checkExistingAppointmentToday($pdo, $id_card_for_check, $patient_id_for_check, $department_id_to_register, $today_date)) {
                $_SESSION['appointment_error_message'] = "该患者今日已在此科室（或以此科室为首次挂号科室）有有效挂号记录，请勿重复挂号。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
                exit;
            }
        }
    }

    // 准备患者数据以供创建或更新
    $patientData = [
        'id_card_number' => $id_card_number_input ?: null, 
        'name' => $name, 
        'date_of_birth' => $final_date_of_birth, // 使用最终确定的出生日期
        // 'age' 字段将由 Patient 模型根据 date_of_birth 计算
        'gender' => $final_gender, // 使用最终确定的性别
        'ethnicity' => $ethnicity, 
        'fee_category' => $fee_category, 
        'address' => trim($_POST['address'] ?? '') ?: null, 
        'marital_status' => !empty(trim($_POST['marital_status'] ?? '')) ? trim($_POST['marital_status']) : null, 
        'phone_number' => trim($_POST['phone_number'] ?? '') ?: null, 
        'occupation' => $occupation, 
        'work_unit' => trim($_POST['work_unit'] ?? '') ?: null,
    ];

    $pdo->beginTransaction(); // 开始数据库事务
    try {
        $current_patient_uid = null; // 用于存储患者的 patient_uid

        if ($patient_id) { // 如果是更新已存在的患者（通过隐藏的 patient_id 字段判断）
            if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
            updatePatient($pdo, $patient_id, $patientData); // 模型会根据 date_of_birth 更新 age
            
            $existing_patient_for_uid = getPatientById($pdo, $patient_id); // 获取更新后的患者信息
            $current_patient_uid = $existing_patient_for_uid['patient_uid'] ?? null;

            // 更新最后就诊日期
            $stmt_lv = $pdo->prepare("UPDATE patients SET last_visit_date = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt_lv->execute([$patient_id]);
        } else { // 如果是新患者或通过身份证号找到的现有患者
            $new_patient_id_from_create = null;
            if (!empty($id_card_number_input)) { // 如果输入了身份证号
                if (!function_exists('getPatientByIdCard')) { throw new Exception("getPatientByIdCard 函数未定义"); }
                $existing_patient = getPatientByIdCard($pdo, $id_card_number_input); // 再次检查身份证号是否存在
                if ($existing_patient) { // 如果身份证号已存在
                    $patient_id = $existing_patient['id'];
                    $current_patient_uid = $existing_patient['patient_uid'] ?? null; 
                    if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
                    updatePatient($pdo, $patient_id, $patientData); // 更新该患者信息
                } else { // 身份证号不存在，创建新患者
                    if (!function_exists('createPatient')) { throw new Exception("createPatient 函数未定义"); }
                    $new_patient_id_from_create = createPatient($pdo, $patientData); // 模型会生成 patient_uid
                    if (!$new_patient_id_from_create) { throw new Exception("创建新患者失败。"); }
                    $patient_id = (int)$new_patient_id_from_create;
                    $newly_created_patient = getPatientById($pdo, $patient_id); // 获取新创建患者的信息
                    $current_patient_uid = $newly_created_patient['patient_uid'] ?? null;
                }
            } else { // 没有输入身份证号，直接创建新患者
                if (!function_exists('createPatient')) { throw new Exception("createPatient 函数未定义"); }
                $new_patient_id_from_create = createPatient($pdo, $patientData); // 模型会生成 patient_uid
                if (!$new_patient_id_from_create) { throw new Exception("创建新患者失败。"); }
                $patient_id = (int)$new_patient_id_from_create;
                $newly_created_patient = getPatientById($pdo, $patient_id);
                $current_patient_uid = $newly_created_patient['patient_uid'] ?? null;
            }
        }

        if (!function_exists('createAppointment')) { throw new Exception("createAppointment 函数未定义"); }
        
        // 准备挂号数据
        $appointmentData = [
            'patient_id' => $patient_id,
            'department_id' => $department_id_to_register,
            'registered_by_user_id' => get_current_user_id() ?? 0, // 获取当前操作员ID
            'registration_fee' => $department_registration_fee, // 传入科室特定的挂号费
            'initial_department_name' => $initial_department_name_for_appt,   // 传递首次挂号科室名称
            'initial_department_type' => $initial_department_type_for_appt    // 传递首次挂号科室类型
        ];
        // createAppointment 现在会返回 department_visit_sequence
        $new_appointment_details = createAppointment($pdo, $appointmentData); 

        if ($new_appointment_details && isset($new_appointment_details['id']) && isset($new_appointment_details['full_outpatient_id'])) {
            $pdo->commit(); 
            
            $success_msg = "患者 " . htmlspecialchars($name) . " 挂号成功！";
            if ($current_patient_uid) {
                $success_msg .= " 患者ID: " . htmlspecialchars($current_patient_uid) . "。";
            }
            $success_msg .= " 门诊号: " . htmlspecialchars($new_appointment_details['full_outpatient_id']) . "。";
            // 新增：在成功消息中添加就诊序号
            if (isset($new_appointment_details['department_visit_sequence'])) {
                $success_msg .= " 就诊序号: " . htmlspecialchars($new_appointment_details['department_visit_sequence']) . "。";
            }
            $success_msg .= " 请提示患者等待缴费。";
            $_SESSION['appointment_success_message'] = $success_msg;
            
            $_SESSION['appointment_for_payment_confirmation'] = [
                'appointment_id' => $new_appointment_details['id'],
                'patient_name' => $name,
                'outpatient_id' => $new_appointment_details['full_outpatient_id'],
                'patient_uid' => $current_patient_uid, 
                'registration_fee' => $department_registration_fee,
                'department_visit_sequence' => $new_appointment_details['department_visit_sequence'] ?? null // 新增
            ];
            unset($_SESSION['form_input_data']); 
        } else {
            throw new Exception("创建挂号记录失败或未能返回必要的挂号信息。");
        }
    } catch (Exception $e) {
        $pdo->rollBack(); // 发生错误时回滚事务
        error_log("挂号处理失败: " . $e->getMessage());
        $_SESSION['appointment_error_message'] = "挂号处理失败：" . $e->getMessage();
    }
    // 操作完成后重定向回挂号登记页面
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * 确认患者的初始挂号费已缴费。
 * [已修改] 现在会在消息中显示更友好的“门诊号”，而不是内部使用的“挂号单ID”。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_confirm_payment(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_payment'])) {
        $appointment_id = (int)$_POST['appointment_id_for_payment'];
        
        // 为了在消息中显示门诊号，在操作前先获取挂号详情
        // 这里假设存在一个可以根据ID获取挂号详情的函数，例如 getAppointmentDetailsByIdWithPatient
        $appointment_details = null;
        // 检查函数是否存在，以确保代码健壮性
        if (function_exists('getAppointmentDetailsByIdWithPatient')) {
             $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
        }
        // 如果成功获取到详情，则使用门诊号作为显示标识；否则，回退到显示原始ID
        $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

        // 调用模型函数确认支付
        if (function_exists('confirmAppointmentPayment') && confirmAppointmentPayment($pdo, $appointment_id)) {
            // 使用获取到的门诊号来构造成功消息，对用户更友好
            $_SESSION['appointment_success_message'] = "门诊号 " . $display_identifier . " 缴费已确认！患者可以就诊。";
            unset($_SESSION['appointment_for_payment_confirmation']); 
            $_SESSION['auto_print_receipt_id'] = $appointment_id; // 设置会话变量以触发打印
        } else {
            // 失败消息中同样使用门诊号，方便定位问题
            $_SESSION['appointment_error_message'] = "确认门诊号 " . $display_identifier . " 的缴费失败。可能已缴费或预约不存在。";
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * 显示挂号记录列表页面 (查询功能)。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_appointment_list(PDO $pdo): void {
    $page_title = "挂号记录查询与管理";
    $search_date = $_GET['search_date'] ?? date('Y-m-d'); // 默认查询当天
    $search_query = trim($_GET['search_query'] ?? ''); // 获取搜索查询词
    $search_params = ['date' => $search_date, 'query' => $search_query]; // 用于回传给视图的搜索参数
    
    $appointments = []; // 初始化预约列表
    if (function_exists('searchAppointments')) {
        $appointments = searchAppointments($pdo, $search_date, $search_query); // 调用模型函数搜索预约
    } else {
        $_SESSION['error_message'] = "系统错误：无法执行挂号记录查询。";
        error_log("ReceptionController: searchAppointments 函数未找到。");
    }
    require_once __DIR__ . '/../views/receptionist/appointment_list_view.php'; // 加载视图
}

/**
 * 处理取消挂号的请求。
 * [已修改] 现在会在消息中显示更友好的“门诊号”，而不是内部使用的“挂号预约ID”。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_cancel_appointment_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_to_cancel'])) {
        $appointment_id = (int)$_POST['appointment_id_to_cancel'];

        // 在执行取消操作之前，先获取挂号详情，以便在消息中使用门诊号
        // 这样做可以确保即使记录状态被改变，我们依然能向用户展示准确的信息
        $appointment_details = null;
        if (function_exists('getAppointmentDetailsByIdWithPatient')) {
             $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
        }
        // 如果成功获取到详情，则使用门诊号；否则，回退显示原始ID
        $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

        // 调用模型函数执行取消操作
        if (function_exists('cancelAppointment') && cancelAppointment($pdo, $appointment_id)) {
            // 使用门诊号来显示成功消息
            $_SESSION['success_message'] = "门诊号为 " . $display_identifier . " 的挂号已成功取消。";
        } else {
            // 失败消息中也使用门诊号
            $_SESSION['error_message'] = "取消门诊号为 " . $display_identifier . " 的挂号失败。可能该预约状态不允许取消，或预约不存在。";
        }
    }
    // 重定向回挂号列表，并尝试保留之前的搜索条件
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . 
                    (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
    header('Location: ' . $redirect_url);
    exit;
}

/**
 * 处理退费请求。
 * [已修改] 现在会在消息中显示更友好的“门诊号”，而不是内部ID。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_process_refund_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_refund'])) {
        $appointment_id = (int)$_POST['appointment_id_for_refund'];
        $operator_id = get_current_user_id(); // 获取当前操作员ID

        if ($operator_id === null) {
            $_SESSION['error_message'] = "无法确定操作员身份，退费失败。";
        } else {
            // 在执行退费操作前，先获取挂号详情，以便在消息中使用门诊号
            $appointment_details = null;
            if (function_exists('getAppointmentDetailsByIdWithPatient')) {
                 $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
            }
            // 如果成功获取到详情，则使用门诊号作为显示标识；否则，回退到显示原始ID
            $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

            // 调用模型函数处理退费
            if (function_exists('processRefundForAppointment') && processRefundForAppointment($pdo, $appointment_id, $operator_id)) {
                // 使用门诊号来构造成功消息
                $_SESSION['success_message'] = "门诊号为 " . $display_identifier . " 的挂号已成功办理退费。";
            } else {
                // 失败消息中同样使用门诊号，方便用户理解和定位问题
                $_SESSION['error_message'] = "为门诊号 " . $display_identifier . " 办理退费失败。可能该预约不符合退费条件，或操作已执行。";
            }
        }
    }
    
    // 重定向回挂号列表，并尝试保留之前的搜索条件
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . 
                    (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
    header('Location: ' . $redirect_url);
    exit;
}

/**
 * 显示患者缴费界面。
 * 现在会获取患者名下所有相关预约的待处理项目。
 * @param PDO $pdo
 */
function reception_billing_form(PDO $pdo): void {
    $page_title = "患者缴费与退费";
    $search_term = trim($_GET['billing_search_term'] ?? '');
    $patient_info_for_billing = null; // 只存储患者基本信息
    $all_billable_and_refundable_items = []; // 存储所有预约的待处理项目
    $appointment_ids_processed = []; // 存储已处理的预约ID，避免重复获取项目

    if (!empty($search_term)) {
        $patient_id_from_search = null;

        // 1. 尝试按门诊号查询，如果成功，则只处理这个预约
        if (function_exists('getAppointmentByOutpatientId')) {
            $appointment_details = getAppointmentByOutpatientId($pdo, $search_term);
            if ($appointment_details && isset($appointment_details['patient_id'])) {
                $patient_id_from_search = (int)$appointment_details['patient_id'];
                // 获取患者基本信息
                $patient_info_for_billing = getPatientById($pdo, $patient_id_from_search);
                if ($patient_info_for_billing) { // 确保患者信息获取成功
                     $patient_info_for_billing['current_appointment_for_search'] = $appointment_details; // 传递当前门诊号信息
                }
                // 只处理这一个预约的账单项目
                if (function_exists('getPendingBillableItemsForAppointment')) {
                    $items_for_this_appt = getPendingBillableItemsForAppointment($pdo, $appointment_details['id']);
                    foreach($items_for_this_appt as $item){
                        $item['appointment_id_assoc'] = $appointment_details['id']; // 为每个项目关联其预约ID
                        $item['full_outpatient_id_assoc'] = $appointment_details['full_outpatient_id']; // 关联门诊号
                        $all_billable_and_refundable_items[] = $item;
                    }
                    $appointment_ids_processed[] = $appointment_details['id'];
                }
            }
        }

        // 2. 如果按门诊号未找到，或者希望即使找到门诊号也列出该患者其他账单（根据您的需求调整此逻辑）
        // 当前逻辑：如果按门诊号找到了，就只显示该门诊号的。如果没找到，再按患者ID/身份证查所有。
        if (!$patient_info_for_billing) { 
            $patient_direct_data = null;
            if (function_exists('getPatientByPatientUid')) {
                $patient_by_uid = getPatientByPatientUid($pdo, $search_term);
                if ($patient_by_uid) $patient_direct_data = $patient_by_uid;
            }
            if (!$patient_direct_data && function_exists('getPatientByIdCard')) {
                $patient_by_id_card = getPatientByIdCard($pdo, $search_term);
                if ($patient_by_id_card) $patient_direct_data = $patient_by_id_card;
            }

            if ($patient_direct_data && isset($patient_direct_data['id'])) {
                $patient_id_from_search = (int)$patient_direct_data['id'];
                $patient_info_for_billing = $patient_direct_data; // 患者基本信息

                // 获取该患者所有状态允许进行账单操作的预约记录ID
                $stmt_appts = $pdo->prepare(
                    "SELECT id, full_outpatient_id, appointment_date 
                     FROM appointments 
                     WHERE patient_id = :patient_id 
                       AND status NOT IN ('cancelled', 'refunded', 'treatment_completed') -- 排除已完结或作废的
                       -- 可以进一步筛选 payment_status (例如 'pending') 或 workflow_status (例如 'awaiting_sample')
                     ORDER BY appointment_date DESC, created_at DESC"
                );
                $stmt_appts->execute([':patient_id' => $patient_id_from_search]);
                $related_appointments = $stmt_appts->fetchAll(PDO::FETCH_ASSOC);

                if ($related_appointments) {
                    if (function_exists('getPendingBillableItemsForAppointment')) {
                        foreach ($related_appointments as $appt_summary) {
                            if (!in_array($appt_summary['id'], $appointment_ids_processed)) {
                                $items_for_this_appt = getPendingBillableItemsForAppointment($pdo, $appt_summary['id']);
                                foreach($items_for_this_appt as $item){
                                    $item['appointment_id_assoc'] = $appt_summary['id'];
                                    $item['full_outpatient_id_assoc'] = $appt_summary['full_outpatient_id'];
                                    $item['appointment_date_assoc'] = $appt_summary['appointment_date'];
                                    $all_billable_and_refundable_items[] = $item;
                                }
                                $appointment_ids_processed[] = $appt_summary['id'];
                            }
                        }
                    } else { 
                        $_SESSION['error_message'] = "系统错误：无法获取待处理项目。";
                    }
                }
            }
        }
        
        // 最终的消息处理
        if (!empty($search_term) && !$patient_info_for_billing) { 
            $_SESSION['error_message'] = "未找到与 “" . htmlspecialchars($search_term) . "” 相关的患者信息。";
        } elseif ($patient_info_for_billing && empty($all_billable_and_refundable_items)) {
             $_SESSION['info_message'] = "患者 “" . htmlspecialchars($patient_info_for_billing['name']) . "” (ID: ".htmlspecialchars($patient_info_for_billing['patient_uid'] ?? 'N/A').") 当前没有待处理的缴费或可退费项目。";
        }
    }
    // 将 $all_billable_and_refundable_items 重命名为 $pending_items 以便视图使用
    $pending_items = $all_billable_and_refundable_items; 
    // $appointment_id_for_billing 现在可能不再是单个ID，视图需要能处理多个预约下的项目
    // 但为了表单提交的兼容性，如果只有一个预约被处理，可以设置它
    if (count($appointment_ids_processed) === 1) {
        $appointment_id_for_billing = $appointment_ids_processed[0];
    }


    require_once __DIR__ . '/../views/receptionist/billing_view.php';
}

/**
 * 处理收费确认 (针对选中的项目)。
 * @param PDO $pdo
 */
function reception_process_bill_payment_action(PDO $pdo): void {
    // 移除或注释掉下面的强制错误提示和退出逻辑
    /*
    $_SESSION['error_message'] = "批量支付不同预约下的项目功能正在开发中。请一次处理一个预约的账单。";
    $original_search_term = $_POST['original_search_term'] ?? '';
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
    exit;
    */

    // 确保是POST请求 (如果你的路由系统没有做这个检查)
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        // 可以选择重定向或显示错误
        $_SESSION['error_message'] = "无效的请求方式。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing');
        exit;
    }

    // 从 POST 中获取数据
    // 前端JS会确保当可以支付时，appointment_id_for_billing 是存在的，并且所有选中项目属于此预约ID
    if (!isset($_POST['appointment_id_for_billing']) || empty(trim($_POST['appointment_id_for_billing']))) {
        $_SESSION['error_message'] = "未指定账单所属的预约记录。请确保您选择的项目属于同一次就诊。";
        $original_search_term = $_POST['original_search_term'] ?? '';
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }
    $main_appointment_id_from_post = (int)$_POST['appointment_id_for_billing'];
    $operator_id = get_current_user_id(); // 假设此函数能正确获取操作员ID
    $selected_item_values_from_post = $_POST['selected_items'] ?? [];
    $original_search_term = $_POST['original_search_term'] ?? ''; // 用于操作完成后重定向

    if ($operator_id === null) {
        $_SESSION['error_message'] = "无法确定操作员身份，支付失败。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    if (empty($selected_item_values_from_post)) {
        $_SESSION['info_message'] = "没有选择任何项目进行支付。"; // 使用 info_message 更合适
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    $itemsToPay = [];
    foreach ($selected_item_values_from_post as $value_string) {
        // $value_string 格式: itemType_appointmentIdAssoc_itemOrderedId
        // 例如: lab_test_789_123 (类型_关联预约ID_项目订单ID)
        // 或: registration_789_789 (类型_关联预约ID_项目订单ID(即预约ID))
        $parts = explode('_', $value_string);

        if (count($parts) >= 3) {
            $item_ordered_id_str = array_pop($parts); // 获取项目订单ID (在数组末尾)
            $item_assoc_appointment_id_str = array_pop($parts); // 获取项目关联的预约ID (在数组倒数第二)
            $item_type_actual = implode('_', $parts); // 获取实际的项目类型 (如 'lab_test', 'registration')

            if (ctype_digit($item_ordered_id_str) && ctype_digit($item_assoc_appointment_id_str)) {
                $item_ordered_id_int = (int)$item_ordered_id_str;
                $item_assoc_appointment_id_int = (int)$item_assoc_appointment_id_str;

                // 前端JS已确保所有选中的项目都属于 $main_appointment_id_from_post
                // 这里再次验证是好的做法
                if ($item_assoc_appointment_id_int !== $main_appointment_id_from_post) {
                    error_log("Billing Security/Logic Error: Item's associated appointment ID ($item_assoc_appointment_id_int) " .
                              "does not match main form appointment ID ($main_appointment_id_from_post). Item value: $value_string. Operator: $operator_id");
                    // 可以选择设置错误消息并中断，或者只是跳过这个项目
                    $_SESSION['error_message'] = "提交的项目数据存在异常，部分项目未处理。请重试或联系管理员。";
                    continue; // 跳过这个不匹配的项目
                }

                // 对于挂号费，其 item_ordered_id 就是 appointment_id
                // 其他项目 item_ordered_id > 0
                if ($item_ordered_id_int > 0) { // item_ordered_id 一般是自增主键，所以 > 0
                    $itemsToPay[] = [
                        'item_type' => $item_type_actual,
                        'item_ordered_id' => $item_ordered_id_int
                    ];
                } else {
                     error_log("Billing Info: Skipped item due to zero item_ordered_id. Value: $value_string, Type: $item_type_actual, OrderedID: $item_ordered_id_int");
                }
            } else {
                 error_log("Billing Error: Non-digit part in item value's ID components. Value: $value_string");
            }
        } else {
            error_log("Billing Error: Invalid item value string format (not enough parts). Value: $value_string");
        }
    }

    if (empty($itemsToPay) && !isset($_SESSION['error_message'])) { // 如果循环后没有可支付项目，并且没有设置错误
        $_SESSION['error_message'] = "选择的支付项目无效或解析失败。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    } elseif (empty($itemsToPay) && isset($_SESSION['error_message'])) { // 如果有错误导致 $itemsToPay 为空
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }


    // 调用模型函数处理支付
    if (function_exists('markSelectedItemsAsPaid')) {
        // 注意 markSelectedItemsAsPaid 函数的第三个参数是 $mainAppointmentId
        if (markSelectedItemsAsPaid($pdo, $itemsToPay, $main_appointment_id_from_post)) { // 传递主预约ID
            $_SESSION['success_message'] = "选中项目的收费已成功处理！";

            // 清理特定会话变量的逻辑（例如 'appointment_for_payment_confirmation'）
            // 需要根据 markSelectedItemsAsPaid 内部是否完全处理了挂号费状态来决定
            // 或者在这里根据 $itemsToPay 的内容来判断
            foreach($itemsToPay as $paid_item_detail) {
                // 如果支付的项目是当前主预约的挂号费
                if ($paid_item_detail['item_type'] === 'registration' && $paid_item_detail['item_ordered_id'] === $main_appointment_id_from_post) {
                    // 检查挂号单的支付状态是否真的变成了 'paid'
                    $apptStmtCheck = $pdo->prepare("SELECT payment_status FROM appointments WHERE id = ?");
                    $apptStmtCheck->execute([$main_appointment_id_from_post]);
                    $updatedAppointmentStatus = $apptStmtCheck->fetchColumn();
                    if ($updatedAppointmentStatus === 'paid') {
                         // 如果会话 'appointment_for_payment_confirmation' 用于挂号后立即缴费的场景，
                         // 且其内容与当前完成支付的挂号单相关，则可以清除
                        if(isset($_SESSION['appointment_for_payment_confirmation']['appointment_id']) &&
                           $_SESSION['appointment_for_payment_confirmation']['appointment_id'] == $main_appointment_id_from_post) {
                            unset($_SESSION['appointment_for_payment_confirmation']);
                        }
                    }
                    break;
                }
            }

        } else {
            // markSelectedItemsAsPaid 内部如果失败，应该也会记录日志
            if (!isset($_SESSION['error_message'])) { // 如果模型没有设置具体错误
                 $_SESSION['error_message'] = "收费处理失败，部分项目可能未成功更新状态。请检查系统日志。";
            }
        }
    } else {
        $_SESSION['error_message'] = "系统配置错误：收费处理功能 (markSelectedItemsAsPaid) 不可用。";
        error_log("ReceptionController: CRITICAL - markSelectedItemsAsPaid 函数未找到。");
    }

    // 操作完成后重定向
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
    exit;
}

/**
 * 处理单个收费项目的退费请求。
 * [已修改] 现在会正确使用模型函数返回的带单号的字符串来设置成功消息。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_process_item_refund_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !user_has_role('receptionist')) {
        $_SESSION['error_message'] = "非法操作或权限不足。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing');
        exit;
    }

    $item_type_to_refund = $_POST['item_type_to_refund'] ?? null;
    $item_id_to_refund = isset($_POST['item_id_to_refund']) && ctype_digit((string)$_POST['item_id_to_refund']) ? (int)$_POST['item_id_to_refund'] : null;
    $appointment_id_context = isset($_POST['appointment_id_context']) && ctype_digit((string)$_POST['appointment_id_context']) ? (int)$_POST['appointment_id_context'] : null;
    $original_search_term = $_POST['original_search_term_for_refund'] ?? '';
    $refunded_by_user_id = get_current_user_id();

    if (empty($item_type_to_refund) || $item_id_to_refund === null || $appointment_id_context === null || $refunded_by_user_id === null) {
        $_SESSION['error_message'] = "退费请求参数不完整。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    $refund_result_identifier = false; // 用于接收模型返回的字符串或false

    switch ($item_type_to_refund) {
        case 'registration':
            if (function_exists('processRefundForAppointment')) {
                // 注意：挂号的退费逻辑可能需要单独调整，这里假设它也返回一个标识符
                if (processRefundForAppointment($pdo, $item_id_to_refund, $refunded_by_user_id)) {
                     // 如果它只返回true/false, 我们需要在这里获取门诊号
                     $appt = getAppointmentDetailsByIdWithPatient($pdo, $item_id_to_refund);
                     $refund_result_identifier = "挂号 (门诊号: " . htmlspecialchars($appt['full_outpatient_id'] ?? $item_id_to_refund) . ")";
                }
            }
            break;
        case 'lab_test':
            if (function_exists('requestRefundLabTest')) {
                // [修复] 正确接收模型返回的字符串
                $refund_result_identifier = requestRefundLabTest($pdo, $item_id_to_refund, $refunded_by_user_id);
            }
            break;
        case 'imaging_exam':
            if (function_exists('requestRefundImagingExam')) {
                 // [修复] 正确接收模型返回的字符串
                $refund_result_identifier = requestRefundImagingExam($pdo, $item_id_to_refund, $refunded_by_user_id);
            }
            break;
        case 'prescription':
            if (function_exists('requestRefundPrescription')) {
                 // [修复] 正确接收模型返回的字符串
                $refund_result_identifier = requestRefundPrescription($pdo, $item_id_to_refund, $refunded_by_user_id);
            }
            break;
        case 'disposal':
            if (function_exists('requestRefundDisposalItem')) {
                 // [修复] 正确接收模型返回的字符串
                $refund_result_identifier = requestRefundDisposalItem($pdo, $item_id_to_refund, $refunded_by_user_id);
            }
            break;
        default:
            $_SESSION['error_message'] = "不支持的退费项目类型：" . htmlspecialchars($item_type_to_refund);
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
            exit;
    }

    // [修复] 使用模型函数返回的 $refund_result_identifier 设置成功消息
    if ($refund_result_identifier !== false) {
        $_SESSION['success_message'] = htmlspecialchars($refund_result_identifier) . " 退费成功。";
    } else {
        // 模型函数内部已经设置了具体的失败原因
        if (!isset($_SESSION['error_message'])) { 
            $_SESSION['error_message'] = "项目 (ID: {$item_id_to_refund}) 退费失败，请检查项目状态或联系管理员。";
        }
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
    exit;
}

?>
