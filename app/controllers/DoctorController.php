<?php
// 文件路径: app/controllers/DoctorController.php
// 描述: 医生工作站模块的控制器 (版本9 - 实现开具检验/检查单逻辑)

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Appointment.php';
require_once __DIR__ . '/../models/MedicalRecord.php';
require_once __DIR__ . '/../models/LabTestItem.php'; 
require_once __DIR__ . '/../models/ImagingExamItem.php';
require_once __DIR__ . '/../models/Department.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';

// --- 医生仪表盘、科室选择、切换科室、患者列表函数 (保持不变) ---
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
        error_log("DoctorController: getDoctorActiveDepartments 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载医生科室信息。";
    }
    if (count($active_departments) === 1) {
        $selected_department = array_shift($active_departments);
        $_SESSION['current_doctor_department_id'] = $selected_department['department_id'];
        $_SESSION['current_doctor_department_name'] = $selected_department['department_name'];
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
}
function doctor_set_working_department(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $selected_dept_id = $_POST['selected_department_id'] ?? null;
    if (empty($selected_dept_id)) {
        $_SESSION['error_message'] = "请选择一个科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $is_valid_selection = false;
    $selected_department_name = '';
    if (function_exists('getDoctorActiveDepartments')) {
        $active_departments = getDoctorActiveDepartments($pdo, $doctor_id);
        foreach ($active_departments as $dept) {
            if ($dept['department_id'] == $selected_dept_id) {
                $is_valid_selection = true;
                $selected_department_name = $dept['department_name'];
                break;
            }
        }
    }
    if ($is_valid_selection) {
        $_SESSION['current_doctor_department_id'] = (int)$selected_dept_id;
        $_SESSION['current_doctor_department_name'] = $selected_department_name;
        $doctor_user_info = getUserById($pdo, $doctor_id);
        $_SESSION['full_name'] = $doctor_user_info['full_name'] ?? $_SESSION['username'];
        $_SESSION['title'] = $doctor_user_info['title'] ?? '';
        $_SESSION['success_message'] = "已选择工作科室：" . htmlspecialchars($selected_department_name);
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
    } else {
        $_SESSION['error_message'] = "无效的科室选择或您无权访问该科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
    }
    exit;
}
function doctor_switch_department(PDO $pdo): void {
    unset($_SESSION['current_doctor_department_id']);
    unset($_SESSION['current_doctor_department_name']);
    $_SESSION['info_message'] = "请重新选择您的工作科室。";
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
    exit;
}
function doctor_patient_list(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    $current_department_id = $_SESSION['current_doctor_department_id'] ?? null;
    $current_department_name = $_SESSION['current_doctor_department_name'] ?? '未指定';
    if (!$doctor_id || get_current_user_role() !== 'doctor' || !$current_department_id) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }
    $page_title = "患者列表 (" . htmlspecialchars($current_department_name) . ")";
    $patients_awaiting = [];
    $status_filter_param = $_GET['status_filter'] ?? 'pending';
    $statuses_to_fetch = [];
    switch ($status_filter_param) {
        case 'in_consultation': $statuses_to_fetch = ['in_consultation']; break;
        case 'completed_today': $statuses_to_fetch = ['consultation_completed']; break;
        case 'pending': default: $statuses_to_fetch = ['awaiting_consultation']; break;
    }
    if (function_exists('getTodaysPatientsByDeptAndStatus')) {
        $patients_awaiting = getTodaysPatientsByDeptAndStatus($pdo, $current_department_id, $statuses_to_fetch);
    } else { $_SESSION['error_message'] = "系统错误：无法加载患者列表。"; }
    require_once __DIR__ . '/../views/doctor/patient_list_view.php';
}

/**
 * 显示医生就诊页面 (病历书写、开单等)。
 * @param PDO $pdo
 */
function doctor_consultation_page(PDO $pdo): void {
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

    $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
    if (!$appointment_details) { $_SESSION['error_message'] = "无法找到指定的就诊记录 (ID: {$appointment_id})。"; header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; }
    if (!isset($appointment_details['patient_id']) || !isset($appointment_details['patient_name'])) { $_SESSION['error_message'] = "无法获取完整的患者信息 (预约ID: {$appointment_id})。"; header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list'); exit; }
    if ($appointment_details['department_id'] != $current_working_department_id) {
        $_SESSION['error_message'] = "该预约不属于您当前选择的工作科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    if ($appointment_details['appointment_status'] === 'awaiting_consultation') { 
        updateAppointmentStatus($pdo, $appointment_id, 'in_consultation'); 
        $appointment_details['appointment_status'] = 'in_consultation'; 
    }
    $patient_id = (int)$appointment_details['patient_id'];
    $doctor_info = getUserById($pdo, $doctor_id);
    $_SESSION['full_name'] = $doctor_info['full_name'] ?? ($_SESSION['full_name'] ?? $_SESSION['username']);
    $_SESSION['title'] = $doctor_info['title'] ?? ($_SESSION['title'] ?? '');
    $medical_record = getOrCreateMedicalRecordByAppointmentId($pdo, $appointment_id, $patient_id, $doctor_id);
    if (!$medical_record) { $_SESSION['error_message'] = "无法加载或创建病历记录，请重试。"; }
    
    // 获取可用的检验和检查项目列表
    $lab_test_items_options = getAllLabTestItems($pdo, true); // true for active only
    $imaging_exam_items_options = getAllImagingExamItems($pdo, true); // true for active only

    // 获取已开具的检验和检查单
    $ordered_lab_tests = getOrderedLabTestsForAppointment($pdo, $appointment_id);
    $ordered_imaging_exams = getOrderedImagingExamsForAppointment($pdo, $appointment_id);

    $allowed_transfer_statuses = ['awaiting_consultation', 'in_consultation'];
    $can_transfer_department = in_array(($appointment_details['appointment_status'] ?? ''), $allowed_transfer_statuses);

    $page_title = "患者就诊 - " . htmlspecialchars($appointment_details['patient_name']);
    require_once __DIR__ . '/../views/doctor/consultation_view.php';
}

/**
 * 处理保存病历和诊毕操作。
 * @param PDO $pdo
 */
function doctor_save_medical_record_action(PDO $pdo): void {
    // ... (保持不变) ...
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard'); exit; }
    $appointment_id = $_POST['appointment_id'] ?? null;
    $medical_record_id = $_POST['medical_record_id'] ?? null; 
    $patient_id_from_form = $_POST['patient_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id) || empty($patient_id_from_form) || !ctype_digit((string)$patient_id_from_form) ) {
        $_SESSION['error_message'] = "无效的预约或患者信息，无法保存病历。";
        $redirect_url = !empty($appointment_id) ? APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id : APP_BASE_URL . 'index.php?page=doctor_patient_list';
        header('Location: ' . $redirect_url); exit;
    }
    $appointment_id = (int)$appointment_id; $patient_id = (int)$patient_id_from_form;
    $current_medical_record = null;
    if (!empty($medical_record_id)) { $current_medical_record = getMedicalRecordByAppointmentId($pdo, $appointment_id); }
    elseif (empty($medical_record_id)) {
        $current_medical_record = getOrCreateMedicalRecordByAppointmentId($pdo, $appointment_id, $patient_id, $doctor_id);
        if ($current_medical_record && isset($current_medical_record['id'])) { $medical_record_id = $current_medical_record['id']; } 
        else { $_SESSION['error_message'] = "无法创建或关联病历记录。"; header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); exit;}
    }
    $medical_record_id = (int)$medical_record_id;
    $is_finishing_consultation = isset($_POST['finish_consultation']);
    if ($current_medical_record && $current_medical_record['status'] === 'finalized' && !$is_finishing_consultation) {
        $_SESSION['error_message'] = "病历已定稿，不能再通过普通保存进行修改。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); exit;
    }
    $doctor_full_name_for_signature = $_SESSION['full_name'] ?? $_SESSION['username']; 
    $recordData = [ /* ...病历数据... */ 
        'chief_complaint' => trim($_POST['chief_complaint'] ?? ''), 'history_present_illness' => trim($_POST['history_present_illness'] ?? ''),
        'past_medical_history' => trim($_POST['past_medical_history'] ?? ''), 'physical_examination' => trim($_POST['physical_examination'] ?? ''),
        'preliminary_diagnosis_text' => trim($_POST['preliminary_diagnosis_text'] ?? ''), 'doctor_signature' => $doctor_full_name_for_signature, 
    ];
    if (empty($recordData['chief_complaint']) || empty($recordData['history_present_illness']) || empty($recordData['preliminary_diagnosis_text'])) {
        $_SESSION['error_message'] = "主诉、现病史和初步诊断为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id); exit;
    }
    $pdo->beginTransaction();
    try {
        if ($is_finishing_consultation) {
            $recordData['status'] = 'finalized'; 
            updateAppointmentStatus($pdo, $appointment_id, 'consultation_completed'); 
            $_SESSION['success_message'] = "患者就诊已完成，病历已最终确定。";
        } else {
            if ($current_medical_record && $current_medical_record['status'] !== 'finalized') { $recordData['status'] = 'draft'; }
             $_SESSION['success_message'] = "病历已保存。";
        }
        if (!updateMedicalRecord($pdo, $medical_record_id, $recordData)) { throw new Exception("保存病历内容时发生未知错误。");}
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("保存病历或诊毕操作失败 (Appointment ID: {$appointment_id}): " . $e->getMessage());
        $_SESSION['error_message'] = "操作失败：" . $e->getMessage();
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    exit;
}

// --- 转科函数 (保持不变) ---
function doctor_show_transfer_department_form(PDO $pdo): void { /* ... */ }
function doctor_process_transfer_department_action(PDO $pdo): void { /* ... */ }


// --- 新增：开具检验/检查单的动作函数 ---

/**
 * 处理开具检验单的请求。
 * @param PDO $pdo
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
    $lab_test_item_ids = $_POST['lab_test_item_ids'] ?? []; // 期望是一个ID数组

    if (empty($appointment_id) || empty($patient_id) || empty($medical_record_id) || empty($lab_test_item_ids) || !is_array($lab_test_item_ids)) {
        $_SESSION['error_message'] = "开具检验单失败：缺少必要信息或未选择项目。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
        exit;
    }
    $appointment_id = (int)$appointment_id;
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;

    $success_count = 0;
    $error_count = 0;

    foreach ($lab_test_item_ids as $item_id) {
        $item_id = (int)$item_id;
        if ($item_id <= 0) continue;

        // 获取检验项目的当前价格
        $item_details = getLabTestItemById($pdo, $item_id); // 从 LabTestItem 模型获取
        if (!$item_details || !isset($item_details['price'])) {
            error_log("开具检验单错误：无法获取项目ID {$item_id} 的价格信息。");
            $error_count++;
            continue;
        }

        $orderData = [
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id,
            'patient_id' => $patient_id,
            'lab_test_item_id' => $item_id,
            'price_at_order' => (float)$item_details['price'],
            'ordered_by_doctor_id' => $doctor_id,
        ];

        if (createOrderedLabTest($pdo, $orderData)) { // 使用 Appointment.php 中的模型函数
            $success_count++;
        } else {
            $error_count++;
            error_log("开具检验项目ID {$item_id} 失败 (Appt ID: {$appointment_id})。");
        }
    }

    if ($success_count > 0) {
        $_SESSION['success_message'] = "成功开具 " . $success_count . " 项检验。";
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        $_SESSION['error_message'] = trim($existing_error . " 有 " . $error_count . " 项检验开具失败，请检查。");
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    exit;
}


/**
 * 处理开具检查单的请求。
 * @param PDO $pdo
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

    if (empty($appointment_id) || empty($patient_id) || empty($medical_record_id) || empty($imaging_exam_item_ids) || !is_array($imaging_exam_item_ids)) {
        $_SESSION['error_message'] = "开具检查单失败：缺少必要信息或未选择项目。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
        exit;
    }
    $appointment_id = (int)$appointment_id;
    $patient_id = (int)$patient_id;
    $medical_record_id = (int)$medical_record_id;
    
    $success_count = 0;
    $error_count = 0;

    foreach ($imaging_exam_item_ids as $item_id) {
        $item_id = (int)$item_id;
        if ($item_id <= 0) continue;

        $item_details = getImagingExamItemById($pdo, $item_id); // 从 ImagingExamItem 模型获取
        if (!$item_details || !isset($item_details['price'])) {
            error_log("开具检查单错误：无法获取项目ID {$item_id} 的价格信息。");
            $error_count++;
            continue;
        }

        $orderData = [
            'medical_record_id' => $medical_record_id,
            'appointment_id' => $appointment_id,
            'patient_id' => $patient_id,
            'imaging_exam_item_id' => $item_id,
            'price_at_order' => (float)$item_details['price'],
            'ordered_by_doctor_id' => $doctor_id,
        ];

        if (createOrderedImagingExam($pdo, $orderData)) { // 使用 Appointment.php 中的模型函数
            $success_count++;
        } else {
            $error_count++;
            error_log("开具检查项目ID {$item_id} 失败 (Appt ID: {$appointment_id})。");
        }
    }
    
    if ($success_count > 0) {
        $_SESSION['success_message'] = "成功开具 " . $success_count . " 项检查。";
    }
    if ($error_count > 0) {
        $existing_error = $_SESSION['error_message'] ?? '';
        $_SESSION['error_message'] = trim($existing_error . " 有 " . $error_count . " 项检查开具失败，请检查。");
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    exit;
}

?>
