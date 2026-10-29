/**
 * 文件路径: public/assets/js/appointment_list_view.js (已更新)
 * 描述: 挂号记录管理页面的专属交互脚本。
 * [关键修改] 移除了本地硬编码的状态映射，改为使用 header.php 注入的全局变量 window.APP_STATUS_MAPS。
 */
document.addEventListener('DOMContentLoaded', function() {
    // --- 获取DOM元素 ---
    const searchForm = document.getElementById('appointmentSearchForm');
    const searchDateInput = document.getElementById('search_date');
    const searchQueryInput = document.getElementById('search_query_appt');
    const searchBtn = document.getElementById('searchBtn');
    const searchTodayBtn = document.getElementById('searchTodayBtn');
    const tableBody = document.getElementById('appointmentListTableBody');
    const loadingIndicator = document.getElementById('listLoadingIndicator');
    const emptyMessage = document.getElementById('listEmptyMessage');
    
    // --- 从全局JS变量获取配置 ---
    const APP_BASE_URL = window.APP_BASE_URL || '/';
    // [关键修改] 从全局变量获取状态映射，并提供空对象作为回退
    const STATUS_MAPS = window.APP_STATUS_MAPS || {
        workflow: {},
        payment: {},
        gender: {},
        departmentType: {}
    };

    // --- 核心功能函数 ---

    /**
     * 执行查询挂号记录的AJAX请求
     */
    async function fetchAppointments() {
        if (loadingIndicator) loadingIndicator.style.display = 'block';
        if (emptyMessage) emptyMessage.style.display = 'none';
        tableBody.innerHTML = ''; 
        searchBtn.disabled = true;
        searchTodayBtn.disabled = true;
        searchBtn.textContent = '查询中...';

        const date = searchDateInput.value;
        const query = searchQueryInput.value.trim();

        try {
            const response = await fetch(`${APP_BASE_URL}index.php?page=reception_ajax_search_appointments&search_date=${date}&search_query=${encodeURIComponent(query)}`);
            if (!response.ok) {
                throw new Error('服务器响应错误');
            }
            const result = await response.json();

            if (result.success) {
                renderTable(result.data);
            } else {
                showToast(result.message || '查询失败', 'error');
                showEmptyMessage('查询失败，请重试。');
            }
        } catch (error) {
            console.error('查询挂号记录失败:', error);
            showToast('查询挂号记录失败，请检查网络连接。', 'error');
            showEmptyMessage('查询失败，请检查网络连接。');
        } finally {
            if (loadingIndicator) loadingIndicator.style.display = 'none';
            searchBtn.disabled = false;
            searchTodayBtn.disabled = false;
            searchBtn.textContent = '查询';
        }
    }

    /**
     * 根据返回的数据渲染表格内容
     * @param {Array} appointments - 挂号记录数组
     */
    function renderTable(appointments) {
        tableBody.innerHTML = ''; 

        if (!appointments || appointments.length === 0) {
            showEmptyMessage('没有找到符合条件的挂号记录。');
            return;
        }

        // [关键修改] 不再需要本地定义 statusMap, paymentStatusMap, genderMap

        appointments.forEach((appt, index) => {
            const row = document.createElement('tr');
            
            let actionsHtml = '';
            if (appt.payment_status === 'paid') {
                actionsHtml += `<button class="btn btn-xs btn-outline-info print-receipt-btn" data-id="${appt.id}">补打凭条</button> `;
            }
            if (appt.status === 'pending_payment' && appt.payment_status === 'pending') {
                actionsHtml += `<button class="btn btn-xs btn-success confirm-payment-btn" data-id="${appt.id}">确认缴费</button> `;
            }
            if (['pending_payment', 'awaiting_consultation'].includes(appt.status)) {
                actionsHtml += `<button class="btn btn-xs btn-danger cancel-appt-btn" data-id="${appt.id}">取消挂号</button> `;
            }
            if (appt.payment_status === 'paid' && ['cancelled', 'awaiting_consultation'].includes(appt.status)) {
                actionsHtml += `<button class="btn btn-xs btn-warning refund-appt-btn" data-id="${appt.id}">退费</button> `;
            }

            // [关键修改] 使用全局状态映射
            row.innerHTML = `
                <td>${index + 1}</td>
                <td>${escHtml(appt.patient_uid || 'N/A')}</td>
                <td>${escHtml(appt.full_outpatient_id)}</td>
                <td>${escHtml(appt.patient_name)}</td>
                <td>${escHtml(STATUS_MAPS.gender[appt.patient_gender] || appt.patient_gender)}</td>
                <td>${escHtml(appt.patient_age)}</td>
                <td>${escHtml(appt.initial_department_name || '未知')}${appt.initial_department_type ? ` (${escHtml(STATUS_MAPS.departmentType[appt.initial_department_type] || appt.initial_department_type)})` : ''}</td>
                <td>${formatDateTime(appt.created_at)}</td>
                <td><span class="status-${escHtml(appt.status)}">${escHtml(STATUS_MAPS.workflow[appt.status] || appt.status)}</span></td>
                <td><span class="payment-status-${escHtml(appt.payment_status)}">${escHtml(STATUS_MAPS.payment[appt.payment_status] || appt.payment_status)}</span></td>
                <td class="actions-cell">${actionsHtml || '--'}</td>
            `;
            tableBody.appendChild(row);
        });
    }

    /**
     * 显示表格为空时的消息
     * @param {string} message - 要显示的消息
     */
    function showEmptyMessage(message) {
        tableBody.innerHTML = `<tr><td colspan="11" style="text-align:center; padding: 20px;">${escHtml(message)}</td></tr>`;
    }

    /**
     * [已修复] 格式化从服务器收到的UTC日期时间字符串为浏览器本地时间。
     * @param {string} utcDateTimeString - 'YYYY-MM-DD HH:MM:SS' 格式的UTC时间字符串
     * @returns {string} 'YYYY-MM-DD HH:MM' 格式的本地时间字符串
     */
    function formatDateTime(utcDateTimeString) {
        // 统一走全局格式化工具（format_utils.js），保持历史调用点不变
        return formatLocalDateTime(utcDateTimeString);
    }

    /**
     * 处理表格中的点击事件 (事件委托)
     * @param {Event} event
     */
    async function handleTableClick(event) {
        const target = event.target;
        const appointmentId = target.dataset.id;

        if (!appointmentId) return;

        let actionUrl = '';
        let confirmMessage = '';
        let formData = new FormData();

        if (target.classList.contains('print-receipt-btn')) {
            const printUrl = `${APP_BASE_URL}print_handler.php?type=registration_receipt&id=${appointmentId}`;
            window.open(printUrl, '_blank', 'width=800,height=600,scrollbars=yes,resizable=yes');
            return;
        } else if (target.classList.contains('confirm-payment-btn')) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = `${APP_BASE_URL}index.php?page=reception_confirm_payment_action`;
            const hiddenField = document.createElement('input');
            hiddenField.type = 'hidden';
            hiddenField.name = 'appointment_id_for_payment';
            hiddenField.value = appointmentId;
            form.appendChild(hiddenField);
            document.body.appendChild(form);
            form.submit();
            return;
        } else if (target.classList.contains('cancel-appt-btn')) {
            actionUrl = `${APP_BASE_URL}index.php?page=reception_ajax_cancel_appointment_action`;
            confirmMessage = '确定要取消此挂号吗？';
            formData.append('appointment_id_to_cancel', appointmentId);
        } else if (target.classList.contains('refund-appt-btn')) {
            actionUrl = `${APP_BASE_URL}index.php?page=reception_ajax_process_refund_action`;
            confirmMessage = '确定为此挂号办理退费吗？';
            formData.append('appointment_id_for_refund', appointmentId);
        }

        if (actionUrl && confirm(confirmMessage)) {
            target.disabled = true;
            target.textContent = '处理中...';
            const originalText = target.classList.contains('cancel-appt-btn') ? '取消挂号' : '退费';
            try {
                const response = await fetch(actionUrl, { method: 'POST', body: formData });
                if (!response.ok) throw new Error(`服务器响应错误: ${response.status}`);
                const result = await response.json();
                showToast(result.message, result.success ? 'success' : 'error');
                if (result.success) {
                    await fetchAppointments();
                } else {
                    target.disabled = false;
                    target.textContent = originalText;
                }
            } catch (error) {
                console.error('操作失败:', error);
                showToast('操作失败，请检查网络。', 'error');
                target.disabled = false;
                target.textContent = originalText;
            }
        }
    }

    // --- 事件绑定 ---
    if (searchForm) {
        searchForm.addEventListener('submit', (e) => {
            e.preventDefault();
            fetchAppointments();
        });
        searchBtn.addEventListener('click', fetchAppointments);
    }
    
    if (searchTodayBtn) {
        searchTodayBtn.addEventListener('click', () => {
            const today = new Date();
            const year = today.getFullYear();
            const month = String(today.getMonth() + 1).padStart(2, '0');
            const day = String(today.getDate()).padStart(2, '0');
            
            searchDateInput.value = `${year}-${month}-${day}`;
            searchQueryInput.value = ''; 
            fetchAppointments(); 
        });
    }
    
    if (tableBody) {
        tableBody.addEventListener('click', handleTableClick);
    }

    // --- 页面初始加载 ---
    if (searchDateInput.value || searchQueryInput.value) {
        fetchAppointments();
    }
});
