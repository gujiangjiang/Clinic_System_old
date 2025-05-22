<?php
// 文件路径: app/controllers/AdminController.php
// 描述: 管理员模块的控制器 (版本3 - 添加管理员自身密码修改功能)

require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../models/Department.php';
require_once __DIR__ . '/../models/Setting.php'; // 需要 Setting 模型来更新 settings 表
require_once __DIR__ . '/../helpers/auth_helper.php';
require_once __DIR__ . '/../helpers/database_helper.php'; // 需要 get_pdo_connection

/**
 * 显示管理员仪表盘。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_dashboard(PDO $pdo): void {
    if (!is_admin()) {
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); // 或者登录页
        exit;
    }
    $page_title = "管理员仪表盘";
    // 此处可以加载一些统计信息或快捷链接
    require_once __DIR__ . '/../views/admin/dashboard_view.php';
}

/**
 * 显示用户列表页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_users_list(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "用户管理";
    $users = getAllUsers($pdo); // 从 User 模型获取所有用户
    require_once __DIR__ . '/../views/admin/users_list_view.php';
}

/**
 * 显示添加新用户的表单页面。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_add_user_form(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    $page_title = "添加新用户";
    $departments = getAllDepartments($pdo, true); // 获取所有激活的科室用于下拉选择
    $roles = ['admin' => '管理员', 'receptionist' => '挂号收费员', 'doctor' => '医生', 'nurse' => '护士', 'lab_technician' => '检验技师', 'radiology_technician' => '影像技师', 'pharmacist' => '药剂师'];
    require_once __DIR__ . '/../views/admin/user_form_view.php';
}

/**
 * 处理创建新用户的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_create_user(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $userData = [
            'username' => trim($_POST['username'] ?? ''),
            'password' => $_POST['password'] ?? '',
            'full_name' => trim($_POST['full_name'] ?? ''),
            'role' => $_POST['role'] ?? '',
            'department_id' => !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null,
            'title' => trim($_POST['title'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $assigned_department_ids = isset($_POST['departments']) && is_array($_POST['departments']) ? array_map('intval', $_POST['departments']) : [];
        
        $_SESSION['form_input_data'] = $_POST; // 用于表单回填

        if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
            $_SESSION['error_message'] = "用户名、密码、全名和角色为必填项。";
        } elseif (strlen($userData['password']) < 6) {
            $_SESSION['error_message'] = "密码长度至少为6位。";
        } else {
            $userId = createUser($pdo, $userData, $assigned_department_ids); // createUser 在 User.php 模型中
            if ($userId) {
                $_SESSION['success_message'] = "用户 '" . htmlspecialchars($userData['username']) . "' 创建成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
                exit;
            } else {
                $_SESSION['error_message'] = "创建用户失败。可能是用户名已存在或数据库错误。";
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
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限访问此页面。"; header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); exit; }
    if ($userId === null || $userId <= 0) { $_SESSION['error_message'] = "无效的用户ID。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }
    
    $user = getUserById($pdo, $userId); // User.php 模型
    if (!$user) { $_SESSION['error_message'] = "未找到ID为 " . htmlspecialchars($userId) . " 的用户。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }

    // 不允许通过此表单编辑 admin 用户的核心信息（密码除外，密码有专门页面）
    if ($user['username'] === 'admin' && $user['role'] === 'admin' && $userId != get_current_user_id()) {
         // 可以允许admin编辑自己的非密码信息，但通常admin的信息是固定的
         // 此处逻辑是：如果编辑的是admin账户，且不是admin自己，则重定向。
         // 如果是admin自己，则允许进入编辑页，但密码修改应走专门流程。
    }
     // 如果是编辑admin账户，则不应允许修改其用户名和角色
    $is_editing_super_admin = ($user['username'] === 'admin' && $user['role'] === 'admin');


    $page_title = "编辑用户: " . htmlspecialchars($user['username']);
    $departments = getAllDepartments($pdo, true); // Department.php 模型
    $roles = ['admin' => '管理员', 'receptionist' => '挂号收费员', 'doctor' => '医生', 'nurse' => '护士', 'lab_technician' => '检验技师', 'radiology_technician' => '影像技师', 'pharmacist' => '药剂师'];
    $user_assigned_department_ids = [];
    if ($user['role'] === 'doctor') {
        $user_assigned_department_ids = getDoctorAssignedDepartmentIds($pdo, $userId);
    }
    require_once __DIR__ . '/../views/admin/user_form_view.php';
}

/**
 * 处理更新用户信息的请求。
 * @param PDO $pdo PDO数据库连接对象
 */
function admin_update_user(PDO $pdo): void {
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) { // 确保 user_id 从 POST 获取
        $userId = (int)$_POST['user_id'];
        
        // 获取当前被编辑的用户信息，以防止非法修改admin的用户名和角色
        $editingUser = getUserById($pdo, $userId);
        if(!$editingUser){
            $_SESSION['error_message'] = "尝试更新的用户不存在。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
            exit;
        }
        $is_editing_super_admin = ($editingUser['username'] === 'admin' && $editingUser['role'] === 'admin');

        $userData = [
            // 如果是编辑admin，则不允许通过此表单修改用户名和角色
            'full_name' => trim($_POST['full_name'] ?? ''),
            'department_id' => !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null,
            'title' => trim($_POST['title'] ?? ''),
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : null,
        ];
        // 只有当不是编辑超级管理员时，才允许修改角色
        if (!$is_editing_super_admin && isset($_POST['role'])) {
            $userData['role'] = $_POST['role'];
        }
        // 密码可选更新
        if (!empty($_POST['password'])) {
            if (strlen($_POST['password']) < 6) {
                $_SESSION['error_message'] = "密码长度至少为6位。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
                exit;
            }
            $userData['password'] = $_POST['password'];
        }
        if ($userData['is_active'] === null) unset($userData['is_active']);
        
        $assigned_department_ids = isset($_POST['departments']) && is_array($_POST['departments']) ? array_map('intval', $_POST['departments']) : [];

        $_SESSION['form_input_data'] = $_POST; // 用于表单回填

        if (empty($userData['full_name']) || (isset($userData['role']) && empty($userData['role'])) ) {
            $_SESSION['error_message'] = "全名和角色为必填项。";
        } else {
            if (updateUser($pdo, $userId, $userData, $assigned_department_ids)) { // updateUser 在 User.php 模型中
                $_SESSION['success_message'] = "用户信息更新成功！";
                unset($_SESSION['form_input_data']);
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
                exit;
            } else {
                $_SESSION['error_message'] = "更新用户信息失败。可能是数据库错误。";
            }
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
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
    if (!is_admin()) { $_SESSION['error_message'] = "您没有权限执行此操作。"; header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users'); exit; }
    
    $current_user_id = get_current_user_id();
    if ($userId === null || $userId <= 0) {
        $_SESSION['error_message'] = "无效的用户ID。";
    } elseif ($userId === $current_user_id) {
        $_SESSION['error_message'] = "不能删除当前登录的账户。";
    } else {
        $user_to_delete = getUserById($pdo, $userId);
        if ($user_to_delete && $user_to_delete['username'] === 'admin' && $user_to_delete['role'] === 'admin') {
            $_SESSION['error_message'] = "不能删除系统默认的超级管理员账户。";
        } elseif (deleteUser($pdo, $userId)) { // deleteUser 在 User.php 模型中
            $_SESSION['success_message'] = "用户 ID " . htmlspecialchars($userId) . " 已成功删除。";
        } else {
            $_SESSION['error_message'] = "删除用户 ID " . htmlspecialchars($userId) . " 失败。";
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
        $_SESSION['error_message'] = "您没有权限访问此页面。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
        exit;
    }
    // 确保当前登录的就是admin用户
    $current_user = getUserById($pdo, get_current_user_id());
    if (!$current_user || $current_user['username'] !== 'admin' || $current_user['role'] !== 'admin') {
         $_SESSION['error_message'] = "只有超级管理员账户 'admin' 才能通过此页面修改密码。";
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
        $_SESSION['error_message'] = "您没有权限执行此操作。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }
    // 再次确认当前登录的是admin
    $current_user_db_info = getUserById($pdo, get_current_user_id());
    if (!$current_user_db_info || $current_user_db_info['username'] !== 'admin' || $current_user_db_info['role'] !== 'admin') {
         $_SESSION['error_message'] = "密码修改操作权限验证失败。";
         header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
         exit;
    }
    $admin_user_id_from_users_table = $current_user_db_info['id'];


    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($new_password) || empty($confirm_password)) {
            $_SESSION['error_message'] = "新密码和确认密码均不能为空。";
        } elseif (strlen($new_password) < 6) {
            $_SESSION['error_message'] = "新密码长度至少为6位。";
        } elseif ($new_password !== $confirm_password) {
            $_SESSION['error_message'] = "新密码和确认密码不一致。";
        } else {
            $hashed_password = hash_password($new_password); // 来自 auth_helper.php

            $pdo->beginTransaction();
            try {
                // 1. 更新 settings 表中的 admin_password_hash
                $stmt_settings = $pdo->prepare("UPDATE settings SET admin_password_hash = :password_hash WHERE admin_username = 'admin'");
                $stmt_settings->execute([':password_hash' => $hashed_password]);

                // 2. 更新 users 表中 admin 用户的 password_hash
                // 确保我们有 admin 用户在 users 表中的正确ID
                if ($admin_user_id_from_users_table) {
                    $stmt_users = $pdo->prepare("UPDATE users SET password_hash = :password_hash WHERE id = :id AND username = 'admin' AND role = 'admin'");
                    $stmt_users->execute([':password_hash' => $hashed_password, ':id' => $admin_user_id_from_users_table]);
                    if ($stmt_users->rowCount() == 0) {
                        // 如果 users 表中没有 admin 记录或更新失败，这是一个严重问题，但 settings 表可能已更新
                        error_log("警告：尝试更新 users 表中 admin 密码失败，但 settings 表可能已更新。Admin User ID: " . $admin_user_id_from_users_table);
                        // 也可以选择回滚事务，但如果 settings 表更新成功，下次登录会用新密码，但 users 表还是旧的
                        // 保持一致性，如果 users 表更新失败，则回滚
                        // throw new Exception("更新 users 表中管理员密码失败。");
                    }
                } else {
                    // 理论上，如果能到这里，admin用户应该在users表中有记录
                    error_log("严重错误: 尝试更新 admin 密码，但在 users 表中找不到 admin 用户的ID。");
                    // throw new Exception("在 users 表中找不到管理员账户。");
                }
                
                $pdo->commit();
                $_SESSION['success_message'] = "管理员密码已成功更新！请使用新密码重新登录。";
                // 强制用户重新登录
                destroy_login_session(); // 销毁当前会话
                header('Location: ' . APP_BASE_URL . 'login.php');
                exit;

            } catch (Exception $e) {
                $pdo->rollBack();
                error_log("更新管理员密码失败: " . $e->getMessage());
                $_SESSION['error_message'] = "更新管理员密码时发生错误：" . $e->getMessage();
            }
        }
        // 如果有错误，重定向回密码修改表单
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_change_admin_password');
        exit;
    }
    // 如果不是POST请求，也重定向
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
