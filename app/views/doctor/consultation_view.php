<?php
// 文件路径: app/views/doctor/consultation_view.php
// 描述: 医生工作站 - 患者就诊/病历书写页面 (版本6 - 添加开检验/检查表单和显示)

// 由 DoctorController 中的 doctor_consultation_page 函数加载
// 控制器应传递:
// $page_title, $appointment_details, $medical_record, $doctor_info, 
// $current_working_department_name, $lab_test_items_options, $imaging_exam_items_options,
// $ordered_lab_tests, $ordered_imaging_exams, $can_transfer_department

$patient_name = htmlspecialchars($appointment_details['patient_name'] ?? '未知');
$patient_age = htmlspecialchars($appointment_details['patient_age'] ?? '未知');
$patient_gender_from_db = $appointment_details['patient_gender'] ?? '未知';
$outpatient_id = htmlspecialchars($appointment_details['full_outpatient_id'] ?? '未知');
$appointment_id_val = htmlspecialchars($appointment_details['appointment_id'] ?? '');
$patient_id_val = htmlspecialchars($appointment_details['patient_id'] ?? '');
$medical_record_id_val = htmlspecialchars($medical_record['id'] ?? ''); 

$doctor_display_name = htmlspecialchars($doctor_info['full_name'] ?? ($_SESSION['full_name'] ?? $_SESSION['username'] ?? '未知医生'));
$doctor_title_display = !empty($doctor_info['title']) ? htmlspecialchars($doctor_info['title']) : '';
$doctor_signature_text = $doctor_display_name;

$medical_record_status = $medical_record['status'] ?? 'draft';
$is_record_finalized = ($medical_record_status === 'finalized');

$chief_complaint_val = htmlspecialchars($medical_record['chief_complaint'] ?? '');
$history_present_illness_val = htmlspecialchars($medical_record['history_present_illness'] ?? '');
$past_medical_history_val = htmlspecialchars($medical_record['past_medical_history'] ?? '');
$physical_examination_val = htmlspecialchars($medical_record['physical_examination'] ?? '');
$preliminary_diagnosis_text_val = htmlspecialchars($medical_record['preliminary_diagnosis_text'] ?? '');
$doctor_signature_val = htmlspecialchars($medical_record['doctor_signature'] ?: $doctor_signature_text);

$gender_display_map = ['male' => '男', 'female' => '女', 'other' => '其他'];
$patient_gender_display = $gender_display_map[$patient_gender_from_db] ?? $patient_gender_from_db;

$status_map = [ 
    'pending_payment' => '等待缴费', 'awaiting_consultation' => '等待就诊',
    'in_consultation' => '就诊中', 'consultation_completed' => '就诊完毕',
    'cancelled' => '已取消', 'refunded' => '已退费',
    'pending' => '待处理', // 通用待处理状态 (例如项目待收费/待执行)
    'sampled' => '已采样', // 检验科用
    'pending_exam' => '待检查', // 影像科用
    // ... 更多状态
];

?>
<div class="doctor-consultation-page">
    <div class="page-header">
        <h2><?php echo htmlspecialchars($page_title ?? '患者就诊'); ?></h2>
        <div class="header-info">
            <span>当前科室: <strong><?php echo htmlspecialchars($current_working_department_name); ?></strong></span>
            <span>当前医生: <strong><?php echo $doctor_display_name; ?><?php echo $doctor_title_display ? ' (' . $doctor_title_display . ')' : ''; ?></strong></span>
        </div>
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_patient_list" class="btn btn-sm btn-outline-secondary">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-left-circle" viewBox="0 0 16 16" style="margin-right: 5px; vertical-align: text-bottom;"><path fill-rule="evenodd" d="M1 8a7 7 0 1 0 14 0A7 7 0 0 0 1 8m15 0A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-4.5-.5a.5.5 0 0 1 0 1H5.707l2.147 2.146a.5.5 0 0 1-.708.708l-3-3a.5.5 0 0 1 0-.708l3-3a.5.5 0 1 1 .708.708L5.707 7.5z"/></svg>
            返回患者列表
        </a>
    </div>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?>
        <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div>
    <?php endif; ?>

    <?php if ($is_record_finalized): ?>
        <div class="message info-message">注意：本份病历已最终确定，当前为只读模式。开具新项目可能受限。</div>
    <?php endif; ?>

    <div class="patient-info-bar">
        <div class="info-item"><strong>门诊号:</strong> <?php echo $outpatient_id; ?></div>
        <div class="info-item"><strong>姓名:</strong> <?php echo $patient_name; ?></div>
        <div class="info-item"><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
        <div class="info-item"><strong>年龄:</strong> <?php echo $patient_age; ?> 岁</div>
        <div class="info-item"><strong>就诊科室:</strong> <?php echo htmlspecialchars($appointment_details['department_name'] ?? $current_working_department_name); ?></div>
        <div class="info-item"><strong>病历状态:</strong> <span class="status-<?php echo $medical_record_status; ?>"><?php echo $medical_record_status === 'finalized' ? '已定稿' : '草稿'; ?></span></div>
        <div class="info-item"><strong>就诊状态:</strong> <span class="status-<?php echo htmlspecialchars($appointment_details['appointment_status'] ?? ''); ?>"><?php echo htmlspecialchars($status_map[$appointment_details['appointment_status']] ?? ($appointment_details['appointment_status'] ?? '未知')); ?></span></div>
    </div>

    <form id="medicalRecordForm" action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_save_medical_record_action" method="POST" class="form-styled medical-record-form">
        <input type="hidden" name="appointment_id" value="<?php echo $appointment_id_val; ?>">
        <input type="hidden" name="patient_id" value="<?php echo $patient_id_val; ?>">
        <?php if ($medical_record_id_val): ?>
            <input type="hidden" name="medical_record_id" value="<?php echo $medical_record_id_val; ?>">
        <?php endif; ?>

        <fieldset <?php echo $is_record_finalized ? 'disabled' : ''; ?>>
            <legend>门（急）诊病历</legend>
            <div class="form-group"> <label for="chief_complaint">主诉 <span class="required">*</span></label> <textarea id="chief_complaint" name="chief_complaint" rows="2" required <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $chief_complaint_val; ?></textarea> </div>
            <div class="form-group"> <label for="history_present_illness">现病史 <span class="required">*</span></label> <textarea id="history_present_illness" name="history_present_illness" rows="4" required <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $history_present_illness_val; ?></textarea> </div>
            <div class="form-group"> <label for="past_medical_history">既往史</label> <textarea id="past_medical_history" name="past_medical_history" rows="3" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $past_medical_history_val; ?></textarea> </div>
            <div class="form-group"> <label for="physical_examination">体格检查</label> <textarea id="physical_examination" name="physical_examination" rows="4" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $physical_examination_val; ?></textarea> </div>
            <div class="form-group"> <label for="preliminary_diagnosis_text">初步诊断 <span class="required">*</span></label> <textarea id="preliminary_diagnosis_text" name="preliminary_diagnosis_text" rows="2" required placeholder="输入诊断文本" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $preliminary_diagnosis_text_val; ?></textarea> </div>
            <div class="form-group"> <label for="doctor_signature">医生签名</label> <input type="text" id="doctor_signature" name="doctor_signature" value="<?php echo $doctor_signature_val; ?>" readonly style="background-color: #e9ecef;"> </div>
        </fieldset>
        
        <div class="form-actions main-actions">
            <?php if (!$is_record_finalized): ?>
                <button type="submit" name="save_record" class="btn btn-primary">保存病历</button>
                <button type="submit" name="finish_consultation" class="btn btn-success" onclick="return confirm('确定结束本次就诊吗？结束后病历将最终确定。');">诊毕</button>
            <?php endif; ?>
            
            <button type="button" class="btn btn-info" onclick="toggleOrderForm('labOrderForm')" <?php echo $is_record_finalized ? 'disabled' : ''; ?>>开检验</button>
            <button type="button" class="btn btn-info" onclick="toggleOrderForm('imagingOrderForm')" <?php echo $is_record_finalized ? 'disabled' : ''; ?>>开检查</button>
            <button type="button" class="btn btn-warning" onclick="alert('开处方功能待实现');" <?php echo $is_record_finalized ? 'disabled' : ''; ?>>开处方</button>
            
            <?php if ($can_transfer_department): ?>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_show_transfer_form&appointment_id=<?php echo $appointment_id_val; ?>" class="btn btn-secondary">转科</a>
            <?php endif; ?>
            <button type="button" id="btnPrintMedicalRecord" class="btn btn-light" onclick="alert('打印病历功能待实现');">打印病历</button>
        </div>
    </form>

    <div id="labOrderForm" class="order-form" style="display:none; margin-top: 20px;">
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_lab_test_action" method="POST" class="form-styled">
            <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>">
            <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>">
            <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
            <fieldset>
                <legend>开具检验申请</legend>
                <div class="form-group">
                    <label>选择检验项目 (可多选):</label>
                    <div class="item-selection-group">
                        <?php if (!empty($lab_test_items_options)): ?>
                            <?php foreach($lab_test_items_options as $item): ?>
                                <div class="checkbox-item">
                                    <input type="checkbox" name="lab_test_item_ids[]" id="lab_item_<?php echo $item['id']; ?>" value="<?php echo $item['id']; ?>">
                                    <label for="lab_item_<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</label>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>暂无可用的检验项目。</p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-success">提交检验申请</button>
                    <button type="button" class="btn btn-secondary" onclick="toggleOrderForm('labOrderForm')">取消</button>
                </div>
            </fieldset>
        </form>
    </div>

    <div id="imagingOrderForm" class="order-form" style="display:none; margin-top: 20px;">
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_imaging_exam_action" method="POST" class="form-styled">
             <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>">
            <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>">
            <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
            <fieldset>
                <legend>开具检查申请</legend>
                 <div class="form-group">
                    <label>选择检查项目 (可多选):</label>
                    <div class="item-selection-group">
                        <?php if (!empty($imaging_exam_items_options)): ?>
                            <?php foreach($imaging_exam_items_options as $item): ?>
                                <div class="checkbox-item">
                                    <input type="checkbox" name="imaging_exam_item_ids[]" id="img_item_<?php echo $item['id']; ?>" value="<?php echo $item['id']; ?>">
                                    <label for="img_item_<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</label>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>暂无可用的检查项目。</p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-success">提交检查申请</button>
                    <button type="button" class="btn btn-secondary" onclick="toggleOrderForm('imagingOrderForm')">取消</button>
                </div>
            </fieldset>
        </form>
    </div>


    <div class="results-section" style="margin-top: 30px;">
        <h4>已开具项目与结果</h4>
        <div id="orderedItemsContainer">
            <?php if (empty($ordered_lab_tests) && empty($ordered_imaging_exams)): ?>
                <p><em>暂无已开具的检验或检查项目。</em></p>
            <?php else: ?>
                <?php if (!empty($ordered_lab_tests)): ?>
                    <h5>已开检验单:</h5>
                    <ul class="ordered-items-list">
                        <?php foreach($ordered_lab_tests as $test): ?>
                            <li>
                                <?php echo htmlspecialchars($test['item_name']); ?> 
                                (价格: <?php echo number_format($test['price_at_order'], 2); ?>元) - 
                                状态: <span class="status-<?php echo htmlspecialchars($test['status']); ?>"><?php echo htmlspecialchars($status_map[$test['status']] ?? $test['status']); ?></span>
                                <?php if(!empty($test['result_text'])): ?>
                                    <br><em>结果: <?php echo nl2br(htmlspecialchars($test['result_text'])); ?></em>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (!empty($ordered_imaging_exams)): ?>
                    <h5 style="margin-top:15px;">已开检查单:</h5>
                    <ul class="ordered-items-list">
                        <?php foreach($ordered_imaging_exams as $exam): ?>
                            <li>
                                <?php echo htmlspecialchars($exam['item_name']); ?>
                                (价格: <?php echo number_format($exam['price_at_order'], 2); ?>元) - 
                                状态: <span class="status-<?php echo htmlspecialchars($exam['status']); ?>"><?php echo htmlspecialchars($status_map[$exam['status']] ?? $exam['status']); ?></span>
                                <?php if(!empty($exam['report_text'])): ?>
                                    <br><em>报告: <?php echo nl2br(htmlspecialchars($exam['report_text'])); ?></em>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<style>
    .doctor-consultation-page .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap:10px;}
    .doctor-consultation-page .page-header h2 { margin-bottom: 0; flex-grow: 1;}
    .doctor-consultation-page .page-header .header-info { display: flex; gap: 20px; font-size: 0.9em; color: var(--text-color-secondary); margin-left:auto; margin-right: 20px;}
    .doctor-consultation-page .page-header .header-info strong { color: var(--text-color-primary); }

    .patient-info-bar { display: flex; flex-wrap: wrap; gap: 15px 25px; padding: 10px 15px; background-color: var(--bg-color-table-row-even); border-radius: 6px; margin-bottom: 25px; font-size: 0.95em; }
    .patient-info-bar .info-item { color: var(--text-color-secondary); }
    .patient-info-bar .info-item strong { color: var(--text-color-primary); }
    .medical-record-form fieldset { border: 1px solid var(--border-color-light); padding: 15px 20px; margin-bottom: 20px; border-radius: 5px; }
    .medical-record-form fieldset[disabled] { background-color: var(--bg-color-input-disabled-fieldset, #f9f9f9); opacity: 0.8; }
    html[data-theme='dark'] .medical-record-form fieldset[disabled] { background-color: var(--bg-color-input-disabled-fieldset, #333); }
    .medical-record-form legend { font-weight: bold; color: var(--text-color-primary); padding: 0 10px; font-size: 1.2em; }
    .medical-record-form textarea { min-height: 60px; resize: vertical; }
    .form-actions.main-actions { margin-top: 25px; padding-top: 20px; border-top: 1px solid var(--border-color-light); display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-start; }
    .results-section h4 { font-size: 1.3em; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid var(--border-color-light); }
    .btn-light { color: var(--text-color-primary); background-color: var(--bg-color-table-header); border-color: var(--border-color-light); }
    .btn-light:hover { background-color: var(--bg-color-table-row-hover); }
    .status-finalized, .status-consultation_completed { color: var(--status-active-color); } /* 示例 */
    .status-draft, .status-in_consultation, .status-awaiting_consultation { color: #fd7e14; } /* 示例：橙色表示进行中 */
    .order-form fieldset { border-color: var(--link-color); } /* 给开单表单一个不同的边框颜色以区分 */
    .item-selection-group {
        max-height: 250px;
        overflow-y: auto;
        border: 1px solid var(--border-color-input);
        padding: 10px;
        border-radius: 4px;
        background-color: var(--bg-color-input);
    }
    .item-selection-group .checkbox-item { display: block; margin-bottom: 8px; }
    .item-selection-group .checkbox-item input[type="checkbox"] { margin-right: 8px; }
    .ordered-items-list { list-style: none; padding-left: 0; }
    .ordered-items-list li {
        background-color: var(--bg-color-table-row-even);
        padding: 8px 12px;
        margin-bottom: 5px;
        border-radius: 4px;
        border: 1px solid var(--border-color-light);
        font-size: 0.9em;
    }
    .ordered-items-list li em { color: var(--text-color-secondary); font-size: 0.9em; }
</style>
<script>
    function toggleOrderForm(formId) {
        const formElement = document.getElementById(formId);
        const otherFormId = formId === 'labOrderForm' ? 'imagingOrderForm' : 'labOrderForm';
        const otherFormElement = document.getElementById(otherFormId);

        if (formElement) {
            if (formElement.style.display === 'none') {
                formElement.style.display = 'block';
                if (otherFormElement) otherFormElement.style.display = 'none'; // 关闭另一个表单
            } else {
                formElement.style.display = 'none';
            }
        }
    }
</script>