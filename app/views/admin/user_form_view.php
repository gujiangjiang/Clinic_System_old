<?php
// 文件路径: app/views/admin/user_form_view.php
// 描述: 添加或编辑用户的表单视图 (版本6 - 最终修正医生已分配科室复选框的勾选逻辑)

// 由 AdminController 加载
// 控制器应传递: $page_title, 
// $user (用于编辑), 
// $departments (所有可用科室列表, 在此视图中被赋值给 $all_departments), 
// $user_assigned_department_ids (医生已分配的科室ID数组，仅编辑医生时从此获取)

$is_edit_mode = isset($user) && !empty($user);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_user_action&id=' . htmlspecialchars($user['id'] ?? '') :
    APP_BASE_URL . 'index.php?page=admin_create_user_action';

// 使用在 config/app.php 中定义的 USER_ROLES 常量
$available_roles = defined('USER_ROLES') ? USER_ROLES : [
    'receptionist' => '挂号收费员', // Fallback
    'doctor' => '医生',
    'nurse' => '护士',
    'lab_technician' => '检验技师',
    'radiology_technician' => '影像技师',
    'pharmacist' => '药剂师'
];

if (defined('ROLE_ADMIN') && is_admin()) { 
    $available_roles[ROLE_ADMIN] = '管理员';
}

$all_departments = $departments ?? []; 

// 用于表单回填的旧POST数据
$old_input = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']); 

$current_username = $old_input['username'] ?? ($user['username'] ?? '');
$current_full_name = $old_input['full_name'] ?? ($user['full_name'] ?? '');
$current_role = $old_input['role'] ?? ($user['role'] ?? '');
$current_primary_department_id = $old_input['department_id'] ?? ($user['department_id'] ?? null);
$current_title = $old_input['title'] ?? ($user['title'] ?? '');
$current_theme_preference = $old_input['theme_preference'] ?? ($user['theme_preference'] ?? 'auto');

$is_active_checked = true;
if (isset($old_input['is_active_submitted'])) {
     $is_active_checked = isset($old_input['is_active']);
} elseif ($is_edit_mode && isset($user['is_active'])) {
     $is_active_checked = (bool)$user['is_active'];
}

// 关键修复：确保 $selected_doctor_departments 使用从控制器传递的 $user_assigned_department_ids
// $user_assigned_department_ids 变量应该由控制器在编辑医生时传递过来
$doctor_assigned_ids_from_controller = $user_assigned_department_ids ?? [];

$selected_doctor_departments = $old_input['departments'] ?? ($is_edit_mode && $current_role === (defined('ROLE_DOCTOR') ? ROLE_DOCTOR : 'doctor') ? $doctor_assigned_ids_from_controller : []);

$is_editing_super_admin = ($is_edit_mode && defined('SUPER_ADMIN_USERNAME') && $user['username'] === SUPER_ADMIN_USERNAME && defined('ROLE_ADMIN') && $user['role'] === ROLE_ADMIN);

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑用户' : '添加新用户')); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-sm btn-secondary">&laquo; 返回用户列表</a></p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <?php if ($is_edit_mode): ?>
            <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($user['id']); ?>">
        <?php endif; ?>

        <fieldset>
            <legend>基本信息</legend>
            <div class="form-group">
                <label for="username">用户名 <span class="required">*</span></label>
                <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($current_username); ?>" required <?php echo ($is_edit_mode && $is_editing_super_admin) ? 'readonly style="background-color: var(--bg-color-input-disabled);"' : ''; ?>>
                <?php if ($is_edit_mode && $is_editing_super_admin): ?>
                    <small class="text-muted">超级管理员的用户名不可修改。</small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="full_name">全名 <span class="required">*</span></label>
                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($current_full_name); ?>" required>
            </div>

            <div class="form-group">
                <label for="password"><?php echo $is_edit_mode ? '新密码 (留空则不修改)' : '密码 <span class="required">*</span>'; ?></label>
                <input type="password" id="password" name="password" class="form-control" 
                       minlength="6" <?php echo !$is_edit_mode ? 'required' : ''; ?>>
                 <?php if ($is_edit_mode): ?>
                    <small>留空则不修改当前密码。</small>
                <?php else: ?>
                    <small>密码长度至少6位。</small>
                <?php endif; ?>
            </div>
            <?php if (!$is_edit_mode): ?>
            <div class="form-group">
                <label for="confirm_password">确认密码 <span class="required">*</span></label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="6">
            </div>
            <?php endif; ?>
        </fieldset>

        <fieldset>
            <legend>角色与权限</legend>
            <div class="form-group">
                <label for="role">角色 <span class="required">*</span></label>
                <select id="role" name="role" class="form-control" required <?php echo ($is_edit_mode && $is_editing_super_admin) ? 'disabled' : ''; ?> onchange="toggleDepartmentSelection(this.value)">
                    <option value="">-- 请选择角色 --</option>
                    <?php foreach ($available_roles as $role_key => $role_name): ?>
                        <option value="<?php echo $role_key; ?>" <?php echo $current_role === $role_key ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($role_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                 <?php if ($is_edit_mode && $is_editing_super_admin): ?>
                    <small class="text-muted">超级管理员的角色不可修改。</small>
                    <input type="hidden" name="role" value="<?php echo htmlspecialchars(ROLE_ADMIN); ?>">
                <?php endif; ?>
            </div>

            <div class="form-group" id="single_department_selector" style="<?php echo ($current_role === (defined('ROLE_DOCTOR') ? ROLE_DOCTOR : 'doctor')) ? 'display:none;' : ''; ?>">
                <label for="department_id">所属科室 (非医生)</label>
                <select id="department_id" name="department_id" class="form-control">
                    <option value="">-- 无 --</option>
                    <?php if (!empty($all_departments)): ?>
                        <?php foreach ($all_departments as $department): ?>
                            <option value="<?php echo htmlspecialchars($department['id']); ?>" <?php echo $current_primary_department_id == $department['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($department['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="" disabled>暂无可用科室</option>
                    <?php endif; ?>
                </select>
            </div>
            
            <div class="form-group" id="multi_department_selector" style="<?php echo ($current_role === (defined('ROLE_DOCTOR') ? ROLE_DOCTOR : 'doctor')) ? '' : 'display:none;'; ?>">
                <label>所属科室 (医生可多选)</label>
                <div class="department-checkbox-group">
                    <?php if (!empty($all_departments)): ?>
                        <?php foreach ($all_departments as $department): ?>
                            <div class="checkbox-item">
                                <input type="checkbox" 
                                       id="dept_<?php echo htmlspecialchars($department['id']); ?>" 
                                       name="departments[]" 
                                       value="<?php echo htmlspecialchars($department['id']); ?>"
                                       <?php echo in_array($department['id'], $selected_doctor_departments) ? 'checked' : ''; ?>>
                                <label for="dept_<?php echo htmlspecialchars($department['id']); ?>"><?php echo htmlspecialchars($department['name']); ?></label>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>暂无可用科室，请先在“科室管理”中添加。</p>
                    <?php endif; ?>
                </div>
                <small>医生可以被分配到多个科室。非医生角色此项无效。</small>
            </div>

            <div class="form-group">
                <label for="title">职称</label>
                <input type="text" id="title" name="title" class="form-control" value="<?php echo htmlspecialchars($current_title); ?>">
            </div>
            
            <div class="form-group">
                <label for="theme_preference">主题偏好</label>
                 <select id="theme_preference" name="theme_preference" class="form-control">
                    <option value="auto" <?php echo $current_theme_preference === 'auto' ? 'selected' : ''; ?>>自动</option>
                    <option value="light" <?php echo $current_theme_preference === 'light' ? 'selected' : ''; ?>>明亮</option>
                    <option value="dark" <?php echo $current_theme_preference === 'dark' ? 'selected' : ''; ?>>夜间</option>
                </select>
            </div>

            <div class="form-group">
                <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $is_active_checked ? 'checked' : ''; ?>>
                <label for="is_active" class="checkbox-label">账户已激活</label>
                <input type="hidden" name="is_active_submitted" value="1">
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新用户' : '创建用户'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>

<style>
    .department-checkbox-group { max-height: 200px; overflow-y: auto; border: 1px solid var(--border-color-input); padding: 10px; border-radius: 4px; background-color: var(--bg-color-input); }
    .department-checkbox-group .checkbox-item { display: block; margin-bottom: 8px; }
    .department-checkbox-group .checkbox-item:last-child { margin-bottom: 0; }
    .department-checkbox-group .checkbox-item input[type="checkbox"] { margin-right: 8px; vertical-align: middle; }
    .department-checkbox-group .checkbox-item label { font-weight: normal; vertical-align: middle; color: var(--text-color-primary); }
    .form-control-readonly { background-color: var(--bg-color-input-disabled) !important; cursor: not-allowed; }
</style>

<script>
    function toggleDepartmentSelection(selectedRole) {
        const singleDeptSelector = document.getElementById('single_department_selector');
        const multiDeptSelector = document.getElementById('multi_department_selector');
        const singleDeptDropdown = document.getElementById('department_id');
        const doctorRoleConstant = '<?php echo defined("ROLE_DOCTOR") ? ROLE_DOCTOR : "doctor"; ?>';

        if (selectedRole === doctorRoleConstant) {
            if(singleDeptSelector) singleDeptSelector.style.display = 'none';
            if(multiDeptSelector) multiDeptSelector.style.display = 'block';
            if(singleDeptDropdown) singleDeptDropdown.removeAttribute('required'); 
        } else {
            if(singleDeptSelector) singleDeptSelector.style.display = 'block';
            if(multiDeptSelector) multiDeptSelector.style.display = 'none';
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const roleSelect = document.getElementById('role');
        if (roleSelect) {
            toggleDepartmentSelection(roleSelect.value); 
            roleSelect.addEventListener('change', function() {
                toggleDepartmentSelection(this.value);
            });
        }
        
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
    });
</script>
