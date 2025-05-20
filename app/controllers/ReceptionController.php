<?php
// 文件路径: app/controllers/ReceptionController.php
// 描述: 挂号收费模块的控制器 (版本13 - 更安全地访问身份证号)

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
        $_SESSION['error_message'] = "无法加载科室列表，请联系管理员。";
    }
    
    $patient_data = $_SESSION['searched_patient_data'] ?? null;
    $search_message = $_SESSION['patient_search_message'] ?? null;
    $id_card_to_autofill = $_SESSION['id_card_to_autofill_on_new'] ?? null;

    unset($_SESSION['searched_patient_data'], $_SESSION['patient_search_message'], $_SESSION['id_card_to_autofill_on_new']);

    $appointment_success_message = $_SESSION['appointment_success_message'] ?? null;
    $appointment_error_message = $_SESSION['appointment_error_message'] ?? null;
    unset($_SESSION['appointment_success_message'], $_SESSION['appointment_error_message']);

    $appointment_for_payment_confirmation = $_SESSION['appointment_for_payment_confirmation'] ?? null;
    // 不在这里 unset $appointment_for_payment_confirmation，让视图决定是否显示后清除或在确认支付后清除

    require_once __DIR__ . '/../views/receptionist/register_view.php';
}

/**
 * 处理患者信息查询 (通过身份证号) - 用于挂号登记。
 * @param PDO $pdo
 */
function reception_search_patient(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_card_number_search'])) {
        $id_card_number = trim($_POST['id_card_number_search']);
        
        if (empty($id_card_number)) {
            $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '请输入身份证号码进行查询。'];
        } else {
            if (!function_exists('getPatientByIdCard')) {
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
    $department_id_to_register = !empty($_POST['department_id_to_register']) ? (int)$_POST['department_id_to_register'] : null;
    
    $_SESSION['form_input_data'] = $_POST; // 保存以便回填

    if (empty($name) || $age === null || empty($gender) || $department_id_to_register === null) {
        $_SESSION['appointment_error_message'] = "患者姓名、年龄、性别和挂号科室为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    // ... 其他验证 ...

    $patientData = [
        'id_card_number' => $id_card_number ?: null, 'name' => $name, 'age' => $age, 'gender' => $gender,
        'address' => trim($_POST['address'] ?? '') ?: null, 
        'marital_status' => $_POST['marital_status'] ?? null, 
        'phone_number' => trim($_POST['phone_number'] ?? '') ?: null, 
        'occupation' => trim($_POST['occupation'] ?? '') ?: null, 
        'work_unit' => trim($_POST['work_unit'] ?? '') ?: null,
    ];

    $pdo->beginTransaction();
    try {
        // ... (患者创建或更新逻辑) ...
        if ($patient_id) { 
            updatePatient($pdo, $patient_id, $patientData);
            $stmt_lv = $pdo->prepare("UPDATE patients SET last_visit_date = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt_lv->execute([$patient_id]);
        } else { 
            if (!empty($id_card_number)) {
                $existing_patient = getPatientByIdCard($pdo, $id_card_number);
                if ($existing_patient) {
                    $patient_id = $existing_patient['id'];
                    updatePatient($pdo, $patient_id, $patientData);
                }
            }
            if (!$patient_id) { 
                $patient_id = createPatient($pdo, $patientData);
                if (!$patient_id) throw new Exception("创建新患者失败。");
            }
        }
        
        $appointmentData = [
            'patient_id' => $patient_id,
            'department_id' => $department_id_to_register,
            'registered_by_user_id' => get_current_user_id() ?? 0,
        ];
        $new_appointment_details = createAppointment($pdo, $appointmentData); 

        if ($new_appointment_details && isset($new_appointment_details['id']) && isset($new_appointment_details['full_outpatient_id'])) {
            $pdo->commit();
            $_SESSION['appointment_success_message'] = "患者 " . htmlspecialchars($name) . " 挂号成功！门诊号: " . htmlspecialchars($new_appointment_details['full_outpatient_id']) . "。请提示患者等待缴费。";
            $_SESSION['appointment_for_payment_confirmation'] = [ // 用于在登记页面显示确认缴费按钮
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
 * 确认患者的初始挂号费已缴费。
 * @param PDO $pdo
 */
function reception_confirm_payment(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_payment'])) {
        $appointment_id = (int)$_POST['appointment_id_for_payment'];
        if (confirmAppointmentPayment($pdo, $appointment_id)) { // confirmAppointmentPayment 现在也更新 payment_status
            $_SESSION['appointment_success_message'] = "挂号单 (ID: " . htmlspecialchars($appointment_id) . ") 缴费已确认！患者可以就诊。";
            unset($_SESSION['appointment_for_payment_confirmation']); // 成功后清除
        } else {
            $_SESSION['appointment_error_message'] = "确认缴费失败。可能已缴费或预约不存在。";
        }
    }
    // 如果是从收费页面过来的，应该返回收费页面并带上查询参数
    // 暂时先返回登记页
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
    exit;
}

/**
 * 显示挂号记录列表页面 (查询功能)。
 * @param PDO $pdo
 */
function reception_appointment_list(PDO $pdo): void {
    $page_title = "挂号记录查询与管理";
    $search_date = $_GET['search_date'] ?? date('Y-m-d');
    $search_query = trim($_GET['search_query'] ?? '');
    $search_params = ['date' => $search_date, 'query' => $search_query];
    $appointments = searchAppointments($pdo, $search_date, $search_query);
    require_once __DIR__ . '/../views/receptionist/appointment_list_view.php';
}

/**
 * 处理取消挂号的请求。
 * @param PDO $pdo
 */
function reception_cancel_appointment_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_to_cancel'])) {
        $appointment_id = (int)$_POST['appointment_id_to_cancel'];
        if (cancelAppointment($pdo, $appointment_id)) {
            $_SESSION['success_message'] = "挂号预约 ID " . htmlspecialchars($appointment_id) . " 已成功取消。";
        } else {
            $_SESSION['error_message'] = "取消挂号失败。可能该预约状态不允许取消，或预约不存在。";
        }
    }
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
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
        $operator_id = get_current_user_id();
        if ($operator_id === null) {
            $_SESSION['error_message'] = "无法确定操作员身份，退费失败。";
        } else {
            if (processRefundForAppointment($pdo, $appointment_id, $operator_id)) {
                $_SESSION['success_message'] = "挂号预约 ID " . htmlspecialchars($appointment_id) . " 已成功办理退费。";
            } else {
                $_SESSION['error_message'] = "办理退费失败。可能该预约不符合退费条件，或操作已执行。";
            }
        }
    }
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
    header('Location: ' . $redirect_url);
    exit;
}

// --- 新增收费相关函数 ---

/**
 * 显示收费界面。
 * @param PDO $pdo
 */
function reception_billing_form(PDO $pdo): void {
    $page_title = "患者缴费";
    $search_term = trim($_GET['billing_search_term'] ?? '');
    $patient_info_for_billing = null;
    $pending_items = [];
    $appointment_id_for_billing = null;

    if (!empty($search_term)) {
        $appointment_data_from_search = null; 
        if (function_exists('getAppointmentByOutpatientId')) {
            $appointment_data_from_search = getAppointmentByOutpatientId($pdo, $search_term);
        }

        if ($appointment_data_from_search) {
            $appointment_id_for_billing = $appointment_data_from_search['id'];
            $patient_info_for_billing = [
                'id' => $appointment_data_from_search['patient_id'], 
                'name' => $appointment_data_from_search['patient_name'], 
                // 确保从 getAppointmentByOutpatientId 返回的数组中获取 id_card_number
                'id_card_number' => $appointment_data_from_search['id_card_number'] ?? null, // 直接使用，后续视图会处理null
                'full_outpatient_id' => $appointment_data_from_search['full_outpatient_id']
            ];
        } else {
            $patient = null;
            if (function_exists('getPatientByIdCard')) {
                $patient = getPatientByIdCard($pdo, $search_term);
            }
            if ($patient) { 
                $stmt_last_appt = $pdo->prepare("SELECT id, full_outpatient_id FROM appointments WHERE patient_id = ? AND status NOT IN ('consultation_completed', 'cancelled', 'refunded') ORDER BY created_at DESC LIMIT 1");
                $stmt_last_appt->execute([$patient['id']]);
                $last_appt = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
                if ($last_appt) {
                    $appointment_id_for_billing = $last_appt['id'];
                     $patient_info_for_billing = ['id' => $patient['id'], 'name' => $patient['name'], 'id_card_number' => $patient['id_card_number'], 'full_outpatient_id' => $last_appt['full_outpatient_id']];
                }
            }
        }

        if ($appointment_id_for_billing) {
            if (function_exists('getPendingBillableItemsForAppointment')) {
                $pending_items = getPendingBillableItemsForAppointment($pdo, $appointment_id_for_billing);
            } else { $_SESSION['error_message'] = "系统错误：无法获取待缴费项目。"; }
             if (empty($pending_items) && $patient_info_for_billing) { 
                $_SESSION['info_message'] = "患者 " . htmlspecialchars($patient_info_for_billing['name']) . " (门诊号: " . htmlspecialchars($patient_info_for_billing['full_outpatient_id']) . ") 当前没有待缴费项目。";
            }
        } elseif (!empty($search_term)) {
            $_SESSION['error_message'] = "未找到与 “" . htmlspecialchars($search_term) . "” 相关的患者或有效就诊记录。";
        }
    }
    require_once __DIR__ . '/../views/receptionist/billing_view.php';
}

/**
 * 处理收费确认 (针对选中的项目)。
 * @param PDO $pdo
 */
function reception_process_bill_payment_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['appointment_id_for_billing'])) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing');
        exit;
    }

    $appointment_id = (int)$_POST['appointment_id_for_billing'];
    $operator_id = get_current_user_id();
    $selected_item_values_from_post = $_POST['selected_items'] ?? []; 
    $original_search_term = $_POST['original_search_term'] ?? ''; 

    if (empty($selected_item_values_from_post)) {
        $_SESSION['info_message'] = "没有选择任何项目进行支付。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }
    
    $itemsToPay = [];
    foreach ($selected_item_values_from_post as $value_string) {
        $last_underscore_pos = strrpos($value_string, '_');
        if ($last_underscore_pos !== false) {
            $item_type_parsed = substr($value_string, 0, $last_underscore_pos);
            $item_id_parsed_str = substr($value_string, $last_underscore_pos + 1);
            if (ctype_digit($item_id_parsed_str)) {
                $item_id_parsed_int = (int)$item_id_parsed_str;
                if ($item_id_parsed_int > 0 || ($item_type_parsed === 'registration' && $item_id_parsed_int == $appointment_id) ) {
                     $itemsToPay[] = ['item_type' => $item_type_parsed, 'item_ordered_id' => $item_id_parsed_int];
                }
            }
        }
    }

    if (empty($itemsToPay)) { 
        $_SESSION['error_message'] = "选择的支付项目无效或解析失败。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    if (function_exists('markSelectedItemsAsPaid')) {
        if (markSelectedItemsAsPaid($pdo, $itemsToPay, $appointment_id)) {
            $_SESSION['success_message'] = "选中项目的收费已成功处理！";
            foreach($itemsToPay as $paid_item_detail) {
                if ($paid_item_detail['item_type'] === 'registration' && $paid_item_detail['item_ordered_id'] === $appointment_id) {
                    $apptStmt = $pdo->prepare("SELECT payment_status FROM appointments WHERE id = ?");
                    $apptStmt->execute([$appointment_id]);
                    $updatedAppointment = $apptStmt->fetch(PDO::FETCH_ASSOC);
                    if ($updatedAppointment && $updatedAppointment['payment_status'] === 'paid') {
                         unset($_SESSION['appointment_for_payment_confirmation']);
                    }
                    break; 
                }
            }
        } else {
            $_SESSION['error_message'] = "收费处理失败，部分项目可能未成功更新状态。请查看日志。";
        }
    } else {
        $_SESSION['error_message'] = "系统错误：收费处理功能不可用。";
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
    exit;
}
?>
