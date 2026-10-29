<?php
// 文件路径: app/controllers/partials/_doctor_consultation_trait.php
// 描述: 医生工作站：就诊页/病历/转科（自 DoctorController.php 拆分，方法接口保持不变）。

trait DoctorConsultation_trait
{
    /**
     * 显示医生就诊页面 (病历书写、开单等)。
     */
    public function doctor_consultation_page(): void {
        $pdo = $this->pdo;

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
            require_once __DIR__ . '/../../views/layouts/redirect_with_message_view.php';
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

        require_once __DIR__ . '/../../views/doctor/consultation_view.php';
    }

    /**
     * 处理保存病历和诊毕操作。
     */
    public function doctor_save_medical_record_action(): void {
        $pdo = $this->pdo;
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
     */
    public function doctor_show_transfer_department_form(): void {
        $pdo = $this->pdo;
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
        require_once __DIR__ . '/../../views/doctor/transfer_department_form_view.php';
    }

    /**
     * 处理转科操作。
     */
    public function doctor_process_transfer_department_action(): void {
        $pdo = $this->pdo;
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
}
