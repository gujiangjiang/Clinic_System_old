<?php
// 文件路径: app/controllers/DoctorController.php
// 描述: 医生工作站模块的控制器 (版本2 - 实现就诊页面逻辑和病历保存)

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Appointment.php';
require_once __DIR__ . '/../models/Patient.php'; // 虽然患者信息可能通过Appointment模型获取，但以防万一
require_once __DIR__ . '/../models/MedicalRecord.php'; // 新增: 病历模型
require_once __DIR__ . '/../models/LabTestItem.php'; // 用于后续开检验单
require_once __DIR__ . '/../models/ImagingExamItem.php'; // 用于后续开检查单
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 医生工作站主页/仪表盘。
 * @param PDO $pdo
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

/**
 * 处理医生选择工作科室的表单提交。
 * @param PDO $pdo
 */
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
 * @param PDO $pdo
 */
function doctor_switch_department(PDO $pdo): void {
    unset($_SESSION['current_doctor_department_id']);
    unset($_SESSION['current_doctor_department_name']);
    $_SESSION['info_message'] = "请重新选择您的工作科室。";
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
    exit;
}

/**
 * 显示当前选定科室的患者列表 (等待就诊)。
 * @param PDO $pdo
 */
function doctor_patient_list(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    $current_department_id = $_SESSION['current_doctor_department_id'] ?? null;
    $current_department_name = $_SESSION['current_doctor_department_name'] ?? '未指定';

    if (!$doctor_id || get_current_user_role() !== 'doctor') {
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }
    if (!$current_department_id) {
        $_SESSION['info_message'] = "请先选择一个工作科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    $page_title = "患者列表 (" . htmlspecialchars($current_department_name) . ")";
    $patients_awaiting = [];
    if (function_exists('getPatientsAwaitingConsultationByDept')) {
        $patients_awaiting = getPatientsAwaitingConsultationByDept($pdo, $current_department_id);
    } else {
        error_log("DoctorController: getPatientsAwaitingConsultationByDept 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载患者列表。";
    }
    
    require_once __DIR__ . '/../views/doctor/patient_list_view.php';
}

/**
 * 显示医生就诊页面 (病历书写等)。
 * @param PDO $pdo
 */
function doctor_consultation_page(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    $current_department_id = $_SESSION['current_doctor_department_id'] ?? null; // 当前医生选择的工作科室

    if (!$doctor_id || get_current_user_role() !== 'doctor' || !$current_department_id) {
        $_SESSION['error_message'] = "请先登录并选择工作科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    $appointment_id = $_GET['appointment_id'] ?? null;
    if (empty($appointment_id) || !ctype_digit((string)$appointment_id)) { // 确保是数字ID
        $_SESSION['error_message'] = "无效的就诊ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $appointment_id = (int)$appointment_id;

    $appointment_details = null;
    $patient_details = null; // 将通过 $appointment_details 获取
    $medical_record = null;

    if (function_exists('getAppointmentDetailsByIdWithPatient')) {
        $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
    } else {
        error_log("DoctorController: getAppointmentDetailsByIdWithPatient 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载就诊详情。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }

    if (!$appointment_details) {
        $_SESSION['error_message'] = "无法找到指定的就诊记录 (ID: {$appointment_id})。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }

    // 验证此预约是否属于医生当前工作的科室
    // 或者，如果医生可以查看所有自己名下的病人，则验证医生ID
    // 当前逻辑是基于科室的
    if ($appointment_details['department_id'] != $current_department_id) {
         // 进一步检查：如果医生被分配到这个预约的科室，即使不是当前工作科室，是否允许查看？
         // 为简化，目前严格要求是当前工作科室的病人
        $_SESSION['error_message'] = "该预约不属于您当前选择的工作科室。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    
    // 更新预约状态为 "in_consultation" (就诊中)，如果当前是 "awaiting_consultation"
    if ($appointment_details['status'] === 'awaiting_consultation') {
        if (function_exists('updateAppointmentStatus')) {
            updateAppointmentStatus($pdo, $appointment_id, 'in_consultation');
            // 更新后 $appointment_details 中的 status 可能还是旧的，如果需要最新状态可以重新获取或手动更新
            $appointment_details['status'] = 'in_consultation';
        } else {
            error_log("DoctorController: updateAppointmentStatus 函数未找到。");
        }
    }


    $patient_id = $appointment_details['patient_id']; // 从预约信息中获取患者ID
    // $patient_details 已经包含在 $appointment_details中了，因为模型函数设计如此
    // $patient_details = getPatientById($pdo, $patient_id); // 如果模型函数不包含患者信息则需要这行

    if (function_exists('getOrCreateMedicalRecordByAppointmentId')) {
        $medical_record = getOrCreateMedicalRecordByAppointmentId($pdo, $appointment_id, $patient_id, $doctor_id);
    } else {
        error_log("DoctorController: getOrCreateMedicalRecordByAppointmentId 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载或创建病历。";
    }

    if (!$medical_record) {
        // 即使上面尝试创建，如果失败了，这里也需要处理
        $_SESSION['error_message'] = "无法加载或创建病历记录，请重试。";
        // 可能需要重定向回患者列表，或者显示一个更严重的错误
    }
    
    // 为开单准备项目列表 (后续实现)
    // $lab_test_items_options = getAllLabTestItems($pdo, true);
    // $imaging_exam_items_options = getAllImagingExamItems($pdo, true);


    $page_title = "患者就诊 - " . htmlspecialchars($appointment_details['patient_name'] ?? '未知患者');
    require_once __DIR__ . '/../views/doctor/consultation_view.php';
}


/**
 * 处理保存病历和诊毕操作。
 * @param PDO $pdo
 */
function doctor_save_medical_record_action(PDO $pdo): void {
    $doctor_id = get_current_user_id();
    if (!$doctor_id || get_current_user_role() !== 'doctor' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_dashboard');
        exit;
    }

    $appointment_id = $_POST['appointment_id'] ?? null;
    $medical_record_id = $_POST['medical_record_id'] ?? null; // 如果是更新现有病历
    $patient_id = $_POST['patient_id'] ?? null;

    if (empty($appointment_id) || empty($patient_id)) {
        $_SESSION['error_message'] = "无效的预约或患者信息，无法保存病历。";
        // 尝试重定向回患者列表，如果 appointment_id 未知
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_patient_list');
        exit;
    }
    $appointment_id = (int)$appointment_id; // 确保是整数

    // 收集病历数据
    $recordData = [
        'chief_complaint' => trim($_POST['chief_complaint'] ?? ''),
        'history_present_illness' => trim($_POST['history_present_illness'] ?? ''),
        'past_medical_history' => trim($_POST['past_medical_history'] ?? ''),
        'physical_examination' => trim($_POST['physical_examination'] ?? ''),
        'preliminary_diagnosis_text' => trim($_POST['preliminary_diagnosis_text'] ?? ''),
        'doctor_signature' => trim($_POST['doctor_signature'] ?? ($_SESSION['username'] ?? '未知医生')),
        // status 会根据是否诊毕来决定
    ];

    // 验证必填项
    if (empty($recordData['chief_complaint']) || empty($recordData['history_present_illness']) || empty($recordData['preliminary_diagnosis_text'])) {
        $_SESSION['error_message'] = "主诉、现病史和初步诊断为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
        exit;
    }
    
    $pdo->beginTransaction();
    try {
        if (!$medical_record_id) { // 如果没有病历ID，说明是首次保存，需要先确保病历记录已创建
            if (function_exists('getOrCreateMedicalRecordByAppointmentId')) {
                $mr = getOrCreateMedicalRecordByAppointmentId($pdo, $appointment_id, (int)$patient_id, $doctor_id);
                if ($mr && isset($mr['id'])) {
                    $medical_record_id = $mr['id'];
                } else {
                    throw new Exception("无法为本次预约创建或获取病历ID。");
                }
            } else {
                 throw new Exception("病历系统功能异常(getOrCreate)。");
            }
        }
        $medical_record_id = (int)$medical_record_id;


        // 判断是“保存病历”还是“诊毕”
        if (isset($_POST['finish_consultation'])) {
            $recordData['status'] = 'finalized'; // 诊毕，病历状态为最终
            if (!function_exists('updateAppointmentStatus')) throw new Exception("预约系统功能异常(updateStatus)。");
            updateAppointmentStatus($pdo, $appointment_id, 'consultation_completed'); // 更新预约状态
            $_SESSION['success_message'] = "患者就诊已完成，病历已最终确定。";
        } else {
            // 只是保存病历，状态可能还是 draft (除非病历已经是 finalized)
            // $currentRecord = getMedicalRecordByAppointmentId($pdo, $appointment_id);
            // if ($currentRecord && $currentRecord['status'] === 'finalized') {
            //     $recordData['status'] = 'finalized'; // 如果已定稿，则保持定稿
            // } else {
            //     $recordData['status'] = 'draft';
            // }
            // 为简化，如果不是诊毕，就不主动改status，让updateMedicalRecord自己处理
            // 或者，如果病历已经是finalized，则不允许普通保存，只能通过其他方式修改（如果业务需要）
             $_SESSION['success_message'] = "病历已保存。";
        }

        if (!function_exists('updateMedicalRecord')) throw new Exception("病历系统功能异常(update)。");
        if (!updateMedicalRecord($pdo, $medical_record_id, $recordData)) {
            throw new Exception("保存病历内容失败。");
        }

        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("保存病历或诊毕操作失败 (Appointment ID: {$appointment_id}): " . $e->getMessage());
        $_SESSION['error_message'] = "操作失败：" . $e->getMessage();
    }

    // 操作完成后，重定向回就诊页面以显示更新或消息
    header('Location: ' . APP_BASE_URL . 'index.php?page=doctor_consultation&appointment_id=' . $appointment_id);
    exit;
}


?>
