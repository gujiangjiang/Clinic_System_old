/**
 * 文件路径: public/assets/js/billing_view.js (已更新)
 * 描述: 患者缴费与退费页面的专属交互脚本。
 * [关键修改] 移除了本地硬编码的状态映射，改为使用 header.php 注入的全局变量 window.APP_STATUS_MAPS。
 */
document.addEventListener('DOMContentLoaded', function() {
    // --- 获取DOM元素 ---
    const searchForm = document.getElementById('billingSearchForm');
    const searchInput = document.getElementById('billing_search_term');
    const searchBtn = document.getElementById('billingSearchBtn');
    const detailsContainer = document.getElementById('billingDetailsContainer');
    const emptyMessage = document.getElementById('billingEmptyMessage');
    const loadingIndicator = document.getElementById('billingLoadingIndicator');
    const billingFooter = document.getElementById('billing-footer');
    
    // --- 从全局JS变量获取配置 ---
    const APP_BASE_URL = window.APP_BASE_URL || '/';
    // [关键修改] 从全局变量获取状态映射，并提供空对象作为回退
    const STATUS_MAPS = window.APP_STATUS_MAPS || {
        workflow: {},
        payment: {},
        itemType: {},
        departmentType: {}
    };

    // --- 核心功能函数 ---

    async function fetchBillingInfo() {
        const searchTerm = searchInput.value.trim();
        if (!searchTerm) {
            showToast('请输入查询条件。', 'info');
            return;
        }

        loadingIndicator.style.display = 'block';
        if(emptyMessage) emptyMessage.style.display = 'none';
        detailsContainer.innerHTML = ''; 
        billingFooter.style.display = 'none';

        try {
            const response = await fetch(`${APP_BASE_URL}index.php?page=reception_ajax_search_billing_info&billing_search_term=${encodeURIComponent(searchTerm)}`);
            if (!response.ok) throw new Error('服务器响应错误');
            
            const result = await response.json();

            if (result.success) {
                renderBillingDetails(result.data);
                if (result.message) {
                    showToast(result.message, 'info');
                }
            } else {
                showToast(result.message || '查询失败', 'error');
                detailsContainer.innerHTML = `<div class="message error-message">${escHtml(result.message || '查询失败，请重试。')}</div>`;
            }
        } catch (error) {
            console.error('查询账单信息失败:', error);
            showToast('查询失败，请检查网络连接。', 'error');
            detailsContainer.innerHTML = `<div class="message error-message">查询失败，请检查网络连接。</div>`;
        } finally {
            loadingIndicator.style.display = 'none';
        }
    }

    function renderBillingDetails(data) {
        detailsContainer.innerHTML = ''; 

        if (!data || !data.patient_info) {
            return; 
        }

        detailsContainer.innerHTML += renderPatientSummary(data.patient_info);

        if (data.items_grouped && Object.keys(data.items_grouped).length > 0) {
            const formHtml = `
                <form id="billingForm" action="${APP_BASE_URL}index.php?page=reception_ajax_process_bill_payment_action" method="POST" class="form-styled">
                    <input type="hidden" name="original_search_term" value="${escHtml(searchInput.value.trim())}">
                    ${Object.values(data.items_grouped).map(group => renderAppointmentGroup(group)).join('')}
                </form>
            `;
            detailsContainer.innerHTML += formHtml;
        } else {
             detailsContainer.innerHTML += `<div class="message info-message">该患者当前没有待处理的项目。</div>`;
        }
    }

    function renderPatientSummary(patient) {
        return `
            <div class="patient-summary-for-billing" data-patient-name="${escHtml(patient.name || '')}">
                <h4>患者信息</h4>
                <p>
                    <strong>患者ID:</strong> ${escHtml(patient.patient_uid || 'N/A')} |
                    <strong>姓名:</strong> ${escHtml(patient.name || 'N/A')}
                    ${patient.id_card_number ? `| <strong>身份证号:</strong> ${escHtml(patient.id_card_number)}` : ''}
                    ${patient.current_appointment_for_search ? `| <strong>当前查询门诊号:</strong> ${escHtml(patient.current_appointment_for_search.full_outpatient_id || '')}` : ''}
                </p>
            </div>
        `;
    }

    function renderAppointmentGroup(group) {
        const refundableStatuses = { 'registration': ['awaiting_consultation'], 'lab_test': ['awaiting_sample'], 'imaging_exam': ['awaiting_exam'], 'prescription': ['pending_pharmacy'], 'disposal': ['awaiting_execution'] };

        let totalPaidInGroup = 0;
        let groupHasPayableItems = false;
        
        const itemsHtml = group.items.map(item => {
            const isPayable = item.payment_status === 'pending';
            if(isPayable) groupHasPayableItems = true;
            const isRefunded = ['refunded'].includes(item.payment_status) || ['refunded', 'cancelled'].includes(item.workflow_status);
            const canRefund = !isRefunded && item.payment_status === 'paid' && (refundableStatuses[item.item_type] || []).includes(item.workflow_status);
            const subtotal = (parseFloat(item.price) || 0) * (parseInt(item.quantity) || 1);
            if(item.payment_status === 'paid' && !isRefunded) {
                totalPaidInGroup += subtotal;
            }

            const itemIdVal = `${item.item_type}_${item.appointment_id_assoc}_${item.item_ordered_id}`;
            
            let actionsHtml = '';
            if (isPayable) {
                actionsHtml = `<span class="text-warning">待支付</span>`;
            } else if (isRefunded) {
                actionsHtml = `<span class="text-secondary">已退费</span>`;
            } else if (canRefund) {
                actionsHtml = `<button type="button" class="btn btn-xs btn-danger refund-button" data-item-id="${item.item_ordered_id}" data-item-type="${item.item_type}">申请退费</button>`;
            } else {
                // [关键修改] 使用全局状态映射
                actionsHtml = `<span class="text-success">已支付</span><small>(${STATUS_MAPS.workflow[item.workflow_status] || item.workflow_status})</small>`;
            }

            let itemNameHtml = escHtml(item.item_name).replace(/\n/g, '<br>');
            if (item.item_no && item.item_type !== 'registration') {
                const label = item.item_type === 'prescription' ? '处方号' : '申请单号';
                itemNameHtml += `<br><small style="color: var(--text-color-secondary);">(${label}: ${escHtml(item.item_no)})</small>`;
            }

            return `
                <tr>
                    <td style="text-align:center;">${isPayable ? `<input type="checkbox" name="selected_items[]" value="${itemIdVal}" class="bill-item-checkbox" data-price="${subtotal}" data-appointment-id="${item.appointment_id_assoc}">` : ''}</td>
                    <td>${itemNameHtml}</td>
                    <td>${STATUS_MAPS.itemType[item.item_type] || item.item_type}</td>
                    <td>${escHtml(item.full_outpatient_id_assoc || 'N/A')}<br><small>(${escHtml(item.appointment_date_assoc || '')})</small></td>
                    <td>${escHtml(item.ordered_by_doctor_name || 'N/A')}</td>
                    <td style="text-align: center;">${parseInt(item.quantity) || 1}</td>
                    <td style="text-align: right;">${(parseFloat(item.price) || 0).toFixed(2)}</td>
                    <td style="text-align: right;" class="item-subtotal">${subtotal.toFixed(2)}</td>
                    <td>${actionsHtml}</td>
                </tr>
            `;
        }).join('');

        return `
            <fieldset class="form-fieldset appointment-item-group" data-group-appointment-id="${group.appointment_id}">
                <legend>
                    就诊记录：${escHtml(group.full_outpatient_id)} (日期: ${escHtml(group.appointment_date)})
                    ${groupHasPayableItems ? `<label style="font-weight:normal; font-size:0.9em; margin-left:15px;"><input type="checkbox" class="select-all-in-group"> 全选此单待支付项</label>` : ''}
                </legend>
                <div class="table-responsive">
                    <table class="table-styled bill-items-table">
                        <thead><tr><th>选择</th><th>项目名称</th><th>类型</th><th>所属就诊</th><th>开单医生/操作员</th><th>数量</th><th>单价</th><th>小计</th><th>操作</th></tr></thead>
                        <tbody>${itemsHtml}</tbody>
                    </table>
                </div>
                <div class="group-total-summary">本次就诊已支付费用合计：<span>${totalPaidInGroup.toFixed(2)}</span> 元</div>
            </fieldset>
        `;
    }

    function updateTotalAndFooter() {
        const billingForm = document.getElementById('billingForm');
        if (!billingForm || !billingFooter) {
            if(billingFooter) billingFooter.style.display = 'none';
            return;
        }

        let total = 0;
        const selectedCheckboxes = billingForm.querySelectorAll('.bill-item-checkbox:checked');
        const hasSelection = selectedCheckboxes.length > 0;
        const selectedAppointmentIds = new Set();

        selectedCheckboxes.forEach(checkbox => {
            total += parseFloat(checkbox.dataset.price || 0);
            if (checkbox.dataset.appointmentId) {
                selectedAppointmentIds.add(checkbox.dataset.appointmentId);
            }
        });

        const totalDisplay = document.getElementById('selectedTotalAmount');
        if(totalDisplay) totalDisplay.textContent = total.toFixed(2);

        billingFooter.style.display = hasSelection ? 'flex' : 'none';

        const confirmPaymentBtn = document.getElementById('confirmPaymentBtnTrigger');
        const warningMessageElement = document.getElementById('multiApptPaymentWarning');
        let hiddenApptIdInput = billingForm.querySelector('input[name="appointment_id_for_billing"]');

        if (confirmPaymentBtn) {
            if (!hasSelection) {
                confirmPaymentBtn.disabled = true;
                if (warningMessageElement) warningMessageElement.style.display = 'none';
                if (hiddenApptIdInput) hiddenApptIdInput.remove();
            } else if (selectedAppointmentIds.size > 1) {
                confirmPaymentBtn.disabled = true;
                if (warningMessageElement) {
                    warningMessageElement.textContent = '请勿跨就诊单合并缴费';
                    warningMessageElement.style.display = 'block';
                }
                if (hiddenApptIdInput) hiddenApptIdInput.remove();
            } else if (selectedAppointmentIds.size === 1) {
                confirmPaymentBtn.disabled = false;
                if (warningMessageElement) warningMessageElement.style.display = 'none';
                
                if (!hiddenApptIdInput) {
                    hiddenApptIdInput = document.createElement('input');
                    hiddenApptIdInput.type = 'hidden';
                    hiddenApptIdInput.name = 'appointment_id_for_billing';
                    billingForm.appendChild(hiddenApptIdInput);
                }
                hiddenApptIdInput.value = selectedAppointmentIds.values().next().value;
            } else {
                 confirmPaymentBtn.disabled = true;
                 if (warningMessageElement) {
                    warningMessageElement.textContent = '无法确定账单所属的就诊记录';
                    warningMessageElement.style.display = 'block';
                 }
                 if (hiddenApptIdInput) hiddenApptIdInput.remove();
            }
        }
    }

    async function handleBillingDetailsClick(event) {
        const target = event.target;

        if (target.matches('.bill-item-checkbox, .select-all-in-group')) {
            if (target.matches('.select-all-in-group')) {
                const group = target.closest('.appointment-item-group');
                if (group) {
                   group.querySelectorAll('.bill-item-checkbox').forEach(cb => cb.checked = target.checked);
                }
            }
            updateTotalAndFooter();
            return;
        }

        if (target.matches('.refund-button')) {
            const itemId = target.dataset.itemId;
            const itemType = target.dataset.itemType;
            if (!itemId || !itemType) return;

            const itemName = target.closest('tr').querySelector('td:nth-child(2)').textContent.trim().split('\n')[0];
            if (!confirm(`确定要为【${itemName}】申请退费吗？`)) return;

            target.disabled = true;
            target.textContent = '处理中...';

            const formData = new FormData();
            formData.append('item_id_to_refund', itemId);
            formData.append('item_type_to_refund', itemType);

            try {
                const response = await fetch(`${APP_BASE_URL}index.php?page=reception_ajax_process_item_refund_action`, { method: 'POST', body: formData });
                if (!response.ok) throw new Error(`服务器响应错误: ${response.status}`);
                const result = await response.json();
                showToast(result.message, result.success ? 'success' : 'error');
                if (result.success) {
                    fetchBillingInfo(); 
                } else {
                    target.disabled = false; 
                    target.textContent = '申请退费';
                }
            } catch(error) {
                console.error('退费失败:', error);
                showToast('退费操作失败，请检查网络。', 'error');
                target.disabled = false;
                target.textContent = '申请退费';
            }
        }
    }

    async function handleConfirmPaymentClick() {
        const billingForm = document.getElementById('billingForm');
        if (!billingForm || this.disabled) return;

        const patientName = document.querySelector('.patient-summary-for-billing')?.dataset.patientName || '该患者';
        const totalAmount = document.getElementById('selectedTotalAmount').textContent;
        
        if (!confirm(`确定要为患者【${patientName}】进行缴费吗？\n选中项目总金额为：${totalAmount} 元。`)) return;

        this.disabled = true;
        this.textContent = '收费中...';

        const formData = new FormData(billingForm);
        try {
            const response = await fetch(billingForm.action, { method: 'POST', body: formData });
            if (!response.ok) throw new Error(`服务器响应错误: ${response.status}`);
            const result = await response.json();
            showToast(result.message, result.success ? 'success' : 'error');
            if (result.success) {
                // 等待列表刷新完成后再恢复按钮，避免旧表单在刷新期间被二次提交（重复收费）
                await fetchBillingInfo();
            }
        } catch(error) {
            console.error('收费失败:', error);
            showToast('收费操作失败，请检查网络。', 'error');
        } finally {
            this.disabled = false;
            this.textContent = '确认收费 (选中项目)';
        }
    }

    // --- 事件绑定 ---
    if (searchForm) {
        searchForm.addEventListener('submit', (e) => {
            e.preventDefault();
            fetchBillingInfo();
        });
        searchBtn.addEventListener('click', fetchBillingInfo);
    }
    
    if (detailsContainer) {
        detailsContainer.addEventListener('click', handleBillingDetailsClick);
    }
    
    if (billingFooter) {
        billingFooter.addEventListener('click', (event) => {
            if (event.target.id === 'confirmPaymentBtnTrigger') {
                handleConfirmPaymentClick.call(event.target);
            }
        });
    }

    // --- 页面初始加载 ---
    if (searchInput.value) {
        fetchBillingInfo();
    }
});
