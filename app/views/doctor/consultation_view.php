<?php
// 文件路径: app/views/doctor/consultation_view.php
// 描述: 医生工作站 - 患者就诊/病历书写页面

// 由 DoctorController 中的 doctor_consultation_page 函数加载
// 控制器应传递:
// $page_title
// $appointment_details (包含当前预约的详细信息)
// $patient_details (当前患者的详细信息)
// $medical_record (如果已存在，则为患者本次就诊的病历记录；否则为null或空数组)
// $lab_test_items_options (所有可用的检验项目，用于开检验单)
// $imaging_exam_items_options (所有可用的检查项目，用于开检查单)

// 从会话中获取当前工作科室信息，用于显示或返回
$current_department_name = $_SESSION['current_doctor_department_name'] ?? '未知科室';

// 简化数据获取，实际应由控制器准备好
$patient_name = htmlspecialchars($patient_details['patient_name'] ?? '未知');
$patient_age = htmlspecialchars($patient_details['patient_age'] ?? '未知');
$patient_gender = htmlspecialchars($patient_details['patient_gender'] ?? '未知');
$outpatient_id = htmlspecialchars($appointment_details['full_outpatient_id'] ?? '未知');
$appointment_id_val = htmlspecialchars($appointment_details['id'] ?? '');

// 病历字段的默认值
$chief_complaint_val = $medical_record['chief_complaint'] ?? '';
$history_present_illness_val = $medical_record['history_present_illness'] ?? '';
$past_medical_history_val = $medical_record['past_medical_history'] ?? '';
$physical_examination_val = $medical_record['physical_examination'] ?? '';
$preliminary_diagnosis_text_val = $medical_record['preliminary_diagnosis_text'] ?? '';
$medical_record_id_val = $medical_record['id'] ?? null;


// 性别映射
$gender_display_map = [
    'male' => '男',
    'female' => '女',
    'other' => '其他'
];
$patient_gender_display = $gender_display_map[$patient_gender] ?? $patient_gender;

?>
<div class="doctor-consultation-page">
    <div class="page-header">
        <h2><?php echo htmlspecialchars($page_title ?? '患者就诊'); ?></h2>
        <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_patient_list" class="btn btn-sm btn-outline-secondary">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-arrow-left-circle" viewBox="0 0 16 16" style="margin-right: 5px; vertical-align: text-bottom;">
                <path fill-rule="evenodd" d="M1 8a7 7 0 1 0 14 0A7 7 0 0 0 1 8m15 0A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-4.5-.5a.5.5 0 0 1 0 1H5.707l2.147 2.146a.5.5 0 0 1-.708.708l-3-3a.5.5 0 0 1 0-.708l3-3a.5.5 0 1 1 .708.708L5.707 7.5z"/>
            </svg>
            返回患者列表 (<?php echo htmlspecialchars($current_department_name); ?>)
        </a>
    </div>

    <?php if (isset($_SESSION['success_message'])): ?>
        <div class="message success-message"><?php echo $_SESSION['success_message']; unset($_SESSION['success_message']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
        <div class="message error-message"><?php echo $_SESSION['error_message']; unset($_SESSION['error_message']); ?></div>
    <?php endif; ?>

    <div class="patient-info-bar">
        <div class="info-item"><strong>门诊号:</strong> <?php echo $outpatient_id; ?></div>
        <div class="info-item"><strong>姓名:</strong> <?php echo $patient_name; ?></div>
        <div class="info-item"><strong>性别:</strong> <?php echo $patient_gender_display; ?></div>
        <div class="info-item"><strong>年龄:</strong> <?php echo $patient_age; ?> 岁</div>
        <div class="info-item"><strong>就诊科室:</strong> <?php echo htmlspecialchars($appointment_details['department_name'] ?? $current_department_name); ?></div>
    </div>

    <form id="medicalRecordForm" action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_save_medical_record_action" method="POST" class="form-styled medical-record-form">
        <input type="hidden" name="appointment_id" value="<?php echo $appointment_id_val; ?>">
        <input type="hidden" name="patient_id" value="<?php echo htmlspecialchars($patient_details['id'] ?? ''); ?>">
        <?php if ($medical_record_id_val): ?>
            <input type="hidden" name="medical_record_id" value="<?php echo $medical_record_id_val; ?>">
        <?php endif; ?>

        <fieldset>
            <legend>门（急）诊病历</legend>
            <div class="form-group">
                <label for="chief_complaint">主诉 (Chief Complaint) <span class="required">*</span></label>
                <textarea id="chief_complaint" name="chief_complaint" rows="2" required><?php echo htmlspecialchars($chief_complaint_val); ?></textarea>
            </div>
            <div class="form-group">
                <label for="history_present_illness">现病史 (History of Present Illness) <span class="required">*</span></label>
                <textarea id="history_present_illness" name="history_present_illness" rows="4" required><?php echo htmlspecialchars($history_present_illness_val); ?></textarea>
            </div>
            <div class="form-group">
                <label for="past_medical_history">既往史 (Past Medical History)</label>
                <textarea id="past_medical_history" name="past_medical_history" rows="3"><?php echo htmlspecialchars($past_medical_history_val); ?></textarea>
            </div>
            <div class="form-group">
                <label for="physical_examination">体格检查 (Physical Examination)</label>
                <textarea id="physical_examination" name="physical_examination" rows="4"><?php echo htmlspecialchars($physical_examination_val); ?></textarea>
            </div>
            <div class="form-group">
                <label for="preliminary_diagnosis_text">初步诊断 (Preliminary Diagnosis) <span class="required">*</span></label>
                <textarea id="preliminary_diagnosis_text" name="preliminary_diagnosis_text" rows="2" required placeholder="输入诊断文本，可参考ICD编码"><?php echo htmlspecialchars($preliminary_diagnosis_text_val); ?></textarea>
                </div>
             <div class="form-group">
                <label for="doctor_signature">医生签名</label>
                <input type="text" id="doctor_signature" name="doctor_signature" value="<?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>" readonly style="background-color: #e9ecef;">
            </div>
        </fieldset>
        
        <div class="form-actions main-actions">
            <button type="submit" name="save_record" class="btn btn-primary">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-save" viewBox="0 0 16 16" style="margin-right:5px; vertical-align: text-bottom;"><path d="M2 1a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H9.5a1 1 0 0 0-1 1v7.293l2.646-2.647a.5.5 0 0 1 .708.708l-3.5 3.5a.5.5 0 0 1-.708 0l-3.5-3.5a.5.5 0 1 1 .708-.708L7.5 9.293V2a2 2 0 0 1 2-2H14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2h2.5a.5.5 0 0 1 0 1z"/></svg>
                保存病历
            </button>
            <button type="button" id="btnOpenLabOrderModal" class="btn btn-info" onclick="alert('开检验功能待实现');">开检验</button>
            <button type="button" id="btnOpenImagingOrderModal" class="btn btn-info" onclick="alert('开检查功能待实现');">开检查</button>
            <button type="button" id="btnOpenPrescriptionModal" class="btn btn-warning" onclick="alert('开处方功能待实现');">开处方</button>
            <button type="submit" name="finish_consultation" class="btn btn-success" onclick="return confirm('确定结束本次就诊吗？结束后病历将最终确定。');">
                 <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check-circle" viewBox="0 0 16 16" style="margin-right:5px; vertical-align: text-bottom;"><path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/><path d="m10.97 4.97-.02.022-3.473 4.425-2.093-2.094a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-1.071-1.05"/></svg>
                诊毕
            </button>
            <button type="button" id="btnPrintMedicalRecord" class="btn btn-secondary" onclick="alert('打印病历功能待实现');">打印病历</button>
        </div>
    </form>

    <div class="results-section" style="margin-top: 30px;">
        <h4>诊疗记录与结果</h4>
        <div id="orderedItemsContainer">
            <p><em>暂无已开具项目或结果。</em></p>
        </div>
    </div>

</div>
<style>
    .doctor-consultation-page .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }
    .doctor-consultation-page .page-header h2 {
        margin-bottom: 0;
    }
    .patient-info-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 15px 25px; /* 行间距 列间距 */
        padding: 10px 15px;
        background-color: var(--bg-color-table-row-even); /* 淡色背景 */
        border-radius: 6px;
        margin-bottom: 25px;
        font-size: 0.95em;
    }
    .patient-info-bar .info-item {
        color: var(--text-color-secondary);
    }
    .patient-info-bar .info-item strong {
        color: var(--text-color-primary);
    }

    .medical-record-form fieldset {
        border: 1px solid var(--border-color-light);
        padding: 15px 20px;
        margin-bottom: 20px;
        border-radius: 5px;
    }
    .medical-record-form legend {
        font-weight: bold;
        color: var(--text-color-primary);
        padding: 0 10px;
        font-size: 1.2em;
    }
    .medical-record-form textarea {
        min-height: 60px; /* 文本域最小高度 */
        resize: vertical; /* 允许垂直调整大小 */
    }
    .form-actions.main-actions {
        margin-top: 25px;
        padding-top: 20px;
        border-top: 1px solid var(--border-color-light);
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        justify-content: flex-start; /* 按钮靠左对齐 */
    }
    .results-section h4 {
        font-size: 1.3em;
        margin-bottom: 15px;
        padding-bottom: 10px;
        border-bottom: 1px solid var(--border-color-light);
    }
</style>
