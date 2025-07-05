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
    document.documentElement.setAttribute('data-theme', theme);
    // 注意：APP_BASE_URL 是由PHP在HTML中定义的全局变量
    const xhr = new XMLHttpRequest();
    xhr.open("POST", `${window.APP_BASE_URL}update_theme.php`, true);
    xhr.setRequestHeader("Content-Type", "application/x-www-form-urlencoded");
    xhr.onload = function() {
        if (xhr.status >= 200 && xhr.status < 300) {
            if (theme === 'auto') {
                applySystemThemePreference();
            }
        } else {
            console.error("更新主题偏好失败。服务器响应: " + xhr.status);
        }
    };
    xhr.onerror = function () {
        console.error("网络错误，更新主题偏好失败。");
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
        if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.setAttribute('data-theme', 'dark');
        } else {
            document.documentElement.setAttribute('data-theme', 'light');
        }
    } else {
        document.documentElement.setAttribute('data-theme', currentSelectedTheme);
    }
}

// --- 页面加载完成后的事件监听 ---
document.addEventListener('DOMContentLoaded', () => {
    applySystemThemePreference();
    const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    if (darkModeMediaQuery.addEventListener) {
        darkModeMediaQuery.addEventListener('change', applySystemThemePreference);
    } else if (darkModeMediaQuery.addListener) {
        darkModeMediaQuery.addListener(applySystemThemePreference);
    }
    window.addEventListener('resize', handleResize);
});
