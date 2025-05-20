<?php
// 文件路径: public/setup_admin.php
// 描述: 管理员首次密码设置页面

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

$error_message = '';
$success_message = '';

// 检查系统初始设置是否已完成
try {
    $stmt_check = $pdo->query("SELECT initial_setup_complete, admin_username FROM settings WHERE id = 1");
    $current_settings = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$current_settings) {
        die("系统配置错误，无法读取设置。");
    }

    if ((int)$current_settings['initial_setup_complete'] === 1) {
        // 如果设置已完成，重定向到主页或登录页
        header('Location: ' . APP_BASE_URL . 'index.php');
        exit;
    }
    $admin_username = $current_settings['admin_username']; // 获取默认的管理员用户名

} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误 (setup_admin.php): " . $e->getMessage());
    $error_message = "检查系统配置时出错，请稍后重试。";
}


// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error_message)) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $hospital_name = trim($_POST['hospital_name'] ?? '中心医院');
    $timezone = $_POST['timezone'] ?? 'Asia/Shanghai'; // 默认时区

    // 基本验证
    if (empty($new_password) || empty($confirm_password)) {
        $error_message = '新密码和确认密码不能为空。';
    } elseif ($new_password !== $confirm_password) {
        $error_message = '两次输入的密码不匹配。';
    } elseif (strlen($new_password) < 6) { // 简单密码长度校验
        $error_message = '密码长度至少为6位。';
    } elseif (empty($hospital_name)) {
        $error_message = '医院名称不能为空。';
    } else {
        // 验证通过，更新数据库
        try {
            $hashed_password = hash_password($new_password);

            $update_stmt = $pdo->prepare(
                "UPDATE settings SET admin_password_hash = ?, initial_setup_complete = 1, hospital_name = ?, timezone = ? WHERE id = 1"
            );
            if ($update_stmt->execute([$hashed_password, $hospital_name, $timezone])) {
                // 设置成功后，可以尝试自动登录管理员或提示其前往登录页面
                // 为了简单起见，我们直接重定向到 index.php，它会再导向 login.php
                $_SESSION['flash_message'] = '管理员密码设置成功！医院名称和时区已更新。请使用 admin 和您设置的密码登录。';
                header('Location: ' . APP_BASE_URL . 'index.php');
                exit;
            } else {
                $error_message = '更新管理员设置失败，请重试。';
            }
        } catch (PDOException $e) {
            error_log("更新管理员设置时发生数据库错误: " . $e->getMessage());
            $error_message = '数据库操作失败，请联系管理员。';
        }
    }
}

// 获取可用时区列表 (可选，用于下拉选择)
$available_timezones = DateTimeZone::listIdentifiers(DateTimeZone::ALL);

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - 初始管理员设置</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f0f2f5; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; box-sizing: border-box; }
        .setup-container { background-color: #fff; padding: 30px 40px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.15); width: 100%; max-width: 450px; }
        h2 { text-align: center; color: #333; margin-bottom: 25px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: bold; color: #555; }
        .form-group input[type="text"],
        .form-group input[type="password"],
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 16px;
        }
        .form-group input:focus, .form-group select:focus { border-color: #007bff; outline: none; box-shadow: 0 0 0 2px rgba(0,123,255,.25); }
        .btn-submit {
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
        .btn-submit:hover { background-color: #0056b3; }
        .message {
            padding: 12px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-size: 14px;
            text-align: center;
        }
        .error-message { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .success-message { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .info-message { background-color: #e2e3e5; color: #383d41; border: 1px solid #d6d8db; padding: 10px; margin-bottom:15px; font-size: 13px; }
    </style>
</head>
<body>
    <div class="setup-container">
        <h2>首次管理员设置</h2>
        <p class="info-message">欢迎使用 <?php echo APP_NAME; ?>！请设置您的管理员密码、医院名称和系统时区以完成初始配置。</p>

        <?php if ($error_message): ?>
            <div class="message error-message"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>
        <?php if ($success_message): ?>
            <div class="message success-message"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>

        <form action="<?php echo APP_BASE_URL; ?>setup_admin.php" method="POST">
            <div class="form-group">
                <label for="admin_username">管理员用户名</label>
                <input type="text" id="admin_username" name="admin_username" value="<?php echo htmlspecialchars($admin_username ?? 'admin'); ?>" readonly disabled style="background-color: #e9ecef;">
                 <small>管理员用户名固定为 '<?php echo htmlspecialchars($admin_username ?? 'admin'); ?>'，不可更改。</small>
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
                    // 尝试获取浏览器时区作为默认值 (需要 JS 配合才能完美实现，这里仅做后端预选)
                    $selected_timezone = $_POST['timezone'] ?? date_default_timezone_get(); // 获取 PHP 默认或上次提交的值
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
    // 尝试通过 JavaScript 自动选择浏览器时区 (如果用户未手动选择过)
    // 仅在页面首次加载时，如果 PHP 未能提供一个 POST 过来的值，则尝试设置
    document.addEventListener('DOMContentLoaded', function() {
        const timezoneSelect = document.getElementById('timezone');
        // 检查 PHP 是否已经通过 POST 数据或默认值设置了 selected
        // 如果 PHP 已经设置了一个非 'Asia/Shanghai' (或其他硬编码默认值) 的值，我们可能不想覆盖它
        // 或者，更简单：如果用户已经提交过表单 (有POST数据)，则不覆盖
        <?php if ($_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
        if (timezoneSelect) {
            try {
                const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (browserTimezone) {
                    let found = false;
                    for (let i = 0; i < timezoneSelect.options.length; i++) {
                        if (timezoneSelect.options[i].value === browserTimezone) {
                            timezoneSelect.value = browserTimezone;
                            found = true;
                            break;
                        }
                    }
                    // 如果浏览器时区不在列表中，则不作更改，保留PHP的默认值
                }
            } catch (e) {
                console.warn("无法获取浏览器时区: ", e);
            }
        }
        <?php endif; ?>
    });
</script>
</body>
</html>
