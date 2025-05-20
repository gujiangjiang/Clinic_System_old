<?php
// 文件路径: public/index.php
// 描述: 应用程序主入口文件 (版本4 - 包含科室管理路由)

// 引入应用程序配置
require_once __DIR__ . '/../config/app.php';
// 引入数据库辅助函数
require_once __DIR__ . '/../app/helpers/database_helper.php';
// 引入认证辅助函数
require_once __DIR__ . '/../app/helpers/auth_helper.php';
// 引入控制器
require_once __DIR__ . '/../app/controllers/AdminController.php';
require_once __DIR__ . '/../app/controllers/DepartmentController.php'; // 新增科室控制器

$pdo = get_pdo_connection();
if (!$pdo) { die("发生严重错误，无法连接到数据库。请联系管理员。"); }

try {
    $stmt = $pdo->query("SELECT initial_setup_complete, timezone, hospital_name, hospital_secondary_name, hospital_logo_path FROM settings WHERE id = 1");
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$settings) { die("系统配置错误，请联系管理员。"); }

    if (!empty($settings['timezone'])) { date_default_timezone_set($settings['timezone']); }
    define('HOSPITAL_NAME', $settings['hospital_name'] ?? APP_NAME);
    define('HOSPITAL_SECONDARY_NAME', $settings['hospital_secondary_name'] ?? '');
    $logo_filename = $settings['hospital_logo_path'] ?? '';
    define('HOSPITAL_LOGO_PATH', $logo_filename ? APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($logo_filename) : '');

    if ((int)$settings['initial_setup_complete'] === 0) {
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误: " . $e->getMessage());
    die("检查系统配置时出错，请稍后重试或联系管理员。");
}

$page = $_GET['page'] ?? 'dashboard';

if ($page !== 'login' && $page !== 'setup_admin') {
    if (!is_logged_in()) {
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }
}

$user_role = get_current_user_role();
$current_user_id = get_current_user_id();

?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo htmlspecialchars($_SESSION['theme_preference'] ?? 'auto'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo HOSPITAL_NAME; ?> - <?php echo htmlspecialchars(ucfirst(str_replace(['_', '-'], ' ', $page))); ?></title>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css">
</head>
<body>
    <div class="page-wrapper">
        <aside class="sidebar">
            <div class="sidebar-header">
                <?php if (HOSPITAL_LOGO_PATH): ?>
                    <img src="<?php echo HOSPITAL_LOGO_PATH; ?>" alt="<?php echo HOSPITAL_NAME; ?> Logo" class="logo">
                <?php else: ?>
                    <div class="logo-placeholder"><?php echo mb_substr(HOSPITAL_NAME, 0, 1, 'UTF-8'); ?></div>
                <?php endif; ?>
                <h3><?php echo HOSPITAL_NAME; ?></h3>
                <?php if (HOSPITAL_SECONDARY_NAME): ?>
                    <p><?php echo HOSPITAL_SECONDARY_NAME; ?></p>
                <?php endif; ?>
            </div>
            <nav>
                <ul>
                    <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=dashboard" class="<?php echo ($page === 'dashboard') ? 'active' : ''; ?>">仪表盘</a></li>
                    <?php if (user_has_role('admin')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="<?php echo (strpos($page, 'admin_user') !== false || $page === 'admin_users') ? 'active' : ''; ?>">用户管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="<?php echo (strpos($page, 'admin_department') !== false || $page === 'admin_departments') ? 'active' : ''; ?>">科室管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items" class="<?php echo ($page === 'admin_items') ? 'active' : ''; ?>">项目设置</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings" class="<?php echo ($page === 'admin_system_settings') ? 'active' : ''; ?>">系统设置</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('receptionist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_register" class="<?php echo ($page === 'reception_register') ? 'active' : ''; ?>">患者登记</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_manage" class="<?php echo ($page === 'reception_manage') ? 'active' : ''; ?>">挂号管理</a></li>
                    <?php endif; ?>
                     <?php if (user_has_role('doctor')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_patients" class="<?php echo ($page === 'doctor_patients') ? 'active' : ''; ?>">我的患者</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </aside>

        <div class="main-content-wrapper">
            <header class="top-navbar">
                <div class="menu-toggle" onclick="toggleSidebar()">&#9776;</div>
                <div>当前用户: <span class="username"><?php echo htmlspecialchars($_SESSION['username'] ?? '未知'); ?></span> (<?php echo htmlspecialchars($user_role ?? '未知'); ?>)</div>
                <div>
                    <span class="theme-switcher">
                        <label for="theme_select">主题:</label>
                        <select id="theme_select" onchange="changeTheme(this.value)">
                            <option value="auto" <?php echo ($_SESSION['theme_preference'] ?? 'auto') === 'auto' ? 'selected' : ''; ?>>自动</option>
                            <option value="light" <?php echo ($_SESSION['theme_preference'] ?? 'auto') === 'light' ? 'selected' : ''; ?>>明亮</option>
                            <option value="dark" <?php echo ($_SESSION['theme_preference'] ?? 'auto') === 'dark' ? 'selected' : ''; ?>>夜间</option>
                        </select>
                    </span>
                    <a href="<?php echo APP_BASE_URL; ?>logout.php">退出登录</a>
                </div>
            </header>

            <main class="content-area">
                <div class="content-container">
                <?php
                // 路由逻辑
                if (user_has_role('admin')) {
                    switch ($page) {
                        // 用户管理
                        case 'dashboard': admin_dashboard($pdo); break;
                        case 'admin_users': admin_users_list($pdo); break;
                        case 'admin_add_user': admin_add_user_form($pdo); break;
                        case 'admin_create_user_action': admin_create_user($pdo); break;
                        case 'admin_edit_user': admin_edit_user_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_user_action': admin_update_user($pdo); break;
                        case 'admin_delete_user_action': admin_delete_user($pdo, (int)($_GET['id'] ?? 0)); break;

                        // 科室管理
                        case 'admin_departments': admin_departments_list($pdo); break;
                        case 'admin_add_department': admin_add_department_form($pdo); break;
                        case 'admin_create_department_action': admin_create_department($pdo); break;
                        case 'admin_edit_department': admin_edit_department_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_department_action': admin_update_department($pdo); break;
                        case 'admin_delete_department_action': admin_delete_department($pdo, (int)($_GET['id'] ?? 0)); break;

                        // case 'admin_items': /* ... */ break;
                        // case 'admin_system_settings': /* ... */ break;
                        default:
                            if ($page === 'dashboard') admin_dashboard($pdo); // 确保 dashboard 总能访问
                            else echo "<p>管理员页面 '" . htmlspecialchars($page) . "' 未找到或正在建设中。</p>";
                            break;
                    }
                } elseif ($user_role === 'receptionist') {
                     switch ($page) {
                        case 'dashboard': echo "<h2>挂号收费员仪表盘</h2><p>欢迎！</p>"; break;
                        default: echo "<p>挂号员页面未找到。</p>"; break;
                    }
                } elseif ($user_role === 'doctor') {
                     switch ($page) {
                        case 'dashboard': echo "<h2>医生工作台</h2><p>欢迎！</p>"; break;
                        default: echo "<p>医生页面未找到。</p>"; break;
                    }
                } else {
                    echo "<p>您的角色 (".htmlspecialchars($user_role).") 的专属页面正在建设中。</p>";
                    if ($page === 'dashboard') echo "<p>通用仪表盘。</p>";
                }
                ?>
                </div>
            </main>
            <footer>
                &copy; <?php echo date('Y'); ?> <?php echo HOSPITAL_NAME; ?>. 版权所有.
            </footer>
        </div>
    </div>
<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        // const pageWrapper = document.querySelector('.page-wrapper'); // 如果需要推主内容
        sidebar.classList.toggle('collapsed'); // 直接控制侧边栏的 collapsed 类
        // 如果侧边栏是固定定位且覆盖内容，则不需要操作 page-wrapper
        // 如果侧边栏是推开主内容区，则需要：
        // pageWrapper.classList.toggle('sidebar-collapsed');
        // 当前CSS实现是让侧边栏宽度为0来隐藏，所以不需要操作page-wrapper
        if (window.innerWidth <= 768) { // 小屏幕下，用 open 类控制 left 属性
             sidebar.classList.toggle('open');
        }
    }

    function changeTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        const xhr = new XMLHttpRequest();
        xhr.open("POST", "<?php echo APP_BASE_URL; ?>update_theme.php", true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 300) {
                if (theme === 'auto') applySystemThemePreference();
            } else {
                console.error("更新主题偏好失败。");
            }
        };
        xhr.send("theme=" + theme);
    }

    function applySystemThemePreference() {
        const currentSelectedTheme = document.getElementById('theme_select').value;
        if (currentSelectedTheme === 'auto') {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.setAttribute('data-theme', 'dark');
            } else {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        } else {
            document.documentElement.setAttribute('data-theme', currentSelectedTheme);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        applySystemThemePreference();
        const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        if (darkModeMediaQuery.addEventListener) {
            darkModeMediaQuery.addEventListener('change', applySystemThemePreference);
        } else if (darkModeMediaQuery.addListener) {
            darkModeMediaQuery.addListener(applySystemThemePreference);
        }

        // 确保小屏幕下侧边栏默认是收起的 (通过CSS的left: -250px实现)
        // JS主要用来切换 .open 类
        if (window.innerWidth <= 768) {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && !sidebar.classList.contains('open')) { // 如果不是明确打开状态
                 sidebar.classList.add('collapsed'); // 确保宽度为0的样式也应用
            }
        }
    });
</script>
</body>
</html>
