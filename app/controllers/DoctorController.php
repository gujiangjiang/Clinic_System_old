<?php
// 文件路径: app/controllers/DoctorController.php
// 描述: 医生工作站模块的控制器 (基于用户提供的v22，仅修正doctor_patient_list以传递科室详情)

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Appointment.php'; // 确保此模型包含更新后的 getTodaysPatientsByDeptAndStatus
require_once __DIR__ . '/../models/MedicalRecord.php'; 
require_once __DIR__ . '/../models/LabTestItem.php'; 
require_once __DIR__ . '/../models/ImagingExamItem.php';
require_once __DIR__ . '/../models/Department.php'; 
require_once __DIR__ . '/../models/Drug.php'; 
require_once __DIR__ . '/../models/Prescription.php'; 
require_once __DIR__ . '/../models/Setting.php'; 
require_once __DIR__ . '/../models/DisposalItem.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/validation_helper.php'; 

// 加载ICD编码数据 (保持用户v22版本逻辑)
$icd_codes_list = [];
$icd_codes_file = __DIR__ . '/../../config/icd_codes.php'; 
if (file_exists($icd_codes_file)) {
    $icd_codes_list = require $icd_codes_file;
} else {
    error_log("DoctorController: CRITICAL - ICD codes data file not found at " . $icd_codes_file);
}

/**
 * 医生工作站主页/仪表盘。
 * (此函数保持与用户提供的v22版本一致)
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_dashboard_or_select_department(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor') {
        $_SESSION['error_message'] = "访问被拒绝或无效的用户角色。";
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }
    if (isset($_SESSION['current_doctor_department_id'])) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $active_departments = [];
    if (function_exists('getDoctorActiveDepartments')) {
        $active_departments = getDoctorActiveDepartments($pdo, $doctor_id);
    } else {
        error_log("DoctorController: CRITICAL - getDoctorActiveDepartments 函数未找到。");
        $_SESSION['error_message'] = "系统内部错误：无法加载医生科室信息，请联系管理员。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); 
        exit;
    }
    if (count($active_departments) === 1) {
        $selected_department = array_shift($active_departments);
        $_SESSION['current_doctor_department_id'] = $selected_department['department_id'];
        $_SESSION['current_doctor_department_name'] = $selected_department['department_name'];
        
        // 从科室详情获取科室类型并存入会话
        $dept_details = null;
        if (function_exists('getDepartmentById')) {
            $dept_details = getDepartmentById($pdo, $selected_department['department_id']);
        }
        $_SESSION['current_doctor_department_type'] = $dept_details['type'] ?? 'outpatient';


        $doctor_user_info = null;
        if (function_exists('getUserById')) {
            $doctor_user_info = getUserById($pdo, $doctor_id);
        }
        $_SESSION['full_name'] = $doctor_user_info['full_name'] ?? ($_SESSION['username'] ?? '未知用户');
        $_SESSION['title'] = $doctor_user_info['title'] ?? '';
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    } elseif (count($active_departments) > 1) {
        $page_title = "选择工作科室";
        $departments_for_selection = $active_departments; 
        require_once __DIR__ . '/../views/doctor/select_department_view.php';
    } else {
        $page_title = "无可用科室";
        $_SESSION['info_message'] = "您当前未被分配到任何激活的科室，请联系管理员。";
        require_once __DIR__ . '/../views/doctor/no_department_view.php';
    }
    // exit; // 确保在 require_once 之后有 exit (如果这是最终操作，但这里不是)
}

/**
 * 处理医生选择工作科室的表单提交。
 * (此函数保持与用户提供的v22版本一致，但确保设置科室类型到会话)
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_set_working_department(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $selected_dept_id = $_POST['selected_department_id'] ?? null;
    if (empty($selected_dept_id) || !ctype_digit((string)$selected_dept_id)) {
        $_SESSION['error_message'] = "请选择一个有效的科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard'); 
        exit;
    }
    $selected_dept_id = (int)$selected_dept_id;
    $is_valid_selection = false;
    $selected_department_name = '';
    $selected_department_type = 'outpatient'; 

    if (function_exists('getDoctorActiveDepartments')) {
        $active_departments = getDoctorActiveDepartments($pdo, $doctor_id);
        foreach ($active_departments as $dept) {
            if ($dept['department_id'] == $selected_dept_id) {
                $is_valid_selection = true;
                $selected_department_name = $dept['department_name'];
                // 获取并存储科室类型
                $dept_details = getDepartmentById($pdo, $selected_dept_id);
                $selected_department_type = $dept_details['type'] ?? 'outpatient';
                break;
            }
        }
    }
    if ($is_valid_selection) {
        $_SESSION['current_doctor_department_id'] = $selected_dept_id;
        $_SESSION['current_doctor_department_name'] = $selected_department_name;
        $_SESSION['current_doctor_department_type'] = $selected_department_type; // 存储科室类型

        $doctor_user_info = null;
        if (function_exists('getUserById')) {
            $doctor_user_info = getUserById($pdo, $doctor_id);
        }
        $_SESSION['full_name'] = $doctor_user_info['full_name'] ?? ($_SESSION['username'] ?? '未知用户');
        $_SESSION['title'] = $doctor_user_info['title'] ?? '';
        $_SESSION['success_message'] = "已选择工作科室：" . htmlspecialchars($selected_department_name);
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
    } else {
        $_SESSION['error_message'] = "无效的科室选择或您无权访问该科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
    }
    exit;
}

/**
 * 医生切换工作科室。
 * (此函数保持与用户提供的v22版本一致，但确保清除科室类型)
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_switch_department(PDO $pdo): void {
    unset($_SESSION['current_doctor_department_id']);
    unset($_SESSION['current_doctor_department_name']);
    unset($_SESSION['current_doctor_department_type']); // 确保也清除类型
    $_SESSION['info_message'] = "请重新选择您的工作科室。";
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
    exit;
}

/**
 * 显示当前选定科室的患者列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_patient_list(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    $current_department_id = $_SESSION['current_doctor_department_id'] ?? null;
    $current_department_name = $_SESSION['current_doctor_department_name'] ?? '未指定';
    // 确保从会话中获取当前工作科室的类型，这是视图v6需要的
    $current_working_department_type = $_SESSION['current_doctor_department_type'] ?? 'outpatient'; 


    if (!$doctor_id || get_current_user_role() !== 'doctor' || !$current_department_id) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $page_title = "患者列表 (" . htmlspecialchars($current_department_name) . ")";
    
    $patients_awaiting = []; // 视图 patient_list_view.php (v6) 期望这个变量名
    $status_filter_param = $_GET['status_filter'] ?? 'pending'; 
    
    $statuses_to_fetch = [];
    if ($status_filter_param === 'pending') {
        $statuses_to_fetch = ['awaiting_consultation'];
    } elseif ($status_filter_param === 'in_consultation') {
        $statuses_to_fetch = ['in_consultation'];
    } elseif ($status_filter_param === 'completed_today') {
        $statuses_to_fetch = ['consultation_completed', 'treatment_completed'];
    } else { 
        $statuses_to_fetch = ['awaiting_consultation']; 
        $status_filter_param = 'pending'; 
    }
    
    if (function_exists('getTodaysPatientsByDeptAndStatus')) {
        // 调用模型函数。Appointment.php (v30) 中的此函数应返回包含
        // 'appointment_department_name' 和 'appointment_department_type' 的记录。
        $patients_awaiting = getTodaysPatientsByDeptAndStatus($pdo, $current_department_id, $statuses_to_fetch);
    } else { 
        error_log("DoctorController: CRITICAL - getTodaysPatientsByDeptAndStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载患者列表。"; 
    }
    
    // $current_department_name 和 $current_working_department_type 已从会话获取并会传递给视图
    // $status_filter_param 也会传递给视图用于高亮筛选按钮
    // $patients_awaiting 数组现在应该包含了每个预约的科室名称和类型
    
    require_once __DIR__ . '/../views/doctor/patient_list_view.php';
}

/**
 * 显示医生就诊页面 (病历书写、开单等)。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_consultation_page(PDO $pdo): void {
    global $icd_codes_list; 

    $doctor_id = get_current_user_id();
    $current_working_department_id = $_SESSION['current_doctor_department_id'] ?? null; 
    $current_working_department_name = $_SESSION['current_doctor_department_name'] ?? '未指定';

    if (!$doctor_id || get_current_user_role() !== 'doctor' || !$current_working_department_id) {
        $_SESSION['error_message'] = "请先登录并选择工作科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $appointment_id = $_GET['appointment_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        $_SESSION['error_message'] = "无效的就诊ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $appointment_id = (int)$appointment_id;

    $appointment_details = null; $medical_record = null; $doctor_info = null;
    if (function_exists('getAppointmentDetailsByIdWithPatient')) {
        $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
    } else { 
        error_log("DoctorController: CRITICAL - getAppointmentDetailsByIdWithPatient 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载就诊详情。"; header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; 
    }
    if (!$appointment_details) { 
        $_SESSION['error_message'] = "无法找到指定的就诊记录 (ID: {$appointment_id})。"; header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; 
    }
    if (!isset($appointment_details['patient_id']) || !isset($appointment_details['patient_name'])) { 
        $_SESSION['error_message'] = "无法获取完整的患者信息 (预约ID: {$appointment_id})。"; 
        error_log("DoctorController: getAppointmentDetailsByIdWithPatient 未返回预期的患者字段。返回: " . print_r($appointment_details, true));
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; 
    }
    if ($appointment_details['department_id'] != $current_working_department_id) {
        $_SESSION['error_message'] = "该预约不属于您当前选择的工作科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    if ($appointment_details['appointment_status'] === 'awaiting_consultation') { 
        if (function_exists('updateAppointmentStatus')) {
            updateAppointmentStatus($pdo, $appointment_id, 'in_consultation'); 
            $appointment_details['appointment_status'] = 'in_consultation'; 
        } else {
            error_log("DoctorController: CRITICAL - updateAppointmentStatus 函数未找到。");
        }
    }
    $patient_id = (int)$appointment_details['patient_id'];
    if (function_exists('getUserById')) { $doctor_info = getUserById($pdo, $doctor_id); }
    $_SESSION['full_name'] = $doctor_info['full_name'] ?? ($_SESSION['full_name'] ?? $_SESSION['username']);
    $_SESSION['title'] = $doctor_info['title'] ?? ($_SESSION['title'] ?? '');
    
    if (function_exists('getOrCreateMedicalRecordByAppointmentId')) {
        $medical_record = getOrCreateMedicalRecordByAppointmentId($pdo, $appointment_id, $patient_id, $doctor_id);
    } else { 
        error_log("DoctorController: CRITICAL - getOrCreateMedicalRecordByAppointmentId 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载或创建病历。"; 
    }
    if (!$medical_record && !isset($_SESSION['error_message'])) { 
        $_SESSION['error_message'] = "无法加载或创建病历记录，请重试。"; 
    }
    
    $lab_test_items_options = function_exists('getAllLabTestItems') ? getAllLabTestItems($pdo, true) : [];
    $imaging_exam_items_options = function_exists('getAllImagingExamItems') ? getAllImagingExamItems($pdo, true) : [];
    $drug_options = function_exists('getAllDrugs') ? getAllDrugs($pdo, true) : [];
    $disposal_items_options = function_exists('getAllDisposalItems') ? getAllDisposalItems($pdo, true) : []; 

    $ordered_lab_tests = function_exists('getOrderedLabTestsForAppointment') ? getOrderedLabTestsForAppointment($pdo, $appointment_id) : [];
    $ordered_imaging_exams = function_exists('getOrderedImagingExamsForAppointment') ? getOrderedImagingExamsForAppointment($pdo, $appointment_id) : [];
    $ordered_prescriptions = function_exists('getPrescriptionsForAppointment') ? getPrescriptionsForAppointment($pdo, $appointment_id) : [];
    $ordered_disposal_items = function_exists('getOrderedDisposalItemsForAppointment') ? getOrderedDisposalItemsForAppointment($pdo, $appointment_id) : []; 

    $allowed_transfer_statuses = ['awaiting_consultation', 'in_consultation'];
    $can_transfer_department = in_array(($appointment_details['appointment_status'] ?? ''), $allowed_transfer_statuses);

    $page_title = "患者就诊 - " . htmlspecialchars($appointment_details['patient_name']);
    $icd_codes_for_view = $icd_codes_list;

    require_once __DIR__ . '/../views/doctor/consultation_view.php';
}

/**
 * 处理保存病历和诊毕操作。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_save_medical_record_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $appointment_id = $_POST['appointment_id'] ?? null;
    $medical_record_id = $_POST['medical_record_id'] ?? null; 
    $patient_id_from_form = $_POST['patient_id'] ?? null;

    if (empty($appointment_id) || !ctype_digit((string)$appointment_id) || empty($patient_id_from_form) || !ctype_digit((string)$patient_id_from_form) ) {
        $_SESSION['error_message'] = "无效的预约或患者信息，无法保存病历。";
        $redirect_url = !empty($appointment_id) ? APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id : APP_BASE_URL . 'index.php?page=doctor_patient_list';
        header('Location: ' . $redirect_url); 
        exit;
    }
    $appointment_id = (int)$appointment_id; 
    $patient_id = (int)$patient_id_from_form;
    
    $current_medical_record = null;
    if (!empty($medical_record_id) && function_exists('getMedicalRecordByAppointmentId')) { 
         $current_medical_record = getMedicalRecordByAppointmentId($pdo, $appointment_id);
    } elseif (empty($medical_record_id) && function_exists('getOrCreateMedicalRecordByAppointmentId')) {
        $current_medical_record = getOrCreateMedicalRecordByAppointmentId($pdo, $appointment_id, $patient_id, $doctor_id);
        if ($current_medical_record && isset($current_medical_record['id'])) { 
            $medical_record_id = $current_medical_record['id']; 
        } else { 
            $_SESSION['error_message'] = "无法创建或关联病历记录。"; 
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
            exit;
        }
    }
    if (empty($medical_record_id) || !ctype_digit((string)$medical_record_id)) {
        $_SESSION['error_message'] = "无效的病历ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit;
    }
    $medical_record_id = (int)$medical_record_id; 

    $is_finishing_consultation = isset($_POST['finish_consultation']);
    if (function_exists('getMedicalRecordById')) { 
        $current_medical_record_for_status_check = getMedicalRecordById($pdo, $medical_record_id);
        if ($current_medical_record_for_status_check && $current_medical_record_for_status_check['status'] === 'finalized' && !$is_finishing_consultation) {
            $_SESSION['error_message'] = "病历已定稿，不能再通过普通保存进行修改。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
            exit;
        }
    }
    
    $doctor_full_name_for_signature = $_SESSION['full_name'] ?? $_SESSION['username']; 
    $recordData = [ 
        'chief_complaint' => trim($_POST['chief_complaint'] ?? ''), 
        'history_present_illness' => trim($_POST['history_present_illness'] ?? ''),
        'past_medical_history' => trim($_POST['past_medical_history'] ?? ''), 
        'physical_examination' => trim($_POST['physical_examination'] ?? ''),
        'preliminary_diagnosis_icd_code' => trim($_POST['preliminary_diagnosis_icd_code'] ?? '') ?: null, // 获取ICD编码
        'preliminary_diagnosis_text' => trim($_POST['preliminary_diagnosis_text'] ?? ''), 
        'doctor_signature' => $doctor_full_name_for_signature, 
    ];
    if (empty($recordData['chief_complaint']) || empty($recordData['history_present_illness']) || empty($recordData['preliminary_diagnosis_text'])) {
        $_SESSION['error_message'] = "主诉、现病史和初步诊断（诊断名称/描述）为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit;
    }
    
    $pdo->beginTransaction();
    try {
        if ($is_finishing_consultation) {
            $recordData['status'] = 'finalized'; 
            if (!function_exists('updateAppointmentStatus')) throw new Exception("预约系统功能异常(updateStatus)。");
            updateAppointmentStatus($pdo, $appointment_id, 'consultation_completed'); 
            $_SESSION['success_message'] = "患者就诊已完成，病历已最终确定。";
        } else {
            $recordData['status'] = 'draft'; 
            $_SESSION['success_message'] = "病历已保存。";
        }
        if (!function_exists('updateMedicalRecord')) throw new Exception("病历系统功能异常(update)。");
        if (!updateMedicalRecord($pdo, $medical_record_id, $recordData)) { 
            throw new Exception("保存病历内容时发生未知错误。");
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("保存病历或诊毕操作失败 (Appointment ID: {$appointment_id}): " . $e->getMessage());
        $_SESSION['error_message'] = "操作失败：" . $e->getMessage();
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    exit;
}

/**
 * 显示转科表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_show_transfer_department_form(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor') { 
        header('Location: ' . APP_BASE_URL . 'login.php'); 
        exit; 
    }
    $appointment_id = $_GET['appointment_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) { 
        $_SESSION['error_message'] = "无效的预约ID，无法进行转科。"; 
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? APP_BASE_URL . 'index.php?page=doctor_patient_list')); 
        exit; 
    }
    $appointment_id = (int)$appointment_id;
    $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
    if (!$appointment_details) { 
        $_SESSION['error_message'] = "找不到要转科的预约记录。"; 
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
        exit; 
    }
    $allowed_transfer_statuses = ['awaiting_consultation', 'in_consultation'];
    if (!in_array($appointment_details['appointment_status'], $allowed_transfer_statuses)) { 
        $_SESSION['error_message'] = "当前预约状态 ({$appointment_details['appointment_status']}) 不允许转科。"; 
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit; 
    }
    $all_active_departments = [];
    if (function_exists('getAllDepartments')) { 
        $all_active_departments = getAllDepartments($pdo, true); 
    } else { 
        $_SESSION['error_message'] = "系统错误：无法加载科室列表。"; 
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit; 
    }
    $transfer_to_departments = array_filter($all_active_departments, function($dept) use ($appointment_details) { 
        return $dept['id'] != $appointment_details['department_id']; 
    });
    if (empty($transfer_to_departments)) { 
        $_SESSION['info_message'] = "没有其他可转入的科室。"; 
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit; 
    }
    $page_title = "患者转科 - " . htmlspecialchars($appointment_details['patient_name']);
    require_once __DIR__ . '/../views/doctor/transfer_department_form_view.php';
}

/**
 * 处理转科操作。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_process_transfer_department_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') { 
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard'); 
        exit; 
    }
    $appointment_id = $_POST['appointment_id_to_transfer'] ?? null;
    $new_department_id = $_POST['new_department_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id) || empty($new_department_id) || !ctype_digit((string)$new_department_id)) {
        $_SESSION['error_message'] = "无效的预约ID或目标科室ID。";
        $redirect_url = !empty($appointment_id) ? APP_BASE_URL . 'index.php?page=doctor_show_transfer_form&appointment_id=' . $appointment_id : APP_BASE_URL . 'index.php?page=doctor_patient_list';
        header('Location: ' . $redirect_url); 
        exit;
    }
    $appointment_id = (int)$appointment_id;
    $new_department_id = (int)$new_department_id;
    if (function_exists('transferAppointmentDepartment')) {
        if (transferAppointmentDepartment($pdo, $appointment_id, $new_department_id, $doctor_id)) {
            $_SESSION['success_message'] = "患者已成功转至新科室，请在新科室的患者列表中查看。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        } else {
            $_SESSION['error_message'] = "转科失败。可能原因：预约状态不允许转科，或目标科室与当前科室相同，或数据库错误。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_show_transfer_form&appointment_id=' . $appointment_id);
        }
    } else {
        $_SESSION['error_message'] = "系统错误：转科功能不可用。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    }
    exit;
}

/**
 * 处理开具检验单的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_order_lab_test_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    $appointment_id = $_POST['appointment_id_for_order'] ?? null;
    $patient_id = $_POST['patient_id_for_order'] ?? null;
    $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
    $lab_test_item_ids = $_POST['lab_test_item_ids'] ?? []; 

    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        $_SESSION['error_message'] = "无效的预约信息，无法开具检验单。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
        exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id; 

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($lab_test_item_ids) || !is_array($lab_test_item_ids)) {
        $_SESSION['error_message'] = "开具检验单失败：缺少必要信息（预约、患者、病历ID）或未选择项目。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    $success_count = 0;
    $error_count = 0;

    foreach ($lab_test_item_ids as $item_id_str) {
        $item_id = (int)$item_id_str;
        if ($item_id <= 0) continue;
        $item_details = null;
        if(function_exists('getLabTestItemById')) $item_details = getLabTestItemById($pdo, $item_id);
        
        if (!$item_details || !isset($item_details['price'])) {
            error_log("开具检验单错误：无法获取项目ID {$item_id} 的价格信息。");
            $error_count++;
            continue;
        }
        $orderData = [
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id_for_redirect,
            'patient_id' => $patient_id,
            'lab_test_item_id' => $item_id,
            'price_at_order' => (float)$item_details['price'],
            'ordered_by_doctor_id' => $doctor_id,
        ];
        if (function_exists('createOrderedLabTest') && createOrderedLabTest($pdo, $orderData)) {
            $success_count++;
        } else {
            $error_count++;
            error_log("开具检验项目ID {$item_id} 失败 (Appt ID: {$appointment_id_for_redirect})。模型返回false。");
        }
    }

    if ($success_count > 0) {
        $_SESSION['success_message'] = "成功开具 " . $success_count . " 项检验。";
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        $_SESSION['error_message'] = trim($existing_error . " 有 " . $error_count . " 项检验开具失败，请检查。");
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
    exit;
}

/**
 * 处理开具检查单的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_order_imaging_exam_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    $appointment_id = $_POST['appointment_id_for_order'] ?? null;
    $patient_id = $_POST['patient_id_for_order'] ?? null;
    $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
    $imaging_exam_item_ids = $_POST['imaging_exam_item_ids'] ?? [];

    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        $_SESSION['error_message'] = "无效的预约信息，无法开具检查单。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id;

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($imaging_exam_item_ids) || !is_array($imaging_exam_item_ids)) {
        $_SESSION['error_message'] = "开具检查单失败：缺少必要信息（预约、患者、病历ID）或未选择项目。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;
    
    $success_count = 0;
    $error_count = 0;

    foreach ($imaging_exam_item_ids as $item_id_str) {
        $item_id = (int)$item_id_str;
        if ($item_id <= 0) continue;
        $item_details = null;
        if(function_exists('getImagingExamItemById')) $item_details = getImagingExamItemById($pdo, $item_id);

        if (!$item_details || !isset($item_details['price'])) {
            error_log("开具检查单错误：无法获取项目ID {$item_id} 的价格信息。");
            $error_count++;
            continue;
        }
        $orderData = [
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id_for_redirect,
            'patient_id' => $patient_id,
            'imaging_exam_item_id' => $item_id,
            'price_at_order' => (float)$item_details['price'],
            'ordered_by_doctor_id' => $doctor_id,
        ];
        if (function_exists('createOrderedImagingExam') && createOrderedImagingExam($pdo, $orderData)) {
            $success_count++;
        } else {
            $error_count++;
            error_log("开具检查项目ID {$item_id} 失败 (Appt ID: {$appointment_id_for_redirect})。");
        }
    }
    
    if ($success_count > 0) {
        $_SESSION['success_message'] = "成功开具 " . $success_count . " 项检查。";
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        $_SESSION['error_message'] = trim($existing_error . " 有 " . $error_count . " 项检查开具失败，请检查。");
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
    exit;
}

/**
 * 处理开具处方的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_order_prescription_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    $appointment_id = $_POST['appointment_id_for_order'] ?? null;
    $patient_id = $_POST['patient_id_for_order'] ?? null;
    $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
    $prescription_items_data = $_POST['prescription_items'] ?? [];
    $prescription_notes = trim($_POST['prescription_main_notes'] ?? '');

    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        $_SESSION['error_message'] = "无效的预约信息，无法开具处方。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id;

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($prescription_items_data) || !is_array($prescription_items_data)) {
        $_SESSION['error_message'] = "开具处方失败：缺少必要信息或未选择药品。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    $prescriptionData = [
        'medical_record_id' => $medical_record_id,
        'appointment_id' => $appointment_id_for_redirect,
        'patient_id' => $patient_id,
        'doctor_id' => $doctor_id,
        'prescription_text' => $prescription_notes
    ];
    $validDetailsData = [];
    foreach ($prescription_items_data as $item) {
        if (!empty($item['drug_id']) && !empty($item['quantity']) && (int)$item['quantity'] > 0) {
            $validDetailsData[] = [
                'drug_id' => (int)$item['drug_id'],
                'quantity' => (int)$item['quantity'],
                'dosage' => trim($item['dosage'] ?? ''),
                'frequency' => trim($item['frequency'] ?? ''),
                'route' => trim($item['route'] ?? ''),
                'notes' => trim($item['notes'] ?? '')
            ];
        }
    }
    if (empty($validDetailsData)) {
        $_SESSION['error_message'] = "开具处方失败：未填写有效的药品明细。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }

    if (function_exists('createPrescriptionWithDetails')) {
        $prescriptionId = createPrescriptionWithDetails($pdo, $prescriptionData, $validDetailsData);
        if ($prescriptionId) {
            $_SESSION['success_message'] = "处方 (ID: {$prescriptionId}) 开具成功！药品库存已更新。";
            // 新增：设置会话变量以触发打印
            $_SESSION['auto_print_prescription_id'] = $prescriptionId;
        } else {
            if (isset($_SESSION['prescription_error_specific'])) {
                $_SESSION['error_message'] = $_SESSION['prescription_error_specific'];
                unset($_SESSION['prescription_error_specific']);
            } else {
                $_SESSION['error_message'] = "开具处方失败，请检查药品信息或联系管理员。";
            }
        }
    } else {
        $_SESSION['error_message'] = "系统错误：处方功能不可用。";
        error_log("DoctorController: CRITICAL - createPrescriptionWithDetails 函数未找到。");
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
    exit;
}

/**
 * 处理删除医生开具的待收费检验单的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_delete_ordered_lab_test_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    $appointment_id_redirect = $_GET['appointment_id'] ?? null; 

    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    
    $ordered_item_id = $_POST['ordered_item_id'] ?? null;

    if (empty($ordered_item_id) || !ctype_digit((string)$ordered_item_id)) {
        $_SESSION['error_message'] = "无效的项目ID。";
    } else {
        if (function_exists('deletePendingOrderedLabTest') && deletePendingOrderedLabTest($pdo, (int)$ordered_item_id)) {
            $_SESSION['success_message'] = "待收费检验单 (ID: " . htmlspecialchars($ordered_item_id) . ") 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除待收费检验单 (ID: " . htmlspecialchars($ordered_item_id) . ") 失败。可能已被支付或不存在。";
        }
    }
    if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
    }
    exit;
}

/**
 * 处理删除医生开具的待收费检查单的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_delete_ordered_imaging_exam_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    $appointment_id_redirect = $_GET['appointment_id'] ?? null;

    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    
    $ordered_item_id = $_POST['ordered_item_id'] ?? null;

    if (empty($ordered_item_id) || !ctype_digit((string)$ordered_item_id)) {
        $_SESSION['error_message'] = "无效的项目ID。";
    } else {
        if (function_exists('deletePendingOrderedImagingExam') && deletePendingOrderedImagingExam($pdo, (int)$ordered_item_id)) {
            $_SESSION['success_message'] = "待收费检查单 (ID: " . htmlspecialchars($ordered_item_id) . ") 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除待收费检查单 (ID: " . htmlspecialchars($ordered_item_id) . ") 失败。可能已被支付或不存在。";
        }
    }
    if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
    }
    exit;
}

/**
 * 处理删除医生开具的待支付处方的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_delete_prescription_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    $appointment_id_redirect = $_GET['appointment_id'] ?? null;

    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    
    $prescription_id = $_POST['prescription_id'] ?? null;

    if (empty($prescription_id) || !ctype_digit((string)$prescription_id)) {
        $_SESSION['error_message'] = "无效的处方ID。";
    } else {
        if (function_exists('deletePendingPrescription') && deletePendingPrescription($pdo, (int)$prescription_id)) {
            $_SESSION['success_message'] = "待支付处方 (ID: " . htmlspecialchars($prescription_id) . ") 已成功删除，药品库存已恢复。";
        } else {
            $_SESSION['error_message'] = "删除待支付处方 (ID: " . htmlspecialchars($prescription_id) . ") 失败。可能已被支付或不存在。";
        }
    }
    if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
    }
    exit;
}

/**
 * 显示打印病历的专用页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_print_medical_record_page(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor') {
        // 此处不应直接输出错误，因为可能在HTML头部之前
        // index.php 中已经做了权限检查，这里是双重保险
        // 如果真的到这里，说明 index.php 的检查可能被绕过
        error_log("doctor_print_medical_record_page: Unauthorized access attempt by non-doctor or not logged in user.");
        echo "权限不足。"; // 或者一个更友好的错误页面
        exit;
    }

    $appointment_id = $_GET['appointment_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        echo "无效的预约ID。";
        exit;
    }
    $appointment_id = (int)$appointment_id;

    // 获取所有需要打印的数据
    $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
    if (!$appointment_details) {
        echo "找不到预约记录。";
        exit;
    }
    $medical_record = getMedicalRecordByAppointmentId($pdo, $appointment_id); // 获取病历，不自动创建
    if (!$medical_record) {
        // 如果没有病历，也允许打印基本信息和医嘱，但病历部分会为空
        // 或者提示“尚未书写病历”
    }

    $ordered_lab_tests = getOrderedLabTestsForAppointment($pdo, $appointment_id);
    $ordered_imaging_exams = getOrderedImagingExamsForAppointment($pdo, $appointment_id);
    $ordered_prescriptions = getPrescriptionsForAppointment($pdo, $appointment_id);
    $hospital_settings = getSystemSettings($pdo); // 获取医院名称等

    $page_title = "打印病历 - " . htmlspecialchars($appointment_details['patient_name'] ?? '未知患者');
    
    // 加载专用的打印视图文件
    require_once __DIR__ . '/../views/doctor/print_medical_record_view.php';
}

/**
 * 处理开具处置项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_order_disposal_item_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    $appointment_id = $_POST['appointment_id_for_order'] ?? null;
    $patient_id = $_POST['patient_id_for_order'] ?? null;
    $medical_record_id = $_POST['medical_record_id_for_order'] ?? null;
    // 假设前端提交的是一个包含 disposal_item_id, quantity, notes 的数组
    // 例如 $_POST['disposal_orders'] = [ 0 => ['item_id'=>1, 'quantity'=>1, 'notes'=>'...'], 1 => [...] ]
    $disposal_orders_data = $_POST['disposal_orders'] ?? []; 

    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        $_SESSION['error_message'] = "无效的预约信息，无法开具处置项目。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
        exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id; 

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || 
        empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || 
        empty($disposal_orders_data) || !is_array($disposal_orders_data)) {
        $_SESSION['error_message'] = "开具处置项目失败：缺少必要信息或未选择项目。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    $success_count = 0;
    $error_count = 0;
    $error_messages = [];

    if (!function_exists('getDisposalItemById') || !function_exists('createOrderedDisposalItem')) {
        $_SESSION['error_message'] = "系统错误：处置项目功能组件缺失。";
        error_log("DoctorController: getDisposalItemById or createOrderedDisposalItem function not found.");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }

    foreach ($disposal_orders_data as $order_data) {
        $item_id = $order_data['item_id'] ?? null;
        $quantity = $order_data['quantity'] ?? 1; // 默认为1
        $notes = trim($order_data['notes'] ?? '');

        if (empty($item_id) || !ctype_digit((string)$item_id) || !ctype_digit((string)$quantity) || (int)$quantity <= 0) {
            $error_count++;
            $error_messages[] = "项目ID无效或数量不正确。";
            continue;
        }
        $item_id = (int)$item_id;
        $quantity = (int)$quantity;

        $disposal_item_details = getDisposalItemById($pdo, $item_id);
        if (!$disposal_item_details || !isset($disposal_item_details['price'])) {
            error_log("开具处置项目错误：无法获取项目ID {$item_id} 的价格信息。");
            $error_count++;
            $error_messages[] = "无法获取处置项目 " . htmlspecialchars($item_id) . " 的详情。";
            continue;
        }

        $data_to_create = [
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id_for_redirect,
            'patient_id' => $patient_id,
            'disposal_item_id' => $item_id,
            'price_at_order' => (float)$disposal_item_details['price'],
            'quantity' => $quantity,
            'notes' => $notes,
            'ordered_by_doctor_id' => $doctor_id,
        ];

        if (createOrderedDisposalItem($pdo, $data_to_create)) {
            $success_count++;
        } else {
            $error_count++;
            $error_messages[] = "开具处置项目 '" . htmlspecialchars($disposal_item_details['name']) . "' 失败。";
            error_log("开具处置项目ID {$item_id} 失败 (Appt ID: {$appointment_id_for_redirect})。模型返回false。");
        }
    }

    if ($success_count > 0) {
        $_SESSION['success_message'] = "成功开具 " . $success_count . " 项处置。";
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        $_SESSION['error_message'] = trim($existing_error . " 有 " . $error_count . " 项处置开具失败：" . implode(" ", $error_messages));
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
    exit;
}
/**
 * 处理删除医生开具的待收费处置项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_delete_ordered_disposal_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    // 从 GET 获取 appointment_id 用于重定向，因为删除通常是通过链接或GET参数触发ID，但实际删除通过POST保护
    $appointment_id_redirect = $_GET['appointment_id'] ?? null; 

    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作或权限不足。";
        // 如果 appointment_id_redirect 有效，尝试重定向回就诊页，否则到医生仪表盘
        $fallback_redirect = $appointment_id_redirect && ctype_digit((string)$appointment_id_redirect) ? 
                             'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect : 
                             'index.php?page=doctor_dashboard';
        header('Location: ' . APP_BASE_URL . $fallback_redirect);
        exit;
    }
    
    $ordered_disposal_item_id = $_POST['ordered_item_id'] ?? null; // 确保与表单中的 name 一致

    if (empty($ordered_disposal_item_id) || !ctype_digit((string)$ordered_disposal_item_id)) {
        $_SESSION['error_message'] = "无效的处置项目ID。";
    } else {
        if (function_exists('deletePendingOrderedDisposalItem')) { // 此函数在 Appointment.php 中
            if (deletePendingOrderedDisposalItem($pdo, (int)$ordered_disposal_item_id)) {
                $_SESSION['success_message'] = "待收费处置项目 (ID: " . htmlspecialchars($ordered_disposal_item_id) . ") 已成功删除。";
            } else {
                $_SESSION['error_message'] = "删除待收费处置项目 (ID: " . htmlspecialchars($ordered_disposal_item_id) . ") 失败。可能已被支付、不存在或数据库错误。";
            }
        } else {
            $_SESSION['error_message'] = "系统错误：删除处置项目功能不可用。";
            error_log("DoctorController: deletePendingOrderedDisposalItem function not found in Appointment.php model.");
        }
    }

    // 重定向回就诊页面
    if ($appointment_id_redirect && ctype_digit((string)$appointment_id_redirect)) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect);
    } else {
        // 如果由于某种原因无法获取到 appointment_id_redirect，则回退到患者列表或仪表盘
        error_log("DoctorController: Missing appointment_id for redirect after deleting disposal item.");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
    }
    exit;
}

?>