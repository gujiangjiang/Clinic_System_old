<?php
// 文件路径: public/print_handler.php
// 描述: 统一的打印请求处理入口 (版本6 - 修正打印时间的时区处理)

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php'; 
require_once __DIR__ . '/../app/helpers/datetime_helper.php'; // 包含 get_utc_now_string() 和 format_datetime_for_display()

require_once __DIR__ . '/../app/models/Setting.php';
require_once __DIR__ . '/../app/models/Patient.php';
require_once __DIR__ . '/../app/models/Appointment.php';
require_once __DIR__ . '/../app/models/MedicalRecord.php';
require_once __DIR__ . '/../app/models/Prescription.php';
require_once __DIR__ . '/../app/models/DisposalItem.php'; 
require_once __DIR__ . '/../app/models/User.php'; 
require_once __DIR__ . '/../app/models/Department.php';


if (!is_logged_in()) {
    die("请先登录系统后再进行打印操作。");
}

$pdo = get_pdo_connection();
if (!$pdo) {
    die("数据库连接失败，无法打印。");
}

$print_type = $_GET['type'] ?? null;
$record_id = isset($_GET['id']) && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : null;
$appointment_id_for_context = isset($_GET['appointment_id']) && ctype_digit((string)$_GET['appointment_id']) ? (int)$_GET['appointment_id'] : null;


if (empty($print_type) || ($record_id === null && $appointment_id_for_context === null) ) {
    die("无效的打印请求：缺少打印类型或记录ID。");
}

$html_to_print = '';
$page_title_for_print = '打印文档'; 
$data_for_template = [];

$hospital_settings = getSystemSettings($pdo);
$data_for_template['hospital_settings'] = $hospital_settings;

// 修正打印时间的获取和格式化
// 1. 获取当前的UTC时间字符串
$current_utc_time_str = get_utc_now_string(); 
// 2. 将UTC时间字符串格式化为系统设置的显示时区
$data_for_template['current_date_time_for_print'] = format_datetime_for_display($current_utc_time_str, null, 'Y-m-d H:i:s');


ob_start(); 

try {
    switch ($print_type) {
        case 'registration_receipt': 
            if ($record_id === null) die("缺少预约ID (id) 用于打印挂号凭条。");
            $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $record_id);
            if (!$appointment_details) die("找不到预约记录 (ID: {$record_id})。");
            
            if (isset($appointment_details['patient_id']) && function_exists('getPatientById')) {
                $patient_for_receipt = getPatientById($pdo, $appointment_details['patient_id']);
                $appointment_details['fee_category'] = $patient_for_receipt['fee_category'] ?? '未指定';
                $appointment_details['patient_uid'] = $patient_for_receipt['patient_uid'] ?? ($appointment_details['patient_uid'] ?? 'N/A');
            }
            $data_for_template['appointment'] = $appointment_details;
            $page_title_for_print = '挂号凭条_' . ($appointment_details['full_outpatient_id'] ?? $record_id);
            require __DIR__ . '/../app/views/print_templates/registration_receipt_template.php';
            break;

        case 'medical_record': 
            $current_appointment_id = $record_id ?? $appointment_id_for_context;
            if ($current_appointment_id === null) die("缺少预约ID (id 或 appointment_id) 用于打印病历。");
            
            $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $current_appointment_id);
            if (!$appointment_details) die("找不到预约记录 (ID: {$current_appointment_id})。");
            
            if (isset($appointment_details['department_id']) && function_exists('getDepartmentById')) {
                $dept_info_for_print = getDepartmentById($pdo, $appointment_details['department_id']);
                $appointment_details['department_type'] = $dept_info_for_print['type'] ?? 'outpatient';
            }
            if (isset($appointment_details['patient_id']) && function_exists('getPatientById')) {
                $patient_for_mr_print = getPatientById($pdo, $appointment_details['patient_id']);
                $appointment_details['ethnicity'] = $patient_for_mr_print['ethnicity'] ?? null;
                $appointment_details['occupation'] = $patient_for_mr_print['occupation'] ?? null;
                $appointment_details['marital_status'] = $patient_for_mr_print['marital_status'] ?? null;
                $appointment_details['patient_uid'] = $patient_for_mr_print['patient_uid'] ?? ($appointment_details['patient_uid'] ?? 'N/A');
                $appointment_details['phone_number'] = $patient_for_mr_print['phone_number'] ?? ($appointment_details['phone_number'] ?? 'N/A');
                $appointment_details['address'] = $patient_for_mr_print['address'] ?? ($appointment_details['address'] ?? 'N/A');
            }

            $medical_record = getMedicalRecordByAppointmentId($pdo, $current_appointment_id);
            
            $data_for_template['appointment'] = $appointment_details;
            $data_for_template['medical_record'] = $medical_record; 
            $data_for_template['ordered_lab_tests'] = getOrderedLabTestsForAppointment($pdo, $current_appointment_id);
            $data_for_template['ordered_imaging_exams'] = getOrderedImagingExamsForAppointment($pdo, $current_appointment_id);
            $data_for_template['ordered_prescriptions'] = getPrescriptionsForAppointment($pdo, $current_appointment_id);
            $data_for_template['ordered_disposal_items'] = getOrderedDisposalItemsForAppointment($pdo, $current_appointment_id);
            
            $doctor_id_for_print = $medical_record['doctor_id'] ?? ($appointment_details['doctor_id'] ?? null);
            if ($doctor_id_for_print && function_exists('getUserById')) {
                 $data_for_template['doctor_info'] = getUserById($pdo, (int)$doctor_id_for_print);
            } else {
                 $data_for_template['doctor_info'] = null;
            }

            $page_title_for_print = '病历记录_' . ($appointment_details['full_outpatient_id'] ?? $current_appointment_id);
            require __DIR__ . '/../app/views/print_templates/medical_record_template.php';
            break;

        case 'prescription': 
            if ($record_id === null) die("缺少处方ID (id) 用于打印。");
            if (!function_exists('getPrescriptionByIdWithDetailsAndPatient')) {
                die("处方打印功能所需组件 (getPrescriptionByIdWithDetailsAndPatient) 未找到。");
            }
            $prescription_details = getPrescriptionByIdWithDetailsAndPatient($pdo, $record_id);
            if (!$prescription_details) die("找不到处方记录 (ID: {$record_id})。");
            
            if (isset($prescription_details['patient_id']) && function_exists('getPatientById')) {
                 $patient_for_presc = getPatientById($pdo, $prescription_details['patient_id']);
                 $prescription_details['patient_uid'] = $patient_for_presc['patient_uid'] ?? ($prescription_details['patient_uid'] ?? 'N/A');
                 $prescription_details['patient_name'] = $prescription_details['patient_name'] ?? $patient_for_presc['name'];
                 $prescription_details['patient_gender'] = $prescription_details['patient_gender'] ?? $patient_for_presc['gender'];
                 $prescription_details['patient_age'] = $prescription_details['patient_age'] ?? $patient_for_presc['age'];
            }

            $data_for_template['prescription'] = $prescription_details;
            
            if (isset($prescription_details['appointment_id'])) {
                 $appt_for_presc = getAppointmentDetailsByIdWithPatient($pdo, $prescription_details['appointment_id']);
                 if ($appt_for_presc && isset($appt_for_presc['department_id']) && function_exists('getDepartmentById')) {
                     $dept_info_for_presc = getDepartmentById($pdo, $appt_for_presc['department_id']);
                     $appt_for_presc['department_type'] = $dept_info_for_presc['type'] ?? 'outpatient';
                 }
                 $data_for_template['appointment'] = $appt_for_presc;

                 $mr_for_presc = getMedicalRecordByAppointmentId($pdo, $prescription_details['appointment_id']);
                 $data_for_template['prescription']['clinical_diagnosis'] = $mr_for_presc['preliminary_diagnosis_text'] ?? ($prescription_details['clinical_diagnosis'] ?? '见病历');
            }
            $page_title_for_print = '处方单_' . $record_id;
            require __DIR__ . '/../app/views/print_templates/prescription_template.php';
            break;
        
        default:
            die("不支持的打印类型: " . htmlspecialchars($print_type));
    }

    $html_to_print = ob_get_clean(); 
    
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">';
    echo '<title>' . htmlspecialchars($page_title_for_print) . '</title>';
    echo '<link rel="stylesheet" href="' . APP_BASE_URL . 'assets/css/print.css?v=' . time() . '" media="all">'; 
    echo '</head><body>';
    echo $html_to_print; 
    echo '<script type="text/javascript"> window.onload = function() { window.print(); } </script>';
    echo '</body></html>';
    exit;

} catch (Exception $e) {
    if (ob_get_length()) ob_end_clean(); 
    error_log("打印处理时发生错误 (Type: {$print_type}, ID: {$record_id}): " . $e->getMessage());
    die("打印时发生内部错误：" . htmlspecialchars($e->getMessage()));
}

?>
