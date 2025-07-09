<?php
/**
 * 文件路径: app/core/router.php (已更新)
 * 描述: 应用程序的核心路由器。
 * 根据URL中的 'page' 参数，将请求分发到对应的控制器函数。
 */

// 确保此文件不能被直接访问
if (!defined('PROJECT_ROOT')) {
    exit('直接访问被禁止。');
}

/**
 * 根据页面参数路由到相应的控制器函数。
 *
 * @param string $page      从 $_GET['page'] 获取的页面标识符。
 * @param PDO    $pdo       数据库连接对象。
 * @param string $user_role 当前登录用户的角色。
 * @return void
 */
function route_request(string $page, PDO $pdo, ?string $user_role): void 
{
    // 根据用户角色和页面参数，调用相应的控制器函数
    // 使用 'case' 语句来匹配不同的页面请求
    switch ($page) {
        // --- 管理员 (Admin) 路由 ---
        case 'admin_dashboard':
            if (user_has_role('admin')) {
                admin_dashboard($pdo);
            } else {
                set_error_message("权限不足。"); header('Location: index.php?page=dashboard'); exit;
            }
            break;
            
        case 'dashboard':
            // 仪表盘是多角色共享的入口，根据角色分发
            switch ($user_role) {
                case 'admin':
                    admin_dashboard($pdo);
                    break;
                case 'receptionist':
                    // [关键修复] 实例化 ReceptionController 并调用其 dashboard 方法
                    $receptionController = new ReceptionController($pdo);
                    $receptionController->dashboard();
                    break;
                case 'doctor':
                    doctor_dashboard_or_select_department($pdo);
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
                    echo "<p>欢迎来到系统。您的角色尚无默认主页。</p>";
                    break;
            }
            break;
        
        // 管理员专属页面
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
                // 简化版：直接用一个大的switch case
                switch($page) {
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
                set_error_message("您没有权限访问此页面。");
                header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                exit;
            }
            break;

        // --- 挂号收费员 (Receptionist) 路由 ---
        case 'reception_register':
        case 'reception_appointments':
        case 'reception_billing':
            if (user_has_role('receptionist')) {
                // [关键修复] 实例化 ReceptionController 并调用相应方法
                $receptionController = new ReceptionController($pdo);
                switch($page) {
                   case 'reception_register': $receptionController->reception_register_form(); break;
                   case 'reception_appointments': $receptionController->reception_appointment_list(); break;
                   case 'reception_billing': $receptionController->reception_billing_form(); break;
                }
            } else {
                set_error_message("您没有权限访问此页面。");
                header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                exit;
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
                    case 'doctor_dashboard': doctor_dashboard_or_select_department($pdo); break;
                    case 'doctor_patient_list': doctor_patient_list($pdo); break;
                    case 'doctor_consultation': doctor_consultation_page($pdo); break;
                    case 'doctor_switch_department': doctor_switch_department($pdo); break;
                    case 'doctor_show_transfer_form': doctor_show_transfer_department_form($pdo); break;
                }
            } else {
                set_error_message("您没有权限访问此页面。");
                header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                exit;
            }
            break;
        
        // --- 医技科室路由 ---
        case 'lab_technician_workstation':
        case 'lab_technician_enter_result':
            if (user_has_role('lab_technician')) {
                if ($page === 'lab_technician_workstation') lab_technician_workstation($pdo);
                else lab_technician_enter_result_form($pdo);
            } else { set_error_message("权限不足。"); header('Location: index.php?page=dashboard'); exit; }
            break;

        case 'imaging_technician_workstation':
        case 'imaging_technician_enter_report':
            if (user_has_role('radiology_technician')) {
                if ($page === 'imaging_technician_workstation') imaging_technician_workstation($pdo);
                else imaging_technician_enter_report_form($pdo);
            } else { set_error_message("权限不足。"); header('Location: index.php?page=dashboard'); exit; }
            break;

        case 'pharmacist_workstation':
        case 'pharmacist_dispense_form':
            if (user_has_role('pharmacist')) {
                if ($page === 'pharmacist_workstation') pharmacist_workstation($pdo);
                else pharmacist_dispense_prescription_form($pdo);
            } else { set_error_message("权限不足。"); header('Location: index.php?page=dashboard'); exit; }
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
                set_error_message("权限不足。"); 
                header('Location: index.php?page=dashboard'); 
                exit; 
            }
            break;

        // --- 默认路由 ---
        default:
            // 如果页面未找到，可以显示404页面或重定向到仪表盘
            http_response_code(404);
            echo "<h2>404 - 页面未找到</h2>";
            echo "<p>您请求的页面 '<strong>" . htmlspecialchars($page) . "</strong>' 不存在。</p>";
            echo '<a href="' . APP_BASE_URL . 'index.php?page=dashboard">返回仪表盘</a>';
            break;
    }
}
