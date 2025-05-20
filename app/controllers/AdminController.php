<?php
// 文件路径: app/controllers/AdminController.php
// 描述: 管理员模块的控制器 (版本5 - 处理医生多科室选择)

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Setting.php';
require_once __DIR__ . '/../models/Department.php'; // 确保科室模型已引入
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示管理员仪表盘页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_dashboard(PDO $pdo): void {
    $page_title = "管理员仪表盘";
    require_once __DIR__ . '/../views/admin/dashboard_view.php';
}

/**
 * 显示用户管理页面 (用户列表)。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_users_list(PDO $pdo): void {
    $page_title = "用户管理";
    $users = getAllUsers($pdo); // User.php 中的 getAllUsers 可能需要更新以显示多科室信息或主科室
    require_once __DIR__ . '/../views/admin/users_list_view.php';
}

/**
 * 显示添加新用户表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_add_user_form(PDO $pdo): void {
    $page_title = "添加新用户";
    $departments = []; // 初始化为空数组
    if (function_exists('getAllDepartments')) { 
        $departments = getAllDepartments($pdo, true); // 获取所有激活的科室
    } else {
        error_log("AdminController: getAllDepartments 函数未找到。");
        $_SESSION['error_message'] = "无法加载科室列表，请联系管理员。";
    }
    // $user (空), $departments, $assigned_department_ids (空) 将被 user_form_view.php 使用
    $assigned_department_ids = []; // 添加模式下，医生已分配科室为空
    require_once __DIR__ . '/../views/admin/user_form_view.php';
}

/**
 * 处理添加新用户的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_create_user(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $userData = [
            'username' => trim($_POST['username'] ?? ''),
            'password' => $_POST['password'] ?? '',
            'confirm_password' => $_POST['confirm_password'] ?? '',
            'full_name' => trim($_POST['full_name'] ?? ''),
            'role' => $_POST['role'] ?? '',
            // 'department_id' 将由模型根据角色和多科室选择来决定
            'title' => trim($_POST['title'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0, 
            'theme_preference' => $_POST['theme_preference'] ?? 'auto'
        ];
        
        // 非医生角色的单科室ID
        $singleDepartmentId = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
        if ($userData['role'] !== 'doctor') {
            $userData['department_id'] = $singleDepartmentId;
        }


        // 医生角色的多科室ID数组
        $assignedDepartmentIds = [];
        if ($userData['role'] === 'doctor' && isset($_POST['departments']) && is_array($_POST['departments'])) {
            $assignedDepartmentIds = array_map('intval', $_POST['departments']);
        }

        $_SESSION['form_input_data'] = $_POST; 

        if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
            $_SESSION['error_message'] = "用户名、密码、全名和角色不能为空。";
        } elseif (strlen($userData['password']) < 6) {
            $_SESSION['error_message'] = "密码长度至少为6位。";
        } elseif ($userData['password'] !== $userData['confirm_password']) {
            $_SESSION['error_message'] = "两次输入的密码不匹配。";
        } else {
            unset($userData['confirm_password']);
            // 将 $assignedDepartmentIds 传递给 createUser 模型函数
            $userId = createUser($pdo, $userData, $assignedDepartmentIds); 

            if ($userId) {
                $_SESSION['success_message'] = "用户 '" . htmlspecialchars($userData['username']) . "' 创建成功！ID: " . $userId;
                unset($_SESSION['form_input_data']); 
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
                exit;
            } else {
                $_SESSION['error_message'] = "创建用户失败。可能是用户名已存在或数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_user');
        exit;
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }
}

/**
 * 显示编辑用户表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int|null $userId 要编辑的用户ID。
 */
function admin_edit_user_form(PDO $pdo, ?int $userId): void {
    if ($userId === null || $userId <= 0) {
        $_SESSION['error_message'] = "无效的用户ID。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }
    $user = getUserById($pdo, $userId);
    if (!$user) {
        $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($userId) . " 的用户。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }
    if ($user['username'] === 'admin') { 
         $_SESSION['error_message'] = "超级管理员账户不能通过此界面编辑。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }

    $page_title = "编辑用户: " . htmlspecialchars($user['username']);
    $departments = []; // 所有可用科室
    if (function_exists('getAllDepartments')) {
        $departments = getAllDepartments($pdo, true);
    } else {
        error_log("AdminController: getAllDepartments 函数未找到。");
        $_SESSION['error_message'] = "无法加载科室列表。";
    }

    $assigned_department_ids = []; // 该医生已分配的科室
    if ($user['role'] === 'doctor' && function_exists('getDoctorAssignedDepartmentIds')) {
        $assigned_department_ids = getDoctorAssignedDepartmentIds($pdo, $userId);
    }
    
    require_once __DIR__ . '/../views/admin/user_form_view.php';
}

/**
 * 处理更新用户信息的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_update_user(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $userId = (int)$_GET['id'];
        $originalUser = getUserById($pdo, $userId);
        if (!$originalUser) {
            $_SESSION['error_message'] = "更新失败：用户不存在。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
            exit;
        }
        if ($originalUser['username'] === 'admin') {
             $_SESSION['error_message'] = "超级管理员账户不能通过此界面更新。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
            exit;
        }

        $userData = [
            'full_name' => trim($_POST['full_name'] ?? $originalUser['full_name']),
            'role' => $_POST['role'] ?? $originalUser['role'],
            // 'department_id' 将由模型根据角色和多科室选择来决定
            'title' => array_key_exists('title', $_POST) ? trim($_POST['title']) : $originalUser['title'],
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : $originalUser['is_active'],
            'theme_preference' => $_POST['theme_preference'] ?? $originalUser['theme_preference']
        ];

        // 非医生角色的单科室ID
        $singleDepartmentId = !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null;
        if ($userData['role'] !== 'doctor') {
            $userData['department_id'] = $singleDepartmentId;
        }

        // 医生角色的多科室ID数组
        $assignedDepartmentIds = [];
        if ($userData['role'] === 'doctor' && isset($_POST['departments']) && is_array($_POST['departments'])) {
            $assignedDepartmentIds = array_map('intval', $_POST['departments']);
        } elseif ($userData['role'] === 'doctor' && !isset($_POST['departments'])) {
            // 如果是医生，但表单没有提交 departments[] (例如所有复选框都未选)，则视为空数组
            $assignedDepartmentIds = [];
        }


        if (!empty($_POST['password'])) {
            if (strlen($_POST['password']) < 6) {
                $_SESSION['error_message'] = "密码长度至少为6位。";
                $_SESSION['form_input_data'] = $_POST; 
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
                exit;
            }
            $userData['password'] = $_POST['password'];
        }

        // 将 $assignedDepartmentIds 传递给 updateUser 模型函数
        if (updateUser($pdo, $userId, $userData, $assignedDepartmentIds)) {
            $_SESSION['success_message'] = "用户 '" . htmlspecialchars($originalUser['username']) . "' 信息更新成功！";
            unset($_SESSION['form_input_data']);
        } else {
            $_SESSION['error_message'] = "更新用户 '" . htmlspecialchars($originalUser['username']) . "' 信息失败。";
            $_SESSION['form_input_data'] = $_POST;
        }
        // 重定向到用户列表页，或在失败时重定向回编辑页
        $redirect_page = isset($_SESSION['error_message']) ? 'admin_edit_user&id=' . $userId : 'admin_users';
        header('Location: ' . APP_BASE_URL . 'index.php?page=' . $redirect_page);
        exit;
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }
}

/**
 * 处理删除用户的请求。
 * @param PDO $pdo PDO数据库连接对象。
 * @param int|null $userId 要删除的用户ID。
 */
function admin_delete_user(PDO $pdo, ?int $userId): void {
    if ($userId === null || $userId <= 0) {
        $_SESSION['error_message'] = "无效的用户ID，无法删除。";
    } else {
        $user_to_delete = getUserById($pdo, $userId);
        if ($user_to_delete && $user_to_delete['username'] === 'admin') {
             $_SESSION['error_message'] = "不能删除超级管理员账户。";
        } elseif ($userId == get_current_user_id()) { 
             $_SESSION['error_message'] = "不能删除当前登录的账户。";
        } else {
            // 删除用户前，如果他是医生，其在 doctor_departments 的关联会通过外键的 ON DELETE CASCADE 自动清除
            if (deleteUser($pdo, $userId)) {
                $_SESSION['success_message'] = "用户 ID " . htmlspecialchars($userId) . " 已成功删除。";
            } else {
                $_SESSION['error_message'] = "删除用户 ID " . htmlspecialchars($userId) . " 失败。";
            }
        }
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
    exit;
}


// --- 系统设置函数 ---
/**
 * 显示系统设置表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_system_settings_form(PDO $pdo): void {
    $page_title = "系统设置";
    $settings = getSystemSettings($pdo);
    if (!$settings) {
        $_SESSION['error_message'] = "无法加载系统设置。请联系技术支持。";
    }
    require_once __DIR__ . '/../views/admin/system_settings_view.php';
}

/**
 * 处理系统设置更新的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_update_system_settings(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $settingsData = [
            'hospital_name' => trim($_POST['hospital_name'] ?? ''),
            'hospital_secondary_name' => trim($_POST['hospital_secondary_name'] ?? ''),
            'timezone' => $_POST['timezone'] ?? date_default_timezone_get(),
            'copyright_text' => trim($_POST['copyright_text'] ?? '')
        ];

        $upload_dir = PROJECT_ROOT . '/public/storage/uploads/logos/';
        $current_settings = getSystemSettings($pdo);
        $current_logo_path = $current_settings['hospital_logo_path'] ?? null;

        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0755, true)) {
                $_SESSION['error_message'] = "错误：无法创建LOGO上传目录 '{$upload_dir}'。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
                exit;
            }
        }
         if (!is_writable($upload_dir)) {
             $_SESSION['error_message'] = "错误：LOGO上传目录 '{$upload_dir}' 不可写。";
             header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
             exit;
        }

        if (isset($_FILES['hospital_logo']) && $_FILES['hospital_logo']['error'] === UPLOAD_ERR_OK) {
            $file_tmp_path = $_FILES['hospital_logo']['tmp_name'];
            $file_name = basename($_FILES['hospital_logo']['name']);
            $file_size = $_FILES['hospital_logo']['size'];
            $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'svg'];
            $max_file_size = 2 * 1024 * 1024; 

            if (!in_array($file_extension, $allowed_extensions)) {
                $_SESSION['error_message'] = "LOGO上传失败：仅允许 JPG, JPEG, PNG, GIF, SVG 文件类型。";
            } elseif ($file_size > $max_file_size) {
                $_SESSION['error_message'] = "LOGO上传失败：文件大小不能超过 2MB。";
            } else {
                $new_file_name = uniqid('logo_', true) . '.' . $file_extension;
                $destination_path = $upload_dir . $new_file_name;
                if (move_uploaded_file($file_tmp_path, $destination_path)) {
                    if ($current_logo_path && file_exists($upload_dir . $current_logo_path) && $current_logo_path !== $new_file_name) {
                        unlink($upload_dir . $current_logo_path);
                    }
                    $settingsData['hospital_logo_path'] = $new_file_name;
                } else {
                    $_SESSION['error_message'] = "LOGO上传失败：移动文件时发生错误。";
                }
            }
        } elseif (isset($_POST['remove_logo']) && $_POST['remove_logo'] == '1') {
            if ($current_logo_path && file_exists($upload_dir . $current_logo_path)) {
                unlink($upload_dir . $current_logo_path);
            }
            $settingsData['hospital_logo_path'] = '';
        }
        
        if (empty($settingsData['hospital_name'])) {
            $_SESSION['error_message'] = "医院名称不能为空。";
        } else {
            if (updateSystemSettings($pdo, $settingsData)) {
                $_SESSION['success_message'] = "系统设置更新成功！";
            } else {
                $_SESSION['error_message'] = "系统设置更新失败。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
        exit;
    } else {
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
        exit;
    }
}
?>
