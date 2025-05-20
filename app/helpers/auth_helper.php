<?php
// 文件路径: app/helpers/auth_helper.php
// 描述: 认证相关的辅助函数 (密码处理, 会话等)

// 确保会话已启动 (通常在 config/app.php 或主入口文件处理)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

/**
 * 对密码进行哈希处理。
 *
 * @param string $password 明文密码。
 * @return string 返回哈希后的密码。
 */
function hash_password(string $password): string {
    // 使用 PHP 内建的 password_hash 函数，它使用安全的哈希算法 (目前默认为 BCRYPT)
    // PASSWORD_DEFAULT 会选择当前 PHP 版本支持的最强算法
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * 验证明文密码是否与哈希后的密码匹配。
 *
 * @param string $password 明文密码。
 * @param string $hashed_password 数据库中存储的哈希密码。
 * @return bool 如果密码匹配则返回 true，否则返回 false。
 */
function verify_password(string $password, string $hashed_password): bool {
    return password_verify($password, $hashed_password);
}

/**
 * 设置用户登录会话。
 *
 * @param array $user 用户信息数组 (例如: id, username, role)。
 * @return void
 */
function set_login_session(array $user): void {
    // 清理旧的会话数据，然后设置新的
    session_regenerate_id(true); // 防止会话固定攻击
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['logged_in'] = true;
    if (isset($user['theme_preference'])) {
        $_SESSION['theme_preference'] = $user['theme_preference'];
    }
}

/**
 * 销毁用户登录会话 (退出登录)。
 *
 * @return void
 */
function destroy_login_session(): void {
    // 清空所有会话变量
    $_SESSION = array();

    // 如果使用基于 cookie 的会话，则删除会话 cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    // 最后，销毁会话
    session_destroy();
}

/**
 * 检查用户是否已登录。
 *
 * @return bool 如果已登录则返回 true，否则返回 false。
 */
function is_logged_in(): bool {
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true && isset($_SESSION['user_id']);
}

/**
 * 获取当前登录用户的ID。
 *
 * @return int|null 如果用户已登录则返回用户ID，否则返回 null。
 */
function get_current_user_id(): ?int {
    return $_SESSION['user_id'] ?? null;
}

/**
 * 获取当前登录用户的角色。
 *
 * @return string|null 如果用户已登录则返回用户角色，否则返回 null。
 */
function get_current_user_role(): ?string {
    return $_SESSION['role'] ?? null;
}

/**
 * 检查当前用户是否具有特定角色。
 *
 * @param string $role 要检查的角色。
 * @return bool 如果用户具有该角色则返回 true，否则返回 false。
 */
function user_has_role(string $role): bool {
    return is_logged_in() && get_current_user_role() === $role;
}

/**
 * 检查当前用户是否是管理员。
 * (假设管理员角色在数据库中定义为 'admin')
 *
 * @return bool
 */
function is_admin(): bool {
    // 这个函数需要根据实际的管理员角色定义来调整
    // 1. 检查 settings 表中的 admin_username 和 admin_password_hash 是否匹配当前会话
    // 2. 或者 users 表中是否有 role='admin' 的用户，并且其 id 与会话中的 user_id 匹配
    // 对于我们的系统，管理员是固定的 'admin' 用户，其密码存在 settings 表
    // 普通用户在 users 表。这里我们先简单处理，后续登录逻辑会更复杂。
    // 此函数主要用于检查已登录用户是否为 'admin' 角色。
    return user_has_role('admin');
}

/**
 * 如果用户未登录，则重定向到登录页面。
 *
 * @param string $redirect_url 重定向到的登录页面 URL。默认为 'login.php'。
 * @return void
 */
function require_login(string $redirect_url = 'login.php'): void {
    if (!is_logged_in()) {
        // 可以考虑在重定向时附带一个参数，指示登录后返回到当前页面
        // header('Location: ' . APP_BASE_URL . $redirect_url . '?redirect=' . urlencode($_SERVER['REQUEST_URI']));
        header('Location: ' . APP_BASE_URL . $redirect_url);
        exit;
    }
}

/**
 * 如果用户已登录，则重定向到指定页面 (例如仪表盘)。
 *
 * @param string $redirect_url 重定向到的页面 URL。默认为 'index.php'。
 * @return void
 */
function redirect_if_logged_in(string $redirect_url = 'index.php'): void {
    if (is_logged_in()) {
        header('Location: ' . APP_BASE_URL . $redirect_url);
        exit;
    }
}

?>
