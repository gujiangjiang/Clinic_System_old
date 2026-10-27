<?php
/**
 * 文件路径: app/core/action_handler.php (已更新)
 * 描述: 应用程序的核心动作处理器。
 * 根据URL中的 'page' 参数，将所有以 '_action' 结尾的请求分发到对应的控制器函数。
 */

// 确保此文件不能被直接访问
if (!defined('PROJECT_ROOT')) {
    exit('直接访问被禁止。');
}

/**
 * 根据动作参数路由到相应的控制器函数。
 *
 * @param string $page 从 $_GET['page'] 获取的动作标识符。
 * @param PDO    $pdo  数据库连接对象。
 * @return void
 */
function handle_action_request(string $page, PDO $pdo): void
{
    // 权限检查：确保用户已登录才能执行任何动作
    if (!is_logged_in()) {
        set_error_message("请先登录再执行操作。");
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }

    // CSRF / 请求方法防护：
    // - doctor_switch_department 仅重置会话中的工作科室，允许 GET；
    // - 其余动作必须为 POST，且必须携带有效的 CSRF 令牌（表单隐藏字段或 X-CSRF-Token 请求头）。
    if ($page !== 'doctor_switch_department') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            set_error_message("非法操作：该操作必须通过页面按钮提交。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
            exit;
        }
        require_valid_csrf();
    }

    // [关键修复] 检查是否为挂号收费员的动作
    if (strpos($page, 'reception_') === 0) {
        if (user_has_role('receptionist')) {
            $receptionController = new ReceptionController($pdo);
            // 兼容两种方法命名：优先匹配去掉 '_action' 后缀的方法名（如 reception_ajax_process_registration），
            // 回退匹配完整页面名（如 reception_confirm_payment_action，此前因分发逻辑无法命中）
            $methodName = str_replace('_action', '', $page);
            if (method_exists($receptionController, $methodName)) {
                $receptionController->$methodName();
                exit;
            }
            if (method_exists($receptionController, $page)) {
                $receptionController->$page();
                exit;
            }
        } else {
            set_error_message("您没有权限执行此操作。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
            exit;
        }
    }

    // 根据动作名称分发请求
    switch ($page) {
        // 管理员动作
        case 'admin_create_user_action': admin_create_user($pdo); break;
        case 'admin_update_user_action': admin_update_user($pdo); break;
        case 'admin_delete_user_action': admin_delete_user($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_update_admin_password_action': admin_update_admin_password_action($pdo); break;
        case 'admin_create_department_action': admin_create_department_action($pdo); break;
        case 'admin_update_department_action': admin_update_department_action($pdo); break;
        case 'admin_delete_department_action': admin_delete_department_action($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_update_system_settings_action': admin_update_system_settings_action($pdo); break;
        case 'admin_create_lab_test_category_action': admin_create_lab_test_category($pdo); break;
        case 'admin_update_lab_test_category_action': admin_update_lab_test_category($pdo); break;
        case 'admin_delete_lab_test_category_action': admin_delete_lab_test_category($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_create_lab_test_item_action': admin_create_lab_test_item($pdo); break;
        case 'admin_update_lab_test_item_action': admin_update_lab_test_item($pdo); break;
        case 'admin_delete_lab_test_item_action': admin_delete_lab_test_item($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_create_imaging_exam_category_action': admin_create_imaging_exam_category($pdo); break;
        case 'admin_update_imaging_exam_category_action': admin_update_imaging_exam_category($pdo); break;
        case 'admin_delete_imaging_exam_category_action': admin_delete_imaging_exam_category($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_create_imaging_exam_item_action': admin_create_imaging_exam_item($pdo); break;
        case 'admin_update_imaging_exam_item_action': admin_update_imaging_exam_item($pdo); break;
        case 'admin_delete_imaging_exam_item_action': admin_delete_imaging_exam_item($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_create_drug_category_action': admin_create_drug_category($pdo); break;
        case 'admin_update_drug_category_action': admin_update_drug_category($pdo); break;
        case 'admin_delete_drug_category_action': admin_delete_drug_category($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_create_drug_action': admin_create_drug($pdo); break;
        case 'admin_update_drug_action': admin_update_drug($pdo); break;
        case 'admin_delete_drug_action': admin_delete_drug($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_create_disposal_item_action': admin_create_disposal_item_action($pdo); break;
        case 'admin_update_disposal_item_action': admin_update_disposal_item_action($pdo); break;
        case 'admin_delete_disposal_item_action': admin_delete_disposal_item_action($pdo, (int)($_GET['id'] ?? 0)); break;

        // 医生动作
        case 'doctor_set_working_department_action': doctor_set_working_department($pdo); break;
        case 'doctor_save_medical_record_action': doctor_save_medical_record_action($pdo); break;
        case 'doctor_process_transfer_department_action': doctor_process_transfer_department_action($pdo); break;
        case 'doctor_order_lab_test_action': doctor_order_lab_test_action($pdo); break;
        case 'doctor_order_imaging_exam_action': doctor_order_imaging_exam_action($pdo); break;
        case 'doctor_order_prescription_action': doctor_order_prescription_action($pdo); break;
        case 'doctor_delete_ordered_lab_test_action': doctor_delete_ordered_lab_test_action($pdo); break;
        case 'doctor_delete_ordered_imaging_exam_action': doctor_delete_ordered_imaging_exam_action($pdo); break;
        case 'doctor_delete_prescription_action': doctor_delete_prescription_action($pdo); break;
        case 'doctor_order_disposal_item_action': doctor_order_disposal_item_action($pdo); break;
        case 'doctor_delete_ordered_disposal_action': doctor_delete_ordered_disposal_action($pdo); break;
        case 'doctor_switch_department': doctor_switch_department($pdo); break;

        // 其他角色动作
        case 'lab_technician_update_status_action': lab_technician_update_order_status_action($pdo); break;
        case 'lab_technician_submit_result_action': lab_technician_submit_result_action($pdo); break;
        case 'imaging_technician_update_status_action': imaging_technician_update_order_status_action($pdo); break;
        case 'imaging_technician_submit_report_action': imaging_technician_submit_report_action($pdo); break;
        case 'pharmacist_confirm_dispense_action': pharmacist_confirm_dispense_action($pdo); break;
        case 'nurse_save_vital_signs_action': nurse_save_vital_signs_action($pdo); break;
        case 'nurse_execute_disposal_action': nurse_execute_disposal_action($pdo); break;

        default:
            error_log("未定义的动作请求: " . htmlspecialchars($page));
            header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
            break;
    }
}
