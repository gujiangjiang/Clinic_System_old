<?php
// 文件路径: app/controllers/ReceptionController.php
// 描述: 挂号收费模块的控制器 (版本4 - 实现挂号记录查询、取消、退费逻辑)

require_once __DIR__ . '/../models/Patient.php';
require_once __DIR__ . '/../models/Department.php';
require_once __DIR__ . '/../models/Appointment.php';
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示挂号收费主页面。
 * @param PDO $pdo
 */
function reception_register_form(PDO $pdo): void {
    $page_title = "患者挂号登记";
    
    $departments = [];
    if (function_exists('getAllDepartments')) {
        $departments = getAllDepartments($pdo, true);
    } else {
        $departments = [];
        $_SESSION['error_message'] = "无法加载科室列表，请联系管理员。";
        error_log("ReceptionController: getAllDepartments 函数未找到。");
    }
    
    $patient_data = $_SESSION['searched_patient_data'] ?? null;
    $search_message = $_SESSION['patient_search_message'] ?? null;
    $id_card_to_autofill = $_SESSION['id_card_to_autofill_on_new'] ?? null;

    unset($_SESSION['searched_patient_data'], $_SESSION['patient_search_message'], $_SESSION['id_card_to_autofill_on_new']);

    $appointment_success_message = $_SESSION['appointment_success_message'] ?? null;
    $appointment_error_message = $_SESSION['appointment_error_message'] ?? null;
    unset($_SESSION['appointment_success_message'], $_SESSION['appointment_error_message']);

    $appointment_for_payment_confirmation = $_SESSION['appointment_for_payment_confirmation'] ?? null;
    unset($_SESSION['appointment_for_payment_confirmation']); // 显示后即焚，或在确认支付后清除

    require_once __DIR__ . '/../views/receptionist/register_view.php';
}

/**
 * 处理患者信息查询 (通过身份证号)。
 * @param PDO $pdo
 */
function reception_search_patient(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_card_number_search'])) {
        $id_card_number = trim($_POST['id_card_number_search']);
        
        if (empty($id_card_number)) {
            $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '请输入身份证号码进行查询。'];
        } else {
            if (!function_exists('getPatientByIdCard')) {
                 error_log("ReceptionController: getPatientByIdCard 函数未找到。");
                 $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '系统错误，无法查询患者。'];
            } else {
                $patient = getPatientByIdCard($pdo, $id_card_number);
                if ($patient) {
                    $_SESSION['searched_patient_data'] = $patient;
                    $_SESSION['patient_search_message'] = ['type' => 'success', 'text' => '已找到患者信息，请核对并继续挂号。'];
                } else {
                    $_SESSION['patient_search_message'] = ['type' => 'info', 'text' => '未找到该身份证对应的患者信息，请为新患者登记。'];
                    $_SESSION['id_card_to_autofill_on_new'] = $id_card_number;
                }
            }
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * 处理患者登记和挂号的逻辑。
 * @param PDO $pdo
 */
function reception_process_registration(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }

    $patient_id = !empty($_POST['patient_id']) ? (int)$_POST['patient_id'] : null;
    $id_card_number = trim($_POST['id_card_number'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $age = !empty($_POST['age']) ? (int)$_POST['age'] : null;
    $gender = $_POST['gender'] ?? '';
    $address = trim($_POST['address'] ?? '');
    $marital_status = $_POST['marital_status'] ?? '';
    $phone_number = trim($_POST['phone_number'] ?? '');
    $occupation = trim($_POST['occupation'] ?? '');
    $work_unit = trim($_POST['work_unit'] ?? '');
    $department_id_to_register = !empty($_POST['department_id_to_register']) ? (int)$_POST['department_id_to_register'] : null;

    $_SESSION['form_input_data'] = $_POST;

    if (empty($name) || $age === null || empty($gender) || $department_id_to_register === null) {
        $_SESSION['appointment_error_message'] = "患者姓名、年龄、性别和挂号科室为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    // ... (其他验证)

    $patientData = [ /* ... patient data ... */ 
        'id_card_number' => $id_card_number ?: null, 'name' => $name, 'age' => $age, 'gender' => $gender,
        'address' => $address ?: null, 'marital_status' => $marital_status ?: null, 
        'phone_number' => $phone_number ?: null, 'occupation' => $occupation ?: null, 'work_unit' => $work_unit ?: null,
    ];

    $pdo->beginTransaction();
    try {
        // ... (患者创建或更新逻辑) ...
        if ($patient_id) { 
            if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
            updatePatient($pdo, $patient_id, $patientData);
            $stmt_lv = $pdo->prepare("UPDATE patients SET last_visit_date = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt_lv->execute([$patient_id]);
        } else { 
            if (!empty($id_card_number)) {
                if (!function_exists('getPatientByIdCard')) { throw new Exception("getPatientByIdCard 函数未定义"); }
                $existing_patient = getPatientByIdCard($pdo, $id_card_number);
                if ($existing_patient) {
                    $patient_id = $existing_patient['id'];
                    if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
                    updatePatient($pdo, $patient_id, $patientData);
                }
            }
            if (!$patient_id) { 
                if (!function_exists('createPatient')) { throw new Exception("createPatient 函数未定义"); }
                $patient_id = createPatient($pdo, $patientData);
                if (!$patient_id) {
                    throw new Exception("创建新患者失败。");
                }
            }
        }

        if (!function_exists('createAppointment')) { throw new Exception("createAppointment 函数未定义"); }
        $appointmentData = [
            'patient_id' => $patient_id,
            'department_id' => $department_id_to_register,
            'registered_by_user_id' => get_current_user_id() ?? 0,
        ];
        $new_appointment_details = createAppointment($pdo, $appointmentData); 

        if ($new_appointment_details && isset($new_appointment_details['id']) && isset($new_appointment_details['full_outpatient_id'])) {
            $pdo->commit();
            $_SESSION['appointment_success_message'] = "患者 " . htmlspecialchars($name) . " 挂号成功！门诊号: " . htmlspecialchars($new_appointment_details['full_outpatient_id']) . "。请提示患者等待缴费。";
            $_SESSION['appointment_for_payment_confirmation'] = [
                'appointment_id' => $new_appointment_details['id'],
                'patient_name' => $name,
                'outpatient_id' => $new_appointment_details['full_outpatient_id']
            ];
            unset($_SESSION['searched_patient_data'], $_SESSION['form_input_data']);
        } else {
            throw new Exception("创建挂号记录失败或未能返回必要的挂号信息。");
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("挂号处理失败: " . $e->getMessage());
        $_SESSION['appointment_error_message'] = "挂号处理失败：" . $e->getMessage();
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * (模拟)确认患者已缴费。
 * @param PDO $pdo
 */
function reception_confirm_payment(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_payment'])) {
        $appointment_id = (int)$_POST['appointment_id_for_payment'];
        if (!function_exists('confirmAppointmentPayment')) {
            $_SESSION['appointment_error_message'] = "系统错误：无法确认缴费功能。";
        } else {
            if (confirmAppointmentPayment($pdo, $appointment_id)) {
                $_SESSION['appointment_success_message'] = "预约ID " . htmlspecialchars($appointment_id) . " 缴费已确认！患者可以就诊。";
                unset($_SESSION['appointment_for_payment_confirmation']);
            } else {
                $_SESSION['appointment_error_message'] = "确认缴费失败，请重试或检查预约ID。可能已缴费或预约不存在。";
            }
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * 显示挂号记录列表页面 (查询功能)。
 * @param PDO $pdo
 */
function reception_appointment_list(PDO $pdo): void {
    $page_title = "挂号记录查询与管理";
    
    // 获取搜索参数
    $search_date = $_GET['search_date'] ?? date('Y-m-d'); // 默认查询当天
    $search_query = trim($_GET['search_query'] ?? '');
    
    $search_params = [
        'date' => $search_date,
        'query' => $search_query
    ];

    $appointments = [];
    if (function_exists('searchAppointments')) {
        $appointments = searchAppointments($pdo, $search_date, $search_query);
    } else {
        $_SESSION['error_message'] = "系统错误：无法执行挂号记录查询。";
        error_log("ReceptionController: searchAppointments 函数未找到。");
    }
    
    require_once __DIR__ . '/../views/receptionist/appointment_list_view.php';
}

/**
 * 处理取消挂号的请求。
 * @param PDO $pdo
 */
function reception_cancel_appointment_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_to_cancel'])) {
        $appointment_id = (int)$_POST['appointment_id_to_cancel'];
        
        if (!function_exists('cancelAppointment')) {
            $_SESSION['error_message'] = "系统错误：无法执行取消挂号操作。";
            error_log("ReceptionController: cancelAppointment 函数未找到。");
        } else {
            if (cancelAppointment($pdo, $appointment_id)) {
                $_SESSION['success_message'] = "挂号预约 ID " . htmlspecialchars($appointment_id) . " 已成功取消。";
                // 如果取消的是已付款的，可能需要提示用户进行退费操作
                // （或者 cancelAppointment 模型函数内部可以更新 payment_status 为 refund_requested）
            } else {
                $_SESSION['error_message'] = "取消挂号失败。可能该预约状态不允许取消，或预约不存在。";
            }
        }
    }
    // 重定向回之前的页面，或者挂号列表页
    // 为了简单，先统一重定向到挂号列表页，并带上之前的搜索条件（如果需要）
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments';
    // 可以考虑从 referer 或 session 中获取之前的搜索参数并附加到URL
    header('Location: ' . $redirect_url);
    exit;
}

/**
 * 处理退费请求。
 * @param PDO $pdo
 */
function reception_process_refund_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_refund'])) {
        $appointment_id = (int)$_POST['appointment_id_for_refund'];
        $operator_id = get_current_user_id(); // 当前操作员ID

        if ($operator_id === null) {
            $_SESSION['error_message'] = "无法确定操作员身份，退费失败。";
        } elseif (!function_exists('processRefundForAppointment')) {
            $_SESSION['error_message'] = "系统错误：无法执行退费操作。";
            error_log("ReceptionController: processRefundForAppointment 函数未找到。");
        } else {
            if (processRefundForAppointment($pdo, $appointment_id, $operator_id)) {
                $_SESSION['success_message'] = "挂号预约 ID " . htmlspecialchars($appointment_id) . " 已成功办理退费。";
            } else {
                $_SESSION['error_message'] = "办理退费失败。可能该预约不符合退费条件，或操作已执行。";
            }
        }
    }
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments';
    header('Location: ' . $redirect_url);
    exit;
}

?>
