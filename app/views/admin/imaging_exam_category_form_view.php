<?php
// 文件路径: app/views/admin/imaging_exam_category_form_view.php
// 描述: 添加或编辑检查项目分类的表单视图

// 由 ItemController 加载
// $page_title, $category (用于编辑) 由控制器传递
$is_edit_mode = isset($category) && !empty($category);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_imaging_exam_category_action&id=' . htmlspecialchars($category['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_imaging_exam_category_action';

$form_data = $_SESSION['form_input_data'] ?? []; // 用于回填
unset($_SESSION['form_input_data']);

$current_name = $form_data['name'] ?? ($category['name'] ?? '');
$current_description = $form_data['description'] ?? ($category['description'] ?? '');
$current_is_active = isset($form_data['is_active_submitted']) ? isset($form_data['is_active']) : (isset($category['is_active']) ? (bool)$category['is_active'] : true);
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑检查分类' : '添加新检查分类')); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_categories" class="btn btn-sm btn-secondary">&laquo; 返回检查分类列表</a></p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <div class="form-group">
            <label for="name">分类名称 <span class="required">*</span></label>
            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($current_name); ?>" required>
        </div>

        <div class="form-group">
            <label for="description">描述 (可选)</label>
            <textarea id="description" name="description" rows="3"><?php echo htmlspecialchars($current_description); ?></textarea>
        </div>

        <div class="form-group">
            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $current_is_active ? 'checked' : ''; ?>>
            <label for="is_active" class="checkbox-label">激活此分类</label>
            <input type="hidden" name="is_active_submitted" value="1">
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新分类' : '创建分类'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_categories" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>
