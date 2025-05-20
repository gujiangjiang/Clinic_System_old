<?php
// 文件路径: app/views/admin/drug_form_view.php
// 描述: 添加或编辑药品的表单视图

// 由 DrugController 加载
// $page_title, $drug (用于编辑), $drug_categories (药品分类列表) 由控制器传递
$is_edit_mode = isset($drug) && !empty($drug);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_drug_action&id=' . htmlspecialchars($drug['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_drug_action';

$form_data = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']);

$current_name = $form_data['name'] ?? ($drug['name'] ?? '');
$current_generic_name = $form_data['generic_name'] ?? ($drug['generic_name'] ?? '');
$current_manufacturer = $form_data['manufacturer'] ?? ($drug['manufacturer'] ?? '');
$current_dosage_form = $form_data['dosage_form'] ?? ($drug['dosage_form'] ?? '');
$current_strength = $form_data['strength'] ?? ($drug['strength'] ?? '');
$current_unit = $form_data['unit'] ?? ($drug['unit'] ?? '');
$current_route = $form_data['route_of_administration'] ?? ($drug['route_of_administration'] ?? '');
$current_frequency = $form_data['frequency'] ?? ($drug['frequency'] ?? '');
$current_category_id = $form_data['category_id'] ?? ($drug['category_id'] ?? null);
$current_price = $form_data['price'] ?? ($drug['price'] ?? '0.00');
$current_is_prescription = isset($form_data['is_prescription_submitted']) ? isset($form_data['is_prescription']) : (isset($drug['is_prescription']) ? (bool)$drug['is_prescription'] : true); // 默认为处方药
$current_is_restricted = isset($form_data['is_restricted_submitted']) ? isset($form_data['is_restricted']) : (isset($drug['is_restricted']) ? (bool)$drug['is_restricted'] : false);
$current_stock = $form_data['stock'] ?? ($drug['stock'] ?? '0');
$current_notes = $form_data['notes'] ?? ($drug['notes'] ?? '');
$current_is_active = isset($form_data['is_active_submitted']) ? isset($form_data['is_active']) : (isset($drug['is_active']) ? (bool)$drug['is_active'] : true);

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑药品信息' : '添加新药品')); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_drugs" class="btn btn-sm btn-secondary">&laquo; 返回药品列表</a></p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <fieldset>
            <legend>基本信息</legend>
            <div class="form-grid-col-3"> <div class="form-group">
                    <label for="name">药品名称 <span class="required">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($current_name); ?>" required>
                </div>
                <div class="form-group">
                    <label for="generic_name">通用名</label>
                    <input type="text" id="generic_name" name="generic_name" value="<?php echo htmlspecialchars($current_generic_name); ?>">
                </div>
                <div class="form-group">
                    <label for="category_id">药品分类</label>
                    <select id="category_id" name="category_id">
                        <option value="">-- 无分类 --</option>
                        <?php if (!empty($drug_categories)): ?>
                            <?php foreach ($drug_categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['id']); ?>" <?php echo ($current_category_id == $cat['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                             <option value="" disabled>暂无可用分类</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="manufacturer">生产厂商</label>
                    <input type="text" id="manufacturer" name="manufacturer" value="<?php echo htmlspecialchars($current_manufacturer); ?>">
                </div>
                 <div class="form-group">
                    <label for="price">价格 (元) <span class="required">*</span></label>
                    <input type="number" id="price" name="price" value="<?php echo htmlspecialchars($current_price); ?>" required step="0.01" min="0">
                </div>
                <div class="form-group">
                    <label for="stock">库存数量</label>
                    <input type="number" id="stock" name="stock" value="<?php echo htmlspecialchars($current_stock); ?>" min="0" step="1">
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>规格与用法</legend>
             <div class="form-grid-col-3">
                <div class="form-group">
                    <label for="dosage_form">剂型 (如: 片剂, 胶囊)</label>
                    <input type="text" id="dosage_form" name="dosage_form" value="<?php echo htmlspecialchars($current_dosage_form); ?>">
                </div>
                <div class="form-group">
                    <label for="strength">规格/含量 (如: 0.25g, 10mg/ml)</label>
                    <input type="text" id="strength" name="strength" value="<?php echo htmlspecialchars($current_strength); ?>">
                </div>
                <div class="form-group">
                    <label for="unit">包装单位 (如: 盒, 瓶)</label>
                    <input type="text" id="unit" name="unit" value="<?php echo htmlspecialchars($current_unit); ?>">
                </div>
                <div class="form-group">
                    <label for="route_of_administration">给药途径 (如: 口服, 静滴)</label>
                    <input type="text" id="route_of_administration" name="route_of_administration" value="<?php echo htmlspecialchars($current_route); ?>">
                </div>
                <div class="form-group">
                    <label for="frequency">用药频次 (如: Tid, Bid)</label>
                    <input type="text" id="frequency" name="frequency" value="<?php echo htmlspecialchars($current_frequency); ?>">
                </div>
            </div>
        </fieldset>
        
        <fieldset>
            <legend>属性与状态</legend>
            <div class="form-grid-col-3">
                <div class="form-group">
                    <input type="checkbox" id="is_prescription" name="is_prescription" value="1" <?php echo $current_is_prescription ? 'checked' : ''; ?>>
                    <label for="is_prescription" class="checkbox-label">处方药</label>
                    <input type="hidden" name="is_prescription_submitted" value="1">
                </div>
                <div class="form-group">
                    <input type="checkbox" id="is_restricted" name="is_restricted" value="1" <?php echo $current_is_restricted ? 'checked' : ''; ?>>
                    <label for="is_restricted" class="checkbox-label">限制/特殊药品</label>
                    <input type="hidden" name="is_restricted_submitted" value="1">
                </div>
                <div class="form-group">
                    <input type="checkbox" id="is_active" name="is_active" value="1" <?php echo $current_is_active ? 'checked' : ''; ?>>
                    <label for="is_active" class="checkbox-label">激活此药品</label>
                    <input type="hidden" name="is_active_submitted" value="1">
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>备注</legend>
            <div class="form-group">
                <label for="notes">备注信息</label>
                <textarea id="notes" name="notes" rows="3"><?php echo htmlspecialchars($current_notes); ?></textarea>
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn btn-success"><?php echo $is_edit_mode ? '更新药品' : '添加药品'; ?></button>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_drugs" class="btn btn-cancel">取消</a>
        </div>
    </form>
</div>
<style>
    .form-grid-col-3 {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); /* 响应式，每列最小250px */
        gap: 15px 20px;
    }
    /* 其他表单样式已在全局 style.css 定义 */
</style>
