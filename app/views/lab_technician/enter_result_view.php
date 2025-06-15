<?php
// 文件路径: app/views/lab_technician/enter_result_view.php
// 描述: 检验技师录入检验结果的表单视图 (版本5 - 优化单号显示)

// 由 LabTechnicianController 中的 lab_technician_enter_result_form 函数加载
// 控制器应传递:
// $page_title
// $lab_order_details (包含检验单、患者和项目详细信息)
// $is_readonly_mode (布尔值，指示当前是否为只读查看模式)
// $allow_form_submission (布尔值，指示表单是否可提交) - 在v5控制器中被 $can_really_edit 替代

// [修改] 优先使用 order_no 显示，ID仅用于表单提交
$display_order_no = htmlspecialchars($lab_order_details['order_no'] ?? '#' . $lab_order_details['id']);
$internal_order_id = htmlspecialchars($lab_order_details['id'] ?? ''); 

$patient_name = htmlspecialchars($lab_order_details['patient_name'] ?? '未知');
$item_name = htmlspecialchars($lab_order_details['item_name'] ?? '未知项目');
$current_result_text = htmlspecialchars($lab_order_details['result_text'] ?? '');
$current_status = $lab_order_details['status'] ?? 'unknown';
$ordered_lab_test_id_for_form = htmlspecialchars($lab_order_details['id'] ?? ''); 

// $is_readonly_mode 和 $can_really_edit (在控制器v5中) 由控制器设置
// 确保这些变量在控制器中被正确定义并传递过来
$is_readonly = $is_readonly_mode ?? ($current_status === 'completed' && !(isset($_GET['edit']) && $_GET['edit'] === 'true'));
$allow_form_submission = $can_really_edit ?? (!$is_readonly || (isset($_GET['edit']) && $_GET['edit'] === 'true'));


$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];
$patient_gender_display = $gender_map_display[$lab_order_details['patient_gender']] ?? $lab_order_details['patient_gender'];

$status_map_display = [
    'awaiting_sample' => '等待采样',
    'sampled' => '已采样/待检验',
    'processing' => '检验中',
    'completed' => '已完成',
    'cancelled' => '已取消',
    'pending' => '待收费' 
];

?>
<div class="lab-technician-content enter-result-container">
    <h2><?php echo htmlspecialchars($page_title ?? '录入检验结果'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回工作台</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
     <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <?php if ($lab_order_details): ?>
        <div class="order-summary">
            <h4>检验申请详情</h4>
            <p><strong>患者姓名:</strong> <?php echo $patient_name; ?> 
               (<?php echo $patient_gender_display; ?>, <?php echo htmlspecialchars($lab_order_details['patient_age'] ?? ''); ?>岁)
            </p>
            <p><strong>门诊号:</strong> <?php echo htmlspecialchars($lab_order_details['full_outpatient_id'] ?? ''); ?></p>
            <p><strong>检验项目:</strong> <?php echo $item_name; ?></p>
            <!-- [修改] 显示检验单号 -->
            <p><strong>检验单号:</strong> <?php echo $display_order_no; ?></p>
            <p><strong>单位:</strong> <?php echo htmlspecialchars($lab_order_details['item_unit'] ?? 'N/A'); ?></p>
            <p><strong>参考范围:</strong> <?php echo nl2br(htmlspecialchars($lab_order_details['item_reference_range'] ?? 'N/A')); ?></p>
            <p><strong>当前状态:</strong> <?php echo htmlspecialchars($status_map_display[$current_status] ?? $current_status); ?></p>
        </div>

        <?php if ($allow_form_submission || $is_readonly): ?>
            <form action="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_submit_result_action" method="POST" class="form-styled">
                <input type="hidden" name="ordered_lab_test_id" value="<?php echo $ordered_lab_test_id_for_form; ?>">
                
                <fieldset <?php if ($is_readonly && !(isset($_GET['edit']) && $_GET['edit'] === 'true')) echo 'disabled'; ?>>
                    <legend><?php echo ($is_readonly && !(isset($_GET['edit']) && $_GET['edit'] === 'true')) ? '查看检验结果' : '检验结果录入/修改'; ?></legend>
                    <div class="form-group">
                        <label for="result_text">结果描述/数值 <span class="required">*</span></label>
                        <textarea id="result_text" name="result_text" rows="6" class="form-control" 
                                  <?php if ($is_readonly && !(isset($_GET['edit']) && $_GET['edit'] === 'true')) echo 'readonly'; ?>
                                  required><?php echo $current_result_text; ?></textarea>
                    </div>
                </fieldset>
                <div class="form-actions">
                    <?php if ($allow_form_submission && !$is_readonly): ?>
                        <button type="submit" class="btn btn-success">保存结果并标记完成</button>
                    <?php endif; ?>
                    
                    <?php if ($is_readonly && $current_status === 'completed' && !(isset($_GET['edit']) && $_GET['edit'] === 'true')): ?>
                         <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_enter_result&ordered_lab_test_id=<?php echo $ordered_lab_test_id_for_form; ?>&edit=true" class="btn btn-warning">修改结果</a>
                    <?php endif; ?>
                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_dashboard" class="btn btn-secondary">返回工作台</a>
                </div>
            </form>
        <?php else: ?>
            <div class="message info-message">此检验单当前状态不允许操作。</div>
        <?php endif; ?>
    <?php else: ?>
        <div class="message error-message">无法加载检验单详情。</div>
    <?php endif; ?>
</div>
<style>
    .enter-result-container .order-summary {
        background-color: var(--bg-color-table-row-even);
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 20px;
        border: 1px solid var(--border-color-light);
    }
    .enter-result-container .order-summary h4 { margin-top: 0; }
    .enter-result-container .order-summary p { margin: 5px 0; }
    fieldset[disabled] textarea {
        background-color: var(--bg-color-input-disabled) !important;
        color: var(--text-color-input-disabled) !important;
        border-color: var(--border-color-input-disabled) !important;
        cursor: default; 
    }
</style>
