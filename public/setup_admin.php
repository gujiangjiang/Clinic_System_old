<?php
// 文件路径: public/setup_admin.php
// 描述: 管理员首次密码设置页面 (版本2 - 优化默认页脚版权信息逻辑)

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';

$pdo = get_pdo_connection();
if (!$pdo) {
    die("发生严重错误，无法连接到数据库。请联系管理员。");
}

$error_message = '';
$success_message = '';

try {
    $stmt_check = $pdo->query("SELECT initial_setup_complete, admin_username FROM settings WHERE id = 1");
    $current_settings = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$current_settings) {
        die("系统配置错误，无法读取设置。");
    }

    if ((int)$current_settings['initial_setup_complete'] === 1) {
        header('Location: ' . APP_BASE_URL . 'index.php');
        exit;
    }
    $admin_username = $current_settings['admin_username']; 

} catch (PDOException $e) {
    error_log("检查系统设置时发生数据库错误 (setup_admin.php): " . $e->getMessage());
    $error_message = "检查系统配置时出错，请稍后重试。";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error_message)) {
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $hospital_name = trim($_POST['hospital_name'] ?? '中心医院');
    $timezone = $_POST['timezone'] ?? 'Asia/Shanghai';
    
    // 根据医院名称生成默认版权信息
    $default_copyright_text = $hospital_name . ' 版权所有';
    // 如果用户在首次设置时也想自定义版权，可以添加一个字段，否则使用默认生成的
    // 为简化，这里我们直接使用生成的默认值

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
            $hashed_password = hash_password($new_password);

            // 更新 settings 表，同时设置 copyright_text
            $update_stmt = $pdo->prepare(
                "UPDATE settings SET admin_password_hash = ?, initial_setup_complete = 1, hospital_name = ?, timezone = ?, copyright_text = ? WHERE id = 1"
            );
            // 在 execute 中传递 copyright_text
            if ($update_stmt->execute([$hashed_password, $hospital_name, $timezone, $default_copyright_text])) {
                $_SESSION['flash_message'] = '管理员密码设置成功！医院信息及默认版权已更新。请使用 admin 和您设置的密码登录。';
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
        .form-group select { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 5px; box-sizing: border-box; font-size: 16px; }
        .form-group input:focus, .form-group select:focus { border-color: #007bff; outline: none; box-shadow: 0 0 0 2px rgba(0,123,255,.25); }
        .btn-submit { width: 100%; padding: 12px; background-color: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer; font-size: 16px; font-weight: bold; transition: background-color 0.3s ease; }
        .btn-submit:hover { background-color: #0056b3; }
        .message { padding: 12px; margin-bottom: 20px; border-radius: 5px; font-size: 14px; text-align: center; }
        .error-message { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .success-message { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .info-message { background-color: #e2e3e5; color: #383d41; border: 1px solid #d6d8db; padding: 10px; margin-bottom:15px; font-size: 13px; }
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
    document.addEventListener('DOMContentLoaded', function() {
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
            } catch (e) {
                console.warn("无法获取浏览器时区: ", e);
            }
        }
        <?php endif; ?>
    });
</script>
</body>
</html>
