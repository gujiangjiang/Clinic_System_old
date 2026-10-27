<?php
/**
 * 文件路径: public/index.php
 * 描述: 应用程序的统一入口文件 (前端控制器)。
 * [最终版] 此文件已完全拆分，仅负责引导和分发请求。
 */

// --- 1. 核心依赖加载 ---
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/helpers/datetime_helper.php';
require_once __DIR__ . '/../app/helpers/message_helper.php';
require_once __DIR__ . '/../app/helpers/csrf_helper.php';
require_once __DIR__ . '/../app/helpers/status_helper.php';
require_once __DIR__ . '/../app/helpers/asset_helper.php';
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
require_once __DIR__ . '/../app/core/router.php';
require_once __DIR__ . '/../app/core/action_handler.php';

// --- 2. 初始化与预处理 ---
$pdo = get_pdo_connection();
if (!$pdo) { die("数据库连接失败。"); }

try {
    if (!function_exists('getSystemSettings')) require_once __DIR__ . '/../app/models/Setting.php';
    $site_settings = getSystemSettings($pdo);
    if (!$site_settings || (int)$site_settings['initial_setup_complete'] === 0) {
        if (basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') {
            header('Location: ' . APP_BASE_URL . 'setup_admin.php');
            exit;
        }
    } else {
        if (!empty($site_settings['timezone'])) date_default_timezone_set($site_settings['timezone']);
        define('HOSPITAL_NAME', $site_settings['hospital_name'] ?? APP_NAME);
        define('HOSPITAL_SECONDARY_NAME', $site_settings['hospital_secondary_name'] ?? '');
        $logo_filename = $site_settings['hospital_logo_path'] ?? '';
        define('HOSPITAL_LOGO_PATH', $logo_filename ? APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($logo_filename) : '');
        $copyright_text_from_db = $site_settings['copyright_text'] ?? '';
        define('COPYRIGHT_TEXT', (trim($copyright_text_from_db) !== '') ? $copyright_text_from_db : (HOSPITAL_NAME . ' 版权所有'));
    }
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'no such table') !== false || strpos($e->getMessage(), 'table or view not found') !== false) {
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
    die("检查系统配置时出错: " . $e->getMessage());
}

$page = $_GET['page'] ?? 'dashboard';

// --- API / AJAX 请求处理专区 ---
$api_routes = [
    'reception_ajax_search_patient',
    'reception_ajax_search_appointments',
    'reception_ajax_search_billing_info', // 新增：用于查询账单信息
    'search_icd_codes_action'
];

if (in_array($page, $api_routes)) {
    if (!is_logged_in()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['error' => '用户未登录或会话已过期']);
        exit;
    }

    switch ($page) {
        case 'reception_ajax_search_patient':
        case 'reception_ajax_search_appointments':
        case 'reception_ajax_search_billing_info': // 新增
            if (user_has_role('receptionist')) {
                // [关键修复] 实例化 ReceptionController 并调用其方法
                $receptionController = new ReceptionController($pdo);
                if (method_exists($receptionController, $page)) {
                    $receptionController->$page();
                } else {
                    http_response_code(404);
                    echo json_encode(['error' => 'API endpoint not found.']);
                }
            } else {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['error' => '权限不足']);
            }
            break;
        
        case 'search_icd_codes_action':
            if (user_has_role('doctor') || user_has_role('admin')) {
                search_icd_codes_action();
            } else {
                header('Content-Type: application/json; charset=utf-8');
                http_response_code(403);
                echo json_encode(['error' => '权限不足']);
            }
            break;
    }
    exit;
}


// --- 3. 动作请求处理 (Action Handling) ---
// [关键修复] 将 doctor_switch_department 也视为一个动作
$action_like_pages = ['doctor_switch_department'];
$is_action_request = (strpos($page, '_action') !== false) || in_array($page, $action_like_pages);

if ($is_action_request) {
    handle_action_request($page, $pdo);
    exit;
}

// --- 4. 页面渲染流程 ---
// 打印请求的特殊处理
if ($page === 'doctor_print_medical_record') {
    if (!is_logged_in() || !user_has_role('doctor')) { die('权限不足。'); }
    doctor_print_medical_record_page($pdo);
    exit;
}

// 登录和设置页面是特例
if ($page === 'login' || $page === 'setup_admin') {
    header('Location: ' . APP_BASE_URL . ($page === 'login' ? 'login.php' : 'setup_admin.php'));
    exit;
}

// 所有常规页面都需要登录
require_login();

// 准备视图所需的数据
$user_role = get_current_user_role();
$page_titles = StatusHelper::get_page_title_map();
$page_title = $page_titles[$page] ?? ucfirst(str_replace(['_', '-'], ' ', $page));

// 定义页面专属的CSS和JS资源
$page_specific_stylesheets = [];
$page_specific_scripts = [];
switch ($page) {
    // [关键修改] 为 admin_dashboard 添加专属资源
    case 'admin_dashboard':
        $page_specific_stylesheets[] = 'assets/css/admin_dashboard.css';
        $page_specific_scripts[] = 'assets/js/admin_dashboard.js';
        break;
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
    case 'reception_appointments':
        $page_specific_scripts[] = 'assets/js/appointment_list_view.js';
        break;
}

// --- 渲染 ---
require_once __DIR__ . '/../app/views/layouts/header.php';
route_request($page, $pdo, $user_role);
require_once __DIR__ . '/../app/views/layouts/footer.php';
