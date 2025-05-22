<?php
// 文件路径: app/views/admin/disposal_item_form_view.php
// 描述: 添加或编辑处置项目的表单视图

// 由 AdminController 加载
// 控制器应传递 $page_title, $item (用于编辑)

$is_edit_mode = isset($item) && !empty($item);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_disposal_item_action&id=' . htmlspecialchars($item['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_disposal_item_action';

$form_data = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']);

$current_name = htmlspecialchars($form_data['name'] ?? ($item['name'] ?? ''));
$current_description = htmlspecialchars($form_data['description'] ?? ($item['description'] ?? ''));
$current_price = htmlspecialchars($form_data['price'] ?? (isset($item['price']) ? number_format($item['price'], 2, '.', '') : '0.00'));
$current_is_active = isset($form_data['is_active_submitted']) ? isset($form_data['is_active']) : (isset($item['is_active']) ? (bool)$item['is_active'] : true);

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑处置项目' : '添加新处置项目')); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_disposal_items" class="btn btn-sm btn-secondary">&laquo; 返回处置项目列表</a></p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <div class="form-group">
            <label for="name">项目名称 <span class="required">*</span></label>
            <input type="text" id="name" name="name" value="<?php echo $current_name; ?>" required>
        </div>
        <div class="form-group">
            <label for="price">价格 (元) <span class="required">*</span></label>
            <input type="number" id="price" name="price" value="<?php echo $current_price; ?>" required step="0.01" min="0">
        </div>
        <div class="form-group">
            <label for="description">描述</label>
            <textarea id="description" name="description" rows="3" class="form-control"><?php echo $current_description; ?></textarea>
        </div>
        <div class="form-group">
            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $current_is_active ? 'checked' : ''; ?>>
            <label for="is_active" class="checkbox-label">激活此项目</label>
            <input type="hidden" name="is_active_submitted" value="1"> </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新项目' : '创建项目'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_disposal_items" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>
