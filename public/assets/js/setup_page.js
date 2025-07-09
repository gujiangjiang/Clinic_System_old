/**
 * 文件路径: assets/js/setup_page.js
 * 文件描述: 首次安装设置页面的特定脚本。
 */

// [关键修复] 移除此函数，其功能已由 theme_init.js 在页面头部同步执行
/*
function applyInitialThemeForSetup() {
    const htmlElement = document.documentElement;
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        htmlElement.setAttribute('data-theme', 'dark');
    } else {
        htmlElement.setAttribute('data-theme', 'light');
    }
}
*/

document.addEventListener('DOMContentLoaded', function() {
    // [关键修复] 移除此处的初始调用
    // applyInitialThemeForSetup();
    
    // 自动选择浏览器所在时区
    const timezoneSelect = document.getElementById('timezone');
    // 仅在非POST回传时执行，避免覆盖用户已选择的值
    if (timezoneSelect && !window.IS_POST_REQUEST) {
        try {
            const browserTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            if (browserTimezone) {
                for (let i = 0; i < timezoneSelect.options.length; i++) {
                    if (timezoneSelect.options[i].value === browserTimezone) {
                        timezoneSelect.value = browserTimezone;
                        break;
                    }
                }
            }
        } catch (e) { 
            console.warn("无法获取浏览器时区: ", e); 
        }
    }
    
    // 监听系统深色模式变化
    const darkModeMediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
    function handleSystemThemeChange(event) {
        document.documentElement.setAttribute('data-theme', event.matches ? 'dark' : 'light');
    }
    if (darkModeMediaQuery.addEventListener) {
        darkModeMediaQuery.addEventListener('change', handleSystemThemeChange);
    } else if (darkModeMediaQuery.addListener) {
        darkModeMediaQuery.addListener(handleSystemThemeChange);
    }
});
