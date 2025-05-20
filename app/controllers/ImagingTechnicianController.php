<?php
// 文件路径: app/controllers/ImagingTechnicianController.php
// 描述: 影像科模块的控制器

require_once __DIR__ . '/../models/Appointment.php'; // 需要使用 Appointment 模型中的函数来获取和更新检查单状态
require_once __DIR__ . '/../models/ImagingExamItem.php'; // 可能需要获取检查项目详情
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示影像科工作台/待处理检查申请列表。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_dashboard(PDO $pdo): void {
    if (!user_has_role('radiology_technician')) { // 假设影像技师的角色是 'radiology_technician'
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }

    $page_title = "影像科工作台 - 待处理申请";
    
    $pending_imaging_orders = [];
    // 我们需要在 Appointment.php 或新的 OrderedImagingExam.php 模型中创建一个函数来获取这些
    if (function_exists('getImagingOrdersByStatus')) { // 假设模型中有此函数
        $statuses_to_fetch = ['awaiting_exam', 'processing']; // 等待检查, 检查中
        $pending_imaging_orders = getImagingOrdersByStatus($pdo, $statuses_to_fetch);
    } else {
        error_log("ImagingTechnicianController: CRITICAL - getImagingOrdersByStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法加载待处理检查单列表。";
    }

    require_once __DIR__ . '/../views/imaging_technician/dashboard_view.php'; // 需要创建此视图
}

/**
 * 更新检查申请单的状态 (例如：从等待检查到检查中)。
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

    // 影像技师可以设置的状态：'processing', 'completed'
    $allowed_statuses_to_set = ['processing', 'completed']; 

    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id) || 
        empty($new_status) || !in_array($new_status, $allowed_statuses_to_set)) {
        $_SESSION['error_message'] = "无效的请求参数。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    // 调用模型函数更新状态
    if (function_exists('updateOrderedImagingExamStatus')) { // 假设模型中有此函数
        if (updateOrderedImagingExamStatus($pdo, $ordered_imaging_exam_id, $new_status, $current_user_id)) {
            $_SESSION['success_message'] = "检查单 (ID: {$ordered_imaging_exam_id}) 状态已更新为: " . htmlspecialchars($new_status);
        } else {
            $_SESSION['error_message'] = "更新检查单状态失败。可能状态不允许更改或记录不存在。";
        }
    } else {
        error_log("ImagingTechnicianController: CRITICAL - updateOrderedImagingExamStatus 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法更新检查单状态。";
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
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
    if (function_exists('getOrderedImagingExamDetailsById')) { // 假设模型中有此函数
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
    
    // 只允许为 'processing' (或 'awaiting_exam' 如果跳过“开始检查”步骤) 状态的订单录入报告
    $can_edit_report = in_array($imaging_order_details['status'], ['processing', 'awaiting_exam', 'completed']);
    if (!$can_edit_report && $imaging_order_details['status'] !== 'completed') {
         $_SESSION['info_message'] = "检查单 (ID: {$ordered_imaging_exam_id}) 当前状态 ({$imaging_order_details['status']}) 不允许录入报告。";
    }

    $page_title = "录入检查报告 - " . htmlspecialchars($imaging_order_details['item_name']);
    require_once __DIR__ . '/../views/imaging_technician/enter_report_view.php'; // 需要创建此视图
}

/**
 * 处理提交检查报告的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function imaging_technician_submit_report_action(PDO $pdo): void {
    if (!user_has_role('radiology_technician') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $_SESSION['error_message'] = "非法操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard');
        exit;
    }

    $ordered_imaging_exam_id = $_POST['ordered_imaging_exam_id'] ?? null;
    $report_text = trim($_POST['report_text'] ?? '');
    // 后续可以添加附件上传功能 for images
    // $image_attachment_path = null; 
    $current_user_id = get_current_user_id();

    $redirect_url = APP_BASE_URL . 'index.php?page=imaging_technician_dashboard';
    if (!empty($ordered_imaging_exam_id) && ctype_digit((string)$ordered_imaging_exam_id)) {
        $redirect_url = APP_BASE_URL . 'index.php?page=imaging_technician_enter_report&ordered_imaging_exam_id=' . $ordered_imaging_exam_id;
    }

    if (empty($ordered_imaging_exam_id) || !ctype_digit((string)$ordered_imaging_exam_id) || empty($report_text)) {
        $_SESSION['error_message'] = "无效的检查单ID或报告内容为空。";
        header('Location: ' . $redirect_url);
        exit;
    }
    $ordered_imaging_exam_id = (int)$ordered_imaging_exam_id;

    if (function_exists('saveImagingExamReport')) { // 假设模型中有此函数
        if (saveImagingExamReport($pdo, $ordered_imaging_exam_id, $report_text, null, $current_user_id)) {
            $_SESSION['success_message'] = "检查单 (ID: {$ordered_imaging_exam_id}) 报告已成功保存并标记为完成。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=imaging_technician_dashboard'); // 成功后返回工作台
        } else {
            $_SESSION['error_message'] = "保存检查报告失败。";
            header('Location: ' . $redirect_url); // 失败则重定向回报告录入页
        }
    } else {
        error_log("ImagingTechnicianController: CRITICAL - saveImagingExamReport 函数未找到。");
        $_SESSION['error_message'] = "系统错误：无法保存检查报告。";
        header('Location: ' . $redirect_url);
    }
    exit;
}
?>
