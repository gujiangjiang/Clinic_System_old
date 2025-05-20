<?php
// 文件路径: app/controllers/AdminController.php
// 描述: 管理员模块的控制器，处理相关逻辑 (版本2 - 包含用户CRUD操作)

// 引入用户模型，以便与用户数据交互
require_once __DIR__ . '/../models/User.php';
// 引入认证辅助函数 (用于密码哈希等)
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
    $users = getAllUsers($pdo);
    require_once __DIR__ . '/../views/admin/users_list_view.php';
}

/**
 * 显示添加新用户表单页面。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_add_user_form(PDO $pdo): void {
    $page_title = "添加新用户";
    // $departments = getAllDepartments($pdo); // 假设 Department 模型和函数已存在
    // $user (空) 和 $departments 将被 user_form_view.php 使用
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
            'confirm_password' => $_POST['confirm_password'] ?? '', // 用于验证
            'full_name' => trim($_POST['full_name'] ?? ''),
            'role' => $_POST['role'] ?? '',
            'department_id' => !empty($_POST['department_id']) ? (int)$_POST['department_id'] : null,
            'title' => trim($_POST['title'] ?? ''),
            'is_active' => isset($_POST['is_active']) ? 1 : 0, // 如果复选框被选中则为1，否则为0
            'theme_preference' => $_POST['theme_preference'] ?? 'auto'
        ];

        // 服务器端验证
        if (empty($userData['username']) || empty($userData['password']) || empty($userData['full_name']) || empty($userData['role'])) {
            $_SESSION['error_message'] = "用户名、密码、全名和角色不能为空。";
        } elseif (strlen($userData['password']) < 6) {
            $_SESSION['error_message'] = "密码长度至少为6位。";
        } elseif ($userData['password'] !== $userData['confirm_password']) {
            $_SESSION['error_message'] = "两次输入的密码不匹配。";
        } else {
            // 移除 confirm_password，因为它不存入数据库
            unset($userData['confirm_password']);
            $userId = createUser($pdo, $userData); // createUser 会哈希密码

            if ($userId) {
                $_SESSION['success_message'] = "用户 '" . htmlspecialchars($userData['username']) . "' 创建成功！ID: " . $userId;
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
                exit;
            } else {
                // createUser 函数内部会记录更详细的错误日志
                $_SESSION['error_message'] = "创建用户失败。可能是用户名已存在或数据库错误。请检查日志。";
            }
        }
        // 如果有错误，重定向回添加表单 (表单应能处理并显示旧的POST数据和错误信息)
        // 为了简单起见，这里我们让 user_form_view.php 处理 POST 数据的回填
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_add_user');
        exit;

    } else {
        // 非POST请求，重定向到用户列表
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
    if ($userId === null) {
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
    // 'admin' 角色的用户不应通过此表单编辑，以防普通管理员修改超级管理员
    if ($user['role'] === 'admin' && $user['username'] === 'admin') { // 假设 admin 超级管理员的 username 也是 admin
         $_SESSION['error_message'] = "超级管理员账户不能通过此界面编辑。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }


    $page_title = "编辑用户: " . htmlspecialchars($user['username']);
    // $departments = getAllDepartments($pdo); // 假设 Department 模型和函数已存在
    require_once __DIR__ . '/../views/admin/user_form_view.php'; // 使用同一个表单视图
}

/**
 * 处理更新用户信息的表单提交。
 * @param PDO $pdo PDO数据库连接对象。
 */
function admin_update_user(PDO $pdo): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['id'])) {
        $userId = (int)$_GET['id'];

        // 获取原始用户信息，以防某些字段未提交 (例如只修改了姓名)
        $originalUser = getUserById($pdo, $userId);
        if (!$originalUser) {
            $_SESSION['error_message'] = "更新失败：用户不存在。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
            exit;
        }
        // 防止编辑 admin 超级管理员
        if ($originalUser['role'] === 'admin' && $originalUser['username'] === 'admin') {
             $_SESSION['error_message'] = "超级管理员账户不能通过此界面更新。";
            header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
            exit;
        }


        $userData = [
            // 'username' 在编辑模式下通常不允许修改，或者需要特殊处理
            'full_name' => trim($_POST['full_name'] ?? $originalUser['full_name']),
            'role' => $_POST['role'] ?? $originalUser['role'],
            'department_id' => array_key_exists('department_id', $_POST) ? (!empty($_POST['department_id']) ? (int)$_POST['department_id'] : null) : $originalUser['department_id'],
            'title' => array_key_exists('title', $_POST) ? trim($_POST['title']) : $originalUser['title'],
            // is_active 的处理：如果复选框未提交，PHP的 $_POST 中不会有这个键。
            // 所以我们需要检查 'is_active_submitted' (一个隐藏字段) 来确定表单是否真的想把 is_active 设为0
            'is_active' => isset($_POST['is_active_submitted']) ? (isset($_POST['is_active']) ? 1 : 0) : $originalUser['is_active'],
            'theme_preference' => $_POST['theme_preference'] ?? $originalUser['theme_preference']
        ];

        // 密码处理：如果提供了新密码，则更新
        if (!empty($_POST['password'])) {
            if (strlen($_POST['password']) < 6) {
                $_SESSION['error_message'] = "密码长度至少为6位。";
                header('Location: ' . APP_BASE_URL . 'index.php?page=admin_edit_user&id=' . $userId);
                exit;
            }
            $userData['password'] = $_POST['password']; // updateUser 函数会哈希它
        }

        if (updateUser($pdo, $userId, $userData)) {
            $_SESSION['success_message'] = "用户 '" . htmlspecialchars($originalUser['username']) . "' 信息更新成功！";
        } else {
            $_SESSION['error_message'] = "更新用户 '" . htmlspecialchars($originalUser['username']) . "' 信息失败。请检查日志。";
        }
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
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
    if ($userId === null) {
        $_SESSION['error_message'] = "无效的用户ID，无法删除。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }

    // 防止删除自己 (当前登录的管理员)
    if ($userId == get_current_user_id() && get_current_user_role() === 'admin') { // 假设管理员的 user_id 也是 0
         $_SESSION['error_message'] = "不能删除当前登录的管理员账户。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }
    
    // 防止删除 admin 超级管理员 (通过其固定用户名或角色判断)
    $user_to_delete = getUserById($pdo, $userId);
    if ($user_to_delete && $user_to_delete['username'] === 'admin' && $user_to_delete['role'] === 'admin' ) {
         $_SESSION['error_message'] = "不能删除超级管理员账户。";
        header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
        exit;
    }


    if (deleteUser($pdo, $userId)) {
        $_SESSION['success_message'] = "用户 ID " . htmlspecialchars($userId) . " 已成功删除。";
    } else {
        $_SESSION['error_message'] = "删除用户 ID " . htmlspecialchars($userId) . " 失败。该用户可能有关联数据或不存在。";
    }
    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_users');
    exit;
}
?>
