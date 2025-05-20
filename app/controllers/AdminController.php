<?php
// 文件路径: app/controllers/AdminController.php
// 描述: 管理员模块的控制器 (版本3 - 添加系统设置处理)

// 引入模型
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Setting.php'; // 新增 Setting 模型
// 引入认证辅助函数
require_once __DIR__ . '/../helpers/auth_helper.php';

/**
 * 显示管理员仪表盘页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_dashboard(PDO $pdo): void {
    $page_title = "管理员仪表盘";
    require_once __DIR__ . '/../views/admin/dashboard_view.php';
}

// --- 用户管理函数 ---
/**
 * 显示用户管理页面 (用户列表)。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_users_list(PDO $pdo): void {
    $page_title = "用户管理";
    $users = getAllUsers($pdo);
    require_once __DIR__ . '/../views/admin/users_list_view.php';
}

/**
 * 显示添加新用户表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_add_user_form(PDO $pdo): void {
    $page_title = "添加新用户";
    // 为用户表单准备科室数据
    if (function_exists('getAllDepartments')) { // 确保 Department 模型函数可用
        $departments = getAllDepartments($pdo, true); // 获取激活的科室
    } else {
        $departments = [];
        error_log("AdminController: getAllDepartments 函数未找到。");
    }
    // $user (空), $departments 将被 user_form_view.php 使用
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
            'department_id' => !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null,
            'title' => trim($_POST['title'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'theme_preference' => $_POST['theme_preference'] ?? 'auto'
        ];

        $_SESSION['form_input_data'] = $_POST; // 保存POST数据以便回填

        if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
            $_SESSION['error_message'] = "用户名、密码、全名和角色不能为空。";
        } elseif (strlen($userData['password']) < 6) {
            $_SESSION['error_message'] = "密码长度至少为6位。";
        } elseif ($userData['password'] !== $userData['confirm_password']) {
            $_SESSION['error_message'] = "两次输入的密码不匹配。";
        } else {
            unset($userData['confirm_password']);
            $userId = createUser($pdo, $userData);

            if ($userId) {
                $_SESSION['success_message'] = "用户 '" . htmlspecialchars($userData['username']) . "' 创建成功！ID: " . $userId;
                unset($_SESSION['form_input_data']); // 成功后清除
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
    if ($user['username'] === 'admin') { // 超级管理员 'admin' 不应通过此表单编辑
         $_SESSION['error_message'] = "超级管理员账户不能通过此界面编辑。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }

    $page_title = "编辑用户: " . htmlspecialchars($user['username']);
    if (function_exists('getAllDepartments')) {
        $departments = getAllDepartments($pdo, true);
    } else {
        $departments = [];
        error_log("AdminController: getAllDepartments 函数未找到。");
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
            'department_id' => array_key_exists('department_id', $_POST) ? (!empty($_POST['department_id']) ? (int)$_POST['department_id'] : null) : $originalUser['department_id'],
            'title' => array_key_exists('title', $_POST) ? trim($_POST['title']) : $originalUser['title'],
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : $originalUser['is_active'],
            'theme_preference' => $_POST['theme_preference'] ?? $originalUser['theme_preference']
        ];

        if (!empty($_POST['password'])) {
            if (strlen($_POST['password']) < 6) {
                $_SESSION['error_message'] = "密码长度至少为6位。";
                $_SESSION['form_input_data'] = $_POST; // 保存输入以便回填
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
                exit;
            }
            $userData['password'] = $_POST['password'];
        }

        if (updateUser($pdo, $userId, $userData)) {
            $_SESSION['success_message'] = "用户 '" . htmlspecialchars($originalUser['username']) . "' 信息更新成功！";
            unset($_SESSION['form_input_data']);
        } else {
            $_SESSION['error_message'] = "更新用户 '" . htmlspecialchars($originalUser['username']) . "' 信息失败。";
            $_SESSION['form_input_data'] = $_POST;
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); // 或者重定向回编辑页如果失败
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
        } elseif ($userId == get_current_user_id()) { // 假设管理员的user_id不是0，而是从users表来的
             $_SESSION['error_message'] = "不能删除当前登录的账户。";
        } else {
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
    $settings = getSystemSettings($pdo); // 从模型获取当前设置
    if (!$settings) {
        // 理论上 settings 表总应该有记录
        $_SESSION['error_message'] = "无法加载系统设置。请联系技术支持。";
        // 可以考虑重定向到仪表盘或显示一个更严重的错误页面
    }
    // $settings 将在视图文件中可用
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
            'timezone' => $_POST['timezone'] ?? date_default_timezone_get(), // 默认使用当前PHP时区
        ];

        // LOGO上传处理
        $upload_dir = PROJECT_ROOT . '/public/storage/uploads/logos/'; // 使用之前定义的 PROJECT_ROOT
        $current_logo_path = getSystemSettings($pdo)['hospital_logo_path'] ?? null; // 获取当前logo路径

        // 确保上传目录存在且可写
        if (!is_dir($upload_dir)) {
            if (!mkdir($upload_dir, 0755, true)) {
                $_SESSION['error_message'] = "错误：无法创建LOGO上传目录 '{$upload_dir}'。请检查权限。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
                exit;
            }
        }
        if (!is_writable($upload_dir)) {
             $_SESSION['error_message'] = "错误：LOGO上传目录 '{$upload_dir}' 不可写。请检查权限。";
             header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
             exit;
        }


        if (isset($_FILES['hospital_logo']) && $_FILES['hospital_logo']['error'] === UPLOAD_ERR_OK) {
            $file_tmp_path = $_FILES['hospital_logo']['tmp_name'];
            $file_name = $_FILES['hospital_logo']['name'];
            $file_size = $_FILES['hospital_logo']['size'];
            $file_type = $_FILES['hospital_logo']['type'];
            $file_extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'svg'];
            $max_file_size = 2 * 1024 * 1024; // 2MB

            if (!in_array($file_extension, $allowed_extensions)) {
                $_SESSION['error_message'] = "LOGO上传失败：仅允许 JPG, JPEG, PNG, GIF, SVG 文件类型。";
            } elseif ($file_size > $max_file_size) {
                $_SESSION['error_message'] = "LOGO上传失败：文件大小不能超过 2MB。";
            } else {
                // 生成一个唯一的文件名以避免冲突
                $new_file_name = uniqid('logo_', true) . '.' . $file_extension;
                $destination_path = $upload_dir . $new_file_name;

                if (move_uploaded_file($file_tmp_path, $destination_path)) {
                    // 上传成功，删除旧LOGO（如果存在且不同）
                    if ($current_logo_path && file_exists($upload_dir . $current_logo_path) && $current_logo_path !== $new_file_name) {
                        unlink($upload_dir . $current_logo_path);
                    }
                    $settingsData['hospital_logo_path'] = $new_file_name; // 保存新的文件名到数据库
                } else {
                    $_SESSION['error_message'] = "LOGO上传失败：移动文件时发生错误。";
                }
            }
        } elseif (isset($_POST['remove_logo']) && $_POST['remove_logo'] == '1') {
            // 如果用户选择移除LOGO
            if ($current_logo_path && file_exists($upload_dir . $current_logo_path)) {
                unlink($upload_dir . $current_logo_path);
            }
            $settingsData['hospital_logo_path'] = ''; // 清空数据库中的路径
        }
        // 如果没有新LOGO上传，也没有移除请求，则不更新 hospital_logo_path 字段 (除非它在 $settingsData 中被明确设置)

        // 基本验证
        if (empty($settingsData['hospital_name'])) {
            $_SESSION['error_message'] = "医院名称不能为空。";
        } else {
            if (updateSystemSettings($pdo, $settingsData)) {
                $_SESSION['success_message'] = "系统设置更新成功！";
                // 更新会话中的医院名称等信息，如果它们被用在布局中
                // define() 过的常量不会被更新，需要重新加载页面或用其他方式处理
                // 这里可以考虑在 index.php 重新从数据库读取设置
            } else {
                $_SESSION['error_message'] = "系统设置更新失败。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
        exit;
    } else {
        // 非POST请求，重定向回设置页面
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_system_settings');
        exit;
    }
}

?>
