<?php
/**
 * 文件路径: public/index.php
 * 描述: 应用程序的统一入口文件 (前端控制器)。
 * [最终版] 此文件已完全拆分，仅负责引导和分发请求。
 */

// --- 1. 核心依赖加载 ---
// 加载应用基础配置 (如数据库连接信息, APP_BASE_URL) 并启动会话
require_once __DIR__ . '/../config/app.php';

// 加载所有助手函数
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/helpers/datetime_helper.php';
require_once __DIR__ . '/../app/helpers/message_helper.php';
require_once __DIR__ . '/../app/helpers/status_helper.php';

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

// [关键修改] 加载核心路由器和动作处理器
require_once __DIR__ . '/../app/core/router.php';
require_once __DIR__ . '/../app/core/action_handler.php';


// --- 2. 初始化与预处理 ---
$pdo = get_pdo_connection();
if (!$pdo) {
    die("数据库连接失败。");
}

// 检查系统安装状态和用户登录状态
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

// --- 3. 动作请求处理 (Action Handling) ---
// [关键修改] 将动作处理逻辑委托给 action_handler.php
if (strpos($page, '_action') !== false) {
    handle_action_request($page, $pdo);
    exit;
}

// --- 4. 页面渲染流程 ---
// 对于需要渲染完整页面的请求

// 打印请求的特殊处理
if ($page === 'doctor_print_medical_record') {
    if (!is_logged_in() || !user_has_role('doctor')) {
        die('权限不足。');
    }
    doctor_print_medical_record_page($pdo);
    exit;
}

// 登录和设置页面是特例，它们有自己的完整HTML，不需要通用布局
if ($page === 'login' || $page === 'setup_admin') {
    header('Location: ' . APP_BASE_URL . ($page === 'login' ? 'login.php' : 'setup_admin.php'));
    exit;
}

// 除上述特例外，所有页面都需要登录
require_login();

// 准备视图所需的数据
$user_role = get_current_user_role();
$page_titles = StatusHelper::get_page_title_map();
$page_title = $page_titles[$page] ?? ucfirst(str_replace(['_', '-'], ' ', $page));

// 定义页面专属的CSS和JS资源
$page_specific_stylesheets = [];
$page_specific_scripts = [];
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

// --- 渲染 ---
// 1. 引入通用头部
require_once __DIR__ . '/../app/views/layouts/header.php';

// 2. 调用路由器来处理请求并输出核心内容
route_request($page, $pdo, $user_role);

// 3. 引入通用尾部
require_once __DIR__ . '/../app/views/layouts/footer.php';
