<?php
// 文件路径: app/helpers/message_helper.php
// 描述: 用于处理和显示全局会话消息（Flash Messages）的助手 (版本 3 - 最终版)。

// --- 设置消息 (会覆盖旧消息) ---

if (!function_exists('set_success_message')) {
    function set_success_message(string $message): void {
        $_SESSION['success_message'] = $message;
    }
}

if (!function_exists('set_error_message')) {
    function set_error_message(string $message): void {
        $_SESSION['error_message'] = $message;
    }
}

if (!function_exists('set_info_message')) {
    function set_info_message(string $message): void {
        $_SESSION['info_message'] = $message;
    }
}


// --- 追加消息 (在现有消息后添加) ---

if (!function_exists('append_success_message')) {
    function append_success_message(string $message, string $separator = ' '): void {
        $existing = $_SESSION['success_message'] ?? '';
        $_SESSION['success_message'] = trim($existing . $separator . $message);
    }
}

if (!function_exists('append_error_message')) {
    function append_error_message(string $message, string $separator = ' '): void {
        $existing = $_SESSION['error_message'] ?? '';
        $_SESSION['error_message'] = trim($existing . $separator . $message);
    }
}

if (!function_exists('append_info_message')) {
    function append_info_message(string $message, string $separator = ' '): void {
        $existing = $_SESSION['info_message'] ?? '';
        $_SESSION['info_message'] = trim($existing . $separator . $message);
    }
}


// --- 检查和显示 ---

if (!function_exists('is_message_set')) {
    function is_message_set(string $type = 'error'): bool {
        $key = $type . '_message';
        return isset($_SESSION[$key]) && !empty(trim($_SESSION[$key]));
    }
}

if (!function_exists('display_flash_messages')) {
    function display_flash_messages(): void {
        $types = ['success', 'error', 'info'];
        foreach ($types as $type) {
            $key = $type . '_message';
            if (isset($_SESSION[$key]) && !empty(trim($_SESSION[$key]))) {
                echo '<div class="message ' . $type . '-message">' . htmlspecialchars($_SESSION[$key]) . '</div>';
                unset($_SESSION[$key]);
            }
        }
    }
}
