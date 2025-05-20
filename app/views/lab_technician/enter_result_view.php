<?php
// 文件路径: app/views/lab_technician/enter_result_view.php
// 描述: 检验技师录入检验结果的表单视图 (版本2 - 修正未定义索引错误)

// 由 LabTechnicianController 中的 lab_technician_enter_result_form 函数加载
// 控制器应传递:
// $page_title
// $lab_order_details (包含检验单、患者和项目详细信息)

$patient_name = htmlspecialchars($lab_order_details['patient_name'] ?? '未知');
$item_name = htmlspecialchars($lab_order_details['item_name'] ?? '未知项目');
$current_result_text = htmlspecialchars($lab_order_details['result_text'] ?? '');
$current_status = $lab_order_details['status'] ?? 'unknown';
// 使用 $lab_order_details['id'] 作为检验单的主键ID
$ordered_lab_test_id_for_form = htmlspecialchars($lab_order_details['id'] ?? ''); 

$can_edit_result = in_array($current_status, ['processing', 'sampled', 'completed']); 

$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];
$patient_gender_display = $gender_map_display[$lab_order_details['patient_gender']] ?? $lab_order_details['patient_gender'];

// 确保 $status_map_display 在此视图中可用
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
            <p><strong>申请单ID:</strong> <?php echo $ordered_lab_test_id_for_form; // 显示正确的ID ?></p>
            <p><strong>单位:</strong> <?php echo htmlspecialchars($lab_order_details['item_unit'] ?? 'N/A'); ?></p>
            <p><strong>参考范围:</strong> <?php echo nl2br(htmlspecialchars($lab_order_details['item_reference_range'] ?? 'N/A')); ?></p>
            <p><strong>当前状态:</strong> <?php echo htmlspecialchars($status_map_display[$current_status] ?? $current_status); ?></p>
        </div>

        <?php if ($can_edit_result): ?>
            <form action="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_submit_result_action" method="POST" class="form-styled">
                <input type="hidden" name="ordered_lab_test_id" value="<?php echo $ordered_lab_test_id_for_form; // 提交正确的ID ?>">
                
                <fieldset>
                    <legend>检验结果录入</legend>
                    <div class="form-group">
                        <label for="result_text">结果描述/数值 <span class="required">*</span></label>
                        <textarea id="result_text" name="result_text" rows="6" class="form-control" required><?php echo $current_result_text; ?></textarea>
                    </div>
                    <!-- 
                    <div class="form-group">
                        <label for="result_attachment">结果附件 (可选)</label>
                        <input type="file" id="result_attachment" name="result_attachment" class="form-control">
                    </div>
                    -->
                </fieldset>
                <div class="form-actions">
                    <button type="submit" class="btn btn-success">保存结果并标记完成</button>
                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_dashboard" class="btn btn-secondary">取消</a>
                </div>
            </form>
        <?php else: ?>
            <div class="message info-message">此检验单当前状态不允许录入或修改结果。</div>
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
</style>
