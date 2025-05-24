<?php
// 文件路径: app/views/admin/user_form_view.php
// 描述: 添加或编辑用户的表单视图 (版本10 - 严格按角色控制科室字段的显隐)

$is_edit_mode = $is_edit_mode ?? false; 
$is_editing_super_admin = $is_editing_super_admin ?? false; 

$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_user_action&id=' . htmlspecialchars($user['id'] ?? '') :
    APP_BASE_URL . 'index.php?page=admin_create_user_action';

$available_roles = defined('USER_ROLES') ? USER_ROLES : [];
if (defined('ROLE_ADMIN') && is_admin()) { 
    $available_roles[ROLE_ADMIN] = '管理员';
}

$all_departments = $departments ?? []; 
$doctor_assigned_ids_from_controller = $user_assigned_department_ids ?? []; 

if (!isset($all_options) && file_exists(__DIR__ . '/../../../config/options_data.php')) {
    $all_options = require __DIR__ . '/../../../config/options_data.php';
}
$user_titles_all_categories = [ 
    'titles_doctor' => $all_options['titles_doctor'] ?? [],
    'titles_nurse' => $all_options['titles_nurse'] ?? [],
    'titles_technician' => $all_options['titles_technician'] ?? [],
    'titles_pharmacist' => $all_options['titles_pharmacist'] ?? [],
    'titles_other' => $all_options['titles_other'] ?? [],
];
$roles_requiring_title = $all_options['roles_requiring_title'] ?? [];
$role_to_titles_key_map = $all_options['role_to_titles_key_map'] ?? [];


$old_input = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']); 

$current_username = $old_input['username'] ?? ($user['username'] ?? '');
$current_full_name = $old_input['full_name'] ?? ($user['full_name'] ?? '');
$current_role = $old_input['role'] ?? ($user['role'] ?? '');
// 主科室ID仅在非医生角色且表单回填或编辑时使用
$current_primary_department_id = $old_input['department_id'] ?? (($is_edit_mode && $current_role !== (defined('ROLE_DOCTOR') ? ROLE_DOCTOR : 'doctor')) ? ($user['department_id'] ?? null) : null);

$current_title = $old_input['title'] ?? ($user['title'] ?? '');
$current_theme_preference = $old_input['theme_preference'] ?? ($user['theme_preference'] ?? 'auto');

$is_active_checked = true;
if (isset($old_input['is_active_submitted'])) {
     $is_active_checked = isset($old_input['is_active']);
} elseif ($is_edit_mode && isset($user['is_active'])) {
     $is_active_checked = (bool)$user['is_active'];
}

$selected_doctor_departments = $old_input['departments'] ?? ($is_edit_mode && $current_role === (defined('ROLE_DOCTOR') ? ROLE_DOCTOR : 'doctor') ? $doctor_assigned_ids_from_controller : []);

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
                <select id="role" name="role" class="form-control" required <?php echo ($is_edit_mode && $is_editing_super_admin) ? 'disabled' : ''; ?> onchange="handleRoleChange(this.value)">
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

            <div class="form-group" id="titleGroup" style="display:none;"> 
                <label for="title">职称 <span id="title_required_indicator" class="required" style="display:none;">*</span></label>
                <select id="title" name="title" class="form-control">
                    <option value="">--请选择职称--</option>
                    <?php // 职称选项将由JavaScript动态填充 ?>
                </select>
            </div>

            <div class="form-group" id="single_department_selector" style="display:none;">
                <label for="department_id">所属主科室</label>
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
            
            <div class="form-group" id="multi_department_selector" style="display:none;">
                <label>可管理科室 (仅医生)</label>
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
    .department-checkbox-group { 
        max-height: 200px; 
        overflow-y: auto; 
        border: 1px solid var(--border-color-input); 
        padding: 10px; 
        border-radius: 4px; 
        background-color: var(--bg-color-input); 
        display: flex; 
        flex-wrap: wrap; 
        gap: 10px 15px; 
    }
    .department-checkbox-group .checkbox-item { 
        display: inline-flex; 
        align-items: center; 
        margin-bottom: 0; 
        margin-right: 15px; 
    }
    .department-checkbox-group .checkbox-item:last-child { margin-right: 0; }
    .department-checkbox-group .checkbox-item input[type="checkbox"] { margin-right: 5px; vertical-align: middle; }
    .department-checkbox-group .checkbox-item label { font-weight: normal; vertical-align: middle; color: var(--text-color-primary); margin-bottom:0; }
    .form-control-readonly { background-color: var(--bg-color-input-disabled) !important; cursor: not-allowed; }
</style>

<script>
    const allTitlesByRole = <?php echo json_encode($user_titles_all_categories); ?>;
    const phpRolesRequiringTitle = <?php echo json_encode($roles_requiring_title); ?>;
    const phpRoleDoctor = '<?php echo defined("ROLE_DOCTOR") ? ROLE_DOCTOR : "doctor"; ?>';
    const phpRoleToTitlesKeyMap = <?php echo json_encode($role_to_titles_key_map); ?>;
    const currentSelectedTitleForJS = '<?php echo $current_title; // 用于编辑时回显，确保JS能拿到初始值 ?>';
    
    // 移除 phpRoleAdmin 和 phpRoleReceptionist，因为它们不再用于科室显隐判断

    function handleRoleChange(selectedRole) {
        const titleGroup = document.getElementById('titleGroup');
        const titleSelect = document.getElementById('title');
        const titleRequiredIndicator = document.getElementById('title_required_indicator');
        const singleDeptSelector = document.getElementById('single_department_selector');
        const multiDeptSelector = document.getElementById('multi_department_selector');
        const mainDepartmentSelect = document.getElementById('department_id');

        // 职称逻辑
        if (phpRolesRequiringTitle.includes(selectedRole)) {
            if(titleGroup) titleGroup.style.display = 'block';
            if(titleSelect) {
                titleSelect.setAttribute('required', 'required');
                // 当角色改变时，如果当前选中的职称不属于新角色的职称列表，则清空职称选择
                // 否则，尝试保持或根据 currentSelectedTitleForJS 回显
                let titleToPreselect = '';
                if (selectedRole === '<?php echo $current_role; ?>') { // 仅在编辑模式且角色未改变时，使用 $current_title
                     titleToPreselect = currentSelectedTitleForJS;
                }
                populateTitleOptions(selectedRole, titleToPreselect);
            }
            if(titleRequiredIndicator) titleRequiredIndicator.style.display = 'inline';
        } else {
            if(titleGroup) titleGroup.style.display = 'none';
            if(titleSelect) {
                titleSelect.removeAttribute('required');
                titleSelect.innerHTML = '<option value="">--请选择职称--</option>'; 
                titleSelect.value = ""; 
            }
            if(titleRequiredIndicator) titleRequiredIndicator.style.display = 'none';
        }

        // 科室选择逻辑: 只有医生显示多选科室，其他角色不显示任何科室选择
        if (selectedRole === phpRoleDoctor) {
            if(singleDeptSelector) singleDeptSelector.style.display = 'none';
            if(mainDepartmentSelect) mainDepartmentSelect.value = ''; // 清空主科室（虽然它现在总是隐藏）
            if(multiDeptSelector) multiDeptSelector.style.display = 'block';
        } else { 
            // 对于所有非医生角色，都隐藏两种科室选择器
            if(singleDeptSelector) singleDeptSelector.style.display = 'none';
            if(mainDepartmentSelect) mainDepartmentSelect.value = '';
            if(multiDeptSelector) multiDeptSelector.style.display = 'none';
            const doctorDeptCheckboxes = document.querySelectorAll('#multi_department_selector input[type="checkbox"]');
            doctorDeptCheckboxes.forEach(cb => cb.checked = false);
        }
    }

    function populateTitleOptions(selectedRole, titleToPreselect) {
        const titleSelect = document.getElementById('title');
        if (!titleSelect) return;

        titleSelect.innerHTML = '<option value="">--请选择职称--</option>'; 

        const titlesKey = phpRoleToTitlesKeyMap[selectedRole]; 
        const titlesForSelectedRole = titlesKey ? allTitlesByRole[titlesKey] : [];

        if (titlesForSelectedRole && titlesForSelectedRole.length > 0) {
            titlesForSelectedRole.forEach(title => {
                const option = document.createElement('option');
                option.value = title;
                option.textContent = title;
                if (title === titleToPreselect) { // 使用传入的预选值
                    option.selected = true;
                }
                titleSelect.appendChild(option);
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        const roleSelect = document.getElementById('role');
        if (roleSelect) {
            // 页面加载时，使用 $current_role (PHP中已确定的当前角色) 来初始化
            handleRoleChange('<?php echo $current_role; ?>'); 
            
            roleSelect.addEventListener('change', function() {
                // 当角色改变时，currentSelectedTitleForJS (即PHP的$current_title) 可能不再适用
                // 此时 populateTitleOptions 应该使用空字符串作为预选值，除非有新的逻辑
                handleRoleChange(this.value);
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
