<?php
// 文件路径: public/index.php
// 描述: 应用程序主入口文件 (版本25 - 添加打印病历路由，完整无省略代码)

// 引入应用程序全局配置文件，此文件应包含会话启动等
require_once __DIR__ . '/../config/app.php';
// 引入数据库连接和初始化辅助函数
require_once __DIR__ . '/../app/helpers/database_helper.php';
// 引入认证相关的辅助函数 (如登录检查、获取用户角色等)
require_once __DIR__ . '/../app/helpers/auth_helper.php';

// 引入所有模块的控制器文件
require_once __DIR__ . '/../app/controllers/AdminController.php'; // 管理员模块控制器
require_once __DIR__ . '/../app/controllers/DepartmentController.php'; // 科室管理控制器
require_once __DIR__ . '/../app/controllers/ItemController.php'; // 检查/检验项目管理控制器
require_once __DIR__ . '/../app/controllers/ReceptionController.php'; // 挂号收费模块控制器
require_once __DIR__ . '/../app/controllers/DoctorController.php'; // 医生工作站模块控制器
require_once __DIR__ . '/../app/controllers/DrugController.php'; // 药品管理控制器

// 获取数据库连接实例 (此函数内部处理数据库和表的自动创建)
$pdo = get_pdo_connection();
if (!$pdo) { 
    die("发生严重错误，无法连接到数据库。请联系管理员。"); 
}

// 初始化站点设置变量
$site_settings = []; 
try {
    if (!function_exists('getSystemSettings')) {
        require_once __DIR__ . '/../app/models/Setting.php';
    }
    $site_settings = getSystemSettings($pdo);

    if (!$site_settings) { 
        die("系统配置错误，无法加载基本设置，请联系管理员。"); 
    }

    if (!empty($site_settings['timezone'])) { 
        date_default_timezone_set($site_settings['timezone']); 
    }
    
    $hospital_name_const = $site_settings['hospital_name'] ?? APP_NAME;
    define('HOSPITAL_NAME', $hospital_name_const);
    define('HOSPITAL_SECONDARY_NAME', $site_settings['hospital_secondary_name'] ?? '');
    $logo_filename = $site_settings['hospital_logo_path'] ?? '';
    define('HOSPITAL_LOGO_PATH', $logo_filename ? APP_BASE_URL . 'storage/uploads/logos/' . htmlspecialchars($logo_filename) : '');
    
    $copyright_text_from_db = $site_settings['copyright_text'] ?? '';
    define('COPYRIGHT_TEXT', (trim($copyright_text_from_db) !== '') ? $copyright_text_from_db : (HOSPITAL_NAME . ' 版权所有'));

    if ((int)$site_settings['initial_setup_complete'] === 0 && ($_GET['page'] ?? '') !== 'setup_admin' && basename($_SERVER['PHP_SELF']) !== 'setup_admin.php') {
        header('Location: ' . APP_BASE_URL . 'setup_admin.php');
        exit;
    }
} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误: " . $e->getMessage());
    die("检查系统配置时出错，请稍后重试或联系管理员。");
}

$page = $_GET['page'] ?? 'dashboard';

// 对于打印页面，我们可能不需要完整的布局和登录检查
if ($page === 'doctor_print_medical_record') {
    if (!is_logged_in() || !user_has_role('doctor')) { // 确保是医生且已登录才能打印
        // 可以重定向到登录页或显示错误
        $_SESSION['error_message'] = "您没有权限访问此页面或未登录。";
        header('Location: ' . APP_BASE_URL . 'login.php');
        exit;
    }
    doctor_print_medical_record_page($pdo); // 直接调用打印页面函数并退出
    exit;
}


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
    <title><?php echo htmlspecialchars(HOSPITAL_NAME); ?> - <?php echo htmlspecialchars(ucfirst(str_replace(['_', '-'], ' ', $page))); ?></title>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css"> 
</head>
<body>
    <div class="page-wrapper"> 
        <aside class="sidebar"> 
            <div class="sidebar-header"> 
                <?php if (HOSPITAL_LOGO_PATH): ?>
                    <img src="<?php echo HOSPITAL_LOGO_PATH; ?>?t=<?php echo time(); ?>" alt="<?php echo htmlspecialchars(HOSPITAL_NAME); ?> Logo" class="logo">
                <?php else: ?>
                    <div class="logo-placeholder"><?php echo htmlspecialchars(mb_substr(HOSPITAL_NAME, 0, 1, 'UTF-8')); ?></div>
                <?php endif; ?>
                <h3><?php echo htmlspecialchars(HOSPITAL_NAME); ?></h3>
                <?php if (HOSPITAL_SECONDARY_NAME): ?>
                    <p><?php echo htmlspecialchars(HOSPITAL_SECONDARY_NAME); ?></p>
                <?php endif; ?>
            </div>
            <nav> 
                <ul>
                    <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=dashboard" class="<?php echo ($page === 'dashboard') ? 'active' : ''; ?>">仪表盘</a></li>
                    
                    <?php if (user_has_role('admin')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="<?php echo (strpos($page, 'admin_user') !== false || $page === 'admin_users') ? 'active' : ''; ?>">用户管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="<?php echo (strpos($page, 'admin_department') !== false || $page === 'admin_departments') ? 'active' : ''; ?>">科室管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_items_dashboard" 
                               class="<?php echo (strpos($page, 'admin_item') !== false || 
                                                strpos($page, 'admin_lab_test') !== false || 
                                                strpos($page, 'admin_imaging_exam') !== false ||
                                                strpos($page, 'admin_drug') !== false || 
                                                $page === 'admin_items_dashboard') ? 'active' : ''; ?>">项目与药品</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_system_settings" class="<?php echo ($page === 'admin_system_settings' || $page === 'admin_update_system_settings_action') ? 'active' : ''; ?>">系统设置</a></li>
                    <?php endif; ?>
                    
                    <?php if (user_has_role('receptionist')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_register" 
                               class="<?php echo ($page === 'reception_register') ? 'active' : ''; ?>">患者挂号</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_appointments" 
                               class="<?php echo ($page === 'reception_appointments') ? 'active' : ''; ?>">挂号管理</a></li>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=reception_billing" 
                               class="<?php echo ($page === 'reception_billing') ? 'active' : ''; ?>">患者缴费</a></li>
                    <?php endif; ?>

                     <?php if (user_has_role('doctor')): ?>
                        <li><a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_dashboard" 
                               class="<?php echo (strpos($page, 'doctor_') !== false || $page === 'dashboard' || $page === 'doctor_print_medical_record') ? 'active' : ''; ?>">我的工作台</a></li>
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
                // 路由逻辑：根据用户角色和页面参数调用相应的控制器函数
                if (user_has_role('admin')) {
                    switch ($page) {
                        case 'dashboard': admin_dashboard($pdo); break;
                        case 'admin_users': admin_users_list($pdo); break;
                        case 'admin_add_user': admin_add_user_form($pdo); break;
                        case 'admin_create_user_action': admin_create_user($pdo); break;
                        case 'admin_edit_user': admin_edit_user_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_user_action': admin_update_user($pdo); break;
                        case 'admin_delete_user_action': admin_delete_user($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_departments': admin_departments_list($pdo); break;
                        case 'admin_add_department': admin_add_department_form($pdo); break;
                        case 'admin_create_department_action': admin_create_department($pdo); break;
                        case 'admin_edit_department': admin_edit_department_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_department_action': admin_update_department($pdo); break;
                        case 'admin_delete_department_action': admin_delete_department($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_system_settings': admin_system_settings_form($pdo); break;
                        case 'admin_update_system_settings_action': admin_update_system_settings($pdo); break;
                        case 'admin_items_dashboard': admin_items_dashboard($pdo); break; 
                        case 'admin_lab_test_categories': admin_lab_test_categories_list($pdo); break;
                        case 'admin_add_lab_test_category': admin_add_lab_test_category_form($pdo); break;
                        case 'admin_create_lab_test_category_action': admin_create_lab_test_category($pdo); break;
                        case 'admin_edit_lab_test_category': admin_edit_lab_test_category_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_lab_test_category_action': admin_update_lab_test_category($pdo); break;
                        case 'admin_delete_lab_test_category_action': admin_delete_lab_test_category($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_lab_test_items': admin_lab_test_items_list($pdo); break;
                        case 'admin_add_lab_test_item': admin_add_lab_test_item_form($pdo); break;
                        case 'admin_create_lab_test_item_action': admin_create_lab_test_item($pdo); break;
                        case 'admin_edit_lab_test_item': admin_edit_lab_test_item_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_lab_test_item_action': admin_update_lab_test_item($pdo); break;
                        case 'admin_delete_lab_test_item_action': admin_delete_lab_test_item($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_imaging_exam_categories': admin_imaging_exam_categories_list($pdo); break;
                        case 'admin_add_imaging_exam_category': admin_add_imaging_exam_category_form($pdo); break;
                        case 'admin_create_imaging_exam_category_action': admin_create_imaging_exam_category($pdo); break;
                        case 'admin_edit_imaging_exam_category': admin_edit_imaging_exam_category_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_imaging_exam_category_action': admin_update_imaging_exam_category($pdo); break;
                        case 'admin_delete_imaging_exam_category_action': admin_delete_imaging_exam_category($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_imaging_exam_items': admin_imaging_exam_items_list($pdo); break;
                        case 'admin_add_imaging_exam_item': admin_add_imaging_exam_item_form($pdo); break;
                        case 'admin_create_imaging_exam_item_action': admin_create_imaging_exam_item($pdo); break;
                        case 'admin_edit_imaging_exam_item': admin_edit_imaging_exam_item_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_imaging_exam_item_action': admin_update_imaging_exam_item($pdo); break;
                        case 'admin_delete_imaging_exam_item_action': admin_delete_imaging_exam_item($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_drug_categories': admin_drug_categories_list($pdo); break;
                        case 'admin_add_drug_category': admin_add_drug_category_form($pdo); break;
                        case 'admin_create_drug_category_action': admin_create_drug_category($pdo); break;
                        case 'admin_edit_drug_category': admin_edit_drug_category_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_drug_category_action': admin_update_drug_category($pdo); break;
                        case 'admin_delete_drug_category_action': admin_delete_drug_category($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_drugs': admin_drugs_list($pdo); break;
                        case 'admin_add_drug': admin_add_drug_form($pdo); break;
                        case 'admin_create_drug_action': admin_create_drug($pdo); break;
                        case 'admin_edit_drug': admin_edit_drug_form($pdo, (int)($_GET['id'] ?? 0)); break;
                        case 'admin_update_drug_action': admin_update_drug($pdo); break;
                        case 'admin_delete_drug_action': admin_delete_drug($pdo, (int)($_GET['id'] ?? 0)); break;
                        default:
                            if ($page === 'dashboard') admin_dashboard($pdo); 
                            else echo "<p>管理员请求的页面 '" . htmlspecialchars($page) . "' 未找到或正在建设中。</p>";
                            break;
                    }
                } elseif (user_has_role('receptionist')) {
                    switch ($page) {
                        case 'dashboard': 
                        case 'reception_register':
                            reception_register_form($pdo);
                            break;
                        case 'reception_search_patient_action': 
                            reception_search_patient($pdo); 
                            break;
                        case 'reception_process_registration_action': 
                            reception_process_registration($pdo); 
                            break;
                        case 'reception_confirm_payment_action': 
                            reception_confirm_payment($pdo); 
                            break;
                        case 'reception_appointments': 
                            reception_appointment_list($pdo);
                            break;
                        case 'reception_cancel_appointment_action': 
                            reception_cancel_appointment_action($pdo);
                            break;
                        case 'reception_process_refund_action': 
                            reception_process_refund_action($pdo);
                            break;
                        case 'reception_billing': 
                            reception_billing_form($pdo);
                            break;
                        case 'reception_process_bill_payment_action': 
                            reception_process_bill_payment_action($pdo);
                            break;
                        default: 
                            reception_register_form($pdo); 
                            break;
                    }
                } elseif (user_has_role('doctor')) {
                     switch ($page) {
                        case 'dashboard': 
                        case 'doctor_dashboard':
                            doctor_dashboard_or_select_department($pdo);
                            break;
                        case 'doctor_set_working_department_action': 
                            doctor_set_working_department($pdo);
                            break;
                        case 'doctor_switch_department': 
                            doctor_switch_department($pdo);
                            break;
                        case 'doctor_patient_list': 
                            doctor_patient_list($pdo);
                            break;
                        case 'doctor_consultation': 
                            doctor_consultation_page($pdo);
                            break;
                        case 'doctor_save_medical_record_action': 
                            doctor_save_medical_record_action($pdo);
                            break;
                        case 'doctor_show_transfer_form': 
                            doctor_show_transfer_department_form($pdo);
                            break;
                        case 'doctor_process_transfer_department_action': 
                            doctor_process_transfer_department_action($pdo);
                            break;
                        case 'doctor_order_lab_test_action':
                            doctor_order_lab_test_action($pdo);
                            break;
                        case 'doctor_order_imaging_exam_action':
                            doctor_order_imaging_exam_action($pdo);
                            break;
                        case 'doctor_order_prescription_action': 
                            doctor_order_prescription_action($pdo);
                            break;
                        case 'doctor_delete_ordered_lab_test_action':
                            doctor_delete_ordered_lab_test_action($pdo);
                            break;
                        case 'doctor_delete_ordered_imaging_exam_action':
                            doctor_delete_ordered_imaging_exam_action($pdo);
                            break;
                        case 'doctor_delete_prescription_action':
                            doctor_delete_prescription_action($pdo);
                            break;
                        // case 'doctor_print_medical_record': // 这个路由已在文件顶部特殊处理
                        //    doctor_print_medical_record_page($pdo); 
                        //    break;
                        default: 
                            doctor_dashboard_or_select_department($pdo); 
                            break;
                    }
                } else {
                    echo "<p>您的角色 (".htmlspecialchars($user_role ?? '未知').") 的专属页面正在建设中，或您无权访问当前页面。</p>";
                    if ($page === 'dashboard') { 
                        echo "<p>欢迎来到系统！</p>";
                    }
                }
                ?>
                </div>
            </main>
            <footer> 
                &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars(COPYRIGHT_TEXT); ?>
            </footer>
        </div>
    </div>
<script>
    function toggleSidebar() {
        const sidebar = document.querySelector('.sidebar');
        if (sidebar) {
            sidebar.classList.toggle('collapsed'); 
            if (window.innerWidth <= 768) { 
                 sidebar.classList.toggle('open');
            }
        }
    }
    function changeTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        const xhr = new XMLHttpRequest();
        xhr.open("POST", "<?php echo APP_BASE_URL; ?>update_theme.php", true);
        xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
        xhr.onload = function() {
            if (xhr.status >= 200 && xhr.status < 300) {
                if (theme === 'auto') { 
                    applySystemThemePreference();
                }
            } else {
                console.error("更新主题偏好失败。服务器响应: " + xhr.status);
            }
        };
        xhr.onerror = function () {
            console.error("网络错误，更新主题偏好失败。");
        };
        xhr.send("theme=" + encodeURIComponent(theme));
    }
    function applySystemThemePreference() {
        const themeSelect = document.getElementById('theme_select');
        if (!themeSelect) return; 
        const currentSelectedTheme = themeSelect.value;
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
        if (window.innerWidth <= 768) {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && !sidebar.classList.contains('open')) {
                 sidebar.classList.add('collapsed'); 
            }
        }
    });
</script>
</body>
</html>
