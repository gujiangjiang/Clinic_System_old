<?php // =================================================================== ?>
<?php // 文件: app/views/receptionist/partials/_register_search_form.php ?>
<?php // =================================================================== ?>

<fieldset class="form-fieldset">
    <legend>患者查询 (通过身份证号)</legend>
    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_search_patient_action" method="POST" class="form-inline search-patient-form">
        <div class="form-group">
            <label for="id_card_number_search">身份证号:</label>
            <input type="text" id="id_card_number_search" name="id_card_number_search" value="<?php echo htmlspecialchars($id_card_autofill ?? ($_GET['id_card_number_search'] ?? '')); ?>" placeholder="输入18位身份证号查询">
        </div>
        <button type="submit" class="btn btn-info btn-sm">查询患者</button>
    </form>
    <?php if ($search_message): ?>
        <div class="message <?php echo $search_message['type'] === 'error' ? 'error-message' : 'info-message'; ?>" style="margin-top:10px;">
            <?php echo htmlspecialchars($search_message['text']); ?>
        </div>
    <?php endif; ?>
</fieldset>