<?php
// 文件路径: app/views/admin/admin_change_password_form_view.php
// 描述: 管理员修改自身密码的表单视图 (版本2 - 添加原密码字段)

$page_title = $page_title ?? '修改管理员密码'; // 确保 $page_title 已定义

$form_data = $_SESSION['form_input_data'] ?? [];
$error_message = $_SESSION['error_message'] ?? null;
$success_message = $_SESSION['success_message'] ?? null;

unset($_SESSION['form_input_data'], $_SESSION['error_message'], $_SESSION['success_message']);

$admin_username_to_display = $_SESSION['username'] ?? 'admin'; 

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title); ?></h2>
    <p>
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-sm btn-secondary">&laquo; 返回用户列表</a>
    </p>

    <?php if ($success_message): ?>
        <div class="message success-message"><?php echo htmlspecialchars($success_message); ?></div>
    <?php endif; ?>
    <?php if ($error_message): ?>
        <div class="message error-message"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php?page=admin_update_admin_password_action" method="POST" class="form-styled" style="max-width: 500px;">
        <p>您正在为管理员账户 <strong><?php echo htmlspecialchars($admin_username_to_display); ?></strong> 修改密码。</p>
        
        <div class="form-group">
            <label for="old_password">原密码 <span class="required">*</span></label>
            <input type="password" id="old_password" name="old_password" class="form-control" required>
        </div>

        <div class="form-group">
            <label for="new_password">新密码 <span class="required">*</span></label>
            <input type="password" id="new_password" name="new_password" class="form-control" required minlength="6">
            <small>密码长度至少6位。</small>
        </div>

        <div class="form-group">
            <label for="confirm_password">确认新密码 <span class="required">*</span></label>
            <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6">
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">更新密码</button>
        </div>
    </form>
</div>
