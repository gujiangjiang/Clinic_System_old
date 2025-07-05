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

/**
 * [核心修改] 生成用于显示Toast通知的JavaScript脚本。
 * 此函数会检查会话中的所有消息，并为每条消息生成一个JS调用。
 * 它不再直接输出HTML。
 */
if (!function_exists('display_flash_messages')) {
    function display_flash_messages(): void {
        $messages_to_show = [];
        $types = ['success', 'error', 'info'];

        foreach ($types as $type) {
            $key = $type . '_message';
            if (isset($_SESSION[$key]) && !empty(trim($_SESSION[$key]))) {
                // 将消息和类型存入数组，以便生成脚本
                $messages_to_show[] = [
                    'message' => $_SESSION[$key],
                    'type' => $type
                ];
                unset($_SESSION[$key]); // 取出后立即销毁
            }
        }

        // 如果有需要显示的消息，则生成脚本块
        if (!empty($messages_to_show)) {
            echo "<script>\n";
            // 确保在DOM加载完毕后执行，以防showToast函数还未定义
            echo "document.addEventListener('DOMContentLoaded', function() {\n";
            foreach ($messages_to_show as $msg) {
                // 对消息进行JSON编码，以安全地将其作为字符串传递给JS函数
                $json_message = json_encode($msg['message'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                echo "    showToast({$json_message}, '{$msg['type']}');\n";
            }
            echo "});\n";
            echo "</script>\n";
        }
    }
}
