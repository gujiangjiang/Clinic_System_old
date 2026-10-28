<?php
// 文件路径: app/controllers/AdminController.php
// 描述: 管理员模块的控制器 (版本16 - 修正编辑科室时的页面标题)

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Department.php';
require_once __DIR__ . '/../models/Setting.php'; 
require_once __DIR__ . '/../models/LabTestCategory.php'; 
require_once __DIR__ . '/../models/ImagingExamCategory.php';
require_once __DIR__ . '/../models/LabTestItem.php';
require_once __DIR__ . '/../models/ImagingExamItem.php';
require_once __DIR__ . '/../models/DrugCategory.php';
require_once __DIR__ . '/../models/Drug.php';
require_once __DIR__ . '/../models/DisposalItem.php';
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/database_helper.php'; 
require_once __DIR__ . '/../helpers/validation_helper.php';
// [新增] 引入新的Dashboard模型
require_once __DIR__ . '/../models/Dashboard.php';

// 全局加载选项数据，以便在多个函数中使用
$all_options_data_file = __DIR__ . '/../../config/options_data.php';
$all_options = [];
if (file_exists($all_options_data_file)) {
    $all_options = require $all_options_data_file;
} else {
    error_log("AdminController: CRITICAL - options_data.php not found at " . $all_options_data_file);
    // 提供一个最小的回退，以避免在依赖它的地方出现未定义索引的错误
    $all_options = [
        'user_titles' => [], // 旧的，将被替换
        'titles_doctor' => [], 'titles_nurse' => [], 'titles_technician' => [], 
        'titles_pharmacist' => [], 'titles_other' => [],
        'roles_requiring_title' => [],
        'role_to_titles_key_map' => []
    ];
}

/**
 * [关键修改] 显示全新的、数据驱动的管理员仪表盘。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_dashboard(PDO $pdo): void {
    if (!is_admin()) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); 
        exit;
    }
    $page_title = "管理员仪表盘";

    // 1. 实例化 DashboardModel
    $dashboardModel = new DashboardModel($pdo);

    // 2. 获取所有仪表盘所需的数据
    $today = date('Y-m-d');
    $today_registration_stats = $dashboardModel->getRegistrationStats($today);
    $today_revenue_stats = $dashboardModel->getRevenueStats($today);
    $system_entity_counts = $dashboardModel->getSystemEntityCounts();
    $weekly_trend_data = $dashboardModel->getWeeklyTrendData();

    // 3. 将所有获取到的数据传递给视图
    // PHP 8+ 可以使用 compact() 函数简化
    // extract(compact('today_registration_stats', 'today_revenue_stats', 'system_entity_counts', 'weekly_trend_data'));
    
    require_once __DIR__ . '/../views/admin/dashboard_view.php';
}

// --- 用户管理 ---
/**
 * 显示用户列表页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_users_list(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "用户管理";
    $users = [];
    if(function_exists('getAllUsersWithDetails')){
        $users = getAllUsersWithDetails($pdo); 
    } else if (function_exists('getAllUsers')) {
        $users = getAllUsers($pdo, true);
    } else {
        set_error_message("无法加载用户列表，用户模型函数缺失。");
        error_log("AdminController: getAllUsersWithDetails or getAllUsers function not found in User.php");
    }
    require_once __DIR__ . '/../views/admin/users_list_view.php';
}

/**
 * 显示添加新用户的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_user_form(PDO $pdo): void {
    global $all_options; // 使用全局加载的选项数据
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    unset($_SESSION['form_input_data']); 
    $page_title = "添加新用户";
    $departments = getAllDepartments($pdo, true); 
    // $roles 变量将由视图文件内部的 USER_ROLES 常量提供
    // 将职称相关数据传递给视图
    $view_data = [
        'departments' => $departments,
        'all_options' => $all_options // 传递整个选项数组，视图可以按需取用
    ];
    extract($view_data);
    require_once __DIR__ . '/../views/admin/user_form_view.php';
}

/**
 * 处理创建新用户的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_user(PDO $pdo): void {
    global $all_options; // 需要访问 roles_requiring_title
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $userData = [
            'username' => trim($_POST['username'] ?? ''),
            'password' => $_POST['password'] ?? '',
            'full_name' => trim($_POST['full_name'] ?? ''),
            'role' => $_POST['role'] ?? '',
            'title' => trim($_POST['title'] ?? ''), // 获取职称
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        
        // 根据角色处理科室
        if (defined('ROLE_DOCTOR') && $userData['role'] === ROLE_DOCTOR) {
            $userData['department_id'] = null; // 医生不使用主科室字段
            $assigned_department_ids = isset($_POST['departments']) && is_array($_POST['departments']) ? array_map('intval', $_POST['departments']) : [];
        } else {
            $userData['department_id'] = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
            $assigned_department_ids = []; // 非医生角色没有多科室分配
        }
        
        $_SESSION['form_input_data'] = $_POST; 

        if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
            set_error_message("用户名、密码、全名和角色为必填项。");
        } elseif (strlen($userData['password']) < 6) {
            set_error_message("密码长度至少为6位。");
        } elseif (in_array($userData['role'], $all_options['roles_requiring_title'] ?? []) && empty($userData['title'])) {
            set_error_message("当前选定角色需要填写职称。");
        } else {
            if (function_exists('createUser')) {
                try {
                    // 事务包裹「创建用户 + 分配医生科室」，失败时整体回滚，避免半创建状态
                    $pdo->beginTransaction();
                    $userId = createUser($pdo, $userData, $assigned_department_ids); 
                    $pdo->commit();
                    set_success_message("用户 '" . htmlspecialchars($userData['username']) . "' 创建成功！");
                    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
                    exit;
                } catch(Exception $e) {
                     if ($pdo->inTransaction()) { $pdo->rollBack(); }
                     // 捕获来自模型的异常，特别是用户名重复的
                     if(strpos($e->getMessage(), 'UNIQUE constraint failed: users.username') !== false || strpos($e->getMessage(), 'Duplicate entry') !== false) {
                         set_error_message("创建失败：用户名 \"" . htmlspecialchars($userData['username']) . "\" 已存在。");
                     } else {
                         set_error_message("创建用户失败，发生未知数据库错误。");
                     }
                }
            } else {
                 set_error_message("系统错误：用户创建功能不可用。");
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_user');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
    exit;
}

/**
 * 显示编辑用户的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $userId 要编辑的用户ID
 */
function admin_edit_user_form(PDO $pdo, ?int $userId): void {
    global $all_options;
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($userId === null || $userId <= 0) { set_error_message("无效的用户ID。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }
    
    $user = null;
    if(function_exists('getUserById')){
        $user = getUserById($pdo, $userId); 
    }
    if (!$user) { set_error_message("未找到ID为 " . htmlspecialchars($userId) . " 的用户。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }

    $is_editing_super_admin = (defined('SUPER_ADMIN_USERNAME') && $user['username'] === SUPER_ADMIN_USERNAME && defined('ROLE_ADMIN') && $user['role'] === ROLE_ADMIN);

    $page_title = "编辑用户: " . htmlspecialchars($user['username']);
    $departments = getAllDepartments($pdo, true); 
    
    $user_assigned_department_ids = [];
    if (defined('ROLE_DOCTOR') && $user['role'] === ROLE_DOCTOR) { 
        if(function_exists('getDoctorAssignedDepartmentIds')){
            $user_assigned_department_ids = getDoctorAssignedDepartmentIds($pdo, $userId);
        }
    }
    
    $view_data = [
        'user' => $user,
        'is_edit_mode' => true,
        'is_editing_super_admin' => $is_editing_super_admin,
        'departments' => $departments,
        'user_assigned_department_ids' => $user_assigned_department_ids,
        'all_options' => $all_options, // 传递整个选项数组
        'page_title' => $page_title
    ];
    extract($view_data);
    require_once __DIR__ . '/../views/admin/user_form_view.php';
}

/**
 * 处理更新用户信息的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_user(PDO $pdo): void {
    global $all_options;
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }
    
    $userId = null;
    if (isset($_GET['id']) && ctype_digit((string)$_GET['id'])) { 
        $userId = (int)$_GET['id'];
    }
    if ($userId === null && isset($_POST['user_id']) && ctype_digit((string)$_POST['user_id'])) {
        $userId = (int)$_POST['user_id'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId !== null && $userId > 0) {
        $editingUser = getUserById($pdo, $userId);
        if(!$editingUser){
            set_error_message("尝试更新的用户不存在 (ID: {$userId})。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
            exit;
        }
        $is_editing_super_admin = (defined('SUPER_ADMIN_USERNAME') && $editingUser['username'] === SUPER_ADMIN_USERNAME && defined('ROLE_ADMIN') && $editingUser['role'] === ROLE_ADMIN);

        // [关键修复] 收集所有要更新的数据，包括 username
        $userData = [
            'username' => trim($_POST['username'] ?? $editingUser['username']),
            'full_name' => trim($_POST['full_name'] ?? $editingUser['full_name']),
            'title' => trim($_POST['title'] ?? $editingUser['title']),
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : $editingUser['is_active'],
        ];

        $new_role = $_POST['role'] ?? $editingUser['role'];
        if (!$is_editing_super_admin) {
            $userData['role'] = $new_role;
        } elseif ($new_role !== ROLE_ADMIN) {
            set_error_message("不能修改超级管理员的角色。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
            exit;
        }
        // 如果角色是超级管理员，则强制角色为admin
        if ($is_editing_super_admin) {
            $userData['role'] = ROLE_ADMIN;
        }

        // 服务端强制保护超级管理员核心属性：
        // settings.admin_username 与 users.username 双源校验依赖固定用户名，
        // 一旦改名或停用将导致管理员无法登录 / 无法修改密码
        if ($is_editing_super_admin) {
            if ($userData['username'] !== SUPER_ADMIN_USERNAME) {
                set_error_message("超级管理员的用户名不可修改。");
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
                exit;
            }
            if (isset($userData['is_active']) && (int)$userData['is_active'] !== 1) {
                set_error_message("超级管理员账户不可停用。");
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
                exit;
            }
        }


        // 根据角色处理科室
        if (defined('ROLE_DOCTOR') && $userData['role'] === ROLE_DOCTOR) {
            $userData['department_id'] = null; // 医生不使用主科室字段
            $assigned_department_ids = isset($_POST['departments']) && is_array($_POST['departments']) ? array_map('intval', $_POST['departments']) : [];
        } else {
            // 对于非医生角色，从 department_id 获取主科室
            $userData['department_id'] = isset($_POST['department_id']) ? (!empty($_POST['department_id']) ? (int)$_POST['department_id'] : null) : $editingUser['department_id'];
            $assigned_department_ids = []; // 非医生角色没有多科室分配
        }


        if (!empty($_POST['password'])) {
            if (strlen($_POST['password']) < 6) {
                set_error_message("密码长度至少为6位。");
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
                exit;
            }
            $userData['password'] = $_POST['password']; 
        }
        
        // [关键修复] 调用更新后的 updateUser 函数，并处理返回结果
        $update_result = updateUser($pdo, $userId, $userData, $assigned_department_ids);

        if ($update_result['success']) { 
            set_success_message($update_result['message']);
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        } else {
            set_error_message($update_result['message']);
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
        }
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
    exit;
}

/**
 * 处理删除用户的请求。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $userId 要删除的用户ID
 */
function admin_delete_user(PDO $pdo, ?int $userId): void {
    if (!is_admin()) {
        set_error_message("您没有权限执行此操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }

    $current_user_id = get_current_user_id();
    if ($userId === null || $userId <= 0) {
        set_error_message("无效的用户ID。");
    } elseif ($userId === $current_user_id) {
        set_error_message("不能删除当前登录的账户。");
    } else {
        $user_to_delete = getUserById($pdo, $userId);
        if (!$user_to_delete) {
            set_error_message("要删除的用户不存在 (ID: {$userId})。");
        } elseif (defined('SUPER_ADMIN_USERNAME') && $user_to_delete['username'] === SUPER_ADMIN_USERNAME && defined('ROLE_ADMIN') && $user_to_delete['role'] === ROLE_ADMIN) {
            set_error_message("不能删除系统默认的超级管理员账户。");
        } elseif (function_exists('deleteUser') && deleteUser($pdo, $userId)) {
            set_success_message("用户 '" . htmlspecialchars($user_to_delete['username']) . "' 已成功删除。");
        } else {
            set_error_message("删除用户失败：该用户可能存在关联的业务数据（如挂号、病历等）。可改为将其停用（取消「账户已激活」）代替删除。");
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
    exit;
}

/**
 * 显示管理员修改自身密码的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_change_admin_password_form(PDO $pdo): void {
    if (!is_admin()) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    $current_user_id = get_current_user_id();
    $current_user = null;
    if ($current_user_id !== null && function_exists('getUserById')) {
        $current_user = getUserById($pdo, $current_user_id);
    }

    if (!$current_user || !defined('SUPER_ADMIN_USERNAME') || $current_user['username'] !== SUPER_ADMIN_USERNAME || !defined('ROLE_ADMIN') || $current_user['role'] !== ROLE_ADMIN) {
         set_error_message("只有超级管理员账户 '" . SUPER_ADMIN_USERNAME . "' 才能通过此页面修改密码。");
         header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
         exit;
    }

    $page_title = "修改管理员密码";
    require_once __DIR__ . '/../views/admin/admin_change_password_form_view.php';
}

/**
 * 处理管理员修改自身密码的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_admin_password_action(PDO $pdo): void {
    if (!is_admin()) {
        set_error_message("您没有权限执行此操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }
    
    $current_user_id = get_current_user_id();
    $current_user_db_info = null;
    if ($current_user_id !== null && function_exists('getUserById')) {
        $current_user_db_info = getUserById($pdo, $current_user_id);
    }

    if (!$current_user_db_info || !defined('SUPER_ADMIN_USERNAME') || $current_user_db_info['username'] !== SUPER_ADMIN_USERNAME || !defined('ROLE_ADMIN') || $current_user_db_info['role'] !== ROLE_ADMIN) {
         set_error_message("密码修改操作权限验证失败。");
         header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
         exit;
    }
    $admin_user_id_from_users_table = $current_user_db_info['id'];


    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $old_password = $_POST['old_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
            set_error_message("所有密码字段均不能为空。");
        } elseif (strlen($new_password) < 6) {
            set_error_message("新密码长度至少为6位。");
        } elseif ($new_password !== $confirm_password) {
            set_error_message("新密码和确认密码不一致。");
        } else {
            $admin_settings = null;
            if (function_exists('getAdminLoginSettings')) { 
                $admin_settings = getAdminLoginSettings($pdo); 
            }
            if (!$admin_settings || empty($admin_settings['admin_password_hash'])) {
                 set_error_message("无法获取管理员原密码信息。");
                 header('Location: ' . APP_BASE_URL . 'index.php?page=admin_change_admin_password');
                 exit;
            }

            if (!verify_password($old_password, $admin_settings['admin_password_hash'])) {
                set_error_message("原密码不正确。");
            } else {
                $hashed_password = hash_password($new_password); 

                $pdo->beginTransaction();
                try {
                    if (function_exists('updateAdminPasswordInSettings')) { 
                        if(!updateAdminPasswordInSettings($pdo, SUPER_ADMIN_USERNAME, $hashed_password)){
                             throw new Exception("更新 settings 表中管理员密码失败。");
                        }
                    } else {
                        throw new Exception("Setting模型函数 updateAdminPasswordInSettings 未找到。");
                    }
                    
                    if ($admin_user_id_from_users_table && function_exists('updateUserPassword')) { 
                        if(!updateUserPassword($pdo, $admin_user_id_from_users_table, $hashed_password)){
                            throw new Exception("更新 users 表中管理员密码失败。");
                        }
                    } else {
                         error_log("严重警告：AdminController - 尝试更新 users 表中 admin 密码，但用户ID无效或函数缺失。Admin User ID: " . $admin_user_id_from_users_table);
                         throw new Exception("在 users 表中找不到管理员账户或更新函数缺失。");
                    }
                    
                    $pdo->commit();
                    set_success_message("管理员密码已成功更新！请使用新密码重新登录。");
                    destroy_login_session(); 
                    header('Location: ' . APP_BASE_URL . 'login.php');
                    exit;

                } catch (Exception $e) {
                    $pdo->rollBack();
                    error_log("更新管理员密码失败: " . $e->getMessage());
                    set_error_message("更新管理员密码时发生错误：" . $e->getMessage());
                }
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_change_admin_password');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
    exit;
}

/**
 * 显示系统设置表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_system_settings_form(PDO $pdo): void {
    if (!is_admin()) {
        set_error_message("您没有权限访问此页面。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    $page_title = "系统设置";
    $settings = null;
    if (function_exists('getSystemSettings')) { 
        $settings = getSystemSettings($pdo);
    } else {
        set_error_message("无法加载系统设置，模型函数缺失。");
        error_log("AdminController: getSystemSettings function not found in Setting.php");
    }
    if (!$settings) {
        $settings = [ 
            'hospital_name' => defined('APP_NAME') ? APP_NAME : '医院管理系统',
            'hospital_secondary_name' => '',
            'timezone' => date_default_timezone_get(), 
            'copyright_text' => (defined('APP_NAME') ? APP_NAME : '医院管理系统') . ' 版权所有',
            'hospital_logo_path' => ''
        ];
        if (!is_message_set('error')) {  // 使用新函数，而不是直接访问 $_SESSION
             set_info_message("系统设置尚未初始化，显示为默认值。");
        }
    }
    $timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
    require_once __DIR__ . '/../views/admin/system_settings_view.php'; 
}

/**
 * 处理更新系统设置的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_system_settings_action(PDO $pdo): void {
    if (!is_admin() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
        set_error_message("非法操作。");
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
        exit;
    }

    $settingsDataToUpdate = [ 
        'hospital_name' => trim($_POST['hospital_name'] ?? ''),
        'hospital_secondary_name' => trim($_POST['hospital_secondary_name'] ?? ''),
        'timezone' => $_POST['timezone'] ?? 'Asia/Shanghai',
        'copyright_text' => trim($_POST['copyright_text'] ?? ''),
    ];

// 首先，将目标路径构建为一个字符串
$upload_dir = defined('LOGO_UPLOAD_DIR') 
    ? LOGO_UPLOAD_DIR 
    : __DIR__ . '/../../public/storage/uploads/logos/';

// 接着，使用这个路径字符串来检查目录是否存在
if (!is_dir($upload_dir)) { 
    // 如果目录不存在，尝试使用该路径字符串来创建它
    // mkdir 的第三个参数 true 会递归创建所有不存在的父目录
    if (!mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) { // 创建后再次检查，确保万无一失
        set_error_message("LOGO上传目录配置错误或无法创建：" . htmlspecialchars($upload_dir));
        error_log("AdminController: LOGO upload directory is invalid or not creatable: " . $upload_dir);
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
        exit;
    }
}
    $upload_dir = rtrim($upload_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR; // 规范化路径

    $current_logo_filename_from_form = $_POST['current_logo_path'] ?? null;
    // 防路径穿越：只接受纯文件名（合法 LOGO 文件名不含目录分隔符或 ..），
    // 否则该值会参与 unlink() 与数据库写入
    if ($current_logo_filename_from_form !== null
        && (strpos($current_logo_filename_from_form, '/') !== false
            || strpos($current_logo_filename_from_form, '\\') !== false
            || strpos($current_logo_filename_from_form, '..') !== false)) {
        error_log("AdminController: 检测到非法的 LOGO 文件名输入，已忽略: " . $current_logo_filename_from_form);
        $current_logo_filename_from_form = null;
    }
    $logo_path_to_save_in_db = $current_logo_filename_from_form; 
    $logo_file_action_occurred = false; 
    $new_logo_uploaded_successfully = false;

    // 1. 处理新LOGO上传
    if (isset($_FILES['hospital_logo']) && $_FILES['hospital_logo']['error'] === UPLOAD_ERR_OK) {
        $logo_file_action_occurred = true; 
        $file_tmp_path = $_FILES['hospital_logo']['tmp_name'];
        $file_name_original = basename($_FILES['hospital_logo']['name']);
        $file_ext = strtolower(pathinfo($file_name_original, PATHINFO_EXTENSION));
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'svg'];
        $max_file_size = 2 * 1024 * 1024; 

        if (!in_array($file_ext, $allowed_extensions)) {
            append_error_message("LOGO上传失败：只允许 JPG, JPEG, PNG, GIF, SVG 文件类型。");
        } elseif ($_FILES['hospital_logo']['size'] > $max_file_size) {
            append_error_message("LOGO上传失败：文件大小不能超过 2MB。");
        } elseif (($content_check_error = validate_logo_upload_content($file_tmp_path, $file_ext)) !== null) {
            // 真实 MIME 校验 + SVG 脚本清洗，防止伪造扩展名或存储型 XSS
            append_error_message("LOGO上传失败：" . $content_check_error);
        } else {
            $new_logo_filename = uniqid('logo_', true) . '.' . $file_ext;
            $destination_path = $upload_dir . $new_logo_filename;

            if (move_uploaded_file($file_tmp_path, $destination_path)) {
                $new_logo_uploaded_successfully = true;
                if ($current_logo_filename_from_form && $current_logo_filename_from_form !== $new_logo_filename) {
                    $old_logo_full_path = $upload_dir . $current_logo_filename_from_form;
                    if (file_exists($old_logo_full_path)) {
                        if (!unlink($old_logo_full_path)) {
                            error_log("AdminController: 未能删除旧LOGO文件: " . $old_logo_full_path);
                        }
                    }
                }
                $logo_path_to_save_in_db = $new_logo_filename; 
            } else {
                append_error_message("LOGO上传失败：移动文件时发生错误。");
            }
        }
    } 
    
    // 2. 处理移除LOGO的请求 (只有在没有新LOGO成功上传时才执行此特定逻辑)
    if (isset($_POST['remove_logo']) && $_POST['remove_logo'] == '1' && !$new_logo_uploaded_successfully) { 
        $logo_file_action_occurred = true; 
        if ($current_logo_filename_from_form) { 
            $logo_to_delete_path = $upload_dir . $current_logo_filename_from_form;
            if (file_exists($logo_to_delete_path)) {
                if (!unlink($logo_to_delete_path)) {
                     error_log("AdminController: 未能删除LOGO文件 (用户勾选移除): " . $logo_to_delete_path);
                     append_error_message("无法删除旧的LOGO文件。");
                }
            }
            $logo_path_to_save_in_db = null; // 无论物理删除是否成功，都将数据库路径设为null
        } else { 
             $logo_path_to_save_in_db = null; 
        }
    }

    if ($logo_file_action_occurred) {
        $settingsDataToUpdate['hospital_logo_path'] = $logo_path_to_save_in_db;
    }

    if (empty($settingsDataToUpdate['hospital_name'])) {
        append_error_message("医院名称不能为空。");
    } 
    
    $db_update_success = false;
    if (function_exists('updateSystemSettings')) { 
        if (!empty($settingsDataToUpdate)) { 
            if (updateSystemSettings($pdo, $settingsDataToUpdate)) {
                $db_update_success = true;
                if (!is_message_set('error')) { 
                     set_success_message("系统设置更新成功！");
                } else { 
                    append_success_message("部分文本设置可能已更新。");
                }
            } else {
                append_error_message("更新系统设置数据库记录失败。");
            }
        } elseif (!is_message_set('error')) {
            set_info_message("没有需要更新的设置。");
        }
    } else {
         append_error_message("系统错误：无法更新设置，模型函数缺失。");
         error_log("AdminController: updateSystemSettings function not found in Setting.php");
    }

    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
    exit;
}
// --- 新增：处置项目管理 (Disposal Items Management) ---

/**
 * 显示处置项目列表页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_disposal_items_list(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "处置项目管理";
    $disposal_items = getAllDisposalItems($pdo); // 从 DisposalItem 模型获取
    require_once __DIR__ . '/../views/admin/disposal_items_list_view.php';
}

/**
 * 显示添加新处置项目的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_disposal_item_form(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    unset($_SESSION['form_input_data']);
    $page_title = "添加新处置项目";
    require_once __DIR__ . '/../views/admin/disposal_item_form_view.php';
}

/**
 * 处理创建新处置项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_disposal_item_action(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $current_user_id = get_current_user_id();
        if ($current_user_id === null) {
            set_error_message("无法确定创建者身份，请重新登录。");
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_disposal_item');
            exit;
        }
        $itemData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'price' => $_POST['price'] ?? '0.00',
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'created_by_user_id' => $current_user_id,
        ];
        $_SESSION['form_input_data'] = $_POST;

        if (empty($itemData['name'])) { 
            set_error_message("处置项目名称不能为空。");
        } elseif (!is_numeric($itemData['price']) || (float)$itemData['price'] < 0) {
            set_error_message("价格必须为有效的非负数字。");
        } else {
            $itemId = createDisposalItem($pdo, $itemData);
            if ($itemId) {
                set_success_message("处置项目 '" . htmlspecialchars($itemData['name']) . "' 创建成功！");
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items');
                exit;
            } else {
                set_error_message("创建处置项目失败。可能是名称已存在或数据库错误。");
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_disposal_item');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items');
    exit;
}

/**
 * 显示编辑处置项目的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $itemId 要编辑的项目ID
 */
function admin_edit_disposal_item_form(PDO $pdo, ?int $itemId): void {
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($itemId === null || $itemId <= 0) { set_error_message("无效的处置项目ID。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items'); exit; }
    
    $item = getDisposalItemById($pdo, $itemId);
    if (!$item) { set_error_message("未找到ID为 " . htmlspecialchars($itemId) . " 的处置项目。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items'); exit; }

    $page_title = "编辑处置项目: " . htmlspecialchars($item['name']);
    require_once __DIR__ . '/../views/admin/disposal_item_form_view.php';
}

/**
 * 处理更新处置项目信息的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_disposal_item_action(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) { 
        $itemId = (int)$_GET['id'];
        
        $itemData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'price' => $_POST['price'] ?? null, // 价格可以为null，如果模型允许，或在模型中处理
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null,
        ];
         // 如果价格未提供或无效，则不包含在更新数据中
        if ($itemData['price'] !== null && (!is_numeric($itemData['price']) || (float)$itemData['price'] < 0)) {
            set_error_message("价格必须为有效的非负数字。");
             header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_disposal_item&id=' . $itemId);
            exit;
        }
        if ($itemData['price'] === null) unset($itemData['price']);


        if ($itemData['is_active'] === null) unset($itemData['is_active']);
        $_SESSION['form_input_data'] = $_POST; 

        if (empty($itemData['name'])) {
            set_error_message("处置项目名称不能为空。");
        } else {
            if (updateDisposalItem($pdo, $itemId, $itemData)) { 
                set_success_message("处置项目信息更新成功！");
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items');
                exit;
            } else {
                set_error_message("更新处置项目信息失败。可能是名称已存在或数据库错误。");
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_disposal_item&id=' . $itemId);
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items');
    exit;
}

/**
 * 处理删除处置项目的请求。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $itemId 要删除的项目ID
 */
function admin_delete_disposal_item_action(PDO $pdo, ?int $itemId): void {
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items'); exit; }
    
    if ($itemId === null || $itemId <= 0) {
        set_error_message("无效的处置项目ID。");
    } else {
        if (deleteDisposalItem($pdo, $itemId)) { 
            set_success_message("处置项目 ID " . htmlspecialchars($itemId) . " 已成功删除。");
        } else {
            set_error_message("删除处置项目 ID " . htmlspecialchars($itemId) . " 失败 (可能已被使用或数据库错误)。");
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_disposal_items');
    exit;
}

// --- 科室管理 (Department Management) ---

/**
 * 显示科室列表页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_departments_list(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "科室管理";
    $departments = [];
    if (function_exists('getAllDepartments')) { // 确保模型函数存在
        $departments = getAllDepartments($pdo); 
    } else {
        set_error_message("无法加载科室列表，科室模型函数缺失。");
        error_log("AdminController: getAllDepartments function not found in Department.php");
    }
    require_once __DIR__ . '/../views/admin/departments_list_view.php';
}

/**
 * 显示添加新科室的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_department_form(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    unset($_SESSION['form_input_data']);
    $page_title = "添加新科室";
    require_once __DIR__ . '/../views/admin/department_form_view.php';
}

/**
 * 处理创建新科室的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_department_action(PDO $pdo): void {
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $departmentData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'type' => $_POST['type'] ?? 'outpatient', 
            'registration_fee' => $_POST['registration_fee'] ?? '0.00', 
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $_SESSION['form_input_data'] = $_POST;

        if (empty($departmentData['name']) || empty($departmentData['type'])) {
            set_error_message("科室名称和类型不能为空。");
        } elseif (!in_array($departmentData['type'], ['outpatient', 'emergency'])) {
            set_error_message("无效的科室类型选择。");
        } elseif (!is_numeric($departmentData['registration_fee']) || (float)$departmentData['registration_fee'] < 0) {
            set_error_message("挂号费必须为有效的非负数字。");
        } else {
            if (function_exists('createDepartment')) {
                $departmentId = createDepartment($pdo, $departmentData); 
                if ($departmentId) {
                    set_success_message("科室 '" . htmlspecialchars($departmentData['name']) . "' 创建成功！");
                    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
                    exit;
                } else { 
                    set_error_message("创建科室失败。可能是名称已存在或数据库错误。");
                 }
            } else { 
                set_error_message("系统错误：科室创建功能不可用。");
                error_log("AdminController: createDepartment function not found in Department.php");
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_department');
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
    exit;
}

/**
 * 显示编辑科室的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $departmentId 要编辑的科室ID
 */
function admin_edit_department_form(PDO $pdo, ?int $departmentId): void {
    if (!is_admin()) { set_error_message("您没有权限访问此页面。"); header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($departmentId === null || $departmentId <= 0) { set_error_message("无效的科室ID。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments'); exit; }
    
    $department = null;
    if (function_exists('getDepartmentById')) {
        $department = getDepartmentById($pdo, $departmentId); 
    }
    if (!$department) { set_error_message("未找到ID为 " . htmlspecialchars($departmentId) . " 的科室。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments'); exit; }

    $page_title = "编辑科室: " . htmlspecialchars($department['name']); // 为编辑操作设置正确的标题
    $is_edit_mode = true; // 明确告知视图是编辑模式
    
    // 将 $department, $page_title, $is_edit_mode 传递给视图
    require_once __DIR__ . '/../views/admin/department_form_view.php';
}

/**
 * 处理更新科室信息的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_department_action(PDO $pdo): void {
    // ... (此函数与v15版本相同，您之前选择的代码块属于此函数，保持不变) ...
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments'); exit; }
    $departmentId = null;
    if (isset($_GET['id']) && ctype_digit((string)$_GET['id'])) { $departmentId = (int)$_GET['id']; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $departmentId !== null && $departmentId > 0) {
        $departmentData = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'type' => $_POST['type'] ?? null, 
            'registration_fee' => $_POST['registration_fee'] ?? null, 
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null,
        ];
        if ($departmentData['is_active'] === null) unset($departmentData['is_active']);
        if ($departmentData['type'] !== null && !in_array($departmentData['type'], ['outpatient', 'emergency'])) { unset($departmentData['type']); }
        if ($departmentData['registration_fee'] !== null) {
            if (!is_numeric($departmentData['registration_fee']) || (float)$departmentData['registration_fee'] < 0) {
                set_error_message("挂号费必须为有效的非负数字。");
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_department&id=' . $departmentId);
                exit;
            }
        } else { unset($departmentData['registration_fee']);}
        $_SESSION['form_input_data'] = $_POST;
        if (empty($departmentData['name'])) {
            set_error_message("科室名称不能为空。");
        } else {
            if (function_exists('updateDepartment')) {
                if (updateDepartment($pdo, $departmentId, $departmentData)) { 
                    set_success_message("科室信息更新成功！");
                    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
                    exit;
                } else { 
                    set_error_message("更新科室信息失败。可能是名称已存在或数据库错误。");
                 }
            } else { 
                set_error_message("系统错误：科室更新功能不可用。");
                error_log("AdminController: updateDepartment function not found in Department.php");
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_department&id=' . $departmentId);
        exit;
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
    exit;
}

/**
 * 处理删除科室的请求。
 * @param PDO $pdo PDO数据库连接对象
 * @param int|null $departmentId 要删除的科室ID
 */
function admin_delete_department_action(PDO $pdo, ?int $departmentId): void {
    if (!is_admin()) { set_error_message("您没有权限执行此操作。"); header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments'); exit; }
    
    if ($departmentId === null || $departmentId <= 0) {
        set_error_message("无效的科室ID。");
    } else {
        if (function_exists('deleteDepartment') && deleteDepartment($pdo, $departmentId)) { 
            set_success_message("科室 ID " . htmlspecialchars($departmentId) . " 已成功删除。");
        } else {
            set_error_message("删除科室 ID " . htmlspecialchars($departmentId) . " 失败。可能仍有用户或预约关联到此科室。");
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_departments');
    exit;
}
?>
