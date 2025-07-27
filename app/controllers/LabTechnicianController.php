<?php
// 文件路径: app/controllers/LabTechnicianController.php
// 描述: 检验科模块的控制器 (版本6 - 全面优化消息提示为单号显示)

require_once __DIR__ . '/../models/Appointment.php'; 
require_once __DIR__ . '/../models/LabTestItem.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';
// [新增] 引入Dashboard模型
require_once __DIR__ . '/../models/Dashboard.php';

/**
 * [新增] 显示检验科仪表盘。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_dashboard(PDO $pdo): void {
    if (!user_has_role('lab_technician')) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "检验科仪表盘";
    $welcome_message = "欢迎回来，" . htmlspecialchars($_SESSION['full_name'] ?? '检验技师') . "！";

    $dashboardModel = new DashboardModel($pdo);
    $lab_stats = $dashboardModel->getLabTechDashboardStats();

    $dashboard_cards = [
        [
            'title' => '待检验人次',
            'main_number' => $lab_stats['pending_patients'] ?? 0,
            'sub_stats' => []
        ],
        [
            'title' => '今日已检验人次',
            'main_number' => $lab_stats['completed_patients'] ?? 0,
            'sub_stats' => []
        ],
        [
            'title' => '今日检验费用合计 (元)',
            'main_number' => number_format($lab_stats['total_revenue'] ?? 0, 2),
            'sub_stats' => []
        ]
    ];
    
    require_once __DIR__ . '/../views/dashboard/general_dashboard_view.php';
}
/**
 * [重命名] 显示检验科工作台/待处理检验申请列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_workstation(PDO $pdo): void {
    if (!user_has_role('lab_technician')) {
        set_error_message("您没有权限访问此页面。");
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
    
    $pending_lab_orders = getLabOrdersByStatus($pdo, $statuses_to_fetch);

    require_once __DIR__ . '/../views/lab_technician/dashboard_view.php';
}

/**
 * 更新检验申请单的状态。
 * [已修改] 更新了成功提示信息，以显示检验单号。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_update_order_status_action(PDO $pdo): void {
    if (!user_has_role('lab_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation');
        exit;
    }

    $ordered_lab_test_id = $_POST['ordered_lab_test_id'] ?? null;
    $new_status = $_POST['new_status'] ?? null;
    $current_user_id = get_current_user_id();
    $current_filter_for_redirect = $_POST['current_filter_on_submit'] ?? 'awaiting_sample';

    $allowed_statuses_to_set = ['sampled', 'processing', 'completed']; 

    if (empty($ordered_lab_test_id) || !ctype_digit((string)$ordered_lab_test_id) || 
        empty($new_status) || !in_array($new_status, $allowed_statuses_to_set)) {
        set_error_message("无效的请求参数。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation&status_filter=' . $current_filter_for_redirect);
        exit;
    }
    $ordered_lab_test_id = (int)$ordered_lab_test_id;

    $redirect_filter_after_update = $current_filter_for_redirect; 

    if (function_exists('updateOrderedLabTestStatus')) {
        // [新增] 在更新前获取详情以获得单号
        $item_details = function_exists('getOrderedLabTestDetailsById') ? getOrderedLabTestDetailsById($pdo, $ordered_lab_test_id) : null;
        $display_identifier = ($item_details && !empty($item_details['order_no'])) 
            ? "检验单号: " . htmlspecialchars($item_details['order_no']) 
            : "ID: {$ordered_lab_test_id}";

        if (updateOrderedLabTestStatus($pdo, $ordered_lab_test_id, $new_status, $current_user_id)) {
            // [修改] 使用新的标识符显示成功消息
            set_success_message("检验单 (" . $display_identifier . ") 状态已更新。");
            if ($new_status === 'sampled' || $new_status === 'processing') {
                $redirect_filter_after_update = 'sampled_and_processing';
            } elseif ($new_status === 'completed') {
                $redirect_filter_after_update = 'completed';
            }
        } else {
            set_error_message("更新检验单 (" . $display_identifier . ") 状态失败。可能状态不允许更改或记录不存在。");
        }
    } else {
        set_error_message("系统错误：无法更新检验单状态。");
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation&status_filter=' . $redirect_filter_after_update);
    exit;
}

/**
 * 显示录入检验结果的表单/界面。
 * [已修改] 优化了错误和提示信息，以显示检验单号。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_enter_result_form(PDO $pdo): void {
    if (!user_has_role('lab_technician')) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit;
    }

    $ordered_lab_test_id = $_GET['ordered_lab_test_id'] ?? null;
    if (empty($ordered_lab_test_id) || !ctype_digit((string)$ordered_lab_test_id)) {
        set_error_message("无效的检验单ID。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation');
        exit;
    }
    $ordered_lab_test_id = (int)$ordered_lab_test_id;

    $lab_order_details = null;
    if (function_exists('getOrderedLabTestDetailsById')) { 
        $lab_order_details = getOrderedLabTestDetailsById($pdo, $ordered_lab_test_id);
    } else {
        set_error_message("系统错误：无法加载检验单详情。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation');
        exit;
    }
    
    // [新增] 创建显示标识符
    $display_identifier = ($lab_order_details && !empty($lab_order_details['order_no'])) 
        ? "检验单号: " . htmlspecialchars($lab_order_details['order_no']) 
        : "ID: {$ordered_lab_test_id}";

    if (!$lab_order_details) {
        set_error_message("找不到指定的检验单 (" . $display_identifier . ")。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation');
        exit;
    }
    
    $can_edit_result_based_on_status = in_array($lab_order_details['status'], ['processing', 'sampled']);
    $is_completed = ($lab_order_details['status'] === 'completed');
    $edit_mode_requested = isset($_GET['edit']) && $_GET['edit'] === 'true';

    $is_readonly_mode = $is_completed && !$edit_mode_requested;
    $can_really_edit = $can_edit_result_based_on_status || ($is_completed && $edit_mode_requested);

    if (!$can_really_edit && !$is_readonly_mode) { 
         // [修改] 使用新的标识符显示提示消息
         set_info_message("检验单 (" . $display_identifier . ") 当前状态 (" . htmlspecialchars($lab_order_details['status']) . ") 不允许操作。");
    }

    $page_title = ($is_readonly_mode) ? "查看检验结果 - " : "录入/修改检验结果 - ";
    $page_title .= htmlspecialchars($lab_order_details['item_name']);
    
    require_once __DIR__ . '/../views/lab_technician/enter_result_view.php'; 
}

/**
 * 处理提交检验结果的请求。
 * [已修改] 更新了成功提示信息，以显示检验单号。
 * @param PDO $pdo PDO数据库连接对象
 */
function lab_technician_submit_result_action(PDO $pdo): void {
    if (!user_has_role('lab_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation');
        exit;
    }

    $ordered_lab_test_id = $_POST['ordered_lab_test_id'] ?? null;
    $result_text = trim($_POST['result_text'] ?? '');
    $current_user_id = get_current_user_id();

    $redirect_url_on_error = APP_BASE_URL . 'index.php?page=lab_technician_workstation';
    if (!empty($ordered_lab_test_id) && ctype_digit((string)$ordered_lab_test_id)) {
        $redirect_url_on_error = APP_BASE_URL . 'index.php?page=lab_technician_enter_result&ordered_lab_test_id=' . $ordered_lab_test_id;
    }

    if (empty($ordered_lab_test_id) || !ctype_digit((string)$ordered_lab_test_id) || empty($result_text)) {
        set_error_message("无效的检验单ID或结果内容为空。");
        header('Location: ' . $redirect_url_on_error);
        exit;
    }
    $ordered_lab_test_id = (int)$ordered_lab_test_id;

    $current_order_details = null;
    if(function_exists('getOrderedLabTestDetailsById')){
        $current_order_details = getOrderedLabTestDetailsById($pdo, $ordered_lab_test_id);
    }
    
    // [新增] 创建显示标识符
    $display_identifier = ($current_order_details && !empty($current_order_details['order_no'])) 
        ? "检验单号: " . htmlspecialchars($current_order_details['order_no']) 
        : "ID: {$ordered_lab_test_id}";

    if (!$current_order_details || !in_array($current_order_details['status'], ['sampled', 'processing', 'completed'])) {
        set_error_message("检验单 (" . $display_identifier . ") 状态已改变，无法保存结果。请刷新后重试。");
        header('Location: ' . $redirect_url_on_error);
        exit;
    }

    $save_success = false;
    if (function_exists('saveLabTestResult')) {
        $save_success = saveLabTestResult($pdo, $ordered_lab_test_id, $result_text, null, $current_user_id);
    } else {
        set_error_message("系统错误：无法保存检验结果。");
    }

    if ($save_success) {
        // [修改] 使用新的标识符显示成功消息
        set_success_message("检验单 (" . $display_identifier . ") 结果已成功保存并标记为完成。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=lab_technician_workstation&status_filter=completed'); 
    } else {
        if (!is_message_set('error')) {  // 使用新函数，而不是直接访问 $_SESSION
             set_error_message("保存检验结果 (" . $display_identifier . ") 失败。");
        }
        header('Location: ' . $redirect_url_on_error); 
    }
    exit;
}
?>
