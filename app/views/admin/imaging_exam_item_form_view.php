<?php
// 文件路径: app/views/admin/imaging_exam_item_form_view.php
// 版本3 - 添加价格字段
// 由 ItemController 加载
// 控制器应传递 $item (用于编辑), $categories (检查分类列表), $page_title

$is_edit_mode = isset($item) && !empty($item);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_imaging_exam_item_action&id=' . htmlspecialchars($item['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_imaging_exam_item_action';

$form_data = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']);

$current_name = $form_data['name'] ?? ($item['name'] ?? '');
$current_category_id = $form_data['category_id'] ?? ($item['category_id'] ?? null);
$current_description = $form_data['description'] ?? ($item['description'] ?? '');
$current_price = $form_data['price'] ?? ($item['price'] ?? '0.00'); // 新增价格字段
$current_is_active = isset($form_data['is_active_submitted']) ? isset($form_data['is_active']) : (isset($item['is_active']) ? (bool)$item['is_active'] : true);

$imaging_categories = $categories ?? [];
?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑检查项目' : '添加新检查项目')); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_items" class="btn btn-sm btn-secondary">&laquo; 返回检查项目列表</a></p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <div class="form-grid-col-2"> <div class="form-group">
                <label for="name">项目名称 <span class="required">*</span></label>
                <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($current_name); ?>" required>
            </div>
            <div class="form-group">
                <label for="category_id">分类</label>
                <select id="category_id" name="category_id">
                    <option value="">-- 无分类 --</option>
                    <?php if (!empty($imaging_categories)): ?>
                        <?php foreach ($imaging_categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat['id']); ?>" <?php echo ($current_category_id == $cat['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cat['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                         <option value="" disabled>暂无可用分类</option>
                    <?php endif; ?>
                </select>
                <small><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_categories" target="_blank">管理检查分类</a></small>
            </div>
            <div class="form-group">
                <label for="price">价格 (元) <span class="required">*</span></label>
                <input type="number" id="price" name="price" value="<?php echo htmlspecialchars($current_price); ?>" required step="0.01" min="0">
            </div>
        </div>

        <div class="form-group">
            <label for="description">描述</label>
            <textarea id="description" name="description" rows="4"><?php echo htmlspecialchars($current_description); ?></textarea>
        </div>
        <div class="form-group">
            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $current_is_active ? 'checked' : ''; ?>>
            <label for="is_active" class="checkbox-label">激活此项目</label>
            <input type="hidden" name="is_active_submitted" value="1">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新项目' : '创建项目'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_imaging_exam_items" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>
<style>
    .form-grid-col-2 {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 15px 20px;
    }
</style>
