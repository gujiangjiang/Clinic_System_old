<?php
/**
 * -------------------------------------------------------------------------
 * 文件路径: public/index.php
 * 文件描述: 应用程序的统一入口文件 (前端控制器)。
 * [完整最终版] 实现了完整的路由逻辑和动态、页面专属的CSS/JS资源加载机制。
 * -------------------------------------------------------------------------
 */

// --- 1. 核心依赖加载 ---
// 加载应用基础配置 (如数据库连接信息, APP_BASE_URL) 并启动会话
require_once __DIR__ . '/../config/app.php';
// 加载各类助手函数
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/helpers/datetime_helper.php';
require_once __DIR__ . '/../app/helpers/message_helper.php';
require_once __DIR__ . '/../app/helpers/status_helper.php';

// --- 2. 控制器加载 ---
// 加载所有模块的控制器文件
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

// --- 3. 初始化 ---
// 获取数据库连接
$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

// 尝试从数据库获取并应用系统设置
$site_settings = [];
try {
    if (!function_exists('getSystemSettings')) {
        require_once __DIR__ . '/../app/models/Setting.php';
    }
    $site_settings = getSystemSettings($pdo);

    if (!$site_settings) {
        // 如果没有获取到设置，可能数据库为空或表不存在，检查是否是首次设置流程
        $page_for_setup = $_GET['page'] ?? '';
        if ($page_for_setup !== 'setup_admin' && basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') {
             header('Location: ' . APP_BASE_URL . 'setup_admin.php');
             exit;
        }
    } else {
        // 根据数据库设置，配置PHP的默认时区
        if (!empty($site_settings['timezone'])) {
            date_default_timezone_set($site_settings['timezone']);
        } else {
            date_default_timezone_set('Asia/Shanghai');
            error_log("警告：系统设置中未配置时区，已默认使用 Asia/Shanghai。请管理员在系统设置中配置。");
        }

        // 将常用系统设置定义为全局常量
        define('HOSPITAL_NAME', $site_settings['hospital_name'] ?? APP_NAME);
        define('HOSPITAL_SECONDARY_NAME', $site_settings['hospital_secondary_name'] ?? '');
        $logo_filename = $site_settings['hospital_logo_path'] ?? '';
        define('HOSPITAL_LOGO_PATH', $logo_filename ? APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($logo_filename) : '');
        $copyright_text_from_db = $site_settings['copyright_text'] ?? '';
        define('COPYRIGHT_TEXT', (trim($copyright_text_from_db) !== '') ? $copyright_text_from_db : (HOSPITAL_NAME . ' 版权所有'));

        // 检查系统是否完成了首次安装设置
        if ((int)$site_settings['initial_setup_complete'] === 0 && ($_GET['page'] ?? '') !== 'setup_admin' && basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') {
            header('Location: ' . APP_BASE_URL . 'setup_admin.php');
            exit;
        }
    }
} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误: " . $e->getMessage());
    // 如果是 'base table or view not found' 错误，很可能是未安装，引导至安装页面
    if (strpos($e->getMessage(), 'no such table') !== false || strpos($e->getMessage(), 'table or view not found') !== false) {
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
    die("检查系统配置时出错，请稍后重试或联系管理员。");
}

$page = $_GET['page'] ?? 'dashboard';

// --- API请求处理专区 ---
$api_pages = ['search_icd_codes_action'];
if (in_array($page, $api_pages)) {
    if (!is_logged_in()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['error' => '用户未登录']);
        exit;
    }
    switch ($page) {
        case 'search_icd_codes_action':
            if (user_has_role('doctor') || user_has_role('admin')) {
                search_icd_codes_action();
            } else {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['error' => '权限不足']);
            }
            exit;
    }
}

// --- 4. 动作处理 (在输出任何HTML之前) ---
$is_action_request = strpos($page, '_action') !== false;
if ($is_action_request) {
    if (!is_logged_in()) {
        set_error_message("请先登录再执行操作。");
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }
    // 根据页面参数，分发到对应的动作处理函数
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
        // 其他角色动作
        case 'lab_technician_update_status_action': lab_technician_update_order_status_action($pdo); break;
        case 'lab_technician_submit_result_action': lab_technician_submit_result_action($pdo); break;
        case 'imaging_technician_update_status_action': imaging_technician_update_order_status_action($pdo); break;
        case 'imaging_technician_submit_report_action': imaging_technician_submit_report_action($pdo); break;
        case 'pharmacist_confirm_dispense_action': pharmacist_confirm_dispense_action($pdo); break;
        case 'nurse_save_vital_signs_action': nurse_save_vital_signs_action($pdo); break;
        case 'nurse_execute_disposal_action': nurse_execute_disposal_action($pdo); break;
    }
    exit;
}

// --- 5. 视图渲染准备 ---
if ($page === 'doctor_print_medical_record') { doctor_print_medical_record_page($pdo); exit; }

if ($page !== 'login' && $page !== 'setup_admin' && !is_logged_in()) {
    header('Location: ' . APP_BASE_URL . 'login.php');
    exit;
}

$user_role = get_current_user_role();
$current_user_id = get_current_user_id();

// 初始化页面专属资源数组
$page_specific_stylesheets = [];
$page_specific_scripts = [];

// 根据页面决定需要加载哪些专属资源
switch ($page) {
    case 'reception_billing':
        $page_specific_stylesheets[] = 'assets/css/billing_view.css';
        $page_specific_scripts[] = 'assets/js/billing_view.js';
        break;
    case 'doctor_consultation':
        $page_specific_stylesheets[] = 'assets/css/consultation_view.css';
        $page_specific_scripts[] = 'assets/js/consultation_view.js';
        break;
    case 'admin_add_user':
    case 'admin_edit_user':
        $page_specific_scripts[] = 'assets/js/user_form.js';
        break;
    case 'admin_system_settings':
        $page_specific_scripts[] = 'assets/js/system_settings.js';
        break;
    case 'reception_register':
        $page_specific_stylesheets[] = 'assets/css/register_view.css';
        $page_specific_scripts[] = 'assets/js/register_view.js';
        break;
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo htmlspecialchars($_SESSION['theme_preference'] ?? 'auto'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $page_titles = StatusHelper::get_page_title_map();
    $current_title = $page_titles[$page] ?? ucfirst(str_replace(['_', '-'], ' ', $page));
    ?>
    <title><?php echo htmlspecialchars(defined('HOSPITAL_NAME') ? HOSPITAL_NAME : APP_NAME); ?> - <?php echo htmlspecialchars($current_title); ?></title>
    
    <?php if (defined('HOSPITAL_LOGO_PATH') && HOSPITAL_LOGO_PATH): ?>
        <link rel="icon" href="<?php echo HOSPITAL_LOGO_PATH; ?>" type="image/x-icon">
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- 核心 CSS 文件 -->
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/form.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/form.css'); ?>">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/dashboard.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/dashboard.css'); ?>">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/toast.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/toast.css'); ?>">

    <!-- 加载页面特定的 CSS -->
    <?php foreach ($page_specific_stylesheets as $stylesheet): ?>
        <link rel="stylesheet" href="<?php echo APP_BASE_URL . htmlspecialchars($stylesheet); ?>?v=<?php echo filemtime(PROJECT_ROOT . '/public/' . $stylesheet); ?>">
    <?php endforeach; ?>

    <script>
        window.APP_BASE_URL = '<?php echo APP_BASE_URL; ?>';
    </script>
</head>
<body>
    <div class="page-wrapper">
        <aside class="sidebar">
            <div class="sidebar-header">
                <?php if (defined('HOSPITAL_LOGO_PATH') && HOSPITAL_LOGO_PATH): ?>
                    <img src="<?php echo HOSPITAL_LOGO_PATH; ?>?t=<?php echo time(); ?>" alt="<?php echo htmlspecialchars(HOSPITAL_NAME); ?> Logo" class="logo">
                <?php else: ?>
                    <div class="logo-placeholder"><?php echo htmlspecialchars(mb_substr(HOSPITAL_NAME, 0, 1, 'UTF-8')); ?></div>
                <?php endif; ?>
                <h3><?php echo htmlspecialchars(HOSPITAL_NAME); ?></h3>
                <?php if (defined('HOSPITAL_SECONDARY_NAME') && HOSPITAL_SECONDARY_NAME): ?>
                    <p><?php echo htmlspecialchars(HOSPITAL_SECONDARY_NAME); ?></p>
                <?php endif; ?>
            </div>
            <nav>
                <ul>
                    <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=dashboard" class="<?php echo ($page === 'dashboard') ? 'active' : ''; ?>">仪表盘</a></li>
                    <?php if (user_has_role('admin')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="<?php echo (strpos($page, 'admin_user') !== false || $page === 'admin_users' || $page === 'admin_change_admin_password') ? 'active' : ''; ?>">用户管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="<?php echo (strpos($page, 'admin_department') !== false || $page === 'admin_departments') ? 'active' : ''; ?>">科室管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="<?php echo (strpos($page, 'admin_item') !== false || strpos($page, 'admin_lab_test') !== false || strpos($page, 'admin_imaging_exam') !== false || strpos($page, 'admin_drug') !== false || strpos($page, 'admin_disposal') !== false || $page === 'admin_items_dashboard') ? 'active' : ''; ?>">项目与药品</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings" class="<?php echo ($page === 'admin_system_settings') ? 'active' : ''; ?>">系统设置</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('receptionist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_register" class="<?php echo ($page === 'reception_register') ? 'active' : ''; ?>">患者挂号</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_appointments" class="<?php echo ($page === 'reception_appointments') ? 'active' : ''; ?>">挂号管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" class="<?php echo ($page === 'reception_billing') ? 'active' : ''; ?>">患者缴费</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('doctor')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_dashboard" class="<?php echo (strpos($page, 'doctor_') !== false || $page === 'dashboard' || $page === 'doctor_print_medical_record') ? 'active' : ''; ?>">我的工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('lab_technician')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_dashboard" class="<?php echo (strpos($page, 'lab_technician_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">检验工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('radiology_technician')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_dashboard" class="<?php echo (strpos($page, 'imaging_technician_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">影像工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('pharmacist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_dashboard" class="<?php echo (strpos($page, 'pharmacist_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">药房工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('nurse')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=nurse_dashboard" class="<?php echo (strpos($page, 'nurse_') !== false || $page === 'dashboard') ? 'active' : ''; ?>">护士工作站</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </aside>

        <div class="main-content-wrapper">
            <header class="top-navbar">
                <div class="menu-toggle" onclick="toggleSidebar()">&#9776;</div>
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
                    // --- 视图路由 ---
                    if (user_has_role('admin')) {
                        switch ($page) {
                            case 'dashboard': admin_dashboard($pdo); break;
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
                            default: if ($page === 'dashboard') { admin_dashboard($pdo); } else { echo "页面未找到。"; } break;
                        }
                    } elseif (user_has_role('receptionist')) {
                        switch ($page) {
                            case 'dashboard':
                            case 'reception_register': reception_register_form($pdo); break;
                            case 'reception_appointments': reception_appointment_list($pdo); break;
                            case 'reception_billing': reception_billing_form($pdo); break;
                            default: reception_register_form($pdo); break;
                        }
                    } elseif (user_has_role('doctor')) {
                         switch ($page) {
                            case 'dashboard':
                            case 'doctor_dashboard': doctor_dashboard_or_select_department($pdo); break;
                            case 'doctor_switch_department': doctor_switch_department($pdo); break;
                            case 'doctor_patient_list': doctor_patient_list($pdo); break;
                            case 'doctor_consultation': doctor_consultation_page($pdo); break;
                            case 'doctor_show_transfer_form': doctor_show_transfer_department_form($pdo); break;
                            default: doctor_dashboard_or_select_department($pdo); break;
                        }
                    } elseif (user_has_role('lab_technician')) {
                        switch ($page) {
                            case 'dashboard':
                            case 'lab_technician_dashboard': lab_technician_dashboard($pdo); break;
                            case 'lab_technician_enter_result': lab_technician_enter_result_form($pdo); break;
                            default: lab_technician_dashboard($pdo); break;
                        }
                    } elseif (user_has_role('radiology_technician')) {
                        switch ($page) {
                            case 'dashboard':
                            case 'imaging_technician_dashboard': imaging_technician_dashboard($pdo); break;
                            case 'imaging_technician_enter_report': imaging_technician_enter_report_form($pdo); break;
                            default: imaging_technician_dashboard($pdo); break;
                        }
                    } elseif (user_has_role('pharmacist')) {
                        switch ($page) {
                            case 'dashboard':
                            case 'pharmacist_dashboard': pharmacist_dashboard($pdo); break;
                            case 'pharmacist_dispense_form': pharmacist_dispense_prescription_form($pdo); break;
                            default: pharmacist_dashboard($pdo); break;
                        }
                    } elseif (user_has_role('nurse')) {
                        switch ($page) {
                            case 'dashboard':
                            case 'nurse_dashboard': nurse_dashboard($pdo); break;
                            case 'nurse_patient_record': nurse_patient_record_page($pdo); break;
                            default: nurse_dashboard($pdo); break;
                        }
                    } else {
                        echo "<p>您的角色 (".htmlspecialchars($user_role ?? '未知').") 的专属页面正在建设中，或您无权访问当前页面。</p>";
                    }
                    ?>
                </div>
            </main>

            <footer class="footer">
                &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars(defined('COPYRIGHT_TEXT') ? COPYRIGHT_TEXT : ''); ?>
            </footer>
        </div>
    </div>

    <div id="toast-container"></div>

    <!-- 核心 JS 文件 -->
    <script src="<?php echo APP_BASE_URL; ?>assets/js/toast.js?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/js/toast.js'); ?>"></script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/main_layout.js?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/js/main_layout.js'); ?>"></script>

    <!-- 加载页面特定的 JS -->
    <?php foreach ($page_specific_scripts as $script): ?>
        <script src="<?php echo APP_BASE_URL . htmlspecialchars($script); ?>?v=<?php echo filemtime(PROJECT_ROOT . '/public/' . $script); ?>"></script>
    <?php endforeach; ?>

    <?php
    // --- 最终的Flash消息显示 ---
    display_flash_messages();
    ?>
</body>
</html>
