<?php
// 文件路径: app/controllers/NurseController.php
// 描述: 护士站模块的控制器 (版本8 - 修正门诊号搜索时患者信息的键名映射)

require_once __DIR__ . '/../models/Patient.php';
require_once __DIR__ . '/../models/Appointment.php'; 
require_once __DIR__ . '/../models/VitalSign.php';   
require_once __DIR__ . '/../models/Prescription.php'; 
require_once __DIR__ . '/../models/Department.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示护士工作台 - 患者查询页面或待执行处置列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function nurse_dashboard(PDO $pdo): void {
    if (!user_has_role('nurse')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "护士工作台";
    $search_term = trim($_GET['search_term'] ?? '');
    $search_type = $_GET['search_type'] ?? 'outpatient_id'; 
    $patients_found = []; 
    $awaiting_execution_disposals = []; 

    if (!empty($search_term)) {
        $page_title .= " - 患者查询结果";

        if ($search_type === 'outpatient_id') {
            $appointment_details = null;
            if (function_exists('getAppointmentByOutpatientId')) { 
                $appointment_details = getAppointmentByOutpatientId($pdo, $search_term);
            }
            if ($appointment_details) {
                // 从 $appointment_details 提取并映射到 $patients_found 期望的结构
                $patients_found[] = [
                    'id' => $appointment_details['patient_id'], // 患者表主键
                    'patient_uid' => $appointment_details['patient_uid'] ?? 'N/A',
                    'name' => $appointment_details['patient_name'] ?? 'N/A', // 映射
                    'gender' => $appointment_details['patient_gender'] ?? 'N/A', // 映射
                    'age' => $appointment_details['patient_age'] ?? 'N/A',    // 映射
                    'id_card_number' => $appointment_details['id_card_number'] ?? 'N/A', 
                    'full_outpatient_id' => $appointment_details['full_outpatient_id'], 
                    'appointment_id' => $appointment_details['id'], // 这是 appointments.id
                    'appointment_date' => $appointment_details['appointment_date'],
                    'department_name' => $appointment_details['department_name'] ?? '未知科室'
                ];
            }
        } elseif ($search_type === 'id_card') {
            $patient = null;
            if (function_exists('getPatientByIdCard')) {
                $patient = getPatientByIdCard($pdo, $search_term);
            }
            if ($patient) {
                $stmt_last_appt = $pdo->prepare("SELECT id as appointment_id, full_outpatient_id, appointment_date, department_id FROM appointments WHERE patient_id = ? ORDER BY created_at DESC LIMIT 1");
                $stmt_last_appt->execute([$patient['id']]);
                $last_appt_info = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
                if ($last_appt_info) {
                    if (isset($last_appt_info['department_id']) && function_exists('getDepartmentById')) {
                        $dept = getDepartmentById($pdo, $last_appt_info['department_id']);
                        $last_appt_info['department_name'] = $dept['name'] ?? '未知科室';
                    }
                    $patient = array_merge($patient, $last_appt_info);
                }
                $patients_found[] = $patient; 
            }
        } elseif ($search_type === 'patient_uid') { 
            $patient = null;
            if (function_exists('getPatientByPatientUid')) { 
                $patient = getPatientByPatientUid($pdo, $search_term);
            }
            if ($patient) {
                $stmt_last_appt = $pdo->prepare("SELECT id as appointment_id, full_outpatient_id, appointment_date, department_id FROM appointments WHERE patient_id = ? ORDER BY created_at DESC LIMIT 1");
                $stmt_last_appt->execute([$patient['id']]);
                $last_appt_info = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
                if ($last_appt_info) {
                     if (isset($last_appt_info['department_id']) && function_exists('getDepartmentById')) {
                        $dept = getDepartmentById($pdo, $last_appt_info['department_id']);
                        $last_appt_info['department_name'] = $dept['name'] ?? '未知科室';
                    }
                    $patient = array_merge($patient, $last_appt_info);
                }
                $patients_found[] = $patient;
            }
        } 
        elseif ($search_type === 'name') {
            if (function_exists('searchPatientsByName')) { 
                 $patients_from_db = searchPatientsByName($pdo, $search_term); 
                 foreach ($patients_from_db as $p_data) {
                    $stmt_last_appt = $pdo->prepare("SELECT id as appointment_id, full_outpatient_id, appointment_date, department_id FROM appointments WHERE patient_id = ? ORDER BY created_at DESC LIMIT 1");
                    $stmt_last_appt->execute([$p_data['id']]);
                    $last_appt_info = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
                    if ($last_appt_info) {
                         if (isset($last_appt_info['department_id']) && function_exists('getDepartmentById')) {
                            $dept = getDepartmentById($pdo, $last_appt_info['department_id']);
                            $last_appt_info['department_name'] = $dept['name'] ?? '未知科室';
                        }
                        $p_data = array_merge($p_data, $last_appt_info);
                    }
                    $patients_found[] = $p_data;
                 }
            } else {
                $_SESSION['error_message'] = "按姓名查询功能暂不可用。";
            }
        }
        
        if (empty($patients_found) && !isset($_SESSION['error_message']) && !isset($_SESSION['info_message'])) {
            $_SESSION['info_message'] = "未找到与 “" . htmlspecialchars($search_term) . "” 相关的患者信息。";
        }
    } else { 
        $page_title .= " - 待执行处置";
        if (function_exists('getDisposalOrdersByStatus')) {
            $awaiting_execution_disposals = getDisposalOrdersByStatus($pdo, ['awaiting_execution']);
        } else {
            error_log("NurseController: CRITICAL - getDisposalOrdersByStatus 函数未找到。");
            $_SESSION['error_message'] = "系统错误：无法加载待执行处置列表。";
        }
    }

    require_once __DIR__ . '/../views/nurse/dashboard_view.php'; 
}

/**
 * 显示患者的护理记录页面 (包括生命体征历史和录入表单)。
 * @param PDO $pdo PDO数据库连接对象
 */
function nurse_patient_record_page(PDO $pdo): void {
    if (!user_has_role('nurse')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $patient_id = $_GET['patient_id'] ?? null;
    $appointment_id_from_url = $_GET['appointment_id'] ?? null; 

    if (empty($patient_id) || !ctype_digit((string)$patient_id)) {
        $_SESSION['error_message'] = "无效的患者ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard');
        exit;
    }
    $patient_id = (int)$patient_id;

    $patient = null;
    if (function_exists('getPatientById')) { // Patient.php (v9) 包含 patient_uid
        $patient = getPatientById($pdo, $patient_id);
    }
    if (!$patient) {
        $_SESSION['error_message'] = "找不到患者信息 (ID: {$patient_id})。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard');
        exit;
    }
    
    $current_appointment_details = null;
    $appointment_id_for_context = null; 

    if (!empty($appointment_id_from_url) && ctype_digit((string)$appointment_id_from_url)) {
        $appointment_id_for_context = (int)$appointment_id_from_url;
        if (function_exists('getAppointmentDetailsByIdWithPatient')) { // Appointment.php (v25) 包含 patient_uid
            $current_appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id_for_context);
        }
        if (!$current_appointment_details || $current_appointment_details['patient_id'] != $patient_id) {
            $current_appointment_details = null; 
            $appointment_id_for_context = null; 
        }
    } else { 
        $appointment_id_for_context = null; 
        $stmt_last_appt = $pdo->prepare("SELECT id FROM appointments WHERE patient_id = ? AND status NOT IN ('consultation_completed', 'cancelled', 'refunded') ORDER BY created_at DESC LIMIT 1");
        $stmt_last_appt->execute([$patient_id]);
        $last_appt_data = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
        if ($last_appt_data && function_exists('getAppointmentDetailsByIdWithPatient')) {
            $appointment_id_for_context = (int)$last_appt_data['id'];
            $current_appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id_for_context);
        }
    }
    // 确保 $current_appointment_details 也包含患者的 patient_uid (如果它覆盖了 $patient 数组)
    // 通常 getAppointmentDetailsByIdWithPatient 返回的数据会包含 p.patient_uid
    if ($current_appointment_details && !isset($current_appointment_details['patient_uid']) && isset($patient['patient_uid'])) {
        $current_appointment_details['patient_uid'] = $patient['patient_uid'];
    }


    $vital_signs_history = [];
    $ordered_lab_tests = [];
    $ordered_imaging_exams = [];
    $ordered_prescriptions = [];
    $ordered_disposal_items_for_view = []; 
    $medical_record_for_display = null; 

    if ($appointment_id_for_context) { 
        if (function_exists('getVitalSignsForAppointment')) {
            $vital_signs_history = getVitalSignsForAppointment($pdo, $appointment_id_for_context);
        }
        if (function_exists('getOrderedLabTestsForAppointment')) {
            $ordered_lab_tests = getOrderedLabTestsForAppointment($pdo, $appointment_id_for_context);
        }
        if (function_exists('getOrderedImagingExamsForAppointment')) {
            $ordered_imaging_exams = getOrderedImagingExamsForAppointment($pdo, $appointment_id_for_context);
        }
        if (function_exists('getPrescriptionsForAppointment')) {
            $ordered_prescriptions = getPrescriptionsForAppointment($pdo, $appointment_id_for_context);
        }
        if (function_exists('getOrderedDisposalItemsForAppointment')) { // 获取本次就诊的处置
            $ordered_disposal_items_for_view = getOrderedDisposalItemsForAppointment($pdo, $appointment_id_for_context);
        }
        if (function_exists('getMedicalRecordByAppointmentId')) {
            $medical_record_for_display = getMedicalRecordByAppointmentId($pdo, $appointment_id_for_context);
        }
    }
    // 如果没有 $appointment_id_for_context，则这些列表将为空，视图应能处理

    $page_title = "患者护理记录 - " . htmlspecialchars($patient['name']);
    require_once __DIR__ . '/../views/nurse/patient_nursing_record_view.php'; 
}

/**
 * 处理保存新的生命体征记录的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function nurse_save_vital_signs_action(PDO $pdo): void {
    if (!user_has_role('nurse') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard');
        exit;
    }

    $nurse_id = get_current_user_id();
    $appointment_id = $_POST['appointment_id'] ?? null;
    $patient_id = $_POST['patient_id'] ?? null;

    // 构建重定向URL，优先使用POST中的appointment_id和patient_id
    $redirect_patient_id = !empty($patient_id) && ctype_digit((string)$patient_id) ? (int)$patient_id : null;
    $redirect_appointment_id = !empty($appointment_id) && ctype_digit((string)$appointment_id) ? (int)$appointment_id : null;
    
    $redirect_url = APP_BASE_URL . 'index.php?page=nurse_dashboard'; // 默认回工作台
    if($redirect_patient_id) {
        $redirect_url = APP_BASE_URL . 'index.php?page=nurse_patient_record&patient_id=' . $redirect_patient_id;
        if($redirect_appointment_id) {
             $redirect_url .= '&appointment_id=' . $redirect_appointment_id;
        }
    }


    if (empty($appointment_id) || !ctype_digit((string)$appointment_id) || 
        empty($patient_id) || !ctype_digit((string)$patient_id) || $nurse_id === null) {
        $_SESSION['error_message'] = "保存生命体征失败：缺少必要的关联信息（预约ID、患者ID或护士ID）。";
        header('Location: ' . $redirect_url);
        exit;
    }

    $vitalData = [
        'appointment_id' => (int)$appointment_id,
        'patient_id' => (int)$patient_id,
        'recorded_by_nurse_id' => $nurse_id,
        'recorded_at' => $_POST['recorded_at'] ?? date('Y-m-d H:i:s'), 
        'temperature' => $_POST['temperature'] ?? null,
        'bp_systolic' => $_POST['bp_systolic'] ?? null,
        'bp_diastolic' => $_POST['bp_diastolic'] ?? null,
        'heart_rate' => $_POST['heart_rate'] ?? null,
        'respiratory_rate' => $_POST['respiratory_rate'] ?? null,
        'height' => $_POST['height'] ?? null,
        'weight' => $_POST['weight'] ?? null,
        'oxygen_saturation' => $_POST['oxygen_saturation'] ?? null,
        'notes' => trim($_POST['notes'] ?? ''),
    ];

    foreach (['temperature', 'bp_systolic', 'bp_diastolic', 'heart_rate', 'respiratory_rate', 'height', 'weight', 'oxygen_saturation'] as $key) {
        if (isset($vitalData[$key]) && $vitalData[$key] === '') {
            $vitalData[$key] = null;
        }
    }
    
    if (function_exists('createVitalSign')) {
        if (createVitalSign($pdo, $vitalData)) {
            $_SESSION['success_message'] = "生命体征记录已成功保存。";
        } else {
            $_SESSION['error_message'] = "保存生命体征记录失败。";
        }
    } else {
        $_SESSION['error_message'] = "系统错误：无法保存生命体征。";
        error_log("NurseController: CRITICAL - createVitalSign 函数未找到。");
    }

    header('Location: ' . $redirect_url); // 使用之前构建好的重定向URL
    exit;
}

/**
 * 处理护士执行处置项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function nurse_execute_disposal_action(PDO $pdo): void {
    if (!user_has_role('nurse') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard');
        exit;
    }

    $ordered_disposal_item_id = $_POST['ordered_disposal_item_id'] ?? null;
    $nurse_id = get_current_user_id();

    if (empty($ordered_disposal_item_id) || !ctype_digit((string)$ordered_disposal_item_id) || $nurse_id === null) {
        $_SESSION['error_message'] = "无效的处置项目ID或无法确定护士身份。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard');
        exit;
    }
    $ordered_disposal_item_id = (int)$ordered_disposal_item_id;

    // 调用模型函数更新处置项目状态为 'completed'
    if (function_exists('updateOrderedDisposalItemStatus')) {
        // 检查当前状态是否为 'awaiting_execution'
        $item_details = null;
        if(function_exists('getOrderedDisposalItemDetailsById')){ // 假设有此函数获取单个处置详情
            $item_details = getOrderedDisposalItemDetailsById($pdo, $ordered_disposal_item_id);
        }
        // [新增] 创建一个用于显示的标识符，优先使用 order_no
        $display_identifier = "ID: " . htmlspecialchars($ordered_disposal_item_id);
        if ($item_details && !empty($item_details['order_no'])) {
            $display_identifier = "处置单号: " . htmlspecialchars($item_details['order_no']);
        }

        if ($item_details && $item_details['status'] === 'awaiting_execution') {
            if (updateOrderedDisposalItemStatus($pdo, $ordered_disposal_item_id, 'completed', $nurse_id)) {
                // [修改] 使用新的标识符显示成功消息
                $_SESSION['success_message'] = "处置项目 (" . $display_identifier . ") 已成功标记为已执行。";
            } else {
                // [修改] 使用新的标识符显示失败消息
                $_SESSION['error_message'] = "执行处置项目 (" . $display_identifier . ") 操作失败。";
            }
        } else {
            // [修改] 使用新的标识符显示状态错误消息
            $_SESSION['error_message'] = "处置项目 (" . $display_identifier . ") 状态不正确，无法执行。";
        }
    } else {
        $_SESSION['error_message'] = "系统错误：无法执行处置操作。";
        error_log("NurseController: CRITICAL - updateOrderedDisposalItemStatus 函数未找到。");
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard'); // 或重定向回患者护理记录页
    exit;
}

?>
