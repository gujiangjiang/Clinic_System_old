<?php
// 文件路径: app/controllers/ImagingTechnicianController.php
// 描述: 影像科模块的控制器 (版本2 - 实现状态筛选)

require_once __DIR__ . '/../models/Appointment.php'; 
require_once __DIR__ . '/../models/ImagingExamItem.php'; 
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示影像科工作台/待处理检查申请列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_dashboard(PDO $pdo): void {
    if (!user_has_role('radiology_technician')) { 
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "影像科工作台";
    
    // 获取状态筛选参数
    $current_status_filter = $_GET['status_filter'] ?? 'awaiting_exam'; // 默认显示等待检查的
    $statuses_to_fetch = [];

    switch ($current_status_filter) {
        case 'processing':
            $statuses_to_fetch = ['processing'];
            $page_title .= " - 检查中";
            break;
        case 'completed':
            $statuses_to_fetch = ['completed'];
            $page_title .= " - 今日已完成"; 
            // 注意：getImagingOrdersByStatus 可能需要按日期筛选，当前模型函数暂未实现日期筛选
            break;
        case 'awaiting_exam':
        default:
            $statuses_to_fetch = ['awaiting_exam'];
            $page_title .= " - 等待检查";
            $current_status_filter = 'awaiting_exam'; // 确保默认值正确
            break;
    }
    
    $pending_imaging_orders = [];
    if (function_exists('getImagingOrdersByStatus')) { 
        $pending_imaging_orders = getImagingOrdersByStatus($pdo, $statuses_to_fetch);
    } else {
        error_log("ImagingTechnicianController: CRITICAL - getImagingOrdersByStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载待处理检查单列表。";
    }

    require_once __DIR__ . '/../views/imaging_technician/dashboard_view.php';
}

/**
 * 更新检查申请单的状态。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_update_order_status_action(PDO $pdo): void {
    if (!user_has_role('radiology_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
        exit;
    }

    $ordered_imaging_exam_id = $_POST['ordered_imaging_exam_id'] ?? null;
    $new_status = $_POST['new_status'] ?? null;
    $current_user_id = get_current_user_id();
    $current_filter_for_redirect = $_POST['current_filter'] ?? 'awaiting_exam'; // 获取当前筛选状态用于重定向

    $allowed_statuses_to_set = ['processing', 'completed']; 

    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id) || 
        empty($new_status) || !in_array($new_status, $allowed_statuses_to_set)) {
        $_SESSION['error_message'] = "无效的请求参数。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard&status_filter=' . $current_filter_for_redirect);
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    if (function_exists('updateOrderedImagingExamStatus')) { 
        if (updateOrderedImagingExamStatus($pdo, $ordered_imaging_exam_id, $new_status, $current_user_id)) {
            $_SESSION['success_message'] = "检查单 (ID: {$ordered_imaging_exam_id}) 状态已更新为: " . htmlspecialchars($new_status);
        } else {
            $_SESSION['error_message'] = "更新检查单状态失败。可能状态不允许更改或记录不存在。";
        }
    } else {
        error_log("ImagingTechnicianController: CRITICAL - updateOrderedImagingExamStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法更新检查单状态。";
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard&status_filter=' . $current_filter_for_redirect);
    exit;
}

/**
 * 显示录入检查报告的表单/界面。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_enter_report_form(PDO $pdo): void {
    if (!user_has_role('radiology_technician')) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $ordered_imaging_exam_id = $_GET['ordered_imaging_exam_id'] ?? null;
    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id)) {
        $_SESSION['error_message'] = "无效的检查单ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    $imaging_order_details = null;
    if (function_exists('getOrderedImagingExamDetailsById')) { 
        $imaging_order_details = getOrderedImagingExamDetailsById($pdo, $ordered_imaging_exam_id);
    } else {
        error_log("ImagingTechnicianController: CRITICAL - getOrderedImagingExamDetailsById 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载检查单详情。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
        exit;
    }

    if (!$imaging_order_details) {
        $_SESSION['error_message'] = "找不到指定的检查单 (ID: {$ordered_imaging_exam_id})。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
        exit;
    }
    
    $can_edit_report = in_array($imaging_order_details['status'], ['processing', 'awaiting_exam', 'completed']);
    if (!$can_edit_report && $imaging_order_details['status'] !== 'completed') {
         $_SESSION['info_message'] = "检查单 (ID: {$ordered_imaging_exam_id}) 当前状态 ({$imaging_order_details['status']}) 不允许录入报告。";
    }

    $page_title = "录入检查报告 - " . htmlspecialchars($imaging_order_details['item_name']);
    require_once __DIR__ . '/../views/imaging_technician/enter_report_view.php'; 
}

/**
 * 处理提交检查报告的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_submit_report_action(PDO $pdo): void {
    if (!user_has_role('radiology_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) {
            $_SESSION['error_message'] = "非法操作。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
        } else {
            error_log("imaging_technician_submit_report_action: Headers already sent or invalid request method/role.");
            echo "操作失败，请重试。"; 
        }
        exit;
    }

    $ordered_imaging_exam_id = $_POST['ordered_imaging_exam_id'] ?? null;
    $report_text = trim($_POST['report_text'] ?? '');
    $current_user_id = get_current_user_id();

    $redirect_url_on_error = APP_BASE_URL . 'index.php?page=imaging_technician_dashboard';
    if (!empty($ordered_imaging_exam_id) && ctype_digit((string)$ordered_imaging_exam_id)) {
        $redirect_url_on_error = APP_BASE_URL . 'index.php?page=imaging_technician_enter_report&ordered_imaging_exam_id=' . $ordered_imaging_exam_id;
    }

    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id) || empty($report_text)) {
        if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) {
            $_SESSION['error_message'] = "无效的检查单ID或报告内容为空。";
            header('Location: ' . $redirect_url_on_error);
        } else {
            error_log("imaging_technician_submit_report_action: Invalid parameters and headers sent.");
            echo "提交数据无效。";
        }
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    $save_success = false;
    if (function_exists('saveImagingExamReport')) { 
        $save_success = saveImagingExamReport($pdo, $ordered_imaging_exam_id, $report_text, null, $current_user_id);
    } else {
        error_log("ImagingTechnicianController: CRITICAL - saveImagingExamReport 函数未找到。");
        if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) {
             $_SESSION['error_message'] = "系统错误：无法保存检查报告。";
        }
    }

    if (session_status() == PHP_SESSION_ACTIVE && !headers_sent()) {
        if ($save_success) {
            $_SESSION['success_message'] = "检查单 (ID: {$ordered_imaging_exam_id}) 报告已成功保存并标记为完成。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard'); 
        } else {
            if (!isset($_SESSION['error_message'])) { 
                 $_SESSION['error_message'] = "保存检查报告失败。";
            }
            header('Location: ' . $redirect_url_on_error); 
        }
    } else if (!$save_success) {
         error_log("imaging_technician_submit_report_action: Failed to save report and headers already sent.");
    }
    exit;
}
?>
