<?php
// 文件路径: app/views/admin/drug_form_view.php
// 描述: 添加或编辑药品的表单视图 (完整版)

// 由 DrugController 加载
// 控制器应传递 $page_title, $drug (用于编辑), $drug_categories (药品分类列表)
$is_edit_mode = isset($drug) && !empty($drug);
$form_action_url = $is_edit_mode ?
    APP_BASE_URL . 'index.php?page=admin_update_drug_action&id=' . htmlspecialchars($drug['id']) :
    APP_BASE_URL . 'index.php?page=admin_create_drug_action';

$form_data = $_SESSION['form_input_data'] ?? [];
unset($_SESSION['form_input_data']);

// 从 $form_data (表单回填) 或 $drug (编辑模式) 或设置默认值
$current_name = htmlspecialchars($form_data['name'] ?? ($drug['name'] ?? ''));
$current_generic_name = htmlspecialchars($form_data['generic_name'] ?? ($drug['generic_name'] ?? ''));
$current_manufacturer = htmlspecialchars($form_data['manufacturer'] ?? ($drug['manufacturer'] ?? ''));
$current_dosage_form = htmlspecialchars($form_data['dosage_form'] ?? ($drug['dosage_form'] ?? ''));
$current_strength = htmlspecialchars($form_data['strength'] ?? ($drug['strength'] ?? ''));
$current_unit = htmlspecialchars($form_data['unit'] ?? ($drug['unit'] ?? ''));
$current_route = htmlspecialchars($form_data['route_of_administration'] ?? ($drug['route_of_administration'] ?? ''));
$current_frequency = htmlspecialchars($form_data['frequency'] ?? ($drug['frequency'] ?? ''));
$current_category_id = $form_data['category_id'] ?? ($drug['category_id'] ?? null);
$current_price = htmlspecialchars($form_data['price'] ?? (isset($drug['price']) ? number_format($drug['price'], 2, '.', '') : '0.00'));
$current_stock = htmlspecialchars($form_data['stock'] ?? ($drug['stock'] ?? '0'));
$current_notes = htmlspecialchars($form_data['notes'] ?? ($drug['notes'] ?? ''));

// 复选框的特殊处理，确保在编辑模式下，如果数据库中是0且表单未提交，则不勾选
// 如果是添加模式或表单回填，则根据 'isset' 判断
$current_is_prescription = true; // 默认处方药
if (isset($form_data['is_prescription_submitted'])) { $current_is_prescription = isset($form_data['is_prescription']); }
elseif ($is_edit_mode && isset($drug['is_prescription'])) { $current_is_prescription = (bool)$drug['is_prescription']; }

$current_is_restricted = false; // 默认非限制
if (isset($form_data['is_restricted_submitted'])) { $current_is_restricted = isset($form_data['is_restricted']); }
elseif ($is_edit_mode && isset($drug['is_restricted'])) { $current_is_restricted = (bool)$drug['is_restricted']; }

$current_is_active = true; // 默认激活
if (isset($form_data['is_active_submitted'])) { $current_is_active = isset($form_data['is_active']); }
elseif ($is_edit_mode && isset($drug['is_active'])) { $current_is_active = (bool)$drug['is_active']; }

?>
<div class="admin-content">
    <h2><?php echo htmlspecialchars($page_title ?? ($is_edit_mode ? '编辑药品信息' : '添加新药品')); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_drugs" class="btn btn-sm btn-secondary">&laquo; 返回药品列表</a></p>

    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
     <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>

    <form action="<?php echo $form_action_url; ?>" method="POST" class="form-styled">
        <fieldset>
            <legend>基本信息</legend>
            <div class="form-grid-col-3">
                <div class="form-group">
                    <label for="name">药品名称 <span class="required">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo $current_name; ?>" required>
                </div>
                <div class="form-group">
                    <label for="generic_name">通用名</label>
                    <input type="text" id="generic_name" name="generic_name" value="<?php echo $current_generic_name; ?>">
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
                             <option value="" disabled>暂无可用分类，请先添加</option>
                        <?php endif; ?>
                    </select>
                     <small><a href="<?php echo APP_BASE_URL; ?>index.php?page=admin_drug_categories" target="_blank">管理药品分类</a></small>
                </div>
                <div class="form-group">
                    <label for="manufacturer">生产厂商</label>
                    <input type="text" id="manufacturer" name="manufacturer" value="<?php echo $current_manufacturer; ?>">
                </div>
                 <div class="form-group">
                    <label for="price">价格 (元) <span class="required">*</span></label>
                    <input type="number" id="price" name="price" value="<?php echo $current_price; ?>" required step="0.01" min="0">
                </div>
                <div class="form-group">
                    <label for="stock">库存数量</label>
                    <input type="number" id="stock" name="stock" value="<?php echo $current_stock; ?>" min="0" step="1">
                </div>
            </div>
        </fieldset>

        <fieldset>
            <legend>规格与用法</legend>
             <div class="form-grid-col-3">
                <div class="form-group">
                    <label for="dosage_form">剂型 (如: 片剂, 胶囊)</label>
                    <input type="text" id="dosage_form" name="dosage_form" value="<?php echo $current_dosage_form; ?>">
                </div>
                <div class="form-group">
                    <label for="strength">规格/含量 (如: 0.25g, 10mg/ml)</label>
                    <input type="text" id="strength" name="strength" value="<?php echo $current_strength; ?>">
                </div>
                <div class="form-group">
                    <label for="unit">包装单位 (如: 盒, 瓶)</label>
                    <input type="text" id="unit" name="unit" value="<?php echo $current_unit; ?>">
                </div>
                <div class="form-group">
                    <label for="route_of_administration">给药途径 (如: 口服, 静滴)</label>
                    <input type="text" id="route_of_administration" name="route_of_administration" value="<?php echo $current_route; ?>">
                </div>
                <div class="form-group">
                    <label for="frequency">用药频次 (如: Tid, Bid)</label>
                    <input type="text" id="frequency" name="frequency" value="<?php echo $current_frequency; ?>">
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
                <textarea id="notes" name="notes" rows="3"><?php echo $current_notes; ?></textarea>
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
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 15px 20px;
    }
</style>
