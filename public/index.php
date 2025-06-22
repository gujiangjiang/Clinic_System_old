<?php
// 文件路径: public/index.php
// 描述: 应用程序主入口文件 (版本43 - 为挂号员添加项目退费路由)

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/helpers/datetime_helper.php'; 

require_once __DIR__ . '/../app/controllers/AdminController.php';
require_once __DIR__ . '/../app/controllers/DepartmentController.php';
require_once __DIR__ . '/../app/controllers/ItemController.php';
require_once __DIR__ . '/../app/controllers/ReceptionController.php';
require_once __DIR__ . '/../app/controllers/DoctorController.php';
require_once __DIR__ . '/../app/controllers/DrugController.php';
require_once __DIR__ . '/../app/controllers/LabTechnicianController.php'; 
require_once __DIR__ . '/../app/controllers/ImagingTechnicianController.php'; 
require_once __DIR__ . '/../app/controllers/PharmacistController.php'; 
require_once __DIR__ . '/../app/controllers/NurseController.php'; 

$pdo = get_pdo_connection();
if (!$pdo) { die("发生严重错误，无法连接到数据库。请联系管理员。"); }

$site_settings = []; 
try {
    if (!function_exists('getSystemSettings')) {
        require_once __DIR__ . '/../app/models/Setting.php';
    }
    $site_settings = getSystemSettings($pdo);

    if (!$site_settings) { die("系统配置错误，无法加载基本设置，请联系管理员。"); }

    if (!empty($site_settings['timezone'])) { 
        date_default_timezone_set($site_settings['timezone']); 
    } else {
        date_default_timezone_set('Asia/Shanghai'); 
        error_log("警告：系统设置中未配置时区，已默认使用 Asia/Shanghai。请管理员在系统设置中配置。");
    }
    
    $hospital_name_const = $site_settings['hospital_name'] ?? APP_NAME;
    define('HOSPITAL_NAME', $hospital_name_const);
    define('HOSPITAL_SECONDARY_NAME', $site_settings['hospital_secondary_name'] ?? '');
    $logo_filename = $site_settings['hospital_logo_path'] ?? '';
    // HOSPITAL_LOGO_PATH 现在应该是一个完整的URL路径
    define('HOSPITAL_LOGO_PATH', $logo_filename ? APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($logo_filename) : '');
    
    $copyright_text_from_db = $site_settings['copyright_text'] ?? '';
    define('COPYRIGHT_TEXT', (trim($copyright_text_from_db) !== '') ? $copyright_text_from_db : (HOSPITAL_NAME . ' 版权所有'));

    if ((int)$site_settings['initial_setup_complete'] === 0 && ($_GET['page'] ?? '') !== 'setup_admin' && basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') {
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误: " . $e->getMessage());
    die("检查系统配置时出错，请稍后重试或联系管理员。");
}

$page = $_GET['page'] ?? 'dashboard';

// ===================================================================
// [重大修改] API请求处理专区
// 在这里处理所有只返回数据、不渲染HTML的请求。
// ===================================================================
$api_pages = [
    'search_icd_codes_action',
    // 如果未来有其他API，也添加到这里
];

if (in_array($page, $api_pages)) {
    // 检查API请求的权限
    if (!is_logged_in()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401); // Unauthorized
        echo json_encode(['error' => '用户未登录']);
        exit;
    }
    
    // 根据页面参数，分发到对应的API处理函数
    switch ($page) {
        case 'search_icd_codes_action':
            // 确保只有特定角色的用户可以访问
            if (user_has_role('doctor') || user_has_role('admin')) {
                search_icd_codes_action(); // 此函数会自己 exit
            } else {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403); // Forbidden
                echo json_encode(['error' => '权限不足']);
            }
            break;
        
        // case 'another_api_action': ...
    }
    
    // 作为保险措施，如果处理函数没有exit，在这里退出
    exit;
}
// ===================================================================
// API请求处理结束。下面的代码只为需要渲染完整页面的请求执行。
// ===================================================================


if ($page === 'doctor_print_medical_record') {
    if (!is_logged_in() || !user_has_role('doctor')) { 
        $_SESSION['error_message'] = "您没有权限访问此页面或未登录。";
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }
    if (function_exists('doctor_print_medical_record_page')) {
        doctor_print_medical_record_page($pdo); 
    } else {
        error_log("CRITICAL ERROR: doctor_print_medical_record_page function is not defined in DoctorController.php");
        die("系统错误：打印功能暂时不可用，请联系管理员。");
    }
    exit; 
}

if ($page !== 'login' && $page !== 'setup_admin') {
    if (!is_logged_in()) { 
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }
}

$user_role = get_current_user_role();
$current_user_id = get_current_user_id();

?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo htmlspecialchars($_SESSION['theme_preference'] ?? 'auto'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(HOSPITAL_NAME); ?> - <?php echo htmlspecialchars(ucfirst(str_replace(['_', '-'], ' ', $page))); ?></title>
    <?php if (defined('HOSPITAL_LOGO_PATH') && HOSPITAL_LOGO_PATH): ?>
        <link rel="icon" href="<?php echo HOSPITAL_LOGO_PATH; ?>" type="image/x-icon">
        <link rel="shortcut icon" href="<?php echo HOSPITAL_LOGO_PATH; ?>" type="image/x-icon"> 
        <?php endif; ?>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css"> 
</head>
<body>
    <div class="page-wrapper"> 
        <aside class="sidebar"> 
            <div class="sidebar-header"> 
                <?php if (HOSPITAL_LOGO_PATH): ?>
                    <img src="<?php echo HOSPITAL_LOGO_PATH; ?>?t=<?php echo time(); ?>" alt="<?php echo htmlspecialchars(HOSPITAL_NAME); ?> Logo" class="logo">
                <?php else: ?>
                    <div class="logo-placeholder"><?php echo htmlspecialchars(mb_substr(HOSPITAL_NAME, 0, 1, 'UTF-8')); ?></div>
                <?php endif; ?>
                <h3><?php echo htmlspecialchars(HOSPITAL_NAME); ?></h3>
                <?php if (HOSPITAL_SECONDARY_NAME): ?>
                    <p><?php echo htmlspecialchars(HOSPITAL_SECONDARY_NAME); ?></p>
                <?php endif; ?>
            </div>
            <nav> 
                <ul>
                    <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=dashboard" class="<?php echo ($page === 'dashboard') ? 'active' : ''; ?>">仪表盘</a></li>
                    
                    <?php if (user_has_role('admin')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="<?php echo (strpos($page, 'admin_user') !== false || $page === 'admin_users' || $page === 'admin_change_admin_password') ? 'active' : ''; ?>">用户管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="<?php echo (strpos($page, 'admin_department') !== false || $page === 'admin_departments') ? 'active' : ''; ?>">科室管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" 
                               class="<?php echo (strpos($page, 'admin_item') !== false || 
                                                strpos($page, 'admin_lab_test') !== false || 
                                                strpos($page, 'admin_imaging_exam') !== false ||
                                                strpos($page, 'admin_drug') !== false || 
                                                strpos($page, 'admin_disposal') !== false || // 新增
                                                $page === 'admin_items_dashboard') ? 'active' : ''; ?>">项目与药品</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings" class="<?php echo ($page === 'admin_system_settings' || $page === 'admin_update_system_settings_action') ? 'active' : ''; ?>">系统设置</a></li>
                    <?php endif; ?>
                    
                    <?php if (user_has_role('receptionist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_register" 
                               class="<?php echo ($page === 'reception_register') ? 'active' : ''; ?>">患者挂号</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_appointments" 
                               class="<?php echo ($page === 'reception_appointments') ? 'active' : ''; ?>">挂号管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" 
                               class="<?php echo ($page === 'reception_billing') ? 'active' : ''; ?>">患者缴费</a></li>
                    <?php endif; ?>

                     <?php if (user_has_role('doctor')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_dashboard" 
                               class="<?php echo (strpos($page, 'doctor_') !== false || $page === 'dashboard' || $page === 'doctor_print_medical_record') ? 'active' : ''; ?>">我的工作台</a></li>
                    <?php endif; ?>

                    <?php if (user_has_role('lab_technician')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_dashboard" 
                               class="<?php echo (strpos($page, 'lab_technician_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">检验工作台</a></li>
                    <?php endif; ?>

                    <?php if (user_has_role('radiology_technician')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_dashboard" 
                               class="<?php echo (strpos($page, 'imaging_technician_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">影像工作台</a></li>
                    <?php endif; ?>
                    
                    <?php if (user_has_role('pharmacist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_dashboard" 
                               class="<?php echo (strpos($page, 'pharmacist_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">药房工作台</a></li>
                    <?php endif; ?>

                    <?php if (user_has_role('nurse')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=nurse_dashboard" 
                               class="<?php echo (strpos($page, 'nurse_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">护士工作站</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </aside>

        <div class="main-content-wrapper"> 
            <header class="top-navbar">
                 <div class="menu-toggle" onclick="toggleSidebar()">&#9776;</div>
                 <!-- 关键修改：使用 USER_ROLES 数组将英文角色翻译为中文 -->
                 <div>当前用户: <span class="full_name"><?php echo htmlspecialchars($_SESSION['full_name'] ?? '未知'); ?></span> (<?php echo htmlspecialchars(USER_ROLES[$user_role] ?? $user_role ?? '未知'); ?>)</div>
                 <div>
                    <span class="theme-switcher">
                        <label for="theme_select">主题:</label>
                        <select id="theme_select" onchange="changeTheme(this.value)">
                            <option value="auto" <?php echo ($_SESSION['theme_preference'] ?? 'auto') === 'auto' ? 'selected' : ''; ?>>自动</option>
                            <option value="light" <?php echo ($_SESSION['theme_preference'] ?? 'auto') === 'light' ? 'selected' : ''; ?>>明亮</option>
                            <option value="dark" <?php echo ($_SESSION['theme_preference'] ?? 'auto') === 'dark' ? 'selected' : ''; ?>>夜间</option>
                        </select>
                    </span>
                    <a href="<?php echo APP_BASE_URL; ?>logout.php">退出登录</a>
                </div>
            </header>

            <main class="content-area"> 
                <div class="content-container">
                <?php
                // 路由逻辑 (所有角色的路由都应在此处完整列出)
if (user_has_role('admin')) {
    switch ($page) {
        case 'dashboard': admin_dashboard($pdo); $view_rendered_by_controller = true; break;
        case 'admin_users': admin_users_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_user': admin_add_user_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_user_action': admin_create_user($pdo); break; 
        case 'admin_edit_user': admin_edit_user_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_user_action': admin_update_user($pdo); break; 
        case 'admin_delete_user_action': admin_delete_user($pdo, (int)($_GET['id'] ?? 0)); break; 
        case 'admin_change_admin_password': admin_change_admin_password_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_update_admin_password_action': admin_update_admin_password_action($pdo); break; 
        
        case 'admin_departments': admin_departments_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_department': admin_add_department_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_department_action': admin_create_department_action($pdo); break; 
        case 'admin_edit_department': admin_edit_department_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_department_action': admin_update_department_action($pdo); break; 
        case 'admin_delete_department_action': admin_delete_department_action($pdo, (int)($_GET['id'] ?? 0)); break; 
        
        case 'admin_system_settings': admin_system_settings_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_update_system_settings_action': admin_update_system_settings_action($pdo); break; 
        
        case 'admin_items_dashboard': admin_items_dashboard($pdo); $view_rendered_by_controller = true; break; 
        case 'admin_lab_test_categories': admin_lab_test_categories_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_lab_test_category': admin_add_lab_test_category_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_lab_test_category_action': admin_create_lab_test_category($pdo); break;
        case 'admin_edit_lab_test_category': admin_edit_lab_test_category_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_lab_test_category_action': admin_update_lab_test_category($pdo); break;
        case 'admin_delete_lab_test_category_action': admin_delete_lab_test_category($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_lab_test_items': admin_lab_test_items_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_lab_test_item': admin_add_lab_test_item_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_lab_test_item_action': admin_create_lab_test_item($pdo); break;
        case 'admin_edit_lab_test_item': admin_edit_lab_test_item_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_lab_test_item_action': admin_update_lab_test_item($pdo); break;
        case 'admin_delete_lab_test_item_action': admin_delete_lab_test_item($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_imaging_exam_categories': admin_imaging_exam_categories_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_imaging_exam_category': admin_add_imaging_exam_category_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_imaging_exam_category_action': admin_create_imaging_exam_category($pdo); break;
        case 'admin_edit_imaging_exam_category': admin_edit_imaging_exam_category_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_imaging_exam_category_action': admin_update_imaging_exam_category($pdo); break;
        case 'admin_delete_imaging_exam_category_action': admin_delete_imaging_exam_category($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_imaging_exam_items': admin_imaging_exam_items_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_imaging_exam_item': admin_add_imaging_exam_item_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_imaging_exam_item_action': admin_create_imaging_exam_item($pdo); break;
        case 'admin_edit_imaging_exam_item': admin_edit_imaging_exam_item_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_imaging_exam_item_action': admin_update_imaging_exam_item($pdo); break;
        case 'admin_delete_imaging_exam_item_action': admin_delete_imaging_exam_item($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_drug_categories': admin_drug_categories_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_drug_category': admin_add_drug_category_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_drug_category_action': admin_create_drug_category($pdo); break;
        case 'admin_edit_drug_category': admin_edit_drug_category_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_drug_category_action': admin_update_drug_category($pdo); break;
        case 'admin_delete_drug_category_action': admin_delete_drug_category($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_drugs': admin_drugs_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_drug': admin_add_drug_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_drug_action': admin_create_drug($pdo); break;
        case 'admin_edit_drug': admin_edit_drug_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_drug_action': admin_update_drug($pdo); break;
        case 'admin_delete_drug_action': admin_delete_drug($pdo, (int)($_GET['id'] ?? 0)); break;
        case 'admin_disposal_items': admin_disposal_items_list($pdo); $view_rendered_by_controller = true; break;
        case 'admin_add_disposal_item': admin_add_disposal_item_form($pdo); $view_rendered_by_controller = true; break;
        case 'admin_create_disposal_item_action': admin_create_disposal_item_action($pdo); break;
        case 'admin_edit_disposal_item': admin_edit_disposal_item_form($pdo, (int)($_GET['id'] ?? 0)); $view_rendered_by_controller = true; break;
        case 'admin_update_disposal_item_action': admin_update_disposal_item_action($pdo); break;
        case 'admin_delete_disposal_item_action': admin_delete_disposal_item_action($pdo, (int)($_GET['id'] ?? 0)); break;
        default:
            if ($page === 'dashboard') { admin_dashboard($pdo); $view_rendered_by_controller = true; }
                            else echo "<p>管理员请求的页面 '" . htmlspecialchars($page) . "' 未找到或正在建设中。</p>";
                            break;
                    }
                } elseif (user_has_role('receptionist')) {
    switch ($page) {
        case 'dashboard':
        case 'reception_register':
            reception_register_form($pdo); $view_rendered_by_controller = true;
            break;
        case 'reception_search_patient_action':
            reception_search_patient($pdo); // Action, typically redirects
            break;
        case 'reception_process_registration_action':
            reception_process_registration($pdo); // Action, typically redirects
            break;
        case 'reception_confirm_payment_action':
            reception_confirm_payment($pdo); // Action, typically redirects
            break;
        case 'reception_appointments':
            reception_appointment_list($pdo); $view_rendered_by_controller = true;
            break;
        case 'reception_cancel_appointment_action':
            reception_cancel_appointment_action($pdo); // Action, typically redirects
            break;
        case 'reception_process_refund_action': // 挂号单整体退费
            reception_process_refund_action($pdo); // Action, typically redirects
            break;
        case 'reception_billing':
            reception_billing_form($pdo); $view_rendered_by_controller = true;
            break;
        case 'reception_process_bill_payment_action':
            reception_process_bill_payment_action($pdo); // Action, typically redirects
            break;
        case 'reception_process_item_refund_action': // 新增的退费项目路由
            if (function_exists('reception_process_item_refund_action')) {
                reception_process_item_refund_action($pdo); // Action, typically redirects
            } else {
                error_log("CRITICAL: reception_process_item_refund_action function not found in ReceptionController.");
                $_SESSION['error_message'] = "退费功能当前不可用，请联系管理员。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=reception_billing');
                exit;
            }
            break; 
        default:
            reception_register_form($pdo); $view_rendered_by_controller = true;
            break;
    }
                } elseif (user_has_role('doctor')) {
                     switch ($page) {
                        case 'dashboard': 
                        case 'doctor_dashboard':
                            doctor_dashboard_or_select_department($pdo);
                            break;
                        case 'doctor_set_working_department_action': 
                            doctor_set_working_department($pdo);
                            break;
                        case 'doctor_switch_department': 
                            doctor_switch_department($pdo);
                            break;
                        case 'doctor_patient_list': 
                            doctor_patient_list($pdo);
                            break;
                        case 'doctor_consultation': 
                            doctor_consultation_page($pdo);
                            break;
                        case 'doctor_save_medical_record_action': 
                            doctor_save_medical_record_action($pdo);
                            break;
                        case 'doctor_show_transfer_form': 
                            doctor_show_transfer_department_form($pdo);
                            break;
                        case 'doctor_process_transfer_department_action': 
                            doctor_process_transfer_department_action($pdo);
                            break;
                        case 'doctor_order_lab_test_action':
                            doctor_order_lab_test_action($pdo);
                            break;
                        case 'doctor_order_imaging_exam_action':
                            doctor_order_imaging_exam_action($pdo);
                            break;
                        case 'doctor_order_prescription_action': 
                            doctor_order_prescription_action($pdo);
                            break;
                        case 'doctor_delete_ordered_lab_test_action':
                            doctor_delete_ordered_lab_test_action($pdo);
                            break;
                        case 'doctor_delete_ordered_imaging_exam_action':
                            doctor_delete_ordered_imaging_exam_action($pdo);
                            break;
                        case 'doctor_delete_prescription_action':
                            doctor_delete_prescription_action($pdo);
                            break;
                        // 新增：医生开具处置项目的动作路由
                        case 'doctor_order_disposal_item_action':
                            doctor_order_disposal_item_action($pdo);
                            break;
                        // 新增：医生删除已开具处置项目的动作路由 (如果需要)
                        case 'doctor_delete_ordered_disposal_action':
                             doctor_delete_ordered_disposal_action($pdo); // 假设控制器中有此函数
                            break;
                            
                        // ===============================================
                        // [新增] 添加这个 case 来处理ICD编码搜索API请求
                        // ===============================================
                        case 'search_icd_codes_action':
                            search_icd_codes_action(); // 注意：不再传递$pdo
                            break;
                        default: 
                            doctor_dashboard_or_select_department($pdo); 
                            break;
                    }
                } elseif (user_has_role('lab_technician')) { 
                    switch ($page) {
                        case 'dashboard':
                        case 'lab_technician_dashboard':
                            lab_technician_dashboard($pdo);
                            break;
                        case 'lab_technician_update_status_action':
                            lab_technician_update_order_status_action($pdo);
                            break;
                        case 'lab_technician_enter_result':
                            lab_technician_enter_result_form($pdo);
                            break;
                        case 'lab_technician_submit_result_action':
                            lab_technician_submit_result_action($pdo);
                            break;
                        default:
                            lab_technician_dashboard($pdo); 
                            break;
                    }
                } elseif (user_has_role('radiology_technician')) { 
                    switch ($page) {
                        case 'dashboard':
                        case 'imaging_technician_dashboard':
                            imaging_technician_dashboard($pdo);
                            break;
                        case 'imaging_technician_update_status_action':
                            imaging_technician_update_order_status_action($pdo);
                            break;
                        case 'imaging_technician_enter_report':
                            imaging_technician_enter_report_form($pdo);
                            break;
                        case 'imaging_technician_submit_report_action':
                            imaging_technician_submit_report_action($pdo);
                            break;
                        default:
                            imaging_technician_dashboard($pdo); 
                            break;
                    }
                } elseif (user_has_role('pharmacist')) { 
                    switch ($page) {
                        case 'dashboard':
                        case 'pharmacist_dashboard':
                            pharmacist_dashboard($pdo);
                            break;
                        case 'pharmacist_dispense_form':
                            pharmacist_dispense_prescription_form($pdo);
                            break;
                        case 'pharmacist_confirm_dispense_action':
                            pharmacist_confirm_dispense_action($pdo);
                            break;
                        default:
                            pharmacist_dashboard($pdo); 
                            break;
                    }
                } elseif (user_has_role('nurse')) { 
                    switch ($page) {
                        case 'dashboard':
                        case 'nurse_dashboard':
                            nurse_dashboard($pdo);
                            break;
                        case 'nurse_patient_record':
                            nurse_patient_record_page($pdo);
                            break;
                        case 'nurse_save_vital_signs_action':
                            nurse_save_vital_signs_action($pdo);
                            break;
                        case 'nurse_execute_disposal_action': // 新增路由
                            nurse_execute_disposal_action($pdo);
                            break;
                        default:
                            nurse_dashboard($pdo); 
                            break;
                    }
                }
                 else {
                    echo "<p>您的角色 (".htmlspecialchars($user_role ?? '未知').") 的专属页面正在建设中，或您无权访问当前页面。</p>";
                    if ($page === 'dashboard') { 
                        echo "<p>欢迎来到系统！</p>";
                    }
                }
                ?>
                </div>
            </main>
            <footer> 
                &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars(COPYRIGHT_TEXT); ?>
            </footer>
        </div>
    </div>
<script>
    /**
     * 切换侧边栏的显示/隐藏。
     * - 在桌面视图下 ( > 768px)，它切换 'collapsed' class 来实现折叠效果。
     * - 在移动视图下 (<= 768px)，它切换 'open' class 来实现滑出效果。
     */
    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        if (sidebar) {
            if (window.innerWidth <= 768) {
                // 移动视图：切换滑出/滑入状态
                sidebar.classList.toggle('open');
            } else {
                // 桌面视图：切换折叠/展开状态
                sidebar.classList.toggle('collapsed');
            }
        }
    }

    /**
     * 处理浏览器窗口大小变化的函数。
     * 确保在桌面视图和移动视图之间切换时，侧边栏的 class 状态是干净的，
     * 以防止桌面端和移动端的状态冲突。
     */
    function handleResize() {
        const sidebar = document.querySelector('.sidebar');
        if (!sidebar) return;

        if (window.innerWidth > 768) {
            // 当窗口从移动视图拉宽到桌面视图时：
            // 移除移动端专用的 'open' class，以防它干扰桌面布局。
            sidebar.classList.remove('open');
        }
    }

    function changeTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        const xhr = new XMLHttpRequest();
        xhr.open("POST", "<?php echo APP_BASE_URL; ?>update_theme.php", true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 300) {
                if (theme === 'auto') {
                    applySystemThemePreference();
                }
            } else {
                console.error("更新主题偏好失败。服务器响应: " + xhr.status);
            }
        };
        xhr.onerror = function () {
            console.error("网络错误，更新主题偏好失败。");
        };
        xhr.send("theme=" + encodeURIComponent(theme));
    }

    function applySystemThemePreference() {
        const themeSelect = document.getElementById('theme_select');
        if (!themeSelect) return;
        const currentSelectedTheme = themeSelect.value;
        if (currentSelectedTheme === 'auto') {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.setAttribute('data-theme', 'dark');
            } else {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        } else {
            document.documentElement.setAttribute('data-theme', currentSelectedTheme);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        applySystemThemePreference();
        const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        if (darkModeMediaQuery.addEventListener) {
            darkModeMediaQuery.addEventListener('change', applySystemThemePreference);
        } else if (darkModeMediaQuery.addListener) {
            darkModeMediaQuery.addListener(applySystemThemePreference);
        }

        // 新增：添加窗口大小调整的事件监听器，以处理视图切换时的状态清理
        window.addEventListener('resize', handleResize);

        // 关键修复：移除之前在移动端加载时错误添加 'collapsed' class 的逻辑。
        // CSS 本身已处理在移动端默认隐藏侧边栏，无需额外的 JS 操作。
    });
</script>
</body>
</html>
