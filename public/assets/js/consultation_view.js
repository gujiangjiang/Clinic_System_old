/**
 * =================================================================================
 * 文件路径: public/assets/js/consultation_view.js
 * 描述: 医生工作站就诊页面的专属交互脚本。
 *
 * [本次修改说明]:
 * - 严格基于您提供的原始文件进行修改。
 * - 核心改动：仅将ICD诊断搜索的数据源从本地JSON对象替换为AJAX服务器请求。
 * - 完全保留了所有其他功能：
 * - "开检验/检查/处方/处置"按钮的点击功能和校验逻辑。
 * - 原始的诊断搜索下拉列表样式 (<li> 和 <span> 结构)。
 * - 选择诊断后，同步更新后方的ICD编码显示。
 * - 所有其他的表单交互和辅助函数。
 * =================================================================================
 */

document.addEventListener('DOMContentLoaded', () => {

    // --- 从主HTML容器的 data-* 属性中安全地获取所有PHP传递过来的数据 ---
    const pageContainer = document.querySelector('.doctor-consultation-page');
    if (!pageContainer) {
        console.error('错误：未能找到页面主容器 .doctor-consultation-page，脚本无法初始化。');
        return;
    }
    const config = pageContainer.dataset;
    
    // --- 全局变量定义 ---
    // [MODIFIED] 唯一移除的行：不再从HTML加载本地数据
    // const icdCodesData = JSON.parse(config.icdCodes || '{}');
    const autoPrintPrescriptionId = config.autoPrintId || null;
    const APP_BASE_URL = config.appBaseUrl || '/';
    const appointmentIdVal = config.appointmentId || '';
    let prescriptionItemIndex = 0; 
    let disposalItemIndex = 0; 

    // [CRITICAL FIX] 修复页面重载后状态丢失问题的关键
    // 在页面加载时，直接检查隐藏的ICD编码输入框是否有值。
    // 如果有值，说明页面是通过保存后重载的，那么"诊断已选择"的状态就应该被恢复。
    const diagnosisIcdCodeHiddenFieldEl = document.getElementById('preliminary_diagnosis_icd_code');
    let icdCodeHasBeenSelected = !!(diagnosisIcdCodeHiddenFieldEl && diagnosisIcdCodeHiddenFieldEl.value);

    // 开立项目表单的显示/隐藏逻辑 (挂载到window使其在HTML中可被onclick调用)
    window.toggleOrderForm = function(formId) {
        const forms = ['labOrderForm', 'imagingOrderForm', 'prescriptionOrderForm', 'disposalOrderForm']; 
        forms.forEach(id => {
            const el = document.getElementById(id);
            if (el) {
                el.style.display = (id === formId && el.style.display === 'none') ? 'block' : 'none';
            }
        });
    }

    // ================= 处方逻辑 (保持不变) =================
    const prescriptionContainer = document.getElementById('prescriptionItemsContainer');
    if (prescriptionContainer) {
        function togglePrescriptionRowInputs(row, enabled) {
            row.querySelectorAll('.drug-quantity-input, .drug-dosage-input, .drug-frequency-input, .drug-route-input, .drug-notes-input')
               .forEach(input => {
                    input.disabled = !enabled;
                    if (!enabled) input.value = input.classList.contains('drug-quantity-input') ? '1' : '';
               });
            const unitSpan = row.querySelector('.drug-unit');
            if (unitSpan && !enabled) unitSpan.textContent = '';
        }

        function updateOverallPrescriptionState() {
            const submitButton = document.getElementById('submitPrescriptionBtn');
            const mainNotes = document.getElementById('prescription_main_notes');
            if (!submitButton || !mainNotes) return;

            const allRows = prescriptionContainer.querySelectorAll('.prescription-item-row');
            const isAnyDrugValid = Array.from(allRows).some(row => row.querySelector('.drug-select-input')?.value !== "");
            const isAllStockSufficient = Array.from(allRows).every(row => {
                const drugSelect = row.querySelector('.drug-select-input');
                if (!drugSelect || drugSelect.value === "") return true; // 空行不计入库存检查
                const quantity = parseInt(row.querySelector('.drug-quantity-input')?.value || '0', 10);
                const stock = parseInt(drugSelect.options[drugSelect.selectedIndex]?.dataset.stock || '0', 10);
                return quantity <= stock;
            });
            
            submitButton.disabled = !isAnyDrugValid || !isAllStockSufficient;
            mainNotes.disabled = !isAnyDrugValid;
        }

        function handleDrugSelectChange(event) {
            // 守卫条件：确保事件的目标是药品选择下拉框，而不是其他输入框
            if (!event.target.classList.contains('drug-select-input')) {
                return; // 如果不是，则直接退出，不执行任何操作
            }
            const selectElement = event.target;
            const row = selectElement.closest('.prescription-item-row');
            const selectedOption = selectElement.options[selectElement.selectedIndex];
            
            if (selectedOption && selectedOption.value) {
                togglePrescriptionRowInputs(row, true);
                row.querySelector('.drug-unit').textContent = selectedOption.dataset.unit || '';
                row.querySelector('.drug-frequency-input').value = selectedOption.dataset.frequency_default || '';
                row.querySelector('.drug-route-input').value = selectedOption.dataset.route_default || '';
                checkStock(row);
            } else {
                togglePrescriptionRowInputs(row, false);
            }
            updateOverallPrescriptionState();
        }

        function checkStock(row) {
            const drugSelect = row.querySelector('.drug-select-input');
            const selectedOption = drugSelect.options[drugSelect.selectedIndex];
            if (!selectedOption || !selectedOption.value) return;

            const quantity = parseInt(row.querySelector('.drug-quantity-input').value, 10);
            const stock = parseInt(selectedOption.dataset.stock || '0', 10);
            if (quantity > stock) {
                const drugName = selectedOption.text.split('(')[0].trim();
                showToast(`"${drugName}" 库存不足 (仅剩 ${stock})`, 'error');
            }
            updateOverallPrescriptionState();
        }

        window.addPrescriptionItem = function() {
            const firstRow = prescriptionContainer.querySelector('.prescription-item-row');
            if(!firstRow) return;
            prescriptionItemIndex++;
            const newRow = firstRow.cloneNode(true);
            
            newRow.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/\[\d+\]/, `[${prescriptionItemIndex}]`));
            newRow.querySelector('.drug-select-input').value = '';
            togglePrescriptionRowInputs(newRow, false);
            
            const removeBtn = newRow.querySelector('.remove-prescription-item');
            if(removeBtn) removeBtn.style.display = 'inline-block';
            
            prescriptionContainer.appendChild(newRow);
            updateOverallPrescriptionState();
        };

        function removePrescriptionItem(event) {
            const itemRow = event.target.closest('.prescription-item-row');
            if (prescriptionContainer.querySelectorAll('.prescription-item-row').length > 1) {
                itemRow.remove();
            } else {
                itemRow.querySelector('.drug-select-input').value = '';
                togglePrescriptionRowInputs(itemRow, false);
            }
            updateOverallPrescriptionState();
        }

        prescriptionContainer.addEventListener('change', handleDrugSelectChange);
        prescriptionContainer.addEventListener('input', event => {
            if (event.target.classList.contains('drug-quantity-input')) {
                checkStock(event.target.closest('.prescription-item-row'));
            }
        });
        prescriptionContainer.addEventListener('click', event => {
            if (event.target.matches('.remove-prescription-item')) {
                removePrescriptionItem(event);
            }
        });

        const firstPrescriptionRow = prescriptionContainer.querySelector('.prescription-item-row');
        if (firstPrescriptionRow) {
            const firstRemoveBtn = firstPrescriptionRow.querySelector('.remove-prescription-item');
            if (firstRemoveBtn) firstRemoveBtn.style.display = 'none';
            togglePrescriptionRowInputs(firstPrescriptionRow, false);
            firstPrescriptionRow.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/\[\d+\]/, `[0]`));
        }
        updateOverallPrescriptionState();
    }
    
    // ================= 处置逻辑 (保持不变) =================
    const disposalContainer = document.getElementById('disposalItemsContainer');
    if (disposalContainer) {
        function toggleDisposalRowInputs(row, enabled) {
            row.querySelectorAll('.disposal-quantity-input, .disposal-notes-input')
               .forEach(input => {
                    input.disabled = !enabled;
                    if (!enabled) input.value = input.classList.contains('disposal-quantity-input') ? '1' : '';
                });
        }

        function handleDisposalSelectChange(event) {
            const row = event.target.closest('.disposal-item-row');
            toggleDisposalRowInputs(row, !!event.target.value);
        }

        window.addDisposalItem = function() {
            const firstRow = disposalContainer.querySelector('.disposal-item-row');
            if(!firstRow) return;
            disposalItemIndex++;
            const newRow = firstRow.cloneNode(true);

            newRow.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/\[\d+\]/, `[${disposalItemIndex}]`));
            newRow.querySelector('.disposal-select-input').value = '';
            toggleDisposalRowInputs(newRow, false);
            
            const removeBtn = newRow.querySelector('.remove-disposal-item');
            if(removeBtn) removeBtn.style.display = 'inline-block';
            
            disposalContainer.appendChild(newRow);
        };

        function removeDisposalItem(event) {
            const itemRow = event.target.closest('.disposal-item-row');
            if (disposalContainer.querySelectorAll('.disposal-item-row').length > 1) {
                itemRow.remove();
            } else {
                itemRow.querySelector('.disposal-select-input').value = '';
                toggleDisposalRowInputs(itemRow, false);
            }
        }
        
        disposalContainer.addEventListener('change', handleDisposalSelectChange);
        disposalContainer.addEventListener('click', event => {
            if (event.target.matches('.remove-disposal-item')) {
                removeDisposalItem(event);
            }
        });

        const firstDisposalRow = disposalContainer.querySelector('.disposal-item-row');
        if (firstDisposalRow) {
            const firstRemoveBtn = firstDisposalRow.querySelector('.remove-disposal-item');
            if (firstRemoveBtn) firstRemoveBtn.style.display = 'none';
            toggleDisposalRowInputs(firstDisposalRow, false);
            firstDisposalRow.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/\[\d+\]/, `[0]`));
        }
    }


    // --- 3. ICD诊断搜索逻辑 (根据您的最新要求进行精确修改) ---
    
    const diagnosisNameInputEl = document.getElementById('diagnosisNameInput');
    const selectedIcdCodeDisplayEl = document.getElementById('selectedIcdCodeDisplay');
    // const diagnosisIcdCodeHiddenFieldEl = document.getElementById('preliminary_diagnosis_icd_code');
    const icdSearchResultsPopupEl = document.getElementById('icdSearchResultsPopup');

    if (diagnosisNameInputEl && icdSearchResultsPopupEl) {
        
        const API_ENDPOINT = `${APP_BASE_URL}index.php?page=search_icd_codes_action`;
        let debounceTimer;
        let currentRequestController = null;

        /**
         * [MODIFIED] 仅修改了函数名以反映其功能，内部逻辑已更新
         */
        const fetchAndDisplayIcdResults = async (searchTerm) => {
            if (currentRequestController) currentRequestController.abort();
            currentRequestController = new AbortController();
            const signal = currentRequestController.signal;

            icdSearchResultsPopupEl.innerHTML = '<p class="text-muted" style="padding:10px;">正在搜索...</p>';
            icdSearchResultsPopupEl.style.display = 'block';

            try {
                const response = await fetch(`${API_ENDPOINT}&term=${encodeURIComponent(searchTerm)}`, { signal });
                if (!response.ok) throw new Error('服务器响应错误');
                const results = await response.json();
                
                icdSearchResultsPopupEl.innerHTML = '';
                if (results.length > 0) {
                    const ul = document.createElement('ul');
                    results.forEach(item => {
                        const li = document.createElement('li');
                        li.innerHTML = `<span class="icd-code">${escHtml(item.diagnosis_code)}</span><span class="icd-name">${escHtml(item.diagnosis_name)}</span>`;
                        
                        // [MODIFIED] 点击选择后，将 icdCodeHasBeenSelected 设为 true，以“锁定”搜索
                        li.addEventListener('click', () => {
                            diagnosisNameInputEl.value = item.diagnosis_name;
                            selectedIcdCodeDisplayEl.textContent = item.diagnosis_code;
                            diagnosisIcdCodeHiddenFieldEl.value = item.diagnosis_code;
                            icdSearchResultsPopupEl.style.display = 'none';
                            icdCodeHasBeenSelected = true; // *** 锁定搜索 ***
                            updateActionButtonsState();
                        });
                        ul.appendChild(li);
                    });
                    icdSearchResultsPopupEl.appendChild(ul);
                } else {
                    icdSearchResultsPopupEl.innerHTML = '<p class="text-muted" style="padding:10px;">未找到匹配的ICD编码。</p>';
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    console.error("ICD search failed:", error);
                    icdSearchResultsPopupEl.innerHTML = '<p class="text-muted" style="padding:10px;">搜索失败,请重试。</p>';
                }
            } finally {
                currentRequestController = null;
            }
        };

        /**
         * [MODIFIED] input 事件监听器，严格按照“锁定/解锁”逻辑执行
         */
        diagnosisNameInputEl.addEventListener('input', function() {
            const currentValue = this.value.trim();
            
            // 唯一的解锁条件：用户清空了输入框
            if (currentValue === '') {
                selectedIcdCodeDisplayEl.textContent = 'ICD';
                diagnosisIcdCodeHiddenFieldEl.value = '';
                icdCodeHasBeenSelected = false; // *** 解锁搜索 ***
                icdSearchResultsPopupEl.style.display = 'none';
            } 
            // 如果已锁定，则不执行任何搜索操作，允许用户自由编辑
            else if (icdCodeHasBeenSelected) {
                // DO NOTHING
            } 
            // 只有在未锁定且输入框非空时，才触发搜索
            else {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    fetchAndDisplayIcdResults(currentValue);
                }, 300);
            }
            // 每次输入都必须更新按钮状态
            updateActionButtonsState();
        });

        /**
         * [MODIFIED] focus 事件监听器，同样遵循“锁定”逻辑
         */
        diagnosisNameInputEl.addEventListener('focus', function() {
            // 只有在未锁定的情况下，聚焦时才触发搜索
            if (!icdCodeHasBeenSelected) {
                // 如果输入框不为空，则按当前内容搜索
                if(this.value.trim() !== ''){
                    fetchAndDisplayIcdResults(this.value.trim()); 
                }
                // 如果为空，可以触发一次空搜索来显示默认列表（如果后端支持）
                // 否则，保持原样，等待用户输入
            }
        });

        // [KEPT] 点击页面其他地方隐藏弹出层的逻辑保持不变
        document.addEventListener('click', event => {
            if (!icdSearchResultsPopupEl.contains(event.target) && event.target !== diagnosisNameInputEl) {
                icdSearchResultsPopupEl.style.display = 'none';
            }
        });
    }

    // ================= 自动打印逻辑 (保持不变) =================
    if (autoPrintPrescriptionId) {
        console.log('正在尝试自动打印处方 ID:', autoPrintPrescriptionId);
        const printUrl = `${APP_BASE_URL}print_handler.php?type=prescription&id=${autoPrintPrescriptionId}`;
        setTimeout(() => {
            const printWindow = window.open(printUrl, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');
            if (!printWindow) {
                showToast('无法打开打印窗口，请检查浏览器是否阻止了弹出窗口。', 'error');
            }
        }, 500);
    }

    // ================= 病历必填项校验与操作按钮控制 (保持不变) =================
    const requiredFieldIds = ['chief_complaint', 'history_present_illness', 'diagnosisNameInput'];
    const actionButtonIds = ['btnOpenLabOrder', 'btnOpenImagingOrder', 'btnOpenPrescription', 'btnOpenDisposal', 'btnPrintMedicalRecord'];
    const requiredFields = requiredFieldIds.map(id => document.getElementById(id)).filter(Boolean);
    const actionButtons = actionButtonIds.map(id => document.getElementById(id)).filter(Boolean);
    
    function validateRequiredFields() {
        let firstInvalidField = requiredFields.find(field => field.value.trim() === '') || null;
        if (!firstInvalidField && !icdCodeHasBeenSelected) {
            firstInvalidField = diagnosisNameInputEl;
        }
        return { isValid: firstInvalidField === null, firstInvalidField };
    }

    function updateActionButtonsState() {
        const { isValid } = validateRequiredFields();
        actionButtons.forEach(button => {
            button.classList.toggle('btn-disabled-visual', !isValid);
            button.title = isValid ? '' : '请先完善主诉、现病史和诊断信息';
        });
    }

    function setupActionButton(buttonId, actionCallback) {
        const button = document.getElementById(buttonId);
        if (button) {
            button.addEventListener('click', (event) => {
                const { isValid, firstInvalidField } = validateRequiredFields();
                if (isValid) {
                    actionCallback();
                } else {
                    event.preventDefault(); 
                    firstInvalidField.focus();
                    const originalBoxShadow = firstInvalidField.style.boxShadow;
                    firstInvalidField.style.transition = 'box-shadow 0.3s ease-in-out';
                    firstInvalidField.style.boxShadow = '0 0 5px rgba(255, 0, 0, 0.7)';
                    setTimeout(() => { firstInvalidField.style.boxShadow = originalBoxShadow; }, 2000);
                }
            });
        }
    }

    requiredFields.forEach(field => field.addEventListener('input', updateActionButtonsState));
    if(diagnosisNameInputEl) diagnosisNameInputEl.addEventListener('input', updateActionButtonsState);

    setupActionButton('btnOpenLabOrder', () => toggleOrderForm('labOrderForm'));
    setupActionButton('btnOpenImagingOrder', () => toggleOrderForm('imagingOrderForm'));
    setupActionButton('btnOpenPrescription', () => toggleOrderForm('prescriptionOrderForm'));
    setupActionButton('btnOpenDisposal', () => toggleOrderForm('disposalOrderForm'));
    setupActionButton('btnPrintMedicalRecord', () => {
        const url = `${APP_BASE_URL}print_handler.php?type=medical_record&appointment_id=${appointmentIdVal}`;
        window.open(url, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');
    });

    // ================= [新增] 病历表单提交最终校验 =================
    const medicalRecordForm = document.getElementById('medicalRecordForm');
    if (medicalRecordForm) {
        medicalRecordForm.addEventListener('submit', function(event) {
            const submitter = event.submitter;
            // 此校验仅针对“保存”和“诊毕”操作
            if (submitter && (submitter.name === 'save_record' || submitter.name === 'finish_consultation')) {
                const icdCodeInput = document.getElementById('preliminary_diagnosis_icd_code');
                
                if (!icdCodeInput || icdCodeInput.value.trim() === '') {
                    // 阻止表单提交
                    event.preventDefault(); 

                    // 使用更友好的通知方式 (如果全局可用)，否则用 alert
                    // 注意: showToast 函数需要您在全局JS文件中定义
                    if (typeof showToast === 'function') {
                        showToast('请通过搜索选择一个有效的诊断后再保存。', 'error');
                    } else {
                        alert('错误：必须选择一个有效的诊断（包含ICD编码）才能保存病历。');
                    }

                    // 高亮诊断输入框以提示用户
                    const diagnosisInput = document.getElementById('diagnosisNameInput');
                    if (diagnosisInput) {
                        diagnosisInput.focus();
                        const originalBoxShadow = diagnosisInput.style.boxShadow;
                        diagnosisInput.style.transition = 'box-shadow 0.3s ease-in-out';
                        diagnosisInput.style.boxShadow = '0 0 5px rgba(255, 0, 0, 0.7)';
                        setTimeout(() => { diagnosisInput.style.boxShadow = originalBoxShadow; }, 2500);
                    }
                }
            }
        });
    }
    updateActionButtonsState();
});