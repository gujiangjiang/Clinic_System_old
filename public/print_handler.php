<?php
// 文件路径: public/print_handler.php
// 描述: 统一的打印请求处理入口 (版本8 - 修正处方单打印时的临床诊断获取)

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php'; 
require_once __DIR__ . '/../app/helpers/datetime_helper.php'; 
require_once __DIR__ . '/../app/helpers/validation_helper.php'; // 新增：确保引入身份证校验等辅助函数
require_once __DIR__ . '/../app/helpers/permission_helper.php'; // 对象级授权校验（医生打印归属）
// 不再引入 pdf_helper.php (因为PDF和二维码功能已移除)
// require_once __DIR__ . '/../app/helpers/pdf_helper.php'; 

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

// 按打印类型校验角色权限：挂号凭条仅挂号收费处可打，病历/处方仅医生可打
$print_type_required_roles = [
    'registration_receipt' => ['receptionist'],
    'medical_record'       => ['doctor'],
    'prescription'         => ['doctor'],
];
if (isset($print_type_required_roles[$print_type])) {
    if (!in_array(get_current_user_role(), $print_type_required_roles[$print_type], true)) {
        http_response_code(403);
        die('权限不足：您没有权限打印该类型的文档。');
    }
}

// 对象级授权：病历/处方仅限所属工作科室（或本人接诊）的医生打印，防止 ID 枚举越权
if ($print_type === 'medical_record') {
    $access_check_appt = $record_id ?? $appointment_id_for_context;
    if ($access_check_appt === null || !doctor_can_access_appointment($pdo, (int)$access_check_appt)) {
        http_response_code(403);
        die('权限不足：该记录不属于您当前的工作科室。');
    }
} elseif ($print_type === 'prescription' && $record_id !== null) {
    $presc_appt_stmt = $pdo->prepare("SELECT appointment_id FROM prescriptions WHERE id = ?");
    $presc_appt_stmt->execute([$record_id]);
    $presc_appt_id = $presc_appt_stmt->fetchColumn();
    if ($presc_appt_id === false || !doctor_can_access_appointment($pdo, (int)$presc_appt_id)) {
        http_response_code(403);
        die('权限不足：该处方不属于您当前的工作科室。');
    }
}

$html_to_print = '';
$page_title_for_print = '打印文档'; 
$data_for_template = [];

$hospital_settings = getSystemSettings($pdo);
$data_for_template['hospital_settings'] = $hospital_settings;

// print_handler 为独立入口（不经过 index.php），需自行按系统设置应用站点时区，
// 否则打印页显示的日期时间会使用 php.ini 默认时区
if (!empty($hospital_settings['timezone'])) {
    try {
        new DateTimeZone($hospital_settings['timezone']); // 先校验有效性
        date_default_timezone_set($hospital_settings['timezone']);
    } catch (Exception $e) {
        error_log("print_handler: 无效的站点时区设置 '{$hospital_settings['timezone']}'，保持默认时区。");
    }
}

$current_utc_time_str = get_utc_now_string(); 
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
                 // 确保从 patient 表获取最新的 date_of_birth
                $appointment_details['date_of_birth'] = $patient_for_receipt['date_of_birth'] ?? ($appointment_details['date_of_birth'] ?? null);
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
            
            // 确保从 $appointment_details 中获取科室类型和患者的详细信息
            if (isset($appointment_details['department_id']) && function_exists('getDepartmentById')) {
                $dept_info_for_print = getDepartmentById($pdo, $appointment_details['department_id']);
                $appointment_details['department_type'] = $dept_info_for_print['type'] ?? 'outpatient';
            }
            // $appointment_details 已经通过 getAppointmentDetailsByIdWithPatient 获取了患者信息
            // 包括 date_of_birth, id_card_number, patient_uid, ethnicity, occupation, marital_status, phone_number, address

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
            $prescription_data = getPrescriptionByIdWithDetailsAndPatient($pdo, $record_id); // 函数名修正
            if (!$prescription_data) die("找不到处方记录 (ID: {$record_id})。");
            
            // 确保患者信息和预约信息完整
            if (isset($prescription_data['patient_id']) && function_exists('getPatientById')) {
                 $patient_for_presc = getPatientById($pdo, $prescription_data['patient_id']);
                 $prescription_data['patient_uid'] = $patient_for_presc['patient_uid'] ?? ($prescription_data['patient_uid'] ?? 'N/A');
                 $prescription_data['patient_name'] = $prescription_data['patient_name'] ?? $patient_for_presc['name'];
                 $prescription_data['patient_gender'] = $prescription_data['patient_gender'] ?? $patient_for_presc['gender'];
                 $prescription_data['patient_age'] = $prescription_data['patient_age'] ?? $patient_for_presc['age'];
                 $prescription_data['date_of_birth'] = $patient_for_presc['date_of_birth'] ?? ($prescription_data['date_of_birth'] ?? null);
            }
            
            $data_for_template['prescription'] = $prescription_data; // 使用 $prescription_data
            
            if (isset($prescription_data['appointment_id'])) {
                 $appt_for_presc = getAppointmentDetailsByIdWithPatient($pdo, $prescription_data['appointment_id']);
                 if ($appt_for_presc) { // 确保 $appt_for_presc 获取成功
                     if (isset($appt_for_presc['department_id']) && function_exists('getDepartmentById')) {
                         $dept_info_for_presc = getDepartmentById($pdo, $appt_for_presc['department_id']);
                         $appt_for_presc['department_type'] = $dept_info_for_presc['type'] ?? 'outpatient';
                     }
                     $data_for_template['appointment'] = $appt_for_presc; // 将预约信息存入data_for_template

                     // 从关联的病历中获取临床诊断
                     $mr_for_presc = getMedicalRecordByAppointmentId($pdo, $prescription_data['appointment_id']);
                     if ($mr_for_presc && !empty($mr_for_presc['preliminary_diagnosis_text'])) {
                        $data_for_template['prescription']['clinical_diagnosis'] = $mr_for_presc['preliminary_diagnosis_text'];
                     } else {
                        $data_for_template['prescription']['clinical_diagnosis'] = $prescription_data['clinical_diagnosis'] ?? '见病历';
                     }
                 }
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