<?php // =============================================================== ?>
<?php // 文件: app/views/doctor/partials/_disposal_order_form.php ?>
<?php // 描述: 开具处置项目表单组件 ?>
<?php // =============================================================== ?>

<div id="disposalOrderForm" class="order-form" style="display:none;">
    <form action="<?php echo APP_BASE_URL; ?>index.php?page=doctor_order_disposal_item_action" method="POST" class="form-styled">
        <input type="hidden" name="appointment_id_for_order" value="<?php echo $appointment_id_val; ?>">
        <input type="hidden" name="patient_id_for_order" value="<?php echo $patient_id_val; ?>">
        <input type="hidden" name="medical_record_id_for_order" value="<?php echo $medical_record_id_val; ?>">
        <fieldset><legend>开具处置项目</legend>
            <div id="disposalItemsContainer">
                <div class="disposal-item-row">
                    <div class="form-group disposal-select-group"><label>处置项目</label><select name="disposal_orders[0][item_id]" class="disposal-select-input form-control-sm"><option value="">--选择处置项目--</option><?php if(!empty($disposal_items_options)): foreach($disposal_items_options as $item): ?><option value="<?php echo $item['id']; ?>" data-price="<?php echo $item['price']; ?>"><?php echo htmlspecialchars($item['name']); ?> (<?php echo number_format($item['price'], 2); ?>元)</option><?php endforeach; endif; ?></select></div>
                    <div class="form-group disposal-quantity-group"><label>数量</label><input type="number" name="disposal_orders[0][quantity]" value="1" min="1" class="form-control-sm disposal-quantity-input" disabled></div>
                    <div class="form-group disposal-notes-group"><label>备注</label><input type="text" name="disposal_orders[0][notes]" class="form-control-sm disposal-notes-input" disabled></div>
                    <div class="form-group disposal-action-group"><button type="button" class="btn btn-danger btn-xs remove-disposal-item" style="display:none;">&times;</button></div>
                </div>
            </div>
            <button type="button" class="btn btn-info btn-sm" onclick="addDisposalItem()">+ 添加处置</button>
            <div class="form-actions"><button type="submit" class="btn btn-success">提交处置申请</button><button type="button" class="btn btn-secondary" onclick="toggleOrderForm('disposalOrderForm')">取消</button></div>
        </fieldset>
    </form>
</div>