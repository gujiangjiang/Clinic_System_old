<?php
// 文件路径: app/controllers/ReceptionController.php
// 描述: 挂号收费模块的控制器 (版本26 - 缴费成功后触发打印)

require_once __DIR__ . '/../models/Patient.php';
require_once __DIR__ . '/../models/Department.php'; 
require_once __DIR__ . '/../models/Appointment.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php'; 
require_once __DIR__ . '/../helpers/patient_id_helper.php'; 
require_once __DIR__ . '/../helpers/validation_helper.php'; // 引入身份证校验辅助函数
require_once __DIR__ . '/../helpers/datetime_helper.php'; // 引入 calculate_age

// 加载选项数据
$options_data_file = __DIR__ . '/../../config/options_data.php'; 
if (file_exists($options_data_file)) {
    $all_options = require $options_data_file;
} else {
    error_log("CRITICAL: Options data file not found at " . $options_data_file);
    $all_options = ['ethnicities' => [], 'occupations' => [], 'marital_statuses' => [], 'genders' => [], 'fee_categories' => []];
}


/**
 * 显示挂号收费主页面。
 * @param PDO $pdo
 */
function reception_register_form(PDO $pdo): void {
    global $all_options; 

    $page_title = "患者挂号登记";
    
    $departments = [];
    if (function_exists('getAllDepartments')) { 
        $departments = getAllDepartments($pdo, true); // 获取所有激活科室及其类型
    } else { 
        $_SESSION['error_message'] = "无法加载科室列表，请联系管理员。";
        error_log("ReceptionController: getAllDepartments 函数未找到。");
    }
    
    $ethnicities = $all_options['ethnicities'] ?? [];
    $occupations = $all_options['occupations'] ?? [];
    $marital_statuses = $all_options['marital_statuses'] ?? []; 
    $genders = $all_options['genders'] ?? [];                 
    $fee_categories = $all_options['fee_categories'] ?? []; 
    
    $page_data_for_view = [
        'departments' => $departments, 
        'page_title' => $page_title,
        'ethnicities' => $ethnicities, 
        'occupations' => $occupations, 
        'marital_statuses_options' => $marital_statuses, 
        'gender_options' => $genders,
        'fee_categories' => $fee_categories 
    ];

    extract($page_data_for_view); 

    require_once __DIR__ . '/../views/receptionist/register_view.php';
}

/**
 * 处理患者信息查询 (通过身份证号) - 用于挂号登记。
 * @param PDO $pdo
 */
function reception_search_patient(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_card_number_search'])) {
        $id_card_number = trim($_POST['id_card_number_search']);
        
        unset($_SESSION['searched_patient_data']);
        unset($_SESSION['id_card_to_autofill_on_new']);
        unset($_SESSION['patient_search_message']);
        unset($_SESSION['form_input_data']); 

        if (empty($id_card_number)) {
            $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '请输入身份证号码进行查询。'];
        } elseif (function_exists('isValidChineseIdCard') && !isValidChineseIdCard($id_card_number)) {
            $_SESSION['patient_search_message'] = ['type' => 'error', 'text' => '输入的身份证号码格式或校验位不正确。'];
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
    $id_card_number_input = trim($_POST['id_card_number'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $date_of_birth_input = trim($_POST['date_of_birth'] ?? ''); // 获取出生日期输入
    // 年龄不再直接从表单获取，将通过出生日期计算
    $gender_input = $_POST['gender'] ?? '';
    $department_id_to_register = !empty($_POST['department_id_to_register']) ? (int)$_POST['department_id_to_register'] : null;
    $ethnicity = trim($_POST['ethnicity'] ?? '') ?: null; 
    $occupation = trim($_POST['occupation'] ?? '') ?: null; 
    $fee_category = trim($_POST['fee_category'] ?? '') ?: null; 

    $_SESSION['form_input_data'] = $_POST; 

    // 基础验证
    if (empty($name) || empty($gender_input) || $department_id_to_register === null || empty($fee_category) ) {
        $_SESSION['appointment_error_message'] = "患者姓名、性别、费用类别和挂号科室为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }

    $final_date_of_birth = null;
    $final_gender = $gender_input; // 默认使用用户选择的性别

    // 处理身份证号和出生日期
    if (!empty($id_card_number_input)) {
        if (function_exists('isValidChineseIdCard') && isValidChineseIdCard($id_card_number_input)) {
            if (function_exists('getBirthDateFromIdCard')) {
                $dob_from_id = getBirthDateFromIdCard($id_card_number_input);
                if ($dob_from_id) {
                    $final_date_of_birth = $dob_from_id;
                } else {
                    $_SESSION['appointment_error_message'] = "无法从身份证号码中正确解析出生日期。";
                    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
                    exit;
                }
            }
            if (function_exists('getGenderFromIdCard')) { // 从身份证获取性别并覆盖手动选择（如果需要）
                $gender_from_id = getGenderFromIdCard($id_card_number_input);
                if($gender_from_id) $final_gender = $gender_from_id;
            }
        } else {
            $_SESSION['appointment_error_message'] = "输入的身份证号码格式或校验位不正确。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
            exit;
        }
    } else { // 没有输入身份证号
        if (empty($date_of_birth_input)) {
            $_SESSION['appointment_error_message'] = "未提供身份证号时，出生日期为必填项。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
            exit;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_of_birth_input)) {
            $_SESSION['appointment_error_message'] = "出生日期格式无效，应为 YYYY-MM-DD。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
            exit;
        }
        $final_date_of_birth = $date_of_birth_input;
    }
    
    // 验证最终的出生日期
    if (empty($final_date_of_birth)) {
         $_SESSION['appointment_error_message'] = "未能确定有效的出生日期。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    // 年龄将由模型根据 $final_date_of_birth 计算

    // 获取所选科室的类型
    $selected_department_type = null;
    if ($department_id_to_register && function_exists('getDepartmentById')) {
        $dept_info = getDepartmentById($pdo, $department_id_to_register);
        if ($dept_info && isset($dept_info['type'])) {
            $selected_department_type = $dept_info['type'];
        } else { /* 错误处理已在之前版本添加 */ }
    } else { /* 错误处理已在之前版本添加 */ }

    // 如果是门诊科室，则身份证号必填 (如果上面身份证号为空且走到这里，说明逻辑有问题，但双重保险)
    if ($selected_department_type === 'outpatient' && empty($id_card_number_input)) {
        $_SESSION['appointment_error_message'] = "挂号门诊科室，患者身份证号码为必填项。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    // 如果身份证号为空，强制费用类别为自费
    if (empty($id_card_number_input)) {
        $fee_category = '自费';
    }


    // 检查重复挂号 (基于身份证号、科室、日期)
    if (!empty($id_card_number_input) && $department_id_to_register !== null) {
        if (function_exists('checkExistingAppointmentToday')) {
            $today_date = date('Y-m-d');
            if (checkExistingAppointmentToday($pdo, $id_card_number_input, $department_id_to_register, $today_date)) {
                $_SESSION['appointment_error_message'] = "该患者今日已在此科室挂号，请勿重复挂号。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
                exit;
            }
        }
    }

    $patientData = [
        'id_card_number' => $id_card_number_input ?: null, 
        'name' => $name, 
        'date_of_birth' => $final_date_of_birth, // 传递出生日期给模型
        // 'age' 字段将由模型根据 date_of_birth 计算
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
            // 更新现有患者
            if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
            updatePatient($pdo, $patient_id, $patientData); // 模型会根据 date_of_birth 更新 age
            $existing_patient_for_uid = getPatientById($pdo, $patient_id);
            $current_patient_uid = $existing_patient_for_uid['patient_uid'] ?? null;

            $stmt_lv = $pdo->prepare("UPDATE patients SET last_visit_date = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt_lv->execute([$patient_id]);
        } else { 
            // 创建新患者或更新通过身份证找到的患者
            $new_patient_id_from_create = null;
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
                    $new_patient_id_from_create = createPatient($pdo, $patientData);
                    if (!$new_patient_id_from_create) { throw new Exception("创建新患者失败。"); }
                    $patient_id = (int)$new_patient_id_from_create;
                    $newly_created_patient = getPatientById($pdo, $patient_id);
                    $current_patient_uid = $newly_created_patient['patient_uid'] ?? null;
                }
            } else {
                if (!function_exists('createPatient')) { throw new Exception("createPatient 函数未定义"); }
                $new_patient_id_from_create = createPatient($pdo, $patientData);
                if (!$new_patient_id_from_create) { throw new Exception("创建新患者失败。"); }
                $patient_id = (int)$new_patient_id_from_create;
                $newly_created_patient = getPatientById($pdo, $patient_id);
                $current_patient_uid = $newly_created_patient['patient_uid'] ?? null;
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
            $success_msg = "患者 " . htmlspecialchars($name) . " 挂号成功！";
            if ($current_patient_uid) {
                $success_msg .= " 患者ID: " . htmlspecialchars($current_patient_uid) . "。";
            }
            $success_msg .= " 门诊号: " . htmlspecialchars($new_appointment_details['full_outpatient_id']) . "。请提示患者等待缴费。";
            $_SESSION['appointment_success_message'] = $success_msg;
            
            $_SESSION['appointment_for_payment_confirmation'] = [
                'appointment_id' => $new_appointment_details['id'],
                'patient_name' => $name,
                'outpatient_id' => $new_appointment_details['full_outpatient_id'],
                'patient_uid' => $current_patient_uid 
            ];
            unset($_SESSION['form_input_data']); 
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
        if (function_exists('confirmAppointmentPayment') && confirmAppointmentPayment($pdo, $appointment_id)) {
            $_SESSION['appointment_success_message'] = "挂号单 (ID: " . htmlspecialchars($appointment_id) . ") 缴费已确认！患者可以就诊。";
            unset($_SESSION['appointment_for_payment_confirmation']); // 清除待确认信息
            
            // 新增：设置会话变量以触发打印
            $_SESSION['auto_print_receipt_id'] = $appointment_id;

        } else {
            $_SESSION['appointment_error_message'] = "确认缴费失败。可能已缴费或预约不存在。";
        }
    }
    // 重定向回挂号页面，JS将检查会话变量并触发打印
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
        if (function_exists('cancelAppointment') && cancelAppointment($pdo, $appointment_id)) { 
            $_SESSION['success_message'] = "挂号预约 ID " . htmlspecialchars($appointment_id) . " 已成功取消。";
        } else { 
            $_SESSION['error_message'] = "取消挂号失败。可能该预约状态不允许取消，或预约不存在。"; 
        }
    }
    // 重定向时保留之前的搜索参数
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments';
    if (isset($_POST['search_params_query'])) { // 假设 search_params_query 是一个包含原GET参数的json字符串
        $decoded_params = json_decode($_POST['search_params_query'], true);
        if (is_array($decoded_params) && !empty($decoded_params)) {
            $redirect_url .= '&' . http_build_query($decoded_params);
        }
    }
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
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
    header('Location: ' . $redirect_url); 
    exit;
}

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
        $found_by_outpatient_id = false;

        // 1. 优先尝试按门诊号查询预约 (getAppointmentByOutpatientId 应该返回患者信息)
        if (function_exists('getAppointmentByOutpatientId')) {
            $appointment_details = getAppointmentByOutpatientId($pdo, $search_term);
            if ($appointment_details) {
                $appointment_id_for_billing = $appointment_details['id'];
                $patient_info_for_billing = [
                    'id' => $appointment_details['patient_id'], // 患者表主键
                    'patient_uid' => $appointment_details['patient_uid'] ?? null,
                    'name' => $appointment_details['patient_name'],
                    'id_card_number' => $appointment_details['id_card_number'] ?? null,
                    'full_outpatient_id' => $appointment_details['full_outpatient_id']
                    // 其他需要的患者信息如 gender, age 如果 getAppointmentByOutpatientId 返回了，也可以加进来
                ];
                $found_by_outpatient_id = true;
            }
        }

        // 2. 如果按门诊号未找到，则尝试按其他方式查询患者，然后查找该患者的最近有效预约
        if (!$found_by_outpatient_id) {
            $patient_direct_data = null;
            if (function_exists('getPatientByPatientUid')) {
                $patient_by_uid = getPatientByPatientUid($pdo, $search_term);
                if ($patient_by_uid) {
                    $patient_direct_data = $patient_by_uid;
                }
            }
            
            if (!$patient_direct_data && function_exists('getPatientByIdCard')) {
                $patient_by_id_card = getPatientByIdCard($pdo, $search_term);
                if ($patient_by_id_card) {
                    $patient_direct_data = $patient_by_id_card;
                }
            }

            if ($patient_direct_data) {
                $patient_info_for_billing = $patient_direct_data; // 包含 patient_uid, name, id_card_number 等
                // 尝试获取此患者最近的有效就诊记录以进行缴费
                $stmt_last_appt = $pdo->prepare(
                    "SELECT id, full_outpatient_id 
                     FROM appointments 
                     WHERE patient_id = :patient_id 
                       AND status != 'cancelled' AND status != 'refunded' 
                       AND payment_status = 'pending' -- 优先找有待缴费项目的预约
                     ORDER BY created_at DESC LIMIT 1"
                );
                $stmt_last_appt->execute([':patient_id' => $patient_info_for_billing['id']]);
                $last_appt = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);

                if (!$last_appt) { // 如果没有待缴费的，就找最近一个未结束的
                    $stmt_last_appt = $pdo->prepare(
                        "SELECT id, full_outpatient_id 
                         FROM appointments 
                         WHERE patient_id = :patient_id 
                           AND status NOT IN ('consultation_completed', 'cancelled', 'refunded')
                         ORDER BY created_at DESC LIMIT 1"
                    );
                    $stmt_last_appt->execute([':patient_id' => $patient_info_for_billing['id']]);
                    $last_appt = $stmt_last_appt->fetch(PDO::FETCH_ASSOC);
                }

                if ($last_appt) {
                    $appointment_id_for_billing = $last_appt['id'];
                    // 补充门诊号到 patient_info_for_billing
                    $patient_info_for_billing['full_outpatient_id'] = $last_appt['full_outpatient_id'];
                } else {
                     // 找到了患者，但没有找到合适的预约记录进行缴费
                     // $appointment_id_for_billing 会保持为 null
                }
            }
        }
        
        // 获取待缴费项目 (只有当 $appointment_id_for_billing 有效时)
        if ($appointment_id_for_billing) {
            if (function_exists('getPendingBillableItemsForAppointment')) {
                $pending_items = getPendingBillableItemsForAppointment($pdo, $appointment_id_for_billing);
            } else { 
                $_SESSION['error_message'] = "系统错误：无法获取待缴费项目。";
                error_log("ReceptionController: getPendingBillableItemsForAppointment 函数未找到。");
            }
             if (empty($pending_items) && $patient_info_for_billing) { 
                $_SESSION['info_message'] = "患者 " . htmlspecialchars($patient_info_for_billing['name'] ?? '') . 
                                          (isset($patient_info_for_billing['patient_uid']) ? " (ID: " . htmlspecialchars($patient_info_for_billing['patient_uid']) . ")" : "") .
                                          " 当前就诊 (门诊号: " . htmlspecialchars($patient_info_for_billing['full_outpatient_id'] ?? 'N/A') .") 没有待缴费项目。";
            }
        } elseif (!empty($search_term) && !$patient_info_for_billing) { 
            $_SESSION['error_message'] = "未找到与 “" . htmlspecialchars($search_term) . "” 相关的患者信息或有效就诊记录。";
        } elseif (!empty($search_term) && $patient_info_for_billing && !$appointment_id_for_billing) {
             $_SESSION['info_message'] = "找到患者 “" . htmlspecialchars($patient_info_for_billing['name']) . "” (ID: ".htmlspecialchars($patient_info_for_billing['patient_uid'] ?? 'N/A').")，但未找到其有效的待缴费就诊记录。";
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
                } else { error_log("Controller: WARNING - Parsed item ID is not positive: {$item_id_parsed_int} for type '{$item_type_parsed}' from '{$value_string}'. Skipping.");}
            } else { error_log("Controller: WARNING - Parsed item ID string '{$item_id_parsed_str}' is not a digit for type '{$item_type_parsed}' from '{$value_string}'. Skipping.");}
        } else { error_log("Controller: Failed to parse value_string (no underscore found): '{$value_string}'."); }
    }

    if (empty($itemsToPay)) { 
        $_SESSION['error_message'] = "选择的支付项目无效或解析失败。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
        exit;
    }

    if (function_exists('markSelectedItemsAsPaid')) {
        if (markSelectedItemsAsPaid($pdo, $itemsToPay, $appointment_id)) {
            $_SESSION['success_message'] = "选中项目的收费已成功处理！";
            // 检查是否支付了挂号费，如果是，则清除用于在登记页显示“确认缴费”按钮的会话变量
            foreach($itemsToPay as $paid_item_detail) {
                if ($paid_item_detail['item_type'] === 'registration' && $paid_item_detail['item_ordered_id'] === $appointment_id) {
                    // 确认挂号费支付后，主预约的 payment_status 应该已经是 'paid'
                    // confirmAppointmentPayment 内部会处理状态，这里主要是清除会话
                    unset($_SESSION['appointment_for_payment_confirmation']);
                    break; 
                }
            }
        } else {
            $_SESSION['error_message'] = "收费处理失败，部分项目可能未成功更新状态。请查看日志。";
        }
    } else {
        $_SESSION['error_message'] = "系统错误：收费处理功能不可用。";
        error_log("ReceptionController: CRITICAL - markSelectedItemsAsPaid 函数未找到。");
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing&billing_search_term=' . urlencode($original_search_term));
    exit;
}
?>
