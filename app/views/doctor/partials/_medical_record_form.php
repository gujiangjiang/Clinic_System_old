<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_medical_record_form.php ?>
<?php // 描述: 电子病历表单组件 ?>
<?php // =============================================================== ?>

<form id="medicalRecordForm" action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_save_medical_record_action" method="POST" class="form-styled medical-record-form">
    <input type="hidden" name="appointment_id" value="<?php echo $appointment_id_val; ?>">
    <input type="hidden" name="patient_id" value="<?php echo $patient_id_val; ?>">
    <?php if ($medical_record_id_val): ?><input type="hidden" name="medical_record_id" value="<?php echo $medical_record_id_val; ?>"><?php endif; ?>
    
    <fieldset <?php echo $is_record_finalized ? 'disabled' : ''; ?>>
        <legend>门（急）诊病历</legend>
        <div class="form-group">
            <label for="chief_complaint">主诉 <span class="required">*</span></label>
            <textarea id="chief_complaint" name="chief_complaint" rows="2" required <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo htmlspecialchars($medical_record['chief_complaint'] ?? ''); ?></textarea>
        </div>
        <div class="form-group">
            <label for="history_present_illness">现病史 <span class="required">*</span></label>
            <textarea id="history_present_illness" name="history_present_illness" rows="4" required <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo htmlspecialchars($medical_record['history_present_illness'] ?? ''); ?></textarea>
        </div>
        <div class="form-group">
            <label for="past_medical_history">既往史</label>
            <textarea id="past_medical_history" name="past_medical_history" rows="3" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo htmlspecialchars($medical_record['past_medical_history'] ?? ''); ?></textarea>
        </div>
        <div class="form-group">
            <label for="physical_examination">体格检查</label>
            <textarea id="physical_examination" name="physical_examination" rows="4" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo htmlspecialchars($medical_record['physical_examination'] ?? ''); ?></textarea>
        </div>
        <div class="form-group" style="position: relative;">
            <label for="diagnosisNameInput">初步诊断 <span class="required">*</span></label>
            <div class="diagnosis-input-group">
                <input type="text" id="diagnosisNameInput" name="preliminary_diagnosis_text" class="form-control" value="<?php echo htmlspecialchars($medical_record['preliminary_diagnosis_text'] ?? ''); ?>" placeholder="输入诊断名称或关键词搜索" required <?php echo $is_record_finalized ? 'readonly' : ''; ?> autocomplete="off">
                <span id="selectedIcdCodeDisplay" class="selected-icd-code" title="选定的ICD编码"><?php echo htmlspecialchars($medical_record['preliminary_diagnosis_icd_code'] ?: 'ICD'); ?></span>
            </div>
            <input type="hidden" id="preliminary_diagnosis_icd_code" name="preliminary_diagnosis_icd_code" value="<?php echo htmlspecialchars($medical_record['preliminary_diagnosis_icd_code'] ?? ''); ?>">
            <div id="icdSearchResultsPopup" class="icd-search-results-popup" style="display: none;"></div>
        </div>
        <?php // [新增] 嘱托输入框 ?>
        <div class="form-group">
            <label for="doctor_advice">嘱托</label>
            <textarea id="doctor_advice" name="doctor_advice" rows="3" <?php echo $is_record_finalized ? 'readonly' : ''; ?>><?php echo htmlspecialchars($medical_record['doctor_advice'] ?? ''); ?></textarea>
        </div>
        <div class="form-group">
            <label for="doctor_signature">医生签名</label>
            <input type="text" id="doctor_signature" name="doctor_signature" value="<?php echo htmlspecialchars($medical_record['doctor_signature'] ?: $doctor_display_name); ?>" readonly class="form-control-readonly">
        </div>
    </fieldset>
    
    <div class="form-actions main-actions">
        <?php if (!$is_record_finalized): ?>
            <button type="submit" name="save_record" class="btn btn-primary">保存病历</button>
            <button type="submit" name="finish_consultation" class="btn btn-success" onclick="return confirm('确定结束本次就诊吗？');">诊毕</button>
            <button type="button" id="btnOpenLabOrder" class="btn btn-info">开检验</button>
            <button type="button" id="btnOpenImagingOrder" class="btn btn-info">开检查</button>
            <button type="button" id="btnOpenPrescription" class="btn btn-warning">开处方</button>
            <button type="button" id="btnOpenDisposal" class="btn btn-success">开处置</button>
        <?php endif; ?>
        <?php if ($can_transfer_department): ?>
            <a href="<?php echo APP_BASE_URL; ?>index.php?page=doctor_show_transfer_form&appointment_id=<?php echo $appointment_id_val; ?>" class="btn btn-secondary">转科</a>
        <?php endif; ?>
        <button type="button" id="btnPrintMedicalRecord" class="btn btn-light">打印病历</button>
    </div>
</form>