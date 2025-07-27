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

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';
require_once __DIR__ . '/../../helpers/message_helper.php'; // <-- 修复: 添加此行

// 从Helper获取映射数组
$status_map_display = StatusHelper::get_workflow_status_map();
$gender_map_display = StatusHelper::get_gender_map();

$display_order_no = htmlspecialchars($imaging_order_details['order_no'] ?? '#' . $imaging_order_details['id']);
$internal_order_id = htmlspecialchars($imaging_order_details['id'] ?? ($imaging_order_details['ordered_imaging_exam_id'] ?? ''));

$patient_name = htmlspecialchars($imaging_order_details['patient_name'] ?? '未知');
$item_name = htmlspecialchars($imaging_order_details['item_name'] ?? '未知项目');
$current_report_text = htmlspecialchars($imaging_order_details['report_text'] ?? '');
$current_status = $imaging_order_details['status'] ?? 'unknown';
$ordered_imaging_exam_id_for_form = htmlspecialchars($imaging_order_details['id'] ?? ($imaging_order_details['ordered_imaging_exam_id'] ?? '')); 

$is_readonly = $is_readonly_mode ?? false; 
$allow_form_submission = $allow_form_submission ?? !$is_readonly;

$patient_gender_display = $gender_map_display[$imaging_order_details['patient_gender']] ?? $imaging_order_details['patient_gender'];

?>
<div class="imaging-technician-content enter-report-container">
    <h2><?php echo htmlspecialchars($page_title ?? '录入检查报告'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_workstation" class="btn btn-sm btn-secondary">&laquo; 返回工作台</a></p>

    <!-- 全局消息提示 -->
    <?php display_flash_messages(); // <-- 重构后的代码 ?>

    <?php if ($imaging_order_details): ?>
        <!-- 患者基本信息栏 (新结构) -->
        <div class="patient-info-bar">
            <div class="info-item"><strong>患者:</strong> <?php echo $patient_name; ?></div>
            <div class="info-item"><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
            <div class="info-item"><strong>年龄:</strong> <?php echo htmlspecialchars($imaging_order_details['patient_age'] ?? ''); ?> 岁</div>
            <div class="info-item"><strong>门诊号:</strong> <?php echo htmlspecialchars($imaging_order_details['full_outpatient_id'] ?? ''); ?></div>
        </div>

        <!-- 检查申请详情 (保留特色信息) -->
        <fieldset class="form-fieldset">
            <legend>检查申请详情</legend>
            <div class="order-details-grid">
                <div class="detail-item"><strong>检查单号:</strong> <span><?php echo $display_order_no; ?></span></div>
                <div class="detail-item"><strong>检查项目:</strong> <span><?php echo $item_name; ?></span></div>
                <div class="detail-item"><strong>当前状态:</strong> <span><?php echo htmlspecialchars($status_map_display[$current_status] ?? $current_status); ?></span></div>
                <div class="detail-item" style="grid-column: 1 / -1;"><strong>项目描述:</strong> <span><?php echo nl2br(htmlspecialchars($imaging_order_details['item_description'] ?? 'N/A')); ?></span></div>
            </div>
        </fieldset>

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
                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=imaging_technician_workstation" class="btn btn-secondary">返回工作台</a>
                </div>
            </form>
        <?php else: ?>
            <div class="message info-message">此检查单当前状态不允许操作。</div>
        <?php endif; ?>
    <?php else: ?>
        <div class="message error-message">无法加载检查单详情。</div>
    <?php endif; ?>
</div>