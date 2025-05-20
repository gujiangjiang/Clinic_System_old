<?php
// 文件路径: app/views/admin/user_form_view.php
// 描述: 添加或编辑用户的表单视图 (版本3 - 医生多科室UI)

// 由 AdminController 加载
// $page_title, $user (用于编辑), $departments (所有可用科室列表), 
// $assigned_department_ids (医生已分配的科室ID数组，仅编辑医生时) 由控制器传递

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

// $departments 变量应由 AdminController 传递
$all_departments = $departments ?? []; // 重命名以避免与 $user['department_id'] 混淆
$doctor_assigned_dept_ids = $assigned_department_ids ?? []; // 医生已分配的科室ID

// 用于表单回填的旧POST数据
$old_input = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']); // 用后即焚

$current_username = $old_input['username'] ?? ($user['username'] ?? '');
$current_full_name = $old_input['full_name'] ?? ($user['full_name'] ?? '');
$current_role = $old_input['role'] ?? ($user['role'] ?? '');
// department_id 现在主要用于非医生角色或医生的“主要”科室（如果表单支持这种概念）
// 对于医生多选，我们将使用名为 'departments[]' 的复选框数组
$current_primary_department_id = $old_input['department_id'] ?? ($user['department_id'] ?? null);
$current_title = $old_input['title'] ?? ($user['title'] ?? '');
$current_theme_preference = $old_input['theme_preference'] ?? ($user['theme_preference'] ?? 'auto');

$is_active_checked = true;
if (isset($old_input['is_active_submitted'])) {
     $is_active_checked = isset($old_input['is_active']);
} elseif ($is_edit_mode && isset($user['is_active'])) {
     $is_active_checked = (bool)$user['is_active'];
}

// 如果是编辑医生，且 $old_input['departments'] 存在 (表单提交失败回填)
// 否则，使用 $doctor_assigned_dept_ids
$selected_doctor_departments = $old_input['departments'] ?? ($is_edit_mode && $current_role === 'doctor' ? $doctor_assigned_dept_ids : []);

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
            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($current_username); ?>" required <?php echo $is_edit_mode ? 'readonly style="background-color: #e9ecef;"' : ''; ?>>
            <?php if ($is_edit_mode): ?>
                <small>用户名在编辑模式下不可更改。</small>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="full_name">全名 <span class="required">*</span></label>
            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($current_full_name); ?>" required>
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
            <select id="role" name="role" required onchange="toggleDepartmentSelection(this.value)">
                <option value="">-- 请选择角色 --</option>
                <?php foreach ($available_roles as $role_key => $role_name): ?>
                    <option value="<?php echo $role_key; ?>" <?php echo $current_role === $role_key ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($role_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" id="single_department_selector" style="<?php echo ($current_role === 'doctor') ? 'display:none;' : ''; ?>">
            <label for="department_id">所属科室 (非医生)</label>
            <select id="department_id" name="department_id">
                <option value="">-- 无 --</option>
                <?php if (!empty($all_departments)): ?>
                    <?php foreach ($all_departments as $department): ?>
                        <option value="<?php echo htmlspecialchars($department['id']); ?>" <?php echo $current_primary_department_id == $department['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($department['name']); ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="" disabled>暂无可用的科室</option>
                <?php endif; ?>
            </select>
        </div>
        
        <div class="form-group" id="multi_department_selector" style="<?php echo ($current_role === 'doctor') ? '' : 'display:none;'; ?>">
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
                    <p>暂无可用的科室，请先在“科室管理”中添加。</p>
                <?php endif; ?>
            </div>
        </div>


        <div class="form-group">
            <label for="title">职称</label>
            <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($current_title); ?>">
        </div>

        <div class="form-group">
            <label for="theme_preference">主题偏好</label>
            <select id="theme_preference" name="theme_preference">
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

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新用户' : '创建用户'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>

<style>
    /* ... (之前的表单样式保持不变) ... */
    .department-checkbox-group {
        max-height: 200px; /* 如果科室过多，允许滚动 */
        overflow-y: auto;
        border: 1px solid var(--border-color-input);
        padding: 10px;
        border-radius: 4px;
        background-color: var(--bg-color-input); /* 与输入框背景一致 */
    }
    .department-checkbox-group .checkbox-item {
        display: block; /* 每个复选框占一行 */
        margin-bottom: 8px;
    }
    .department-checkbox-group .checkbox-item:last-child {
        margin-bottom: 0;
    }
    .department-checkbox-group .checkbox-item input[type="checkbox"] {
        margin-right: 8px;
        vertical-align: middle;
    }
    .department-checkbox-group .checkbox-item label {
        font-weight: normal;
        vertical-align: middle;
        color: var(--text-color-primary);
    }
</style>

<script>
    function toggleDepartmentSelection(selectedRole) {
        const singleDeptSelector = document.getElementById('single_department_selector');
        const multiDeptSelector = document.getElementById('multi_department_selector');
        const singleDeptDropdown = document.getElementById('department_id');

        if (selectedRole === 'doctor') {
            if(singleDeptSelector) singleDeptSelector.style.display = 'none';
            if(multiDeptSelector) multiDeptSelector.style.display = 'block';
            if(singleDeptDropdown) singleDeptDropdown.removeAttribute('required'); // 医生角色时，单选科室非必填
        } else {
            if(singleDeptSelector) singleDeptSelector.style.display = 'block';
            if(multiDeptSelector) multiDeptSelector.style.display = 'none';
            // 非医生角色，根据需要决定 department_id 是否必填
            // 如果所有非医生角色都必须有科室，则加上 required
            // if(singleDeptDropdown) singleDeptDropdown.setAttribute('required', 'required'); 
        }
    }

    // 初始化时调用一次，以确保基于当前角色正确显示/隐藏科室选择器
    document.addEventListener('DOMContentLoaded', function() {
        const roleSelect = document.getElementById('role');
        if (roleSelect) {
            toggleDepartmentSelection(roleSelect.value);
        }
        
        // 客户端密码确认校验 (仅在添加模式)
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
