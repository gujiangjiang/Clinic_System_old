<?php
/**
 * 文件路径: app/views/layouts/header.php (已更新)
 * 描述: 网站的通用头部、侧边栏和顶部导航栏布局文件。
 */

// -------------------------------------------------------------------------
// 注意：此文件是一个布局组件，它期望以下变量已经被定义：
// $page (当前页面标识符)
// $page_title (当前页面标题)
// $page_specific_stylesheets (页面专属CSS文件数组)
// $user_role (当前用户角色)
// 以及在 config/app.php 中定义的常量 (APP_BASE_URL, HOSPITAL_NAME 等)
// -------------------------------------------------------------------------
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo htmlspecialchars($_SESSION['theme_preference'] ?? 'auto'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(defined('HOSPITAL_NAME') ? HOSPITAL_NAME : APP_NAME); ?> - <?php echo htmlspecialchars($page_title); ?></title>

    <?php // CSRF 令牌：csrf.js 读取此 meta 并为全部 POST 表单/AJAX 自动附加令牌 ?>
    <?php echo csrf_meta_tag(); ?>

    <?php // 如果定义了医院LOGO，则设置为网站图标 ?>
    <?php if (defined('HOSPITAL_LOGO_PATH') && HOSPITAL_LOGO_PATH): ?>
        <link rel="icon" href="<?php echo HOSPITAL_LOGO_PATH; ?>" type="image/x-icon">
    <?php endif; ?>
    
    <?php // [关键修复] 在加载任何CSS之前，立即运行主题初始化脚本以防止闪烁 ?>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/theme_init.js?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/js/theme_init.js'); ?>"></script>

    <?php // 全局 CSRF 防护：自动为 POST 表单与 AJAX 请求附加令牌 ?>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/csrf.js?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/js/csrf.js'); ?>"></script>

    <?php // 引入Google字体 ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <?php // 核心CSS文件，并附加文件修改时间以防止浏览器缓存 ?>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/style.css'); ?>">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/form.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/form.css'); ?>">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/dashboard.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/dashboard.css'); ?>">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/toast.css?v=<?php echo filemtime(PROJECT_ROOT . '/public/assets/css/toast.css'); ?>">

    <?php // 动态加载页面专属的CSS ?>
    <?php foreach ($page_specific_stylesheets as $stylesheet): ?>
        <link rel="stylesheet" href="<?php echo APP_BASE_URL . htmlspecialchars($stylesheet); ?>?v=<?php echo filemtime(PROJECT_ROOT . '/public/' . $stylesheet); ?>">
    <?php endforeach; ?>

    <?php // 定义一个全局JS变量，用于JS文件中获取应用的根URL ?>
    <script>
        window.APP_BASE_URL = '<?php echo APP_BASE_URL; ?>';
    </script>
    
    <?php
    // 将PHP的状态映射表注入为全局JS对象
    if (class_exists('StatusHelper')) {
        $status_maps_for_js = [
            'workflow' => StatusHelper::get_workflow_status_map(),
            'payment' => StatusHelper::get_payment_status_map(),
            'gender' => StatusHelper::get_gender_map(),
            'itemType' => StatusHelper::get_item_type_map(),
            'departmentType' => StatusHelper::get_pepartment_type_map()
        ];
        echo '<script>window.APP_STATUS_MAPS = ' . json_encode($status_maps_for_js, JSON_UNESCAPED_UNICODE) . ';</script>';
    }
    ?>
</head>
<body>
    <div class="page-wrapper">
        <?php // 侧边栏 ?>
        <aside class="sidebar">
            <div class="sidebar-header">
                <?php if (defined('HOSPITAL_LOGO_PATH') && HOSPITAL_LOGO_PATH): ?>
                    <img src="<?php echo HOSPITAL_LOGO_PATH; ?>?t=<?php echo time(); ?>" alt="<?php echo htmlspecialchars(HOSPITAL_NAME); ?> Logo" class="logo">
                <?php else: ?>
                    <div class="logo-placeholder"><?php echo htmlspecialchars(mb_substr(HOSPITAL_NAME, 0, 1, 'UTF-8')); ?></div>
                <?php endif; ?>
                <h3><?php echo htmlspecialchars(HOSPITAL_NAME); ?></h3>
                <?php if (defined('HOSPITAL_SECONDARY_NAME') && HOSPITAL_SECONDARY_NAME): ?>
                    <p><?php echo htmlspecialchars(HOSPITAL_SECONDARY_NAME); ?></p>
                <?php endif; ?>
            </div>
            <nav>
                <ul>
                    <?php // 根据用户角色动态生成导航菜单 ?>
                    <?php if (user_has_role('admin')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_dashboard" class="<?php echo ($page === 'admin_dashboard'  || $page === 'dashboard') ? 'active' : ''; ?>">仪表盘</a></li>
                    <?php else: ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=dashboard" class="<?php echo ($page === 'dashboard') ? 'active' : ''; ?>">仪表盘</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('admin')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="<?php echo (strpos($page, 'admin_user') !== false || $page === 'admin_users' || $page === 'admin_change_admin_password') ? 'active' : ''; ?>">用户管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="<?php echo (strpos($page, 'admin_department') !== false || $page === 'admin_departments') ? 'active' : ''; ?>">科室管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" class="<?php echo (strpos($page, 'admin_item') !== false || strpos($page, 'admin_lab_test') !== false || strpos($page, 'admin_imaging_exam') !== false || strpos($page, 'admin_drug') !== false || strpos($page, 'admin_disposal') !== false || $page === 'admin_items_dashboard') ? 'active' : ''; ?>">项目与药品</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings" class="<?php echo ($page === 'admin_system_settings') ? 'active' : ''; ?>">系统设置</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('receptionist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_register" class="<?php echo ($page === 'reception_register') ? 'active' : ''; ?>">患者挂号</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_appointments" class="<?php echo ($page === 'reception_appointments') ? 'active' : ''; ?>">挂号管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" class="<?php echo ($page === 'reception_billing') ? 'active' : ''; ?>">患者缴费</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('doctor')): ?>
                        <?php
                        // [关键修复] 根据医生是否已选择科室，动态决定链接目标
                        $workbench_link = isset($_SESSION['current_doctor_department_id'])
                            ? APP_BASE_URL . 'index.php?page=doctor_patient_list'
                            : APP_BASE_URL . 'index.php?page=doctor_dashboard';

                        // 高亮逻辑：只要是医生工作流程中的页面，就高亮“我的工作台”
                        $is_doctor_page_active = (strpos($page, 'doctor_') === 0);
                        ?>
                        <li><a href="<?php echo $workbench_link; ?>" class="<?php echo $is_doctor_page_active ? 'active' : ''; ?>">我的工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('lab_technician')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_workstation" class="<?php echo (strpos($page, 'lab_technician_') === 0) ? 'active' : ''; ?>">检验工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('radiology_technician')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_workstation" class="<?php echo (strpos($page, 'imaging_technician_') === 0) ? 'active' : ''; ?>">影像工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('pharmacist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=pharmacist_workstation" class="<?php echo (strpos($page, 'pharmacist_') === 0) ? 'active' : ''; ?>">药房工作台</a></li>
                    <?php endif; ?>
                    <?php if (user_has_role('nurse')): ?>
                        <?php // [关键修复] 为护士提供两个链接 ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=nurse_workstation" class="<?php echo (strpos($page, 'nurse_') === 0) ? 'active' : ''; ?>">护士工作站</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </aside>

        <?php // 主内容区域开始 ?>
        <div class="main-content-wrapper">
            <header class="top-navbar">
                <div class="menu-toggle" onclick="toggleSidebar()">&#9776;</div>
                <div>当前用户: <span class="full_name"><?php echo htmlspecialchars($_SESSION['full_name'] ?? '未知'); ?></span> (<?php echo htmlspecialchars(USER_ROLES[$user_role] ?? $user_role ?? '未知'); ?>)</div>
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
