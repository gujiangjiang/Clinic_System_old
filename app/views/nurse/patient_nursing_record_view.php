<?php
// 文件路径: app/views/nurse/patient_nursing_record_view.php
// 描述: 患者护理记录页面 (版本5 - 优化时间选择框样式)

// 由 NurseController 中的 nurse_patient_record_page 函数加载
// 控制器应传递:
// $page_title
// $patient (当前患者信息数组, 应包含 patient_uid)
// $current_appointment_details (当前就诊的预约信息，可选, 应包含 patient_uid)
// $vital_signs_history 
// $ordered_lab_tests, $ordered_imaging_exams, $ordered_prescriptions, $ordered_disposal_items_for_view
// $medical_record_for_display

// 引入统一的状态助手
require_once __DIR__ . '/../../helpers/status_helper.php';

// 从Helper获取映射数组
$status_map_nurse = StatusHelper::get_workflow_status_map();
$payment_status_map_nurse = StatusHelper::get_payment_status_map();
$gender_map_display = StatusHelper::get_gender_map();

$patient_name = htmlspecialchars($patient['name'] ?? '未知患者');
$patient_id_val = htmlspecialchars($patient['id'] ?? '');
$patient_uid_display = htmlspecialchars($patient['patient_uid'] ?? 'N/A'); // 获取患者UID
$appointment_id_for_vitals = htmlspecialchars($current_appointment_details['appointment_id'] ?? ($current_appointment_details['id'] ?? null)); 

$patient_gender_display = $gender_map_display[$patient['gender']] ?? $patient['gender'];

?>
<div class="nurse-content patient-nursing-record-container">
    <h2><?php echo htmlspecialchars($page_title ?? '患者护理记录'); ?></h2>
    <p><a href="<?php echo APP_BASE_URL; ?>index.php?page=nurse_dashboard" class="btn btn-sm btn-secondary">&laquo; 返回患者查询/工作台</a></p>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['warning_message'])): ?>
        <div class="message warning-message"><?php echo htmlspecialchars($_SESSION['warning_message']); unset($_SESSION['warning_message']); ?></div>
    <?php endif; ?>


    <div class="patient-info-bar-nurse">
        <div class="info-item"><strong>患者ID:</strong> <?php echo $patient_uid_display; ?></div>
        <div class="info-item"><strong>姓名:</strong> <?php echo $patient_name; ?></div>
        <div class="info-item"><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
        <div class="info-item"><strong>年龄:</strong> <?php echo htmlspecialchars($patient['age'] ?? ''); ?> 岁</div>
        <div class="info-item"><strong>身份证号:</strong> <?php echo htmlspecialchars($patient['id_card_number'] ?? '未登记'); ?></div>
        <?php if ($current_appointment_details): ?>
            <div class="info-item"><strong>当前门诊号:</strong> <?php echo htmlspecialchars($current_appointment_details['full_outpatient_id'] ?? 'N/A'); ?></div>
            <div class="info-item"><strong>当前就诊科室:</strong> <?php echo htmlspecialchars($current_appointment_details['department_name'] ?? 'N/A'); ?></div>
            <div class="info-item"><strong>就诊日期:</strong> <?php echo htmlspecialchars(format_datetime_for_display($current_appointment_details['appointment_date'] ?? '',null,'Y-m-d')); ?></div>
        <?php endif; ?>
    </div>

    <?php if ($appointment_id_for_vitals): ?>
    <fieldset class="form-fieldset">
        <legend>记录新生命体征 (本次就诊：<?php echo htmlspecialchars($current_appointment_details['department_name'] ?? 'N/A'); ?> <?php echo htmlspecialchars($current_appointment_details['full_outpatient_id'] ?? 'N/A'); ?>)</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=nurse_save_vital_signs_action" method="POST" class="form-styled">
            <input type="hidden" name="patient_id" value="<?php echo $patient_id_val; ?>">
            <input type="hidden" name="appointment_id" value="<?php echo $appointment_id_for_vitals; ?>">
            <div class="form-grid-col-3">
                <div class="form-group">
                    <label for="recorded_at">记录时间:</label>
                    <input type="datetime-local" id="recorded_at" name="recorded_at" value="<?php echo date('Y-m-d\TH:i'); ?>" class="form-control">
                </div>
                <div class="form-group"> <label for="temperature">体温 (°C):</label> <input type="number" step="0.1" id="temperature" name="temperature" class="form-control" placeholder="例如 36.5"> </div>
                <div class="form-group"> <label for="bp_systolic">血压-收缩压 (mmHg):</label> <input type="number" id="bp_systolic" name="bp_systolic" class="form-control" placeholder="例如 120"> </div>
                <div class="form-group"> <label for="bp_diastolic">血压-舒张压 (mmHg):</label> <input type="number" id="bp_diastolic" name="bp_diastolic" class="form-control" placeholder="例如 80"> </div>
                <div class="form-group"> <label for="heart_rate">心率 (次/分):</label> <input type="number" id="heart_rate" name="heart_rate" class="form-control" placeholder="例如 75"> </div>
                <div class="form-group"> <label for="respiratory_rate">呼吸频率 (次/分):</label> <input type="number" id="respiratory_rate" name="respiratory_rate" class="form-control" placeholder="例如 18"> </div>
                <div class="form-group"> <label for="height">身高 (cm):</label> <input type="number" step="0.1" id="height" name="height" class="form-control" placeholder="例如 170.0"> </div>
                <div class="form-group"> <label for="weight">体重 (kg):</label> <input type="number" step="0.1" id="weight" name="weight" class="form-control" placeholder="例如 65.0"> </div>
                <div class="form-group"> <label for="oxygen_saturation">血氧饱和度 (%):</label> <input type="number" step="0.1" id="oxygen_saturation" name="oxygen_saturation" class="form-control" placeholder="例如 98.0"> </div>
            </div>
            <div class="form-group" style="grid-column: 1 / -1;">
                <label for="notes_vitals">备注:</label>
                <textarea id="notes_vitals" name="notes" rows="2" class="form-control"></textarea>
            </div>
            <div class="form-actions"> <button type="submit" class="btn btn-primary">保存生命体征</button> </div>
        </form>
    </fieldset>
    <?php else: ?>
        <div class="message info-message">请先通过上方查询或从医生处获取患者的当前有效就诊号，才能为本次就诊记录生命体征。</div>
    <?php endif; ?>

    <div class="vital-signs-history section-container" style="margin-top: 30px;">
        <h4>生命体征历史记录 <?php if ($appointment_id_for_vitals) echo "(本次就诊)"; else echo "(全部历史)"; ?></h4>
        <?php if (!empty($vital_signs_history)): ?>
            <div class="table-responsive">
                <table class="table-styled">
                    <thead> <tr> <th>记录时间</th> <?php if (!$appointment_id_for_vitals): ?><th>门诊号</th><?php endif; ?> <th>体温</th> <th>血压</th> <th>心率</th> <th>呼吸</th> <th>身高/体重</th> <th>血氧</th> <th>记录人</th> <th>备注</th> </tr> </thead>
                    <tbody> <?php foreach($vital_signs_history as $vs): ?> <tr> <td><?php echo htmlspecialchars(format_datetime_for_display($vs['recorded_at'])); ?></td> <?php if (!$appointment_id_for_vitals): ?><td><?php echo htmlspecialchars($vs['full_outpatient_id'] ?? 'N/A'); ?></td><?php endif; ?> <td><?php echo htmlspecialchars($vs['temperature'] ?? '-'); ?> °C</td> <td><?php echo htmlspecialchars($vs['bp_systolic'] ?? '-'); ?>/<?php echo htmlspecialchars($vs['bp_diastolic'] ?? '-'); ?> mmHg</td> <td><?php echo htmlspecialchars($vs['heart_rate'] ?? '-'); ?> 次/分</td> <td><?php echo htmlspecialchars($vs['respiratory_rate'] ?? '-'); ?> 次/分</td> <td><?php echo htmlspecialchars($vs['height'] ?? '-'); ?>cm / <?php echo htmlspecialchars($vs['weight'] ?? '-'); ?>kg</td> <td><?php echo htmlspecialchars($vs['oxygen_saturation'] ?? '-'); ?> %</td> <td><?php echo htmlspecialchars($vs['nurse_name'] ?? '未知'); ?></td> <td style="white-space: pre-wrap;"><?php echo nl2br(htmlspecialchars($vs['notes'] ?? '')); ?></td> </tr> <?php endforeach; ?> </tbody>
                </table>
            </div>
        <?php else: ?> <p>暂无生命体征记录。</p> <?php endif; ?>
    </div>
    
    <?php if ($appointment_id_for_vitals): // 只在有当前就诊上下文时显示医嘱信息 ?>
    <div class="orders-display-section section-container" style="margin-top: 30px;">
        <h4>本次就诊医嘱信息 (只读)</h4>
        
        <?php if (!empty($ordered_lab_tests)): ?>
            <h5>检验项目:</h5>
            <ul class="ordered-items-list-nurse"> <?php foreach($ordered_lab_tests as $test): ?><li><?php echo htmlspecialchars($test['item_name']); ?> - 状态: <?php echo htmlspecialchars($status_map_nurse[$test['status']] ?? $test['status']); ?> <?php if(!empty($test['result_text'])) echo "<em>(结果: ".htmlspecialchars($test['result_text']).")</em>"; ?></li><?php endforeach; ?> </ul>
        <?php endif; ?>

        <?php if (!empty($ordered_imaging_exams)): ?>
            <h5 style="margin-top:10px;">检查项目:</h5>
            <ul class="ordered-items-list-nurse"> <?php foreach($ordered_imaging_exams as $exam): ?><li><?php echo htmlspecialchars($exam['item_name']); ?> - 状态: <?php echo htmlspecialchars($status_map_nurse[$exam['status']] ?? $exam['status']); ?> <?php if(!empty($exam['report_text'])) echo "<em>(报告摘要可见)</em>"; ?></li><?php endforeach; ?> </ul>
        <?php endif; ?>

        <?php if (!empty($ordered_prescriptions)): ?>
            <h5 style="margin-top:10px;">处方信息:</h5>
            <?php foreach($ordered_prescriptions as $prescription): ?>
                <div class="prescription-summary-nurse">
                    <p><strong>处方号 <?php echo htmlspecialchars($prescription['prescription_no'] ?? ('#' . $prescription['id'])); ?></strong> - 状态: <?php echo htmlspecialchars($status_map_nurse[$prescription['status']] ?? $prescription['status']); ?> (支付: <?php echo htmlspecialchars($payment_status_map_nurse[$prescription['payment_status']] ?? $prescription['payment_status']); ?>)</p>
                    <ul class="drug-details-list-nurse">
                        <?php foreach($prescription['details'] as $detail): ?>
                            <li><?php echo htmlspecialchars($detail['drug_name_at_order']); ?> (<?php echo htmlspecialchars($detail['strength_at_order']); ?>) x <?php echo htmlspecialchars($detail['quantity']); ?><?php echo htmlspecialchars($detail['unit_at_order']); ?> - 用法: <?php echo htmlspecialchars($detail['dosage'] ?? ''); ?> <?php echo htmlspecialchars($detail['frequency'] ?? ''); ?> <?php echo htmlspecialchars($detail['route'] ?? ''); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($ordered_disposal_items_for_view)): ?>
            <h5 style="margin-top:10px;">处置项目:</h5>
            <ul class="ordered-items-list-nurse">
                <?php foreach($ordered_disposal_items_for_view as $item): ?>
                    <li>
                        <?php echo htmlspecialchars($item['item_name']); ?> (数量: <?php echo htmlspecialchars($item['quantity']); ?>) - 状态: <?php echo htmlspecialchars($status_map_nurse[$item['status']] ?? $item['status']); ?>
                        <?php if ($item['status'] === 'awaiting_execution'): ?>
                            <form action="<?php echo APP_BASE_URL; ?>index.php?page=nurse_execute_disposal_action" method="POST" style="display:inline; margin-left:10px;" onsubmit="return confirm('确认执行此处置项目 “<?php echo htmlspecialchars(addslashes($item['item_name'])); ?>” 吗？');">
                                <input type="hidden" name="ordered_disposal_item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                                <input type="hidden" name="redirect_patient_id" value="<?php echo $patient_id_val; ?>">
                                <input type="hidden" name="redirect_appointment_id" value="<?php echo $appointment_id_for_vitals; ?>">
                                <button type="submit" class="btn btn-xs btn-success">标记已执行</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (empty($ordered_lab_tests) && empty($ordered_imaging_exams) && empty($ordered_prescriptions) && empty($ordered_disposal_items_for_view)): ?>
             <p><em>本次就诊暂无已开具的医嘱或处置。</em></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    
    </div>
<style>
    /* ========== 样式优化开始 ========== */
    /*
     * 目标: 统一 '记录时间' (datetime-local) 输入框的样式，使其与其他输入框外观一致，同时保持动态宽度并显示日历图标。
     * 方法: 在此文件内添加特定CSS规则，覆盖浏览器默认样式，并应用项目通用样式。
     * 这样做可以避免修改全局CSS文件，严格遵循用户的修改范围要求。
    */
    
    /* 1. 为 datetime-local 输入框应用统一样式 */
    .form-group input[type="datetime-local"].form-control {
        /*
         * 关键改动 (1): 确保输入框宽度能动态适应其容器，与其他输入框保持一致。
         */
        width: 100%;
        box-sizing: border-box; /* 确保 padding 和 border 不会影响总宽度 */

        /*
         * 关键改动 (2): 不再使用 'appearance: none'。
         * 这可以使浏览器默认的日历图标重新显示。
         * 同时，我们依然强制应用自定义样式以确保外观统一。
         */

        /* 从 style.css 复制通用输入框的核心样式以确保视觉统一 */
        padding: 0.625rem 0.75rem; /* 内边距 */
        font-size: 0.95em;         /* 字体大小 */
        line-height: 1.5;          /* 行高 */
        height: calc(1.5em + 1.25rem + 2px); /* 与其他输入框统一高度 */
        background-color: var(--bg-color-input); /* 背景色 */
        border: 1px solid var(--border-color-input); /* 边框 */
        border-radius: 0.25rem;    /* 圆角 */
        color: var(--text-color-primary);      /* 文字颜色 */
        font-family: inherit;      /* 继承字体 */
    }

    /*
     * 关键改动 (3): 之前隐藏日历图标的规则已被删除。
     * .form-group input[type="datetime-local"].form-control::-webkit-calendar-picker-indicator {
     * display: none; 
     * }
     * 以上代码块已被删除，以满足显示图标的需求。
    */
    
    /* 2. 确保聚焦时的效果 (边框和阴影) 与其他输入框保持一致 */
    .form-group input[type="datetime-local"].form-control:focus {
        border-color: var(--border-color-input-focus);
        outline: 0;
        box-shadow: 0 0 0 .2rem var(--shadow-color-input-focus);
    }
    /* ========== 样式优化结束 ========== */


    .patient-info-bar-nurse { display: flex; flex-wrap: wrap; gap: 10px 20px; padding: 10px; background-color: var(--bg-color-table-row-even); border-radius: 6px; margin-bottom: 20px; font-size: 0.9em; }
    .patient-info-bar-nurse .info-item { margin-right: 15px; }
    .form-grid-col-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px 15px; }
    .section-container { margin-top: 20px; padding-top: 15px; border-top: 1px solid var(--border-color-light); }
    .ordered-items-list-nurse { list-style: none; padding-left: 0; }
    .ordered-items-list-nurse li { background-color: var(--bg-color-table-row-even); padding: 6px 10px; margin-bottom: 4px; border-radius: 3px; font-size: 0.9em; }
    .prescription-summary-nurse { margin-bottom: 10px; padding-left: 10px; border-left: 3px solid var(--link-color); }
    .drug-details-list-nurse { list-style-type: disc; margin-left: 20px; padding-left: 0;}
    .drug-details-list-nurse li { background-color: transparent; padding: 2px 0; font-size: 0.85em;}
</style>
