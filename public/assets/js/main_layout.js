/**
 * 文件路径: assets/js/main_layout.js
 * 文件描述: 用于主应用布局 (index.php) 的特定脚本。
 */

/**
 * 切换侧边栏的显示/隐藏状态。
 */
function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    if (sidebar) {
        if (window.innerWidth <= 768) {
            sidebar.classList.toggle('open');
        } else {
            sidebar.classList.toggle('collapsed');
        }
    }
}

/**
 * 处理浏览器窗口大小变化，确保侧边栏在不同视图下状态正确。
 */
function handleResize() {
    const sidebar = document.querySelector('.sidebar');
    if (sidebar && window.innerWidth > 768) {
        sidebar.classList.remove('open');
    }
}

/**
 * 更改系统主题，并通过AJAX将会话中的偏好更新到服务器。
 * @param {string} theme - 'auto', 'light', 或 'dark'
 */
function changeTheme(theme) {
    // [关键修复] 将主题偏好保存到 localStorage，以便 theme_init.js 可以立即访问
    try {
        window.localStorage.setItem('theme_preference_v2', theme);
    } catch (e) {
        console.warn("无法访问 localStorage，主题偏好将不会被持久化。");
    }

    applySystemThemePreference(); // 立即应用主题，不再依赖服务器响应

    // 异步更新服务器端的会话
    const xhr = new XMLHttpRequest();
    xhr.open("POST", `${window.APP_BASE_URL}update_theme.php`, true);
    xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
    xhr.onload = function() {
        if (xhr.status >= 200 && xhr.status < 300) {
            try {
                const response = JSON.parse(xhr.responseText);
                if (response.status === 'success' && typeof showToast === 'function') {
                    // 不再在此处显示Toast，因为用户体验是即时的。如果需要，可以取消注释。
                     showToast(response.message, 'success');
                }
            } catch (e) {
                console.error('解析主题更新响应失败:', e);
            }
        } else {
            console.error("更新主题偏好失败。服务器响应: " + xhr.status);
            if (typeof showToast === 'function') {
                showToast('主题更新失败，请稍后重试。', 'error');
            }
        }
    };
    xhr.onerror = function () {
        console.error("网络错误，更新主题偏好失败。");
        if (typeof showToast === 'function') {
            showToast('网络错误，无法更新主题。', 'error');
        }
    };
    xhr.send("theme=" + encodeURIComponent(theme));
}

/**
 * 根据用户选择或系统偏好应用主题。
 */
function applySystemThemePreference() {
    const themeSelect = document.getElementById('theme_select');
    if (!themeSelect) return;
    const currentSelectedTheme = themeSelect.value;
    
    if (currentSelectedTheme === 'auto') {
        // [关键修复] 当选择“自动”时，也尝试从 localStorage 获取，如果不存在再检测系统
        const storedTheme = window.localStorage.getItem('theme_preference_v2');
        if (storedTheme && storedTheme !== 'auto') {
             document.documentElement.setAttribute('data-theme', storedTheme);
        } else {
            if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.setAttribute('data-theme', 'dark');
            } else {
                document.documentElement.setAttribute('data-theme', 'light');
            }
        }
    } else {
        document.documentElement.setAttribute('data-theme', currentSelectedTheme);
    }
}

// --- 页面加载完成后的事件监听 ---
document.addEventListener('DOMContentLoaded', () => {
    // [关键修复] 移除此处的初始调用，因为它已由 theme_init.js 在 <head> 中处理
    // applySystemThemePreference(); 
    
    const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    
    // 当系统主题发生变化时，如果用户选择的是“自动”，则同步更新页面主题
    function handleSystemThemeChange(event) {
        const themeSelect = document.getElementById('theme_select');
        if (themeSelect && themeSelect.value === 'auto') {
             document.documentElement.setAttribute('data-theme', event.matches ? 'dark' : 'light');
        }
    }

    if (darkModeMediaQuery.addEventListener) {
        darkModeMediaQuery.addEventListener('change', handleSystemThemeChange);
    } else if (darkModeMediaQuery.addListener) {
        darkModeMediaQuery.addListener(handleSystemThemeChange);
    }
    
    window.addEventListener('resize', handleResize);
});
