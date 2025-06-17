<?php
// 文件路径: app/views/admin/department_form_view.php
// 描述: 添加或编辑科室的表单视图 (版本4 - 添加挂号费输入框)

$is_edit_mode = $is_edit_mode ?? false; 

$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_department_action&id=' . htmlspecialchars($department['id'] ?? '') :
    APP_BASE_URL . 'index.php?page=admin_create_department_action';

$form_data = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']); 

$final_page_title = $page_title ?? ($is_edit_mode ? ('编辑科室' . (isset($department['name']) ? ': ' . htmlspecialchars($department['name']) : '')) : '添加新科室');

$current_name = htmlspecialchars($form_data['name'] ?? ($department['name'] ?? ''));
$current_description = htmlspecialchars($form_data['description'] ?? ($department['description'] ?? ''));
$current_type = $form_data['type'] ?? ($department['type'] ?? 'outpatient'); 
$current_registration_fee = htmlspecialchars($form_data['registration_fee'] ?? (isset($department['registration_fee']) ? number_format($department['registration_fee'], 2, '.', '') : '0.00'));
$current_is_active = isset($form_data['is_active_submitted']) ? 
                        (isset($form_data['is_active']) ? true : false) : 
                        ($is_edit_mode ? (bool)($department['is_active'] ?? true) : true);

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';

// 从Helper获取映射数组
$department_types = StatusHelper::get_pepartment_type_map();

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
            <label for="registration_fee">挂号费 (元) <span class="required">*</span></label>
            <input type="number" id="registration_fee" name="registration_fee" value="<?php echo $current_registration_fee; ?>" required step="0.01" min="0" class="form-control">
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
