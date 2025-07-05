/**
 * 文件路径: assets/js/toast.js
 * 文件描述: Toast通知通用功能脚本。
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

    const icons = {
        success: '&#10004;', // 对勾
        error: '&#10006;',   // 叉
        info: '&#8505;'      // 信息 i
    };

    toast.innerHTML = `
        <div class="toast-icon">${icons[type] || ''}</div>
        <div class="toast-message">${message}</div>
        <button class="toast-close" onclick="closeToast(this.parentElement)">&times;</button>
    `;

    container.appendChild(toast);

    // 动画显示
    setTimeout(() => {
        toast.classList.add('show');
    }, 100);

    // 自动关闭
    const timer = setTimeout(() => {
        closeToast(toast);
    }, duration);

    // 点击关闭按钮时清除定时器
    toast.querySelector('.toast-close').addEventListener('click', () => {
        clearTimeout(timer);
    });
}

/**
 * 关闭一个指定的Toast通知。
 * @param {HTMLElement} toast - 要关闭的toast元素。
 */
function closeToast(toast) {
    if (toast) {
        toast.classList.remove('show');
        // 在动画结束后移除元素
        toast.addEventListener('transitionend', () => {
            if (toast.parentElement) {
                toast.parentElement.removeChild(toast);
            }
        });
    }
}
