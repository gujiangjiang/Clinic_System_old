// 文件路径: public/assets/js/register_view.js (纯JS版本)
document.addEventListener('DOMContentLoaded', function() {
    // --- 从主HTML容器的 data-* 属性中安全地获取所有PHP传递过来的数据 ---
    const pageContainer = document.querySelector('.reception-content');
    if (!pageContainer) { return; }
    const config = pageContainer.dataset;

    const allDepartmentsData = JSON.parse(config.departments || '{}');
    const feeCategories = JSON.parse(config.feeCategories || '[]');
    const initialSelectedDeptId = config.selectedDeptId || '';
    const autoPrintReceiptId = config.autoPrintReceiptId || null;
    const APP_BASE_URL = config.appBaseUrl || '/';

    // --- 所有函数定义 (逻辑保持不变) ---
    function isValidChineseIdCard(id) { /* ... 逻辑不变 ... */  if (typeof id !== 'string' || id.length !== 18) return false; if (!/^\d{17}(\d|X|x)$/.test(id)) return false; const f = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]; const v = ['1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2']; let c = 0; for (let i = 0; i < 17; i++) { c += parseInt(id[i]) * f[i]; } return v[c % 11] === id[17].toUpperCase(); }
    function getBirthDateFromId(id) { /* ... 逻辑不变 ... */ if (isValidChineseIdCard(id)) { const y = id.substring(6, 10); const m = id.substring(10, 12); const d = id.substring(12, 14); if (new Date(y, m-1, d).getDate() == d) return `${y}-${m}-${d}`; } return null; }
    function getGenderFromId(id) { /* ... 逻辑不变 ... */ if (isValidChineseIdCard(id)) { return (parseInt(id.substring(16, 17)) % 2 !== 0) ? 'male' : 'female'; } return null; }
    function calculateAgeFromDob(dob) { /* ... 逻辑不变 ... */ if (!dob || !/^\d{4}-\d{2}-\d{2}$/.test(dob)) return ''; try { const birthDate = new Date(dob); const today = new Date(); if (birthDate > today) return '未来'; let age = today.getFullYear() - birthDate.getFullYear(); const m = today.getMonth() - birthDate.getMonth(); if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) age--; return age >= 0 ? age : ''; } catch(e) { return ''; } }
    
    function updateAgeDisplay() {
        const dateOfBirthInput = document.getElementById('date_of_birth');
        const ageDisplayInput = document.getElementById('age_display');
        if (dateOfBirthInput && ageDisplayInput) {
            const age = calculateAgeFromDob(dateOfBirthInput.value);
            ageDisplayInput.value = (age !== '' && age !== '未来') ? `${age} 岁` : '';
        }
    }

    function updateIdCardRequiredIndicator(departmentType) {
        const idCardInput = document.getElementById('id_card_number'); 
        const idCardRequiredIndicator = document.getElementById('id_card_required_indicator');
        const idCardHelperText = document.getElementById('id_card_helper_text');
        if (!idCardRequiredIndicator || !idCardHelperText || !idCardInput) return;
        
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

    function populateDepartmentOptions(idCardIsInvalid) {
        const departmentSelect = document.getElementById('department_id_to_register');
        if (!departmentSelect) return;
        const currentSelectedValue = departmentSelect.value;
        departmentSelect.innerHTML = '<option value="">-- 请选择科室 --</option>'; 

        for (const deptId in allDepartmentsData) {
            const dept = allDepartmentsData[deptId];
            if (idCardIsInvalid && dept.type !== 'emergency') continue;
            const option = document.createElement('option');
            option.value = deptId;
            option.textContent = `${dept.name} (${dept.type === 'emergency' ? '急诊' : '门诊'})`;
            option.dataset.deptType = dept.type;
            departmentSelect.appendChild(option);
        }
        if (departmentSelect.querySelector(`option[value="${currentSelectedValue}"]`)) {
            departmentSelect.value = currentSelectedValue;
        }
    }
        
    function updateIdCardRequiredIndicatorBasedOnCurrentSelection(){
        const departmentSelect = document.getElementById('department_id_to_register');
        if (!departmentSelect) return; 
        const selectedOption = departmentSelect.options[departmentSelect.selectedIndex];
        updateIdCardRequiredIndicator(selectedOption ? selectedOption.dataset.deptType : null);
    }

    function handleIdCardChange(idCardValue) { 
        const idCardInput = document.getElementById('id_card_number');
        const dateOfBirthInput = document.getElementById('date_of_birth');
        const genderSelect = document.getElementById('gender');
        const feeCategorySelect = document.getElementById('fee_category');
        const idCardValidationMsg = document.getElementById('id_card_validation_msg');

        const isValid = isValidChineseIdCard(idCardValue);
        const isEmpty = idCardValue.trim() === '';

        if (idCardValidationMsg) {
            if (!isEmpty && !isValid) idCardValidationMsg.textContent = '身份证号码格式或校验位不正确。';
            else if (!isEmpty && isValid) idCardValidationMsg.textContent = '身份证号码格式正确。';
            else idCardValidationMsg.textContent = '';
            idCardValidationMsg.className = `validation-message ${!isEmpty && !isValid ? 'error' : (!isEmpty ? 'success' : '')}`;
        }
        
        if (isValid) {
            if (dateOfBirthInput) { dateOfBirthInput.value = getBirthDateFromId(idCardValue); dateOfBirthInput.readOnly = true; }
            if (genderSelect) { genderSelect.value = getGenderFromId(idCardValue); genderSelect.disabled = true; }
        } else {
            if (dateOfBirthInput) dateOfBirthInput.readOnly = false;
            if (genderSelect) genderSelect.disabled = false;
        }
        
        updateAgeDisplay();

        if (feeCategorySelect) feeCategorySelect.disabled = !isValid;
        if (!isValid && feeCategorySelect) feeCategorySelect.value = '自费';
        
        populateDepartmentOptions(!isValid); 
        updateIdCardRequiredIndicatorBasedOnCurrentSelection();
    }
    
    // --- 事件绑定和初始化 ---
    const idCardInput = document.getElementById('id_card_number'); 
    const dateOfBirthInput = document.getElementById('date_of_birth');
    const departmentSelect = document.getElementById('department_id_to_register');
    const registrationForm = document.getElementById('patientRegistrationForm'); 

    if (idCardInput) {
        idCardInput.addEventListener('input', () => handleIdCardChange(idCardInput.value));
        handleIdCardChange(idCardInput.value); // 页面加载时执行一次
    } else {
        populateDepartmentOptions(true);
    }

    if (dateOfBirthInput) {
        dateOfBirthInput.addEventListener('change', updateAgeDisplay);
        updateAgeDisplay();
    }
    
    if (departmentSelect) {
        departmentSelect.addEventListener('change', updateIdCardRequiredIndicatorBasedOnCurrentSelection);
        if (initialSelectedDeptId && departmentSelect.querySelector(`option[value="${initialSelectedDeptId}"]`)) {
            departmentSelect.value = initialSelectedDeptId;
        }
        updateIdCardRequiredIndicatorBasedOnCurrentSelection();
    }

    if (registrationForm) {
        registrationForm.addEventListener('submit', (event) => {
            const genderSelect = document.getElementById('gender');
            if (genderSelect && genderSelect.disabled) genderSelect.disabled = false;
            if (dateOfBirthInput && dateOfBirthInput.readOnly) dateOfBirthInput.readOnly = false; 
            if (document.getElementById('fee_category')?.disabled) document.getElementById('fee_category').disabled = false;

            const selectedOption = departmentSelect.options[departmentSelect.selectedIndex];
            if (selectedOption?.dataset.deptType === 'outpatient' && !isValidChineseIdCard(idCardInput.value)) {
                 alert('挂号门诊科室，请输入有效的18位身份证号码。');
                 event.preventDefault();
            }
        });
    }
    
    if (autoPrintReceiptId) {
        const printUrl = `${APP_BASE_URL}print_handler.php?type=registration_receipt&id=${autoPrintReceiptId}`;
        setTimeout(() => {
            const printWindow = window.open(printUrl, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');
            if (!printWindow) alert('无法打开打印窗口，请检查浏览器是否阻止了弹出窗口。');
        }, 500); 
    }
});
