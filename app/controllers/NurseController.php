<?php
// 文件路径: app/controllers/NurseController.php
// 描述: 护士站模块的控制器 (完整且经过验证)

require_once __DIR__ . '/../models/Patient.php';
require_once __DIR__ . '/../models/Appointment.php'; 
require_once __DIR__ . '/../models/VitalSign.php';   
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示护士工作台 - 患者查询页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function nurse_dashboard(PDO $pdo): void {
    if (!user_has_role('nurse')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "护士工作台 - 患者查询";
    $search_term = trim($_GET['search_term'] ?? '');
    $search_type = $_GET['search_type'] ?? 'outpatient_id'; 
    $patients_found = [];
    // $appointment_context = null; // 这个变量在当前版本的视图中没有直接使用，可以暂时移除或按需保留

    if (!empty($search_term)) {
        if ($search_type === 'outpatient_id') {
            $appointment = null;
            if (function_exists('getAppointmentByOutpatientId')) {
                $appointment = getAppointmentByOutpatientId($pdo, $search_term);
            }
            if ($appointment) {
                $patient = null;
                if (function_exists('getPatientById')) {
                    $patient = getPatientById($pdo, $appointment['patient_id']);
                }
                if ($patient) {
                    $patients_found[] = array_merge($patient, [
                        'full_outpatient_id' => $appointment['full_outpatient_id'],
                        'appointment_id' => $appointment['id'], 
                        'appointment_date' => $appointment['appointment_date'],
                        'department_name' => $appointment['department_name'] ?? '未知科室' // 确保department_name存在
                    ]);
                }
            }
        } elseif ($search_type === 'id_card') {
            $patient = null;
            if (function_exists('getPatientByIdCard')) {
                $patient = getPatientByIdCard($pdo, $search_term);
            }
            if ($patient) {
                // 如果通过身份证找到患者，也尝试获取其最近的有效预约信息以显示门诊号
                $stmt_last_appt = $pdo->prepare("SELECT id as appointment_id, full_outpatient_id, appointment_date FROM appointments WHERE patient_id = ? AND status NOT IN ('cancelled', 'refunded') ORDER BY created_at DESC LIMIT 1");
                $stmt_last_appt->execute([$patient['id']]);
                $last_appt_info = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
                if ($last_appt_info) {
                    $patient = array_merge($patient, $last_appt_info);
                }
                $patients_found[] = $patient; 
            }
        } elseif ($search_type === 'name') {
            if (function_exists('searchPatientsByName')) { // 假设 Patient.php 中有此函数
                 $patients_found = searchPatientsByName($pdo, $search_term);
                 // searchPatientsByName 返回的可能也需要补充最近的预约信息
                 foreach ($patients_found as $key => $p_found) {
                    $stmt_last_appt = $pdo->prepare("SELECT id as appointment_id, full_outpatient_id, appointment_date FROM appointments WHERE patient_id = ? AND status NOT IN ('cancelled', 'refunded') ORDER BY created_at DESC LIMIT 1");
                    $stmt_last_appt->execute([$p_found['id']]);
                    $last_appt_info = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
                    if ($last_appt_info) {
                        $patients_found[$key] = array_merge($p_found, $last_appt_info);
                    }
                 }
            } else {
                $_SESSION['error_message'] = "按姓名查询功能暂不可用。";
                 error_log("NurseController: searchPatientsByName 函数未在 Patient.php 中定义。");
            }
        }
        if (empty($patients_found) && !isset($_SESSION['error_message']) && !isset($_SESSION['info_message'])) {
            $_SESSION['info_message'] = "未找到与 “" . htmlspecialchars($search_term) . "” 相关的患者信息。";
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
    $appointment_id = $_GET['appointment_id'] ?? null; 

    if (empty($patient_id) || !ctype_digit((string)$patient_id)) {
        $_SESSION['error_message'] = "无效的患者ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard');
        exit;
    }
    $patient_id = (int)$patient_id;

    $patient = null;
    if (function_exists('getPatientById')) {
        $patient = getPatientById($pdo, $patient_id);
    }
    if (!$patient) {
        $_SESSION['error_message'] = "找不到患者信息 (ID: {$patient_id})。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=nurse_dashboard');
        exit;
    }
    
    $current_appointment_details = null;
    if (!empty($appointment_id) && ctype_digit((string)$appointment_id)) {
        $appointment_id = (int)$appointment_id;
        if (function_exists('getAppointmentDetailsByIdWithPatient')) {
            $current_appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
        }
        if (!$current_appointment_details || $current_appointment_details['patient_id'] != $patient_id) {
            $current_appointment_details = null;
            $appointment_id = null; 
            // 不要在这里设置 warning_message，让视图根据 $appointment_id 是否有效来决定如何显示
        }
    } else { // 如果没有从GET获取到有效的appointment_id
        $appointment_id = null; // 确保 $appointment_id 是 null
        // 尝试获取患者最近一次未结束的就诊作为默认上下文
        $stmt_last_appt = $pdo->prepare("SELECT id FROM appointments WHERE patient_id = ? AND status NOT IN ('consultation_completed', 'cancelled', 'refunded') ORDER BY created_at DESC LIMIT 1");
        $stmt_last_appt->execute([$patient_id]);
        $last_appt_data = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
        if ($last_appt_data && function_exists('getAppointmentDetailsByIdWithPatient')) {
            $appointment_id = (int)$last_appt_data['id'];
            $current_appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
        }
    }

    $vital_signs_history = [];
    if ($appointment_id && function_exists('getVitalSignsForAppointment')) {
        $vital_signs_history = getVitalSignsForAppointment($pdo, $appointment_id);
    } elseif (function_exists('getVitalSignsForPatient')) {
        $vital_signs_history = getVitalSignsForPatient($pdo, $patient_id);
    }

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

?>
