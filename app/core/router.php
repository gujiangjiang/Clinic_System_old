<?php
/**
 * 文件路径: app/core/router.php (已修复)
 * 描述: 应用程序的核心路由器。
 * 根据URL中的 'page' 参数，将页面渲染请求分发到对应的控制器函数。
 * * [修复说明]:
 * - 解决了在权限不足时因 header.php 已输出内容而导致的 "headers already sent" 警告。
 * - 当用户无权访问某个页面时，不再直接调用 header() 跳转，
 * 而是加载一个通用的 redirect_with_message_view.php 视图。
 * - 这个视图会显示一个明确的错误消息（例如“权限不足”），然后通过JavaScript自动将用户跳转到他们自己的仪表盘，
 * 从而提供了更稳定和友好的用户体验。
 */

// 确保此文件不能被直接访问，通常由 index.php 引入
if (!defined('PROJECT_ROOT')) {
    exit('直接访问被禁止。');
}

/**
 * 根据页面参数路由到相应的控制器函数以渲染页面。
 *
 * @param string $page      从 $_GET['page'] 获取的页面标识符。
 * @param PDO    $pdo       数据库连接对象。
 * @param string|null $user_role 当前登录用户的角色。
 * @return void
 */
function route_request(string $page, PDO $pdo, ?string $user_role): void 
{
    // 使用 'switch' 语句来匹配不同的页面渲染请求
    switch ($page) {
        
        // --- 仪表盘 (Dashboard) 路由 ---
        // 这是一个多角色共享的入口点，根据当前用户的角色分发到不同的仪表盘页面。
        case 'dashboard':
            switch ($user_role) {
                case 'admin':
                    admin_dashboard($pdo);
                    break;
                case 'receptionist':
                    // 实例化 ReceptionController 并调用其 dashboard 方法
                    $receptionController = new ReceptionController($pdo);
                    $receptionController->dashboard();
                    break;
                case 'doctor':
                    (new DoctorController($pdo))->doctor_dashboard_or_select_department();
                    break;
                case 'lab_technician':
                    lab_technician_dashboard($pdo);
                    break;
                case 'radiology_technician':
                    imaging_technician_dashboard($pdo);
                    break;
                case 'pharmacist':
                    pharmacist_dashboard($pdo);
                    break;
                case 'nurse':
                    nurse_dashboard($pdo);
                    break;
                default:
                    // 如果用户的角色没有定义特定的仪表盘，显示一个通用欢迎信息。
                    echo "<p>欢迎来到系统。您的角色尚无默认主页。</p>";
                    break;
            }
            break;

        // --- 管理员 (Admin) 路由 ---
        // 将所有管理员专属的页面集中处理，首先进行一次权限检查。
        case 'admin_dashboard':
        case 'admin_users':
        case 'admin_add_user':
        case 'admin_edit_user':
        case 'admin_change_admin_password':
        case 'admin_departments':
        case 'admin_add_department':
        case 'admin_edit_department':
        case 'admin_system_settings':
        case 'admin_items_dashboard':
        case 'admin_lab_test_categories':
        case 'admin_add_lab_test_category':
        case 'admin_edit_lab_test_category':
        case 'admin_lab_test_items':
        case 'admin_add_lab_test_item':
        case 'admin_edit_lab_test_item':
        case 'admin_imaging_exam_categories':
        case 'admin_add_imaging_exam_category':
        case 'admin_edit_imaging_exam_category':
        case 'admin_imaging_exam_items':
        case 'admin_add_imaging_exam_item':
        case 'admin_edit_imaging_exam_item':
        case 'admin_drug_categories':
        case 'admin_add_drug_category':
        case 'admin_edit_drug_category':
        case 'admin_drugs':
        case 'admin_add_drug':
        case 'admin_edit_drug':
        case 'admin_disposal_items':
        case 'admin_add_disposal_item':
        case 'admin_edit_disposal_item':
            if (user_has_role('admin')) {
                // 如果是管理员，则根据具体的页面参数调用对应的控制器函数
                switch($page) {
                    case 'admin_dashboard': admin_dashboard($pdo); break;
                    case 'admin_users': admin_users_list($pdo); break;
                    case 'admin_add_user': admin_add_user_form($pdo); break;
                    case 'admin_edit_user': admin_edit_user_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_change_admin_password': admin_change_admin_password_form($pdo); break;
                    case 'admin_departments': admin_departments_list($pdo); break;
                    case 'admin_add_department': admin_add_department_form($pdo); break;
                    case 'admin_edit_department': admin_edit_department_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_system_settings': admin_system_settings_form($pdo); break;
                    case 'admin_items_dashboard': admin_items_dashboard($pdo); break;
                    case 'admin_lab_test_categories': admin_lab_test_categories_list($pdo); break;
                    case 'admin_add_lab_test_category': admin_add_lab_test_category_form($pdo); break;
                    case 'admin_edit_lab_test_category': admin_edit_lab_test_category_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_lab_test_items': admin_lab_test_items_list($pdo); break;
                    case 'admin_add_lab_test_item': admin_add_lab_test_item_form($pdo); break;
                    case 'admin_edit_lab_test_item': admin_edit_lab_test_item_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_imaging_exam_categories': admin_imaging_exam_categories_list($pdo); break;
                    case 'admin_add_imaging_exam_category': admin_add_imaging_exam_category_form($pdo); break;
                    case 'admin_edit_imaging_exam_category': admin_edit_imaging_exam_category_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_imaging_exam_items': admin_imaging_exam_items_list($pdo); break;
                    case 'admin_add_imaging_exam_item': admin_add_imaging_exam_item_form($pdo); break;
                    case 'admin_edit_imaging_exam_item': admin_edit_imaging_exam_item_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_drug_categories': admin_drug_categories_list($pdo); break;
                    case 'admin_add_drug_category': admin_add_drug_category_form($pdo); break;
                    case 'admin_edit_drug_category': admin_edit_drug_category_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_drugs': admin_drugs_list($pdo); break;
                    case 'admin_add_drug': admin_add_drug_form($pdo); break;
                    case 'admin_edit_drug': admin_edit_drug_form($pdo, (int)($_GET['id'] ?? 0)); break;
                    case 'admin_disposal_items': admin_disposal_items_list($pdo); break;
                    case 'admin_add_disposal_item': admin_add_disposal_item_form($pdo); break;
                    case 'admin_edit_disposal_item': admin_edit_disposal_item_form($pdo, (int)($_GET['id'] ?? 0)); break;
                }
            } else {
                // [修复] 如果非管理员访问，则加载消息跳转页面
                $redirect_message = "权限不足，您无法访问此页面。";
                $redirect_url = APP_BASE_URL . 'index.php?page=dashboard';
                $message_type = 'error';
                require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
            }
            break;

        // --- 挂号收费员 (Receptionist) 路由 ---
        case 'reception_register':
        case 'reception_appointments':
        case 'reception_billing':
            if (user_has_role('receptionist')) {
                // 实例化 ReceptionController 并调用相应方法
                $receptionController = new ReceptionController($pdo);
                switch($page) {
                   case 'reception_register': $receptionController->reception_register_form(); break;
                   case 'reception_appointments': $receptionController->reception_appointment_list(); break;
                   case 'reception_billing': $receptionController->reception_billing_form(); break;
                }
            } else {
                // [修复] 如果非挂号收费员访问，则加载消息跳转页面
                $redirect_message = "权限不足，您无法访问此页面。";
                $redirect_url = APP_BASE_URL . 'index.php?page=dashboard';
                $message_type = 'error';
                require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
            }
            break;

        // --- 医生 (Doctor) 路由 ---
        case 'doctor_dashboard':
        case 'doctor_patient_list':
        case 'doctor_consultation':
        case 'doctor_switch_department':
        case 'doctor_show_transfer_form':
            if (user_has_role('doctor')) {
                switch($page) {
                    case 'doctor_dashboard': (new DoctorController($pdo))->doctor_dashboard_or_select_department(); break;
                    case 'doctor_patient_list': (new DoctorController($pdo))->doctor_patient_list(); break;
                    case 'doctor_consultation': (new DoctorController($pdo))->doctor_consultation_page(); break;
                    case 'doctor_switch_department': (new DoctorController($pdo))->doctor_switch_department(); break;
                    case 'doctor_show_transfer_form': (new DoctorController($pdo))->doctor_show_transfer_department_form(); break;
                }
            } else {
                // [修复] 如果非医生访问，则加载消息跳转页面
                $redirect_message = "权限不足，您无法访问此页面。";
                $redirect_url = APP_BASE_URL . 'index.php?page=dashboard';
                $message_type = 'error';
                require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
            }
            break;
        
        // --- 医技科室路由 (检验、影像、药房) ---
        case 'lab_technician_workstation':
        case 'lab_technician_enter_result':
            if (user_has_role('lab_technician')) {
                if ($page === 'lab_technician_workstation') lab_technician_workstation($pdo);
                else lab_technician_enter_result_form($pdo);
            } else { 
                // [修复] 权限不足处理
                $redirect_message = "权限不足，您无法访问此页面。";
                $redirect_url = APP_BASE_URL . 'index.php?page=dashboard';
                $message_type = 'error';
                require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
            }
            break;

        case 'imaging_technician_workstation':
        case 'imaging_technician_enter_report':
            if (user_has_role('radiology_technician')) {
                if ($page === 'imaging_technician_workstation') imaging_technician_workstation($pdo);
                else imaging_technician_enter_report_form($pdo);
            } else { 
                // [修复] 权限不足处理
                $redirect_message = "权限不足，您无法访问此页面。";
                $redirect_url = APP_BASE_URL . 'index.php?page=dashboard';
                $message_type = 'error';
                require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
            }
            break;

        case 'pharmacist_workstation':
        case 'pharmacist_dispense_form':
            if (user_has_role('pharmacist')) {
                if ($page === 'pharmacist_workstation') pharmacist_workstation($pdo);
                else pharmacist_dispense_prescription_form($pdo);
            } else { 
                // [修复] 权限不足处理
                $redirect_message = "权限不足，您无法访问此页面。";
                $redirect_url = APP_BASE_URL . 'index.php?page=dashboard';
                $message_type = 'error';
                require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
            }
            break;

        // --- 护士 (Nurse) 路由 ---
        case 'nurse_workstation':
        case 'nurse_patient_record':
            if (user_has_role('nurse')) {
                if ($page === 'nurse_workstation') {
                    nurse_workstation($pdo);
                } else {
                    nurse_patient_record_page($pdo);
                }
            } else { 
                // [修复] 权限不足处理
                $redirect_message = "权限不足，您无法访问此页面。";
                $redirect_url = APP_BASE_URL . 'index.php?page=dashboard';
                $message_type = 'error';
                require_once PROJECT_ROOT . '/app/views/layouts/redirect_with_message_view.php';
            }
            break;

        // --- 默认路由 (404 Not Found) ---
        // 如果请求的 'page' 参数在以上所有 case 中都未匹配到，则执行此默认逻辑
        default:
            http_response_code(404); // 设置HTTP状态码为404
            echo "<h2>404 - 页面未找到</h2>";
            echo "<p>您请求的页面 '<strong>" . htmlspecialchars($page) . "</strong>' 不存在。</p>";
            echo '<a href="' . APP_BASE_URL . 'index.php?page=dashboard">返回仪表盘</a>';
            break;
    }
}