<?php
// 文件路径: app/helpers/auth_helper.php
// 描述: 认证相关的辅助函数 (版本2 - 在会话中存储全名和职称)

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

function hash_password(string $password): string {
    return password_hash($password, PASSWORD_DEFAULT);
}

function verify_password(string $password, string $hashed_password): bool {
    return password_verify($password, $hashed_password);
}

/**
 * 设置用户登录会话。
 *
 * @param array $user 用户信息数组 (必须包含: id, username, role; 可选: theme_preference, full_name, title)。
 * @return void
 */
function set_login_session(array $user): void {
    session_regenerate_id(true); 
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['logged_in'] = true;
    
    // 存储额外信息到会话
    $_SESSION['full_name'] = $user['full_name'] ?? $user['username']; // 如果没有全名，用用户名代替
    $_SESSION['title'] = $user['title'] ?? ''; // 职称
    $_SESSION['theme_preference'] = $user['theme_preference'] ?? 'auto';
}

function destroy_login_session(): void {
    $_SESSION = array();
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}

function is_logged_in(): bool {
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true && isset($_SESSION['user_id']);
}

function get_current_user_id(): ?int {
    // 对于 admin (id=0 from settings, but id from users table if exists)
    // 确保这里返回的是 users 表中的 ID
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function get_current_user_role(): ?string {
    return $_SESSION['role'] ?? null;
}

function user_has_role(string $role): bool {
    return is_logged_in() && get_current_user_role() === $role;
}

function is_admin(): bool {
    return user_has_role('admin');
}

function require_login(string $redirect_url = 'login.php'): void {
    if (!is_logged_in()) {
        header('Location: ' . APP_BASE_URL . $redirect_url);
        exit;
    }
}

function redirect_if_logged_in(string $redirect_url = 'index.php'): void {
    if (is_logged_in()) {
        header('Location: ' . APP_BASE_URL . $redirect_url);
        exit;
    }
}

?>
