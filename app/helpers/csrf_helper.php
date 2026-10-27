<?php
// 文件路径: app/helpers/csrf_helper.php
// 描述: CSRF（跨站请求伪造）防护辅助函数：会话令牌的生成、注入与校验。
//       校验方式：POST 字段 csrf_token 或请求头 X-CSRF-Token，两者任选其一。

require_once __DIR__ . '/message_helper.php';

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

/**
 * 获取（必要时生成）当前会话的 CSRF 令牌。
 * 令牌存放在会话中，登录后会话 ID 重新生成时令牌保持不变。
 */
function get_csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * 生成表单隐藏字段（供关键页面表单直接使用）。
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(get_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * 生成 meta 标签（csrf.js 会读取它并为全部 POST 表单/AJAX 自动附加令牌）。
 */
function csrf_meta_tag(): string {
    return '<meta name="csrf-token" content="'
        . htmlspecialchars(get_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * 从当前请求中提取用户提交的 CSRF 令牌（POST 字段优先，其次请求头）。
 */
function get_request_csrf_token(): ?string {
    if (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) {
        return $_POST['csrf_token'];
    }
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        return $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    return null;
}

/**
 * 校验请求中的 CSRF 令牌是否与会话令牌一致（恒定时间比较）。
 */
function verify_csrf_token(?string $token = null): bool {
    if ($token === null) {
        $token = get_request_csrf_token();
    }
    if (!is_string($token) || $token === '') {
        return false;
    }
    $session_token = $_SESSION['csrf_token'] ?? '';
    return $session_token !== '' && hash_equals($session_token, $token);
}

/**
 * 判断当前请求是否为 AJAX/接口请求（此类请求失败时返回 JSON 而不是页面跳转）。
 */
function is_ajax_request(): bool {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        return true;
    }
    if (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
        return true;
    }
    return false;
}

/**
 * 强制校验 CSRF 令牌：失败时终止请求。
 * - AJAX/接口请求：返回 JSON 403
 * - 常规表单请求：设置错误消息并跳转回仪表盘
 */
function require_valid_csrf(): void {
    if (verify_csrf_token()) {
        return;
    }

    if (is_ajax_request()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode([
            'status'  => 'error',
            'error'   => '安全验证失败，请刷新页面后重试。',
            'message' => '安全验证失败，请刷新页面后重试。',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    set_error_message('安全验证失败，请刷新页面后重试。');
    header('Location: ' . APP_BASE_URL . 'index.php?page=dashboard');
    exit;
}
