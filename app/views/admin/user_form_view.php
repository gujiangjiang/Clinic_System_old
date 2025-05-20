<?php
// 文件路径: app/views/admin/user_form_view.php
// 描述: 添加或编辑用户的表单视图 (版本2 - 确保科室列表正确加载)

$is_edit_mode = isset($user) && !empty($user);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_user_action&id=' . htmlspecialchars($user['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_user_action';

$available_roles = [
    'receptionist' => '挂号收费员',
    'doctor' => '医生',
    'nurse' => '护士',
    'lab_technician' => '检验技师',
    'radiology_technician' => '放射技师',
    'pharmacist' => '药剂师'
];

// $departments 应该由 AdminController 在调用此视图前准备好并传递过来
// 例如: $data['departments'] = getAllDepartments($pdo); load_admin_view('user_form_view', $pdo, $data);
// 这里我们假设 $departments 变量已经存在于当前作用域 (由 extract($data) 创建)
// 如果 $departments 未定义或为空，则尝试获取 (作为后备，但不推荐)
if (!isset($departments) || empty($departments)) {
    if (function_exists('getAllDepartments')) { // 确保函数存在 (Department.php 应已被包含)
        $departments = getAllDepartments($pdo, true); // 获取激活的科室
    } else {
        // 如果 getAllDepartments 函数不存在 (例如 Department.php 未被正确包含)
        // 则 $departments 会是空数组，下拉列表会显示 "暂无可用的科室"
        error_log("警告 (user_form_view.php): getAllDepartments 函数未找到或科室数据未由控制器提供。");
        $departments = [];
    }
}

// 用于表单回填的旧POST数据 (如果验证失败)
$old_input = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']); // 用后即焚

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑用户' : '添加新用户')); ?></h2>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <div class="form-group">
            <label for="username">用户名 <span class="required">*</span></label>
            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($old_input['username'] ?? ($user['username'] ?? '')); ?>" required <?php echo $is_edit_mode ? 'readonly style="background-color: #e9ecef;"' : ''; ?>>
            <?php if ($is_edit_mode): ?>
                <small>用户名在编辑模式下不可更改。</small>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="full_name">全名 <span class="required">*</span></label>
            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($old_input['full_name'] ?? ($user['full_name'] ?? '')); ?>" required>
        </div>

        <div class="form-group">
            <label for="password"><?php echo $is_edit_mode ? '新密码 (留空则不修改)' : '密码 <span class="required">*</span>'; ?></label>
            <input type="password" id="password" name="password" <?php echo !$is_edit_mode ? 'required minlength="6"' : 'minlength="6"'; ?>>
        </div>
        <?php if (!$is_edit_mode): ?>
        <div class="form-group">
            <label for="confirm_password">确认密码 <span class="required">*</span></label>
            <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
        </div>
        <?php endif; ?>


        <div class="form-group">
            <label for="role">角色 <span class="required">*</span></label>
            <select id="role" name="role" required>
                <option value="">-- 请选择角色 --</option>
                <?php
                $selected_role = $old_input['role'] ?? ($user['role'] ?? '');
                foreach ($available_roles as $role_key => $role_name): ?>
                    <option value="<?php echo $role_key; ?>" <?php echo $selected_role === $role_key ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($role_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="department_id">所属科室</label>
            <select id="department_id" name="department_id">
                <option value="">-- 无 --</option>
                <?php if (!empty($departments)):
                    $selected_department_id = $old_input['department_id'] ?? ($user['department_id'] ?? null);
                    foreach ($departments as $department): ?>
                        <option value="<?php echo htmlspecialchars($department['id']); ?>" <?php echo $selected_department_id == $department['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($department['name']); ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="" disabled>暂无可用的科室 (请先添加科室)</option>
                <?php endif; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="title">职称</label>
            <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($old_input['title'] ?? ($user['title'] ?? '')); ?>">
        </div>

        <div class="form-group">
            <label for="theme_preference">主题偏好</label>
            <select id="theme_preference" name="theme_preference">
                <?php $selected_theme = $old_input['theme_preference'] ?? ($user['theme_preference'] ?? 'auto'); ?>
                <option value="auto" <?php echo $selected_theme === 'auto' ? 'selected' : ''; ?>>自动</option>
                <option value="light" <?php echo $selected_theme === 'light' ? 'selected' : ''; ?>>明亮</option>
                <option value="dark" <?php echo $selected_theme === 'dark' ? 'selected' : ''; ?>>夜间</option>
            </select>
        </div>

        <div class="form-group">
            <?php
            // is_active 的回填逻辑:
            // 1. 如果有 old_input['is_active'] (表单提交过且验证失败)，则使用它。
            // 2. 如果是编辑模式且 $user['is_active'] 存在，则使用它。
            // 3. 如果是添加模式且没有 old_input，默认为选中 (true)。
            $is_active_checked = true; // 默认值
            if (isset($old_input['is_active_submitted'])) { // 检查是否是从表单提交回来的
                 $is_active_checked = isset($old_input['is_active']);
            } elseif ($is_edit_mode && isset($user['is_active'])) {
                 $is_active_checked = (bool)$user['is_active'];
            }
            ?>
            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $is_active_checked ? 'checked' : ''; ?>>
            <label for="is_active" class="checkbox-label">账户已激活</label>
            <input type="hidden" name="is_active_submitted" value="1">
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新用户' : '创建用户'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>
<script>
    <?php if (!$is_edit_mode): ?>
    const passwordField = document.getElementById('password');
    const confirmPasswordField = document.getElementById('confirm_password');
    const form = document.querySelector('.form-styled');

    if (form && passwordField && confirmPasswordField) {
        form.addEventListener('submit', function(event) {
            if (passwordField.value !== confirmPasswordField.value) {
                alert('两次输入的密码不匹配！请重新输入。');
                confirmPasswordField.focus();
                event.preventDefault();
            }
        });
    }
    <?php endif; ?>
</script>
