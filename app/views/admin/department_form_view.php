<?php
// 文件路径: app/views/admin/department_form_view.php
// 描述: 添加或编辑科室的表单视图 (版本4 - 修正编辑模式检测以确保正确的页面标题)

// 由 AdminController 加载
// 控制器应传递: 
// $page_title (控制器会明确设置这个标题)
// $department (用于编辑模式，包含科室信息)
// $is_edit_mode (布尔值，指示是否为编辑模式 - 视图将优先使用基于 $department 的判断)

// 关键修复：更可靠地判断是否为编辑模式，基于 $department 是否被传递并包含ID
// 即使控制器没有传递 $is_edit_mode，只要 $department['id'] 存在，就认为是编辑模式。
// 如果控制器传递了 $is_edit_mode，下面的 ?? false 仍然会作为后备。
$_is_edit_mode_from_controller = $is_edit_mode ?? false; // 先获取控制器可能传递的值
$is_edit_mode = (isset($department['id']) && !empty($department['id'])) ? true : $_is_edit_mode_from_controller;


$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_department_action&id=' . htmlspecialchars($department['id'] ?? '') :
    APP_BASE_URL . 'index.php?page=admin_create_department_action';

$form_data = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']); 

// 页面标题逻辑：如果控制器设置了 $page_title，则使用它；
// 否则，根据 $is_edit_mode（现在更可靠）来决定是“编辑科室”还是“添加新科室”。
$final_page_title = $page_title ?? ($is_edit_mode ? ('编辑科室' . (isset($department['name']) ? ': ' . htmlspecialchars($department['name']) : '')) : '添加新科室');


$current_name = htmlspecialchars($form_data['name'] ?? ($department['name'] ?? ''));
$current_description = htmlspecialchars($form_data['description'] ?? ($department['description'] ?? ''));
$current_type = $form_data['type'] ?? ($department['type'] ?? 'outpatient'); 
$current_is_active = isset($form_data['is_active_submitted']) ? 
                        (isset($form_data['is_active']) ? true : false) : 
                        ($is_edit_mode ? (bool)($department['is_active'] ?? true) : true);

$department_types = [ 
    'outpatient' => '门诊科室',
    'emergency' => '急诊科室'
];

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($final_page_title); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="btn btn-sm btn-secondary">&laquo; 返回科室列表</a></p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <div class="form-group">
            <label for="name">科室名称 <span class="required">*</span></label>
            <input type="text" id="name" name="name" value="<?php echo $current_name; ?>" required>
        </div>

        <div class="form-group">
            <label for="type">科室类型 <span class="required">*</span></label>
            <select id="type" name="type" class="form-control" required>
                <?php foreach ($department_types as $type_key => $type_name): ?>
                    <option value="<?php echo $type_key; ?>" <?php echo ($current_type === $type_key) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($type_name); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="description">描述</label>
            <textarea id="description" name="description" rows="3" class="form-control"><?php echo $current_description; ?></textarea>
        </div>
        
        <div class="form-group">
            <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $current_is_active ? 'checked' : ''; ?>>
            <label for="is_active" class="checkbox-label">激活此科室</label>
            <input type="hidden" name="is_active_submitted" value="1"> 
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新科室' : '创建科室'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_departments" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>
