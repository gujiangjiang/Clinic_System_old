<?php
// 文件路径: app/views/receptionist/register_view.php
// 描述: 挂号收费主界面 (版本26 - 调试自动打印循环问题)

// 确保会话已启动 (通常在 index.php 或 config/app.php 中处理)
// if (session_status() === PHP_SESSION_NONE) { session_start(); } // 如果没有全局启动，则需要


$auto_print_receipt_id_for_js = $_SESSION['auto_print_receipt_id'] ?? null; // 用于传递给JS

if (isset($_SESSION['auto_print_receipt_id'])) {
    unset($_SESSION['auto_print_receipt_id']);
    // 可以在这里再次检查unset是否成功，但这通常是即时的
    // error_log("register_view.php: PHP - Session auto_print_receipt_id AFTER unset: " . ($_SESSION['auto_print_receipt_id'] ?? 'SUCCESSFULLY UNSET OR NOT PRESENT'));
} else {
    error_log("register_view.php: PHP - auto_print_receipt_id was NOT SET in session on this page load.");
}

// 从会话中获取可能由控制器设置的数据
$form_input_from_session = $_SESSION['form_input_data'] ?? []; 
$patient_data_from_search = $_SESSION['searched_patient_data'] ?? null;
$id_card_to_autofill_from_session = $_SESSION['id_card_to_autofill_on_new'] ?? null;
$search_message_from_session = $_SESSION['patient_search_message'] ?? null;
$appointment_success_message_from_session = $_SESSION['appointment_success_message'] ?? null;
$appointment_error_message_from_session = $_SESSION['appointment_error_message'] ?? null;
$appointment_for_payment_confirmation_from_session = $_SESSION['appointment_for_payment_confirmation'] ?? null;

// 初始化表单字段的变量
$patient_id_val = ''; $patient_uid_val = ''; $id_card_val = ''; $name_val = ''; $date_of_birth_val = ''; 
$age_display_val = ''; $gender_val = ''; $ethnicity_val = ''; $fee_category_val = ''; $address_val = ''; 
$marital_status_val = ''; $phone_number_val = ''; $occupation_val = ''; $work_unit_val = ''; 
$id_card_search_val = ''; $selected_department_id = null;

// 填充逻辑 (与v23版本相同)
if ($patient_data_from_search) {
    $patient_id_val = $patient_data_from_search['id'] ?? '';
    $patient_uid_val = $patient_data_from_search['patient_uid'] ?? ''; 
    $id_card_val = $patient_data_from_search['id_card_number'] ?? '';
    $name_val = $patient_data_from_search['name'] ?? '';
    $date_of_birth_val = $patient_data_from_search['date_of_birth'] ?? ''; 
    $gender_val = $patient_data_from_search['gender'] ?? '';
    $ethnicity_val = $patient_data_from_search['ethnicity'] ?? ''; 
    $fee_category_val = $patient_data_from_search['fee_category'] ?? ''; 
    $address_val = $patient_data_from_search['address'] ?? '';
    $marital_status_val = $patient_data_from_search['marital_status'] ?? '';
    $phone_number_val = $patient_data_from_search['phone_number'] ?? '';
    $occupation_val = $patient_data_from_search['occupation'] ?? ''; 
    $work_unit_val = $patient_data_from_search['work_unit'] ?? '';
    $id_card_search_val = $patient_data_from_search['id_card_number'] ?? ''; 
} elseif (!empty($form_input_from_session)) { 
    $patient_id_val = $form_input_from_session['patient_id'] ?? ''; 
    $id_card_val = $form_input_from_session['id_card_number'] ?? '';
    $name_val = $form_input_from_session['name'] ?? '';
    $date_of_birth_val = $form_input_from_session['date_of_birth'] ?? ''; 
    $age_display_val = $form_input_from_session['age_display'] ?? ''; 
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

// 清除一次性的表单回填和搜索相关会话数据
unset($_SESSION['form_input_data']);
// searched_patient_data 和 id_card_to_autofill_on_new 应该在它们被使用后（即上述填充逻辑后）清除
if ($patient_data_from_search) unset($_SESSION['searched_patient_data']);
if ($id_card_to_autofill_from_session) unset($_SESSION['id_card_to_autofill_on_new']);


$departments_from_php = $departments ?? []; 
$ethnicities = $ethnicities ?? [];
$occupations = $occupations ?? [];
$marital_statuses_options = $marital_statuses_options ?? [];
$gender_options = $gender_options ?? [];
$fee_categories_options = $fee_categories ?? []; 

$page_title = $page_title ?? '患者挂号登记'; 

$js_departments_data = [];
if (!empty($departments_from_php)) {
    foreach ($departments_from_php as $dept) {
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
            <?php unset($_SESSION['patient_search_message']); // 显示后立即清除 ?>
        <?php endif; ?>
    </fieldset>

    <?php if (isset($appointment_success_message_from_session)): ?>
        <div class="message success-message"><?php echo $appointment_success_message_from_session; // 成功消息可能包含HTML，所以不使用htmlspecialchars ?></div>
        <?php unset($_SESSION['appointment_success_message']); // 关键修复：显示后立即清除 ?>
    <?php endif; ?>
    <?php if (isset($appointment_error_message_from_session)): ?>
        <div class="message error-message"><?php echo htmlspecialchars($appointment_error_message_from_session); ?></div>
        <?php unset($_SESSION['appointment_error_message']); // 关键修复：显示后立即清除 ?>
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
                    <select id="gender" name="gender" required >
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
                        <?php if (!empty($fee_categories_options)): ?>
                            <?php foreach ($fee_categories_options as $category_item): ?>
                                <option value="<?php echo htmlspecialchars($category_item); ?>" <?php echo ($fee_category_val === $category_item) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($category_item); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                             <option value="">--无可用费用类别--</option>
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
                    <?php /* 科室选项将由JS动态填充 */ ?>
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
           <?php // 新增：显示就诊序号
           if (!empty($appointment_for_payment_confirmation_from_session['department_visit_sequence'])): ?>
               (本科室就诊序号: <strong><?php echo htmlspecialchars($appointment_for_payment_confirmation_from_session['department_visit_sequence']); ?></strong>)
           <?php endif; ?>
           已提交挂号，状态：等待缴费。
        </p>
        <p><strong>应缴挂号费: <?php echo isset($appointment_for_payment_confirmation_from_session['registration_fee']) ? number_format((float)$appointment_for_payment_confirmation_from_session['registration_fee'], 2) : 'N/A'; ?> 元</strong></p>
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
    .validation-message { font-size: 0.8em; display: block; margin-top: 0.25rem;} 
    .validation-message.error { color: red; } 
    .validation-message.success { color: green; }

    .dob-age-group { display: flex; gap: 10px; align-items: center; }
    .dob-age-group input[type="date"] { flex-grow: 1; }
    .dob-age-group input[type="text"].form-control-age-display {
        flex-grow: 0;
        width: 70px; /* 或合适的宽度 */
        text-align: center;
        background-color: var(--bg-color-input-disabled);
        color: var(--text-color-input-disabled);
        border-color: var(--border-color-input-disabled);
        cursor: default;
    }
</style>

<script>
    const allDepartmentsDataFromPhp = <?php echo json_encode($js_departments_data); ?>;
    const feeCategoriesFromPhp = <?php echo json_encode($fee_categories_options); ?>; 

    // 确保所有函数定义在最前面，或至少在它们被调用之前

    function isValidChineseIdCard(idCardNumber) {
        if (typeof idCardNumber !== 'string' || idCardNumber.length !== 18) return false;
        if (!/^\d{17}(\d|X|x)$/.test(idCardNumber)) return false;
        const factor = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2];
        const verifyCode = ['1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2'];
        let checksum = 0;
        for (let i = 0; i < 17; i++) {
            checksum += parseInt(idCardNumber[i]) * factor[i];
        }
        return verifyCode[checksum % 11] === idCardNumber[17].toUpperCase();
    }

    function getBirthDateFromId(idCard) {
        if (isValidChineseIdCard(idCard)) {
            const year = idCard.substring(6, 10);
            const month = idCard.substring(10, 12);
            const day = idCard.substring(12, 14);
            if (checkDateJs(year, month, day)) { 
                return `${year}-${month}-${day}`;
            }
        }
        return null;
    }
    
    function checkDateJs(year, month, day) {
        const d = new Date(year, month - 1, day);
        return d && (d.getMonth() + 1) == month && d.getDate() == day && d.getFullYear() == year;
    }

    function getGenderFromId(idCard) {
        if (isValidChineseIdCard(idCard)) {
            const genderCode = parseInt(idCard.substring(16, 17));
            return (genderCode % 2 !== 0) ? 'male' : 'female';
        }
        return null;
    }

    function calculateAgeFromDob(dobString) {
        if (!dobString || !/^\d{4}-\d{2}-\d{2}$/.test(dobString)) return '';
        try {
            const birthDate = new Date(dobString);
            const today = new Date();
            if (birthDate > today) return '未来日期';
            let age = today.getFullYear() - birthDate.getFullYear();
            const m = today.getMonth() - birthDate.getMonth();
            if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) {
                age--;
            }
            return age >= 0 ? age : '';
        } catch(e) { return ''; }
    }
    
    function updateAgeDisplay() {
        const dateOfBirthInput = document.getElementById('date_of_birth');
        const ageDisplayInput = document.getElementById('age_display');
        if (dateOfBirthInput && ageDisplayInput) {
            const dob = dateOfBirthInput.value;
            ageDisplayInput.value = dob ? `${calculateAgeFromDob(dob)} 岁` : '';
        }
    }

    function updateIdCardRequiredIndicator(departmentType, idCardIsEmptyOrInvalid) {
        const idCardInput = document.getElementById('id_card_number'); 
        const idCardRequiredIndicator = document.getElementById('id_card_required_indicator');
        const idCardHelperText = document.getElementById('id_card_helper_text');
        if (!idCardRequiredIndicator || !idCardHelperText || !idCardInput) return;
        
        if (departmentType === 'outpatient' && (idCardIsEmptyOrInvalid || idCardInput.value.trim() === '')) { 
            idCardInput.setAttribute('required', 'required');
            idCardRequiredIndicator.style.display = 'inline';
            idCardHelperText.style.display = 'block';
        } else if (departmentType === 'outpatient' && !idCardIsEmptyOrInvalid){ 
             idCardInput.setAttribute('required', 'required'); 
             idCardRequiredIndicator.style.display = 'inline';
             idCardHelperText.style.display = 'block';
        }
        else { 
            idCardInput.removeAttribute('required');
            idCardRequiredIndicator.style.display = 'none';
            idCardHelperText.style.display = 'none';
        }
    }

    function populateDepartmentOptions(idCardIsEmptyOrInvalid) {
        const departmentSelect = document.getElementById('department_id_to_register');
        if (!departmentSelect) return;
        const currentSelectedDeptId = departmentSelect.value; 
        departmentSelect.innerHTML = '<option value="">-- 请选择科室 --</option>'; 

        for (const deptId in allDepartmentsDataFromPhp) {
            if (allDepartmentsDataFromPhp.hasOwnProperty(deptId)) {
                const dept = allDepartmentsDataFromPhp[deptId];
                if (idCardIsEmptyOrInvalid) { 
                    if (dept.type === 'emergency') {
                        const option = document.createElement('option');
                        option.value = deptId;
                        option.textContent = `${dept.name} (急诊)`;
                        option.dataset.deptType = dept.type;
                        departmentSelect.appendChild(option);
                    }
                } else { 
                    const option = document.createElement('option');
                    option.value = deptId;
                    option.textContent = `${dept.name} (${dept.type === 'emergency' ? '急诊' : '门诊'})`;
                    option.dataset.deptType = dept.type;
                    departmentSelect.appendChild(option);
                }
            }
        }
        if (currentSelectedDeptId && departmentSelect.querySelector(`option[value="${currentSelectedDeptId}"]`)) {
            departmentSelect.value = currentSelectedDeptId;
        } else {
             departmentSelect.value = ""; 
        }
        updateIdCardRequiredIndicatorBasedOnCurrentSelection(); 
    }
        
    function updateIdCardRequiredIndicatorBasedOnCurrentSelection(){
        const departmentSelect = document.getElementById('department_id_to_register');
        const idCardInput = document.getElementById('id_card_number'); 
        if (!departmentSelect || !idCardInput) return; 
        const selectedOption = departmentSelect.options[departmentSelect.selectedIndex];
        const departmentType = selectedOption ? selectedOption.dataset.deptType : null;
        const idCardIsEmptyOrInvalid = idCardInput.value.trim() === '' || !isValidChineseIdCard(idCardInput.value.trim());
        updateIdCardRequiredIndicator(departmentType, idCardIsEmptyOrInvalid);
    }

    // calculateAgeAndSetGender 现在是核心的更新函数
    function calculateAgeAndSetGender(idCardValue) { 
        const idCardInput = document.getElementById('id_card_number'); 
        const dateOfBirthInput = document.getElementById('date_of_birth');
        const ageDisplayInput = document.getElementById('age_display');
        const genderSelect = document.getElementById('gender');
        const feeCategorySelect = document.getElementById('fee_category');
        const idCardValidationMsg = document.getElementById('id_card_validation_msg');

        const isValidId = isValidChineseIdCard(idCardValue);
        const isIdCardEmpty = idCardValue.trim() === '';

        if (idCardValidationMsg) {
            if (!isIdCardEmpty && !isValidId) {
                idCardValidationMsg.textContent = '身份证号码格式或校验位不正确。';
                idCardValidationMsg.className = 'validation-message error';
            } else if (!isIdCardEmpty && isValidId) {
                idCardValidationMsg.textContent = '身份证号码格式正确。';
                idCardValidationMsg.className = 'validation-message success';
            } else {
                idCardValidationMsg.textContent = '';
                idCardValidationMsg.className = 'validation-message';
            }
        }

        if (isValidId) {
            const dobFromId = getBirthDateFromId(idCardValue);
            const genderFromId = getGenderFromId(idCardValue);
            if (dobFromId && dateOfBirthInput) {
                dateOfBirthInput.value = dobFromId;
                dateOfBirthInput.readOnly = true;
            }
            if (genderFromId && genderSelect) {
                genderSelect.value = genderFromId;
                genderSelect.disabled = true;
            }
        } else {
            if (dateOfBirthInput) dateOfBirthInput.readOnly = false;
            if (genderSelect) genderSelect.disabled = false;
        }
        updateAgeDisplay();

        if (feeCategorySelect) {
            if (isIdCardEmpty || !isValidId) { 
                feeCategorySelect.value = '自费'; 
                feeCategorySelect.disabled = true;
            } else {
                feeCategorySelect.disabled = false;
            }
        }
        // 无论身份证是否有效，都根据其当前状态（空/有效/无效）来填充科室
        populateDepartmentOptions(isIdCardEmpty || !isValidId); 
        // 然后根据新填充的科室列表的当前选中项来更新身份证必填提示
        updateIdCardRequiredIndicatorBasedOnCurrentSelection(); 
    }


document.addEventListener('DOMContentLoaded', function() {
    const idCardInput = document.getElementById('id_card_number'); 
    const dateOfBirthInput = document.getElementById('date_of_birth');
    const registrationForm = document.getElementById('patientRegistrationForm'); 
    const departmentSelect = document.getElementById('department_id_to_register');
    const genderSelect = document.getElementById('gender'); 
    const feeCategorySelect = document.getElementById('fee_category'); 

    if (idCardInput) {
        idCardInput.addEventListener('input', function() { calculateAgeAndSetGender(this.value); });
        idCardInput.addEventListener('change', function() { calculateAgeAndSetGender(this.value); });
        // 初始加载时，如果身份证有值，则触发一次以填充表单
        // calculateAgeAndSetGender 会处理 populateDepartmentOptions 和 updateIdCardRequiredIndicatorBasedOnCurrentSelection
        calculateAgeAndSetGender(idCardInput.value); 
    } else {
        // 如果没有身份证输入框（理论上不应该），也尝试初始化科室列表（基于空身份证状态）
        populateDepartmentOptions(true);
        updateIdCardRequiredIndicatorBasedOnCurrentSelection();
    }

    if (dateOfBirthInput) {
        dateOfBirthInput.addEventListener('change', updateAgeDisplay);
        dateOfBirthInput.addEventListener('input', updateAgeDisplay); 
        updateAgeDisplay(); 
    }
    
    if (departmentSelect) {
        departmentSelect.addEventListener('change', updateIdCardRequiredIndicatorBasedOnCurrentSelection);
        // 确保在JS填充科室后，如果PHP有回填的科室ID，则选中它
        <?php if ($selected_department_id): ?>
        if(departmentSelect.querySelector('option[value="<?php echo $selected_department_id; ?>"]')){
            departmentSelect.value = "<?php echo $selected_department_id; ?>";
        }
        <?php endif; ?>
        // 再次调用以确保基于最终选中的科室更新身份证提示
        updateIdCardRequiredIndicatorBasedOnCurrentSelection(); 
    }

    if (registrationForm) {
        registrationForm.addEventListener('submit', function(event) {
            if (genderSelect && genderSelect.disabled) { genderSelect.disabled = false; }
            if (dateOfBirthInput && dateOfBirthInput.readOnly) { dateOfBirthInput.readOnly = false; } 

            if (departmentSelect && idCardInput) { 
                const selectedOption = departmentSelect.options[departmentSelect.selectedIndex];
                const departmentType = selectedOption ? selectedOption.dataset.deptType : null;
                const idCardValue = idCardInput.value.trim();
                if (departmentType === 'outpatient' && (idCardValue === '' || !isValidChineseIdCard(idCardValue))) {
                     alert('挂号门诊科室，请输入有效的18位身份证号码。');
                     idCardInput.focus();
                     event.preventDefault();
                     return;
                }
            }
            if (dateOfBirthInput && dateOfBirthInput.value.trim() === '') {
                 alert('出生日期为必填项。');
                 dateOfBirthInput.focus();
                 event.preventDefault();
                 return;
            }
            if (feeCategorySelect && feeCategorySelect.disabled) { 
                feeCategorySelect.disabled = false;
            }
        });
    }
    // 自动打印挂号凭条逻辑
    const autoPrintReceiptIdForJs = <?php echo json_encode($auto_print_receipt_id_for_js); ?>;
    console.log('JS: autoPrintReceiptIdForJs value received from PHP:', autoPrintReceiptIdForJs);

    if (autoPrintReceiptIdForJs) {
        console.log('JS: Triggering print for receipt ID:', autoPrintReceiptIdForJs);
        const printUrl = `<?php echo APP_BASE_URL; ?>print_handler.php?type=registration_receipt&id=${autoPrintReceiptIdForJs}`;
        
        setTimeout(() => {
            const printWindow = window.open(printUrl, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');
            if (!printWindow) {
                alert('无法打开打印窗口，请检查浏览器是否阻止了弹出窗口。您可以稍后在挂号列表中补打。');
            }
            // 打印窗口已打开，PHP端的会话变量应该已经被清除了。
            // 如果需要，可以在这里通过AJAX通知服务器清除会话变量，但PHP端的unset应该足够。
        }, 500); 
    } else {
        console.log('JS: Not triggering print, autoPrintReceiptIdForJs is falsy (null or undefined).');
    }
});
</script>
