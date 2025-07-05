<?php
/**
 * -------------------------------------------------------------------------
 * 文件路径: public/login.php
 * 文件描述: 用户登录页面。
 * [已重构] 已完全接入新的消息助手和Toast通知系统。
 * -------------------------------------------------------------------------
 */

// --- 1. 核心依赖加载 ---
require_once __DIR__ . '/../config/app.php'; 
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/models/Setting.php';
require_once __DIR__ . '/../app/models/User.php';
// 引入消息助手，以便使用 set_error_message, display_flash_messages 等函数
require_once __DIR__ . '/../app/helpers/message_helper.php';

// --- 2. 初始化 ---
// 获取数据库连接
$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

// 检查系统是否需要进行首次安装设置
$initial_settings = getSystemSettings($pdo); 
if ($initial_settings && (int)$initial_settings['initial_setup_complete'] === 0) {
    // 如果系统未初始化，并且当前不是在setup页面，则重定向到setup页面
    if (basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') { 
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
}

// 如果用户已经登录，直接重定向到主仪表盘
redirect_if_logged_in('index.php');

// --- 3. 消息处理 ---
// 检查URL中是否有'status=logged_out'参数，这是从logout.php跳转过来的标志
if (isset($_GET['status']) && $_GET['status'] === 'logged_out' && !is_message_set('info')) {
    // 设置一条“已退出”的提示消息
    set_info_message('您已成功退出登录。');
}

// 初始化用于在表单中回填用户名的变量
$username_value = ''; 

// --- 4. 登录逻辑处理 (仅当表单通过POST方法提交时) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $username_value = $username; // 保留用户输入的用户名，以便登录失败时回填

    // 基础验证
    if (empty($username) || empty($password)) {
        set_error_message('用户名和密码均不能为空。');
    } else {
        try {
            // 从数据库查询管理员的登录信息
            $stmt_settings = $pdo->query("SELECT admin_username, admin_password_hash FROM settings WHERE id = 1");
            $admin_login_settings = $stmt_settings->fetch(PDO::FETCH_ASSOC);

            $user_data_for_session = null;

            // 首先，判断输入的是否是超级管理员用户名
            if ($admin_login_settings && $username === $admin_login_settings['admin_username']) {
                if (empty($admin_login_settings['admin_password_hash'])) {
                    set_error_message('管理员账户尚未初始化或密码未设置，请先完成系统设置。');
                } elseif (verify_password($password, $admin_login_settings['admin_password_hash'])) {
                    // 密码验证成功后，从users表获取管理员的完整信息
                    $admin_user_stmt = $pdo->prepare("SELECT id, username, full_name, role, title, theme_preference, is_active FROM users WHERE username = :username AND role = 'admin'");
                    $admin_user_stmt->execute([':username' => $admin_login_settings['admin_username']]);
                    $admin_db_info = $admin_user_stmt->fetch(PDO::FETCH_ASSOC);

                    if ($admin_db_info && (int)$admin_db_info['is_active'] === 1) {
                        $user_data_for_session = $admin_db_info; // 准备用于设置会话的数据
                    } elseif ($admin_db_info && (int)$admin_db_info['is_active'] === 0) {
                        set_error_message('管理员账户已被禁用。');
                    } else {
                        set_error_message('管理员账户配置不一致，请联系技术支持。');
                        error_log("管理员登录失败：在 users 表中未找到用户名为 '" . htmlspecialchars($admin_login_settings['admin_username']) . "' 的激活记录。");
                    }
                } else {
                    set_error_message('管理员用户名或密码错误。');
                }
            } else {
                // 如果不是管理员，则作为普通用户从users表验证
                $stmt_user = $pdo->prepare("SELECT id, username, full_name, password_hash, role, title, theme_preference, is_active FROM users WHERE username = ?");
                $stmt_user->execute([$username]);
                $user = $stmt_user->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    if ((int)$user['is_active'] === 0) {
                        set_error_message('您的账户已被禁用，请联系管理员。');
                    } elseif (verify_password($password, $user['password_hash'])) {
                        $user_data_for_session = $user; // 验证通过，准备数据
                    } else {
                        set_error_message('用户名或密码错误。');
                    }
                } else {
                    set_error_message('用户名或密码错误。');
                }
            }

            // 如果验证成功，$user_data_for_session将不为null
            if ($user_data_for_session) {
                // 设置登录会话
                set_login_session([
                    'id' => (int)$user_data_for_session['id'],
                    'username' => $user_data_for_session['username'],
                    'full_name' => $user_data_for_session['full_name'],
                    'role' => $user_data_for_session['role'],
                    'title' => $user_data_for_session['title'] ?? '',
                    'theme_preference' => $user_data_for_session['theme_preference'] ?? 'auto'
                ]);
                // 重定向到主仪表盘
                header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                exit;
            }

        } catch (PDOException $e) {
            error_log("登录时发生数据库错误: " . $e->getMessage());
            set_error_message('登录过程中发生错误，请稍后重试。');
        }
    }
}

// --- 5. 视图准备 ---
// 获取用于页面显示的变量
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
    <?php endif; ?>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css?v=<?php echo time(); ?>">
    <style>
        body.login-page{font-family:'Inter',-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,"Noto Sans",sans-serif,"Apple Color Emoji","Segoe UI Emoji","Segoe UI Symbol","Noto Color Emoji";background-color:var(--bg-color-main);color:var(--text-color-primary);display:flex;justify-content:center;align-items:center;min-height:100vh;margin:0;padding:20px;box-sizing:border-box}
        .login-wrapper{width:100%;max-width:420px;animation:fadeIn .5s ease-out}
        @keyframes fadeIn{from{opacity:0;transform:translateY(-20px)}to{opacity:1;transform:translateY(0)}}
        .login-header{text-align:center;margin-bottom:30px}
        .login-header .logo{max-width:120px;max-height:70px;margin:0 auto 15px;object-fit:contain}
        .login-header .logo-placeholder{width:80px;height:80px;background-color:var(--link-color);color:var(--text-color-button-primary);display:flex;align-items:center;justify-content:center;font-size:2.5em;font-weight:700;border-radius:50%;margin:0 auto 15px;box-shadow:0 4px 15px var(--shadow-color-input-focus)}
        .login-header h1.hospital-name{font-size:1.8em;font-weight:600;color:var(--text-color-primary);margin:0 0 5px}
        .login-header p.hospital-secondary-name{font-size:1em;color:var(--text-color-secondary);margin:0}
        .login-container{background-color:var(--bg-color-content);padding:35px 40px;border-radius:12px;box-shadow:0 8px 25px var(--shadow-color-medium);border:1px solid var(--border-color-light)}
        .login-container h2.form-title{text-align:center;color:var(--text-color-primary);margin-top:0;margin-bottom:25px;font-size:1.5em;font-weight:500}
        .form-group label{color:var(--text-color-secondary)}
        .form-group input[type=text],.form-group input[type=password]{background-color:var(--bg-color-input);color:var(--text-color-primary);border:1px solid var(--border-color-input);width:100%;padding:12px 15px;border-radius:8px;box-sizing:border-box;font-size:1em;transition:border-color .2s ease,box-shadow .2s ease}
        .form-group input:focus{border-color:var(--border-color-input-focus);box-shadow:0 0 0 .2rem var(--shadow-color-input-focus);outline:0}
        .btn-login{background-color:var(--bg-color-button-primary);color:var(--text-color-button-primary);width:100%;padding:12px;border:none;border-radius:8px;cursor:pointer;font-size:1.05em;font-weight:500;transition:background-color .3s ease,transform .1s ease;letter-spacing:.5px}
        .btn-login:hover{background-color:var(--bg-color-button-primary-hover);transform:translateY(-1px)}
        .app-name-footer{text-align:center;margin-top:25px;color:var(--text-color-secondary);font-size:.85em}
        /* Toast通知系统的CSS样式 */
        #toast-container{position:fixed;top:20px;right:20px;z-index:9999;display:flex;flex-direction:column;gap:10px}
        .toast{display:flex;align-items:center;padding:12px 20px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,.15);color:#fff;font-size:14px;line-height:1.4;opacity:0;transform:translateX(100%);transition:all .4s cubic-bezier(.215,.61,.355,1);min-width:280px;max-width:350px}
        .toast.show{opacity:1;transform:translateX(0)}
        .toast .toast-icon{margin-right:12px;font-size:20px;line-height:1}
        .toast .toast-message{flex-grow:1}
        .toast .toast-close{margin-left:15px;background:0 0;border:none;color:inherit;opacity:.7;cursor:pointer;font-size:20px}
        .toast .toast-close:hover{opacity:1}
        .toast.success{background-color:#28a745}
        .toast.error{background-color:#dc3545}
        .toast.info{background-color:#17a2b8}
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
    
    <!-- Toast通知的HTML容器 -->
    <div id="toast-container"></div>

<script>
    /**
     * 根据用户选择或系统偏好应用主题。
     */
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
    
    /**
     * 显示一个Toast通知。
     * @param {string} message - 要显示的消息内容。
     * @param {string} type - 'info', 'success', 或 'error'。
     * @param {number} duration - 自动关闭的毫秒数。
     */
    function showToast(message, type = 'info', duration = 5000) {
        const container = document.getElementById('toast-container');
        if (!container) return;
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        const icons = { success: '&#10004;', error: '&#10006;', info: '&#8505;' };
        toast.innerHTML = `<div class="toast-icon">${icons[type] || ''}</div><div class="toast-message">${message}</div><button class="toast-close" onclick="closeToast(this.parentElement)">&times;</button>`;
        container.appendChild(toast);
        setTimeout(() => { toast.classList.add('show'); }, 100);
        const timer = setTimeout(() => { closeToast(toast); }, duration);
        toast.querySelector('.toast-close').addEventListener('click', () => { clearTimeout(timer); });
    }

    /**
     * 关闭一个指定的Toast通知。
     * @param {HTMLElement} toast - 要关闭的toast元素。
     */
    function closeToast(toast) {
        if (toast) {
            toast.classList.remove('show');
            toast.addEventListener('transitionend', () => { toast.remove(); });
        }
    }

    // --- 页面加载完成后的事件监听 ---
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

<!-- 调用PHP函数来生成触发Toast的脚本 -->
<?php display_flash_messages(); ?>

</body>
</html>
