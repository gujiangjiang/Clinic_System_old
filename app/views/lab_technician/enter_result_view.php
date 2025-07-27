<?php
// 文件路径: app/views/lab_technician/enter_result_view.php
// 描述: 检验技师录入检验结果的表单视图 (版本5 - 优化单号显示)

// 由 LabTechnicianController 中的 lab_technician_enter_result_form 函数加载
// 控制器应传递:
// $page_title
// $lab_order_details (包含检验单、患者和项目详细信息)
// $is_readonly_mode (布尔值，指示当前是否为只读查看模式)
// $allow_form_submission (布尔值，指示表单是否可提交) - 在v5控制器中被 $can_really_edit 替代

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';
require_once __DIR__ . '/../../helpers/message_helper.php'; // <-- 修复: 添加此行

// 从Helper获取映射数组
$status_map_display = StatusHelper::get_workflow_status_map();
$gender_map_display = StatusHelper::get_gender_map();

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

$patient_gender_display = $gender_map_display[$lab_order_details['patient_gender']] ?? $lab_order_details['patient_gender'];

?>
<div class="lab-technician-content enter-result-container">
    <h2><?php echo htmlspecialchars($page_title ?? '录入检验结果'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_workstation" class="btn btn-sm btn-secondary">&laquo; 返回工作台</a></p>

    <!-- 全局消息提示 -->
    <?php display_flash_messages(); // <-- 重构后的代码 ?>

    <?php if ($lab_order_details): ?>
        <!-- 患者基本信息栏 (新结构) -->
        <div class="patient-info-bar">
            <div class="info-item"><strong>患者:</strong> <?php echo $patient_name; ?></div>
            <div class="info-item"><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
            <div class="info-item"><strong>年龄:</strong> <?php echo htmlspecialchars($lab_order_details['patient_age'] ?? ''); ?> 岁</div>
            <div class="info-item"><strong>门诊号:</strong> <?php echo htmlspecialchars($lab_order_details['full_outpatient_id'] ?? ''); ?></div>
        </div>

        <!-- 检验申请详情 (保留特色信息) -->
        <fieldset class="form-fieldset">
            <legend>检验申请详情</legend>
            <div class="order-details-grid">
                <div class="detail-item"><strong>检验单号:</strong> <span><?php echo $display_order_no; ?></span></div>
                <div class="detail-item"><strong>检验项目:</strong> <span><?php echo $item_name; ?></span></div>
                <div class="detail-item"><strong>单位:</strong> <span><?php echo htmlspecialchars($lab_order_details['item_unit'] ?? 'N/A'); ?></span></div>
                <div class="detail-item"><strong>当前状态:</strong> <span><?php echo htmlspecialchars($status_map_display[$current_status] ?? $current_status); ?></span></div>
                <div class="detail-item" style="grid-column: 1 / -1;"><strong>参考范围:</strong> <span><?php echo nl2br(htmlspecialchars($lab_order_details['item_reference_range'] ?? 'N/A')); ?></span></div>
            </div>
        </fieldset>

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
                    <a href="<?php echo APP_BASE_URL; ?>index.php?page=lab_technician_workstation" class="btn btn-secondary">返回工作台</a>
                </div>
            </form>
        <?php else: ?>
            <div class="message info-message">此检验单当前状态不允许操作。</div>
        <?php endif; ?>
    <?php else: ?>
        <div class="message error-message">无法加载检验单详情。</div>
    <?php endif; ?>
</div>