<?php
/**
 * 文件路径: app/views/layouts/redirect_with_message_view.php (新建)
 * 描述: 一个通用的消息提示和自动跳转页面。
 *
 * 调用此视图前，需要定义以下变量:
 * $redirect_message (string): 要显示给用户的消息。
 * $redirect_url (string): 3秒后要跳转到的目标URL。
 * $message_type (string): 消息类型 ('info', 'error', 'success')，用于Toast通知。
 */

// 设置默认值以防变量未定义
$redirect_message = $redirect_message ?? '操作无效，即将返回。';
$redirect_url = $redirect_url ?? (APP_BASE_URL . 'index.php?page=dashboard');
$message_type = $message_type ?? 'info';
?>

<div class="redirect-container" style="text-align: center; padding: 50px;">
    <h2>提示</h2>
    <p><?php echo htmlspecialchars($redirect_message); ?></p>
    <p>系统将在 <span id="countdown">3</span> 秒后自动跳转...</p>
    <p>如果浏览器没有反应，请<a href="<?php echo htmlspecialchars($redirect_url); ?>">点击这里</a>手动跳转。</p>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 立即显示一个Toast通知，提供即时反馈（json_encode 保证 JS 字符串上下文安全）
    if (typeof showToast === 'function') {
        showToast(<?php echo json_encode($redirect_message, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo json_encode($message_type, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>);
    }

    // 开始倒计时
    let seconds = 3;
    const countdownElement = document.getElementById('countdown');
    
    const interval = setInterval(function() {
        seconds--;
        if (countdownElement) {
            countdownElement.textContent = seconds;
        }
        if (seconds <= 0) {
            clearInterval(interval);
            window.location.href = <?php echo json_encode($redirect_url, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
        }
    }, 1000);
});
</script>
