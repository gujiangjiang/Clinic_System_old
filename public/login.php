<?php
// 文件路径: public/login.php
// 描述: 用户登录页面

// 引入应用程序配置
require_once __DIR__ . '/../config/app.php'; // 会启动会话
// 引入数据库辅助函数
require_once __DIR__ . '/../app/helpers/database_helper.php';
// 引入认证辅助函数
require_once __DIR__ . '/../app/helpers/auth_helper.php';

$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

// 如果用户已经登录，则重定向到主页
redirect_if_logged_in('index.php');

$error_message = '';
$username_value = ''; // 用于在表单中保留用户输入的用户名

// 检查是否有来自 setup_admin.php 的 flash message
$flash_message = $_SESSION['flash_message'] ?? null;
if ($flash_message) {
    unset($_SESSION['flash_message']); // 显示后即清除
}

// 处理登录表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $username_value = $username; // 保留用户输入

    if (empty($username) || empty($password)) {
        $error_message = '用户名和密码均不能为空。';
    } else {
        try {
            // 检查是否为管理员登录
            $stmt_settings = $pdo->query("SELECT admin_username, admin_password_hash FROM settings WHERE id = 1");
            $admin_settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);

            if ($admin_settings && $username === $admin_settings['admin_username']) {
                // 是管理员尝试登录
                if (empty($admin_settings['admin_password_hash'])) {
                    // 管理员密码未设置 (理论上应该通过 setup_admin.php 设置)
                    $error_message = '管理员账户尚未初始化，请先完成系统设置。';
                    // 可以考虑重定向到 setup_admin.php
                    // header('Location: ' . APP_BASE_URL . 'setup_admin.php');
                    // exit;
                } elseif (verify_password($password, $admin_settings['admin_password_hash'])) {
                    // 管理员密码验证成功
                    // 注意：管理员 'admin' 不在 users 表中，其角色是固定的 'admin'
                    // 我们需要手动构造一个 user 数组来设置会话
                    $admin_user_data = [
                        'id' => 0, // 给管理员一个特殊的ID，例如0或-1，因为它不在users表
                        'username' => $admin_settings['admin_username'],
                        'role' => 'admin', // 固定角色
                        'theme_preference' => 'auto' // 管理员可以有默认主题，或后续从settings表读取
                    ];
                    set_login_session($admin_user_data);
                    header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard'); // 重定向到管理员仪表盘
                    exit;
                } else {
                    $error_message = '管理员用户名或密码错误。';
                }
            } else {
                // 非管理员登录，尝试从 users 表查找
                $stmt_user = $pdo->prepare("SELECT id, username, password_hash, role, theme_preference, is_active FROM users WHERE username = ?");
                $stmt_user->execute([$username]);
                $user = $stmt_user->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    if ((int)$user['is_active'] === 0) {
                        $error_message = '您的账户已被禁用，请联系管理员。';
                    } elseif (verify_password($password, $user['password_hash'])) {
                        // 普通用户密码验证成功
                        set_login_session([
                            'id' => $user['id'],
                            'username' => $user['username'],
                            'role' => $user['role'],
                            'theme_preference' => $user['theme_preference']
                        ]);
                        // 根据角色重定向到不同页面，或统一到仪表盘
                        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                        exit;
                    } else {
                        $error_message = '用户名或密码错误。';
                    }
                } else {
                    $error_message = '用户名或密码错误。'; // 用户不存在
                }
            }
        } catch (PDOException $e) {
            error_log("登录时发生数据库错误: " . $e->getMessage());
            $error_message = '登录过程中发生错误，请稍后重试。';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - 用户登录</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; box-sizing: border-box; }
        .login-container { background-color: #fff; padding: 30px 40px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); width: 100%; max-width: 400px; }
        .login-container img.logo { display: block; margin: 0 auto 20px auto; max-width: 150px; /* 根据实际LOGO调整 */ }
        h2 { text-align: center; color: #333; margin-bottom: 25px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: bold; color: #555; }
        .form-group input[type="text"],
        .form-group input[type="password"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 16px;
        }
        .form-group input:focus { border-color: #007bff; outline: none; box-shadow: 0 0 0 2px rgba(0,123,255,.25); }
        .btn-login {
            width: 100%;
            padding: 12px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: background-color 0.3s ease;
        }
        .btn-login:hover { background-color: #0056b3; }
        .message {
            padding: 12px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-size: 14px;
            text-align: center;
        }
        .error-message { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .flash-message { background-color: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .app-name-footer { text-align: center; margin-top: 20px; color: #777; font-size: 14px; }
    </style>
</head>
<body>
    <div class="login-container">
        <h2><?php echo APP_NAME; ?></h2>

        <?php if ($flash_message): ?>
            <div class="message flash-message"><?php echo htmlspecialchars($flash_message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="message error-message"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <form action="<?php echo APP_BASE_URL; ?>login.php" method="POST">
            <div class="form-group">
                <label for="username">用户名</label>
                <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username_value); ?>" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">密码</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="btn-login">登 录</button>
        </form>
        <p class="app-name-footer">&copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?></p>
    </div>
</body>
</html>
