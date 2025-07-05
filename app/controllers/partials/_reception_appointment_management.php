<?php
// 文件路径: app/controllers/partials/_reception_appointment_management.php
// 描述: 包含挂号记录的查询、取消和退费功能。

// 修复: 明确包含 message_helper.php 以确保 set_success_message 等函数可用。
require_once __DIR__ . '/../../helpers/message_helper.php';

/**
 * 显示挂号记录列表页面 (查询功能)。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_appointment_list(PDO $pdo): void {
    $page_title = "挂号记录查询与管理";
    $search_date = $_GET['search_date'] ?? date('Y-m-d'); // 默认查询当天
    $search_query = trim($_GET['search_query'] ?? ''); // 获取搜索查询词
    $search_params = ['date' => $search_date, 'query' => $search_query]; // 用于回传给视图的搜索参数
    
    $appointments = []; // 初始化预约列表
    if (function_exists('searchAppointments')) {
        $appointments = searchAppointments($pdo, $search_date, $search_query); // 调用模型函数搜索预约
    } else {
        set_error_message("系统错误：无法执行挂号记录查询。");
        error_log("ReceptionController: searchAppointments 函数未找到。");
    }
    require_once __DIR__ . '/../../views/receptionist/appointment_list_view.php'; // 加载视图
}

/**
 * 处理取消挂号的请求。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_cancel_appointment_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_to_cancel'])) {
        $appointment_id = (int)$_POST['appointment_id_to_cancel'];

        $appointment_details = null;
        if (function_exists('getAppointmentDetailsByIdWithPatient')) {
             $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
        }
        $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

        if (function_exists('cancelAppointment') && cancelAppointment($pdo, $appointment_id)) {
            set_success_message("门诊号为 " . $display_identifier . " 的挂号已成功取消。");
        } else {
            set_error_message("取消门诊号为 " . $display_identifier . " 的挂号失败。可能该预约状态不允许取消，或预约不存在。");
        }
    }
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . 
                    (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
    header('Location: ' . $redirect_url);
    exit;
}

/**
 * 处理(整个挂号的)退费请求。
 * @param PDO $pdo PDO数据库连接对象。
 */
function reception_process_refund_action(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id_for_refund'])) {
        $appointment_id = (int)$_POST['appointment_id_for_refund'];
        $operator_id = get_current_user_id();

        if ($operator_id === null) {
            set_error_message("无法确定操作员身份，退费失败。");
        } else {
            $appointment_details = null;
            if (function_exists('getAppointmentDetailsByIdWithPatient')) {
                 $appointment_details = getAppointmentDetailsByIdWithPatient($pdo, $appointment_id);
            }
            $display_identifier = $appointment_details ? htmlspecialchars($appointment_details['full_outpatient_id']) : "ID " . htmlspecialchars($appointment_id);

            if (function_exists('processRefundForAppointment') && processRefundForAppointment($pdo, $appointment_id, $operator_id)) {
                set_success_message("门诊号为 " . $display_identifier . " 的挂号已成功办理退费。");
            } else {
                set_error_message("为门诊号 " . $display_identifier . " 办理退费失败。可能该预约不符合退费条件，或操作已执行。");
            }
        }
    }
    
    $redirect_url = APP_BASE_URL . 'index.php?page=reception_appointments' . 
                    (isset($_POST['search_params_query']) ? '&' . http_build_query(json_decode($_POST['search_params_query'], true)) : '');
    header('Location: ' . $redirect_url);
    exit;
}
