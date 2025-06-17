<?php // ============================================================= ?>
<?php // 文件: app/views/receptionist/partials/_billing_messages.php ?>
<?php // ============================================================= ?>
<?php if (isset($_SESSION['success_message'])): ?>
    <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['error_message'])): ?>
    <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['info_message'])): ?>
    <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
<?php endif; ?>