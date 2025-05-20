<?php
// 文件路径: app/controllers/LabTechnicianController.php
// 描述: 检验科模块的控制器 (版本5 - 为已完成检验结果实现只读和编辑模式)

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
    
    $current_status_filter = $_GET['status_filter'] ?? 'awaiting_sample'; 
    $statuses_to_fetch = [];

    switch ($current_status_filter) {
        case 'sampled_and_processing': 
            $statuses_to_fetch = ['sampled', 'processing'];
            $page_title .= " - 检验中";
            break;
        case 'completed':
            $statuses_to_fetch = ['completed'];
            $page_title .= " - 今日已完成"; 
            break;
        case 'awaiting_sample':
        default:
            $statuses_to_fetch = ['awaiting_sample'];
            $page_title .= " - 等待采样";
            $current_status_filter = 'awaiting_sample'; 
            break;
    }
    
    $pending_lab_orders = [];
    if (function_exists('getLabOrdersByStatus')) { 
        $pending_lab_orders = getLabOrdersByStatus($pdo, $statuses_to_fetch);
    } else {
        error_log("LabTechnicianController: CRITICAL - getLabOrdersByStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载待处理检验单列表。";
    }

    // 将 $current_status_filter 传递给视图，以便视图中的筛选按钮可以正确高亮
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
    $current_filter_for_redirect = $_POST['current_filter_on_submit'] ?? 'awaiting_sample'; // 从表单获取

    $allowed_statuses_to_set = ['sampled', 'processing', 'completed']; 

    if (empty($ordered_lab_test_id) || !ctype_digit((string)$ordered_lab_test_id) || 
        empty($new_status) || !in_array($new_status, $allowed_statuses_to_set)) {
        $_SESSION['error_message'] = "无效的请求参数。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard&status_filter=' . $current_filter_for_redirect);
        exit;
    }
    $ordered_lab_test_id = (int)$ordered_lab_test_id;

    $redirect_filter_after_update = $current_filter_for_redirect; 

    if (function_exists('updateOrderedLabTestStatus')) {
        if (updateOrderedLabTestStatus($pdo, $ordered_lab_test_id, $new_status, $current_user_id)) {
            $_SESSION['success_message'] = "检验单 (ID: {$ordered_lab_test_id}) 状态已更新为: " . htmlspecialchars($new_status);
            if ($new_status === 'sampled' || $new_status === 'processing') {
                $redirect_filter_after_update = 'sampled_and_processing';
            } elseif ($new_status === 'completed') {
                $redirect_filter_after_update = 'completed';
            }
        } else {
            $_SESSION['error_message'] = "更新检验单状态失败。可能状态不允许更改或记录不存在。";
        }
    } else {
        error_log("LabTechnicianController: CRITICAL - updateOrderedLabTestStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法更新检验单状态。";
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard&status_filter=' . $redirect_filter_after_update);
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
    
    // 允许录入/修改结果的状态：'sampled', 'processing', 或 'completed' (如果明确要求编辑)
    $can_edit_result_based_on_status = in_array($lab_order_details['status'], ['processing', 'sampled']);
    $is_completed = ($lab_order_details['status'] === 'completed');
    $edit_mode_requested = isset($_GET['edit']) && $_GET['edit'] === 'true';

    $is_readonly_mode = $is_completed && !$edit_mode_requested;
    // 实际是否可编辑，取决于是否是可编辑状态，或者是否是已完成但请求了编辑模式
    $can_really_edit = $can_edit_result_based_on_status || ($is_completed && $edit_mode_requested);


    if (!$can_really_edit && !$is_readonly_mode) { 
         $_SESSION['info_message'] = "检验单 (ID: {$ordered_lab_test_id}) 当前状态 ({$lab_order_details['status']}) 不允许操作。";
    }

    $page_title = ($is_readonly_mode) ? "查看检验结果 - " : "录入/修改检验结果 - ";
    $page_title .= htmlspecialchars($lab_order_details['item_name']);
    
    // 将 $is_readonly_mode 和 $can_really_edit (重命名为 $allow_form_submission) 传递给视图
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

    $redirect_url_on_error = APP_BASE_URL . 'index.php?page=lab_technician_dashboard';
    if (!empty($ordered_lab_test_id) && ctype_digit((string)$ordered_lab_test_id)) {
        $redirect_url_on_error = APP_BASE_URL . 'index.php?page=lab_technician_enter_result&ordered_lab_test_id=' . $ordered_lab_test_id;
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

    // 在保存前，再次检查状态是否允许保存 (防止在加载表单后，状态被其他途径改变)
    $current_order_details = null;
    if(function_exists('getOrderedLabTestDetailsById')){
        $current_order_details = getOrderedLabTestDetailsById($pdo, $ordered_lab_test_id);
    }
    if (!$current_order_details || !in_array($current_order_details['status'], ['sampled', 'processing', 'completed'])) {
        $_SESSION['error_message'] = "检验单状态已改变，无法保存结果。请刷新后重试。";
        header('Location: ' . $redirect_url_on_error);
        exit;
    }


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
            header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_dashboard&status_filter=completed'); 
        } else {
            if (!isset($_SESSION['error_message'])) { 
                 $_SESSION['error_message'] = "保存检验结果失败。";
            }
            header('Location: ' . $redirect_url_on_error); 
        }
    } else if (!$save_success) {
         error_log("lab_technician_submit_result_action: Failed to save result and headers already sent.");
    }
    exit;
}
?>
