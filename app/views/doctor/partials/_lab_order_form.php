<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_lab_order_form.php ?>
<?php // 描述: 开具检验申请表单组件 ?>
<?php // =============================================================== ?>

<div id="labOrderForm" class="order-form" style="display:none;">
    <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_lab_test_action" method="POST" class="form-styled">
        <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>">
        <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>">
        <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
        <fieldset><legend>开具检验申请</legend> 
            <div class="form-group">
                <label>选择检验项目 (可多选):</label> 
                <div class="item-selection-container"> 
                    <?php if (!empty($lab_test_items_options)): foreach($lab_test_items_options as $item): ?> 
                    <div class="checkbox-item">
                        <input type="checkbox" name="lab_test_item_ids[]" id="lab_item_<?php echo $item['id']; ?>" value="<?php echo $item['id']; ?>">
                        <label for="lab_item_<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</label>
                    </div> 
                    <?php endforeach; else: ?><p>暂无可用的检验项目。</p><?php endif; ?> 
                </div> 
            </div> 
            <div class="form-actions">
                <button type="submit" class="btn btn-success">提交检验申请</button>
                <button type="button" class="btn btn-secondary" onclick="toggleOrderForm('labOrderForm')">取消</button>
            </div> 
        </fieldset>
    </form>
</div>