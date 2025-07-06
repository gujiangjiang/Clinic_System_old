// 文件路径: public/assets/js/billing_view.js
// 描述: 收费退费页面的JS交互 (包含付费与退费的完整功能)
// 版本: 优化版 - 使用事件委托处理退费按钮

document.addEventListener('DOMContentLoaded', function() {
    const billingForm = document.getElementById('billingForm');
    const billingFooter = document.getElementById('billing-footer');
    const confirmPaymentBtn = document.getElementById('confirmPaymentBtnTrigger');
    const warningMessageElement = document.getElementById('multiApptPaymentWarning');

    function updateTotalAndFooter() {
        if (!billingForm || !billingFooter) return;

        let total = 0;
        const selectedCheckboxes = billingForm.querySelectorAll('.bill-item-checkbox:checked');
        const hasSelection = selectedCheckboxes.length > 0;
        const selectedAppointmentIds = new Set();

        // 遍历所有选中的复选框，计算总价并收集所属的appointmentId
        selectedCheckboxes.forEach(checkbox => {
            total += parseFloat(checkbox.dataset.price || 0);
            if (checkbox.dataset.appointmentId) {
                selectedAppointmentIds.add(checkbox.dataset.appointmentId);
            }
        });

        // 更新总金额显示
        const totalDisplay = document.getElementById('selectedTotalAmount');
        if(totalDisplay) totalDisplay.textContent = total.toFixed(2);

        // 控制底部栏的显示/隐藏
        billingFooter.style.display = hasSelection ? 'flex' : 'none';

        // 管理 appointment_id 的隐藏输入框和收费按钮的状态
        let hiddenApptIdInput = billingForm.querySelector('input[name="appointment_id_for_billing"]');

        if (confirmPaymentBtn) {
            // Case 1: 没有选中任何项目
            if (!hasSelection) {
                confirmPaymentBtn.disabled = true;
                if (warningMessageElement) warningMessageElement.style.display = 'none';
                if (hiddenApptIdInput) hiddenApptIdInput.remove();
            }
            // Case 2: 选中了来自多个不同就诊单的项目
            else if (selectedAppointmentIds.size > 1) {
                confirmPaymentBtn.disabled = true;
                if (warningMessageElement) {
                    warningMessageElement.textContent = '请勿跨就诊单合并缴费';
                    warningMessageElement.style.display = 'block';
                }
                if (hiddenApptIdInput) hiddenApptIdInput.remove();
            }
            // Case 3: 选中了来自同一次就诊的项目 (正确情况)
            else if (selectedAppointmentIds.size === 1) {
                confirmPaymentBtn.disabled = false;
                if (warningMessageElement) warningMessageElement.style.display = 'none';
                
                // 如果隐藏输入框不存在，则创建它
                if (!hiddenApptIdInput) {
                    hiddenApptIdInput = document.createElement('input');
                    hiddenApptIdInput.type = 'hidden';
                    hiddenApptIdInput.name = 'appointment_id_for_billing';
                    billingForm.appendChild(hiddenApptIdInput);
                }
                // 设置正确的 appointment_id
                hiddenApptIdInput.value = selectedAppointmentIds.values().next().value;
            }
            // Case 4: 选中了项目，但这些项目没有有效的 appointment_id (异常保护)
            else {
                 confirmPaymentBtn.disabled = true;
                 if (warningMessageElement) {
                    warningMessageElement.textContent = '无法确定账单所属的就诊记录';
                    warningMessageElement.style.display = 'block';
                 }
                 if (hiddenApptIdInput) hiddenApptIdInput.remove();
            }
        }
    }

    if (billingForm) {
        // --- 核心修改：使用事件委托来处理所有点击事件 ---
        billingForm.addEventListener('click', function(event) {
            const target = event.target;

            // --- 优化后的退费按钮逻辑 ---
            if (target.matches('.refund-button')) {
                event.preventDefault();
                event.stopPropagation(); // 保持停止冒泡以防万一

                const formId = target.dataset.formId;
                const refundForm = document.getElementById(formId);

                if (!refundForm) {
                    alert('退费操作时发生内部错误 (RF01)，请联系管理员。');
                    return;
                }

                const tr = target.closest('tr');
                const itemNameElement = tr ? tr.querySelector('td:nth-child(2)') : null;
                const itemName = itemNameElement ? itemNameElement.textContent.trim() : '该项目';
                const confirmMessage = `确定要为【${itemName}】申请退费吗？此操作可能不可逆。`;

                if (confirm(confirmMessage)) {
                    refundForm.submit();
                }
            }
        });

        // 勾选框的 change 事件仍然可以单独处理，因为它不影响退费按钮
        billingForm.addEventListener('change', event => {
            const target = event.target;
            // 监昕普通复选框和全选框
            if (target.matches('.bill-item-checkbox, .select-all-in-group')) {
                if (target.matches('.select-all-in-group')) {
                    const group = target.closest('.appointment-item-group');
                    if (group) {
                       group.querySelectorAll('.bill-item-checkbox').forEach(cb => cb.checked = target.checked);
                    }
                }
                updateTotalAndFooter();
            }
        });
    }

    // 确认收费按钮的点击事件
    if (confirmPaymentBtn) {
        confirmPaymentBtn.addEventListener('click', function(event) {
            event.preventDefault();
            if(this.disabled) return;

            const patientSummaryDiv = document.querySelector('.patient-summary-for-billing');
            const patientName = patientSummaryDiv ? patientSummaryDiv.dataset.patientName : '该患者';
            const totalAmount = document.getElementById('selectedTotalAmount').textContent;
            
            const confirmMessage = `确定要为患者【${patientName}】进行缴费吗？\n选中项目总金额为：${totalAmount} 元。`;
            
            if (window.confirm(confirmMessage)) {
                // 确保 billingForm 变量在此处可用
                const formToSubmit = document.getElementById('billingForm');
                if(formToSubmit) {
                    formToSubmit.submit();
                } else {
                    alert('无法找到主账单表单，提交失败。');
                }
            }
        });
    }

    // 初始化页面加载时的状态
    updateTotalAndFooter();
});
