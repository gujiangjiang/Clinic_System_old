<?php
/**
 * -------------------------------------------------------------------------
 * 文件路径: public/setup_admin.php
 * 文件描述: 系统首次安装时，用于设置超级管理员密码和基本信息的页面。
 * [已重构] 已完全接入新的消息助手和Toast通知系统。
 * -------------------------------------------------------------------------
 */

// --- 1. 核心依赖加载 ---
require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/models/User.php';
// 引入消息助手，以便使用 set_success_message, set_error_message 等函数
require_once __DIR__ . '/../app/helpers/message_helper.php';
// 引入 CSRF 助手（生成/校验安装表单令牌）
require_once __DIR__ . '/../app/helpers/csrf_helper.php';

// --- 2. 初始化 ---
$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

$error_message = ''; // 用于在当前页面直接显示的错误信息
$admin_username_from_settings = 'admin'; // 默认值

try {
    // 检查系统是否已经完成初始化
    $stmt_check = $pdo->query("SELECT initial_setup_complete, admin_username FROM settings WHERE id = 1");
    $current_settings_for_setup = $stmt_check->fetch(PDO::FETCH_ASSOC); 

    if (!$current_settings_for_setup) {
        die("系统配置错误，无法读取设置。请检查数据库连接和 'settings' 表结构。");
    }

    // 如果已完成设置，直接跳转到主页
    if ((int)$current_settings_for_setup['initial_setup_complete'] === 1) {
        header('Location: ' . APP_BASE_URL . 'index.php');
        exit;
    }
    // 从数据库获取预设的管理员用户名
    $admin_username_from_settings = $current_settings_for_setup['admin_username']; 

} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误 (setup_admin.php): " . $e->getMessage());
    $error_message = "检查系统配置时出错，请稍后重试。";
}

// --- 3. 表单提交处理 ---
// CSRF 校验：首次安装表单必须携带有效令牌
$csrf_failed = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf_token()) {
    $error_message = '安全验证失败，请刷新页面后重试。';
    $csrf_failed = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$csrf_failed && empty($error_message)) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $hospital_name = trim($_POST['hospital_name'] ?? '中心医院');
    $timezone = $_POST['timezone'] ?? 'Asia/Shanghai';
    $default_copyright_text = $hospital_name . ' 版权所有';

    // 表单验证
    if (empty($new_password) || empty($confirm_password)) {
        $error_message = '新密码和确认密码不能为空。';
    } elseif ($new_password !== $confirm_password) {
        $error_message = '两次输入的密码不匹配。';
    } elseif (strlen($new_password) < 6) {
        $error_message = '密码长度至少为6位。';
    } elseif (empty($hospital_name)) {
        $error_message = '医院名称不能为空。';
    } else {
        try {
            // 步骤 1: 更新系统设置表
            $hashed_password = hash_password($new_password);
            $update_stmt = $pdo->prepare(
                "UPDATE settings SET admin_password_hash = ?, initial_setup_complete = 1, hospital_name = ?, timezone = ?, copyright_text = ? WHERE id = 1"
            );
            if (!$update_stmt->execute([$hashed_password, $hospital_name, $timezone, $default_copyright_text])) {
                throw new Exception("更新系统设置失败。");
            }

            // 步骤 2: 在users表中创建对应的管理员记录
            $adminUserData = [
                'username' => $admin_username_from_settings, 
                'password' => $new_password, 
                'full_name' => '系统管理员', 
                'role' => 'admin',
                'is_active' => 1,
                'theme_preference' => 'auto' 
            ];
            $adminUserIdInUsersTable = createUser($pdo, $adminUserData); 
            
            if (!$adminUserIdInUsersTable) {
                throw new Exception("在 users 表中创建管理员记录失败。可能是用户名已存在。");
            }

            // 如果两个步骤都成功了，设置成功消息并重定向到登录页
            $success_message_text = '管理员账户设置成功！请使用 ' . htmlspecialchars($admin_username_from_settings) . ' 和您设置的密码登录。';
            set_success_message($success_message_text);
            header('Location: ' . APP_BASE_URL . 'login.php');
            exit;

        } catch (Exception $e) { 
            // 如果过程中发生任何错误，自动回滚设置，以便用户重试
            $stmt_check_revert = $pdo->query("SELECT initial_setup_complete FROM settings WHERE id = 1");
            $settings_after_fail = $stmt_check_revert->fetch(PDO::FETCH_ASSOC);
            if ($settings_after_fail && (int)$settings_after_fail['initial_setup_complete'] === 1) {
                error_log("管理员设置: 创建用户失败, 正在自动回滚系统设置...");
                $revert_stmt = $pdo->prepare("UPDATE settings SET admin_password_hash = NULL, initial_setup_complete = 0 WHERE id = 1");
                $revert_stmt->execute();
                error_log("管理员设置: 系统设置已回滚。");
            }
            
            error_log("管理员首次设置失败: " . $e->getMessage());
            $error_message = '管理员设置过程中发生错误：' . $e->getMessage();
        }
    }
}

// --- 4. 视图准备 ---
$available_timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
$initial_theme_for_setup = 'auto'; 
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo htmlspecialchars($initial_theme_for_setup); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - 初始管理员设置</title>
    <?php // CSRF 令牌 meta（csrf.js 读取后自动为表单/AJAX 附加令牌） ?>
    <?php echo csrf_meta_tag(); ?>
    
    <?php // [关键修复] 在加载任何CSS之前，立即运行主题初始化脚本以防止闪烁 ?>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/theme_init.js"></script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/csrf.js"></script>
    
    <!-- 引用主样式、设置页特定样式和Toast通知样式 -->
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/setup_page.css">
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/toast.css">
</head>
<body class="setup-page">
    <div class="setup-container">
        <h2>首次管理员设置</h2>
        <p class="info-message">欢迎使用 <?php echo APP_NAME; ?>！请设置您的管理员密码、医院名称和系统时区以完成初始配置。</p>
        
        <?php if ($error_message): ?>
            <!-- 此处为页面内部的错误提示，非Toast，因为不需要重定向 -->
            <div class="message error-message"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <form action="<?php echo APP_BASE_URL; ?>setup_admin.php" method="POST">
            <?php echo csrf_field(); ?>
            <div class="form-group">
                <label for="admin_username">管理员用户名</label>
                <input type="text" id="admin_username" name="admin_username" value="<?php echo htmlspecialchars($admin_username_from_settings ?? 'admin'); ?>" readonly disabled>
                 <small>管理员用户名固定为 '<?php echo htmlspecialchars($admin_username_from_settings ?? 'admin'); ?>'，不可更改。</small>
            </div>
            <div class="form-group">
                <label for="new_password">新密码</label>
                <input type="password" id="new_password" name="new_password" required minlength="6">
            </div>
            <div class="form-group">
                <label for="confirm_password">确认新密码</label>
                <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
            </div>
            <div class="form-group">
                <label for="hospital_name">医院名称</label>
                <input type="text" id="hospital_name" name="hospital_name" value="<?php echo htmlspecialchars($_POST['hospital_name'] ?? '中心医院'); ?>" required>
            </div>
            <div class="form-group">
                <label for="timezone">系统时区</label>
                <select id="timezone" name="timezone" required>
                    <?php
                    $selected_timezone = $_POST['timezone'] ?? date_default_timezone_get(); 
                    foreach ($available_timezones as $tz) {
                        echo '<option value="' . htmlspecialchars($tz) . '"' . ($tz === $selected_timezone ? ' selected' : '') . '>' . htmlspecialchars($tz) . '</option>';
                    }
                    ?>
                </select>
                <small>选择系统运行的默认时区。建议选择您所在位置的时区。</small>
            </div>
            <button type="submit" class="btn-submit">保存设置并完成</button>
        </form>
    </div>

    <!-- Toast通知的HTML容器 -->
    <div id="toast-container"></div>

    <script>
        window.IS_POST_REQUEST = <?php echo json_encode($_SERVER['REQUEST_METHOD'] === 'POST'); ?>;
    </script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/toast.js"></script>
    <script src="<?php echo APP_BASE_URL; ?>assets/js/setup_page.js"></script>

<!-- 调用PHP函数来生成触发Toast的脚本 -->
<?php display_flash_messages(); ?>

</body>
</html>
