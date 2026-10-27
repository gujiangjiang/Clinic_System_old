<?php
// 文件路径: public/update_theme.php
// 描述: 处理用户主题偏好设置更新的 AJAX 请求

require_once __DIR__ . '/../config/app.php'; // 启动会话
require_once __DIR__ . '/../app/helpers/database_helper.php';
require_once __DIR__ . '/../app/helpers/auth_helper.php';
require_once __DIR__ . '/../app/helpers/csrf_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_logged_in()) {
    // CSRF 校验：主题更新请求必须携带有效令牌
    if (!verify_csrf_token()) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => '安全验证失败，请刷新页面后重试。']);
        exit;
    }

    $theme = $_POST['theme'] ?? 'auto';
    $allowed_themes = ['auto', 'light', 'dark'];

    if (in_array($theme, $allowed_themes)) {
        $user_id = get_current_user_id();
        $_SESSION['theme_preference'] = $theme; // 更新会话中的偏好

        // 更新数据库中的用户偏好
        $pdo = get_pdo_connection();
        if ($pdo && $user_id !== null) {
            // 特殊处理 admin 用户，其设置不在 users 表
            if ($user_id === 0 && get_current_user_role() === 'admin') {
                // 管理员的主题偏好可以考虑存在 settings 表，或不持久化到数据库仅用会话
                // 为简单起见，此处暂不为 admin 持久化到数据库，仅依赖会话
                // 或者，如果需要，可以扩展 settings 表来存储 admin 的偏好
                // error_log("Admin theme preference updated in session to: " . $theme);
            } else if ($user_id > 0) { // 普通用户
                try {
                    $stmt = $pdo->prepare("UPDATE users SET theme_preference = ? WHERE id = ?");
                    $stmt->execute([$theme, $user_id]);
                    // error_log("User ID: $user_id theme preference updated in DB to: " . $theme);
                } catch (PDOException $e) {
                    error_log("更新用户主题偏好到数据库失败: " . $e->getMessage());
                    // 即便数据库更新失败，会话中的偏好也已更新，下次登录会重新从数据库加载
                }
            }
        }
        // 返回成功响应
        http_response_code(200);
        echo json_encode(['status' => 'success', 'message' => '主题已更新。']);
    } else {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => '无效的主题。']);
    }
} else {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => '未授权或请求方法错误。']);
}
exit;
?>
