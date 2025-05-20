<?php
// 文件路径: app/views/receptionist/register_view.php
// 描述: 挂号收费主界面 (版本8 - 调整输入框布局)

$form_input = $_SESSION['form_input_data'] ?? []; 

$patient_data_from_session = $_SESSION['searched_patient_data'] ?? null; // 从会话获取查询到的患者数据
$id_card_to_autofill_from_session = $_SESSION['id_card_to_autofill_on_new'] ?? null; // 从会话获取用于自动填充的身份证号

$patient_id_val = $patient_data_from_session['id'] ?? ($form_input['patient_id'] ?? '');

// 优先使用表单回填的身份证号，其次是查询到的患者身份证号，再次是自动填充的身份证号
$id_card_val = $form_input['id_card_number'] ?? ($patient_data_from_session['id_card_number'] ?? ($id_card_to_autofill_from_session ?? ''));
// 查询框的值优先来自GET参数（如果通过GET刷新），其次是表单回填，再次是自动填充
$id_card_search_val = $_GET['id_card_number_search'] ?? ($form_input['id_card_number_search'] ?? ($id_card_to_autofill_from_session ?? ''));


$name_val = $patient_data_from_session['name'] ?? ($form_input['name'] ?? '');
$age_val = $patient_data_from_session['age'] ?? ($form_input['age'] ?? '');
$gender_val = $patient_data_from_session['gender'] ?? ($form_input['gender'] ?? '');
$address_val = $patient_data_from_session['address'] ?? ($form_input['address'] ?? '');
$marital_status_val = $patient_data_from_session['marital_status'] ?? ($form_input['marital_status'] ?? '');
$phone_number_val = $patient_data_from_session['phone_number'] ?? ($form_input['phone_number'] ?? '');
$occupation_val = $patient_data_from_session['occupation'] ?? ($form_input['occupation'] ?? '');
$work_unit_val = $patient_data_from_session['work_unit'] ?? ($form_input['work_unit'] ?? '');

$selected_department_id = $form_input['department_id_to_register'] ?? null;

$gender_options = ['male' => '男', 'female' => '女', 'other' => '其他'];
$marital_status_options = ['single' => '未婚', 'married' => '已婚', 'divorced' => '离异', 'widowed' => '丧偶', 'unknown' => '未知'];

$is_id_card_valid_for_lock = (!empty($id_card_val) && strlen($id_card_val) == 18);

// $departments 变量应该由控制器传递
$departments = $departments ?? []; 
// $search_message 变量应该由控制器传递
$search_message = $search_message ?? null; 
// $appointment_success_message 等消息变量也应该由控制器传递
$appointment_success_message = $appointment_success_message ?? null;
$appointment_error_message = $appointment_error_message ?? null;
$appointment_for_payment_confirmation = $appointment_for_payment_confirmation ?? null;


?>
<div class="reception-content">
    <h2><?php echo htmlspecialchars($page_title ?? '患者挂号登记'); ?></h2>

    <fieldset class="form-fieldset">
        <legend>患者查询 (通过身份证号)</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_search_patient_action" method="POST" class="form-inline search-patient-form">
            <div class="form-group">
                <label for="id_card_number_search">身份证号:</label>
                <input type="text" id="id_card_number_search" name="id_card_number_search" value="<?php echo htmlspecialchars($id_card_search_val); ?>" placeholder="输入18位身份证号查询">
            </div>
            <button type="submit" class="btn btn-info btn-sm">查询患者</button>
        </form>
        <?php if (isset($search_message)): ?>
            <div class="message <?php echo $search_message['type'] === 'error' ? 'error-message' : ($search_message['type'] === 'success' ? 'success-message' : 'info-message'); ?>" style="margin-top:10px;">
                <?php echo htmlspecialchars($search_message['text']); ?>
            </div>
        <?php endif; ?>
    </fieldset>

    <?php if (isset($appointment_success_message)): ?>
        <div class="message success-message"><?php echo $appointment_success_message; ?></div>
    <?php endif; ?>
    <?php if (isset($appointment_error_message)): ?>
        <div class="message error-message"><?php echo $appointment_error_message; ?></div>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_registration_action" method="POST" class="form-styled patient-registration-form">
        <input type="hidden" name="patient_id" value="<?php echo htmlspecialchars($patient_id_val); ?>">

        <fieldset class="form-fieldset">
            <legend><?php echo $patient_id_val ? '患者信息 (已查到记录，请核对)' : '新患者信息登记'; ?></legend>
            <div class="form-grid-reception">
                <div class="form-group">
                    <label for="id_card_number">身份证号</label>
                    <input type="text" id="id_card_number" name="id_card_number" value="<?php echo htmlspecialchars($id_card_val); ?>" maxlength="18" placeholder="输入18位身份证号">
                </div>
                <div class="form-group">
                    <label for="name">姓名 <span class="required">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo htmlspecialchars($name_val); ?>" required>
                </div>
                <div class="form-group">
                    <label for="age">年龄 <span class="required">*</span></label>
                    <input type="number" id="age" name="age" value="<?php echo htmlspecialchars($age_val); ?>" required min="0" max="150" <?php echo $is_id_card_valid_for_lock ? 'readonly' : ''; ?>>
                </div>
                <div class="form-group">
                    <label for="gender">性别 <span class="required">*</span></label>
                    <select id="gender" name="gender" required <?php echo $is_id_card_valid_for_lock ? 'disabled' : ''; ?>>
                        <option value="">--选择--</option>
                        <?php foreach($gender_options as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($gender_val === $key) ? 'selected' : ''; ?>><?php echo $value; ?></option>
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
                         <?php foreach($marital_status_options as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($marital_status_val === $key) ? 'selected' : ''; ?>><?php echo $value; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group form-group-full-width-reception">
                    <label for="address">联系地址</label>
                    <input type="text" id="address" name="address" value="<?php echo htmlspecialchars($address_val); ?>">
                </div>
                <div class="form-group">
                    <label for="occupation">职业</label>
                    <input type="text" id="occupation" name="occupation" value="<?php echo htmlspecialchars($occupation_val); ?>">
                </div>
                <div class="form-group">
                    <label for="work_unit">工作单位</label>
                    <input type="text" id="work_unit" name="work_unit" value="<?php echo htmlspecialchars($work_unit_val); ?>">
                </div>
            </div>
        </fieldset>

        <fieldset class="form-fieldset">
            <legend>挂号信息</legend>
            <div class="form-group">
                <label for="department_id_to_register">选择挂号科室 <span class="required">*</span></label>
                <select id="department_id_to_register" name="department_id_to_register" required>
                    <option value="">-- 请选择科室 --</option>
                    <?php if (!empty($departments)): ?>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept['id']); ?>" <?php echo ($selected_department_id == $dept['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="" disabled>暂无可用科室</option>
                    <?php endif; ?>
                </select>
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn btn-success btn-lg">登记并挂号 (等待缴费)</button>
        </div>
    </form>

    <?php if (isset($appointment_for_payment_confirmation) && !empty($appointment_for_payment_confirmation['appointment_id'])): ?>
    <fieldset class="form-fieldset payment-confirmation-section">
        <legend>挂号费缴费确认</legend>
        <p>患者 <strong><?php echo htmlspecialchars($appointment_for_payment_confirmation['patient_name']); ?></strong> 
           (门诊号: <strong><?php echo htmlspecialchars($appointment_for_payment_confirmation['outpatient_id']); ?></strong>) 
           已提交挂号，状态：等待缴费。</p>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_confirm_payment_action" method="POST" class="form-inline">
            <input type="hidden" name="appointment_id_for_payment" value="<?php echo htmlspecialchars($appointment_for_payment_confirmation['appointment_id']); ?>">
            <button type="submit" class="btn btn-primary">确认挂号费已缴</button>
        </form>
    </fieldset>
    <?php endif; ?>

</div>

<style>
    .reception-content h2 { margin-bottom: 20px; }
    .form-fieldset { border: 1px solid var(--border-color-light); padding: 15px 20px; margin-bottom: 25px; border-radius: 5px; }
    .form-fieldset legend { font-weight: bold; color: var(--text-color-primary); padding: 0 10px; font-size: 1.1em; }
    
    .form-inline.search-patient-form { 
        display: flex; 
        align-items: flex-end; 
        gap: 10px; 
        flex-wrap: wrap;
    }
    .form-inline.search-patient-form .form-group { 
        margin-bottom: 0; 
        flex-grow: 1; 
    }
    .form-inline.search-patient-form input[type="text"] { 
        min-width: 200px; 
        max-width: 300px; 
    }
    .form-inline.search-patient-form button { 
        flex-shrink: 0; 
    }

    /* 挂号登记表单的网格布局 */
    .form-styled.patient-registration-form .form-grid-reception {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); /* 调整最小宽度，允许更多列 */
        gap: 10px 15px; /* 调整间隙 */
    }
    .form-styled.patient-registration-form .form-group-full-width-reception {
        grid-column: 1 / -1; 
    }
    /* 确保挂号登记表单中的所有输入框和下拉框有合适的默认宽度，但允许被网格单元限制 */
    .form-styled.patient-registration-form .form-grid-reception .form-group input,
    .form-styled.patient-registration-form .form-grid-reception .form-group select {
        width: 100%; /* 占满其网格单元 */
        max-width: 100%; /* 防止溢出其单元格 */
        /* 移除之前可能存在的固定 max-width，让网格控制 */
    }


    .form-actions { text-align: center; margin-top: 20px; }
    .btn-lg { padding: 12px 25px; font-size: 1.1em; }

    .payment-confirmation-section { margin-top: 30px; background-color: var(--bg-color-table-row-even); }
    .payment-confirmation-section p { margin-bottom: 15px; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const idCardInput = document.getElementById('id_card_number');
    const ageInput = document.getElementById('age');
    const genderSelect = document.getElementById('gender');
    const idCardSearchInput = document.getElementById('id_card_number_search');
    const registrationForm = document.querySelector('.patient-registration-form');

    function calculateAgeAndSetGender(idCardValue) {
        if (idCardValue && idCardValue.length === 18) {
            try {
                const year = parseInt(idCardValue.substring(6, 10));
                const month = parseInt(idCardValue.substring(10, 12));
                const day = parseInt(idCardValue.substring(12, 14));
                const birthDate = new Date(year, month - 1, day);
                if (isNaN(birthDate.getTime()) || birthDate.getFullYear() !== year || birthDate.getMonth() !== month - 1 || birthDate.getDate() !== day) {
                    ageInput.readOnly = false; genderSelect.disabled = false; return;
                }
                const today = new Date(); let age = today.getFullYear() - birthDate.getFullYear();
                const monthDiff = today.getMonth() - birthDate.getMonth();
                if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) { age--; }
                ageInput.value = age >= 0 ? age : 0; ageInput.readOnly = true;
                const genderCode = parseInt(idCardValue.substring(16, 17));
                if (!isNaN(genderCode)) {
                    genderSelect.value = (genderCode % 2 !== 0) ? 'male' : 'female';
                    genderSelect.disabled = true; 
                } else { genderSelect.disabled = false; }
            } catch (e) { console.error("Error parsing ID card:", e); ageInput.readOnly = false; genderSelect.disabled = false; }
        } else { ageInput.readOnly = false; genderSelect.disabled = false; }
    }

    if (idCardInput && ageInput && genderSelect) {
        idCardInput.addEventListener('input', function() { calculateAgeAndSetGender(this.value); });
        idCardInput.addEventListener('change', function() { calculateAgeAndSetGender(this.value); });
        if (idCardInput.value) { calculateAgeAndSetGender(idCardInput.value); }
    }
    if (idCardSearchInput && idCardInput) {
        idCardSearchInput.addEventListener('change', function() {
            if (idCardInput.value === '' || idCardInput.value !== this.value) {
                 idCardInput.value = this.value; calculateAgeAndSetGender(this.value);
            }
        });
        // 页面加载时，如果查询框有值（例如来自 $id_card_search_val），也尝试同步一次
        if (idCardSearchInput.value && (idCardInput.value === '' || idCardInput.value !== idCardSearchInput.value)) {
            idCardInput.value = idCardSearchInput.value;
            calculateAgeAndSetGender(idCardSearchInput.value);
        }
    }
    if (registrationForm) {
        registrationForm.addEventListener('submit', function(event) {
            if (genderSelect && genderSelect.disabled) { genderSelect.disabled = false; }
            if (ageInput && (parseInt(ageInput.value) < 0 || parseInt(ageInput.value) > 150)) {
                alert('请输入有效的年龄 (0-150)。'); event.preventDefault();
                // 如果因为年龄验证失败而阻止提交，并且性别选择框之前被临时启用了，
                // 最好在这里把它重新禁用，以保持UI一致性。
                // 但由于页面可能会重新加载（如果后端验证也失败），
                // 依赖页面加载时的JS重新设置disabled状态通常是可行的。
                // 为保险起见，可以添加一个标记来在错误时重新禁用。
                // genderSelect.setAttribute('data-reenable-on-error', 'true'); // 示例标记
                if (idCardInput.value && idCardInput.value.length === 18) { // 如果身份证有效，重新禁用性别
                    genderSelect.disabled = true;
                }
                return;
            }
        });
    }
});
</script>
