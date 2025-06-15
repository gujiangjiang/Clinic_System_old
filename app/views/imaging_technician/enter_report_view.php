<?php
// 文件路径: app/views/imaging_technician/enter_report_view.php
// 描述: 影像技师录入检查报告的表单视图 (版本 2 - 优化单号显示)

// 由 ImagingTechnicianController 中的 imaging_technician_enter_report_form 函数加载
// 控制器应传递:
// $page_title
// $imaging_order_details (包含检查单、患者和项目详细信息)
// $is_readonly_mode (布尔值，指示当前是否为只读查看模式)
// $allow_form_submission (布尔值，指示表单是否可提交，通常与 $is_readonly_mode 相反或特定条件)

// [修改] 优先使用 order_no 显示，ID仅用于表单提交
$display_order_no = htmlspecialchars($imaging_order_details['order_no'] ?? '#' . $imaging_order_details['id']);
$internal_order_id = htmlspecialchars($imaging_order_details['id'] ?? ($imaging_order_details['ordered_imaging_exam_id'] ?? ''));

$patient_name = htmlspecialchars($imaging_order_details['patient_name'] ?? '未知');
$item_name = htmlspecialchars($imaging_order_details['item_name'] ?? '未知项目');
$current_report_text = htmlspecialchars($imaging_order_details['report_text'] ?? '');
$current_status = $imaging_order_details['status'] ?? 'unknown';
$ordered_imaging_exam_id_for_form = htmlspecialchars($imaging_order_details['id'] ?? ($imaging_order_details['ordered_imaging_exam_id'] ?? '')); 

$is_readonly = $is_readonly_mode ?? false; 
$allow_form_submission = $allow_form_submission ?? !$is_readonly;

$gender_map_display = ['male' => '男', 'female' => '女', 'other' => '其他'];
$patient_gender_display = $gender_map_display[$imaging_order_details['patient_gender']] ?? $imaging_order_details['patient_gender'];

$status_map_display = [ 
    'awaiting_exam' => '等待检查', 'processing' => '检查中',
    'completed' => '已完成', 'cancelled' => '已取消', 'pending' => '待收费'
];

?>
<div class="imaging-technician-content enter-report-container">
    <h2><?php echo htmlspecialchars($page_title ?? '录入检查报告'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回工作台</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
     <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <?php if ($imaging_order_details): ?>
        <div class="order-summary">
            <h4>检查申请详情</h4>
            <p><strong>患者姓名:</strong> <?php echo $patient_name; ?> 
               (<?php echo $patient_gender_display; ?>, <?php echo htmlspecialchars($imaging_order_details['patient_age'] ?? ''); ?>岁)
            </p>
            <p><strong>门诊号:</strong> <?php echo htmlspecialchars($imaging_order_details['full_outpatient_id'] ?? ''); ?></p>
            <p><strong>检查项目:</strong> <?php echo $item_name; ?></p>
            <p><strong>项目描述:</strong> <?php echo nl2br(htmlspecialchars($imaging_order_details['item_description'] ?? 'N/A')); ?></p>
            <!-- [修改] 显示检查单号 -->
            <p><strong>检查单号:</strong> <?php echo $display_order_no; ?></p>
            <p><strong>当前状态:</strong> <?php echo htmlspecialchars($status_map_display[$current_status] ?? $current_status); ?></p>
        </div>

        <?php if ($allow_form_submission || $is_readonly): ?>
            <form action="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_submit_report_action" method="POST" class="form-styled">
                <input type="hidden" name="ordered_imaging_exam_id" value="<?php echo $ordered_imaging_exam_id_for_form; ?>">
                
                <fieldset <?php if ($is_readonly) echo 'disabled'; ?>>
                    <legend><?php echo $is_readonly ? '查看检查报告' : '检查报告录入/修改'; ?></legend>
                    <div class="form-group">
                        <label for="report_text">影像所见及诊断 <span class="required">*</span></label>
                        <textarea id="report_text" name="report_text" rows="10" class="form-control" 
                                  <?php if ($is_readonly) echo 'readonly'; ?>
                                  required><?php echo $current_report_text; ?></textarea>
                    </div>
                </fieldset>
                <div class="form-actions">
                    <?php if ($allow_form_submission && !$is_readonly): ?>
                        <button type="submit" class="btn btn-success">保存报告并标记完成</button>
                    <?php endif; ?>
                    
                    <?php if ($is_readonly && $current_status === 'completed'): ?>
                         <a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_enter_report&ordered_imaging_exam_id=<?php echo $ordered_imaging_exam_id_for_form; ?>&edit=true" class="btn btn-warning">修改报告</a>
                    <?php endif; ?>
                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_dashboard" class="btn btn-secondary">返回工作台</a>
                </div>
            </form>
        <?php else: ?>
            <div class="message info-message">此检查单当前状态不允许操作。</div>
        <?php endif; ?>
    <?php else: ?>
        <div class="message error-message">无法加载检查单详情。</div>
    <?php endif; ?>
</div>
<style>
    .enter-report-container .order-summary {
        background-color: var(--bg-color-table-row-even);
        padding: 15px;
        border-radius: 5px;
        margin-bottom: 20px;
        border: 1px solid var(--border-color-light);
    }
    .enter-report-container .order-summary h4 { margin-top: 0; }
    .enter-report-container .order-summary p { margin: 5px 0; }
    fieldset[disabled] textarea {
        background-color: var(--bg-color-input-disabled) !important;
        color: var(--text-color-input-disabled) !important;
        border-color: var(--border-color-input-disabled) !important;
        cursor: default;
    }
</style>
