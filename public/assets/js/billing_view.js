/**
 * 文件路径: public/assets/js/billing_view.js (已修复)
 * 描述: 患者缴费与退费页面的专属交互脚本。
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
    
    const APP_BASE_URL = window.APP_BASE_URL || '/';

    // --- 核心功能函数 ---

    /**
     * 执行查询账单信息的AJAX请求
     */
    async function fetchBillingInfo() {
        const searchTerm = searchInput.value.trim();
        if (!searchTerm) {
            showToast('请输入查询条件。', 'info');
            return;
        }

        // 更新UI为加载状态
        loadingIndicator.style.display = 'block';
        emptyMessage.style.display = 'none';
        detailsContainer.innerHTML = ''; // 清空旧内容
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
                detailsContainer.innerHTML = `<div class="message error-message">${result.message || '查询失败，请重试。'}</div>`;
            }
        } catch (error) {
            console.error('查询账单信息失败:', error);
            showToast('查询失败，请检查网络连接。', 'error');
            detailsContainer.innerHTML = `<div class="message error-message">查询失败，请检查网络连接。</div>`;
        } finally {
            loadingIndicator.style.display = 'none';
        }
    }

    /**
     * 渲染整个账单详情区域
     * @param {object} data - 包含 patient_info 和 items_grouped 的数据对象
     */
    function renderBillingDetails(data) {
        detailsContainer.innerHTML = ''; // 清空

        if (!data || !data.patient_info) {
            return; // 如果没有患者信息，不渲染任何内容
        }

        // 1. 渲染患者信息概要
        detailsContainer.innerHTML += renderPatientSummary(data.patient_info);

        // 2. 渲染账单项目
        if (data.items_grouped && Object.keys(data.items_grouped).length > 0) {
            const formHtml = `
                <form id="billingForm" action="${APP_BASE_URL}index.php?page=reception_ajax_process_bill_payment_action" method="POST" class="form-styled">
                    <input type="hidden" name="original_search_term" value="${searchInput.value.trim()}">
                    ${Object.values(data.items_grouped).map(group => renderAppointmentGroup(group)).join('')}
                </form>
            `;
            detailsContainer.innerHTML += formHtml;
        } else {
             detailsContainer.innerHTML += `<div class="message info-message">该患者当前没有待处理的项目。</div>`;
        }
    }

    /**
     * 生成患者信息概要的HTML
     */
    function renderPatientSummary(patient) {
        return `
            <div class="patient-summary-for-billing" data-patient-name="${patient.name || ''}">
                <h4>患者信息</h4>
                <p>
                    <strong>患者ID:</strong> ${patient.patient_uid || 'N/A'} |
                    <strong>姓名:</strong> ${patient.name || 'N/A'}
                    ${patient.id_card_number ? `| <strong>身份证号:</strong> ${patient.id_card_number}` : ''}
                    ${patient.current_appointment_for_search ? `| <strong>当前查询门诊号:</strong> ${patient.current_appointment_for_search.full_outpatient_id || ''}` : ''}
                </p>
            </div>
        `;
    }

    /**
     * 生成单个就诊分组的HTML
     */
    function renderAppointmentGroup(group) {
        const typeMap = { 'registration': '挂号费', 'lab_test': '检验费', 'imaging_exam': '检查费', 'prescription': '药品费', 'disposal': '处置费' };
        const workflowStatusMap = { 'pending_payment': '等待缴费', 'awaiting_consultation': '等待就诊', 'in_consultation': '就诊中', 'consultation_completed': '就诊完毕', 'cancelled': '已取消', 'refunded': '已退费', 'pending': '待支付', 'awaiting_sample': '待采样', 'awaiting_exam': '待检查', 'pending_pharmacy': '待发药', 'awaiting_execution': '待执行', 'completed': '已完成' };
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
                actionsHtml = `<span class="text-success">已支付</span><small>(${workflowStatusMap[item.workflow_status] || item.workflow_status})</small>`;
            }

            // [关键修复] 只有当 item.item_no 存在时，才显示申请单号
            let itemNameHtml = item.item_name.replace(/\n/g, '<br>'); // 允许项目名称换行
            if (item.item_no && item.item_type !== 'registration') {
                const label = item.item_type === 'prescription' ? '处方号' : '申请单号';
                itemNameHtml += `<br><small style="color: var(--text-color-secondary);">(${label}: ${item.item_no})</small>`;
            }

            return `
                <tr>
                    <td style="text-align:center;">${isPayable ? `<input type="checkbox" name="selected_items[]" value="${itemIdVal}" class="bill-item-checkbox" data-price="${subtotal}" data-appointment-id="${item.appointment_id_assoc}">` : ''}</td>
                    <td>${itemNameHtml}</td>
                    <td>${typeMap[item.item_type] || item.item_type}</td>
                    <td>${item.full_outpatient_id_assoc || 'N/A'}<br><small>(${item.appointment_date_assoc || ''})</small></td>
                    <td>${item.ordered_by_doctor_name || 'N/A'}</td>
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
                    就诊记录：${group.full_outpatient_id} (日期: ${group.appointment_date})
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

    /**
     * 更新底部结算栏的状态和总金额
     */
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

    /**
     * 处理动态生成的账单区域内的点击事件
     * @param {Event} event
     */
    async function handleBillingDetailsClick(event) {
        const target = event.target;

        // 处理复选框和全选框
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

        // 处理退费按钮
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
                const result = await response.json();
                showToast(result.message, result.success ? 'success' : 'error');
                if (result.success) {
                    fetchBillingInfo(); // 成功后刷新整个账单
                } else {
                    target.disabled = false; // 失败后恢复按钮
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

    /**
     * 处理底部确认收费按钮的点击
     */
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
            const result = await response.json();
            showToast(result.message, result.success ? 'success' : 'error');
            if (result.success) {
                fetchBillingInfo(); // 成功后刷新账单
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
