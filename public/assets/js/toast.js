/**
 * 文件路径: assets/js/toast.js
 * 文件描述: Toast通知通用功能脚本 (版本 2 - 卡片式通知)。
 */

/**
 * 显示一个Toast通知。
 * @param {string} message - 要显示的消息内容。
 * @param {string} type - 'info', 'success', 或 'error'。
 * @param {number} duration - 自动关闭的毫秒数。
 */
function showToast(message, type = 'info', duration = 5000) {
    const container = document.getElementById('toast-container');
    if (!container) {
        console.error('Toast container not found!');
        return;
    }

    const toast = document.createElement('div');
    toast.className = `toast ${type}`;

    // 标题映射
    const titles = {
        success: '操作成功',
        error: '发生错误',
        info: '提示信息'
    };
    
    // SVG图标映射 (使用内联SVG以获得最佳效果)
    const icons = {
        success: `
            <svg class="toast-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#28a745" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                <polyline points="22 4 12 14.01 9 11.01"></polyline>
            </svg>`,
        error: `
            <svg class="toast-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#dc3545" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>`,
        info: `
            <svg class="toast-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#17a2b8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>`
    };

    // 构建新的HTML结构
    toast.innerHTML = `
        <div class="toast-icon-container">
            ${icons[type] || ''}
        </div>
        <div class="toast-content-wrapper">
            <div class="toast-header">
                <span class="toast-title">${titles[type] || '通知'}</span>
                <span class="toast-timestamp">刚刚</span>
                <button class="toast-close" type="button" aria-label="关闭">&times;</button>
            </div>
            <div class="toast-body"></div>
        </div>
    `;

    // 以 textContent 填充消息正文，避免服务端消息中的 HTML 被注入执行（XSS）
    const toastBody = toast.querySelector('.toast-body');
    if (toastBody) {
        toastBody.textContent = message;
    }

    container.appendChild(toast);

    // 动画显示（若在动画开始前已被关闭，则跳过，避免「关闭后又出现」的竞态）
    toast.__showTimer = setTimeout(() => {
        if (toast.dataset.closing !== '1') {
            toast.classList.add('show');
        }
    }, 100);

    // 自动关闭
    toast.__closeTimer = setTimeout(() => {
        closeToast(toast);
    }, duration);

    // 关闭按钮（唯一绑定处，避免与内联 onclick 双重绑定）
    const closeBtn = toast.querySelector('.toast-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', (e) => {
            e.stopPropagation(); // 防止事件冒泡
            closeToast(toast);
        });
    }
}

/**
 * 关闭一个指定的Toast通知。
 * 幂等：重复调用安全；无论是否已触发显示动画，均会被移除。
 * @param {HTMLElement} toast - 要关闭的toast元素。
 */
function closeToast(toast) {
    if (!toast || toast.dataset.closing === '1') {
        return;
    }
    toast.dataset.closing = '1';

    // 清除显示延时与自动关闭定时器
    if (toast.__showTimer) { clearTimeout(toast.__showTimer); toast.__showTimer = null; }
    if (toast.__closeTimer) { clearTimeout(toast.__closeTimer); toast.__closeTimer = null; }

    const removeToast = () => {
        if (toast.parentElement) {
            toast.parentElement.removeChild(toast);
        }
    };

    toast.classList.remove('show');
    // 若已显示：等待过渡动画结束移除；若从未显示（无过渡事件）：由兜底定时器移除
    toast.addEventListener('transitionend', removeToast, { once: true });
    setTimeout(removeToast, 400);
}
