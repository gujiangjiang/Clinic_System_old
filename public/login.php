<?php
// 文件路径: public/login.php
// 描述: 用户登录页面 (版本9 - 确保登录时 full_name 和 title 存入会话)

require_once __DIR__ . '/../config/app.php'; 
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/models/Setting.php'; // For getSystemSettings
// User model might not be strictly needed here if auth_helper's set_login_session is robust
// but it's good practice if we fetch more user details.
require_once __DIR__ . '/../app/models/User.php'; // For getUserById or similar

$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

// 获取系统设置，这将用于医院名称、LOGO路径等
$initial_settings = getSystemSettings($pdo); 
if ($initial_settings && (int)$initial_settings['initial_setup_complete'] === 0) {
    // 如果系统未初始化，并且当前不是在setup页面，则重定向到setup页面
    if (basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') { 
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
}

// 如果用户已登录，重定向到仪表盘
redirect_if_logged_in('index.php'); // 来自 auth_helper.php

$error_message = '';
$username_value = ''; // 用于在表单中回填用户名

// 检查是否有从其他页面（如注册成功后）传递过来的一次性消息
$flash_message = $_SESSION['flash_message'] ?? null;
if ($flash_message) {
    unset($_SESSION['flash_message']); // 显示后即清除
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $username_value = $username; // 保留用户输入的用户名以便回填

    if (empty($username) || empty($password)) {
        $error_message = '用户名和密码均不能为空。';
    } else {
        try {
            // 首先检查是否是超级管理员尝试登录（从settings表获取admin信息）
            $stmt_settings = $pdo->query("SELECT admin_username, admin_password_hash FROM settings WHERE id = 1"); // 假设settings表只有一行
            $admin_login_settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);

            $user_data_for_session = null;

            if ($admin_login_settings && $username === $admin_login_settings['admin_username']) {
                // 是管理员尝试登录
                if (empty($admin_login_settings['admin_password_hash'])) {
                    // 这种情况通常发生在初始设置未完成或密码被意外清除
                    $error_message = '管理员账户尚未初始化或密码未设置，请先完成系统设置或联系技术支持。';
                } elseif (verify_password($password, $admin_login_settings['admin_password_hash'])) {
                    // 管理员密码验证通过
                    // 从 users 表获取 admin 用户的完整信息 (id, full_name, role, title, theme_preference)
                    $admin_user_stmt = $pdo->prepare("SELECT id, username, full_name, role, title, theme_preference, is_active FROM users WHERE username = :username AND role = 'admin'");
                    $admin_user_stmt->execute([':username' => $admin_login_settings['admin_username']]);
                    $admin_db_info = $admin_user_stmt->fetch(PDO::FETCH_ASSOC);

                    if ($admin_db_info && (int)$admin_db_info['is_active'] === 1) {
                        $user_data_for_session = $admin_db_info;
                    } elseif ($admin_db_info && (int)$admin_db_info['is_active'] === 0) {
                        $error_message = '管理员账户已被禁用。';
                    } else {
                        // 这是一个异常情况：settings表中有admin，但users表中没有对应的激活的admin记录
                        error_log("管理员登录失败：在 users 表中未找到用户名为 '" . htmlspecialchars($admin_login_settings['admin_username']) . "' 且角色为 'admin' 的激活记录。");
                        $error_message = '管理员账户配置不一致，请联系技术支持。';
                    }
                } else {
                    $error_message = '管理员用户名或密码错误。';
                }
            } else {
                // 非管理员用户登录，从 users 表验证
                $stmt_user = $pdo->prepare("SELECT id, username, full_name, password_hash, role, title, theme_preference, is_active FROM users WHERE username = ?");
                $stmt_user->execute([$username]);
                $user = $stmt_user->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    if ((int)$user['is_active'] === 0) {
                        $error_message = '您的账户已被禁用，请联系管理员。';
                    } elseif (verify_password($password, $user['password_hash'])) {
                        // 普通用户密码验证通过
                        $user_data_for_session = $user;
                    } else {
                        $error_message = '用户名或密码错误。';
                    }
                } else {
                    // 用户名不存在
                    $error_message = '用户名或密码错误。';
                }
            }

            if ($user_data_for_session) {
                // 登录成功，设置会话
                set_login_session([
                    'id' => (int)$user_data_for_session['id'],
                    'username' => $user_data_for_session['username'],
                    'full_name' => $user_data_for_session['full_name'], // 确保传递 full_name
                    'role' => $user_data_for_session['role'],
                    'title' => $user_data_for_session['title'] ?? '',       // 确保传递 title
                    'theme_preference' => $user_data_for_session['theme_preference'] ?? 'auto'
                ]);
                // 重定向到主仪表盘
                header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                exit;
            }
            // 如果 $user_data_for_session 为 null, $error_message 应该已经被设置了

        } catch (PDOException $e) {
            error_log("登录时发生数据库错误: " . $e->getMessage());
            $error_message = '登录过程中发生错误，请稍后重试。';
        }
    }
}

// 用于页面显示的变量
$hospital_name_display = $initial_settings['hospital_name'] ?? APP_NAME;
$hospital_secondary_name_display = $initial_settings['hospital_secondary_name'] ?? '';
$hospital_logo_filename = $initial_settings['hospital_logo_path'] ?? '';
$hospital_logo_display_path = $hospital_logo_filename ? APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($hospital_logo_filename) : '';
$db_copyright = $initial_settings['copyright_text'] ?? '';
$copyright_text_display = (trim($db_copyright) !== '') ? $db_copyright : ($hospital_name_display . ' 版权所有');
$initial_theme = $_SESSION['theme_preference'] ?? ($initial_settings['theme_preference'] ?? 'auto');

?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo htmlspecialchars($initial_theme); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($hospital_name_display); ?> - 用户登录</title>
    <?php if (!empty($hospital_logo_display_path)): ?>
        <link rel="icon" href="<?php echo $hospital_logo_display_path; ?>" type="image/x-icon">
        <link rel="shortcut icon" href="<?php echo $hospital_logo_display_path; ?>" type="image/x-icon"> 
    <?php endif; ?>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css?v=<?php echo time(); // 开发时防止缓存 ?>">
    <style>
        body.login-page {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif, "Apple Color Emoji", "Segoe UI Emoji", "Segoe UI Symbol", "Noto Color Emoji";
            background-color: var(--bg-color-main);
            color: var(--text-color-primary);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px; 
            box-sizing: border-box;
        }
        .login-wrapper {
            width: 100%;
            max-width: 420px; 
            animation: fadeIn 0.5s ease-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .login-header .logo {
            max-width: 120px; 
            max-height: 70px; 
            margin: 0 auto 15px auto;
            object-fit: contain; 
        }
        .login-header .logo-placeholder {
             width: 80px; 
             height: 80px; 
             background-color: var(--link-color); 
             color: var(--text-color-button-primary); 
             display: flex; 
             align-items: center; 
             justify-content: center; 
             font-size: 2.5em; 
             font-weight: bold; 
             border-radius: 50%; 
             margin: 0 auto 15px auto;
             box-shadow: 0 4px 15px var(--shadow-color-input-focus); 
        }
        .login-header h1.hospital-name {
            font-size: 1.8em; 
            font-weight: 600;
            color: var(--text-color-primary);
            margin: 0 0 5px 0;
        }
        .login-header p.hospital-secondary-name {
            font-size: 1em;
            color: var(--text-color-secondary);
            margin: 0;
        }
        .login-container {
            background-color: var(--bg-color-content);
            padding: 35px 40px;
            border-radius: 12px; 
            box-shadow: 0 8px 25px var(--shadow-color-medium); 
            border: 1px solid var(--border-color-light);
        }
        .login-container h2.form-title {
            text-align: center;
            color: var(--text-color-primary);
            margin-top: 0;
            margin-bottom: 25px;
            font-size: 1.5em;
            font-weight: 500;
        }
        .form-group label {
            color: var(--text-color-secondary); 
        }
        .form-group input[type="text"],
        .form-group input[type="password"] {
            background-color: var(--bg-color-input);
            color: var(--text-color-primary);
            border: 1px solid var(--border-color-input);
            width: 100%;
            padding: 12px 15px; 
            border-radius: 8px; 
            box-sizing: border-box;
            font-size: 1em;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .form-group input:focus {
            border-color: var(--border-color-input-focus);
            box-shadow: 0 0 0 0.2rem var(--shadow-color-input-focus);
            outline: none;
        }
        .btn-login {
            background-color: var(--bg-color-button-primary);
            color: var(--text-color-button-primary);
            width: 100%;
            padding: 12px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.05em;
            font-weight: 500;
            transition: background-color 0.3s ease, transform 0.1s ease;
            letter-spacing: 0.5px;
        }
        .btn-login:hover {
            background-color: var(--bg-color-button-primary-hover);
            transform: translateY(-1px); 
        }
        .login-container .error-message, 
        .login-container .success-message { 
            margin-bottom: 20px; 
            text-align: center;
        }
        .app-name-footer {
            text-align: center;
            margin-top: 25px;
            color: var(--text-color-secondary);
            font-size: 0.85em;
        }
    </style>
</head>
<body class="login-page">
    <div class="login-wrapper">
        <div class="login-header">
            <?php if ($hospital_logo_display_path): ?>
                <img src="<?php echo $hospital_logo_display_path; ?>?t=<?php echo time(); ?>" alt="<?php echo htmlspecialchars($hospital_name_display); ?> Logo" class="logo">
            <?php else: ?>
                <div class="logo-placeholder"><?php echo htmlspecialchars(mb_substr($hospital_name_display, 0, 1, 'UTF-8')); ?></div>
            <?php endif; ?>
            <h1 class="hospital-name"><?php echo htmlspecialchars($hospital_name_display); ?></h1>
            <?php if ($hospital_secondary_name_display): ?>
                <p class="hospital-secondary-name"><?php echo htmlspecialchars($hospital_secondary_name_display); ?></p>
            <?php endif; ?>
        </div>

        <div class="login-container">
            <h2 class="form-title">用户登录</h2>
            
            <?php if ($flash_message): ?>
                <div class="message success-message"><?php echo htmlspecialchars($flash_message); ?></div>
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
        </div>
        <p class="app-name-footer">&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($copyright_text_display); ?></p>
    </div>
<script>
    function applyInitialTheme() {
        const htmlElement = document.documentElement;
        let themeToApply = htmlElement.getAttribute('data-theme'); 

        if (themeToApply === 'auto') {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                htmlElement.setAttribute('data-theme', 'dark');
            } else {
                htmlElement.setAttribute('data-theme', 'light');
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        applyInitialTheme(); 

        const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        
        function handleSystemThemeChange(event) {
            if (<?php echo json_encode($initial_theme); ?> === 'auto') {
                document.documentElement.setAttribute('data-theme', event.matches ? 'dark' : 'light');
            }
        }

        if (darkModeMediaQuery.addEventListener) {
            darkModeMediaQuery.addEventListener('change', handleSystemThemeChange);
        } else if (darkModeMediaQuery.addListener) { 
            darkModeMediaQuery.addListener(handleSystemThemeChange);
        }
    });
</script>
</body>
</html>
