<?php // ========================================================================= ?>
<?php // 文件: app/views/receptionist/partials/_register_department_select.php ?>
<?php // ========================================================================= ?>
<fieldset class="form-fieldset">
    <legend>挂号信息</legend>
    <div class="form-group">
        <label for="department_id_to_register">选择挂号科室 <span class="required">*</span></label>
        <select id="department_id_to_register" name="department_id_to_register" required>
            <option value="">-- 请选择科室 --</option>
            <?php /* 科室选项将由JS动态填充 */ ?>
        </select>
    </div>
</fieldset>