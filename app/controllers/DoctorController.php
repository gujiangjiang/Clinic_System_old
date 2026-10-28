<?php
// 文件路径: app/controllers/DoctorController.php
// 描述: 医生工作站模块的控制器 (版本24 - 抽离单号生成逻辑到助手文件)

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
require_once __DIR__ . '/../helpers/number_helper.php'; // [修改] 新增对单号生成助手的引用
require_once __DIR__ . '/../helpers/permission_helper.php'; // [重构] 医生对象级授权校验（跨入口共用）
// [新增] 引入新的Dashboard模型
require_once __DIR__ . '/../models/Dashboard.php';

/**
 * [关键修改] 医生工作站的统一入口。
 * - 如果未选择科室，则显示科室选择界面。
 * - 如果已选择科室，则显示包含统计数据的工作台仪表盘。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_dashboard_or_select_department(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || !user_has_role('doctor')) {
        set_error_message("访问被拒绝或无效的用户角色。");
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }

    // 检查会话中是否已选择工作科室
    if (isset($_SESSION['current_doctor_department_id'])) {
        $page_title = "医生工作台";
        $welcome_message = "欢迎回来，" . htmlspecialchars($_SESSION['full_name'] ?? '医生') . "！";
        
        $dashboardModel = new DashboardModel($pdo);
        $today = date('Y-m-d');

        // [关键修改] 调用新的、获取医生个人详细数据的方法
        $doctor_stats = $dashboardModel->getDoctorTodayDetailedStats($doctor_id, $today);

        // [关键修改] 构建只包含医生个人数据的卡片
        $dashboard_cards = [
            [
                'title' => '我今日诊毕人次',
                'main_number' => $doctor_stats['patients_seen']['total'] ?? 0,
                'sub_stats' => [
                    ['label' => '门诊', 'value' => $doctor_stats['patients_seen']['outpatient'] ?? 0],
                    ['label' => '急诊', 'value' => $doctor_stats['patients_seen']['emergency'] ?? 0]
                ]
            ],
            [
                'title' => '我今日产生费用 (元)',
                'main_number' => number_format($doctor_stats['revenue']['total'] ?? 0, 2),
                'details_class' => 'revenue-details',
                'sub_stats' => [
                    ['label' => '挂号费', 'value' => number_format($doctor_stats['revenue']['registration'] ?? 0, 2)],
                    ['label' => '药品费', 'value' => number_format($doctor_stats['revenue']['prescription'] ?? 0, 2)],
                    ['label' => '检验费', 'value' => number_format($doctor_stats['revenue']['lab_test'] ?? 0, 2)],
                    ['label' => '检查费', 'value' => number_format($doctor_stats['revenue']['imaging_exam'] ?? 0, 2)],
                    ['label' => '处置费', 'value' => number_format($doctor_stats['revenue']['disposal'] ?? 0, 2)],
                ]
            ]
        ];

        require_once __DIR__ . '/../views/dashboard/general_dashboard_view.php';
        
    } else {
        // 如果未选择科室，显示科室选择逻辑
        $active_departments = getDoctorActiveDepartments($pdo, $doctor_id);
        
        if (count($active_departments) === 1) {
            // 只有一个科室，自动选择并重定向回仪表盘
            $selected_department = array_shift($active_departments);
            $_SESSION['current_doctor_department_id'] = $selected_department['department_id'];
            $_SESSION['current_doctor_department_name'] = $selected_department['department_name'];
            $dept_details = getDepartmentById($pdo, $selected_department['department_id']);
            $_SESSION['current_doctor_department_type'] = $dept_details['type'] ?? 'outpatient';
            $doctor_user_info = getUserById($pdo, $doctor_id);
            $_SESSION['full_name'] = $doctor_user_info['full_name'] ?? ($_SESSION['username'] ?? '未知用户');
            $_SESSION['title'] = $doctor_user_info['title'] ?? '';
            header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); // 重定向回dashboard
            exit;
        } elseif (count($active_departments) > 1) {
            // 有多个科室，显示选择页面
            $page_title = "选择工作科室";
            $departments_for_selection = $active_departments; 
            require_once __DIR__ . '/../views/doctor/select_department_view.php';
        } else {
            // 没有可用科室，显示提示页面
            $page_title = "无可用科室";
            set_info_message("您当前未被分配到任何激活的科室，请联系管理员。");
            require_once __DIR__ . '/../views/doctor/no_department_view.php';
        }
    }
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
        set_error_message("请选择一个有效的科室。");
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
        set_success_message("已选择工作科室：" . htmlspecialchars($selected_department_name));
        // [关键修改] 选择科室后，重定向到仪表盘而不是患者列表
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); 
    } else {
        set_error_message("无效的科室选择或您无权访问该科室。");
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
    set_info_message("请重新选择您的工作科室。");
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
        set_error_message("系统错误：无法加载患者列表。"); 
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
        set_error_message("请先登录并选择工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $appointment_id = $_GET['appointment_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        set_error_message("无效的就诊ID。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $appointment_id = (int)$appointment_id;

    $appointment_details = null; $medical_record = null; $doctor_info = null;
    if (function_exists('getAppointmentDetailsByIdWithPatient')) {
        $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
    } else { 
        error_log("DoctorController: CRITICAL - getAppointmentDetailsByIdWithPatient 函数未找到。");
        set_error_message("系统错误：无法加载就诊详情。"); header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; 
    }
    if (!$appointment_details) { 
        set_error_message("无法找到指定的就诊记录 (ID: {$appointment_id})。"); 
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; 
    }
    
    // [关键修复] 当患者不属于当前科室时，加载跳转页面而不是直接报错
    if ($appointment_details['department_id'] != $current_working_department_id) {
        $redirect_message = "该患者已转科或不属于您当前的工作科室。";
        $redirect_url = APP_BASE_URL . 'index.php?page=doctor_patient_list';
        $message_type = 'error';
        // 加载通用跳转视图并退出，避免后续代码执行和 "headers already sent" 错误
        require_once __DIR__ . '/../views/layouts/redirect_with_message_view.php';
        return; // 使用 return 替代 exit，更优雅
    }
    if (!isset($appointment_details['patient_id']) || !isset($appointment_details['patient_name'])) { 
        set_error_message("无法获取完整的患者信息 (预约ID: {$appointment_id})。"); 
        error_log("DoctorController: getAppointmentDetailsByIdWithPatient 未返回预期的患者字段。返回: " . print_r($appointment_details, true));
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; 
    }
    if ($appointment_details['department_id'] != $current_working_department_id) {
        set_error_message("该预约不属于您当前选择的工作科室。");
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
        set_error_message("系统错误：无法加载或创建病历。"); 
    }
    if (!$medical_record && !isset($_SESSION['error_message'])) { 
        set_error_message("无法加载或创建病历记录，请重试。"); 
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
        set_error_message("无效的预约或患者信息，无法保存病历。");
        $redirect_url = !empty($appointment_id) ? APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id : APP_BASE_URL . 'index.php?page=doctor_patient_list';
        header('Location: ' . $redirect_url); 
        exit;
    }
    $appointment_id = (int)$appointment_id; 
    $patient_id = (int)$patient_id_from_form;

    // 对象级授权：只能为当前工作科室的预约保存病历
    if (!doctor_can_access_appointment($pdo, $appointment_id)) {
        set_error_message("无权保存该就诊的病历：预约不属于您当前的工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    
    $current_medical_record = null;
    if (!empty($medical_record_id) && function_exists('getMedicalRecordByAppointmentId')) { 
         $current_medical_record = getMedicalRecordByAppointmentId($pdo, $appointment_id);
    } elseif (empty($medical_record_id) && function_exists('getOrCreateMedicalRecordByAppointmentId')) {
        $current_medical_record = getOrCreateMedicalRecordByAppointmentId($pdo, $appointment_id, $patient_id, $doctor_id);
        if ($current_medical_record && isset($current_medical_record['id'])) { 
            $medical_record_id = $current_medical_record['id']; 
        } else { 
            set_error_message("无法创建或关联病历记录。"); 
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
            exit;
        }
    }
    if (empty($medical_record_id) || !ctype_digit((string)$medical_record_id)) {
        set_error_message("无效的病历ID。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit;
    }
    $medical_record_id = (int)$medical_record_id; 

    $is_finishing_consultation = isset($_POST['finish_consultation']);
    // 病历定稿保护：已定稿的病历不允许再通过普通保存进行修改（诊毕操作本身除外）
    if ($current_medical_record && isset($current_medical_record['status'])
        && $current_medical_record['status'] === 'finalized' && !$is_finishing_consultation) {
        set_error_message("病历已定稿，不能再通过普通保存进行修改。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
        exit;
    }
    
    $doctor_full_name_for_signature = $_SESSION['full_name'] ?? $_SESSION['username']; 
    $recordData = [ 
        'chief_complaint' => trim($_POST['chief_complaint'] ?? ''), 
        'history_present_illness' => trim($_POST['history_present_illness'] ?? ''),
        'past_medical_history' => trim($_POST['past_medical_history'] ?? ''), 
        'physical_examination' => trim($_POST['physical_examination'] ?? ''),
        'preliminary_diagnosis_icd_code' => trim($_POST['preliminary_diagnosis_icd_code'] ?? '') ?: null, // 获取ICD编码
        'preliminary_diagnosis_text' => trim($_POST['preliminary_diagnosis_text'] ?? ''), 
        'doctor_advice' => trim($_POST['doctor_advice'] ?? ''), 
        'doctor_signature' => $doctor_full_name_for_signature, 
    ];
    // 1. 校验基本必填项
    if (empty($recordData['chief_complaint']) || empty($recordData['history_present_illness']) || empty($recordData['preliminary_diagnosis_text'])) {
        set_error_message("主诉、现病史和初步诊断为必填项。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit;
    }
    // 2. 严格校验ICD编码，防止只填诊断名称不选编码的情况
    if (empty($recordData['preliminary_diagnosis_icd_code'])) {
        set_error_message("请通过搜索选择一个有效的诊断后再保存。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); 
        exit;
    }
    
    $pdo->beginTransaction();
    try {
        if ($is_finishing_consultation) {
            $recordData['status'] = 'finalized'; 
            if (!function_exists('updateAppointmentStatus')) throw new Exception("预约系统功能异常(updateStatus)。");
            updateAppointmentStatus($pdo, $appointment_id, 'consultation_completed'); 
            set_success_message("患者就诊已完成，病历已最终确定。");
        } else {
            $recordData['status'] = 'draft'; 
            set_success_message("病历已保存。");
        }
        if (!function_exists('updateMedicalRecord')) throw new Exception("病历系统功能异常(update)。");
        if (!updateMedicalRecord($pdo, $medical_record_id, $recordData)) { 
            throw new Exception("保存病历内容时发生未知错误。");
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("保存病历或诊毕操作失败 (Appointment ID: {$appointment_id}): " . $e->getMessage());
        set_error_message("操作失败：" . $e->getMessage());
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    exit;
}

/**
 * 显示转科表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_show_transfer_department_form(PDO $pdo): void {
    // 注意：本函数为页面渲染函数，在 header.php 输出之后执行，
    // 错误跳转必须使用 redirect_with_message_view.php 视图（header() 在此已失效）。
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor') {
        $redirect_message = "请先登录医生账号。";
        $redirect_url = APP_BASE_URL . 'login.php';
        $message_type = 'error';
        require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
        return;
    }
    $appointment_id = $_GET['appointment_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        $redirect_message = "无效的预约ID，无法进行转科。";
        $redirect_url = APP_BASE_URL . 'index.php?page=doctor_patient_list';
        $message_type = 'error';
        require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
        return;
    }
    $appointment_id = (int)$appointment_id;
    $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
    if (!$appointment_details) {
        $redirect_message = "找不到要转科的预约记录。";
        $redirect_url = APP_BASE_URL . 'index.php?page=doctor_patient_list';
        $message_type = 'error';
        require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
        return;
    }
    // 对象级授权：只能转出当前工作科室的预约
    if (!doctor_can_access_appointment($pdo, $appointment_id)) {
        $redirect_message = "该预约不属于您当前的工作科室，无法转科。";
        $redirect_url = APP_BASE_URL . 'index.php?page=doctor_patient_list';
        $message_type = 'error';
        require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
        return;
    }
    $allowed_transfer_statuses = ['awaiting_consultation', 'in_consultation'];
    if (!in_array($appointment_details['appointment_status'], $allowed_transfer_statuses)) {
        $redirect_message = "当前预约状态 ({$appointment_details['appointment_status']}) 不允许转科。";
        $redirect_url = APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id;
        $message_type = 'error';
        require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
        return;
    }
    $all_active_departments = [];
    if (function_exists('getAllDepartments')) {
        $all_active_departments = getAllDepartments($pdo, true);
    } else {
        $redirect_message = "系统错误：无法加载科室列表。";
        $redirect_url = APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id;
        $message_type = 'error';
        require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
        return;
    }
    $transfer_to_departments = array_filter($all_active_departments, function($dept) use ($appointment_details) { 
        return $dept['id'] != $appointment_details['department_id']; 
    });
    if (empty($transfer_to_departments)) { 
        set_info_message("没有其他可转入的科室。"); 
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
        set_error_message("无效的预约ID或目标科室ID。");
        $redirect_url = !empty($appointment_id) ? APP_BASE_URL . 'index.php?page=doctor_show_transfer_form&appointment_id=' . $appointment_id : APP_BASE_URL . 'index.php?page=doctor_patient_list';
        header('Location: ' . $redirect_url); 
        exit;
    }
    $appointment_id = (int)$appointment_id;
    $new_department_id = (int)$new_department_id;

    // 对象级授权：只能转出当前工作科室的预约
    if (!doctor_can_access_appointment($pdo, $appointment_id)) {
        set_error_message("无权转出该就诊：预约不属于您当前的工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    if (function_exists('transferAppointmentDepartment')) {
        if (transferAppointmentDepartment($pdo, $appointment_id, $new_department_id, $doctor_id)) {
            set_success_message("患者已成功转至新科室，请在新科室的患者列表中查看。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        } else {
            set_error_message("转科失败。可能原因：预约状态不允许转科，或目标科室与当前科室相同，或数据库错误。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_show_transfer_form&appointment_id=' . $appointment_id);
        }
    } else {
        set_error_message("系统错误：转科功能不可用。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    }
    exit;
}

/**
 * 处理开具检验单的请求。
 * [已修改] 将单号生成逻辑移入循环，为每个项目生成独立单号。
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
        set_error_message("无效的预约信息，无法开具检验单。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); 
        exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id; 

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($lab_test_item_ids) || !is_array($lab_test_item_ids)) {
        set_error_message("开具检验单失败：缺少必要信息或未选择项目。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
        set_error_message("无权为该就诊开具检验单：预约不属于您当前的工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }

    $success_count = 0;
    $error_count = 0;
    $success_nos = [];

    $pdo->beginTransaction();
    try {
    foreach ($lab_test_item_ids as $item_id_str) {
        $item_id = (int)$item_id_str;
        if ($item_id <= 0) continue;

        // [修复] 单号生成逻辑移入循环内部
        $date_prefix = date('ymd');
        $type_prefix = '01'; // 01 代表检验
        $full_prefix = $date_prefix . $type_prefix;
        $new_order_no = generateDailySequentialNumber($pdo, $full_prefix);

        $item_details = null;
        if(function_exists('getLabTestItemById')) $item_details = getLabTestItemById($pdo, $item_id);
        
        if (!$item_details || !isset($item_details['price'])) {
            $error_count++; continue;
        }
        $orderData = [
            'order_no' => $new_order_no,
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id_for_redirect,
            'patient_id' => $patient_id,
            'lab_test_item_id' => $item_id,
            'price_at_order' => (float)$item_details['price'],
            'ordered_by_doctor_id' => $doctor_id,
        ];

        if (function_exists('createOrderedLabTest') && createOrderedLabTest($pdo, $orderData)) {
            $success_count++;
            $success_nos[] = $new_order_no;
        } else {
            $error_count++;
        }
    }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log("开具检验单失败 (Appointment ID: {$appointment_id_for_redirect}): " . $e->getMessage());
        $success_count = 0; $success_nos = []; $error_count = 0;
        set_error_message("开具检验单失败：" . htmlspecialchars($e->getMessage()));
    }

    if ($success_count > 0) {
        set_success_message("成功开具 " . $success_count . " 项检验。申请单号: " . implode(', ', $success_nos));
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        set_error_message(trim($existing_error . " 有 " . $error_count . " 项检验开具失败，请检查。"));
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
    exit;
}

/**
 * 处理开具检查单的请求。
 * [已修改] 将单号生成逻辑移入循环，为每个项目生成独立单号。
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
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id;

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($imaging_exam_item_ids) || !is_array($imaging_exam_item_ids)) {
        set_error_message("开具检查单失败：缺少必要信息或未选择项目。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
        set_error_message("无权为该就诊开具检查单：预约不属于您当前的工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    
    $success_count = 0;
    $error_count = 0;
    $success_nos = [];

    $pdo->beginTransaction();
    try {
    foreach ($imaging_exam_item_ids as $item_id_str) {
        $item_id = (int)$item_id_str;
        if ($item_id <= 0) continue;

        // [修复] 单号生成逻辑移入循环内部
        $date_prefix = date('ymd');
        $type_prefix = '02'; // 02 代表检查
        $full_prefix = $date_prefix . $type_prefix;
        $new_order_no = generateDailySequentialNumber($pdo, $full_prefix);

        $item_details = null;
        if(function_exists('getImagingExamItemById')) $item_details = getImagingExamItemById($pdo, $item_id);

        if (!$item_details || !isset($item_details['price'])) {
            $error_count++; continue;
        }
        $orderData = [
            'order_no' => $new_order_no,
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id_for_redirect,
            'patient_id' => $patient_id,
            'imaging_exam_item_id' => $item_id,
            'price_at_order' => (float)$item_details['price'],
            'ordered_by_doctor_id' => $doctor_id,
        ];
        if (function_exists('createOrderedImagingExam') && createOrderedImagingExam($pdo, $orderData)) {
            $success_count++;
            $success_nos[] = $new_order_no;
        } else {
            $error_count++;
        }
    }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log("开具检查单失败 (Appointment ID: {$appointment_id_for_redirect}): " . $e->getMessage());
        $success_count = 0; $success_nos = []; $error_count = 0;
        set_error_message("开具检查单失败：" . htmlspecialchars($e->getMessage()));
    }
    
    if ($success_count > 0) {
        set_success_message("成功开具 " . $success_count . " 项检查。申请单号: " . implode(', ', $success_nos));
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        set_error_message(trim($existing_error . " 有 " . $error_count . " 项检查开具失败，请检查。"));
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
    exit;
}


/**
 * 处理开具处置项目的请求。
 * [已修改] 将单号生成逻辑移入循环，为每个项目生成独立单号。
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
    $disposal_orders_data = $_POST['disposal_orders'] ?? []; 

    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id; 

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($disposal_orders_data) || !is_array($disposal_orders_data)) {
        set_error_message("开具处置项目失败：缺少必要信息或未选择项目。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
        set_error_message("无权为该就诊开具处置项目：预约不属于您当前的工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }

    $success_count = 0;
    $error_count = 0;
    $error_messages = [];
    $success_nos = [];

    $pdo->beginTransaction();
    try {
    foreach ($disposal_orders_data as $order_data) {
        $item_id = $order_data['item_id'] ?? null;
        $quantity = $order_data['quantity'] ?? 1;
        $notes = trim($order_data['notes'] ?? '');

        if (empty($item_id) || !ctype_digit((string)$item_id) || !ctype_digit((string)$quantity) || (int)$quantity <= 0) {
            $error_count++; $error_messages[] = "项目ID无效或数量不正确。"; continue;
        }
        $item_id = (int)$item_id;
        $quantity = (int)$quantity;

        // [修复] 单号生成逻辑移入循环内部
        $date_prefix = date('ymd');
        $type_prefix = '03'; // 03 代表处置
        $full_prefix = $date_prefix . $type_prefix;
        $new_order_no = generateDailySequentialNumber($pdo, $full_prefix);

        $disposal_item_details = getDisposalItemById($pdo, $item_id);
        if (!$disposal_item_details || !isset($disposal_item_details['price'])) {
            $error_count++; $error_messages[] = "无法获取处置项目详情。"; continue;
        }

        $data_to_create = [
            'order_no' => $new_order_no,
            'medical_record_id' => $medical_record_id, 'appointment_id' => $appointment_id_for_redirect,
            'patient_id' => $patient_id, 'disposal_item_id' => $item_id,
            'price_at_order' => (float)$disposal_item_details['price'], 'quantity' => $quantity,
            'notes' => $notes, 'ordered_by_doctor_id' => $doctor_id,
        ];

        if (function_exists('createOrderedDisposalItem') && createOrderedDisposalItem($pdo, $data_to_create)) {
            $success_count++;
            $success_nos[] = $new_order_no;
        } else {
            $error_count++;
            $error_messages[] = "开具处置项目 '" . htmlspecialchars($disposal_item_details['name']) . "' 失败。";
        }
    }
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log("开具处置项目失败 (Appointment ID: {$appointment_id_for_redirect}): " . $e->getMessage());
        $success_count = 0; $success_nos = []; $error_count = 0; $error_messages = [];
        set_error_message("开具处置项目失败：" . htmlspecialchars($e->getMessage()));
    }

    if ($success_count > 0) {
        set_success_message("成功开具 " . $success_count . " 项处置。申请单号: " . implode(', ', $success_nos));
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        set_error_message(trim($existing_error . " 有 " . $error_count . " 项处置开具失败：" . implode(" ", $error_messages)));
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
        set_error_message("无效的预约信息，无法开具处方。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $appointment_id_for_redirect = (int)$appointment_id;

    if (empty($patient_id) || !ctype_digit((string)$patient_id) || empty($medical_record_id) || !ctype_digit((string)$medical_record_id) || empty($prescription_items_data) || !is_array($prescription_items_data)) {
        set_error_message("开具处方失败：缺少必要信息或未选择药品。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    if (!doctor_can_access_appointment($pdo, $appointment_id_for_redirect)) {
        set_error_message("无权为该就诊开具处方：预约不属于您当前的工作科室。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }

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
        set_error_message("开具处方失败：未填写有效的药品明细。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_for_redirect);
        exit;
    }

    if (function_exists('createPrescriptionWithDetails')) {
        // [修改] createPrescriptionWithDetails现在返回一个数组
        $result = createPrescriptionWithDetails($pdo, $prescriptionData, $validDetailsData);
        
        if ($result && is_array($result) && isset($result['id']) && isset($result['no'])) {
            $prescriptionId = $result['id'];
            $prescriptionNo = $result['no'];
            
            // [修改] 使用新的处方号更新成功消息
            set_success_message("处方 (处方号: " . htmlspecialchars($prescriptionNo) . ") 开具成功！药品库存已更新。");
            
            // 用于自动打印的ID仍然是内部主键ID
            $_SESSION['auto_print_prescription_id'] = $prescriptionId; 
        } else {
            if (isset($_SESSION['prescription_error_specific'])) {
                set_error_message($_SESSION['prescription_error_specific']);
                unset($_SESSION['prescription_error_specific']);
            } else {
                set_error_message("开具处方失败，请检查药品信息或联系管理员。");
            }
        }
    } else {
        set_error_message("系统错误：处方功能不可用。");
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
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $ordered_item_id = $_POST['ordered_item_id'] ?? null;

    if (empty($ordered_item_id) || !ctype_digit((string)$ordered_item_id)) {
        set_error_message("无效的项目ID。");
    } else {
        $item_id_int = (int)$ordered_item_id;
        $display_identifier = "ID: " . htmlspecialchars($item_id_int); // 默认显示ID

        // 在删除前获取项目详情以获得 order_no
        if (function_exists('getOrderedLabTestDetailsById')) {
            $item_details = getOrderedLabTestDetailsById($pdo, $item_id_int);
            if ($item_details && !empty($item_details['order_no'])) {
                $display_identifier = "申请单号: " . htmlspecialchars($item_details['order_no']);
            }
        }

        // 归属校验：只能删除属于当前工作科室就诊的项目
        if (!empty($item_details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$item_details['appointment_id'])) {
            set_error_message("无权删除该就诊的检验项目。");
        } elseif (function_exists('deletePendingOrderedLabTest') && deletePendingOrderedLabTest($pdo, $item_id_int)) {
            set_success_message("待收费检验项目 (" . $display_identifier . ") 已成功删除。");
        } else {
            set_error_message("删除待收费检验项目 (" . $display_identifier . ") 失败。可能已被支付或不存在。");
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
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    
    $ordered_item_id = $_POST['ordered_item_id'] ?? null;

    if (empty($ordered_item_id) || !ctype_digit((string)$ordered_item_id)) {
        set_error_message("无效的项目ID。");
    } else {
        $item_id_int = (int)$ordered_item_id;
        $display_identifier = "ID: " . htmlspecialchars($item_id_int); // 默认显示ID

        // 在删除前获取项目详情以获得 order_no
        if (function_exists('getOrderedImagingExamDetailsById')) {
            $item_details = getOrderedImagingExamDetailsById($pdo, $item_id_int);
            if ($item_details && !empty($item_details['order_no'])) {
                $display_identifier = "申请单号: " . htmlspecialchars($item_details['order_no']);
            }
        }
        
        // 归属校验：只能删除属于当前工作科室就诊的项目
        if (!empty($item_details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$item_details['appointment_id'])) {
            set_error_message("无权删除该就诊的检查项目。");
        } elseif (function_exists('deletePendingOrderedImagingExam') && deletePendingOrderedImagingExam($pdo, $item_id_int)) {
            set_success_message("待收费检查项目 (" . $display_identifier . ") 已成功删除。");
        } else {
            set_error_message("删除待收费检查项目 (" . $display_identifier . ") 失败。可能已被支付或不存在。");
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
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    
    $prescription_id = $_POST['prescription_id'] ?? null;

    if (empty($prescription_id) || !ctype_digit((string)$prescription_id)) {
        set_error_message("无效的处方ID。");
    } else {
        $id_int = (int)$prescription_id;
        $display_identifier = "ID: " . htmlspecialchars($id_int);

        // 在删除前获取处方详情以获得 prescription_no
        if (function_exists('getPrescriptionByIdWithDetailsAndPatient')) {
            $details = getPrescriptionByIdWithDetailsAndPatient($pdo, $id_int);
            if ($details && !empty($details['prescription_no'])) {
                $display_identifier = "处方号: " . htmlspecialchars($details['prescription_no']);
            }
        }

        // 归属校验：只能删除属于当前工作科室就诊的处方
        if (!empty($details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$details['appointment_id'])) {
            set_error_message("无权删除该就诊的处方。");
        } elseif (function_exists('deletePendingPrescription') && deletePendingPrescription($pdo, $id_int)) {
            set_success_message("待支付处方 (" . $display_identifier . ") 已成功删除，药品库存已恢复。");
        } else {
            set_error_message("删除待支付处方 (" . $display_identifier . ") 失败。可能已被支付或不存在。");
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
 * 处理删除医生开具的待收费处置项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function doctor_delete_ordered_disposal_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    // 从 GET 获取 appointment_id 用于重定向，因为删除通常是通过链接或GET参数触发ID，但实际删除通过POST保护
    $appointment_id_redirect = $_GET['appointment_id'] ?? null; 

    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        set_error_message("非法操作或权限不足。");
        // 如果 appointment_id_redirect 有效，尝试重定向回就诊页，否则到医生仪表盘
        $fallback_redirect = $appointment_id_redirect && ctype_digit((string)$appointment_id_redirect) ? 
                             'index.php?page=doctor_consultation&appointment_id=' . $appointment_id_redirect : 
                             'index.php?page=doctor_dashboard';
        header('Location: ' . APP_BASE_URL . $fallback_redirect);
        exit;
    }
    
    $ordered_disposal_item_id = $_POST['ordered_item_id'] ?? null;

    if (empty($ordered_disposal_item_id) || !ctype_digit((string)$ordered_disposal_item_id)) {
        set_error_message("无效的处置项目ID。");
    } else {
        $item_id_int = (int)$ordered_disposal_item_id;
        $display_identifier = "ID: " . htmlspecialchars($item_id_int);

        // 在删除前获取项目详情以获得 order_no
        if (function_exists('getOrderedDisposalItemDetailsById')) {
            $item_details = getOrderedDisposalItemDetailsById($pdo, $item_id_int);
            if ($item_details && !empty($item_details['order_no'])) {
                $display_identifier = "申请单号: " . htmlspecialchars($item_details['order_no']);
            }
        }
        
        // 归属校验：只能删除属于当前工作科室就诊的项目
        if (!empty($item_details['appointment_id']) && !doctor_can_access_appointment($pdo, (int)$item_details['appointment_id'])) {
            set_error_message("无权删除该就诊的处置项目。");
        } elseif (function_exists('deletePendingOrderedDisposalItem')) {
            if (deletePendingOrderedDisposalItem($pdo, $item_id_int)) {
                set_success_message("待收费处置项目 (" . $display_identifier . ") 已成功删除。");
            } else {
                set_error_message("删除待收费处置项目 (" . $display_identifier . ") 失败。可能已被支付、不存在或数据库错误。");
            }
        } else {
            set_error_message("系统错误：删除处置项目功能不可用。");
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

// ===============================================================
// [重大修改] API函数更新为使用新字段名 diagnosis_code 和 diagnosis_name
// ===============================================================
/**
 * 根据关键词搜索ICD-10编码并返回JSON结果。
 */
function search_icd_codes_action(): void {
    // 权限检查
    $doctor_id = get_current_user_id();
    if (!$doctor_id || !in_array(get_current_user_role(), ['doctor', 'admin'])) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['error' => '权限不足']);
        exit;
    }

    // 获取独立的ICD数据库连接
    $icd_pdo = get_icd_db_connection();
    if (!$icd_pdo) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['error' => 'ICD数据库服务暂时不可用']);
        exit;
    }

    $searchTerm = $_GET['term'] ?? '';
    
    if (mb_strlen($searchTerm, 'UTF-8') < 1) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([]);
        exit;
    }

    $results = [];
    try {
        // [修改] SQL查询使用新的字段名
        $sql = "SELECT `diagnosis_code`, `diagnosis_name` FROM `icd10` 
                WHERE `diagnosis_code` LIKE :term OR `diagnosis_name` LIKE :term OR `search_tags` LIKE :term
                ORDER BY 
                    CASE 
                        WHEN `diagnosis_code` = :exact_term THEN 1
                        WHEN `diagnosis_name` LIKE :prefix_term THEN 2
                        WHEN `diagnosis_code` LIKE :prefix_term THEN 3
                        ELSE 4
                    END,
                    LENGTH(diagnosis_name),
                    `diagnosis_name`
                LIMIT 20";
                
        $stmt = $icd_pdo->prepare($sql);
        
        $likeTerm = '%' . $searchTerm . '%';
        $prefixTerm = $searchTerm . '%';
        
        $stmt->bindValue(':term', $likeTerm);
        $stmt->bindValue(':exact_term', $searchTerm);
        $stmt->bindValue(':prefix_term', $prefixTerm);
        
        $stmt->execute();
        
        // [修改] PDO::FETCH_ASSOC 将自动使用新的字段名作为key
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log("ICD Code Search Error: " . $e->getMessage());
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['error' => '数据库查询失败']);
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($results);
    exit;
}

?>