<?php
// 文件路径: app/controllers/ImagingTechnicianController.php
// 描述: 影像科模块的控制器 (版本4 - 全面优化消息提示为单号显示)

require_once __DIR__ . '/../models/Appointment.php'; 
require_once __DIR__ . '/../models/ImagingExamItem.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';
// [新增] 引入Dashboard模型
require_once __DIR__ . '/../models/Dashboard.php';

/**
 * [新增] 显示影像科仪表盘。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_dashboard(PDO $pdo): void {
    if (!user_has_role('radiology_technician')) { 
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "影像科仪表盘";
    $welcome_message = "欢迎回来，" . htmlspecialchars($_SESSION['full_name'] ?? '影像技师') . "！";

    $dashboardModel = new DashboardModel($pdo);
    $imaging_stats = $dashboardModel->getImagingTechDashboardStats();

    $dashboard_cards = [
        [
            'title' => '待检查人次',
            'main_number' => $imaging_stats['pending_patients'] ?? 0,
            'sub_stats' => []
        ],
        [
            'title' => '今日已检查人次',
            'main_number' => $imaging_stats['completed_patients'] ?? 0,
            'sub_stats' => []
        ],
        [
            'title' => '今日检查费用合计 (元)',
            'main_number' => number_format($imaging_stats['total_revenue'] ?? 0, 2),
            'sub_stats' => []
        ]
    ];
    
    require_once __DIR__ . '/../views/dashboard/general_dashboard_view.php';
}

/**
 * [重命名] 显示影像科工作台/待处理检查申请列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_workstation(PDO $pdo): void {
    if (!user_has_role('radiology_technician')) { 
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "影像科工作台";
    
    $current_status_filter = $_GET['status_filter'] ?? 'awaiting_exam'; 
    $statuses_to_fetch = [];

    switch ($current_status_filter) {
        case 'processing':
            $statuses_to_fetch = ['processing'];
            $page_title .= " - 检查中";
            break;
        case 'completed':
            $statuses_to_fetch = ['completed'];
            $page_title .= " - 今日已完成"; 
            break;
        case 'awaiting_exam':
        default:
            $statuses_to_fetch = ['awaiting_exam'];
            $page_title .= " - 等待检查";
            $current_status_filter = 'awaiting_exam'; 
            break;
    }
    
    $pending_imaging_orders = getImagingOrdersByStatus($pdo, $statuses_to_fetch);

    require_once __DIR__ . '/../views/imaging_technician/dashboard_view.php';
}

/**
 * 更新检查申请单的状态。
 * [已修改] 更新了成功提示信息，以显示检查单号。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_update_order_status_action(PDO $pdo): void {
    if (!user_has_role('radiology_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation');
        exit;
    }

    $ordered_imaging_exam_id = $_POST['ordered_imaging_exam_id'] ?? null;
    $new_status = $_POST['new_status'] ?? null;
    $current_user_id = get_current_user_id();
    $current_filter_for_redirect = $_POST['current_filter_on_submit'] ?? 'awaiting_exam';

    $allowed_statuses_to_set = ['processing', 'completed']; 

    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id) || 
        empty($new_status) || !in_array($new_status, $allowed_statuses_to_set)) {
        set_error_message("无效的请求参数。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation&status_filter=' . $current_filter_for_redirect);
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    $redirect_filter_after_update = $current_filter_for_redirect;

    if (function_exists('updateOrderedImagingExamStatus')) { 
        $item_details = function_exists('getOrderedImagingExamDetailsById') ? getOrderedImagingExamDetailsById($pdo, $ordered_imaging_exam_id) : null;
        $display_identifier = ($item_details && !empty($item_details['order_no'])) 
            ? "检查单号: " . htmlspecialchars($item_details['order_no']) 
            : "ID: {$ordered_imaging_exam_id}";

        if (updateOrderedImagingExamStatus($pdo, $ordered_imaging_exam_id, $new_status, $current_user_id)) {
            set_success_message("检查单 (" . $display_identifier . ") 状态已更新。");
            if ($new_status === 'processing') {
                $redirect_filter_after_update = 'processing';
            } elseif ($new_status === 'completed') {
                $redirect_filter_after_update = 'completed';
            }
        } else {
            set_error_message("更新检查单 (" . $display_identifier . ") 状态失败。可能状态不允许更改或记录不存在。");
        }
    } else {
        set_error_message("系统错误：无法更新检查单状态。");
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation&status_filter=' . $redirect_filter_after_update);
    exit;
}

/**
 * 显示录入检查报告的表单/界面。
 * [已修改] 优化了错误和提示信息，以显示检查单号。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_enter_report_form(PDO $pdo): void {
    if (!user_has_role('radiology_technician')) {
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit;
    }

    $ordered_imaging_exam_id = $_GET['ordered_imaging_exam_id'] ?? null;
    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id)) {
        set_error_message("无效的检查单ID。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation');
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    $imaging_order_details = null;
    if (function_exists('getOrderedImagingExamDetailsById')) { 
        $imaging_order_details = getOrderedImagingExamDetailsById($pdo, $ordered_imaging_exam_id);
    } else {
        set_error_message("系统错误：无法加载检查单详情。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation');
        exit;
    }
    
    $display_identifier = ($imaging_order_details && !empty($imaging_order_details['order_no'])) 
        ? "检查单号: " . htmlspecialchars($imaging_order_details['order_no']) 
        : "ID: {$ordered_imaging_exam_id}";

    if (!$imaging_order_details) {
        set_error_message("找不到指定的检查单 (" . $display_identifier . ")。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation');
        exit;
    }
    
    $can_edit_report = in_array($imaging_order_details['status'], ['processing', 'awaiting_exam', 'completed']);
    $is_completed = ($imaging_order_details['status'] === 'completed');
    $edit_mode_requested = isset($_GET['edit']) && $_GET['edit'] === 'true';

    $is_readonly_mode = $is_completed && !$edit_mode_requested;
    $allow_form_submission = $can_edit_report && !$is_readonly_mode;

    if (!$allow_form_submission && !$is_readonly_mode) { 
         set_info_message("检查单 (" . $display_identifier . ") 当前状态 (" . htmlspecialchars($imaging_order_details['status']) . ") 不允许操作。");
    }

    $page_title = ($is_readonly_mode) ? "查看检查报告 - " : "录入/修改检查报告 - ";
    $page_title .= htmlspecialchars($imaging_order_details['item_name']);
    
    require_once __DIR__ . '/../views/imaging_technician/enter_report_view.php'; 
}

/**
 * 处理提交检查报告的请求。
 * [已修改] 更新了成功提示信息，以显示检查单号。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_submit_report_action(PDO $pdo): void {
    if (!user_has_role('radiology_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation');
        exit;
    }

    $ordered_imaging_exam_id = $_POST['ordered_imaging_exam_id'] ?? null;
    $report_text = trim($_POST['report_text'] ?? '');
    $current_user_id = get_current_user_id();

    $redirect_url_on_error = APP_BASE_URL . 'index.php?page=imaging_technician_workstation';
    if (!empty($ordered_imaging_exam_id) && ctype_digit((string)$ordered_imaging_exam_id)) {
        $redirect_url_on_error = APP_BASE_URL . 'index.php?page=imaging_technician_enter_report&ordered_imaging_exam_id=' . $ordered_imaging_exam_id;
    }

    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id) || empty($report_text)) {
        set_error_message("无效的检查单ID或报告内容为空。");
        header('Location: ' . $redirect_url_on_error);
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    $current_order_details = function_exists('getOrderedImagingExamDetailsById') ? getOrderedImagingExamDetailsById($pdo, $ordered_imaging_exam_id) : null;
    $display_identifier = ($current_order_details && !empty($current_order_details['order_no'])) 
        ? "检查单号: " . htmlspecialchars($current_order_details['order_no']) 
        : "ID: {$ordered_imaging_exam_id}";
    
    $allowed_statuses_to_save = ['awaiting_exam', 'processing', 'completed'];
    if (!$current_order_details || !in_array($current_order_details['status'], $allowed_statuses_to_save)) {
        set_error_message("检查单 (" . $display_identifier . ") 状态已改变，无法保存报告。请刷新后重试。");
        header('Location: ' . $redirect_url_on_error);
        exit;
    }

    $save_success = false;
    if (function_exists('saveImagingExamReport')) { 
        $save_success = saveImagingExamReport($pdo, $ordered_imaging_exam_id, $report_text, null, $current_user_id);
    } else {
        set_error_message("系统错误：无法保存检查报告。");
    }

    if ($save_success) {
        set_success_message("检查单 (" . $display_identifier . ") 报告已成功保存并标记为完成。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_workstation&status_filter=completed'); 
    } else {
        if (!is_message_set('error')) { // 使用消息助手判断，而不是直接访问 $_SESSION
             set_error_message("保存检查报告 (" . $display_identifier . ") 失败。");
        }
        header('Location: ' . $redirect_url_on_error); 
    }
    exit;
}
?>
