// 文件路径: public/assets/js/consultation_view.js
// 描述: 医生工作站就诊页面的专属交互脚本 (已恢复原始ICD搜索逻辑)

document.addEventListener('DOMContentLoaded', () => {

    // --- 从主HTML容器的 data-* 属性中安全地获取所有PHP传递过来的数据 ---
    const pageContainer = document.querySelector('.doctor-consultation-page');
    if (!pageContainer) {
        console.error('错误：未能找到页面主容器 .doctor-consultation-page，脚本无法初始化。');
        return;
    }
    const config = pageContainer.dataset;
    
    // --- 全局变量定义 ---
    const icdCodesData = JSON.parse(config.icdCodes || '{}');
    const autoPrintPrescriptionId = config.autoPrintId || null;
    const APP_BASE_URL = config.appBaseUrl || '/';
    const appointmentIdVal = config.appointmentId || '';
    let prescriptionItemIndex = 0; 
    let disposalItemIndex = 0; 
    let icdCodeHasBeenSelected = !!config.initialIcdCode;


    /**
     * 显示全局Toast提示
     * @param {string} message - 提示信息
     * @param {'success'|'error'|'info'} type - 提示类型
     * @param {number} duration - 显示时长 (毫秒)
     */
    function showToast(message, type = 'info', duration = 4000) {
        const container = document.getElementById('toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.textContent = message;
        container.appendChild(toast);

        setTimeout(() => toast.classList.add('show'), 10);
        setTimeout(() => {
            toast.classList.remove('show');
            toast.addEventListener('transitionend', () => toast.remove());
        }, duration);
    }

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


    // ================= ICD诊断搜索逻辑 (已恢复原始文件逻辑) =================
    const diagnosisNameInputEl = document.getElementById('diagnosisNameInput');
    const selectedIcdCodeDisplayEl = document.getElementById('selectedIcdCodeDisplay');
    const diagnosisIcdCodeHiddenFieldEl = document.getElementById('preliminary_diagnosis_icd_code');
    const icdSearchResultsPopupEl = document.getElementById('icdSearchResultsPopup');

    if (diagnosisNameInputEl && icdSearchResultsPopupEl) {
        function populateIcdResults(searchTerm, showEvenIfEmpty = false) {
            if (!icdSearchResultsPopupEl) return;
            icdSearchResultsPopupEl.innerHTML = ''; 
            const searchTermLower = searchTerm.toLowerCase().trim();
            
            // 关键逻辑：如果已选择代码，并且不是强制显示（例如，在聚焦空输入框时），则不显示弹窗
            if (icdCodeHasBeenSelected && !showEvenIfEmpty && searchTermLower !== '') { 
                icdSearchResultsPopupEl.style.display = 'none'; 
                return; 
            }

            const results = Object.entries(icdCodesData).filter(([code, name]) => {
                if (searchTermLower === '') return showEvenIfEmpty;
                return code.toLowerCase().includes(searchTermLower) || name.toLowerCase().includes(searchTermLower);
            }).slice(0, 15);

            if (results.length > 0) {
                const ul = document.createElement('ul');
                results.forEach(([code, name]) => {
                    const li = document.createElement('li');
                    li.innerHTML = `<span class="icd-code">${code}</span><span class="icd-name">${name}</span>`;
                    li.addEventListener('click', () => {
                        diagnosisNameInputEl.value = name;
                        selectedIcdCodeDisplayEl.textContent = code;
                        diagnosisIcdCodeHiddenFieldEl.value = code;
                        icdSearchResultsPopupEl.style.display = 'none';
                        icdCodeHasBeenSelected = true; // 设置标志
                        updateActionButtonsState();
                    });
                    ul.appendChild(li);
                });
                icdSearchResultsPopupEl.appendChild(ul);
                icdSearchResultsPopupEl.style.display = 'block';
            } else if (searchTermLower) {
                icdSearchResultsPopupEl.innerHTML = '<p class="text-muted" style="padding:10px;">未找到匹配的ICD编码。</p>';
                icdSearchResultsPopupEl.style.display = 'block';
            } else {
                icdSearchResultsPopupEl.style.display = 'none';
            }
        }

        diagnosisNameInputEl.addEventListener('input', function() {
            const currentValue = this.value.trim();
            if (currentValue === '') {
                selectedIcdCodeDisplayEl.textContent = 'ICD';
                diagnosisIcdCodeHiddenFieldEl.value = '';
                icdCodeHasBeenSelected = false; // 重置标志
                populateIcdResults('', true);
            } else if (!icdCodeHasBeenSelected) {
                // 只有在未选定代码时，才根据输入进行搜索
                populateIcdResults(currentValue, false);
            }
            updateActionButtonsState();
        });

        diagnosisNameInputEl.addEventListener('focus', function() {
            if (this.value.trim() === '' && !icdCodeHasBeenSelected) { 
                populateIcdResults('', true); 
            } else if (!icdCodeHasBeenSelected) { 
                populateIcdResults(this.value, false); 
            }
        });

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

    updateActionButtonsState();
});
