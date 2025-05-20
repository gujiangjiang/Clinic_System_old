<?php
// 文件路径: app/controllers/LabTechnicianController.php
// 描述: 检验科模块的控制器 (版本3 - 实现状态筛选)

require_once __DIR__ . '/../models/Appointment.php'; 
require_once __DIR__ . '/../models/LabTestItem.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示检验科工作台/待处理检验申请列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_dashboard(PDO $pdo): void {
    if (!user_has_role('lab_technician')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "检验科工作台";
    
    // 获取状态筛选参数
    $current_status_filter = $_GET['status_filter'] ?? 'awaiting_sample'; // 默认显示等待采样的
    $statuses_to_fetch = [];

    switch ($current_status_filter) {
        case 'sampled_and_processing':
            $statuses_to_fetch = ['sampled', 'processing'];
            $page_title .= " - 检验中";
            break;
        case 'completed':
            $statuses_to_fetch = ['completed'];
            $page_title .= " - 今日已完成"; // 注意：getLabOrdersByStatus 可能需要按日期筛选
            break;
        case 'awaiting_sample':
        default:
            $statuses_to_fetch = ['awaiting_sample'];
            $page_title .= " - 等待采样";
            $current_status_filter = 'awaiting_sample'; // 确保默认值正确
            break;
    }
    
    $pending_lab_orders = [];
    if (function_exists('getLabOrdersByStatus')) { 
        // 注意：getLabOrdersByStatus 模型函数需要能处理 $statuses_to_fetch 数组
        // 如果是 'completed'，可能还需要按日期（例如当天）筛选，这需要在模型函数中实现
        $pending_lab_orders = getLabOrdersByStatus($pdo, $statuses_to_fetch);
    } else {
        error_log("LabTechnicianController: CRITICAL - getLabOrdersByStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载待处理检验单列表。";
    }

    require_once __DIR__ . '/../views/lab_technician/dashboard_view.php';
}

/**
 * 更新检验申请单的状态。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_update_order_status_action(PDO $pdo): void {
    if (!user_has_role('lab_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard');
        exit;
    }

    $ordered_lab_test_id = $_POST['ordered_lab_test_id'] ?? null;
    $new_status = $_POST['new_status'] ?? null;
    $current_user_id = get_current_user_id();

    $allowed_statuses_to_set = ['sampled', 'processing', 'completed']; 

    if (empty($ordered_lab_test_id) || !ctype_digit((string)$ordered_lab_test_id) || 
        empty($new_status) || !in_array($new_status, $allowed_statuses_to_set)) {
        $_SESSION['error_message'] = "无效的请求参数。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard');
        exit;
    }
    $ordered_lab_test_id = (int)$ordered_lab_test_id;

    if (function_exists('updateOrderedLabTestStatus')) {
        if (updateOrderedLabTestStatus($pdo, $ordered_lab_test_id, $new_status, $current_user_id)) {
            $_SESSION['success_message'] = "检验单 (ID: {$ordered_lab_test_id}) 状态已更新为: " . htmlspecialchars($new_status);
        } else {
            $_SESSION['error_message'] = "更新检验单状态失败。可能状态不允许更改或记录不存在。";
        }
    } else {
        error_log("LabTechnicianController: CRITICAL - updateOrderedLabTestStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法更新检验单状态。";
    }
    // 重定向时保留之前的筛选条件
    $status_filter_redirect = $_POST['current_filter'] ?? 'awaiting_sample'; // 假设表单会提交当前筛选器
    header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard&status_filter=' . $status_filter_redirect);
    exit;
}

/**
 * 显示录入检验结果的表单/界面。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_enter_result_form(PDO $pdo): void {
    if (!user_has_role('lab_technician')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $ordered_lab_test_id = $_GET['ordered_lab_test_id'] ?? null;
    if (empty($ordered_lab_test_id) || !ctype_digit((string)$ordered_lab_test_id)) {
        $_SESSION['error_message'] = "无效的检验单ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard');
        exit;
    }
    $ordered_lab_test_id = (int)$ordered_lab_test_id;

    $lab_order_details = null;
    if (function_exists('getOrderedLabTestDetailsById')) { 
        $lab_order_details = getOrderedLabTestDetailsById($pdo, $ordered_lab_test_id);
    } else {
        error_log("LabTechnicianController: CRITICAL - getOrderedLabTestDetailsById 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载检验单详情。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard');
        exit;
    }

    if (!$lab_order_details) {
        $_SESSION['error_message'] = "找不到指定的检验单 (ID: {$ordered_lab_test_id})。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard');
        exit;
    }
    
    $can_edit_result = in_array($lab_order_details['status'], ['processing', 'sampled', 'completed']);
    if (!$can_edit_result && $lab_order_details['status'] !== 'completed') { 
         $_SESSION['info_message'] = "检验单 (ID: {$ordered_lab_test_id}) 当前状态 ({$lab_order_details['status']}) 不允许录入结果。";
    }

    $page_title = "录入检验结果 - " . htmlspecialchars($lab_order_details['item_name']);
    require_once __DIR__ . '/../views/lab_technician/enter_result_view.php'; 
}

/**
 * 处理提交检验结果的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_submit_result_action(PDO $pdo): void {
    if (!user_has_role('lab_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) { 
            $_SESSION['error_message'] = "非法操作。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard');
        } else {
            error_log("lab_technician_submit_result_action: Headers already sent or invalid request method/role.");
            echo "操作失败，请重试。"; 
        }
        exit;
    }

    $ordered_lab_test_id = $_POST['ordered_lab_test_id'] ?? null;
    $result_text = trim($_POST['result_text'] ?? '');
    $current_user_id = get_current_user_id();

    $redirect_url = APP_BASE_URL . 'index.php?page=lab_technician_dashboard'; // 默认重定向到工作台
    if (!empty($ordered_lab_test_id) && ctype_digit((string)$ordered_lab_test_id)) {
        // 如果有ID，失败时可以重定向回结果录入页
        $redirect_url_on_error = APP_BASE_URL . 'index.php?page=lab_technician_enter_result&ordered_lab_test_id=' . $ordered_lab_test_id;
    } else {
        $redirect_url_on_error = $redirect_url; // 如果ID无效，也回工作台
    }


    if (empty($ordered_lab_test_id) || !ctype_digit((string)$ordered_lab_test_id) || empty($result_text)) {
        if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) {
            $_SESSION['error_message'] = "无效的检验单ID或结果内容为空。";
            header('Location: ' . $redirect_url_on_error);
        } else {
            error_log("lab_technician_submit_result_action: Invalid parameters and headers sent.");
            echo "提交数据无效。";
        }
        exit;
    }
    $ordered_lab_test_id = (int)$ordered_lab_test_id;

    $save_success = false;
    if (function_exists('saveLabTestResult')) {
        $save_success = saveLabTestResult($pdo, $ordered_lab_test_id, $result_text, null, $current_user_id);
    } else {
        error_log("LabTechnicianController: CRITICAL - saveLabTestResult 函数未找到。");
        if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) {
             $_SESSION['error_message'] = "系统错误：无法保存检验结果。";
        }
    }

    if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) {
        if ($save_success) {
            $_SESSION['success_message'] = "检验单 (ID: {$ordered_lab_test_id}) 结果已成功保存并标记为完成。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard'); // 成功后重定向回工作台
        } else {
            if (!isset($_SESSION['error_message'])) { // 如果模型层没有设置具体错误
                 $_SESSION['error_message'] = "保存检验结果失败。";
            }
            header('Location: ' . $redirect_url_on_error); // 失败则重定向回结果录入页
        }
    } else if (!$save_success) {
         error_log("lab_technician_submit_result_action: Failed to save result and headers already sent.");
    }
    exit;
}
?>
