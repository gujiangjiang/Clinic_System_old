<?php
// 文件路径: app/views/doctor/consultation_view.php
// 描述: 医生工作站 - 患者就诊/病历书写页面 (版本30 - 实现处方自动打印和补打按钮)

// 由 DoctorController 中的 doctor_consultation_page 函数加载
// 控制器应传递:
// $page_title, $appointment_details, $medical_record, $doctor_info, 
// $current_working_department_name, 
// $lab_test_items_options, $imaging_exam_items_options, $drug_options, $disposal_items_options,
// $ordered_lab_tests, $ordered_imaging_exams, $ordered_prescriptions, $ordered_disposal_items,
// $can_transfer_department,
// $icd_codes_for_view (新增，包含ICD编码和名称的关联数组)

$patient_name = htmlspecialchars($appointment_details['patient_name'] ?? '未知');
$patient_uid_display = htmlspecialchars($appointment_details['patient_uid'] ?? 'N/A'); // 获取患者UID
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
// 初步诊断相关字段
$preliminary_diagnosis_icd_code_val = htmlspecialchars($medical_record['preliminary_diagnosis_icd_code'] ?? '');
$preliminary_diagnosis_text_val = htmlspecialchars($medical_record['preliminary_diagnosis_text'] ?? '');
$doctor_signature_val = htmlspecialchars($medical_record['doctor_signature'] ?: $doctor_signature_text);

$gender_display_map = ['male' => '男', 'female' => '女', 'other' => '其他'];
$patient_gender_display = $gender_display_map[$patient_gender_from_db] ?? $patient_gender_from_db;

$status_map = [ 
    'pending_payment' => '等待缴费', 'awaiting_consultation' => '等待就诊',
    'in_consultation' => '就诊中', 'consultation_completed' => '就诊完毕',
    'cancelled' => '已取消', 'refunded' => '已退费', 'pending' => '待处理/待收费', 
    'awaiting_sample' => '待采样', 'sampled' => '已采样', 
    'awaiting_exam' => '待检查', 
    'awaiting_execution' => '待执行', 
    'processing' => '处理中', 'completed' => '已完成',
    'pending_pharmacy' => '待药房发药', 'dispensed' => '已发药',
    'pending_nursing' => '待执行', 'administered' => '已执行'
];
$payment_status_map = [
    'pending' => '待支付', 'paid' => '已支付',
    'refund_requested' => '退费申请中', 'refunded' => '已退费',
    'not_applicable' => '不适用'
];

$allowed_transfer_statuses = ['awaiting_consultation', 'in_consultation'];
$can_transfer_department = in_array(($appointment_details['appointment_status'] ?? ''), $allowed_transfer_statuses);

// 将PHP的ICD编码列表转换为JS对象，以便在JS中使用
$js_icd_codes_list = !empty($icd_codes_for_view) ? json_encode($icd_codes_for_view) : '{}';

// 新增：检查是否有需要自动打印的处方ID
$auto_print_prescription_id = $_SESSION['auto_print_prescription_id'] ?? null;
if ($auto_print_prescription_id) {
    unset($_SESSION['auto_print_prescription_id']); // 使用后立即清除
}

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

    <?php if (isset($_SESSION['success_message'])): ?> <div class="message success-message"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></div> <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?> <div class="message error-message"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></div> <?php endif; ?>
    <?php if (isset($_SESSION['info_message'])): ?> <div class="message info-message"><?php echo htmlspecialchars($_SESSION['info_message']); unset($_SESSION['info_message']); ?></div> <?php endif; ?>
    <?php if ($is_record_finalized): ?> <div class="message info-message">注意：本份病历已最终确定，当前为只读模式。开具新项目可能受限。</div> <?php endif; ?>

    <div class="patient-info-bar">
        <div class="info-item"><strong>患者ID:</strong> <?php echo $patient_uid_display; ?></div> 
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
        <?php if ($medical_record_id_val): ?> <input type="hidden" name="medical_record_id" value="<?php echo $medical_record_id_val; ?>"> <?php endif; ?>
        <fieldset <?php echo $is_record_finalized ? 'disabled' : ''; ?>>
            <legend>门（急）诊病历</legend>
            <div class="form-group"> <label for="chief_complaint">主诉 <span class="required">*</span></label> <textarea id="chief_complaint" name="chief_complaint" rows="2" required <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $chief_complaint_val; ?></textarea> </div>
            <div class="form-group"> <label for="history_present_illness">现病史 <span class="required">*</span></label> <textarea id="history_present_illness" name="history_present_illness" rows="4" required <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $history_present_illness_val; ?></textarea> </div>
            <div class="form-group"> <label for="past_medical_history">既往史</label> <textarea id="past_medical_history" name="past_medical_history" rows="3" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $past_medical_history_val; ?></textarea> </div>
            <div class="form-group"> <label for="physical_examination">体格检查</label> <textarea id="physical_examination" name="physical_examination" rows="4" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo $physical_examination_val; ?></textarea> </div>
            <div class="form-group" style="position: relative;"> <label for="diagnosisNameInput">初步诊断 <span class="required">*</span></label>
                <div class="diagnosis-input-group">
                    <input type="text" id="diagnosisNameInput" name="preliminary_diagnosis_text" 
                           class="form-control" 
                           value="<?php echo $preliminary_diagnosis_text_val; ?>" 
                           placeholder="输入诊断名称或关键词搜索" 
                           required 
                           <?php echo $is_record_finalized ? 'readonly' : ''; ?>
                           autocomplete="off">
                    <span id="selectedIcdCodeDisplay" class="selected-icd-code" title="选定的ICD编码"><?php echo $preliminary_diagnosis_icd_code_val ?: 'ICD'; ?></span>
                </div>
                <input type="hidden" id="preliminary_diagnosis_icd_code" name="preliminary_diagnosis_icd_code" value="<?php echo $preliminary_diagnosis_icd_code_val; ?>">
                <div id="icdSearchResultsPopup" class="icd-search-results-popup" style="display: none;">
                    </div>
            </div>
            <div class="form-group"> <label for="doctor_signature">医生签名</label> <input type="text" id="doctor_signature" name="doctor_signature" value="<?php echo $doctor_signature_val; ?>" readonly class="form-control-readonly"> </div>
        </fieldset>
        <div class="form-actions main-actions">
            <?php if (!$is_record_finalized): ?>
                <button type="submit" name="save_record" class="btn btn-primary">保存病历</button>
                <button type="submit" name="finish_consultation" class="btn btn-success" onclick="return confirm('确定结束本次就诊吗？结束后病历将最终确定。');">诊毕</button>
            <?php endif; ?>
            <button type="button" class="btn btn-info" onclick="toggleOrderForm('labOrderForm')" <?php echo $is_record_finalized ? 'disabled' : ''; ?>>开检验</button>
            <button type="button" class="btn btn-info" onclick="toggleOrderForm('imagingOrderForm')" <?php echo $is_record_finalized ? 'disabled' : ''; ?>>开检查</button>
            <button type="button" class="btn btn-warning" onclick="toggleOrderForm('prescriptionOrderForm')" <?php echo $is_record_finalized ? 'disabled' : ''; ?>>开处方</button>
            <button type="button" class="btn btn-success" onclick="toggleOrderForm('disposalOrderForm')" <?php echo $is_record_finalized ? 'disabled' : ''; ?>>开处置</button>
            <?php if ($can_transfer_department): ?>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_show_transfer_form&appointment_id=<?php echo $appointment_id_val; ?>" class="btn btn-secondary">转科</a>
            <?php endif; ?>
<button type="button" id="btnPrintMedicalRecord" class="btn btn-light" 
        onclick="window.open('<?php echo APP_BASE_URL; ?>print_handler.php?type=medical_record&appointment_id=<?php echo $appointment_id_val; ?>', '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');">
    打印病历
</button>
        </div>
    </form>

    <div id="labOrderForm" class="order-form" style="display:none; margin-top: 20px;">
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_lab_test_action" method="POST" class="form-styled">
            <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>"> <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>"> <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
            <fieldset><legend>开具检验申请</legend> <div class="form-group"><label>选择检验项目 (可多选):</label> <div class="item-selection-group"> <?php if (!empty($lab_test_items_options)): foreach($lab_test_items_options as $item): ?> <div class="checkbox-item"><input type="checkbox" name="lab_test_item_ids[]" id="lab_item_<?php echo $item['id']; ?>" value="<?php echo $item['id']; ?>"><label for="lab_item_<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</label></div> <?php endforeach; else: ?><p>暂无可用的检验项目。</p><?php endif; ?> </div> </div> <div class="form-actions"><button type="submit" class="btn btn-success">提交检验申请</button><button type="button" class="btn btn-secondary" onclick="toggleOrderForm('labOrderForm')">取消</button></div> </fieldset>
        </form>
    </div>

    <div id="imagingOrderForm" class="order-form" style="display:none; margin-top: 20px;">
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_imaging_exam_action" method="POST" class="form-styled">
            <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>"> <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>"> <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
            <fieldset><legend>开具检查申请</legend> <div class="form-group"><label>选择检查项目 (可多选):</label> <div class="item-selection-group"> <?php if (!empty($imaging_exam_items_options)): foreach($imaging_exam_items_options as $item): ?> <div class="checkbox-item"><input type="checkbox" name="imaging_exam_item_ids[]" id="img_item_<?php echo $item['id']; ?>" value="<?php echo $item['id']; ?>"><label for="img_item_<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</label></div> <?php endforeach; else: ?><p>暂无可用的检查项目。</p><?php endif; ?> </div> </div> <div class="form-actions"><button type="submit" class="btn btn-success">提交检查申请</button><button type="button" class="btn btn-secondary" onclick="toggleOrderForm('imagingOrderForm')">取消</button></div> </fieldset>
        </form>
    </div>

    <div id="prescriptionOrderForm" class="order-form" style="display:none; margin-top: 20px;">
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_prescription_action" method="POST" class="form-styled">
            <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>"> <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>"> <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
            <fieldset><legend>开具处方</legend>
                <div id="prescriptionItemsContainer">
                    <div class="prescription-item-row">
                        <div class="form-group drug-select-group"> <label>药品名称:</label> <select name="prescription_items[0][drug_id]" class="drug-select-input form-control-sm" onchange="updateDrugInfo(this, 0)"> <option value="">--选择药品--</option> <?php if(!empty($drug_options)): foreach($drug_options as $drug): ?> <option value="<?php echo $drug['id']; ?>" data-price="<?php echo $drug['price']; ?>" data-unit="<?php echo htmlspecialchars($drug['unit'] ?? ''); ?>" data-strength="<?php echo htmlspecialchars($drug['strength'] ?? ''); ?>" data-dosage_form_default="<?php echo htmlspecialchars($drug['dosage_form'] ?? ''); ?>" data-route_default="<?php echo htmlspecialchars($drug['route_of_administration'] ?? ''); ?>" data-frequency_default="<?php echo htmlspecialchars($drug['frequency'] ?? ''); ?>" data-stock="<?php echo htmlspecialchars($drug['stock'] ?? 0); ?>"><?php echo htmlspecialchars($drug['name']); ?> (<?php echo htmlspecialchars($drug['strength'] ?? ''); ?>) - 库存:<?php echo htmlspecialchars($drug['stock'] ?? 0);?></option> <?php endforeach; endif; ?> </select> </div>
                        <div class="form-group drug-quantity-group"><label>数量:</label><div class="input-with-unit"><input type="number" name="prescription_items[0][quantity]" min="1" value="1" class="form-control-sm drug-quantity-input" data-row-index="0" oninput="checkStock(this, 0)"> <span class="drug-unit" id="drug-unit-0"></span></div><span class="stock-warning" id="stock-warning-0"></span></div>
                        <div class="form-group drug-dosage-group"><label>单次剂量:</label><input type="text" name="prescription_items[0][dosage]" placeholder="如: 1片" class="form-control-sm drug-dosage-input"></div>
                        <div class="form-group drug-frequency-group"><label>频次:</label><input type="text" name="prescription_items[0][frequency]" placeholder="如: Tid" class="form-control-sm drug-frequency-input"></div>
                        <div class="form-group drug-route-group"><label>途径:</label><input type="text" name="prescription_items[0][route]" placeholder="如: 口服" class="form-control-sm drug-route-input"></div>
                        <div class="form-group drug-notes-group"><label>备注:</label><input type="text" name="prescription_items[0][notes]" class="form-control-sm"></div>
                        <div class="form-group drug-action-group"><button type="button" class="btn btn-danger btn-xs remove-prescription-item" onclick="removePrescriptionItem(this)" style="display:none;">&times;</button></div>
                    </div>
                </div>
                <button type="button" class="btn btn-info btn-sm" onclick="addPrescriptionItem()">+ 添加药品</button> <hr>
                <div class="form-group"> <label for="prescription_main_notes">处方整体备注:</label> <textarea name="prescription_main_notes" id="prescription_main_notes" rows="2" class="form-control"></textarea> </div>
                <div class="form-actions"> <button type="submit" class="btn btn-success" id="submitPrescriptionBtn">提交处方</button> <button type="button" class="btn btn-secondary" onclick="toggleOrderForm('prescriptionOrderForm')">取消</button> </div>
            </fieldset>
        </form>
    </div>

    <div id="disposalOrderForm" class="order-form" style="display:none; margin-top: 20px;">
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_disposal_item_action" method="POST" class="form-styled">
            <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>">
            <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>">
            <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
            <fieldset>
                <legend>开具处置项目</legend>
                <div id="disposalItemsContainer">
                    <div class="disposal-item-row">
                        <div class="form-group disposal-select-group">
                            <label>处置项目:</label>
                            <select name="disposal_orders[0][item_id]" class="disposal-select-input form-control-sm" onchange="updateDisposalItemInfo(this, 0)">
                                <option value="">--选择处置项目--</option>
                                <?php if(!empty($disposal_items_options)): foreach($disposal_items_options as $item): ?>
                                    <option value="<?php echo $item['id']; ?>" data-price="<?php echo $item['price']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</option>
                                <?php endforeach; endif; ?>
                            </select>
                        </div>
                        <div class="form-group disposal-quantity-group">
                            <label>数量:</label>
                            <input type="number" name="disposal_orders[0][quantity]" value="1" min="1" class="form-control-sm disposal-quantity-input">
                        </div>
                        <div class="form-group disposal-notes-group">
                            <label>备注:</label>
                            <input type="text" name="disposal_orders[0][notes]" class="form-control-sm">
                        </div>
                        <div class="form-group disposal-action-group">
                            <button type="button" class="btn btn-danger btn-xs remove-disposal-item" onclick="removeDisposalItem(this)" style="display:none;">&times;</button>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-info btn-sm" onclick="addDisposalItem()">+ 添加处置</button>
                <div class="form-actions">
                    <button type="submit" class="btn btn-success">提交处置申请</button>
                    <button type="button" class="btn btn-secondary" onclick="toggleOrderForm('disposalOrderForm')">取消</button>
                </div>
            </fieldset>
        </form>
    </div>


    <div class="results-section" style="margin-top: 30px;">
        <h4>已开具项目与结果</h4>
        <div id="orderedItemsContainer">
            <?php 
            // 确保所有已开具项目列表都已初始化，即使为空数组
            $ordered_lab_tests = $ordered_lab_tests ?? [];
            $ordered_imaging_exams = $ordered_imaging_exams ?? [];
            $ordered_prescriptions = $ordered_prescriptions ?? [];
            $ordered_disposal_items = $ordered_disposal_items ?? [];

            if (empty($ordered_lab_tests) && empty($ordered_imaging_exams) && empty($ordered_prescriptions) && empty($ordered_disposal_items)): 
            ?>
                <p><em>暂无已开具的检验、检查、处方或处置。</em></p>
            <?php else: ?>
                <?php if (!empty($ordered_lab_tests)): ?> 
                    <h5>已开检验单:</h5> 
                    <ul class="ordered-items-list"> 
                        <?php foreach($ordered_lab_tests as $test): ?> 
                            <li> <?php echo htmlspecialchars($test['item_name']); ?> (价格: <?php echo number_format($test['price_at_order'], 2); ?>元) - 状态: <span class="status-<?php echo htmlspecialchars($test['status']); ?>"><?php echo htmlspecialchars($status_map[$test['status']] ?? $test['status']); ?></span> <?php if ($test['status'] === 'pending' && !$is_record_finalized): ?> <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_ordered_lab_test_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除此待收费检验单吗？');"> <input type="hidden" name="ordered_item_id" value="<?php echo $test['id']; ?>"> <button type="submit" class="btn btn-danger btn-xs">删除</button> </form> <?php endif; ?> <?php if(!empty($test['result_text'])): ?><br><em>结果: <?php echo nl2br(htmlspecialchars($test['result_text'])); ?></em><?php endif; ?> </li> 
                        <?php endforeach; ?> 
                    </ul> 
                <?php endif; ?>

                <?php if (!empty($ordered_imaging_exams)): ?> 
                    <h5 style="margin-top:15px;">已开检查单:</h5> 
                    <ul class="ordered-items-list"> 
                        <?php foreach($ordered_imaging_exams as $exam): ?> 
                            <li> <?php echo htmlspecialchars($exam['item_name']); ?> (<?php echo htmlspecialchars($exam['category_name'] ?? '无分类'); ?>) (价格: <?php echo number_format($exam['price_at_order'], 2); ?>元) - 状态: <span class="status-<?php echo htmlspecialchars($exam['status']); ?>"><?php echo htmlspecialchars($status_map[$exam['status']] ?? $exam['status']); ?></span> <?php if ($exam['status'] === 'pending' && !$is_record_finalized): ?> <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_ordered_imaging_exam_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除此待收费检查单吗？');"> <input type="hidden" name="ordered_item_id" value="<?php echo $exam['id']; ?>"> <button type="submit" class="btn btn-danger btn-xs">删除</button> </form> <?php endif; ?> <?php if(!empty($exam['report_text'])): ?><br><em>报告: <?php echo nl2br(htmlspecialchars($exam['report_text'])); ?></em><?php endif; ?> </li> 
                        <?php endforeach; ?> 
                    </ul> 
                <?php endif; ?>

                <?php if (!empty($ordered_prescriptions)): ?> 
                    <h5 style="margin-top:15px;">已开处方:</h5> 
                    <?php foreach($ordered_prescriptions as $prescription): ?> 
                        <div class="prescription-summary"> 
                            <p> 
                                <strong>处方号 #<?php echo htmlspecialchars($prescription['prescription_no'] ?? ('#' . $prescription['id'])); ?></strong> 
                                (总价: <?php echo number_format($prescription['total_price'], 2); ?>元) - 
                                状态: <span class="status-<?php echo htmlspecialchars($prescription['status']); ?>"><?php echo htmlspecialchars($status_map[$prescription['status']] ?? $prescription['status']); ?></span> 
                                (支付: <span class="payment-status-<?php echo htmlspecialchars($prescription['payment_status']); ?>"><?php echo htmlspecialchars($payment_status_map[$prescription['payment_status']] ?? $prescription['payment_status']); ?></span>)
                                
                                <a href="<?php echo APP_BASE_URL; ?>print_handler.php?type=prescription&id=<?php echo $prescription['id']; ?>" 
                                   target="_blank" 
                                   class="btn btn-xs btn-outline-info" 
                                   style="margin-left: 10px;"
                                   title="打印此处方">打印处方</a>

                                <?php if ($prescription['payment_status'] === 'pending' && !$is_record_finalized): ?> 
                                    <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_prescription_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除此待支付处方吗？');"> <input type="hidden" name="prescription_id" value="<?php echo $prescription['id']; ?>"> <button type="submit" class="btn btn-danger btn-xs">删除处方</button> </form> 
                                <?php endif; ?> 
                            </p> 
                            <?php if(!empty($prescription['prescription_text'])): ?><p><em>备注: <?php echo nl2br(htmlspecialchars($prescription['prescription_text'])); ?></em></p><?php endif; ?> 
                            <ul class="ordered-items-list drug-details-list"> <?php foreach($prescription['details'] as $detail): ?> <li><?php echo htmlspecialchars($detail['drug_name_at_order']); ?> (<?php echo htmlspecialchars($detail['strength_at_order']); ?>) - 数量: <?php echo htmlspecialchars($detail['quantity']); ?> <?php echo htmlspecialchars($detail['unit_at_order']); ?>, 单价: <?php echo number_format($detail['price_at_order'], 2); ?>元<br> 用法: <?php echo htmlspecialchars($detail['dosage'] ?? ''); ?> <?php echo htmlspecialchars($detail['frequency'] ?? ''); ?> <?php echo htmlspecialchars($detail['route'] ?? ''); ?> <?php if(!empty($detail['notes'])): ?><i>备注: <?php echo htmlspecialchars($detail['notes']); ?></i><?php endif; ?> </li> <?php endforeach; ?> </ul> 
                        </div> 
                    <?php endforeach; ?> 
                <?php endif; ?>

                <?php if (!empty($ordered_disposal_items)): ?>
                    <h5 style="margin-top:15px;">已开处置项目:</h5>
                    <ul class="ordered-items-list">
                        <?php foreach($ordered_disposal_items as $item): ?>
                            <li>
                                <?php echo htmlspecialchars($item['item_name']); ?> 
                                (数量: <?php echo htmlspecialchars($item['quantity']); ?>, 
                                 单价: <?php echo number_format($item['price_at_order'], 2); ?>元) - 
                                状态: <span class="status-<?php echo htmlspecialchars($item['status']); ?>"><?php echo htmlspecialchars($status_map[$item['status']] ?? $item['status']); ?></span>
                                <?php if(!empty($item['notes'])): ?> <br><em>备注: <?php echo nl2br(htmlspecialchars($item['notes'])); ?></em> <?php endif; ?>
                                <?php if ($item['status'] === 'pending' && !$is_record_finalized): ?>
                                    <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_delete_ordered_disposal_action&appointment_id=<?php echo $appointment_id_val; ?>" method="POST" style="display: inline; margin-left: 10px;" onsubmit="return confirm('确定删除此待收费处置项目吗？');">
                                        <input type="hidden" name="ordered_item_id" value="<?php echo $item['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-xs">删除</button>
                                    </form>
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
    .form-control-readonly { background-color: var(--bg-color-input-disabled) !important; color: var(--text-color-input-disabled) !important; border-color: var(--border-color-input-disabled) !important; cursor: not-allowed; opacity: 0.7; }
    .form-actions.main-actions { margin-top: 25px; padding-top: 20px; border-top: 1px solid var(--border-color-light); display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-start; }
    .results-section h4 { font-size: 1.3em; margin-bottom: 15px; padding-bottom: 10px; border-bottom: 1px solid var(--border-color-light); }
    .btn-light { color: var(--text-color-primary); background-color: var(--bg-color-table-header); border-color: var(--border-color-light); }
    .btn-light:hover { background-color: var(--bg-color-table-row-hover); }
    .status-finalized, .status-consultation_completed, .status-completed, .status-dispensed, .status-administered { color: var(--status-active-color); }
    .status-draft, .status-in_consultation, .status-awaiting_consultation, .status-pending, .status-awaiting_sample, .status-sampled, .status-awaiting_exam, .status-processing, .status-pending_pharmacy, .status-pending_nursing { color: #fd7e14; } /* 统一待处理为橙色 */
    .status-cancelled, .status-refunded { color: var(--status-inactive-color); }
    .order-form fieldset { border-color: var(--link-color); }
    .item-selection-group { max-height: 250px; overflow-y: auto; border: 1px solid var(--border-color-input); padding: 10px; border-radius: 4px; background-color: var(--bg-color-input); }
    .item-selection-group .checkbox-item { display: block; margin-bottom: 8px; }
    .item-selection-group .checkbox-item input[type="checkbox"] { margin-right: 8px; }
    .ordered-items-list { list-style: none; padding-left: 0; }
    .ordered-items-list li { background-color: var(--bg-color-table-row-even); padding: 8px 12px; margin-bottom: 5px; border-radius: 4px; border: 1px solid var(--border-color-light); font-size: 0.9em; }
    .ordered-items-list li em { color: var(--text-color-secondary); font-size: 0.9em; }
    
    .prescription-item-row { 
        display: flex; 
        flex-wrap: nowrap; 
        gap: 10px; /* 统一间隙 */
        align-items: flex-end; /* 所有表单控件底部对齐 */
        border-bottom: 1px dashed var(--border-color-light); 
        padding-bottom: 15px; /* 增加底部padding给标签留空间 */
        margin-bottom: 10px; 
    }
    .prescription-item-row:last-child { border-bottom: none; }
    
    .prescription-item-row .form-group { /* 直接作为flex item */
        margin-bottom: 0; 
        display: flex; 
        flex-direction: column; /* 标签在输入框上方 */
        justify-content: flex-end; /* 使内容（标签+输入框）在form-group内也底部对齐 */
    }
    .prescription-item-row .form-group label { 
        margin-bottom: 3px; 
        font-size: 0.8em; 
        color: var(--text-color-secondary); 
        display: block; 
        line-height: 1.2;
        white-space: nowrap;
    }
    /* 为不同类型的输入框单元格设置flex属性，以控制宽度 */
    .prescription-item-row .drug-select-group { flex: 3 1 200px; min-width: 180px;}
    .prescription-item-row .drug-quantity-group { flex: 0 1 130px; min-width: 110px; position: relative; padding-bottom: 1em; /* 为stock-warning留空间 */ }
    .prescription-item-row .drug-dosage-group { flex: 1 1 90px; min-width: 80px; }
    .prescription-item-row .drug-frequency-group { flex: 1 1 90px; min-width: 80px; }
    .prescription-item-row .drug-route-group { flex: 1 1 90px; min-width: 80px; }
    .prescription-item-row .drug-notes-group { flex: 2 1 130px; min-width: 100px;}
    .prescription-item-row .drug-action-group { flex: 0 0 40px; /* 移除按钮的容器 */ }

    /* 统一行内所有表单控件的高度和垂直对齐 */
    .prescription-item-row .form-control-sm, /* 应用于所有text, number输入框 */
    .prescription-item-row .drug-select-input { /* 应用于药品选择下拉框 */
        padding: 0.25rem 0.4rem;
        font-size: .875rem;
        line-height: 1.5; /* 调整以使文字在框内垂直居中 */
        border-radius: 0.2rem;
        height: 31px; /* 强制统一高度 */
        box-sizing: border-box;
        width: 100%; 
        border: 1px solid var(--border-color-input); /* 确保有边框 */
        background-color: var(--bg-color-input); /* 确保背景色 */
        color: var(--text-color-primary); /* 确保文字颜色 */
    }
     .prescription-item-row .input-with-unit { 
        display: flex; 
        align-items: center; /* 数量输入框和单位垂直居中 */
        height: 31px; /* 与其他输入框高度一致 */
    }
    .prescription-item-row .input-with-unit input[type="number"].drug-quantity-input { 
        /* height: 100%; /* 继承父容器高度 */
        width: 55px; 
        margin-right: 3px; 
        /* padding: 0.25rem 0.3rem; /* form-control-sm 已处理 */
    }
    .prescription-item-row .drug-unit { 
        font-size: 0.85em; 
        color: var(--text-color-secondary); 
        white-space: nowrap; 
        padding-left: 2px;
        line-height: 31px; /* 与输入框高度对齐 */
    }
    .prescription-item-row .stock-warning { 
        display: block; font-size: 0.75em; color: red; margin-top: 1px; line-height: 1;
        position: absolute; 
        bottom: -2px; 
        left: 0;
        width: 100%;
    }

    .form-control-sm { /* 全局的 form-control-sm 可能也需要调整 */ }
    .prescription-summary { border: 1px solid var(--border-color-input); border-radius: 5px; padding:10px; margin-bottom:15px; }
    .prescription-summary > p { margin: 5px 0; font-size: 0.95em;}
    .drug-details-list li { background-color: transparent; border:none; padding-left: 15px; font-size:0.9em; margin-bottom:3px;}
    .drug-details-list li i { display:block; margin-left:10px; color: var(--text-color-secondary); font-size:0.9em;}
    .diagnosis-input-group {
        position: relative; 
        display: flex;
        width: 100%;
        border: 1px solid var(--border-color-input);
        border-radius: 0.25rem;
        background-color: var(--bg-color-input);
    }
    .diagnosis-input-group:focus-within { 
        border-color: var(--border-color-input-focus);
        box-shadow: 0 0 0 .2rem var(--shadow-color-input-focus);
    }
    #diagnosisNameInput {
        flex-grow: 1;
        border: none; 
        padding: 0.625rem 0.75rem;
        font-size: 0.95em;
        background-color: transparent; 
        color: var(--text-color-primary);
        outline: none; 
        border-radius: 0.25rem 0 0 0.25rem; 
    }
    #diagnosisNameInput[readonly] { 
        background-color: var(--bg-color-input-disabled) !important;
        cursor: not-allowed;
    }
    .selected-icd-code {
        flex-shrink: 0;
        padding: 0.625rem 0.75rem;
        font-size: 0.9em;
        color: var(--text-color-secondary);
        background-color: var(--bg-color-table-row-even); 
        border-left: 1px solid var(--border-color-light);
        white-space: nowrap;
        border-radius: 0 0.25rem 0.25rem 0; 
        min-width: 80px; 
        text-align: center;
        line-height: 1.5; 
        cursor: default; 
    }
    html[data-theme='dark'] .selected-icd-code {
        background-color: var(--bg-color-table-header);
        border-left: 1px solid var(--border-color-input);
    }

    .icd-search-results-popup {
        position: absolute; /* 相对于 .form-group 定位 */
        top: 100%; /* 定位在输入框组的下方 */
        left: 0;
        right: 0; /* 宽度将与父级 .form-group 一致 */
        background-color: var(--bg-color-content);
        border: 1px solid var(--border-color-input); 
        border-top: none; 
        z-index: 100; 
        max-height: 200px; 
        overflow-y: auto;
        box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        border-radius: 0 0 0.25rem 0.25rem;
        /* margin-top: -1px; /* 移除这个，因为现在是相对于父级 .form-group */
    }
    .icd-search-results-popup ul { list-style: none; padding: 0; margin: 0; }
    .icd-search-results-popup li { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid var(--border-color-light); font-size: 0.9em; }
    .icd-search-results-popup li:last-child { border-bottom: none; }
    .icd-search-results-popup li:hover { background-color: var(--bg-color-table-row-hover); }
    .icd-search-results-popup li .icd-code { font-weight: bold; color: var(--link-color); margin-right: 8px; }
    .icd-search-results-popup li .icd-name { color: var(--text-color-primary); }
    .icd-search-results-popup .text-muted { padding: 10px; text-align: center; }
</style>
<script>
    const icdCodesData = <?php echo $js_icd_codes_list; ?>;
    let prescriptionItemIndex = 0; 
    let disposalItemIndex = 0; 
    let icdCodeHasBeenSelected = <?php echo !empty($preliminary_diagnosis_icd_code_val) ? 'true' : 'false'; ?>;

    function toggleOrderForm(formId) {
        const forms = ['labOrderForm', 'imagingOrderForm', 'prescriptionOrderForm', 'disposalOrderForm']; 
        forms.forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                if (id === formId) {
                    el.style.display = (el.style.display === 'none') ? 'block' : 'none';
                } else {
                    el.style.display = 'none'; 
                }
            }
        });
    }

    function addPrescriptionItem() {
        prescriptionItemIndex++;
        const container = document.getElementById('prescriptionItemsContainer');
        const newItemRow = document.createElement('div');
        newItemRow.classList.add('prescription-item-row');
        let drugOptionsHTML = '<option value="">--选择药品--</option>';
        <?php if(!empty($drug_options)): foreach($drug_options as $drug): ?>
            drugOptionsHTML += `<option value="<?php echo $drug['id']; ?>" data-price="<?php echo $drug['price']; ?>" data-unit="<?php echo htmlspecialchars($drug['unit'] ?? ''); ?>" data-strength="<?php echo htmlspecialchars($drug['strength'] ?? ''); ?>" data-dosage_form_default="<?php echo htmlspecialchars($drug['dosage_form'] ?? ''); ?>" data-route_default="<?php echo htmlspecialchars($drug['route_of_administration'] ?? ''); ?>" data-frequency_default="<?php echo htmlspecialchars($drug['frequency'] ?? ''); ?>" data-stock="<?php echo htmlspecialchars($drug['stock'] ?? 0); ?>"><?php echo htmlspecialchars($drug['name']); ?> (<?php echo htmlspecialchars($drug['strength'] ?? ''); ?>) - 库存:<?php echo htmlspecialchars($drug['stock'] ?? 0);?></option>`;
        <?php endforeach; endif; ?>
        newItemRow.innerHTML = `
            <div class="form-group drug-select-group"> <label>药品名称:</label> <select name="prescription_items[${prescriptionItemIndex}][drug_id]" class="drug-select-input form-control-sm" onchange="updateDrugInfo(this, ${prescriptionItemIndex})"> ${drugOptionsHTML} </select> </div>
            <div class="form-group drug-quantity-group"><label>数量:</label><div class="input-with-unit"><input type="number" name="prescription_items[${prescriptionItemIndex}][quantity]" min="1" value="1" class="form-control-sm drug-quantity-input" data-row-index="${prescriptionItemIndex}" oninput="checkStock(this, ${prescriptionItemIndex})"> <span class="drug-unit" id="drug-unit-${prescriptionItemIndex}"></span></div><span class="stock-warning" id="stock-warning-${prescriptionItemIndex}"></span></div>
            <div class="form-group drug-dosage-group"><label>单次剂量:</label><input type="text" name="prescription_items[${prescriptionItemIndex}][dosage]" placeholder="如: 1片" class="form-control-sm drug-dosage-input"></div>
            <div class="form-group drug-frequency-group"><label>频次:</label><input type="text" name="prescription_items[${prescriptionItemIndex}][frequency]" placeholder="如: Tid" class="form-control-sm drug-frequency-input"></div>
            <div class="form-group drug-route-group"><label>途径:</label><input type="text" name="prescription_items[${prescriptionItemIndex}][route]" placeholder="如: 口服" class="form-control-sm drug-route-input"></div>
            <div class="form-group drug-notes-group"><label>备注:</label><input type="text" name="prescription_items[${prescriptionItemIndex}][notes]" class="form-control-sm"></div>
            <div class="form-group drug-action-group"><button type="button" class="btn btn-danger btn-xs remove-prescription-item" onclick="removePrescriptionItem(this)">&times;</button></div>
        `;
        container.appendChild(newItemRow);
    }
    function removePrescriptionItem(button) { const itemRow = button.closest('.prescription-item-row'); if (document.querySelectorAll('#prescriptionItemsContainer .prescription-item-row').length > 1) { if (itemRow) { itemRow.remove(); } } else { const select = itemRow.querySelector('.drug-select-input'); const quantity = itemRow.querySelector('.drug-quantity-input'); const dosage = itemRow.querySelector('.drug-dosage-input'); const frequency = itemRow.querySelector('.drug-frequency-input'); const route = itemRow.querySelector('.drug-route-input'); const notes = itemRow.querySelector('input[name*="[notes]"]'); if(select) select.value = ""; if(quantity) quantity.value = "1"; if(dosage) dosage.value = ""; if(frequency) frequency.value = ""; if(route) route.value = ""; if(notes) notes.value = ""; } checkAllStocksAndUpdateSubmitButton(); }
    function updateDrugInfo(selectElement, rowIndex) { const selectedOption = selectElement.options[selectElement.selectedIndex]; const row = selectElement.closest('.prescription-item-row'); const unitSpan = row.querySelector(`#drug-unit-${rowIndex}`); const dosageInput = row.querySelector('.drug-dosage-input'); const frequencyInput = row.querySelector('.drug-frequency-input'); const routeInput = row.querySelector('.drug-route-input'); const quantityInput = row.querySelector('.drug-quantity-input'); if (unitSpan && selectedOption && selectedOption.value !== "") { unitSpan.textContent = selectedOption.dataset.unit || ''; if(dosageInput) dosageInput.value = ''; if(frequencyInput) frequencyInput.value = selectedOption.dataset.frequency_default || ''; if(routeInput) routeInput.value = selectedOption.dataset.route_default || ''; checkStock(quantityInput, rowIndex); } else if (unitSpan) { unitSpan.textContent = ''; if(dosageInput) dosageInput.value = ''; if(frequencyInput) frequencyInput.value = ''; if(routeInput) routeInput.value = ''; const stockWarningSpan = row.querySelector(`#stock-warning-${rowIndex}`); if(stockWarningSpan) stockWarningSpan.textContent = ''; checkAllStocksAndUpdateSubmitButton(); } }
    function checkStock(quantityInput, rowIndex) { const row = quantityInput.closest('.prescription-item-row'); const drugSelect = row.querySelector('.drug-select-input'); const selectedOption = drugSelect.options[drugSelect.selectedIndex]; const stockWarningSpan = row.querySelector(`#stock-warning-${rowIndex}`); if (selectedOption && selectedOption.value !== "" && stockWarningSpan) { const stock = parseInt(selectedOption.dataset.stock || '0'); const quantity = parseInt(quantityInput.value); if (quantity > stock) { stockWarningSpan.textContent = `库存不足 (仅剩 ${stock})`; } else { stockWarningSpan.textContent = ''; } } else if (stockWarningSpan) { stockWarningSpan.textContent = ''; } checkAllStocksAndUpdateSubmitButton(); }
    function checkAllStocksAndUpdateSubmitButton() { const submitButton = document.getElementById('submitPrescriptionBtn'); if (!submitButton) return; let allItemsStockSufficient = true; const allDrugRows = document.querySelectorAll('#prescriptionItemsContainer .prescription-item-row'); if (allDrugRows.length === 0) { allItemsStockSufficient = false; } else { allDrugRows.forEach(row => { const drugSelect = row.querySelector('.drug-select-input'); const quantityInput = row.querySelector('.drug-quantity-input'); const selectedOption = drugSelect.options[drugSelect.selectedIndex]; if (!selectedOption || selectedOption.value === "") { allItemsStockSufficient = false; return; } if (!quantityInput || parseInt(quantityInput.value) <=0 ) { allItemsStockSufficient = false; return; } const stock = parseInt(selectedOption.dataset.stock || '0'); const quantity = parseInt(quantityInput.value); if (quantity > stock) { allItemsStockSufficient = false; } }); } submitButton.disabled = !allItemsStockSufficient; }

    function addDisposalItem() {
        disposalItemIndex++;
        const container = document.getElementById('disposalItemsContainer');
        const newItemRow = document.createElement('div');
        newItemRow.classList.add('disposal-item-row');
        let disposalOptionsHTML = '<option value="">--选择处置项目--</option>';
        <?php if(!empty($disposal_items_options)): foreach($disposal_items_options as $item): ?>
            disposalOptionsHTML += `<option value="<?php echo $item['id']; ?>" data-price="<?php echo $item['price']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</option>`;
        <?php endforeach; endif; ?>
        newItemRow.innerHTML = `
            <div class="form-group disposal-select-group">
                <label>处置项目:</label>
                <select name="disposal_orders[${disposalItemIndex}][item_id]" class="disposal-select-input form-control-sm" onchange="updateDisposalItemInfo(this, ${disposalItemIndex})">
                    ${disposalOptionsHTML}
                </select>
            </div>
            <div class="form-group disposal-quantity-group">
                <label>数量:</label>
                <input type="number" name="disposal_orders[${disposalItemIndex}][quantity]" value="1" min="1" class="form-control-sm disposal-quantity-input">
            </div>
            <div class="form-group disposal-notes-group">
                <label>备注:</label>
                <input type="text" name="disposal_orders[${disposalItemIndex}][notes]" class="form-control-sm" placeholder="备注">
            </div>
            <div class="form-group disposal-action-group">
                <button type="button" class="btn btn-danger btn-xs remove-disposal-item" onclick="removeDisposalItem(this)">移除</button>
            </div>
        `;
        container.appendChild(newItemRow);
    }

    function removeDisposalItem(button) {
        const itemRow = button.closest('.disposal-item-row');
        if (document.querySelectorAll('#disposalItemsContainer .disposal-item-row').length > 1) {
            if (itemRow) {
                itemRow.remove();
            }
        } else {
            const select = itemRow.querySelector('.disposal-select-input');
            const quantity = itemRow.querySelector('.disposal-quantity-input');
            const notes = itemRow.querySelector('input[name*="[notes]"]');
            if(select) select.value = "";
            if(quantity) quantity.value = "1";
            if(notes) notes.value = "";
        }
    }

    function updateDisposalItemInfo(selectElement, rowIndex) {
        // Placeholder for future use
    }
    
    const diagnosisNameInputEl = document.getElementById('diagnosisNameInput');
    const selectedIcdCodeDisplayEl = document.getElementById('selectedIcdCodeDisplay');
    const diagnosisIcdCodeHiddenFieldEl = document.getElementById('preliminary_diagnosis_icd_code');
    const icdSearchResultsPopupEl = document.getElementById('icdSearchResultsPopup');

    function populateIcdResults(searchTerm, showEvenIfEmpty = false) {
        if (!icdSearchResultsPopupEl) return;
        icdSearchResultsPopupEl.innerHTML = ''; 
        const searchTermLower = searchTerm.toLowerCase().trim();
        let resultsFound = 0;
        const ul = document.createElement('ul');

        if (icdCodeHasBeenSelected && !showEvenIfEmpty && searchTermLower !== '') { // 如果已选定且不是强制显示（例如清空后）
            icdSearchResultsPopupEl.style.display = 'none';
            return;
        }
        
        // 如果输入框为空，但要求显示 (showEvenIfEmpty is true) 或者 icdCodeHasBeenSelected 为 false
        if (searchTermLower === '' && (showEvenIfEmpty || !icdCodeHasBeenSelected)) {
            // 显示部分或全部ICD编码作为提示，或者显示“请输入关键词”
            let count = 0;
            for (const code in icdCodesData) {
                if (icdCodesData.hasOwnProperty(code)) {
                    const name = icdCodesData[code];
                    const li = document.createElement('li');
                    li.innerHTML = `<span class="icd-code">${code}</span><span class="icd-name">${name}</span>`;
                    li.dataset.code = code;
                    li.dataset.name = name;
                    li.addEventListener('click', function() {
                        if(diagnosisNameInputEl) diagnosisNameInputEl.value = this.dataset.name; 
                        if(selectedIcdCodeDisplayEl) selectedIcdCodeDisplayEl.textContent = this.dataset.code;
                        if(diagnosisIcdCodeHiddenFieldEl) diagnosisIcdCodeHiddenFieldEl.value = this.dataset.code;
                        icdSearchResultsPopupEl.style.display = 'none';
                        icdCodeHasBeenSelected = true; 
                    });
                    ul.appendChild(li);
                    resultsFound++;
                    count++;
                    if (count >= 10) break; // 初始显示10条
                }
            }
            if(resultsFound === 0 && showEvenIfEmpty) { // 如果要求显示但列表为空
                 icdSearchResultsPopupEl.innerHTML = '<p class="text-muted" style="padding:10px;">暂无常用诊断，请输入关键词搜索。</p>';
            }
        } else if (searchTermLower !== '') { // 正常搜索逻辑
            for (const code in icdCodesData) {
                if (icdCodesData.hasOwnProperty(code)) {
                    const name = icdCodesData[code];
                    if (code.toLowerCase().includes(searchTermLower) || 
                        name.toLowerCase().includes(searchTermLower)
                       ) {
                        const li = document.createElement('li');
                        li.innerHTML = `<span class="icd-code">${code}</span><span class="icd-name">${name}</span>`;
                        li.dataset.code = code;
                        li.dataset.name = name;
                        li.addEventListener('click', function() {
                            if(diagnosisNameInputEl) diagnosisNameInputEl.value = this.dataset.name; 
                            if(selectedIcdCodeDisplayEl) selectedIcdCodeDisplayEl.textContent = this.dataset.code;
                            if(diagnosisIcdCodeHiddenFieldEl) diagnosisIcdCodeHiddenFieldEl.value = this.dataset.code;
                            icdSearchResultsPopupEl.style.display = 'none';
                            icdCodeHasBeenSelected = true; 
                        });
                        ul.appendChild(li);
                        resultsFound++;
                        if (resultsFound >= 15) break; 
                    }
                }
            }
        }

        if (resultsFound > 0) {
            icdSearchResultsPopupEl.appendChild(ul);
            icdSearchResultsPopupEl.style.display = 'block';
        } else if (searchTermLower !== '') { // 只有在有搜索词但无结果时才显示“未找到”
            icdSearchResultsPopupEl.innerHTML = '<p class="text-muted" style="padding:10px;">未找到匹配的ICD编码。</p>';
            icdSearchResultsPopupEl.style.display = 'block';
        } else {
            icdSearchResultsPopupEl.style.display = 'none'; // 其他情况（如初始为空且不强制显示）则隐藏
        }
    }

    if (diagnosisNameInputEl) {
        diagnosisNameInputEl.addEventListener('input', function() {
            const currentValue = this.value.trim();
            if (currentValue === '') { // 如果用户清空了输入框
                selectedIcdCodeDisplayEl.textContent = 'ICD';
                diagnosisIcdCodeHiddenFieldEl.value = '';
                icdCodeHasBeenSelected = false;
                populateIcdResults('', true); // 清空时也尝试显示默认列表
            } else if (!icdCodeHasBeenSelected) { // 如果还没选定ICD，则根据输入进行搜索
                populateIcdResults(currentValue);
            }
            // 如果已经选定ICD (icdCodeHasBeenSelected is true)，则允许用户修改文本，不自动触发搜索
            // 除非用户清空文本框，此时 icdCodeHasBeenSelected 会被重置
        });
        diagnosisNameInputEl.addEventListener('focus', function() {
            // 当输入框获得焦点时，如果为空且未选定ICD，则显示初始列表
            if (this.value.trim() === '' && !icdCodeHasBeenSelected) {
                populateIcdResults('', true); 
            } else if (!icdCodeHasBeenSelected) { // 如果有内容但未选定，也显示搜索结果
                populateIcdResults(this.value);
            }
            // 如果已选定ICD，则不自动弹出列表，除非用户开始修改或清空
        });
    }

    document.addEventListener('click', function(event) {
        if (icdSearchResultsPopupEl && diagnosisNameInputEl) {
            if (!icdSearchResultsPopupEl.contains(event.target) && event.target !== diagnosisNameInputEl && !diagnosisNameInputEl.contains(event.target)) {
                icdSearchResultsPopupEl.style.display = 'none';
            }
        }
    });
    
    document.addEventListener('DOMContentLoaded', () => {
        const firstDrugSelect = document.querySelector('.drug-select-input');
        if (firstDrugSelect) { 
            updateDrugInfo(firstDrugSelect, 0);
            if (document.querySelectorAll('#prescriptionItemsContainer .prescription-item-row').length <= 1) {
                const firstRemoveButton = firstDrugSelect.closest('.prescription-item-row').querySelector('.remove-prescription-item');
                if(firstRemoveButton) firstRemoveButton.style.display = 'none';
            }
        }
        checkAllStocksAndUpdateSubmitButton(); 

        const firstDisposalRemoveButton = document.querySelector('#disposalItemsContainer .disposal-item-row .remove-disposal-item');
        if (firstDisposalRemoveButton && document.querySelectorAll('#disposalItemsContainer .disposal-item-row').length <= 1) {
            firstDisposalRemoveButton.style.display = 'none';
        }
        if (diagnosisIcdCodeHiddenFieldEl && diagnosisIcdCodeHiddenFieldEl.value) {
            icdCodeHasBeenSelected = true; 
            if (selectedIcdCodeDisplayEl) {
                selectedIcdCodeDisplayEl.textContent = diagnosisIcdCodeHiddenFieldEl.value;
            }
            if (diagnosisNameInputEl && diagnosisNameInputEl.value.trim() === '' && icdCodesData[diagnosisIcdCodeHiddenFieldEl.value]) {
                diagnosisNameInputEl.value = icdCodesData[diagnosisIcdCodeHiddenFieldEl.value];
            }
        } else {
            if(selectedIcdCodeDisplayEl) selectedIcdCodeDisplayEl.textContent = 'ICD';
        }

        // 新增：自动打印处方逻辑
        const autoPrintPrescriptionId = <?php echo json_encode($auto_print_prescription_id); ?>;
        if (autoPrintPrescriptionId) {
            console.log('Attempting to auto-print prescription for ID:', autoPrintPrescriptionId);
            const printUrl = `<?php echo APP_BASE_URL; ?>print_handler.php?type=prescription&id=${autoPrintPrescriptionId}`;
            setTimeout(() => {
                const printWindow = window.open(printUrl, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');
                if (!printWindow) {
                    alert('无法打开打印窗口，请检查浏览器是否阻止了弹出窗口。您可以稍后在已开具项目列表中补打。');
                }
            }, 500);
        }

    });
</script>
