/**
 * 文件路径: public/assets/js/register_view.js (已更新为AJAX版本)
 * 描述: 挂号页面的专属交互脚本，包括身份证校验、科室联动和患者信息AJAX查询。
 */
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

    // --- 获取所有需要操作的DOM元素 ---
    const searchForm = document.getElementById('patientSearchForm');
    const searchInput = document.getElementById('id_card_number_search');
    const searchButton = document.getElementById('searchPatientBtn');
    const messageContainer = document.getElementById('patientSearchMessageContainer');
    
    const registrationForm = document.getElementById('patientRegistrationForm');
    const patientIdInput = registrationForm.querySelector('input[name="patient_id"]');
    const idCardInput = document.getElementById('id_card_number');
    const nameInput = document.getElementById('name');
    const dobInput = document.getElementById('date_of_birth');
    const ageDisplay = document.getElementById('age_display');
    const genderSelect = document.getElementById('gender');
    const ethnicitySelect = document.getElementById('ethnicity');
    const feeCategorySelect = document.getElementById('fee_category');
    const addressInput = document.getElementById('address');
    const maritalStatusSelect = document.getElementById('marital_status');
    const phoneInput = document.getElementById('phone_number');
    const occupationSelect = document.getElementById('occupation');
    const workUnitInput = document.getElementById('work_unit');
    const departmentSelect = document.getElementById('department_id_to_register');
    
    const paymentConfirmationContainer = document.getElementById('paymentConfirmationContainer');


    // =========================================================================
    // AJAX 相关函数
    // =========================================================================

    async function performPatientSearch() {
        const idCardValue = searchInput.value.trim();
        if (idCardValue === '') { displaySearchMessage('请输入身份证号码进行查询。', 'error'); return; }
        if (!isValidChineseIdCard(idCardValue)) { displaySearchMessage('输入的身份证号码格式或校验位不正确。', 'error'); return; }

        displaySearchMessage('正在查询，请稍候...', 'info');
        searchButton.disabled = true;
        searchButton.textContent = '查询中...';

        try {
            const response = await fetch(`${APP_BASE_URL}index.php?page=reception_ajax_search_patient&id_card_number=${encodeURIComponent(idCardValue)}`);
            if (!response.ok) throw new Error(`服务器响应错误: ${response.statusText}`);
            const result = await response.json();
            
            displaySearchMessage(result.message, result.status === 'error' ? 'error' : 'info');
            if (result.status === 'found' && result.data) {
                fillPatientForm(result.data);
            } else {
                resetPatientForm(idCardValue);
            }
        } catch (error) {
            console.error('查询患者时发生错误:', error);
            displaySearchMessage('查询失败，请检查网络或联系管理员。', 'error');
        } finally {
            searchButton.disabled = false;
            searchButton.textContent = '查询患者';
        }
    }

    async function performRegistration(event) {
        event.preventDefault();
        const submitButton = registrationForm.querySelector('button[type="submit"]');
        
        if (genderSelect && genderSelect.disabled) genderSelect.disabled = false;
        if (dobInput && dobInput.readOnly) dobInput.readOnly = false;
        if (feeCategorySelect?.disabled) feeCategorySelect.disabled = false;

        const formData = new FormData(registrationForm);
        handleIdCardChange(idCardInput.value);

        const selectedOption = departmentSelect.options[departmentSelect.selectedIndex];
        if (selectedOption?.dataset.deptType === 'outpatient' && !isValidChineseIdCard(formData.get('id_card_number'))) {
             showToast('挂号门诊科室，请输入有效的18位身份证号码。', 'error');
             return;
        }

        submitButton.disabled = true;
        submitButton.textContent = '正在处理...';

        try {
            const response = await fetch(`${APP_BASE_URL}index.php?page=reception_ajax_process_registration_action`, { method: 'POST', body: formData });
            if (!response.ok) throw new Error(`服务器响应错误: ${response.statusText}`);
            const result = await response.json();

            if (result.success) {
                // [诊断日志] 在控制台打印收到的数据和即将操作的容器
                console.log("挂号成功，准备渲染缴费模块。收到的数据:", result.data);
                console.log("将要渲染到的容器元素:", paymentConfirmationContainer);

                showToast(result.message, 'success');
                resetPatientForm();
                searchInput.value = '';
                displaySearchMessage('', 'info');
                renderPaymentConfirmation(result.data);
            } else {
                showToast(result.message, 'error');
            }
        } catch (error) {
            console.error('挂号时发生错误:', error);
            showToast('挂号失败，请检查网络或联系管理员。', 'error');
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = '登记并挂号 (等待缴费)';
        }
    }
    
    // =========================================================================
    // 表单填充与消息显示函数
    // =========================================================================

    function fillPatientForm(patientData) {
        patientIdInput.value = patientData.id || '';
        idCardInput.value = patientData.id_card_number || '';
        nameInput.value = patientData.name || '';
        dobInput.value = patientData.date_of_birth || '';
        genderSelect.value = patientData.gender || '';
        ethnicitySelect.value = patientData.ethnicity || '';
        feeCategorySelect.value = patientData.fee_category || '';
        addressInput.value = patientData.address || '';
        maritalStatusSelect.value = patientData.marital_status || '';
        phoneInput.value = patientData.phone_number || '';
        occupationSelect.value = patientData.occupation || '';
        workUnitInput.value = patientData.work_unit || '';
        handleIdCardChange(patientData.id_card_number || '');
    }

    function resetPatientForm(idCardToKeep = '') {
        registrationForm.reset();
        idCardInput.value = idCardToKeep;
        patientIdInput.value = '';
        handleIdCardChange(idCardToKeep);
    }
    
    function displaySearchMessage(message, type) {
        if (!messageContainer) return;
        messageContainer.innerHTML = message ? `<div class="message ${type}-message">${message}</div>` : '';
    }

    function renderPaymentConfirmation(apptData) {
        // [诊断日志] 确认函数被调用，并检查传入的参数
        console.log("renderPaymentConfirmation 被调用。容器元素:", paymentConfirmationContainer, "预约数据:", apptData);
        if (!paymentConfirmationContainer || !apptData) {
            console.error("无法渲染缴费模块：容器或数据为空。");
            return;
        }
        const fee = parseFloat(apptData.registration_fee || 0).toFixed(2);
        const sequenceText = apptData.department_visit_sequence ? `(本科室就诊序号: <strong>${apptData.department_visit_sequence}</strong>)` : '';
        const confirmationHtml = `
            <fieldset class="form-fieldset payment-confirmation-section">
                <legend>挂号费缴费确认</legend>
                <p>患者 <strong>${apptData.patient_name}</strong> (患者ID: <strong>${apptData.patient_uid}</strong>) (门诊号: <strong>${apptData.outpatient_id}</strong>) ${sequenceText} 已提交挂号，状态：等待缴费。</p>
                <p><strong>应缴挂号费: ${fee} 元</strong></p>
                <form action="${APP_BASE_URL}index.php?page=reception_ajax_confirm_payment_action" method="POST" class="form-inline">
                    <input type="hidden" name="appointment_id_for_payment" value="${apptData.appointment_id}">
                    <button type="submit" class="btn btn-primary">确认挂号费已缴</button>
                </form>
            </fieldset>
        `;
        paymentConfirmationContainer.innerHTML = confirmationHtml;
    }

    // =========================================================================
    // [原有功能] 身份证、年龄、科室联动等逻辑 (保持不变)
    // =========================================================================
    function isValidChineseIdCard(id) { if (typeof id !== 'string' || id.length !== 18) return false; if (!/^\d{17}(\d|X|x)$/.test(id)) return false; const f = [7, 9, 10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2]; const v = ['1', '0', 'X', '9', '8', '7', '6', '5', '4', '3', '2']; let c = 0; for (let i = 0; i < 17; i++) { c += parseInt(id[i]) * f[i]; } return v[c % 11] === id[17].toUpperCase(); }
    function getBirthDateFromId(id) { if (isValidChineseIdCard(id)) { const y = id.substring(6, 10); const m = id.substring(10, 12); const d = id.substring(12, 14); if (new Date(y, m-1, d).getDate() == d) return `${y}-${m}-${d}`; } return null; }
    function getGenderFromId(id) { if (isValidChineseIdCard(id)) { return (parseInt(id.substring(16, 17)) % 2 !== 0) ? 'male' : 'female'; } return null; }
    function calculateAgeFromDob(dob) { if (!dob || !/^\d{4}-\d{2}-\d{2}$/.test(dob)) return ''; try { const birthDate = new Date(dob); const today = new Date(); if (birthDate > today) return '未来'; let age = today.getFullYear() - birthDate.getFullYear(); const m = today.getMonth() - birthDate.getMonth(); if (m < 0 || (m === 0 && today.getDate() < birthDate.getDate())) age--; return age >= 0 ? age : ''; } catch(e) { return ''; } }
    function updateAgeDisplay() { if (dobInput && ageDisplay) { const age = calculateAgeFromDob(dobInput.value); ageDisplay.value = (age !== '' && age !== '未来') ? `${age} 岁` : ''; } }
    function updateIdCardRequiredIndicator(departmentType) { const ind = document.getElementById('id_card_required_indicator'), hlp = document.getElementById('id_card_helper_text'); if (!ind || !hlp || !idCardInput) return; if (departmentType === 'outpatient') { idCardInput.setAttribute('required', 'required'); ind.style.display = 'inline'; hlp.style.display = 'block'; } else { idCardInput.removeAttribute('required'); ind.style.display = 'none'; hlp.style.display = 'none'; } }
    function populateDepartmentOptions(idCardIsInvalid) { if (!departmentSelect) return; const currentVal = departmentSelect.value; departmentSelect.innerHTML = '<option value="">-- 请选择科室 --</option>'; for (const deptId in allDepartmentsData) { const dept = allDepartmentsData[deptId]; if (idCardIsInvalid && dept.type !== 'emergency') continue; const option = document.createElement('option'); option.value = deptId; option.textContent = `${dept.name} (${dept.type === 'emergency' ? '急诊' : '门诊'})`; option.dataset.deptType = dept.type; departmentSelect.appendChild(option); } if (departmentSelect.querySelector(`option[value="${currentVal}"]`)) { departmentSelect.value = currentVal; } }
    function updateIdCardRequiredIndicatorBasedOnCurrentSelection(){ if (!departmentSelect) return; const selOpt = departmentSelect.options[departmentSelect.selectedIndex]; updateIdCardRequiredIndicator(selOpt ? selOpt.dataset.deptType : null); }
    function handleIdCardChange(idCardValue) { const msg = document.getElementById('id_card_validation_msg'); const isValid = isValidChineseIdCard(idCardValue); const isEmpty = idCardValue.trim() === ''; if (msg) { if (!isEmpty && !isValid) msg.textContent = '身份证号码格式或校验位不正确。'; else if (!isEmpty && isValid) msg.textContent = '身份证号码格式正确。'; else msg.textContent = ''; msg.className = `validation-message ${!isEmpty && !isValid ? 'error' : (!isEmpty ? 'success' : '')}`; } if (isValid) { if (dobInput) { dobInput.value = getBirthDateFromId(idCardValue); dobInput.readOnly = true; } if (genderSelect) { genderSelect.value = getGenderFromId(idCardValue); genderSelect.disabled = true; } } else { if (dobInput) dobInput.readOnly = false; if (genderSelect) genderSelect.disabled = false; } updateAgeDisplay(); if (feeCategorySelect) feeCategorySelect.disabled = !isValid; if (!isValid && feeCategorySelect) feeCategorySelect.value = '自费'; populateDepartmentOptions(!isValid); updateIdCardRequiredIndicatorBasedOnCurrentSelection(); }
    
    // =========================================================================
    // 事件绑定和初始化
    // =========================================================================
    
    if (searchForm) { searchForm.addEventListener('submit', function(event) { event.preventDefault(); performPatientSearch(); }); }
    if (searchButton) { searchButton.addEventListener('click', function(event) { event.preventDefault(); performPatientSearch(); }); }
    if (registrationForm) { registrationForm.addEventListener('submit', performRegistration); }

    if (paymentConfirmationContainer) {
        paymentConfirmationContainer.addEventListener('submit', async function(event) {
            if (event.target.matches('form')) {
                event.preventDefault();
                const form = event.target;
                const submitButton = form.querySelector('button[type="submit"]');
                const formData = new FormData(form);

                submitButton.disabled = true;
                submitButton.textContent = '处理中...';

                try {
                    const response = await fetch(form.action, { method: 'POST', body: formData });
                    if (!response.ok) throw new Error(`服务器响应错误: ${response.statusText}`);
                    const result = await response.json();

                    if (result.success) {
                        showToast(result.message, 'success');
                        paymentConfirmationContainer.innerHTML = '';
                        if (result.auto_print_receipt_id) {
                            const printUrl = `${APP_BASE_URL}print_handler.php?type=registration_receipt&id=${result.auto_print_receipt_id}`;
                            const printWindow = window.open(printUrl, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');
                            if (!printWindow) { showToast('无法打开打印窗口，请检查浏览器是否阻止了弹出窗口。', 'error'); }
                        }
                    } else {
                        showToast(result.message, 'error');
                        submitButton.disabled = false;
                        submitButton.textContent = '确认挂号费已缴';
                    }
                } catch (error) {
                    console.error('确认缴费时发生错误:', error);
                    showToast('确认缴费失败，请检查网络或联系管理员。', 'error');
                    submitButton.disabled = false;
                    submitButton.textContent = '确认挂号费已缴';
                }
            }
        });
    }
    
    populateDepartmentOptions(true);
    if (idCardInput) { idCardInput.addEventListener('input', () => handleIdCardChange(idCardInput.value)); handleIdCardChange(idCardInput.value); }
    if (dobInput) { dobInput.addEventListener('change', updateAgeDisplay); updateAgeDisplay(); }
    if (departmentSelect) { departmentSelect.addEventListener('change', updateIdCardRequiredIndicatorBasedOnCurrentSelection); if (initialSelectedDeptId && departmentSelect.querySelector(`option[value="${initialSelectedDeptId}"]`)) { departmentSelect.value = initialSelectedDeptId; } updateIdCardRequiredIndicatorBasedOnCurrentSelection(); }
    if (autoPrintReceiptId) { const printUrl = `${APP_BASE_URL}print_handler.php?type=registration_receipt&id=${autoPrintReceiptId}`; setTimeout(() => { const printWindow = window.open(printUrl, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes'); if (!printWindow && typeof showToast === 'function') { showToast('无法打开打印窗口，请检查浏览器是否阻止了弹出窗口。', 'error'); } }, 500); }
});
