<?php
// 文件路径: public/login.php
// 描述: 用户登录页面 (版本4 - 严格初始设置重定向)

// 引入应用程序配置
require_once __DIR__ . '/../config/app.php';
// 引入数据库辅助函数
require_once __DIR__ . '/../app/helpers/database_helper.php';
// 引入认证辅助函数
require_once __DIR__ . '/../app/helpers/auth_helper.php';
// 引入设置模型函数
require_once __DIR__ . '/../app/models/Setting.php';


$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

// --- 新增：检查系统初始设置 ---
$initial_settings = getSystemSettings($pdo); // 获取设置信息
if ($initial_settings && (int)$initial_settings['initial_setup_complete'] === 0) {
    // 如果初始设置未完成，强制重定向到管理员设置页面
    // 即使是直接访问 login.php 也不允许，除非是 setup_admin.php 本身
    if (basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') { // 避免 setup_admin.php 重定向自己
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
}
// --- 结束新增检查 ---


// 如果用户已经登录，则重定向到主页
redirect_if_logged_in('index.php');

$error_message = '';
$username_value = '';

$flash_message = $_SESSION['flash_message'] ?? null;
if ($flash_message) {
    unset($_SESSION['flash_message']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $username_value = $username;

    if (empty($username) || empty($password)) {
        $error_message = '用户名和密码均不能为空。';
    } else {
        try {
            $stmt_settings = $pdo->query("SELECT admin_username, admin_password_hash FROM settings WHERE id = 1");
            $admin_login_settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);

            if ($admin_login_settings && $username === $admin_login_settings['admin_username']) {
                if (empty($admin_login_settings['admin_password_hash'])) {
                    $error_message = '管理员账户尚未初始化，请先完成系统设置。';
                } elseif (verify_password($password, $admin_login_settings['admin_password_hash'])) {
                    $admin_user_data = [
                        'id' => 0, 
                        'username' => $admin_login_settings['admin_username'],
                        'role' => 'admin',
                        'theme_preference' => $initial_settings['theme_preference'] ?? 'auto' // 管理员也可以有主题偏好，暂定
                    ];
                    set_login_session($admin_user_data);
                    header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                    exit;
                } else {
                    $error_message = '管理员用户名或密码错误。';
                }
            } else {
                $stmt_user = $pdo->prepare("SELECT id, username, password_hash, role, theme_preference, is_active FROM users WHERE username = ?");
                $stmt_user->execute([$username]);
                $user = $stmt_user->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    if ((int)$user['is_active'] === 0) {
                        $error_message = '您的账户已被禁用，请联系管理员。';
                    } elseif (verify_password($password, $user['password_hash'])) {
                        set_login_session([
                            'id' => $user['id'],
                            'username' => $user['username'],
                            'role' => $user['role'],
                            'theme_preference' => $user['theme_preference']
                        ]);
                        header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                        exit;
                    } else {
                        $error_message = '用户名或密码错误。';
                    }
                } else {
                    $error_message = '用户名或密码错误。';
                }
            }
        } catch (PDOException $e) {
            error_log("登录时发生数据库错误: " . $e->getMessage());
            $error_message = '登录过程中发生错误，请稍后重试。';
        }
    }
}

$hospital_name_display = $initial_settings['hospital_name'] ?? APP_NAME;
$hospital_secondary_name_display = $initial_settings['hospital_secondary_name'] ?? '';
$hospital_logo_filename = $initial_settings['hospital_logo_path'] ?? '';
$hospital_logo_display_path = $hospital_logo_filename ? APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($hospital_logo_filename) : '';
$copyright_text_display = $initial_settings['copyright_text'] ?? '版权所有';

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($hospital_name_display); ?> - 用户登录</title>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css">
    <style>
        body.login-page {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #eef2f7;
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
        .login-header { text-align: center; margin-bottom: 30px; }
        .login-header .logo { max-width: 120px; max-height: 70px; margin: 0 auto 15px auto; object-fit: contain; }
        .login-header .logo-placeholder { width: 80px; height: 80px; background-color: #007bff; color: white; display: flex; align-items: center; justify-content: center; font-size: 2.5em; font-weight: bold; border-radius: 50%; margin: 0 auto 15px auto; box-shadow: 0 4px 15px rgba(0, 123, 255, 0.2); }
        .login-header h1.hospital-name { font-size: 1.8em; font-weight: 600; color: #333; margin: 0 0 5px 0; }
        .login-header p.hospital-secondary-name { font-size: 1em; color: #555; margin: 0; }
        .login-container { background-color: #fff; padding: 35px 40px; border-radius: 12px; box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1); }
        .login-container h2.form-title { text-align: center; color: #333; margin-top: 0; margin-bottom: 25px; font-size: 1.5em; font-weight: 500; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #495057; font-size: 0.95em; }
        .form-group input[type="text"],
        .form-group input[type="password"] { width: 100%; padding: 12px 15px; border: 1px solid #ced4da; border-radius: 8px; box-sizing: border-box; font-size: 1em; transition: border-color 0.2s ease, box-shadow 0.2s ease; }
        .form-group input:focus { border-color: #007bff; outline: none; box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25); }
        .btn-login { width: 100%; padding: 12px; background-color: #007bff; color: white; border: none; border-radius: 8px; cursor: pointer; font-size: 1.05em; font-weight: 500; transition: background-color 0.3s ease, transform 0.1s ease; letter-spacing: 0.5px; }
        .btn-login:hover { background-color: #0056b3; }
        .btn-login:active { transform: scale(0.98); }
        .message { padding: 12px 15px; margin-bottom: 20px; border-radius: 8px; font-size: 0.9em; text-align: center; }
        .app-name-footer { text-align: center; margin-top: 25px; color: #777; font-size: 0.85em; }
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
</body>
</html>
