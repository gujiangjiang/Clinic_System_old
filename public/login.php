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
// 引入 CSRF 助手（生成/校验登录表单令牌）
require_once __DIR__ . '/../app/helpers/csrf_helper.php';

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
// CSRF 校验：登录表单必须携带有效令牌
$csrf_failed = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf_token()) {
    set_error_message('安全验证失败，请刷新页面后重试。');
    $csrf_failed = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$csrf_failed) {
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
                // 1. 设置登录会话
                set_login_session([
                    'id' => (int)$user_data_for_session['id'],
                    'username' => $user_data_for_session['username'],
                    'full_name' => $user_data_for_session['full_name'],
                    'role' => $user_data_for_session['role'],
                    'title' => $user_data_for_session['title'] ?? '',
                    'theme_preference' => $user_data_for_session['theme_preference'] ?? 'auto'
                ]);

                // 2. [核心修改] 构造并设置登录欢迎词
                $full_name = htmlspecialchars($user_data_for_session['full_name']);
                $role_key = $user_data_for_session['role'];
                
                // 从 USER_ROLES (定义在 config/app.php) 获取角色中文名
                $role_name = USER_ROLES[$role_key] ?? '系统';
                
                // 根据角色名生成更友好的工作站名称
                $workstation_name = $role_name; // 默认使用角色名
                if ($role_key === 'admin') {
                    $workstation_name = '管理员后台';
                } elseif ($role_key === 'receptionist') {
                    $workstation_name = '挂号收费工作站';
                } else {
                    // 对于 "医生", "护士", "检验技师" 等，在后面加上 "工作站"
                    $workstation_name = $role_name . '工作站';
                }
    
                $welcome_message = "{$full_name}，欢迎登录{$workstation_name}。";
                
                // 使用消息助手设置提示信息
                set_info_message($welcome_message);

                // [关键修复] 使用更健壮的方式判断角色并执行跳转
                $user_role = isset($user_data_for_session['role']) ? strtolower(trim($user_data_for_session['role'])) : '';
                if ($user_role === 'admin') {
                    header('Location: ' . APP_BASE_URL . 'index.php?page=admin_dashboard');
                } else {
                    header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
                }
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
    <?php // CSRF 令牌 meta（csrf.js 读取后自动为表单/AJAX 附加令牌） ?>
    <?php echo csrf_meta_tag(); ?>
    <?php if (!empty($hospital_logo_display_path)): ?>
        <link rel="icon" href="<?php echo $hospital_logo_display_path; ?>" type="image/x-icon">
    <?php endif; ?>
    
    <?php // [关键修复] 在加载任何CSS之前，立即运行主题初始化脚本以防止闪烁 ?>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/theme_init.js"></script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/csrf.js"></script>
    
    <!-- 引用主样式、登录页特定样式和Toast通知样式 -->
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/login_page.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/toast.css">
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
                <?php echo csrf_field(); ?>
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

    <script src="<?php echo APP_BASE_URL; ?>assets/js/toast.js"></script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/login_page.js"></script>

<!-- 调用PHP函数来生成触发Toast的脚本 -->
<?php display_flash_messages(); ?>

</body>
</html>
