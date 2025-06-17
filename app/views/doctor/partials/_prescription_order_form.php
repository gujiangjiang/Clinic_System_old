<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_prescription_order_form.php ?>
<?php // 描述: 开具处方表单组件 ?>
<?php // =============================================================== ?>

<div id="prescriptionOrderForm" class="order-form" style="display:none;">
    <form id="mainPrescriptionForm" action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_prescription_action" method="POST" class="form-styled">
        <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>">
        <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>">
        <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
        <fieldset><legend>开具处方</legend>
            <div id="prescriptionItemsContainer">
                <div class="prescription-item-row">
                    <div class="form-group drug-select-group"><label>药品名称</label> <select name="prescription_items[0][drug_id]" class="drug-select-input form-control-sm"> <option value="">--选择药品--</option> <?php if(!empty($drug_options)): foreach($drug_options as $drug): ?> <option value="<?php echo $drug['id']; ?>" data-price="<?php echo $drug['price']; ?>" data-unit="<?php echo htmlspecialchars($drug['unit'] ?? ''); ?>" data-strength="<?php echo htmlspecialchars($drug['strength'] ?? ''); ?>" data-dosage_form_default="<?php echo htmlspecialchars($drug['dosage_form'] ?? ''); ?>" data-route_default="<?php echo htmlspecialchars($drug['route_of_administration'] ?? ''); ?>" data-frequency_default="<?php echo htmlspecialchars($drug['frequency'] ?? ''); ?>" data-stock="<?php echo htmlspecialchars($drug['stock'] ?? 0); ?>"><?php echo htmlspecialchars($drug['name']); ?> (<?php echo htmlspecialchars($drug['strength'] ?? ''); ?>) - 库存:<?php echo htmlspecialchars($drug['stock'] ?? 0);?></option> <?php endforeach; endif; ?> </select> </div>
                    <div class="form-group drug-quantity-group"><label>数量</label><div class="input-with-unit"><input type="number" name="prescription_items[0][quantity]" min="1" value="1" class="form-control-sm drug-quantity-input" disabled> <span class="drug-unit"></span></div></div>
                    <div class="form-group drug-dosage-group"><label>单次剂量</label><input type="text" name="prescription_items[0][dosage]" placeholder="如: 1片" class="form-control-sm drug-dosage-input" disabled></div>
                    <div class="form-group drug-frequency-group"><label>频次</label><input type="text" name="prescription_items[0][frequency]" placeholder="如: Tid" class="form-control-sm drug-frequency-input" disabled></div>
                    <div class="form-group drug-route-group"><label>途径</label><input type="text" name="prescription_items[0][route]" placeholder="如: 口服" class="form-control-sm drug-route-input" disabled></div>
                    <div class="form-group drug-notes-group"><label>备注</label><input type="text" name="prescription_items[0][notes]" class="form-control-sm drug-notes-input" disabled></div>
                    <div class="form-group drug-action-group"><button type="button" class="btn btn-danger btn-xs remove-prescription-item" style="display:none;">&times;</button></div>
                </div>
            </div>
            <button type="button" class="btn btn-info btn-sm" onclick="addPrescriptionItem()">+ 添加药品</button> <hr>
            <div class="form-group"> <label for="prescription_main_notes">处方整体备注:</label> <textarea name="prescription_main_notes" id="prescription_main_notes" rows="2" class="form-control" disabled></textarea> </div>
            <div class="form-actions"> <button type="submit" class="btn btn-success" id="submitPrescriptionBtn">提交处方</button> <button type="button" class="btn btn-secondary" onclick="toggleOrderForm('prescriptionOrderForm')">取消</button> </div>
        </fieldset>
    </form>
</div>