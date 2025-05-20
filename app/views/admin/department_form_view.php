<?php
// 文件路径: app/views/admin/department_form_view.php
// 描述: 添加或编辑科室的表单视图

// 由 DepartmentController 加载
// $page_title, $department (用于编辑) 由控制器传递
// $form_data (用于回填失败时的表单) 也可能由控制器通过会话设置并传递

$is_edit_mode = isset($department) && !empty($department);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_department_action&id=' . htmlspecialchars($department['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_department_action';

// 获取可能由控制器通过会话传递的表单数据 (用于提交失败时回填)
$form_data = $_SESSION['form_data'] ?? [];
unset($_SESSION['form_data']); // 使用后清除

$current_name = $form_data['name'] ?? ($department['name'] ?? '');
$current_description = $form_data['description'] ?? ($department['description'] ?? '');
// is_active 的处理：如果 form_data 中有，优先用它；否则用 $department 中的；如果都没有（添加模式），默认为选中
$current_is_active = isset($form_data['is_active']) ? (bool)$form_data['is_active'] : (isset($department['is_active']) ? (bool)$department['is_active'] : true);

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑科室' : '添加新科室')); ?></h2>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <div class="form-group">
            <label for="name">科室名称 <span class="required">*</span></label>
            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($current_name); ?>" required>
        </div>

        <div class="form-group">
            <label for="description">科室描述</label>
            <textarea id="description" name="description" rows="4"><?php echo htmlspecialchars($current_description); ?></textarea>
        </div>

        <div class="form-group">
            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $current_is_active ? 'checked' : ''; ?>>
            <label for="is_active" class="checkbox-label">激活本科室</label>
            <?php if ($is_edit_mode): ?>
                 <input type="hidden" name="is_active_submitted" value="1">
            <?php endif; ?>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新科室' : '创建科室'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>
