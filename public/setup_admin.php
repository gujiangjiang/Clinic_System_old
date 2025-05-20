<?php
// 文件路径: public/setup_admin.php
// 描述: 管理员首次密码设置页面 (版本4 - 改进暗色模式)

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
// 确保 User 模型已引入，因为我们要在首次设置时创建 admin 用户
require_once __DIR__ . '/../app/models/User.php';


$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

$error_message = '';
$success_message = '';

try {
    $stmt_check = $pdo->query("SELECT initial_setup_complete, admin_username FROM settings WHERE id = 1");
    $current_settings_for_setup = $stmt_check->fetch(PDO::FETCH_ASSOC); // 使用不同变量名

    if (!$current_settings_for_setup) {
        die("系统配置错误，无法读取设置。");
    }

    if ((int)$current_settings_for_setup['initial_setup_complete'] === 1) {
        header('Location: ' . APP_BASE_URL . 'index.php');
        exit;
    }
    $admin_username_from_settings = $current_settings_for_setup['admin_username']; 

} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误 (setup_admin.php): " . $e->getMessage());
    $error_message = "检查系统配置时出错，请稍后重试。";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error_message)) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $hospital_name = trim($_POST['hospital_name'] ?? '中心医院');
    $timezone = $_POST['timezone'] ?? 'Asia/Shanghai';
    $default_copyright_text = $hospital_name . ' 版权所有';

    if (empty($new_password) || empty($confirm_password)) {
        $error_message = '新密码和确认密码不能为空。';
    } elseif ($new_password !== $confirm_password) {
        $error_message = '两次输入的密码不匹配。';
    } elseif (strlen($new_password) < 6) {
        $error_message = '密码长度至少为6位。';
    } elseif (empty($hospital_name)) {
        $error_message = '医院名称不能为空。';
    } else {
        $pdo->beginTransaction(); // 开始事务
        try {
            $hashed_password = hash_password($new_password);
            
            // 1. 更新 settings 表
            $update_stmt = $pdo->prepare(
                "UPDATE settings SET admin_password_hash = ?, initial_setup_complete = 1, hospital_name = ?, timezone = ?, copyright_text = ? WHERE id = 1"
            );
            if (!$update_stmt->execute([$hashed_password, $hospital_name, $timezone, $default_copyright_text])) {
                throw new Exception("更新系统设置失败。");
            }

            // 2. 在 users 表中创建 admin 用户记录
            $adminUserData = [
                'username' => $admin_username_from_settings, // 使用 settings 表中的 admin 用户名
                'password' => $new_password, // createUser 会哈希它
                'full_name' => '系统管理员', // 或其他默认全名
                'role' => 'admin',
                'is_active' => 1,
                'theme_preference' => 'auto' // 默认主题
            ];
            // createUser 函数现在不需要 $assignedDepartmentIds 参数，除非明确为医生
            $adminUserIdInUsersTable = createUser($pdo, $adminUserData); 
            
            if (!$adminUserIdInUsersTable) {
                 // 如果 createUser 内部有自己的事务且失败回滚，这里可能需要特定处理
                 // 但我们已修改 createUser 使其在事务内操作，或依赖外部事务
                throw new Exception("在 users 表中创建管理员记录失败。可能是用户名已存在。");
            }

            $pdo->commit(); // 提交事务
            $_SESSION['flash_message'] = '管理员账户设置成功！医院信息及默认版权已更新。请使用 ' . htmlspecialchars($admin_username_from_settings) . ' 和您设置的密码登录。';
            header('Location: ' . APP_BASE_URL . 'index.php');
            exit;

        } catch (Exception $e) { // 捕获自定义异常和PDOException
            $pdo->rollBack(); // 回滚事务
            error_log("管理员首次设置失败: " . $e->getMessage());
            $error_message = '管理员设置过程中发生错误：' . $e->getMessage();
        }
    }
}

$available_timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);
$initial_theme_for_setup = 'auto'; 
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?php echo htmlspecialchars($initial_theme_for_setup); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - 初始管理员设置</title>
    <link rel="stylesheet" href="<?php echo APP_BASE_URL; ?>assets/css/style.css">
    <style>
        body { 
            font-family: 'Inter', Arial, sans-serif; 
            background-color: var(--bg-color-main); /* 使用CSS变量 */
            color: var(--text-color-primary); /* 使用CSS变量 */
            display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; box-sizing: border-box; 
        }
        .setup-container { 
            background-color: var(--bg-color-content); /* 使用CSS变量 */
            border: 1px solid var(--border-color-light); /* 添加边框 */
            padding: 30px 40px; border-radius: 8px; box-shadow: 0 4px 12px var(--shadow-color-medium); width: 100%; max-width: 450px; 
        }
        h2 { text-align: center; color: var(--text-color-primary); margin-bottom: 25px; }
        .form-group label { color: var(--text-color-secondary); }
        .form-group input[type="text"],
        .form-group input[type="password"],
        .form-group select { 
            background-color: var(--bg-color-input);
            color: var(--text-color-primary);
            border: 1px solid var(--border-color-input);
            /* 其他样式保持 */
            width: 100%; padding: 12px; border-radius: 5px; box-sizing: border-box; font-size: 16px; 
        }
        .form-group input:focus, .form-group select:focus { 
            border-color: var(--border-color-input-focus); 
            box-shadow: 0 0 0 2px var(--shadow-color-input-focus); 
            /* 其他样式保持 */
            outline: none; 
        }
        .btn-submit { 
            background-color: var(--bg-color-button-primary); 
            color: var(--text-color-button-primary); 
            /* 其他样式保持 */
            width: 100%; padding: 12px; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; font-weight: bold; transition: background-color 0.3s ease; 
        }
        .btn-submit:hover { background-color: var(--bg-color-button-primary-hover); }
        .info-message { /* 样式已在 style.css 通过变量定义，这里可移除或保留特定微调 */
            background-color: var(--message-info-bg); 
            color: var(--message-info-text); 
            border: 1px solid var(--message-info-border);
            /* 其他样式保持 */
            padding: 10px; margin-bottom:15px; font-size: 13px; 
        }
        /* error-message 和 success-message 应该也从 style.css 继承 */
    </style>
</head>
<body>
    <div class="setup-container">
        <h2>首次管理员设置</h2>
        <p class="info-message">欢迎使用 <?php echo APP_NAME; ?>！请设置您的管理员密码、医院名称和系统时区以完成初始配置。页脚版权信息将根据医院名称自动生成。</p>
        <?php if ($error_message): ?>
            <div class="message error-message"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>
        <?php if ($success_message): ?>
            <div class="message success-message"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>
        <form action="<?php echo APP_BASE_URL; ?>setup_admin.php" method="POST">
            <div class="form-group">
                <label for="admin_username">管理员用户名</label>
                <input type="text" id="admin_username" name="admin_username" value="<?php echo htmlspecialchars($admin_username_from_settings ?? 'admin'); ?>" readonly disabled style="background-color: #e9ecef;">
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
<script>
    function applyInitialThemeForSetup() {
        const htmlElement = document.documentElement;
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            htmlElement.setAttribute('data-theme', 'dark');
        } else {
            htmlElement.setAttribute('data-theme', 'light');
        }
    }
    document.addEventListener('DOMContentLoaded', function() {
        applyInitialThemeForSetup();
        const timezoneSelect = document.getElementById('timezone');
        <?php if ($_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
        if (timezoneSelect) {
            try {
                const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (browserTimezone) {
                    for (let i = 0; i < timezoneSelect.options.length; i++) {
                        if (timezoneSelect.options[i].value === browserTimezone) {
                            timezoneSelect.value = browserTimezone;
                            break;
                        }
                    }
                }
            } catch (e) { console.warn("无法获取浏览器时区: ", e); }
        }
        <?php endif; ?>
        const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        function handleSystemThemeChange(event) {
            document.documentElement.setAttribute('data-theme', event.matches ? 'dark' : 'light');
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
