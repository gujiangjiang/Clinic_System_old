<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_imaging_order_form.php ?>
<?php // 描述: 开具检查申请表单组件 ?>
<?php // =============================================================== ?>

<div id="imagingOrderForm" class="order-form" style="display:none;">
    <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_imaging_exam_action" method="POST" class="form-styled">
        <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>">
        <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>">
        <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
        <fieldset><legend>开具检查申请</legend> 
            <div class="form-group">
                <label>选择检查项目 (可多选):</label> 
                <div class="item-selection-container"> 
                    <?php if (!empty($imaging_exam_items_options)): foreach($imaging_exam_items_options as $item): ?> 
                    <div class="checkbox-item">
                        <input type="checkbox" name="imaging_exam_item_ids[]" id="img_item_<?php echo $item['id']; ?>" value="<?php echo $item['id']; ?>">
                        <label for="img_item_<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</label>
                    </div> 
                    <?php endforeach; else: ?><p>暂无可用的检查项目。</p><?php endif; ?> 
                </div> 
            </div> 
            <div class="form-actions">
                <button type="submit" class="btn btn-success">提交检查申请</button>
                <button type="button" class="btn btn-secondary" onclick="toggleOrderForm('imagingOrderForm')">取消</button>
            </div> 
        </fieldset>
    </form>
</div>