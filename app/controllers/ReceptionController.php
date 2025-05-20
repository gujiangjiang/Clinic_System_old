<?php
// 文件路径: app/controllers/ReceptionController.php
// 描述: 挂号收费模块的控制器

require_once __DIR__ . '/../models/Patient.php';
require_once __DIR__ . '/../models/Department.php'; // 需要科室列表进行挂号
require_once __DIR__ . '/../models/Appointment.php'; // 用于处理挂号逻辑
require_once __DIR__ . '/../helpers/auth_helper.php'; // 用于获取当前操作员ID

/**
 * 显示挂号收费主页面 (患者登记/查询表单)。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_register_form(PDO $pdo): void {
    $page_title = "患者挂号登记";
    
    // 获取所有激活的科室用于挂号选择
    // 确保 Department.php 模型及其函数已定义并可用
    if (function_exists('getAllDepartments')) {
        $departments = getAllDepartments($pdo, true); // true 表示只获取激活的科室
    } else {
        $departments = [];
        $_SESSION['error_message'] = "无法加载科室列表，请联系管理员。";
        error_log("ReceptionController: getAllDepartments 函数未找到。");
    }
    
    // 检查是否有通过 AJAX 或表单提交传递过来的患者信息 (用于查询后显示)
    $patient_data = $_SESSION['searched_patient_data'] ?? null;
    $search_message = $_SESSION['patient_search_message'] ?? null;
    unset($_SESSION['searched_patient_data'], $_SESSION['patient_search_message']);

    // 检查是否有挂号成功或失败的消息
    $appointment_success_message = $_SESSION['appointment_success_message'] ?? null;
    $appointment_error_message = $_SESSION['appointment_error_message'] ?? null;
    unset($_SESSION['appointment_success_message'], $_SESSION['appointment_error_message']);

    require_once __DIR__ . '/../views/receptionist/register_view.php';
}

/**
 * 处理患者信息查询 (通过身份证号)。
 * 通常这个功能会通过 AJAX 实现以获得更好的用户体验，
 * 但这里我们先用表单提交和页面刷新的方式。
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
                    // 可以考虑清空表单中的其他字段，或者让前端JS处理
                }
            }
        }
    }
    // 重定向回登记表单页面以显示结果或消息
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

    // 从表单获取数据
    $patient_id = !empty($_POST['patient_id']) ? (int)$_POST['patient_id'] : null; // 如果是老患者，会有ID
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

    // 基本验证
    if (empty($name) || $age === null || empty($gender) || $department_id_to_register === null) {
        $_SESSION['appointment_error_message'] = "患者姓名、年龄、性别和挂号科室为必填项。";
        // 保留用户输入以便回填 (如果表单支持)
        $_SESSION['form_input_data'] = $_POST; 
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }
    if ($age <= 0 || $age > 150) { // 简单年龄校验
        $_SESSION['appointment_error_message'] = "请输入有效的年龄。";
        $_SESSION['form_input_data'] = $_POST;
        header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register');
        exit;
    }

    // 准备患者数据
    $patientData = [
        'id_card_number' => $id_card_number ?: null, // 如果为空则存NULL
        'name' => $name,
        'age' => $age,
        'gender' => $gender,
        'address' => $address ?: null,
        'marital_status' => $marital_status ?: null,
        'phone_number' => $phone_number ?: null,
        'occupation' => $occupation ?: null,
        'work_unit' => $work_unit ?: null,
    ];

    $pdo->beginTransaction();
    try {
        if ($patient_id) { // 老患者，更新信息
            if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
            updatePatient($pdo, $patient_id, $patientData);
            // 更新 last_visit_date (可以在 updatePatient 模型中处理，或在这里单独更新)
            $stmt_lv = $pdo->prepare("UPDATE patients SET last_visit_date = CURRENT_TIMESTAMP WHERE id = ?");
            $stmt_lv->execute([$patient_id]);

        } else { // 新患者，创建记录
            // 再次检查身份证号是否已存在，以防用户跳过查询直接提交
            if (!empty($id_card_number)) {
                if (!function_exists('getPatientByIdCard')) { throw new Exception("getPatientByIdCard 函数未定义"); }
                $existing_patient = getPatientByIdCard($pdo, $id_card_number);
                if ($existing_patient) {
                    $patient_id = $existing_patient['id']; // 使用已存在的患者ID
                    if (!function_exists('updatePatient')) { throw new Exception("updatePatient 函数未定义"); }
                    updatePatient($pdo, $patient_id, $patientData); // 更新信息
                }
            }
            if (!$patient_id) { // 如果仍然没有 patient_id (即真的是新患者或无身份证号的新患者)
                if (!function_exists('createPatient')) { throw new Exception("createPatient 函数未定义"); }
                $patient_id = createPatient($pdo, $patientData);
                if (!$patient_id) {
                    throw new Exception("创建新患者失败。");
                }
            }
        }

        // 患者信息处理完毕，现在创建挂号记录
        if (!function_exists('createAppointment')) { throw new Exception("createAppointment 函数未定义"); }
        
        $appointmentData = [
            'patient_id' => $patient_id,
            'department_id' => $department_id_to_register,
            'registered_by_user_id' => get_current_user_id() ?? 0, // 获取当前登录的收费员ID
            // 门诊号生成逻辑在 createAppointment 模型函数内部处理
        ];

        $new_appointment = createAppointment($pdo, $appointmentData); // 此函数应返回包含完整门诊号的预约信息或仅门诊号

        if ($new_appointment && isset($new_appointment['full_outpatient_id'])) {
            $pdo->commit();
            $_SESSION['appointment_success_message'] = "患者 " . htmlspecialchars($name) . " 挂号成功！门诊号: " . htmlspecialchars($new_appointment['full_outpatient_id']) . "。请提示患者等待缴费。";
            // 清除可能存在的旧查询数据
            unset($_SESSION['searched_patient_data']); 
            unset($_SESSION['form_input_data']);
        } else {
            throw new Exception("创建挂号记录失败或未能返回门诊号。");
        }

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("挂号处理失败: " . $e->getMessage());
        $_SESSION['appointment_error_message'] = "挂号处理失败：" . $e->getMessage();
        $_SESSION['form_input_data'] = $_POST; // 保留输入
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
            error_log("ReceptionController: confirmAppointmentPayment 函数未找到。");
        } else {
            if (confirmAppointmentPayment($pdo, $appointment_id)) {
                $_SESSION['appointment_success_message'] = "预约ID " . htmlspecialchars($appointment_id) . " 缴费已确认！患者可以就诊。";
            } else {
                $_SESSION['appointment_error_message'] = "确认缴费失败，请重试或检查预约ID。";
            }
        }
    }
    // 通常这个操作后会刷新挂号管理列表或当前患者状态
    // 这里我们简单重定向回主登记页面，消息会显示
    header('Location: ' . APP_BASE_URL . 'index.php?page=reception_register'); // 或者 reception_manage 页面
    exit;
}

?>
