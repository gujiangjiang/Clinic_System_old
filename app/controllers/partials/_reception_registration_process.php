<?php
// 文件路径: app/controllers/partials/_reception_registration_process.php
// 描述: 包含处理患者登记和创建新挂号记录的核心逻辑。
// 注意：此函数逻辑复杂，为保持功能稳定未进行内部拆分。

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
    
    $department_registration_fee = (float)$selected_department_info['registration_fee'];
    $initial_department_name_for_appt = $selected_department_info['name'];
    $initial_department_type_for_appt = $selected_department_info['type'];

    // 门诊科室身份证号必填校验
    if ($initial_department_type_for_appt === 'outpatient' && empty($id_card_number_input)) {
        $_SESSION['appointment_error_message'] = "挂号门诊科室，患者身份证号码为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    if (empty($id_card_number_input)) {
        $fee_category = '自费';
    }

    // 重复挂号检测
    $patient_id_for_check = $patient_id;
    if (empty($patient_id_for_check) && !empty($id_card_number_input)) {
        $temp_patient = getPatientByIdCard($pdo, $id_card_number_input);
        if ($temp_patient) {
            $patient_id_for_check = $temp_patient['id'];
        }
    }

    if (($patient_id_for_check || !empty($id_card_number_input)) && $department_id_to_register !== null) {
        if (function_exists('checkExistingAppointmentToday')) {
            $today_date = date('Y-m-d');
            if (checkExistingAppointmentToday($pdo, $id_card_number_input, $patient_id_for_check, $department_id_to_register, $today_date)) {
                $_SESSION['appointment_error_message'] = "该患者今日已在此科室有有效挂号记录，请勿重复挂号。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
                exit;
            }
        }
    }

    // 准备患者数据
    $patientData = [
        'id_card_number' => $id_card_number_input ?: null, 
        'name' => $name, 
        'date_of_birth' => $final_date_of_birth,
        'gender' => $final_gender,
        'ethnicity' => $ethnicity, 
        'fee_category' => $fee_category, 
        'address' => trim($_POST['address'] ?? '') ?: null, 
        'marital_status' => !empty(trim($_POST['marital_status'] ?? '')) ? trim($_POST['marital_status']) : null, 
        'phone_number' => trim($_POST['phone_number'] ?? '') ?: null, 
        'occupation' => $occupation, 
        'work_unit' => trim($_POST['work_unit'] ?? '') ?: null,
    ];

    $pdo->beginTransaction();
    try {
        $current_patient_uid = null;
        if ($patient_id) { 
            if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
            updatePatient($pdo, $patient_id, $patientData);
            $existing_patient_for_uid = getPatientById($pdo, $patient_id);
            $current_patient_uid = $existing_patient_for_uid['patient_uid'] ?? null;
            $stmt_lv = $pdo->prepare("UPDATE patients SET last_visit_date = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt_lv->execute([$patient_id]);
        } else {
            if (!empty($id_card_number_input)) {
                if (!function_exists('getPatientByIdCard')) { throw new Exception("getPatientByIdCard 函数未定义"); }
                $existing_patient = getPatientByIdCard($pdo, $id_card_number_input);
                if ($existing_patient) {
                    $patient_id = $existing_patient['id'];
                    $current_patient_uid = $existing_patient['patient_uid'] ?? null; 
                    if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
                    updatePatient($pdo, $patient_id, $patientData);
                } else {
                    if (!function_exists('createPatient')) { throw new Exception("createPatient 函数未定义"); }
                    $patient_id = (int)createPatient($pdo, $patientData);
                    if (!$patient_id) { throw new Exception("创建新患者失败。"); }
                    $newly_created_patient = getPatientById($pdo, $patient_id);
                    $current_patient_uid = $newly_created_patient['patient_uid'] ?? null;
                }
            } else {
                if (!function_exists('createPatient')) { throw new Exception("createPatient 函数未定义"); }
                $patient_id = (int)createPatient($pdo, $patientData);
                if (!$patient_id) { throw new Exception("创建新患者失败。"); }
                $newly_created_patient = getPatientById($pdo, $patient_id);
                $current_patient_uid = $newly_created_patient['patient_uid'] ?? null;
            }
        }

        if (!function_exists('createAppointment')) { throw new Exception("createAppointment 函数未定义"); }
        
        $appointmentData = [
            'patient_id' => $patient_id,
            'department_id' => $department_id_to_register,
            'registered_by_user_id' => get_current_user_id() ?? 0,
            'registration_fee' => $department_registration_fee,
            'initial_department_name' => $initial_department_name_for_appt,
            'initial_department_type' => $initial_department_type_for_appt
        ];
        $new_appointment_details = createAppointment($pdo, $appointmentData); 

        if ($new_appointment_details && isset($new_appointment_details['id']) && isset($new_appointment_details['full_outpatient_id'])) {
            $pdo->commit(); 
            
            $success_msg = "患者 " . htmlspecialchars($name) . " 挂号成功！";
            if ($current_patient_uid) {
                $success_msg .= " 患者ID: " . htmlspecialchars($current_patient_uid) . "。";
            }
            $success_msg .= " 门诊号: " . htmlspecialchars($new_appointment_details['full_outpatient_id']) . "。";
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
                'department_visit_sequence' => $new_appointment_details['department_visit_sequence'] ?? null
            ];
            unset($_SESSION['form_input_data']); 
        } else {
            throw new Exception("创建挂号记录失败或未能返回必要的挂号信息。");
        }
    } catch (Exception $e) {
        // [修复] 在回滚前，先检查事务是否仍处于活动状态，以避免在无活动事务时调用 rollBack() 导致的致命错误。
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("挂号处理失败: " . $e->getMessage());
        $_SESSION['appointment_error_message'] = "挂号处理失败：" . $e->getMessage();
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}
