<?php
// 文件路径: app/views/receptionist/register_view.php
// 描述: 挂号收费主界面 (版本17 - 完整代码，包含所有字段和逻辑)

// 从会话中获取可能由控制器设置的数据
$form_input_from_session = $_SESSION['form_input_data'] ?? []; 
$patient_data_from_search = $_SESSION['searched_patient_data'] ?? null;
$id_card_to_autofill_from_session = $_SESSION['id_card_to_autofill_on_new'] ?? null;
$search_message_from_session = $_SESSION['patient_search_message'] ?? null;
$appointment_success_message_from_session = $_SESSION['appointment_success_message'] ?? null;
$appointment_error_message_from_session = $_SESSION['appointment_error_message'] ?? null;
$appointment_for_payment_confirmation_from_session = $_SESSION['appointment_for_payment_confirmation'] ?? null;

// 初始化表单字段的变量
$patient_id_val = '';
$patient_uid_val = ''; // 新增，用于显示已存在患者的UID
$id_card_val = ''; 
$name_val = '';
$age_val = '';
$gender_val = '';
$ethnicity_val = ''; 
$fee_category_val = ''; 
$address_val = '';
$marital_status_val = '';
$phone_number_val = '';
$occupation_val = ''; 
$work_unit_val = '';
$id_card_search_val = ''; 
$selected_department_id = null;

// 填充逻辑
if ($patient_data_from_search) {
    $patient_id_val = $patient_data_from_search['id'] ?? '';
    $patient_uid_val = $patient_data_from_search['patient_uid'] ?? ''; // 获取患者UID
    $id_card_val = $patient_data_from_search['id_card_number'] ?? '';
    $name_val = $patient_data_from_search['name'] ?? '';
    $age_val = $patient_data_from_search['age'] ?? '';
    $gender_val = $patient_data_from_search['gender'] ?? '';
    $ethnicity_val = $patient_data_from_search['ethnicity'] ?? ''; 
    $fee_category_val = $patient_data_from_search['fee_category'] ?? ''; 
    $address_val = $patient_data_from_search['address'] ?? '';
    $marital_status_val = $patient_data_from_search['marital_status'] ?? '';
    $phone_number_val = $patient_data_from_search['phone_number'] ?? '';
    $occupation_val = $patient_data_from_search['occupation'] ?? ''; 
    $work_unit_val = $patient_data_from_search['work_unit'] ?? '';
    $id_card_search_val = $patient_data_from_search['id_card_number'] ?? ''; 
    $selected_department_id = null; 
} elseif (!empty($form_input_from_session)) { 
    $patient_id_val = $form_input_from_session['patient_id'] ?? ''; 
    // 注意：表单回填时不应回填 patient_uid，因为它不是用户输入的
    $id_card_val = $form_input_from_session['id_card_number'] ?? '';
    $name_val = $form_input_from_session['name'] ?? '';
    $age_val = $form_input_from_session['age'] ?? '';
    $gender_val = $form_input_from_session['gender'] ?? '';
    $ethnicity_val = $form_input_from_session['ethnicity'] ?? ''; 
    $fee_category_val = $form_input_from_session['fee_category'] ?? ''; 
    $address_val = $form_input_from_session['address'] ?? '';
    $marital_status_val = $form_input_from_session['marital_status'] ?? '';
    $phone_number_val = $form_input_from_session['phone_number'] ?? '';
    $occupation_val = $form_input_from_session['occupation'] ?? ''; 
    $work_unit_val = $form_input_from_session['work_unit'] ?? '';
    $id_card_search_val = $form_input_from_session['id_card_number_search'] ?? $id_card_val; 
    $selected_department_id = $form_input_from_session['department_id_to_register'] ?? null;
} elseif ($id_card_to_autofill_from_session) { 
    $id_card_val = $id_card_to_autofill_from_session;
    $id_card_search_val = $id_card_to_autofill_from_session; 
} else {
    $id_card_search_val = $_GET['id_card_number_search'] ?? '';
}

unset($_SESSION['form_input_data'], $_SESSION['searched_patient_data'], $_SESSION['id_card_to_autofill_on_new']);

$departments = $departments ?? []; 
$ethnicities = $ethnicities ?? [];
$occupations = $occupations ?? [];
$marital_statuses_options = $marital_statuses_options ?? [];
$gender_options = $gender_options ?? [];
$fee_categories = $fee_categories ?? []; 

$is_id_card_valid_for_lock = (!empty($id_card_val) && strlen($id_card_val) == 18);
$page_title = $page_title ?? '患者挂号登记'; 

$js_departments_data = [];
if (!empty($departments)) {
    foreach ($departments as $dept) {
        $js_departments_data[$dept['id']] = ['type' => $dept['type'] ?? 'outpatient', 'name' => $dept['name']];
    }
}
?>
<div class="reception-content">
    <h2><?php echo htmlspecialchars($page_title); ?></h2>

    <fieldset class="form-fieldset">
        <legend>患者查询 (通过身份证号)</legend>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_search_patient_action" method="POST" class="form-inline search-patient-form">
            <div class="form-group">
                <label for="id_card_number_search">身份证号:</label>
                <input type="text" id="id_card_number_search" name="id_card_number_search" value="<?php echo htmlspecialchars($id_card_search_val); ?>" placeholder="输入18位身份证号查询">
            </div>
            <button type="submit" class="btn btn-info btn-sm">查询患者</button>
        </form>
        <?php if (isset($search_message_from_session)): ?>
            <div class="message <?php echo $search_message_from_session['type'] === 'error' ? 'error-message' : ($search_message_from_session['type'] === 'success' ? 'success-message' : 'info-message'); ?>" style="margin-top:10px;">
                <?php echo htmlspecialchars($search_message_from_session['text']); ?>
            </div>
            <?php unset($_SESSION['patient_search_message']); ?>
        <?php endif; ?>
    </fieldset>

    <?php if (isset($appointment_success_message_from_session)): ?>
        <div class="message success-message"><?php echo $appointment_success_message_from_session; ?></div>
        <?php unset($_SESSION['appointment_success_message']); ?>
    <?php endif; ?>
    <?php if (isset($appointment_error_message_from_session)): ?>
        <div class="message error-message"><?php echo htmlspecialchars($appointment_error_message_from_session); ?></div>
        <?php unset($_SESSION['appointment_error_message']); ?>
    <?php endif; ?>

    <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_process_registration_action" method="POST" class="form-styled patient-registration-form" id="patientRegistrationForm">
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
                    <small id="id_card_helper_text" style="display:none; color: #6c757d;">门诊科室挂号需填写身份证号。</small>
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
                    <label for="ethnicity">民族</label>
                    <select id="ethnicity" name="ethnicity" class="form-control">
                        <option value="">--请选择民族--</option>
                        <?php if (!empty($ethnicities)): ?>
                            <?php foreach ($ethnicities as $ethnicity_item): ?>
                                <option value="<?php echo htmlspecialchars($ethnicity_item); ?>" <?php echo ($ethnicity_val === $ethnicity_item) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($ethnicity_item); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="fee_category">费用类别 <span class="required">*</span></label> 
                    <select id="fee_category" name="fee_category" class="form-control" required>
                        <option value="">--请选择费用类别--</option>
                        <?php if (!empty($fee_categories)): ?>
                            <?php foreach ($fee_categories as $category_item): ?>
                                <option value="<?php echo htmlspecialchars($category_item); ?>" <?php echo ($fee_category_val === $category_item) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category_item); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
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
                         <?php if (!empty($occupations)): ?>
                            <?php foreach ($occupations as $occupation_item): ?>
                                <option value="<?php echo htmlspecialchars($occupation_item); ?>" <?php echo ($occupation_val === $occupation_item) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($occupation_item); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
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

        <fieldset class="form-fieldset">
            <legend>挂号信息</legend>
            <div class="form-group">
                <label for="department_id_to_register">选择挂号科室 <span class="required">*</span></label>
                <select id="department_id_to_register" name="department_id_to_register" required>
                    <option value="">-- 请选择科室 --</option>
                    <?php if (!empty($departments)): ?>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?php echo htmlspecialchars($dept['id']); ?>" 
                                    data-dept-type="<?php echo htmlspecialchars($dept['type'] ?? 'outpatient'); ?>"
                                    <?php echo ($selected_department_id == $dept['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($dept['name']); ?> (<?php echo ($dept['type'] === 'emergency' ? '急诊' : '门诊'); ?>)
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

    <?php if (isset($appointment_for_payment_confirmation_from_session) && !empty($appointment_for_payment_confirmation_from_session['appointment_id'])): ?>
    <fieldset class="form-fieldset payment-confirmation-section">
        <legend>挂号费缴费确认</legend>
        <p>患者 <strong><?php echo htmlspecialchars($appointment_for_payment_confirmation_from_session['patient_name']); ?></strong> 
           <?php if (!empty($appointment_for_payment_confirmation_from_session['patient_uid'])): ?>
               (患者ID: <strong><?php echo htmlspecialchars($appointment_for_payment_confirmation_from_session['patient_uid']); ?></strong>)
           <?php endif; ?>
           (门诊号: <strong><?php echo htmlspecialchars($appointment_for_payment_confirmation_from_session['outpatient_id']); ?></strong>) 
           已提交挂号，状态：等待缴费。
        </p>
        <form action="<?php echo APP_BASE_URL; ?>index.php?page=reception_confirm_payment_action" method="POST" class="form-inline">
            <input type="hidden" name="appointment_id_for_payment" value="<?php echo htmlspecialchars($appointment_for_payment_confirmation_from_session['appointment_id']); ?>">
            <button type="submit" class="btn btn-primary">确认挂号费已缴</button>
        </form>
        <?php unset($_SESSION['appointment_for_payment_confirmation']); ?>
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

    .form-styled.patient-registration-form .form-grid-reception {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); 
        gap: 10px 15px; 
    }
    .form-styled.patient-registration-form .form-group-full-width-reception {
        grid-column: 1 / -1; 
    }
    .form-styled.patient-registration-form .form-grid-reception .form-group input,
    .form-styled.patient-registration-form .form-grid-reception .form-group select {
        width: 100%; 
        max-width: 100%; 
    }

    .form-actions { text-align: center; margin-top: 20px; }
    .btn-lg { padding: 12px 25px; font-size: 1.1em; }

    .payment-confirmation-section { margin-top: 30px; background-color: var(--bg-color-table-row-even); }
    .payment-confirmation-section p { margin-bottom: 15px; }
</style>

<script>
    const departmentsDataForJs = <?php echo json_encode($js_departments_data); ?>;

document.addEventListener('DOMContentLoaded', function() {
    const idCardInput = document.getElementById('id_card_number'); 
    const ageInput = document.getElementById('age');
    const genderSelect = document.getElementById('gender');
    // const idCardSearchInput = document.getElementById('id_card_number_search'); // 这行在之前的版本中，但当前未直接使用
    const registrationForm = document.getElementById('patientRegistrationForm'); 
    const departmentSelect = document.getElementById('department_id_to_register');
    const idCardRequiredIndicator = document.getElementById('id_card_required_indicator');
    const idCardHelperText = document.getElementById('id_card_helper_text');

    function calculateAgeAndSetGender(idCardValue) {
        if (idCardValue && idCardValue.length === 18) {
            try {
                const year = parseInt(idCardValue.substring(6, 10));
                const month = parseInt(idCardValue.substring(10, 12));
                const day = parseInt(idCardValue.substring(12, 14));
                const birthDate = new Date(year, month - 1, day);
                if (isNaN(birthDate.getTime()) || birthDate.getFullYear() !== year || birthDate.getMonth() !== month - 1 || birthDate.getDate() !== day) {
                    if(ageInput) ageInput.readOnly = false; 
                    if(genderSelect) genderSelect.disabled = false; 
                    return;
                }
                const today = new Date(); let age = today.getFullYear() - birthDate.getFullYear();
                const monthDiff = today.getMonth() - birthDate.getMonth();
                if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) { age--; }
                if(ageInput) { ageInput.value = age >= 0 ? age : 0; ageInput.readOnly = true; }
                
                const genderCode = parseInt(idCardValue.substring(16, 17));
                if (genderSelect && !isNaN(genderCode)) {
                    genderSelect.value = (genderCode % 2 !== 0) ? 'male' : 'female';
                    genderSelect.disabled = true; 
                } else if(genderSelect) { genderSelect.disabled = false; }
            } catch (e) { 
                console.error("Error parsing ID card:", e); 
                if(ageInput) ageInput.readOnly = false; 
                if(genderSelect) genderSelect.disabled = false; 
            }
        } else { 
            if(ageInput) ageInput.readOnly = false; 
            if(genderSelect) genderSelect.disabled = false; 
        }
    }

    if (idCardInput) { // 确保元素存在
        idCardInput.addEventListener('input', function() { calculateAgeAndSetGender(this.value); });
        idCardInput.addEventListener('change', function() { calculateAgeAndSetGender(this.value); });
        if (idCardInput.value) { 
            calculateAgeAndSetGender(idCardInput.value);
        }
    }
    
    function updateIdCardRequirement() {
        if (!departmentSelect || !idCardInput || !idCardRequiredIndicator || !idCardHelperText) return;
        
        const selectedOption = departmentSelect.options[departmentSelect.selectedIndex];
        const departmentType = selectedOption ? selectedOption.dataset.deptType : null;

        if (departmentType === 'outpatient') {
            idCardInput.setAttribute('required', 'required');
            idCardRequiredIndicator.style.display = 'inline';
            idCardHelperText.style.display = 'block';
        } else {
            idCardInput.removeAttribute('required');
            idCardRequiredIndicator.style.display = 'none';
            idCardHelperText.style.display = 'none';
        }
    }

    if (departmentSelect) {
        departmentSelect.addEventListener('change', updateIdCardRequirement);
        updateIdCardRequirement(); 
    }

    if (registrationForm) {
        registrationForm.addEventListener('submit', function(event) {
            if (genderSelect && genderSelect.disabled) { genderSelect.disabled = false; }
            if (ageInput && (parseInt(ageInput.value) < 0 || parseInt(ageInput.value) > 150)) {
                alert('请输入有效的年龄 (0-150)。'); event.preventDefault();
                if (idCardInput && idCardInput.value && idCardInput.value.length === 18) { 
                    if(genderSelect) genderSelect.disabled = true;
                }
                return;
            }
            if (departmentSelect && idCardInput) { // 确保元素存在
                const selectedOption = departmentSelect.options[departmentSelect.selectedIndex];
                const departmentType = selectedOption ? selectedOption.dataset.deptType : null;
                if (departmentType === 'outpatient' && idCardInput.value.trim() === '') {
                     alert('挂号门诊科室，患者身份证号码为必填项。');
                     idCardInput.focus();
                     event.preventDefault();
                     return;
                }
            }
        });
    }
});
</script>
