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

        // 前台动作
        case 'reception_search_patient_action': reception_search_patient($pdo); break;
        case 'reception_process_registration_action': reception_process_registration($pdo); break;
        case 'reception_confirm_payment_action': reception_confirm_payment($pdo); break;
        case 'reception_cancel_appointment_action': reception_cancel_appointment_action($pdo); break;
        case 'reception_process_refund_action': reception_process_refund_action($pdo); break;
        case 'reception_process_bill_payment_action': reception_process_bill_payment_action($pdo); break;
        case 'reception_process_item_refund_action': reception_process_item_refund_action($pdo); break;
        case 'reception_ajax_process_registration_action': reception_ajax_process_registration($pdo); break;
        case 'reception_ajax_confirm_payment_action': reception_ajax_confirm_payment($pdo); break;
        case 'reception_ajax_cancel_appointment_action': reception_ajax_cancel_appointment($pdo); break;
        case 'reception_ajax_process_refund_action': reception_ajax_process_refund($pdo); break;

        // [新增] 用于AJAX批量缴费的动作
        case 'reception_ajax_process_bill_payment_action': reception_ajax_process_bill_payment($pdo); break;
        // [新增] 用于AJAX单个项目退费的动作
        case 'reception_ajax_process_item_refund_action': reception_ajax_process_item_refund($pdo); break;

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
        // [关键修复] 将切换科室的请求也视为一个动作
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
?>
