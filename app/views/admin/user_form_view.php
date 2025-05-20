<?php
// 文件路径: app/views/admin/user_form_view.php
// 描述: 添加或编辑用户的表单视图

// 此视图由 AdminController 中的 admin_add_user_form 或 admin_edit_user_form 函数加载
// $page_title, $user (用于编辑), $departments (科室列表), $roles (角色列表) 由控制器传递

$is_edit_mode = isset($user) && !empty($user); // 判断是编辑模式还是添加模式
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_user_action&id=' . htmlspecialchars($user['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_user_action';

// 预设角色列表 (实际应用中可以从配置或数据库获取)
$available_roles = [
    'receptionist' => '挂号收费员',
    'doctor' => '医生',
    'nurse' => '护士',
    'lab_technician' => '检验技师',
    'radiology_technician' => '放射技师',
    'pharmacist' => '药剂师'
    // 'admin' 角色不应在此处被普通管理员创建或编辑
];

// 假设 $departments 已经由控制器从数据库加载 (例如 getAllDepartments($pdo))
// 为了演示，这里我们先用一个空数组，实际应从 Department 模型获取
// $departments = $departments ?? []; // 确保 $departments 已定义

// 尝试从数据库获取科室列表
if (!isset($departments)) { // 只有当控制器没有传递时才尝试获取
    try {
        if (!function_exists('getAllDepartments')) { // 避免重复定义
            // 临时在这里定义一个获取科室的函数，理想情况下应在 Department 模型中
            function getAllDepartments(PDO $pdo): array {
                $stmt = $pdo->query("SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name ASC");
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        $departments = getAllDepartments($pdo); // $pdo 应由 load_view 传递到此视图
    } catch (Exception $e) {
        error_log("获取科室列表失败 (user_form_view): " . $e->getMessage());
        $departments = [];
    }
}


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
            <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($user['username'] ?? ($_POST['username'] ?? '')); ?>" required <?php echo $is_edit_mode ? 'readonly style="background-color: #e9ecef;"' : ''; ?>>
            <?php if ($is_edit_mode): ?>
                <small>用户名在编辑模式下不可更改。</small>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="full_name">全名 <span class="required">*</span></label>
            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($user['full_name'] ?? ($_POST['full_name'] ?? '')); ?>" required>
        </div>

        <div class="form-group">
            <label for="password"><?php echo $is_edit_mode ? '新密码 (留空则不修改)' : '密码 <span class="required">*</span>'; ?></label>
            <input type="password" id="password" name="password" <?php echo !$is_edit_mode ? 'required minlength="6"' : 'minlength="6"'; ?>>
        </div>
        <?php if (!$is_edit_mode): // 仅在添加模式下显示确认密码 ?>
        <div class="form-group">
            <label for="confirm_password">确认密码 <span class="required">*</span></label>
            <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
        </div>
        <?php endif; ?>


        <div class="form-group">
            <label for="role">角色 <span class="required">*</span></label>
            <select id="role" name="role" required>
                <option value="">-- 请选择角色 --</option>
                <?php foreach ($available_roles as $role_key => $role_name): ?>
                    <option value="<?php echo $role_key; ?>" <?php echo (isset($user['role']) && $user['role'] === $role_key) || ($_POST['role'] ?? '') === $role_key ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($role_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="department_id">所属科室</label>
            <select id="department_id" name="department_id">
                <option value="">-- 无 --</option>
                <?php if (!empty($departments)): ?>
                    <?php foreach ($departments as $department): ?>
                        <option value="<?php echo htmlspecialchars($department['id']); ?>" <?php echo (isset($user['department_id']) && $user['department_id'] == $department['id']) || ($_POST['department_id'] ?? '') == $department['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($department['name']); ?>
                        </option>
                    <?php endforeach; ?>
                <?php else: ?>
                    <option value="" disabled>暂无可用的科室</option>
                <?php endif; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="title">职称</label>
            <input type="text" id="title" name="title" value="<?php echo htmlspecialchars($user['title'] ?? ($_POST['title'] ?? '')); ?>">
        </div>

        <div class="form-group">
            <label for="theme_preference">主题偏好</label>
            <select id="theme_preference" name="theme_preference">
                <option value="auto" <?php echo (isset($user['theme_preference']) && $user['theme_preference'] === 'auto') || ($_POST['theme_preference'] ?? 'auto') === 'auto' ? 'selected' : ''; ?>>自动</option>
                <option value="light" <?php echo (isset($user['theme_preference']) && $user['theme_preference'] === 'light') || ($_POST['theme_preference'] ?? '') === 'light' ? 'selected' : ''; ?>>明亮</option>
                <option value="dark" <?php echo (isset($user['theme_preference']) && $user['theme_preference'] === 'dark') || ($_POST['theme_preference'] ?? '') === 'dark' ? 'selected' : ''; ?>>夜间</option>
            </select>
        </div>

        <div class="form-group">
            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo (isset($user['is_active']) && (int)$user['is_active'] === 1) || (!isset($user) && !isset($_POST['is_active_submitted'])) || (isset($_POST['is_active'])) ? 'checked' : ''; ?>>
            <label for="is_active" class="checkbox-label">账户已激活</label>
            <?php if ($is_edit_mode): ?>
                 <input type="hidden" name="is_active_submitted" value="1"> <?php endif; ?>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新用户' : '创建用户'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_users" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>

<style>
    /* admin-content, message, btn 样式已在其他视图或全局定义 */
    .form-styled { background-color: #fff; padding: 25px; border-radius: 8px; /* box-shadow: 0 2px 8px rgba(0,0,0,0.08); */ }
    .form-group { margin-bottom: 20px; }
    .form-group label { display: block; margin-bottom: 8px; font-weight: bold; color: #495057; font-size: 0.95em; }
    .form-group input[type="text"],
    .form-group input[type="password"],
    .form-group select {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #ced4da;
        border-radius: 4px;
        box-sizing: border-box;
        font-size: 1em;
        transition: border-color .15s ease-in-out,box-shadow .15s ease-in-out;
    }
    .form-group input:focus, .form-group select:focus { border-color: #80bdff; outline: 0; box-shadow: 0 0 0 .2rem rgba(0,123,255,.25); }
    .form-group input[readonly] { background-color: #e9ecef; cursor: not-allowed; }
    .form-group .required { color: #dc3545; margin-left: 4px;}
    .form-group .checkbox-label { font-weight: normal; margin-left: 5px; vertical-align: middle; }
    .form-group input[type="checkbox"] { width: auto; vertical-align: middle; }
    .form-actions { margin-top: 30px; text-align: right; }
    .form-actions .btn { margin-left: 10px; }
    .btn-success { background-color: #28a745; border-color: #28a745; color: white; }
    .btn-success:hover { background-color: #218838; border-color: #1e7e34; }
    .btn-cancel { background-color: #6c757d; border-color: #6c757d; color: white; }
    .btn-cancel:hover { background-color: #5a6268; border-color: #545b62; }
    small { font-size: 0.85em; color: #6c757d; display: block; margin-top: 4px; }
</style>
<script>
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
                event.preventDefault(); // 阻止表单提交
            }
        });
    }
    <?php endif; ?>
</script>
