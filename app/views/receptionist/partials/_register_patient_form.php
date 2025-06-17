<?php // ===================================================================== ?>
<?php // 文件: app/views/receptionist/partials/_register_patient_form.php ?>
<?php // ===================================================================== ?>

<?php
// 此处逻辑为了给表单字段赋初值，逻辑与原始文件完全一致
$patient_id_val = ''; $patient_uid_val = ''; $id_card_val = ''; $name_val = ''; $date_of_birth_val = ''; 
$age_display_val = ''; $gender_val = ''; $ethnicity_val = ''; $fee_category_val = ''; $address_val = ''; 
$marital_status_val = ''; $phone_number_val = ''; $occupation_val = ''; $work_unit_val = '';

if ($patient_data) {
    $patient_id_val = $patient_data['id'] ?? '';
    // ... 其他字段赋值 ...
    $id_card_val = $patient_data['id_card_number'] ?? '';
    $name_val = $patient_data['name'] ?? '';
    $date_of_birth_val = $patient_data['date_of_birth'] ?? '';
    $gender_val = $patient_data['gender'] ?? '';
    $ethnicity_val = $patient_data['ethnicity'] ?? '';
    $fee_category_val = $patient_data['fee_category'] ?? '';
    $address_val = $patient_data['address'] ?? '';
    $marital_status_val = $patient_data['marital_status'] ?? '';
    $phone_number_val = $patient_data['phone_number'] ?? '';
    $occupation_val = $patient_data['occupation'] ?? '';
    $work_unit_val = $patient_data['work_unit'] ?? '';
    $patient_uid_val = $patient_data['patient_uid'] ?? '';
} elseif (!empty($form_input)) {
    // ... 其他字段赋值 ...
    $id_card_val = $form_input['id_card_number'] ?? '';
    $name_val = $form_input['name'] ?? '';
} elseif ($id_card_autofill) {
    $id_card_val = $id_card_autofill;
}
?>

<input type="hidden" name="patient_id" value="<?php echo htmlspecialchars($patient_id_val); ?>">
<fieldset class="form-fieldset">
    <legend><?php echo $patient_id_val ? '患者信息 (已查到记录，请核对)' : '新患者信息登记'; ?></legend>
    <?php if ($patient_id_val && $patient_uid_val): ?>
        <p style="font-weight: bold; color: var(--link-color);">患者唯一ID: <?php echo htmlspecialchars($patient_uid_val); ?></p>
    <?php endif; ?>
    <div class="form-grid-reception">
        <div class="form-group">
            <label for="id_card_number">身份证号 <span id="id_card_required_indicator" class="required" style="display:none;">*</span></label>
            <input type="text" id="id_card_number" name="id_card_number" value="<?php echo htmlspecialchars($id_card_val); ?>" maxlength="18" placeholder="输入18位身份证号">
            <small id="id_card_validation_msg" class="validation-message"></small>
            <small id="id_card_helper_text" style="display:none; color: #6c757d;">门诊科室挂号需填写有效身份证号。</small>
        </div>
        <div class="form-group">
            <label for="name">姓名 <span class="required">*</span></label>
            <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($name_val); ?>" required>
        </div>
        <div class="form-group">
            <label for="date_of_birth">出生日期 <span class="required">*</span></label>
            <div class="dob-age-group">
                <input type="date" id="date_of_birth" name="date_of_birth" value="<?php echo htmlspecialchars($date_of_birth_val); ?>" required class="form-control">
                <input type="text" id="age_display" name="age_display" value="<?php echo htmlspecialchars($age_display_val); ?>" readonly placeholder="年龄" class="form-control form-control-age-display">
            </div>
        </div>
        <div class="form-group">
            <label for="gender">性别 <span class="required">*</span></label>
            <select id="gender" name="gender" required>
                <option value="">--选择--</option>
                <?php foreach($gender_options as $key => $value): ?>
                    <option value="<?php echo $key; ?>" <?php echo ($gender_val === $key) ? 'selected' : ''; ?>><?php echo $value; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="ethnicity">民族</label>
            <select id="ethnicity" name="ethnicity" class="form-control">
                <option value="">--请选择民族--</option>
                <?php foreach ($ethnicities as $item): ?>
                    <option value="<?php echo htmlspecialchars($item); ?>" <?php echo ($ethnicity_val === $item) ? 'selected' : ''; ?>><?php echo htmlspecialchars($item); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="fee_category">费用类别 <span class="required">*</span></label> 
            <select id="fee_category" name="fee_category" class="form-control" required>
                <?php foreach ($fee_categories as $item): ?>
                    <option value="<?php echo htmlspecialchars($item); ?>" <?php echo ($fee_category_val === $item) ? 'selected' : ''; ?>><?php echo htmlspecialchars($item); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="phone_number">手机号码</label>
            <input type="tel" id="phone_number" name="phone_number" value="<?php echo htmlspecialchars($phone_number_val); ?>" placeholder="输入手机号码">
        </div>
         <div class="form-group">
            <label for="marital_status">婚姻状况</label>
            <select id="marital_status" name="marital_status">
                <option value="">--选择--</option>
                 <?php foreach($marital_statuses_options as $key => $value): ?>
                    <option value="<?php echo $key; ?>" <?php echo ($marital_status_val === $key) ? 'selected' : ''; ?>><?php echo $value; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="occupation">职业</label>
            <select id="occupation" name="occupation" class="form-control">
                <option value="">--请选择职业 (可选)--</option>
                <?php foreach ($occupations as $item): ?>
                    <option value="<?php echo htmlspecialchars($item); ?>" <?php echo ($occupation_val === $item) ? 'selected' : ''; ?>><?php echo htmlspecialchars($item); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="work_unit">工作单位</label>
            <input type="text" id="work_unit" name="work_unit" value="<?php echo htmlspecialchars($work_unit_val); ?>">
        </div>
        <div class="form-group form-group-full-width-reception">
            <label for="address">联系地址</label>
            <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($address_val); ?>">
        </div>
    </div>
</fieldset>